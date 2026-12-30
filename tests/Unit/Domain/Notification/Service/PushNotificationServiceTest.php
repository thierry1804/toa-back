<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Notification\Service;

use App\Domain\Notification\Repository\PushSubscriptionRepository;
use App\Domain\Notification\Service\PushNotificationService;
use App\Domain\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mercure\HubInterface;

class PushNotificationServiceTest extends TestCase
{
    private PushSubscriptionRepository&MockObject $subscriptionRepository;
    private EntityManagerInterface&MockObject $entityManager;
    private HubInterface&MockObject $hub;
    private PushNotificationService $service;

    protected function setUp(): void
    {
        $this->subscriptionRepository = $this->createMock(PushSubscriptionRepository::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->hub = $this->createMock(HubInterface::class);

        $this->service = new PushNotificationService(
            $this->subscriptionRepository,
            $this->entityManager,
            new NullLogger(),
            $this->hub,
            'public-key',
            'private-key',
            'mailto:test@toa.app',
        );
    }

    public function testDoesNothingWhenUserHasNoSubscription(): void
    {
        $this->subscriptionRepository->method('findByUsers')->willReturn([]);

        // Pas d'abonnement push => pas de nettoyage d'abonnement expire, mais le
        // flush() du journal de notification (NotificationLog) a quand meme lieu.
        $this->entityManager->expects($this->never())->method('remove');
        $this->entityManager->expects($this->once())->method('flush');

        $this->service->notifyUsers([new User()], 'Titre', 'Corps');

        $this->addToAssertionCount(1);
    }

    public function testNeverThrowsEvenWhenTheRepositoryFails(): void
    {
        $this->subscriptionRepository->method('findByUsers')->willThrowException(new \RuntimeException('db down'));

        $this->service->notifyUsers([new User()], 'Titre', 'Corps');

        $this->addToAssertionCount(1);
    }
}
