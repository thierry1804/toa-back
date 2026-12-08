<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Processor;

use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Api\Processor\PermitTravailCreateProcessor;
use App\Api\Processor\PermitTravailValiderProcessor;
use App\Domain\Entreprise\Entity\Entreprise;
use App\Domain\Entreprise\Service\AgentProjetScope;
use App\Domain\PermitTravail\Entity\PermitTravail;
use App\Domain\PermitTravail\Entity\PermitTravailGroupe;
use App\Domain\PermitTravail\Enum\ProcessusPermitTravail;
use App\Domain\PermitTravail\Enum\StatutPermitTravail;
use App\Domain\PermitTravail\Enum\TypePermitTravail;
use App\Domain\PermitTravail\Repository\PermitTravailGroupeRepository;
use App\Domain\PermitTravail\Service\PermitTravailConsultationGuard;
use App\Domain\PermitTravail\Service\PermitTravailNotificationService;
use App\Domain\PlanPrevention\Entity\PlanPrevention;
use App\Domain\PlanPrevention\Enum\StatutPlanPrevention;
use App\Domain\User\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Uid\Uuid;

class PermitTravailAssociesTest extends TestCase
{
    private PlanPrevention $plan;
    private bool $projetAffecte = true;
    private Entreprise $entrepriseAgent;

    protected function setUp(): void
    {
        $this->entrepriseAgent = $this->entreprise();
        $this->plan = (new PlanPrevention())
            ->setStatut(StatutPlanPrevention::VALIDE_HSE)
            ->setCreatedBy((new User())->setEntreprise($this->entrepriseAgent));
    }

    public function testStandaloneReferenceCarriesTheTypeLetter(): void
    {
        $permit = $this->permit(TypePermitTravail::HAUTEUR, ProcessusPermitTravail::MAINTENANCE);

        $this->create($permit);

        self::assertSame(date('Y') . '/PTWH-TOA-0068', $permit->getReference());
        self::assertNull($permit->getGroupeId());
    }

    public function testAssociatedPermitsShareTheGeneralNumber(): void
    {
        $general = $this->permit(TypePermitTravail::GENERAL, ProcessusPermitTravail::MAINTENANCE, '2026/PTW-TOA-0067');
        $groupe = (new PermitTravailGroupe())->setPermitGeneral($general);

        foreach (['PTWH' => TypePermitTravail::HAUTEUR, 'PTWE' => TypePermitTravail::ELECTRIQUE] as $prefix => $type) {
            $permit = $this->permit($type, ProcessusPermitTravail::MAINTENANCE);
            $permit->setPermisGeneralId($general->getId()?->toRfc4122());

            $this->create($permit, $general, $groupe);

            self::assertSame('2026/' . $prefix . '-TOA-0067', $permit->getReference());
            self::assertSame($permit, $groupe->getPermitSpecialise($type));
        }
    }

    public function testRefusesASecondPermitOfTheSameType(): void
    {
        $general = $this->permit(TypePermitTravail::GENERAL, ProcessusPermitTravail::NOUVEAU_SITE, '2026/PTW-TOA-0067');
        $groupe = (new PermitTravailGroupe())
            ->setPermitGeneral($general)
            ->attachSpecialise($this->permit(TypePermitTravail::HAUTEUR, ProcessusPermitTravail::NOUVEAU_SITE));

        $this->expectExceptionMessage('permit_travail.groupe_complet');

        $this->create($this->permit(TypePermitTravail::HAUTEUR, ProcessusPermitTravail::NOUVEAU_SITE), $general, $groupe);
    }

    public function testRefusesAGeneralFromAnotherSite(): void
    {
        $general = $this->permit(TypePermitTravail::GENERAL, ProcessusPermitTravail::MAINTENANCE, '2026/PTW-TOA-0067');
        $general->setCodeSite('AUTRE');
        $permit = $this->permit(TypePermitTravail::HAUTEUR, ProcessusPermitTravail::MAINTENANCE);
        $permit->setPermisGeneralId($general->getId()?->toRfc4122());

        $this->expectExceptionMessage('permit_travail.permis_general_invalide');

        $this->create($permit, $general);
    }

