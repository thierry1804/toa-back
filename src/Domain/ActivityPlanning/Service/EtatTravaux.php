<?php

declare(strict_types=1);

namespace App\Domain\ActivityPlanning\Service;

use App\Domain\ActivityPlanning\Entity\ActivityPlanning;
use App\Domain\PermitTravail\Enum\StatutPermitTravail;

/**
 * État des travaux d'un site. Le statut de la planification change rarement : l'avancement réel
 * se lit surtout sur les permis du site.
 */
final class EtatTravaux
{
    private const PERMIS_CLOS = [StatutPermitTravail::CLOTURE, StatutPermitTravail::PV_VALIDE];

    private const PERMIS_AUTORISES = [
        StatutPermitTravail::VALIDE,
        StatutPermitTravail::VALIDE_HSE,
        StatutPermitTravail::EN_COURS,
        StatutPermitTravail::PV_REFUSE,
    ];

    /**
     * @param list<StatutPermitTravail> $permis statuts des permis du site pour ces travaux
     *
     * @return 'planifie'|'en_cours'|'cloture'|'annule'|'stand_by'|'brouillon'
     */
    public static function de(?string $statutPlanification, array $permis): string
    {
        if ($statutPlanification === ActivityPlanning::STATUS_ANNULE) {
            return 'annule';
        }
        if ($statutPlanification === ActivityPlanning::STATUS_STAND_BY) {
            return 'stand_by';
        }
        if ($statutPlanification === ActivityPlanning::STATUS_VALIDE) {
            return 'cloture';
        }

        // Un brouillon de permis ne dit rien de l'avancement.
        $engages = array_filter($permis, static fn (StatutPermitTravail $s): bool => $s !== StatutPermitTravail::BROUILLON);
        $clos = array_filter($engages, static fn (StatutPermitTravail $s): bool => in_array($s, self::PERMIS_CLOS, true));

        if ($engages !== [] && count($clos) === count($engages)) {
            return 'cloture';
        }

        $commences = $clos !== []
            || array_filter($engages, static fn (StatutPermitTravail $s): bool => in_array($s, self::PERMIS_AUTORISES, true)) !== [];

        if ($commences || $statutPlanification === ActivityPlanning::STATUS_EN_COURS) {
            return 'en_cours';
        }

        return $statutPlanification === ActivityPlanning::STATUS_BROUILLON ? 'brouillon' : 'planifie';
    }
}
