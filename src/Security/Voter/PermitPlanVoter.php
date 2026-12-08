<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Domain\Entreprise\Service\AgentProjetScope;
use App\Domain\PermitTravail\Entity\PermitTravail;
use App\Domain\PermitTravail\Service\PlanEntrepriseRule;
use App\Domain\User\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** Droit de rattacher un permis au plan de prévention qu'il désigne. */
final class PermitPlanVoter extends Voter
{
    public const ATTRIBUTE = 'PERMIT_TRAVAIL_PLAN';

    public function __construct(private readonly AgentProjetScope $agentScope)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ATTRIBUTE && $subject instanceof PermitTravail;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $plan = $subject->getPlanPrevention();

        return $this->agentScope->allows($user, $plan?->getPlanificationId())
            && ($plan === null || PlanEntrepriseRule::allows($user, $plan));
    }
}
