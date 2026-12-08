<?php

declare(strict_types=1);

namespace App\Domain\PermitTravail\Service;

use App\Domain\PlanPrevention\Entity\PlanPrevention;
use App\Domain\User\Entity\User;

/**
 * Plans utilisables pour un permis : les profils TOA les voient tous ; les
 * autres seulement ceux créés par un utilisateur de leur entreprise.
 */
final class PlanEntrepriseRule
{
    private const ROLES_TOUS_PLANS = ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_DIRECTION', 'ROLE_HSE', 'ROLE_CHEF_PROJET'];

    public static function allows(User $user, PlanPrevention $plan): bool
    {
        if (array_intersect(self::ROLES_TOUS_PLANS, $user->getRoles()) !== []) {
            return true;
        }

        $userEntreprise = $user->getEntreprise()?->getId();
        $planEntreprise = $plan->getCreatedBy()?->getEntreprise()?->getId();

        return $userEntreprise !== null && $planEntreprise !== null && (string) $userEntreprise === (string) $planEntreprise;
    }
}
