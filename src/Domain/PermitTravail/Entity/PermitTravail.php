<?php

declare(strict_types=1);

namespace App\Domain\PermitTravail\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Api\Processor\PermitTravailCreateProcessor;
use App\Api\Processor\PermitTravailDeleteProcessor;
use App\Api\Processor\PermitTravailRefuserProcessor;
use App\Api\Processor\PermitTravailResoumettreProcessor;
use App\Api\Processor\PermitTravailSoumettreProcessor;
use App\Api\Processor\PermitTravailValiderProcessor;
use App\Api\Processor\PvRefuserProcessor;
use App\Api\Processor\PvValiderProcessor;
use App\Domain\PermitTravail\Enum\ProcessusPermitTravail;
use App\Domain\PermitTravail\Enum\StatutPermitTravail;
use App\Domain\PermitTravail\Enum\TypePermitTravail;
use App\Domain\PermitTravail\Repository\PermitTravailRepository;
use App\Domain\Intervention\Entity\Intervention;
use App\Domain\PlanPrevention\Entity\PlanPrevention;
use App\Domain\User\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PermitTravailRepository::class)]
#[ORM\Table(name: '`permit_travail`')]
#[ORM\HasLifecycleCallbacks]
#[ApiFilter(SearchFilter::class, properties: ['statut' => 'exact', 'codeSite' => 'exact', 'typePermis' => 'exact', 'planPrevention' => 'exact'])]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/permits-travail',
            security: "is_granted('PERMIT_TRAVAIL_VIEW')",
            order: ['createdAt' => 'DESC'],
        ),
        new Post(
            uriTemplate: '/permits-travail',
            security: "is_granted('PERMIT_TRAVAIL_CREATE')",
            processor: PermitTravailCreateProcessor::class,
        ),
        new Get(
            uriTemplate: '/permits-travail/{id}',
            requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'],
            security: "is_granted('PERMIT_TRAVAIL_VIEW', object)",
        ),
        new Patch(
            uriTemplate: '/permits-travail/{id}',
            requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'],
            security: "is_granted('PERMIT_TRAVAIL_EDIT', object)",
            // Contrôle sur l'objet modifié : interdit de déplacer un permis vers un projet non affecté.
            securityPostDenormalize: "is_granted('PERMIT_TRAVAIL_VIEW', object) and (previous_object.getPlanPrevention() === object.getPlanPrevention() or is_granted('PERMIT_TRAVAIL_PLAN', object))",
        ),
        new Delete(
            uriTemplate: '/permits-travail/{id}',
            requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'],
            security: "is_granted('PERMIT_TRAVAIL_DELETE', object)",
            processor: PermitTravailDeleteProcessor::class,
            description: 'Supprime un permis de travail en BROUILLON appartenant à l\'utilisateur connecté. '
                . 'Pour un processus "Nouveau site", supprimer le permis Général supprime aussi ses permis '
                . 'Hauteur/Électrique en brouillon ; la suppression est refusée (409) si l\'un d\'eux '
                . 'n\'est plus en BROUILLON, ou (403) s\'il appartient à un autre utilisateur.',
            openapi: new OpenApiOperation(
                summary: 'Supprime un permis de travail en brouillon',
                description: 'Supprime un permis de travail, uniquement si son statut est BROUILLON et que '
                    . 'l\'utilisateur connecté en est le créateur (sauf rôle avec bypass, ex. HSE/admin). '
                    . 'Pour un processus "Nouveau site", supprimer le permis Général supprime dans la même '
                    . 'transaction ses permis Hauteur/Électrique : si l\'un d\'eux n\'est plus en BROUILLON, '
                    . 'la requête échoue en 409 ; s\'il appartient à un autre utilisateur, elle échoue en 403. '
                    . 'Supprimer un permis Hauteur/Électrique ne supprime que lui. Les documents associés (fichiers et lignes en '
                    . 'base) sont supprimés avec le(s) permis.',
            ),
        ),
        new Post(
            uriTemplate: '/permits-travail/{id}/soumettre',
            read: true,
            deserialize: false,
            security: "is_granted('PERMIT_TRAVAIL_SUBMIT', object)",
            processor: PermitTravailSoumettreProcessor::class,
            name: 'permit_travail_soumettre',
        ),
        new Post(
            uriTemplate: '/permits-travail/{id}/valider',
            read: true,
            deserialize: false,
            security: "is_granted('PERMIT_TRAVAIL_VALIDER_HSE', object)",
            processor: PermitTravailValiderProcessor::class,
            name: 'permit_travail_valider',
        ),
        new Post(
            uriTemplate: '/permits-travail/{id}/refuser',
            read: true,
            deserialize: false,
            security: "is_granted('PERMIT_TRAVAIL_REFUSER_HSE', object)",
            processor: PermitTravailRefuserProcessor::class,
            name: 'permit_travail_refuser',
        ),
        new Post(
            uriTemplate: '/permits-travail/{id}/resoumettre',
            read: true,
            deserialize: false,
            security: "is_granted('PERMIT_TRAVAIL_RESOUMETTRE', object)",
            processor: PermitTravailResoumettreProcessor::class,
            name: 'permit_travail_resoumettre',
        ),
        new Post(
            uriTemplate: '/permits-travail/{id}/pv/valider',
            read: true,
            deserialize: false,
            security: "is_granted('PERMIT_TRAVAIL_PV_VALIDER', object)",
            processor: PvValiderProcessor::class,
            name: 'permit_travail_pv_valider',
        ),
        new Post(
            uriTemplate: '/permits-travail/{id}/pv/refuser',
            read: true,
            deserialize: false,
            security: "is_granted('PERMIT_TRAVAIL_PV_REFUSER', object)",
            processor: PvRefuserProcessor::class,
            name: 'permit_travail_pv_refuser',
        ),
    ],
    normalizationContext: ['groups' => ['permit_travail:read']],
    denormalizationContext: ['groups' => ['permit_travail:write']],
)]
class PermitTravail
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['permit_travail:read', 'intervention:read'])]
    private ?Uuid $id = null;

    #[ORM\Column(length: 255, unique: true)]
    #[Groups(['permit_travail:read', 'intervention:read'])]
    private ?string $reference = null;

    #[ORM\Column(length: 100)]
    #[Groups(['permit_travail:read', 'permit_travail:write', 'intervention:read'])]
    #[Assert\NotBlank(message: 'code_site_required')]
    #[Assert\NotNull(message: 'code_site_required')]
    private ?string $codeSite = null;

    #[ORM\ManyToOne(targetEntity: PlanPrevention::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['permit_travail:read', 'permit_travail:write'])]
    private ?PlanPrevention $planPrevention = null;

    #[SerializedName('typePermis')]
    #[ORM\Column(length: 50, enumType: TypePermitTravail::class)]
    #[Groups(['permit_travail:read', 'permit_travail:write'])]
    #[Assert\NotNull(message: 'type_required')]
    private ?TypePermitTravail $type = null;

    #[ORM\Column(length: 50, enumType: ProcessusPermitTravail::class)]
    #[Groups(['permit_travail:read', 'permit_travail:write'])]
    #[Assert\NotNull(message: 'processus_required')]
    private ?ProcessusPermitTravail $processus = null;

    #[ORM\Column(length: 50, enumType: StatutPermitTravail::class)]
    #[Groups(['permit_travail:read'])]
    private StatutPermitTravail $statut = StatutPermitTravail::BROUILLON;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['permit_travail:read', 'permit_travail:write', 'intervention:read'])]
    private ?string $descriptionTravaux = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['permit_travail:read', 'permit_travail:write', 'intervention:read'])]
    private ?\DateTimeImmutable $dateDebutPrevue = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['permit_travail:read', 'permit_travail:write', 'intervention:read'])]
    private ?\DateTimeImmutable $dateFinPrevue = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['permit_travail:read'])]
    private ?\DateTimeImmutable $notificationExpirationEnvoyeeAt = null;

    #[ORM\Column]
    #[Groups(['permit_travail:read', 'permit_travail:write'])]
    private bool $engagementAccepte = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['permit_travail:read'])]
    private ?\DateTimeImmutable $engagementAccepteAt = null;

    /**
     * Liste des dangers évalués pour ce permis (formulaire en champs
     * répéteurs) : chaque entrée porte son propre couple danger / moyens de
     * maîtrise avec ses évaluations préliminaire et finale.
     *
     * @var list<array{dangers: ?string, moyensMaitrise: ?string, evaluationPreliminaire: ?string, evaluationFinale: ?string}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['permit_travail:read', 'permit_travail:write'])]
    private ?array $dangers = null;

    /**
     * Installations et matériels utilisés (Permis Général, Nouveau site
     * uniquement) : chaque ligne porte sa description, ses conditions
     * d'utilisation et l'id du document photo qui lui est associé.
     *
     * @var list<array{description: ?string, conditionsUtilisation: ?string, photoDocumentId: ?string}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['permit_travail:read', 'permit_travail:write'])]
    private ?array $installations = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['permit_travail:read'])]
    private ?\DateTimeImmutable $soumisAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['permit_travail:read'])]
    private ?\DateTimeImmutable $validatedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['permit_travail:read', 'intervention:read'])]
    private ?User $createdBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['permit_travail:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['permit_travail:read'])]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\OneToMany(
        targetEntity: PermitTravailDocument::class,
        mappedBy: 'permitTravail',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
        fetch: 'EXTRA_LAZY',
    )]
    #[Groups(['permit_travail:read'])]
    private Collection $documents;

    #[ORM\OneToMany(
        targetEntity: DecisionHsePermitTravail::class,
        mappedBy: 'permitTravail',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
        fetch: 'EXTRA_LAZY',
    )]
    #[Groups(['permit_travail:read'])]
    private Collection $decisionsHse;

    #[ORM\OneToMany(
        targetEntity: VersionPermitTravail::class,
        mappedBy: 'permitTravail',
        cascade: ['remove'],
        fetch: 'EXTRA_LAZY',
        orphanRemoval: false,
    )]
    #[ORM\OrderBy(['numeroVersion' => 'ASC'])]
    #[Groups(['permit_travail:read'])]
    private Collection $versions;

    #[ORM\OneToOne(targetEntity: Intervention::class, mappedBy: 'permitTravail', fetch: 'EXTRA_LAZY')]
    private ?Intervention $intervention = null;

    /** R-24 : permis renouvelé — un renouvellement est un nouveau permis lié à l'origine. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'permis_origine_id', nullable: true, onDelete: 'SET NULL')]
    private ?self $permisOrigine = null;

    /** R-24 : rang du renouvellement (1 pour R1, 2 pour R2…), null pour un permis d'origine. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Groups(['permit_travail:read', 'intervention:read'])]
    private ?int $numeroRenouvellement = null;

    #[ORM\OneToOne(mappedBy: 'permitGeneral', targetEntity: PermitTravailGroupe::class)]
    private ?PermitTravailGroupe $groupeAsGeneral = null;

    #[ORM\OneToOne(mappedBy: 'permitHauteur', targetEntity: PermitTravailGroupe::class)]
    private ?PermitTravailGroupe $groupeAsHauteur = null;

    #[ORM\OneToOne(mappedBy: 'permitElectrique', targetEntity: PermitTravailGroupe::class)]
    private ?PermitTravailGroupe $groupeAsElectrique = null;

    private ?PermitTravailGroupe $groupeTransient = null;

    /** Saisie à la création : Général auquel rattacher ce permis Hauteur ou Électrique (non persisté). */
    #[Groups(['permit_travail:write'])]
    private ?string $permisGeneralId = null;

    public function __construct()
    {
        $this->documents    = new ArrayCollection();
        $this->decisionsHse = new ArrayCollection();
        $this->versions     = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(string $reference): static
    {
        $this->reference = $reference;

        return $this;
    }

    public function getCodeSite(): ?string
    {
        return $this->codeSite;
    }

    public function setCodeSite(string $codeSite): static
    {
        $this->codeSite = $codeSite;

        return $this;
    }

    public function getPlanPrevention(): ?PlanPrevention
    {
        return $this->planPrevention;
    }

    public function setPlanPrevention(?PlanPrevention $planPrevention): static
    {
        $this->planPrevention = $planPrevention;

        return $this;
    }

    public function getType(): ?TypePermitTravail
    {
        return $this->type;
    }

    public function setType(TypePermitTravail $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getProcessus(): ?ProcessusPermitTravail
    {
        return $this->processus;
    }

    public function setProcessus(ProcessusPermitTravail $processus): static
    {
        $this->processus = $processus;

        return $this;
    }

    public function getStatut(): StatutPermitTravail
    {
        return $this->statut;
    }

    public function setStatut(StatutPermitTravail $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getDescriptionTravaux(): ?string
    {
        return $this->descriptionTravaux;
    }

    public function setDescriptionTravaux(?string $descriptionTravaux): static
    {
        $this->descriptionTravaux = $descriptionTravaux;

        return $this;
    }

    public function getDateDebutPrevue(): ?\DateTimeImmutable
    {
        return $this->dateDebutPrevue;
    }

    public function setDateDebutPrevue(?\DateTimeImmutable $dateDebutPrevue): static
    {
        $this->dateDebutPrevue = $dateDebutPrevue;

        return $this;
    }

    public function getDateFinPrevue(): ?\DateTimeImmutable
    {
        return $this->dateFinPrevue;
    }

    public function setDateFinPrevue(?\DateTimeImmutable $dateFinPrevue): static
    {
        $this->dateFinPrevue = $dateFinPrevue;

        return $this;
    }

    public function getNotificationExpirationEnvoyeeAt(): ?\DateTimeImmutable
    {
        return $this->notificationExpirationEnvoyeeAt;
    }

    public function setNotificationExpirationEnvoyeeAt(?\DateTimeImmutable $notificationExpirationEnvoyeeAt): static
    {
        $this->notificationExpirationEnvoyeeAt = $notificationExpirationEnvoyeeAt;

        return $this;
    }

    public function isEngagementAccepte(): bool
    {
        return $this->engagementAccepte;
    }

    public function setEngagementAccepte(bool $engagementAccepte): static
    {
        $this->engagementAccepte = $engagementAccepte;

        return $this;
    }

    public function getEngagementAccepteAt(): ?\DateTimeImmutable
    {
        return $this->engagementAccepteAt;
    }

    public function setEngagementAccepteAt(?\DateTimeImmutable $engagementAccepteAt): static
    {
        $this->engagementAccepteAt = $engagementAccepteAt;

        return $this;
    }

    /** @return list<array{dangers: ?string, moyensMaitrise: ?string, evaluationPreliminaire: ?string, evaluationFinale: ?string}> */
    public function getDangers(): array
    {
        return $this->dangers ?? [];
    }

    /** @param list<array{dangers: ?string, moyensMaitrise: ?string, evaluationPreliminaire: ?string, evaluationFinale: ?string}>|null $dangers */
    public function setDangers(?array $dangers): static
    {
        $this->dangers = $dangers;

        return $this;
    }

    /** @return list<array{description: ?string, conditionsUtilisation: ?string, photoDocumentId: ?string}> */
    public function getInstallations(): array
    {
        return $this->installations ?? [];
    }

    /** @param list<array{description: ?string, conditionsUtilisation: ?string, photoDocumentId: ?string}>|null $installations */
    public function setInstallations(?array $installations): static
    {
        $this->installations = $installations;

        return $this;
    }

    public function getSoumisAt(): ?\DateTimeImmutable
    {
        return $this->soumisAt;
    }

    public function setSoumisAt(?\DateTimeImmutable $soumisAt): static
    {
        $this->soumisAt = $soumisAt;

        return $this;
    }

    public function getValidatedAt(): ?\DateTimeImmutable
    {
        return $this->validatedAt;
    }

    public function setValidatedAt(?\DateTimeImmutable $validatedAt): static
    {
        $this->validatedAt = $validatedAt;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getDocuments(): Collection
    {
        return $this->documents;
    }

    #[Groups(['permit_travail:read'])]
    public function isTousDocumentsConsultes(): bool
    {
        foreach ($this->documents as $document) {
            if (!$document->isNonApplicable() && $document->getConsultedAt() === null) {
                return false;
            }
        }

        return true;
    }

    public function addDocument(PermitTravailDocument $document): static
    {
        if (!$this->documents->contains($document)) {
            $this->documents->add($document);
            $document->setPermitTravail($this);
        }

        return $this;
    }

    public function getDecisionsHse(): Collection
    {
        return $this->decisionsHse;
    }

    public function addDecisionHse(DecisionHsePermitTravail $decision): static
    {
        if (!$this->decisionsHse->contains($decision)) {
            $this->decisionsHse->add($decision);
            $decision->setPermitTravail($this);
        }

        return $this;
    }

    public function getVersions(): Collection
    {
        return $this->versions;
    }

    public function addVersion(VersionPermitTravail $version): static
    {
        if (!$this->versions->contains($version)) {
            $this->versions->add($version);
            $version->setPermitTravail($this);
        }

        return $this;
    }

    #[Groups(['permit_travail:read'])]
    public function getPlanPreventionId(): ?string
    {
        return $this->planPrevention?->getId()?->toRfc4122();
    }

    // Nom conservé pour la compatibilité de l'API ; renvoie en réalité le
    // typeIntervention du plan de prévention (Nouveau site vs les 4 autres
    // processus regroupés), qui est le champ pertinent pour
    // PermitDocumentRequirementResolver — pas le nom libre du projet.
    #[Groups(['permit_travail:read'])]
    public function getPlanProcess(): ?string
    {
        return $this->planPrevention?->getTypeIntervention();
    }

    #[Groups(['permit_travail:read'])]
    public function getIntervention(): ?Intervention
    {
        return $this->intervention;
    }

    public function getPermisOrigine(): ?self
    {
        return $this->permisOrigine;
    }

    public function setPermisOrigine(?self $permisOrigine): static
    {
        $this->permisOrigine = $permisOrigine;

        return $this;
    }

    #[Groups(['permit_travail:read'])]
    public function getPermisOrigineId(): ?string
    {
        return $this->permisOrigine?->getId()?->toRfc4122();
    }

    public function getNumeroRenouvellement(): ?int
    {
        return $this->numeroRenouvellement;
    }

    public function setNumeroRenouvellement(?int $numeroRenouvellement): static
    {
        $this->numeroRenouvellement = $numeroRenouvellement;

        return $this;
    }

    /** Référence du permis d'origine, sans suffixe de renouvellement (R1, R2…). */
    public function getReferenceOrigine(): ?string
    {
        return $this->reference === null ? null : preg_replace('/-R\d+$/', '', $this->reference);
    }

    public function getInterventionId(): ?string
    {
        return $this->intervention?->getId()?->toRfc4122();
    }

    #[Groups(['permit_travail:read'])]
    public function getGroupeId(): ?string
    {
        return $this->getGroupe()?->getId()?->toRfc4122();
    }

    private function getGroupe(): ?PermitTravailGroupe
    {
        return $this->groupeAsGeneral ?? $this->groupeAsHauteur ?? $this->groupeAsElectrique ?? $this->groupeTransient;
    }

    public function getPermisGeneralId(): ?string
    {
        return $this->permisGeneralId;
    }

    public function setPermisGeneralId(?string $permisGeneralId): static
    {
        $this->permisGeneralId = $permisGeneralId;

        return $this;
    }

    #[Groups(['permit_travail:read'])]
    public function getPermitsGroupe(): array
    {
        $groupe = $this->getGroupe();
        if ($groupe === null) {
            return [];
        }

        $myId = $this->id?->toRfc4122();
        $result = [];

        foreach ($groupe->getPermits() as $companion) {
            if ($companion->getId()?->toRfc4122() === $myId) {
                continue;
            }
            $result[] = [
                'id'        => $companion->getId()?->toRfc4122(),
                'reference' => $companion->getReference(),
                'typePermis' => $companion->getType()?->value,
                'statut'    => $companion->getStatut()->value,
                'documents' => [],
            ];
        }

        return $result;
    }

    public function setGroupeTransient(?PermitTravailGroupe $groupe): void
    {
        $this->groupeTransient = $groupe;
    }

    #[ORM\PrePersist]
    public function setCreatedAtValue(): void
    {
        if (null === $this->createdAt) {
            $this->createdAt = new \DateTimeImmutable();
        }
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
