<?php

declare(strict_types=1);

namespace App\Domain\PlanPrevention\Service;

use App\Domain\ActivityPlanning\Entity\TachePlanifiee;
use App\Domain\PlanPrevention\Entity\PlanPrevention;
use App\Domain\PlanPrevention\Entity\RisquePrevention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Tableau « Mode opératoire + analyse des risques » : une ligne par risque, et une ligne vide de risque
 * pour un mode opératoire sans évaluation. Aucun risque du plan n'est écarté.
 */
final class ModopAnalyseTableBuilder
{
    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    /** @return list<array<string, int|string|null>> */
    public function build(PlanPrevention $plan): array
    {
        $byTask = [];
        foreach ($plan->getRisques() as $risque) {
            $byTask[(string) $risque->getTachePlanifieeId()][] = $risque;
        }

        $rows = [];
        foreach ($plan->getSections() as $phase) {
            foreach ($phase->getModesOperatoires() as $mode) {
                $id = (string) $mode->getId();
                $task = [$phase->getLibelle(), $mode->getTache(), $mode->getMateriel(), $mode->getQui()];
                foreach ($byTask[$id] ?? [null] as $risque) {
                    $rows[] = $this->row($task, $risque);
                }
                unset($byTask[$id]);
            }
        }

        // Risques rattachés à une tâche de la planification, ou à aucune tâche connue.
        foreach ($byTask as $id => $risques) {
            $tache = Uuid::isValid((string) $id) ? $this->entityManager->find(TachePlanifiee::class, $id) : null;
            $task = [$tache?->getSection()?->getLibelle(), $tache?->getTache(), $tache?->getMateriel(), $tache?->getQui()];
            foreach ($risques as $risque) {
                $rows[] = $this->row($task, $risque);
            }
        }

        return $rows;
    }

    /**
     * @param array{?string, ?string, ?string, ?string} $task
     *
     * @return array<string, int|string|null>
     */
    private function row(array $task, ?RisquePrevention $risque): array
    {
        $groupes = [];
        $sousGroupes = [];
        foreach ($risque?->getCategoriesRisque() ?? [] as $categorie) {
            if ($categorie->getParent() === null) {
                $groupes[] = $categorie->getNom();
            } else {
                $sousGroupes[] = $categorie->getNom();
            }
        }

        return [
            'phase'       => $task[0],
            'mode'        => $task[1],
            'materiel'    => $task[2],
            'qui'         => $task[3],
            'groupe'      => $groupes !== [] ? implode(', ', $groupes) : ($sousGroupes === [] ? $risque?->getDescription() : null),
            'sousGroupe'  => $sousGroupes !== [] ? implode(', ', $sousGroupes) : null,
            'gravite'     => $risque?->getGravite(),
            'probabilite' => $risque?->getProbabilite(),
            'niveau'      => $risque?->getNiveauRisque(),
            'mesures'     => $risque?->getMesuresPreventives(),
            'residuel'    => $risque?->getRisqueResiduel(),
        ];
    }
}
