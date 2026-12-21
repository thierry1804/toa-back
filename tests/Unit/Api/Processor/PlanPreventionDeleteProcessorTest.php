<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Processor;

use ApiPlatform\Metadata\Delete;
use App\Api\Processor\PlanPreventionDeleteProcessor;
use App\Domain\PermitTravail\Entity\PermitTravail;
use App\Domain\PermitTravail\Entity\PermitTravailGroupe;
use App\Domain\PlanPrevention\Entity\DocumentPrevention;
use App\Domain\PlanPrevention\Entity\PlanPrevention;
use App\Domain\PlanPrevention\Enum\TypeDocumentPrevention;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Uid\Uuid;

class PlanPreventionDeleteProcessorTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private FilesystemOperator&MockObject $storage;
    private PlanPreventionDeleteProcessor $processor;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->storage = $this->createMock(FilesystemOperator::class);

        $this->entityManager
            ->method('wrapInTransaction')
            ->willReturnCallback(static fn(callable $fn) => $fn());

        $this->processor = new PlanPreventionDeleteProcessor($this->entityManager, $this->storage);
    }

    public function testDeletesIsolatedBrouillonAndItsFiles(): void
    {
        $plan = $this->buildPlan();
        $this->addDocument($plan, 'prevention/1/doc.pdf');
        $this->mockLinkedCounts(0, 0);

        $this->entityManager->expects($this->once())->method('remove')->with($plan);
        $this->entityManager->expects($this->once())->method('flush');
        $this->storage->expects($this->once())->method('delete')->with('prevention/1/doc.pdf');

        $result = $this->processor->process($plan, new Delete());

        $this->assertNull($result);
    }

    public function testRefusesDeletionWhenPermitIsLinked(): void
    {
        $plan = $this->buildPlan();
        $this->mockLinkedCounts(1, 0);

        $this->entityManager->expects($this->never())->method('remove');
        $this->storage->expects($this->never())->method('delete');

        $this->expectException(ConflictHttpException::class);
        $this->processor->process($plan, new Delete());
    }

    public function testRefusesDeletionWhenGroupeIsLinked(): void
    {
        $plan = $this->buildPlan();
        $this->mockLinkedCounts(0, 1);

        $this->entityManager->expects($this->never())->method('remove');
        $this->storage->expects($this->never())->method('delete');

        $this->expectException(ConflictHttpException::class);
        $this->processor->process($plan, new Delete());
    }

    private function mockLinkedCounts(int $permitCount, int $groupeCount): void
    {
        $permitRepo = $this->createMock(EntityRepository::class);
        $permitRepo->method('count')->willReturn($permitCount);

        $groupeRepo = $this->createMock(EntityRepository::class);
        $groupeRepo->method('count')->willReturn($groupeCount);

        $this->entityManager->method('getRepository')->willReturnCallback(
            fn(string $class) => match ($class) {
                PermitTravail::class => $permitRepo,
                PermitTravailGroupe::class => $groupeRepo,
                default => throw new \LogicException("Unexpected repository: {$class}"),
            },
        );
    }

    private function addDocument(PlanPrevention $plan, string $filePath): void
    {
        $document = new DocumentPrevention();
        $document->setType(TypeDocumentPrevention::PLAN_URGENCE);
        $document->setFilePath($filePath);
        $document->setMimeType('application/pdf');
        $document->setUploadedAt(new \DateTimeImmutable());
        $plan->addDocument($document);
    }

    private function buildPlan(): PlanPrevention
    {
        $plan = new PlanPrevention();

        $reflection = new \ReflectionProperty(PlanPrevention::class, 'id');
        $reflection->setValue($plan, Uuid::v7());

        return $plan;
    }
}
