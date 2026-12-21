<?php

declare(strict_types=1);

namespace App\Domain\Notification\Repository;

use App\Domain\Notification\Entity\PushSubscription;
use App\Domain\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class PushSubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PushSubscription::class);
    }

    public function findOneByEndpoint(string $endpoint): ?PushSubscription
    {
        return $this->findOneBy(['endpoint' => $endpoint]);
    }

    /** @return PushSubscription[] */
    public function findByUser(User $user): array
    {
        return $this->findBy(['user' => $user]);
    }

    /** @return PushSubscription[] */
    public function findByUsers(array $users): array
    {
        if ($users === []) {
            return [];
        }

        return $this->createQueryBuilder('ps')
            ->where('ps.user IN (:users)')
            ->setParameter('users', $users)
            ->getQuery()
            ->getResult();
    }
}
