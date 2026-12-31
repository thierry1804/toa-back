<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Entity;

use App\Domain\Dashboard\Repository\CustomKpiDefinitionRepository;
use App\Domain\User\Entity\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Definition d'un KPI personnalise cree par un utilisateur (Admin/CP/HSE)
 * depuis le constructeur du dashboard. L'entite/dimension/statut ne sont
 * jamais utilises directement en SQL : CustomKpiQueryService les revalide
 * contre CustomKpiRegistry avant tout calcul.
 */
#[ORM\Entity(repositoryClass: CustomKpiDefinitionRepository::class)]
#[ORM\Table(name: 'custom_kpi_definition')]
class CustomKpiDefinition
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\Column(length: 255)]
    private string $label = '';

    #[ORM\Column(length: 50)]
    private string $entite = '';

    #[ORM\Column(length: 50)]
    private string $dimension = '';

    #[ORM\Column(length: 20)]
    private string $metrique = 'count';

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $statutFiltre = null;

    #[ORM\Column(length: 20)]
    private string $displayType = 'table';

    #[ORM\Column(length: 20)]
    private string $sortOrder = 'valueDesc';

    #[ORM\Column(nullable: true)]
    private ?int $topN = null;

    #[ORM\Column(length: 20)]
    private string $colorTheme = 'default';

    #[ORM\Column]
    private bool $showDataLabels = false;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $createdBy = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getEntite(): string
    {
        return $this->entite;
    }

    public function setEntite(string $entite): static
    {
        $this->entite = $entite;

        return $this;
    }

    public function getDimension(): string
    {
        return $this->dimension;
    }

    public function setDimension(string $dimension): static
    {
        $this->dimension = $dimension;

        return $this;
    }

    public function getMetrique(): string
    {
        return $this->metrique;
    }

    public function setMetrique(string $metrique): static
    {
        $this->metrique = $metrique;

        return $this;
    }

    public function getStatutFiltre(): ?string
    {
        return $this->statutFiltre;
    }

    public function setStatutFiltre(?string $statutFiltre): static
    {
        $this->statutFiltre = $statutFiltre;

        return $this;
    }

    public function getDisplayType(): string
    {
        return $this->displayType;
    }

    public function setDisplayType(string $displayType): static
    {
        $this->displayType = $displayType;

        return $this;
    }

    public function getSortOrder(): string
    {
        return $this->sortOrder;
    }

    public function setSortOrder(string $sortOrder): static
    {
        $this->sortOrder = $sortOrder;

        return $this;
    }

    public function getTopN(): ?int
    {
        return $this->topN;
    }

    public function setTopN(?int $topN): static
    {
        $this->topN = $topN;

        return $this;
    }

    public function getColorTheme(): string
    {
        return $this->colorTheme;
    }

    public function setColorTheme(string $colorTheme): static
    {
        $this->colorTheme = $colorTheme;

        return $this;
    }

    public function isShowDataLabels(): bool
    {
        return $this->showDataLabels;
    }

    public function setShowDataLabels(bool $showDataLabels): static
    {
        $this->showDataLabels = $showDataLabels;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
