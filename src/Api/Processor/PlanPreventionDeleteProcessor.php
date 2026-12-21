<?php

declare(strict_types=1);

namespace App\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\PermitTravail\Entity\PermitTravail;
use App\Domain\PermitTravail\Entity\PermitTravailGroupe;
use App\Domain\PlanPrevention\Entity\PlanPrevention;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Suppression sécurisée d'un plan de prévention en BROUILLON/À_CORRIGER.
 *
 * Le statut et le droit d'accès (case Supprimer du menu /prevention) sont
 * déjà validés en amont par PlanPreventionVoter::DELETE (security de
 * l'opération ApiResource). Ce processor gère ce que le Voter ne peut pas
 * voir : les FK plan_prevention_id de permit_travail et permit_travail_groupe
 * ne sont pas en cascade côté base — un plan déjà référencé par un permis ou
 * un groupe (ne devrait jamais arriver pour un brouillon, mais mieux vaut
 * bloquer explicitement qu'un 500 SQL) doit être protégé.
 */
final class PlanPreventionDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('@default.storage')]
        private readonly FilesystemOperator $storage,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof PlanPrevention) {
            return null;
        }

        $hasPermit = $this->entityManager->getRepository(PermitTravail::class)
            ->count(['planPrevention' => $data]) > 0;
        $hasGroupe = $this->entityManager->getRepository(PermitTravailGroupe::class)
            ->count(['planPrevention' => $data]) > 0;

        if ($hasPermit || $hasGroupe) {
            throw new ConflictHttpException('plan_prevention.delete_conflict_permit_lie');
        }

        $filePaths = [];
        foreach ($data->getDocuments() as $document) {
            $filePaths[] = $document->getFilePath();
        }

        $this->entityManager->wrapInTransaction(function () use ($data): void {
            // sites/phases/risques/decisionsHse/examens/pdf/versions sont supprimés
            // en cascade (FK ON DELETE CASCADE côté base).
            $this->entityManager->remove($data);
            $this->entityManager->flush();
        });

        foreach ($filePaths as $filePath) {
            if ($filePath === null) {
                continue;
            }

            try {
                $this->storage->delete($filePath);
            } catch (\Throwable) {
                // Fichier déjà absent du storage : sans impact sur la suppression logique.
            }
        }

        return null;
    }
}
