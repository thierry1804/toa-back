<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Dashboard\Service;

use App\Domain\Dashboard\Service\CustomKpiRegistry;
use PHPUnit\Framework\TestCase;

class CustomKpiRegistryTest extends TestCase
{
    public function testValidEntityIsAccepted(): void
    {
        $this->assertTrue(CustomKpiRegistry::isValidEntity('permit_travail'));
        $this->assertTrue(CustomKpiRegistry::isValidEntity('plan_prevention'));
        $this->assertTrue(CustomKpiRegistry::isValidEntity('intervention'));
    }

    public function testUnknownEntityIsRejected(): void
    {
        $this->assertFalse(CustomKpiRegistry::isValidEntity('user'));
        $this->assertFalse(CustomKpiRegistry::isValidEntity('1=1; DROP TABLE permit_travail;'));
    }

    public function testValidDimensionIsAccepted(): void
    {
        $this->assertTrue(CustomKpiRegistry::isValidDimension('permit_travail', 'processus'));
        $this->assertTrue(CustomKpiRegistry::isValidDimension('permit_travail', 'entreprise'));
    }

    public function testDimensionNotAvailableOnEntityIsRejected(): void
    {
        // "process" n'existe que sur plan_prevention, pas sur permit_travail
        $this->assertFalse(CustomKpiRegistry::isValidDimension('permit_travail', 'process'));
        $this->assertFalse(CustomKpiRegistry::isValidDimension('intervention', 'processus'));
    }

    public function testValidMetricIsAccepted(): void
    {
        $this->assertTrue(CustomKpiRegistry::isValidMetric('count'));
        $this->assertTrue(CustomKpiRegistry::isValidMetric('percentage'));
    }

    public function testUnknownMetricIsRejected(): void
    {
        $this->assertFalse(CustomKpiRegistry::isValidMetric('sum'));
        $this->assertFalse(CustomKpiRegistry::isValidMetric(''));
    }

    public function testValidStatutIsAcceptedForItsEntity(): void
    {
        $this->assertTrue(CustomKpiRegistry::isValidStatut('permit_travail', 'CLOTURE'));
        $this->assertTrue(CustomKpiRegistry::isValidStatut('plan_prevention', 'VALIDE_HSE'));
    }

    public function testStatutFromAnotherEntityIsRejected(): void
    {
        $this->assertFalse(CustomKpiRegistry::isValidStatut('intervention', 'CLOTURE'));
        $this->assertFalse(CustomKpiRegistry::isValidStatut('permit_travail', "VALIDE'; --"));
    }

    public function testRequiresEntrepriseJoinOnlyForEntrepriseDimension(): void
    {
        $this->assertTrue(CustomKpiRegistry::requiresEntrepriseJoin('permit_travail', 'entreprise'));
        $this->assertFalse(CustomKpiRegistry::requiresEntrepriseJoin('permit_travail', 'processus'));
    }

    public function testOptionsArrayListsAllEntitiesAndTheirDimensions(): void
    {
        $options = CustomKpiRegistry::toOptionsArray();

        $this->assertSame(['permit_travail', 'plan_prevention', 'intervention'], $options['entities']);
        $this->assertContains('processus', $options['dimensions']['permit_travail']);
        $this->assertContains('CLOTURE', $options['statuts']['permit_travail']);
        $this->assertSame(['table', 'bar', 'pie', 'line', 'area', 'donut'], $options['displayTypes']);
        $this->assertSame(['valueDesc', 'valueAsc', 'labelAsc'], $options['sortOrders']);
        $this->assertSame(['default', 'ocean', 'sunset', 'forest', 'mono'], $options['colorThemes']);
    }

    public function testValidDisplayTypeIsAccepted(): void
    {
        $this->assertTrue(CustomKpiRegistry::isValidDisplayType('table'));
        $this->assertTrue(CustomKpiRegistry::isValidDisplayType('bar'));
        $this->assertTrue(CustomKpiRegistry::isValidDisplayType('pie'));
        $this->assertTrue(CustomKpiRegistry::isValidDisplayType('line'));
        $this->assertTrue(CustomKpiRegistry::isValidDisplayType('area'));
        $this->assertTrue(CustomKpiRegistry::isValidDisplayType('donut'));
    }

    public function testUnknownDisplayTypeIsRejected(): void
    {
        $this->assertFalse(CustomKpiRegistry::isValidDisplayType('scatter'));
        $this->assertFalse(CustomKpiRegistry::isValidDisplayType(''));
    }

    public function testValidSortOrderIsAccepted(): void
    {
        $this->assertTrue(CustomKpiRegistry::isValidSortOrder('valueDesc'));
        $this->assertTrue(CustomKpiRegistry::isValidSortOrder('valueAsc'));
        $this->assertTrue(CustomKpiRegistry::isValidSortOrder('labelAsc'));
    }

    public function testUnknownSortOrderIsRejected(): void
    {
        $this->assertFalse(CustomKpiRegistry::isValidSortOrder('random'));
    }

    public function testValidColorThemeIsAccepted(): void
    {
        $this->assertTrue(CustomKpiRegistry::isValidColorTheme('default'));
        $this->assertTrue(CustomKpiRegistry::isValidColorTheme('ocean'));
    }

    public function testUnknownColorThemeIsRejected(): void
    {
        $this->assertFalse(CustomKpiRegistry::isValidColorTheme('rainbow'));
    }
}
