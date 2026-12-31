<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Service;

use App\Domain\Intervention\Enum\StatutIntervention;
use App\Domain\PermitTravail\Enum\StatutPermitTravail;
use App\Domain\PlanPrevention\Enum\StatutPlanPrevention;

/**
 * Listes blanches pour le constructeur de KPI personnalises : une entite,
 * une dimension ou un statut choisis cote front ne sont JAMAIS injectes tels
 * quels dans du SQL — ils doivent exister dans ces tableaux, qui seuls
 * fournissent les noms de colonnes/expressions reellement utilises.
 */
final class CustomKpiRegistry
{
    public const ENTITIES = [
        'permit_travail'  => ['table' => 'permit_travail', 'alias' => 'pt', 'dateColumn' => 'created_at', 'statutEnum' => StatutPermitTravail::class],
        'plan_prevention' => ['table' => 'plan_prevention', 'alias' => 'pp', 'dateColumn' => 'created_at', 'statutEnum' => StatutPlanPrevention::class],
        'intervention'    => ['table' => 'intervention', 'alias' => 'iv', 'dateColumn' => 'created_at', 'statutEnum' => StatutIntervention::class],
    ];

    private const ENTREPRISE_EXPR = "COALESCE(e.nom, 'Non renseignee')";

    public const DIMENSIONS = [
        'permit_travail' => [
            'processus'  => 'pt.processus',
            'statut'     => 'pt.statut',
            'type'       => 'pt.type',
            'codeSite'   => 'pt.code_site',
            'entreprise' => self::ENTREPRISE_EXPR,
        ],
        'plan_prevention' => [
            'statut'           => 'pp.statut',
            'typeIntervention' => 'pp.type_intervention',
            'codeSite'         => 'pp.code_site',
            'process'          => 'pp.process',
            'entreprise'       => self::ENTREPRISE_EXPR,
        ],
        'intervention' => [
            'statut'     => 'iv.statut',
            'entreprise' => self::ENTREPRISE_EXPR,
        ],
    ];

    public const METRICS = ['count', 'percentage'];

    public const DISPLAY_TYPES = ['table', 'bar', 'pie', 'line', 'area', 'donut'];

    public const SORT_ORDERS = ['valueDesc', 'valueAsc', 'labelAsc'];

    public const COLOR_THEMES = ['default', 'ocean', 'sunset', 'forest', 'mono'];

    public static function isValidEntity(string $entite): bool
    {
        return isset(self::ENTITIES[$entite]);
    }

    public static function isValidDimension(string $entite, string $dimension): bool
    {
        return isset(self::DIMENSIONS[$entite][$dimension]);
    }

    public static function isValidMetric(string $metrique): bool
    {
        return in_array($metrique, self::METRICS, true);
    }

    public static function isValidDisplayType(string $displayType): bool
    {
        return in_array($displayType, self::DISPLAY_TYPES, true);
    }

    public static function isValidSortOrder(string $sortOrder): bool
    {
        return in_array($sortOrder, self::SORT_ORDERS, true);
    }

    public static function isValidColorTheme(string $colorTheme): bool
    {
        return in_array($colorTheme, self::COLOR_THEMES, true);
    }

    public static function isValidStatut(string $entite, string $statut): bool
    {
        if (!self::isValidEntity($entite)) {
            return false;
        }
        /** @var class-string<\BackedEnum> $enumClass */
        $enumClass = self::ENTITIES[$entite]['statutEnum'];
        foreach ($enumClass::cases() as $case) {
            if ($case->value === $statut) {
                return true;
            }
        }

        return false;
    }

    public static function requiresEntrepriseJoin(string $entite, string $dimension): bool
    {
        return $dimension === 'entreprise' && self::isValidDimension($entite, $dimension);
    }

    /** @return array{entities: list<string>, dimensions: array<string, list<string>>, statuts: array<string, list<string>>} */
    public static function toOptionsArray(): array
    {
        $dimensions = [];
        foreach (self::DIMENSIONS as $entite => $dims) {
            $dimensions[$entite] = array_keys($dims);
        }

        $statuts = [];
        foreach (self::ENTITIES as $entite => $config) {
            /** @var class-string<\BackedEnum> $enumClass */
            $enumClass       = $config['statutEnum'];
            $statuts[$entite] = array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enumClass::cases());
        }

        return [
            'entities'     => array_keys(self::ENTITIES),
            'dimensions'   => $dimensions,
            'statuts'      => $statuts,
            'displayTypes' => self::DISPLAY_TYPES,
            'sortOrders'   => self::SORT_ORDERS,
            'colorThemes'  => self::COLOR_THEMES,
        ];
    }
}
