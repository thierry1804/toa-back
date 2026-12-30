<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Domain\Notification\Service\PushNotificationService;
use App\Domain\User\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Pose le cookie "mercureAuthorization" (topic prive de l'utilisateur) et
 * renvoie ce topic : le front n'a plus qu'a ouvrir un EventSource sur le hub
 * pour recevoir ses propres notifications en temps reel (son in-app).
 */
#[Route('/api/mercure/subscriber-jwt', name: 'mercure_subscriber_jwt', methods: ['GET'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class MercureSubscriberController extends AbstractController
{
    public function __construct(private readonly Authorization $authorization) {}

    public function __invoke(Request $request, Security $security): JsonResponse
    {
        /** @var User $user */
        $user = $security->getUser();
        $topic = PushNotificationService::mercureTopic($user);

        $this->authorization->setCookie($request, subscribe: [$topic]);

        return $this->json(['topic' => $topic]);
    }
}
