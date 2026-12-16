<?php

namespace App\Services;

use App\DataObjects\TemplateDefinition;
use App\Enums\Domain;
use App\Exceptions\TemplateValidationException;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Row;
use PhpOffice\PhpSpreadsheet\Worksheet\RowCellIterator;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads a blank NCSB toolkit of any version into elements, questions, requirements and thresholds (DECISIONS D-71).
 *
 * Columns are found by their headings and thresholds by evaluating the toolkit's own scoring formulas, so a new
 * version may add, remove or reword elements and questions. The three sheets below must keep their names.
 */
class NcsbTemplateReader
{
    private const QuestionnaireSheet = 'CS Baseline Questionnaires';

    private const ModelSheet = 'CS Baseline Model';

    private const ScoringSheet = 'CS Baseline Scoring Dashboard';

    private const HeadingRows = 10;

    private const MaxQuestionsPerElement = 50;

    /**
     * @throws TemplateValidationException
     */
    public function read(string $path): TemplateDefinition
    {
        [$sheetNames, $workbook] = $this->load($path);

        $questionnaire = $workbook->getSheetByName(self::QuestionnaireSheet);
        $columns = $this->headings($questionnaire, [
            'domain' => ['Domain', '/^domain/i'],
            'category' => ['Categories / Aspects', '/^categor/i'],
            'element' => ['Elements', '/^element/i'],
            'description' => ['Description', '/^description/i'],
            'question' => ['Questionnaire', '/^question/i'],
            'response' => ['Response (Yes / No)', '/^response/i'],
        ]);

        $elements = $this->elements($questionnaire, $columns);
        $elements = $this->withThresholds($elements, $workbook->getSheetByName(self::ScoringSheet), $columns['response']);
        $elements = $this->withRequirements($elements, $workbook->getSheetByName(self::ModelSheet));

        return new TemplateDefinition(
            layout: [
                'sheets' => $sheetNames,
                'element_column' => $columns['element'],
                'question_column' => $columns['question'],
                'response_column' => $columns['response'],
            ],
            elements: $elements,
        );
    }

    /**
     * @return array{list<string>, Spreadsheet}
     */
    private function load(string $path): array
    {
        $required = [self::QuestionnaireSheet, self::ModelSheet, self::ScoringSheet];
        $reader = new Xlsx;

        try {
            $sheetNames = $reader->canRead($path) ? $reader->listWorksheetNames($path) : [];
        } catch (Throwable $exception) {
            throw new TemplateValidationException(ExcelParserService::UnreadableMessage, previous: $exception);
        }

        if ($sheetNames === []) {
            throw new TemplateValidationException(ExcelParserService::UnreadableMessage);
        }

        foreach ($required as $sheet) {
            if (! in_array($sheet, $sheetNames, true)) {
                throw new TemplateValidationException("Sheet '{$sheet}' missing. Upload the official blank NCSB toolkit.");
            }
        }

        try {
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly($required);

            return [$sheetNames, $reader->load($path)];
        } catch (Throwable $exception) {
            throw new TemplateValidationException(ExcelParserService::UnreadableMessage, previous: $exception);
        }
    }

    /**
     * Find each heading in the first rows of a sheet.
     *
     * @param  array<string, array{string, string}>  $wanted  key => [heading shown in errors, pattern]
     * @return array<string, int|string> key => column letter, plus `first_row`: the row after the lowest heading
     */
    private function headings(Worksheet $sheet, array $wanted): array
    {
        $found = [];
        $lastHeadingRow = 0;

        foreach ($sheet->getRowIterator(1, min(self::HeadingRows, $sheet->getHighestDataRow())) as $row) {
            foreach ($this->filledCells($row) as $cell) {
                $text = $this->text($cell->getValue());

                foreach ($wanted as $key => [, $pattern]) {
                    if (! isset($found[$key]) && preg_match($pattern, $text) === 1) {
                        $found[$key] = $cell->getColumn();
                        $lastHeadingRow = max($lastHeadingRow, $row->getRowIndex());

                        break;
                    }
                }
            }

            if (count($found) === count($wanted)) {
                return [...$found, 'first_row' => $lastHeadingRow + 1];
            }
        }

        $missing = array_key_first(array_diff_key($wanted, $found));

        throw new TemplateValidationException("Column '{$wanted[$missing][0]}' not found in sheet '{$sheet->getTitle()}'.");
    }

