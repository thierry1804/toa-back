<?php

declare(strict_types=1);

namespace App\Domain\PlanPrevention\Service;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Fichiers Excel du mode opératoire : export du tableau avec l'analyse des risques,
 * modèle d'import et lecture de ce modèle (mode opératoire uniquement).
 */
final class ModopSpreadsheet
{
    /** clé => [en-tête, largeur] */
    private const TABLE_COLUMNS = [
        'phase'       => ['Phase', 22],
        'mode'        => ['Mode opératoire', 34],
        'materiel'    => ['Matériel / Outillage', 24],
        'qui'         => ['Qui ?', 18],
        'groupe'      => ['Groupe de risque', 22],
        'sousGroupe'  => ['Sous-groupe', 22],
        'gravite'     => ['Gravité', 9],
        'probabilite' => ['Probabilité', 12],
        'niveau'      => ['Niveau', 9],
        'mesures'     => ['Mesures préventives', 46],
        'residuel'    => ['Risque résiduel', 15],
    ];

    /** colonnes du modèle : clé => [en-tête, largeur, longueur maximale] */
    private const IMPORT_COLUMNS = [
        'libelle'  => ['Phase', 28, 150],
        'tache'    => ['Mode opératoire', 55, 255],
        'materiel' => ['Matériel / Outillage', 34, 255],
        'qui'      => ['Qui ?', 24, 150],
    ];

    private const MAX_ROWS = 500;

    private const TONES = ['low' => ['D4EDDA', '155724'], 'mid' => ['FFE0B2', '8A4B00'], 'high' => ['F8D7DA', '721C24']];

    /** Mêmes paliers qu'à l'écran. */
    public static function tone(int $niveau): string
    {
        return $niveau >= 15 ? 'high' : ($niveau >= 8 ? 'mid' : 'low');
    }

    /** @param list<array<string, int|string|null>> $rows */
    public function table(array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('MODOP et risques');
        $this->header($sheet, array_values(self::TABLE_COLUMNS));

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            foreach (array_keys(self::TABLE_COLUMNS) as $column => $key) {
                $value = $row[$key] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                $cell = Coordinate::stringFromColumnIndex($column + 1) . $line;
                // Type explicite : un texte commençant par « = » ne doit pas devenir une formule.
                $sheet->setCellValueExplicit($cell, $value, is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                if (is_int($value) && ($key === 'niveau' || $key === 'residuel')) {
                    [$background, $color] = self::TONES[self::tone($value)];
                    $style = $sheet->getStyle($cell);
                    $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($background);
                    $style->getFont()->setBold(true)->getColor()->setRGB($color);
                }
            }
        }

        $last = Coordinate::stringFromColumnIndex(count(self::TABLE_COLUMNS)) . (count($rows) + 1);
        $style = $sheet->getStyle('A1:' . $last);
        $style->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $style->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 1);

        return $this->write($spreadsheet);
    }

    public function template(): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Mode opératoire');
        $this->header($sheet, array_values(self::IMPORT_COLUMNS));

        $help = $spreadsheet->createSheet()->setTitle('Mode d\'emploi');
        $help->fromArray([
            ['Remplir la feuille « Mode opératoire », une ligne par mode opératoire.'],
            ['Phase : à saisir sur la première ligne de la phase. Laisser vide pour les lignes suivantes de la même phase.'],
            ['Mode opératoire : obligatoire.'],
            ['Matériel / Outillage et Qui ? : facultatifs.'],
            ['Ne pas renommer ni déplacer les colonnes.'],
        ]);
        $help->getColumnDimension('A')->setWidth(110);
        $spreadsheet->setActiveSheetIndex(0);

        return $this->write($spreadsheet);
    }

    /**
     * @return array{sections: list<array{libelle: string, taches: list<array{tache: string, materiel: string, qui: string}>}>, errors: list<array{line: int, reason: string}>}
     */
    public function parse(string $path): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            // Première feuille : celle du modèle, quelle que soit la feuille active à l'enregistrement.
            $sheet = $reader->load($path)->getSheet(0);
        } catch (\Throwable) {
            throw new UnprocessableEntityHttpException('modop_import_invalid_file');
        }

        if ($sheet->getHighestDataRow() > self::MAX_ROWS + 1) {
            throw new UnprocessableEntityHttpException('modop_import_too_many_rows');
        }

        // Valeurs brutes, sans calcul de formule.
        $data = $sheet->toArray(null, false, false, false);
        $expected = array_column(array_values(self::IMPORT_COLUMNS), 0);
        $header = array_map(static fn ($cell): string => self::normalize((string) $cell), array_slice($data[0] ?? [], 0, count($expected)));
        if ($header !== array_map(self::normalize(...), $expected)) {
            throw new UnprocessableEntityHttpException('modop_import_bad_columns');
        }

        $sections = [];
        $errors = [];
        $current = null;
        foreach (array_slice($data, 1) as $index => $cells) {
            $line = $index + 2;
            $row = [];
            foreach (array_keys(self::IMPORT_COLUMNS) as $column => $key) {
                $row[$key] = trim((string) ($cells[$column] ?? ''));
            }
            if (implode('', $row) === '') {
                continue;
            }

            foreach (self::IMPORT_COLUMNS as $key => [$label, , $max]) {
                if (mb_strlen($row[$key]) > $max) {
                    $errors[] = ['line' => $line, 'reason' => sprintf('« %s » dépasse %d caractères', $label, $max)];
                    continue 2;
                }
            }

            if ($row['libelle'] !== '' && ($current === null || $sections[$current]['libelle'] !== $row['libelle'])) {
                $sections[] = ['libelle' => $row['libelle'], 'taches' => []];
                $current = array_key_last($sections);
            }

            if ($current === null) {
                $errors[] = ['line' => $line, 'reason' => 'Phase manquante'];
                continue;
            }
            if ($row['tache'] === '') {
                $errors[] = ['line' => $line, 'reason' => 'Mode opératoire manquant'];
                continue;
            }

            $sections[$current]['taches'][] = ['tache' => $row['tache'], 'materiel' => $row['materiel'], 'qui' => $row['qui']];
        }

        $sections = array_values(array_filter($sections, static fn (array $section): bool => $section['taches'] !== []));
        if ($sections === [] && $errors === []) {
            throw new UnprocessableEntityHttpException('modop_import_empty');
        }

        return ['sections' => $sections, 'errors' => $errors];
    }

    private static function normalize(string $header): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', $header));
    }

    /** @param list<array{0: string, 1: int}> $columns */
    private function header(Worksheet $sheet, array $columns): void
    {
        foreach ($columns as $index => [$label, $width]) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue($letter . '1', $label);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
        $style = $sheet->getStyle('A1:' . Coordinate::stringFromColumnIndex(count($columns)) . '1');
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F3A5F');
        $sheet->freezePane('A2');
    }

    private function write(Spreadsheet $spreadsheet): string
    {
        ob_start();
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');

        return (string) ob_get_clean();
    }
}
