<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Repository;

use App\Domain\Dashboard\Entity\CustomKpiDefinition;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class CustomKpiDefinitionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CustomKpiDefinition::class);
    }

    /** @return CustomKpiDefinition[] */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('k')
            ->orderBy('k.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
