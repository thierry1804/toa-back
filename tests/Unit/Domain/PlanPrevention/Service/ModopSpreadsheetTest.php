<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\PlanPrevention\Service;

use App\Domain\PlanPrevention\Service\ModopSpreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ModopSpreadsheetTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
    }

    public function testFilledTemplateIsReadBackAsPhases(): void
    {
        $path = $this->fill($this->save((new ModopSpreadsheet())->template()), [
            ['Préparation', 'Baliser la zone', 'Rubalise', 'Chef d\'équipe'],
            ['', 'Vérifier les EPI', '', ''],
            ['', '', '', ''],
            ['Montage', 'Monter l\'antenne', 'Poulie', 'Cordiste'],
        ]);

        $result = (new ModopSpreadsheet())->parse($path);

        $this->assertSame([], $result['errors']);
        $this->assertSame(['Préparation', 'Montage'], array_column($result['sections'], 'libelle'));
        $this->assertSame(['Baliser la zone', 'Vérifier les EPI'], array_column($result['sections'][0]['taches'], 'tache'));
        $this->assertSame('Cordiste', $result['sections'][1]['taches'][0]['qui']);
    }

    public function testInvalidLinesAreReportedWithTheirNumber(): void
    {
        $path = $this->fill($this->save((new ModopSpreadsheet())->template()), [
            ['', 'Sans phase', '', ''],
            ['Montage', '', 'Poulie', ''],
            ['', str_repeat('x', 256), '', ''],
        ]);

        $result = (new ModopSpreadsheet())->parse($path);

        $this->assertSame([2, 3, 4], array_column($result['errors'], 'line'));
        $this->assertSame([], $result['sections']);
    }

    public function testFileWithOtherColumnsIsRejected(): void
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([['Code', 'Nom'], ['a', 'b']]);
        $path = $this->tempFile();
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('modop_import_bad_columns');

        (new ModopSpreadsheet())->parse($path);
    }

    public function testTableColoursRiskLevelsAndNeverWritesFormulas(): void
    {
        $content = (new ModopSpreadsheet())->table([
            ['phase' => '=1+1', 'niveau' => 15, 'residuel' => 8],
            ['phase' => 'B', 'niveau' => 7, 'residuel' => null],
        ]);

        $sheet = IOFactory::createReader('Xlsx')->load($this->save($content))->getActiveSheet();

        $this->assertSame('s', $sheet->getCell('A2')->getDataType());
        $this->assertSame('F8D7DA', $sheet->getStyle('I2')->getFill()->getStartColor()->getRGB());
        $this->assertSame('FFE0B2', $sheet->getStyle('K2')->getFill()->getStartColor()->getRGB());
        $this->assertSame('D4EDDA', $sheet->getStyle('I3')->getFill()->getStartColor()->getRGB());
    }

    /** @param list<list<string>> $rows */
    private function fill(string $path, array $rows): string
    {
        $spreadsheet = IOFactory::createReader('Xlsx')->load($path);
        $spreadsheet->getSheet(0)->fromArray($rows, null, 'A2');
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        return $path;
    }

    private function save(string $content): string
    {
        $path = $this->tempFile();
        file_put_contents($path, $content);

        return $path;
    }

    private function tempFile(): string
    {
        return $this->files[] = (string) tempnam(sys_get_temp_dir(), 'modop');
    }
}
