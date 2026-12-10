<?php

declare(strict_types=1);

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Domain\Entreprise\Service\AgentProjetScope;
use App\Domain\Intervention\Entity\Intervention;
use App\Domain\User\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

class InterventionExtension implements QueryCollectionExtensionInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly AgentProjetScope $agentScope,
    ) {}

    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        if ($resourceClass !== Intervention::class) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        // Admins/HSE/Chef de projet voient tout
        if ($this->security->isGranted('ROLE_HSE')
            || $this->security->isGranted('ROLE_ADMIN')
            || $this->security->isGranted('ROLE_SUPER_ADMIN')) {
            return;
        }

        $root = $queryBuilder->getRootAliases()[0];

        // R-32 : un chef de projet TOA rattaché à des processus voit les interventions des
        // dossiers de ses processus, et uniquement ceux-ci.
        if ($user->getProcessus() !== [] && $this->security->isGranted('ROLE_CHEF_PROJET')) {
            $queryBuilder
                ->join(sprintf('%s.permitTravail', $root), 'int_cp_permit')
                ->join('int_cp_permit.planPrevention', 'int_cp_plan')
                ->andWhere('int_cp_plan.typeIntervention IN (:int_cp_processus)')
                ->setParameter('int_cp_processus', $user->getProcessus());

            return;
        }

        // Prestataire/agent terrain : voir les interventions créées par eux, liées à
        // leur permis, OU appartenant à un collègue de la même entreprise (équipe)
        $queryBuilder
            ->leftJoin(sprintf('%s.createdBy', $root), 'int_creator')
            ->leftJoin(sprintf('%s.permitTravail', $root), 'int_permit')
            ->leftJoin('int_permit.createdBy', 'permit_creator');

        $ownershipConditions = [
            'int_creator.email = :int_current_user',
            'permit_creator.email = :int_current_user',
        ];

        $entreprise = $user->getEntreprise();
        if ($entreprise !== null) {
            $ownershipConditions[] = 'int_creator.entreprise = :int_current_entreprise';
            $ownershipConditions[] = 'permit_creator.entreprise = :int_current_entreprise';
            $queryBuilder->setParameter('int_current_entreprise', $entreprise->getId());
        }

        $queryBuilder
            ->andWhere($queryBuilder->expr()->orX(...$ownershipConditions))
            ->setParameter('int_current_user', $user->getUserIdentifier());
        if ($this->agentScope->restricts($user)) {
            $queryBuilder->join('int_permit.planPrevention', 'agent_scope_plan');
            $this->agentScope->restrictByPlanificationId($queryBuilder, 'agent_scope_plan.planificationId');
        }
    }
}