    /**
     * An element starts where its name appears and runs until the next name.
     *
     * @param  array<string, int|string>  $columns
     * @return list<array<string, mixed>>
     */
    private function elements(Worksheet $sheet, array $columns): array
    {
        $elements = [];
        $current = null;
        $seen = [];
        $value = fn (string $key, int $row): string => $this->text($sheet->getCell($columns[$key].$row)->getValue());

        $lastRow = $sheet->getHighestDataRow();

        for ($row = $columns['first_row']; $row <= $lastRow; $row++) {
            $question = $value('question', $row);

            if ($question === '') {
                continue;
            }

            if ($value('response', $row) !== '') {
                throw new TemplateValidationException("Row {$row} already has an answer. Upload the blank toolkit here, or use \"Upload completed toolkit\" for a finished assessment.");
            }

            $name = $value('element', $row);

            if ($name !== '' && $name !== ($elements[$current]['name'] ?? null)) {
                $domain = Domain::tryFrom(Str::upper($value('domain', $row)))
                    ?? throw new TemplateValidationException("Element '{$name}' (row {$row}) has an unknown domain '{$value('domain', $row)}'.");
                $key = $domain->value.'|'.Str::lower($name);

                if (isset($seen[$key])) {
                    throw new TemplateValidationException("Element '{$name}' appears twice in {$domain->value} (row {$row}).");
                }

                $seen[$key] = true;
                $current = count($elements);
                $elements[] = [
                    'domain' => $domain->value,
                    'category' => $value('category', $row),
                    'name' => $name,
                    'description' => $value('description', $row),
                    'first_row' => $row,
                    'last_row' => $row,
                    'question_count' => 0,
                    'questions' => [],
                    'sort_order' => $current + 1,
                ];
            } elseif ($current === null) {
                throw new TemplateValidationException("The question at row {$row} does not belong to an element.");
            } elseif ($row !== $elements[$current]['last_row'] + 1) {
                throw new TemplateValidationException("Element '{$elements[$current]['name']}' has a blank question before row {$row}.");
            }

            $elements[$current]['last_row'] = $row;
            $elements[$current]['question_count']++;
            $elements[$current]['questions'][] = $question;

            if ($elements[$current]['question_count'] > self::MaxQuestionsPerElement) {
                throw new TemplateValidationException("Element '{$elements[$current]['name']}' has more than ".self::MaxQuestionsPerElement.' questions.');
            }
        }

        if ($elements === []) {
            throw new TemplateValidationException("No questions found in sheet '".self::QuestionnaireSheet."'.");
        }

        foreach ($elements as $element) {
            if ($element['category'] === '' || max(mb_strlen($element['category']), mb_strlen($element['name'])) > 255) {
                throw new TemplateValidationException("Element '".Str::limit($element['name'], 80)."' (row {$element['first_row']}) needs a category, and both names must be at most 255 characters.");
            }
        }

        return $elements;
    }

    /**
     * D-15: thresholds come from the Scoring Dashboard formulas, evaluated for every possible Yes-count.
     *
     * @param  list<array<string, mixed>>  $elements
     * @return list<array<string, mixed>>
     */
    private function withThresholds(array $elements, Worksheet $sheet, string $responseColumn): array
    {
        $levelFormulas = $this->levelFormulas($sheet, $responseColumn);

        foreach ($elements as $index => $element) {
            $rule = $levelFormulas["{$element['first_row']}:{$element['last_row']}"]
                ?? throw new TemplateValidationException("No scoring formula found for element '{$element['name']}' (rows {$element['first_row']}–{$element['last_row']}) in sheet '".self::ScoringSheet."'.");

            foreach (range(0, $element['question_count']) as $yesCount) {
                $level = $this->evaluate($rule['formula'], $rule['count_cell'], $yesCount, $element['name']);

                foreach ([1, 2, 3] as $target) {
                    if ($level >= $target) {
                        $elements[$index]["threshold_l{$target}"] ??= $yesCount;
                    }
                }
            }

            if (! isset($elements[$index]['threshold_l1'], $elements[$index]['threshold_l2'], $elements[$index]['threshold_l3'])
                || $elements[$index]['threshold_l1'] === 0) {
                throw new TemplateValidationException("The scoring formula for element '{$element['name']}' does not run from Level 0 to Level 3.");
            }
        }

        return $elements;
    }

    /**
     * Rows of the dashboard hold `COUNTIF(<responses>, "Yes")` and, further right, the formula turning that count into a level.
     *
     * @return array<string, array{count_cell: string, formula: string}> "first:last" response rows => level formula
     */
    private function levelFormulas(Worksheet $sheet, string $responseColumn): array
    {
        $pattern = '/^=\s*COUNTIF\(\s*\'?'.preg_quote(self::QuestionnaireSheet, '/').'\'?!\$?'.$responseColumn.'\$?(\d+):\$?'.$responseColumn.'\$?(\d+)\s*,\s*"Yes"\s*\)$/i';
        $formulas = [];

        foreach ($sheet->getRowIterator() as $row) {
            $range = null;
            $countCell = null;

            foreach ($this->filledCells($row) as $cell) {
                if (! $cell->isFormula()) {
                    continue;
                }

                $formula = trim((string) $cell->getValue());

                if ($countCell === null && preg_match($pattern, $formula, $match) === 1) {
                    $range = "{$match[1]}:{$match[2]}";
                    $countCell = $cell->getCoordinate();
                } elseif ($countCell !== null && preg_match($this->referencePattern($countCell), $formula) === 1) {
                    $formulas[$range] = ['count_cell' => $countCell, 'formula' => $formula];

                    break;
                }
            }
        }

        return $formulas;
    }

