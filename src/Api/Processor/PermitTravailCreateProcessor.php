<?php

declare(strict_types=1);

namespace App\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\Entreprise\Service\AgentProjetScope;
use App\Domain\PermitTravail\Entity\PermitTravail;
use App\Domain\PermitTravail\Entity\PermitTravailGroupe;
use App\Domain\PermitTravail\Enum\ProcessusPermitTravail;
use App\Domain\PermitTravail\Enum\StatutPermitTravail;
use App\Domain\PermitTravail\Enum\TypePermitTravail;
use App\Domain\PermitTravail\Repository\PermitTravailGroupeRepository;
use App\Domain\PermitTravail\Service\PlanEntrepriseRule;
use App\Domain\PlanPrevention\Enum\StatutPlanPrevention;
use App\Domain\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Uid\Uuid;

final class PermitTravailCreateProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
        private readonly EntityManagerInterface $entityManager,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly PermitTravailGroupeRepository $groupeRepository,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly AgentProjetScope $agentScope,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof PermitTravail) {
            return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User) {
            throw new UnprocessableEntityHttpException('user_not_authenticated');
        }

        // Un agent rattaché à un sous-traitant ne crée que sur ses projets : le
        // voter lui refuserait ensuite la consultation du permis.
        if (!$this->agentScope->allows($user, $data->getPlanPrevention()?->getPlanificationId())) {
            throw new AccessDeniedHttpException('permit_travail.projet_non_affecte');
        }

        $planChoisi = $data->getPlanPrevention();
        if ($planChoisi !== null && !PlanEntrepriseRule::allows($user, $planChoisi)) {
            throw new AccessDeniedHttpException('permit_travail.plan_autre_entreprise');
        }

        // RG2: planPrevention must be VALIDE_HSE unless processus is MAINTENANCE
        if ($data->getProcessus() !== ProcessusPermitTravail::MAINTENANCE) {
            $plan = $data->getPlanPrevention();
            if ($plan === null) {
                throw new UnprocessableEntityHttpException('permit_travail.plan_prevention_required');
            }
            if ($plan->getStatut() !== StatutPlanPrevention::VALIDE_HSE) {
                throw new UnprocessableEntityHttpException('permit_travail.plan_prevention_not_valide_hse');
            }
        }

        // Rattachement à un Général, validé avant de persister quoi que ce soit
        // — sinon une demande bloquée laisserait un permis orphelin en BROUILLON.
        // Nouveau site : le Général du couple site/plan est imposé. Autres
        // processus : rattachement facultatif, demandé via permisGeneralId.
        $isNouveauSite = $data->getProcessus() === ProcessusPermitTravail::NOUVEAU_SITE;
        $groupe = null;
        $general = null;

        if ($isNouveauSite) {
            $groupe = $this->validateNouveauSiteGroupe($data);
            $general = $groupe?->getPermitGeneral();
        } elseif ($data->getPermisGeneralId() !== null) {
            $general = $this->validatePermisGeneral($data);
            $groupe = $this->groupeRepository->findByPermit($general);
            $this->assertPlaceLibre($groupe, $data);
        }

        $data->setReference($general !== null
            ? $this->referenceAssociee($general, $data->getType())
            : $this->generateReference($data->getType()));
        $data->setStatut(StatutPermitTravail::BROUILLON);
        $data->setCreatedBy($user);

        $result = $this->persistProcessor->process($data, $operation, $uriVariables, $context);

        if ($isNouveauSite || $general !== null) {
            $this->attachGroupe($data, $user, $groupe, $general);
        }

        return $result;
    }

    private function generateReference(?TypePermitTravail $type): string
    {
        $year = (int) date('Y');

        // Numérotation commune aux trois types : PTW, PTWH et PTWE.
        $result = $this->entityManager->getConnection()->fetchOne(
            "SELECT MAX(CAST(SUBSTRING(reference FROM '\d{4}/PTW[HE]?-TOA-(\d{4})') AS INTEGER))
             FROM permit_travail
             WHERE reference LIKE :pattern",
            ['pattern' => $year . '/PTW%-TOA-%'],
        );

        $next = (($result === null || $result === false) ? 0 : (int) $result) + 1;

        return sprintf('%d/%s-TOA-%04d', $year, $this->prefixe($type), $next);
    }

    /** Un permis rattaché reprend le numéro de son Général (2026/PTWH-TOA-0067). */
    private function referenceAssociee(PermitTravail $general, ?TypePermitTravail $type): string
    {
        return str_replace('/PTW-', '/' . $this->prefixe($type) . '-', (string) $general->getReferenceOrigine());
    }

    private function prefixe(?TypePermitTravail $type): string
    {
        return match ($type) {
            TypePermitTravail::HAUTEUR    => 'PTWH',
            TypePermitTravail::ELECTRIQUE => 'PTWE',
            default                       => 'PTW',
        };
    }

    private function validatePermisGeneral(PermitTravail $permit): PermitTravail
    {
        $id = (string) $permit->getPermisGeneralId();
        $general = Uuid::isValid($id) ? $this->entityManager->find(PermitTravail::class, $id) : null;

        if (
            !$general instanceof PermitTravail
            || $permit->getType() === TypePermitTravail::GENERAL
            || $general->getType() !== TypePermitTravail::GENERAL
            || $general->getCodeSite() !== $permit->getCodeSite()
            || $general->getPlanPrevention() !== $permit->getPlanPrevention()
            || !$this->authorizationChecker->isGranted('PERMIT_TRAVAIL_VIEW', $general)
        ) {
            throw new UnprocessableEntityHttpException('permit_travail.permis_general_invalide');
        }

        return $general;
    }

    private function assertPlaceLibre(?PermitTravailGroupe $groupe, PermitTravail $permit): void
    {
        if ($groupe?->getPermitSpecialise($permit->getType()) !== null) {
            throw new UnprocessableEntityHttpException('permit_travail.groupe_complet');
        }
    }

    private function validateNouveauSiteGroupe(PermitTravail $permit): ?PermitTravailGroupe
    {
        $groupe = $this->groupeRepository->findByCodeSiteAndPlan(
            $permit->getCodeSite(),
            $permit->getPlanPrevention(),
        );

        if ($permit->getType() === TypePermitTravail::GENERAL) {
            if ($groupe !== null) {
                throw new UnprocessableEntityHttpException('permit_travail.general_deja_existant');
            }

            return null;
        }

        // ELECTRIQUE/HAUTEUR : le permis Général doit obligatoirement avoir
        // été demandé au préalable sur ce couple site/plan.
        if ($groupe === null || $groupe->getPermitGeneral() === null) {
            throw new UnprocessableEntityHttpException('permit_travail.general_required_first');
        }

        $this->assertPlaceLibre($groupe, $permit);

        return $groupe;
    }

    private function attachGroupe(PermitTravail $permit, User $user, ?PermitTravailGroupe $groupe, ?PermitTravail $general): void
    {
        if ($groupe === null) {
            $groupe = new PermitTravailGroupe();
            $groupe->setCodeSite($permit->getCodeSite());
            $groupe->setPlanPrevention($permit->getPlanPrevention());
            $groupe->setPermitGeneral($general ?? $permit);
            $groupe->setCreatedBy($user);
            $this->entityManager->persist($groupe);
        }

        if ($permit->getType() !== TypePermitTravail::GENERAL) {
            $groupe->attachSpecialise($permit);
        }

        $this->entityManager->flush();
        $permit->setGroupeTransient($groupe);
    }
}
