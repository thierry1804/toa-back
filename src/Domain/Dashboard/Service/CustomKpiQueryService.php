<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Service;

use App\Domain\Dashboard\Entity\CustomKpiDefinition;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Valide et execute les definitions de KPI personnalises. Jamais de SQL
 * construit a partir d'une chaine libre : entite/dimension/statut sont
 * toujours revalides contre CustomKpiRegistry avant de servir a batir une
 * requete, et seules les expressions de CustomKpiRegistry::DIMENSIONS (des
 * constantes PHP, jamais une entree utilisateur) sont interpolees en SQL.
 */
class CustomKpiQueryService
{
    use DashboardFilterTrait;

    public function __construct(private readonly EntityManagerInterface $em) {}

    public function validate(string $entite, string $dimension, string $metrique, ?string $statutFiltre, string $displayType = 'table'): void
    {
        if (!CustomKpiRegistry::isValidEntity($entite)) {
            throw new \InvalidArgumentException('custom_kpi_invalid_entite');
        }
        if (!CustomKpiRegistry::isValidDimension($entite, $dimension)) {
            throw new \InvalidArgumentException('custom_kpi_invalid_dimension');
        }
        if (!CustomKpiRegistry::isValidMetric($metrique)) {
            throw new \InvalidArgumentException('custom_kpi_invalid_metrique');
        }
        if ($statutFiltre !== null && !CustomKpiRegistry::isValidStatut($entite, $statutFiltre)) {
            throw new \InvalidArgumentException('custom_kpi_invalid_statut');
        }
        if (!CustomKpiRegistry::isValidDisplayType($displayType)) {
            throw new \InvalidArgumentException('custom_kpi_invalid_display_type');
        }
    }

    public function compute(
        CustomKpiDefinition $def,
        ?string $codeSite,
        ?string $periode,
        ?\DateTimeImmutable $dateDebut,
        ?\DateTimeImmutable $dateFin,
    ): array {
        $entite    = $def->getEntite();
        $dimension = $def->getDimension();
        $metrique  = $def->getMetrique();
        $statut    = $def->getStatutFiltre();

        $this->validate($entite, $dimension, $metrique, $statut, $def->getDisplayType());

        $config         = CustomKpiRegistry::ENTITIES[$entite];
        $alias          = $config['alias'];
        $dimensionExpr  = CustomKpiRegistry::DIMENSIONS[$entite][$dimension];

        [$dconds, $dparams] = $this->dateFilter($alias, $config['dateColumn'], $periode, $dateDebut, $dateFin);
        [$sconds, $sparams] = $this->siteFilter($alias, $codeSite);

        $statutFilter = [[], []];
        if ($statut !== null) {
            $statutFilter = [["{$alias}.statut = :statutFiltre"], ['statutFiltre' => $statut]];
        }

        [$where, $params] = $this->buildWhere([$dconds, $dparams], [$sconds, $sparams], $statutFilter);

        $join = '';
        if (CustomKpiRegistry::requiresEntrepriseJoin($entite, $dimension)) {
            $join = "JOIN \"user\" u ON u.id = {$alias}.created_by_id LEFT JOIN entreprise e ON e.id = u.entreprise_id";
        }

        $rows = $this->em->getConnection()->executeQuery(
            "SELECT {$dimensionExpr} AS groupe, COUNT(*) AS n
             FROM {$config['table']} {$alias}
             {$join}
             {$where}
             GROUP BY {$dimensionExpr}
             ORDER BY n DESC",
            $params,
        )->fetchAllAssociative();

        return $metrique === 'percentage' ? self::withPct($rows) : array_map(
            static fn (array $r): array => ['groupe' => $r['groupe'], 'count' => (int) $r['n']],
            $rows,
        );
    }
}