    /**
     * The workbook is untrusted: only plain comparisons of the Yes-count are ever handed to the formula engine.
     */
    private function evaluate(string $formula, string $countCell, int $yesCount, string $elementName): int
    {
        $expression = (string) preg_replace($this->referencePattern($countCell), (string) $yesCount, $formula);

        if (preg_match('/^=(?:\b(?:IFS?|AND|OR|TRUE|FALSE)\b|[\d\s.,()<>=+\-])+$/i', $expression) !== 1) {
            throw new TemplateValidationException("The scoring formula for element '{$elementName}' is not a plain Yes-count comparison.");
        }

        try {
            $level = Calculation::getInstance()->calculateFormula($expression);
        } catch (Throwable $exception) {
            throw new TemplateValidationException("The scoring formula for element '{$elementName}' could not be evaluated.", previous: $exception);
        }

        if (! in_array($level, [0, 1, 2, 3], false) || ! is_numeric($level)) {
            throw new TemplateValidationException("The scoring formula for element '{$elementName}' does not return a level from 0 to 3.");
        }

        return (int) $level;
    }

    private function referencePattern(string $cell): string
    {
        preg_match('/^([A-Z]+)(\d+)$/', $cell, $match);

        return '/(?<![A-Z$!])\$?'.$match[1].'\$?'.$match[2].'(?!\d)/i';
    }

    /**
     * Requirement texts are matched by element name; names worded differently in the two sheets are paired in order.
     *
     * @param  list<array<string, mixed>>  $elements
     * @return list<array<string, mixed>>
     */
    private function withRequirements(array $elements, Worksheet $sheet): array
    {
        $columns = $this->headings($sheet, [
            'element' => ['Elements', '/^element/i'],
            'requirement_l1' => ['1 - Basic', '/^1\s*-\s*basic/i'],
            'requirement_l2' => ['2 - Intermediate', '/^2\s*-\s*intermediate/i'],
            'requirement_l3' => ['3 - Advanced', '/^3\s*-\s*advanced/i'],
        ]);

        $rows = [];
        $lastRow = $sheet->getHighestDataRow();

        for ($row = $columns['first_row']; $row <= $lastRow; $row++) {
            $name = Str::lower($this->text($sheet->getCell($columns['element'].$row)->getValue()));

            if ($name !== '') {
                $rows[$row] = $name;
            }
        }

        $matched = [];
        foreach ($elements as $index => $element) {
            $row = array_search(Str::lower($element['name']), $rows, true);

            if ($row !== false) {
                $matched[$index] = $row;
                unset($rows[$row]);
            }
        }

        $unmatched = array_values(array_diff(array_keys($elements), array_keys($matched)));

        if (count($unmatched) !== count($rows)) {
            $subject = $unmatched === [] ? 'lists elements that are not in the questionnaire' : "has no requirements for element '{$elements[$unmatched[0]]['name']}'";

            throw new TemplateValidationException("Sheet '".self::ModelSheet."' {$subject}.");
        }

        foreach (array_keys($rows) as $position => $row) {
            $matched[$unmatched[$position]] = $row;
        }

        foreach ($elements as $index => $element) {
            foreach (['requirement_l1', 'requirement_l2', 'requirement_l3'] as $field) {
                $requirement = $this->lines($sheet->getCell($columns[$field].$matched[$index])->getValue());

                if ($requirement === '') {
                    throw new TemplateValidationException("Sheet '".self::ModelSheet."' has no Level {$field[-1]} requirement for element '{$element['name']}'.");
                }

                $elements[$index][$field] = $requirement;
            }
        }

        return $elements;
    }

    private function filledCells(Row $row): RowCellIterator
    {
        $cells = $row->getCellIterator();
        $cells->setIterateOnlyExistingCells(true);

        return $cells;
    }

    private function text(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    /**
     * Collapse spaces within each line and drop blank lines, keeping the a) b) c) list readable.
     */
    private function lines(mixed $value): string
    {
        return collect(preg_split('/\R/u', (string) $value))
            ->map(fn (string $line): string => $this->text($line))
            ->reject(fn (string $line): bool => $line === '')
            ->implode("\n");
    }
}
