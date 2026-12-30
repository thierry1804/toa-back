<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Domain\Notification\Entity\NotificationLog;
use App\Domain\Notification\Repository\NotificationLogRepository;
use App\Domain\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
class NotificationLogController extends AbstractController
{
    public function __construct(
        private readonly NotificationLogRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
    ) {}

    #[Route('/api/notifications', name: 'notification_log_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->currentUser();

        return $this->json([
            'unreadCount' => $this->repository->countUnreadForUser($user),
            'items'       => array_map(
                self::toArray(...),
                $this->repository->findRecentForUser($user),
            ),
        ]);
    }

    #[Route('/api/notifications/{id}/read', name: 'notification_log_mark_read', methods: ['POST'])]
    public function markRead(string $id): JsonResponse
    {
        $user = $this->currentUser();
        $log  = $this->repository->find($id);

        if (!$log instanceof NotificationLog || $log->getUser() !== $user) {
            throw $this->createNotFoundException();
        }

        $log->markRead();
        $this->entityManager->flush();

        return $this->json(['unreadCount' => $this->repository->countUnreadForUser($user)]);
    }

    #[Route('/api/notifications/read-all', name: 'notification_log_mark_all_read', methods: ['POST'])]
    public function markAllRead(): JsonResponse
    {
        $user = $this->currentUser();
        $this->repository->markAllReadForUser($user);

        return $this->json(['unreadCount' => 0]);
    }

    #[Route('/api/notifications/{id}', name: 'notification_log_delete', methods: ['DELETE'], requirements: ['id' => '[0-9a-fA-F-]{36}'])]
    public function delete(string $id): JsonResponse
    {
        $user = $this->currentUser();
        $log  = $this->repository->find($id);

        if (!$log instanceof NotificationLog || $log->getUser() !== $user) {
            throw $this->createNotFoundException();
        }

        $this->entityManager->remove($log);
        $this->entityManager->flush();

        return $this->json(['unreadCount' => $this->repository->countUnreadForUser($user)]);
    }

    #[Route('/api/notifications', name: 'notification_log_delete_all', methods: ['DELETE'])]
    public function deleteAll(): JsonResponse
    {
        $user = $this->currentUser();
        $this->repository->deleteAllForUser($user);

        return $this->json(['unreadCount' => 0]);
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->security->getUser();

        return $user;
    }

    private static function toArray(NotificationLog $log): array
    {
        return [
            'id'        => (string) $log->getId(),
            'title'     => $log->getTitle(),
            'body'      => $log->getBody(),
            'url'       => $log->getUrl(),
            'read'      => $log->getReadAt() !== null,
            'createdAt' => $log->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }
}