    public function testNouveauSiteGeneralIsNotValidatedWithoutASubmittedAssociate(): void
    {
        $general = $this->permit(TypePermitTravail::GENERAL, ProcessusPermitTravail::NOUVEAU_SITE);
        $general->setStatut(StatutPermitTravail::SOUMIS);
        $groupe = (new PermitTravailGroupe())
            ->setPermitGeneral($general)
            ->attachSpecialise($this->permit(TypePermitTravail::HAUTEUR, ProcessusPermitTravail::NOUVEAU_SITE));

        $this->expectExceptionMessage('permit_travail.permis_associe_requis_avant_validation');

        $this->validate($general, $groupe);
    }

    public function testNouveauSiteGeneralIsValidatedOnceAnAssociateIsSubmitted(): void
    {
        $general = $this->permit(TypePermitTravail::GENERAL, ProcessusPermitTravail::NOUVEAU_SITE);
        $general->setStatut(StatutPermitTravail::SOUMIS);
        $hauteur = $this->permit(TypePermitTravail::HAUTEUR, ProcessusPermitTravail::NOUVEAU_SITE);
        $hauteur->setStatut(StatutPermitTravail::SOUMIS);

        $this->validate($general, (new PermitTravailGroupe())->setPermitGeneral($general)->attachSpecialise($hauteur));

        self::assertSame(StatutPermitTravail::VALIDE_HSE, $general->getStatut());
    }

    public function testRefusesCreationOnAProjectNotAssignedToTheAgent(): void
    {
        $this->projetAffecte = false;

        $this->expectExceptionMessage('permit_travail.projet_non_affecte');

        $this->create($this->permit(TypePermitTravail::GENERAL, ProcessusPermitTravail::MAINTENANCE));
    }

    public function testRefusesCreationOnAnotherCompanyPlan(): void
    {
        $this->plan->setCreatedBy((new User())->setEntreprise($this->entreprise()));

        $this->expectExceptionMessage('permit_travail.plan_autre_entreprise');

        $this->create($this->permit(TypePermitTravail::GENERAL, ProcessusPermitTravail::MAINTENANCE));
    }

    private function entreprise(): Entreprise
    {
        $entreprise = new Entreprise();
        $property = new \ReflectionProperty(Entreprise::class, 'id');
        $property->setValue($entreprise, (string) $property->getType() === '?int' ? random_int(1, 1000000) : Uuid::v7());

        return $entreprise;
    }

    private function create(PermitTravail $permit, ?PermitTravail $general = null, ?PermitTravailGroupe $groupe = null): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(67);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('find')->willReturn($general);

        $groupes = $this->createStub(PermitTravailGroupeRepository::class);
        $groupes->method('findByCodeSiteAndPlan')->willReturn($groupe);
        $groupes->method('findByPermit')->willReturn($groupe);

        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);

        $scope = $this->createStub(AgentProjetScope::class);
        $scope->method('allows')->willReturn($this->projetAffecte);

        (new PermitTravailCreateProcessor(
            $this->createStub(ProcessorInterface::class),
            $entityManager,
            $this->tokenStorage(),
            $groupes,
            $authorization,
            $scope,
        ))->process($permit, new Post());
    }

    private function validate(PermitTravail $permit, PermitTravailGroupe $groupe): void
    {
        $groupes = $this->createStub(PermitTravailGroupeRepository::class);
        $groupes->method('findByPermit')->willReturn($groupe);

        (new PermitTravailValiderProcessor(
            $this->createStub(EntityManagerInterface::class),
            $this->tokenStorage(),
            new RequestStack(),
            $this->createStub(PermitTravailNotificationService::class),
            $this->createStub(PermitTravailConsultationGuard::class),
            $groupes,
        ))->process($permit, new Post());
    }

    private function tokenStorage(): TokenStorageInterface
    {
        $user = (new User())->setEmail('agent@toa.local')->setEntreprise($this->entrepriseAgent);
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $storage = $this->createStub(TokenStorageInterface::class);
        $storage->method('getToken')->willReturn($token);

        return $storage;
    }

    private function permit(TypePermitTravail $type, ProcessusPermitTravail $processus, ?string $reference = null): PermitTravail
    {
        $permit = new PermitTravail();
        $permit->setType($type);
        $permit->setProcessus($processus);
        $permit->setCodeSite('SITE-1');
        $permit->setPlanPrevention($this->plan);
        if ($reference !== null) {
            $permit->setReference($reference);
        }
        (new \ReflectionProperty(PermitTravail::class, 'id'))->setValue($permit, Uuid::v7());

        return $permit;
    }
}
