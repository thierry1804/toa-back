<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\ActivityPlanning\Service;

use App\Domain\ActivityPlanning\Service\EtatTravaux;
use App\Domain\PermitTravail\Enum\StatutPermitTravail as P;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EtatTravauxTest extends TestCase
{
    /** @return iterable<string, array{?string, list<P>, string}> */
    public static function cas(): iterable
    {
        yield 'sans permis' => ['planifie', [], 'planifie'];
        yield 'permis en brouillon ou soumis' => ['planifie', [P::BROUILLON, P::SOUMIS], 'planifie'];
        yield 'permis validé' => ['planifie', [P::VALIDE_HSE], 'en_cours'];
        yield 'un permis clos, un autre en attente' => ['planifie', [P::CLOTURE, P::SOUMIS], 'en_cours'];
        yield 'tous les permis engagés clos' => ['planifie', [P::CLOTURE, P::PV_VALIDE, P::BROUILLON], 'cloture'];
        yield 'planification validée' => ['valide', [], 'cloture'];
        yield 'planification annulée' => ['annule', [P::CLOTURE], 'annule'];
        yield 'planification en attente' => ['stand_by', [P::VALIDE_HSE], 'stand_by'];
        yield 'permis sans planification' => [null, [P::EN_COURS], 'en_cours'];
    }

    /** @param list<P> $permis */
    #[DataProvider('cas')]
    public function testEtat(?string $planification, array $permis, string $attendu): void
    {
        $this->assertSame($attendu, EtatTravaux::de($planification, $permis));
    }
}
