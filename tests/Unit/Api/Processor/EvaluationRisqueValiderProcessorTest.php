<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Processor;

use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Api\Processor\EvaluationRisqueValiderProcessor;
use App\Domain\Intervention\Entity\Intervention;
use App\Domain\Intervention\Enum\StatutIntervention;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class EvaluationRisqueValiderProcessorTest extends TestCase
{
    private const DANGER = [
        'dangers' => 'Chute', 'moyensMaitrise' => 'Harnais',
        'evaluationPreliminaire' => 'rouge', 'evaluationFinale' => 'vert',
    ];

    public function testYesValidatesTheEvaluation(): void
    {
        $intervention = $this->valider(['dangersMaitrises' => true, 'evaluationDangers' => [self::DANGER]]);

        $this->assertSame(StatutIntervention::EVALUATION_COMPLETE, $intervention->getStatut());
        $this->assertTrue($intervention->getDangersMaitrises());
        $this->assertNull($intervention->getEvaluationDangers());
    }

    public function testNoKeepsTheDangerEvaluation(): void
    {
        $intervention = $this->valider(['dangersMaitrises' => false, 'evaluationDangers' => [self::DANGER]]);

        $this->assertFalse($intervention->getDangersMaitrises());
        $this->assertSame([self::DANGER], $intervention->getEvaluationDangers());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refus(): iterable
    {
        yield 'sans réponse' => [[], 'intervention.dangers_reponse_requise'];
        yield 'Non sans évaluation' => [['dangersMaitrises' => false], 'intervention.evaluation_dangers_requise'];
        yield 'évaluation incomplète' => [
            ['dangersMaitrises' => false, 'evaluationDangers' => [['moyensMaitrise' => ''] + self::DANGER]],
            'intervention.evaluation_dangers_incomplete',
        ];
        yield 'risque non réduit' => [
            ['dangersMaitrises' => false, 'evaluationDangers' => [['evaluationFinale' => 'rouge'] + self::DANGER]],
            'intervention.evaluation_sans_reduction',
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('refus')]
    public function testIncompleteAnswerIsRejected(array $body, string $error): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage($error);

        $this->valider($body);
    }

    public function testRunningInterventionIsNotSentBack(): void
    {
        $this->expectExceptionMessage('intervention.evaluation_deja_validee');

        $this->valider(['dangersMaitrises' => true], (new Intervention())->setStatut(StatutIntervention::EN_COURS));
    }

    /** @param array<string, mixed> $body */
    private function valider(array $body, ?Intervention $intervention = null): Intervention
    {
        $intervention ??= new Intervention();
        $requests = new RequestStack();
        $requests->push(new Request(content: (string) json_encode($body)));
        $persist = $this->createStub(ProcessorInterface::class);
        $persist->method('process')->willReturnArgument(0);

        return (new EvaluationRisqueValiderProcessor($this->createStub(EntityManagerInterface::class), $requests, $persist))
            ->process($intervention, new Post());
    }
}
