<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Dashboard\Service;

use App\Domain\Dashboard\Service\CustomKpiQueryService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class CustomKpiQueryServiceTest extends TestCase
{
    private CustomKpiQueryService $service;

    protected function setUp(): void
    {
        $this->service = new CustomKpiQueryService($this->createMock(EntityManagerInterface::class));
    }

    public function testAcceptsAWhitelistedCombination(): void
    {
        $this->service->validate('permit_travail', 'processus', 'count', null);
        $this->service->validate('permit_travail', 'statut', 'percentage', 'CLOTURE');
        $this->addToAssertionCount(2);
    }

    public function testRejectsUnknownEntity(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_entite');
        $this->service->validate('user', 'id', 'count', null);
    }

    public function testRejectsDimensionNotInWhitelist(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_dimension');
        $this->service->validate('permit_travail', '1=1', 'count', null);
    }

    public function testRejectsDimensionFromAnotherEntity(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_dimension');
        $this->service->validate('intervention', 'processus', 'count', null);
    }

    public function testRejectsUnknownMetric(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_metrique');
        $this->service->validate('permit_travail', 'processus', 'sum', null);
    }

    public function testRejectsStatutNotRealEnumCase(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_statut');
        $this->service->validate('permit_travail', 'processus', 'count', "CLOTURE'; DROP TABLE permit_travail; --");
    }

    public function testAcceptsAWhitelistedDisplayType(): void
    {
        $this->service->validate('permit_travail', 'processus', 'count', null, 'bar');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'pie');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'line');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'area');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'donut');
        $this->addToAssertionCount(5);
    }

    public function testRejectsUnknownDisplayType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_display_type');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'scatter');
    }

    public function testAcceptsAWhitelistedSortOrderAndColorTheme(): void
    {
        $this->service->validate('permit_travail', 'processus', 'count', null, 'bar', 'valueAsc', 'ocean');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'bar', 'labelAsc', 'sunset');
        $this->addToAssertionCount(2);
    }

    public function testRejectsUnknownSortOrder(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_sort_order');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'bar', 'random');
    }

    public function testRejectsUnknownColorTheme(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_color_theme');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'bar', 'valueDesc', 'rainbow');
    }

    public function testRejectsTopNOutOfRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_kpi_invalid_top_n');
        $this->service->validate('permit_travail', 'processus', 'count', null, 'bar', 'valueDesc', 'default', 0);
    }

    public function testAcceptsTopNWithinRange(): void
    {
        $this->service->validate('permit_travail', 'processus', 'count', null, 'bar', 'valueDesc', 'default', 5);
        $this->addToAssertionCount(1);
    }
}
