<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Service;

/**
 * Helpers de construction de WHERE partages par les services de KPI du
 * dashboard (requetes SQL brutes, colonnes toujours fournies par du code,
 * jamais construites depuis une entree utilisateur).
 */
trait DashboardFilterTrait
{
    /**
     * Builds WHERE fragments + params for a date column.
     * Returns [conditions[], params[]]
     */
    private function dateFilter(
        string $alias,
        string $col,
        ?string $periode,
        ?\DateTimeImmutable $dateDebut,
        ?\DateTimeImmutable $dateFin,
    ): array {
        $conds  = [];
        $params = [];

        if ($periode !== null && $periode !== '') {
            $conds[]           = "TO_CHAR({$alias}.{$col}, 'YYYY-MM') = :periode";
            $params['periode'] = $periode;
        } else {
            if ($dateDebut !== null) {
                $conds[]             = "{$alias}.{$col} >= :dateDebut";
                $params['dateDebut'] = $dateDebut->format('Y-m-d');
            }
            if ($dateFin !== null) {
                $conds[]           = "{$alias}.{$col} <= :dateFin";
                $params['dateFin'] = $dateFin->format('Y-m-d 23:59:59');
            }
        }

        return [$conds, $params];
    }

    private function siteFilter(string $alias, ?string $codeSite): array
    {
        if ($codeSite === null || $codeSite === '') {
            return [[], []];
        }

        return [
            ["{$alias}.code_site = :codeSite"],
            ['codeSite' => $codeSite],
        ];
    }

    private function buildWhere(array ...$filters): array
    {
        $conds  = [];
        $params = [];
        foreach ($filters as [$c, $p]) {
            array_push($conds, ...$c);
            $params += $p;
        }
        $sql = $conds !== [] ? ('WHERE ' . implode(' AND ', $conds)) : '';

        return [$sql, $params];
    }

    /** @param list<array{groupe: string, n: int|string}> $rows */
    private static function withPct(array $rows): array
    {
        $total = array_sum(array_map(static fn (array $r): int => (int) $r['n'], $rows));

        return array_map(
            static fn (array $r): array => [
                'groupe' => $r['groupe'],
                'count'  => (int) $r['n'],
                'pct'    => $total > 0 ? round((int) $r['n'] / $total * 100, 1) : 0.0,
            ],
            $rows,
        );
    }
}
