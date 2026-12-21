<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Domain\Notification\Entity\PushSubscription;
use App\Domain\Notification\Repository\PushSubscriptionRepository;
use App\Domain\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class PushSubscriptionController extends AbstractController
{
    public function __construct(
        private readonly PushSubscriptionRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        private readonly string $vapidPublicKey,
    ) {
    }

    #[Route('/api/push/vapid-public-key', name: 'push_vapid_public_key', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function vapidPublicKey(): JsonResponse
    {
        return $this->json(['publicKey' => $this->vapidPublicKey]);
    }

    #[Route('/api/push/subscribe', name: 'push_subscribe', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function subscribe(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = json_decode($request->getContent(), true) ?? [];

        $endpoint = $data['endpoint'] ?? null;
        $p256dh   = $data['keys']['p256dh'] ?? null;
        $auth     = $data['keys']['auth'] ?? null;

        if (!is_string($endpoint) || !is_string($p256dh) || !is_string($auth)) {
            return $this->json(['error' => 'invalid_subscription'], Response::HTTP_BAD_REQUEST);
        }

        $subscription = $this->repository->findOneByEndpoint($endpoint) ?? new PushSubscription();
        $subscription
            ->setUser($user)
            ->setEndpoint($endpoint)
            ->setP256dh($p256dh)
            ->setAuth($auth)
            ->setUserAgent(substr($request->headers->get('User-Agent', ''), 0, 255));

        $this->entityManager->persist($subscription);
        $this->entityManager->flush();

        return $this->json([], Response::HTTP_CREATED);
    }

    #[Route('/api/push/subscribe', name: 'push_unsubscribe', methods: ['DELETE'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function unsubscribe(Request $request): Response
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $endpoint = $data['endpoint'] ?? null;

        if (is_string($endpoint)) {
            $subscription = $this->repository->findOneByEndpoint($endpoint);
            if ($subscription !== null) {
                $this->entityManager->remove($subscription);
                $this->entityManager->flush();
            }
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
