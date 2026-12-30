<?php

declare(strict_types=1);

namespace App\Domain\Notification\Service;

use App\Domain\Notification\Entity\NotificationLog;
use App\Domain\Notification\Repository\PushSubscriptionRepository;
use App\Domain\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Envoie des notifications push (Web Push / VAPID) aux navigateurs/PWA ayant
 * un abonnement enregistre pour l'utilisateur cible. Best-effort : une
 * erreur d'envoi (reseau, abonnement expire) ne doit jamais faire echouer
 * le flux metier qui declenche la notification (ex. soumission d'un permis).
 */
class PushNotificationService
{
    public function __construct(
        private readonly PushSubscriptionRepository $subscriptionRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly HubInterface $hub,
        private readonly string $vapidPublicKey,
        private readonly string $vapidPrivateKey,
        private readonly string $vapidSubject,
    ) {
    }

    /** Topic Mercure prive de l'utilisateur, pour le son/toast in-app en temps reel. */
    public static function mercureTopic(User $user): string
    {
        return '/users/'.$user->getId().'/notifications';
    }

    public function notifyUser(User $user, string $title, string $body, ?string $url = null): void
    {
        $this->notifyUsers([$user], $title, $body, $url);
    }

    /**
     * Best-effort : ne doit jamais faire echouer le flux metier appelant
     * (soumission/validation d'un permis ou d'un plan). Toute erreur reseau
     * ou de configuration est journalisee et avalee.
     *
     * @param User[] $users
     */
    public function notifyUsers(array $users, string $title, string $body, ?string $url = null): void
    {
        try {
            $this->doNotifyUsers($users, $title, $body, $url);
        } catch (\Throwable $e) {
            $this->logger->error('[Push] Echec envoi notification push', ['error' => $e->getMessage()]);
        }
    }

    /** @param User[] $users */
    private function doNotifyUsers(array $users, string $title, string $body, ?string $url): void
    {
        $mercurePayload = json_encode(['title' => $title, 'body' => $body, 'url' => $url], JSON_THROW_ON_ERROR);
        foreach ($users as $user) {
            $this->entityManager->persist(
                (new NotificationLog())->setUser($user)->setTitle($title)->setBody($body)->setUrl($url),
            );

            try {
                $this->hub->publish(new Update(self::mercureTopic($user), $mercurePayload, private: true));
            } catch (\Throwable $e) {
                $this->logger->warning('[Mercure] Echec publication notification temps reel', ['error' => $e->getMessage()]);
            }
        }
        $this->entityManager->flush();

        $subscriptions = $this->subscriptionRepository->findByUsers($users);
        if ($subscriptions === []) {
            return;
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject'    => $this->vapidSubject,
                'publicKey'  => $this->vapidPublicKey,
                'privateKey' => $this->vapidPrivateKey,
            ],
        ]);

        $payload = json_encode(['title' => $title, 'body' => $body, 'url' => $url], JSON_THROW_ON_ERROR);

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $subscription->getEndpoint(),
                    'keys'     => ['p256dh' => $subscription->getP256dh(), 'auth' => $subscription->getAuth()],
                ]),
                $payload,
            );
        }

        $expired = [];
        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                continue;
            }
            if ($report->isSubscriptionExpired()) {
                $expired[] = $report->getEndpoint();
                continue;
            }
            $this->logger->warning('Echec envoi push', [
                'endpoint' => $report->getEndpoint(),
                'reason'   => $report->getReason(),
            ]);
        }

        if ($expired !== []) {
            foreach ($subscriptions as $subscription) {
                if (in_array($subscription->getEndpoint(), $expired, true)) {
                    $this->entityManager->remove($subscription);
                }
            }
            $this->entityManager->flush();
        }
    }
}
