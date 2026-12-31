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

    public function validate(
        string $entite,
        string $dimension,
        string $metrique,
        ?string $statutFiltre,
        string $displayType = 'table',
        string $sortOrder = 'valueDesc',
        string $colorTheme = 'default',
        ?int $topN = null,
    ): void {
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
        if (!CustomKpiRegistry::isValidSortOrder($sortOrder)) {
            throw new \InvalidArgumentException('custom_kpi_invalid_sort_order');
        }
        if (!CustomKpiRegistry::isValidColorTheme($colorTheme)) {
            throw new \InvalidArgumentException('custom_kpi_invalid_color_theme');
        }
        if ($topN !== null && ($topN < 1 || $topN > 50)) {
            throw new \InvalidArgumentException('custom_kpi_invalid_top_n');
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

        $this->validate(
            $entite,
            $dimension,
            $metrique,
            $statut,
            $def->getDisplayType(),
            $def->getSortOrder(),
            $def->getColorTheme(),
            $def->getTopN(),
        );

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

        $result = $metrique === 'percentage' ? self::withPct($rows) : array_map(
            static fn (array $r): array => ['groupe' => $r['groupe'], 'count' => (int) $r['n']],
            $rows,
        );

        $result = self::applySort($result, $def->getSortOrder());

        return self::applyTopN($result, $def->getTopN());
    }

    /** @param list<array{groupe: string, count: int, pct?: float}> $rows */
    private static function applySort(array $rows, string $sortOrder): array
    {
        usort($rows, match ($sortOrder) {
            'valueAsc' => static fn (array $a, array $b): int => $a['count'] <=> $b['count'],
            'labelAsc' => static fn (array $a, array $b): int => strcasecmp((string) $a['groupe'], (string) $b['groupe']),
            default    => static fn (array $a, array $b): int => $b['count'] <=> $a['count'],
        });

        return array_values($rows);
    }

    /** @param list<array{groupe: string, count: int, pct?: float}> $rows */
    private static function applyTopN(array $rows, ?int $topN): array
    {
        if ($topN === null || $topN <= 0 || count($rows) <= $topN) {
            return $rows;
        }

        $kept = array_slice($rows, 0, $topN);
        $rest = array_slice($rows, $topN);

        $autres = ['groupe' => 'Autres', 'count' => array_sum(array_column($rest, 'count'))];
        if (isset($rows[0]['pct'])) {
            $autres['pct'] = round(array_sum(array_column($rest, 'pct')), 1);
        }

        $kept[] = $autres;

        return $kept;
    }
}
