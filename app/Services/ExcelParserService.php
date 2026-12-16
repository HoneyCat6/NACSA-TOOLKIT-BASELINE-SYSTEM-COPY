<?php

namespace App\Services;

use App\DataObjects\ParsedAssessment;
use App\Exceptions\TemplateValidationException;
use App\Models\NcsbElement;
use App\Models\NcsbTemplate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;

/**
 * Validates an uploaded workbook against the known NCSB templates and extracts its raw responses (PRD §7.2).
 *
 * The workbook carries no version marker (D-10), so it is matched by structure, the current template first.
 *
 * Score cells inside the workbook are never read — everything is recomputed by ScoringService.
 */
class ExcelParserService
{
    public const UnreadableMessage = 'The file could not be read. Confirm it is an unmodified .xlsx toolkit.';

    /**
     * @param  list<string>  $disabledCodes
     *
     * @throws TemplateValidationException Nothing should be persisted when this is thrown.
     */
    public function parse(string $path, array $disabledCodes = []): ParsedAssessment
    {
        $templates = NcsbTemplate::query()->with('elements')->orderByDesc('is_current')->orderByDesc('id')->get();

        if ($templates->isEmpty()) {
            throw new RuntimeException('Reference data not seeded. Run `php artisan db:seed --class=NcsbElementSeeder`.');
        }

        $sheetNames = $this->sheetNames($path);
        $questionnaire = null;
        $mismatch = null;

        foreach ($templates as $template) {
            try {
                $this->assertSheetsMatch($sheetNames, $template);
                $questionnaire ??= $this->loadQuestionnaire($path);
                $this->assertQuestionsMatch($questionnaire, $template);
                $this->assertElementNamesMatch($questionnaire, $template);
            } catch (TemplateValidationException $exception) {
                $mismatch ??= $exception;

                continue;
            }

            return $this->extract($questionnaire, $template, $disabledCodes);
        }

        throw $mismatch;
    }

    /**
     * @return list<string>
     */
    private function sheetNames(string $path): array
    {
        $reader = new Xlsx;

        try {
            $sheetNames = $reader->canRead($path) ? $reader->listWorksheetNames($path) : null;
        } catch (Throwable $exception) {
            throw new TemplateValidationException(self::UnreadableMessage, previous: $exception);
        }

        if ($sheetNames === null) {
            throw new TemplateValidationException(self::UnreadableMessage);
        }

        return $sheetNames;
    }

    private function loadQuestionnaire(string $path): Worksheet
    {
        $reader = new Xlsx;

        try {
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly([config('ncsb.questionnaire.sheet')]);

            return $reader->load($path)->getSheetByNameOrThrow(config('ncsb.questionnaire.sheet'));
        } catch (Throwable $exception) {
            throw new TemplateValidationException(self::UnreadableMessage, previous: $exception);
        }
    }

    /**
     * D-10 (a): the sheet names must match exactly, with nothing added.
     *
     * @param  list<string>  $sheetNames
     */
    private function assertSheetsMatch(array $sheetNames, NcsbTemplate $template): void
    {
        foreach ($template->layout['sheets'] as $expected) {
            if (! in_array($expected, $sheetNames, true)) {
                throw new TemplateValidationException("Sheet '{$expected}' missing. Upload the unmodified NCSB {$template->version} toolkit.");
            }
        }

        foreach ($sheetNames as $actual) {
            if (! in_array($actual, $template->layout['sheets'], true)) {
                throw new TemplateValidationException("Unexpected sheet '{$actual}'. The workbook has been modified from the NCSB {$template->version} template.");
            }
        }
    }

    /**
     * D-10 (b, c): every question text must sit at its recorded row.
     */
    private function assertQuestionsMatch(Worksheet $questionnaire, NcsbTemplate $template): void
    {
        $column = $template->layout['question_column'];
        $firstRow = $template->elements->first()->first_row;

        foreach ($template->elements as $element) {
            foreach ($element->questions as $offset => $expected) {
                $row = $element->first_row + $offset;

                if ($this->normaliseText($questionnaire->getCell($column.$row)->getValue()) !== $this->normaliseText($expected)) {
                    throw new TemplateValidationException(
                        "Question {$this->questionNumber($row, $firstRow)} (row {$row}) does not match the NCSB {$template->version} template.",
                    );
                }
            }
        }
    }

    /**
     * D-10 (d): each element name must appear at its start row.
     */
    private function assertElementNamesMatch(Worksheet $questionnaire, NcsbTemplate $template): void
    {
        $column = $template->layout['element_column'];

        foreach ($template->elements as $element) {
            $actual = $questionnaire->getCell($column.$element->first_row)->getValue();

            if ($this->normaliseText($actual) !== $this->normaliseText($element->name)) {
                throw new TemplateValidationException(
                    "Element '{$element->name}' not found at row {$element->first_row}. The workbook does not match the NCSB {$template->version} template.",
                );
            }
        }
    }

    /**
     * @param  list<string>  $disabledCodes
     */
    private function extract(Worksheet $questionnaire, NcsbTemplate $template, array $disabledCodes): ParsedAssessment
    {
        $column = $template->layout['response_column'];
        $elements = $template->elements->reject(fn (NcsbElement $element): bool => in_array($element->code, $disabledCodes, true));
        $rawAnswers = [];

        foreach ($elements as $element) {
            foreach (range($element->first_row, $element->last_row) as $row) {
                $cell = $questionnaire->getCell($column.$row);
                $rawAnswers[$element->code][] = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
            }
        }

        return $this->interpretAnswers($elements, $rawAnswers, $template);
    }

    /**
     * Apply the answer rules (D-12 – D-14, FR-13) to raw response cell values.
     *
     * @param  Collection<int, NcsbElement>  $elements  in questionnaire order
     * @param  array<string, list<mixed>>  $rawAnswers  element code => cell values in question order
     * @param  ?NcsbTemplate  $template  the version answered; null means the current one
     */
    public function interpretAnswers(Collection $elements, array $rawAnswers, ?NcsbTemplate $template = null): ParsedAssessment
    {
        $firstRow = ($template?->elements->first() ?? $elements->first())?->first_row ?? 0;
        $responsesByElement = [];
        $unansweredCodes = [];
        $defaultedCellCount = 0;
        $warnings = [];

        foreach ($elements as $element) {
            $answers = [];
            $hasNo = false;
            $hasAnswer = false;
            $blanksBeforeFirstNo = 0;
            $warnedYesAfterNo = false;

            foreach (range($element->first_row, $element->last_row) as $offset => $row) {
                $raw = $this->normaliseText($rawAnswers[$element->code][$offset] ?? null);
                $answer = $this->interpret($raw);

                if ($answer === null && $raw !== '') {
                    $warnings[] = "Question {$this->questionNumber($row, $firstRow)} (row {$row}): \"{$raw}\" is not Yes or No and was treated as No.";
                    $answer = false;
                }

                if ($answer === null) {
                    $blanksBeforeFirstNo += $hasNo ? 0 : 1;
                } else {
                    $hasAnswer = true;

                    // D-13: still counted, as the toolkit's COUNTIF does.
                    if ($answer && $hasNo && ! $warnedYesAfterNo) {
                        $warnings[] = "{$element->code} {$element->name}: \"Yes\" at question {$this->questionNumber($row, $firstRow)} (row {$row}) follows a \"No\". It was counted, but the toolkit expects the remaining questions to be skipped after a \"No\".";
                        $warnedYesAfterNo = true;
                    }

                    $hasNo = $hasNo || ! $answer;
                }

                $answers[] = $answer;
            }

            $responsesByElement[$element->code] = $answers;

            // D-14 / FR-13: a fully blank element is Unanswered and its blanks are not counted as defaulted.
            if ($hasAnswer) {
                $defaultedCellCount += $blanksBeforeFirstNo;
            } else {
                $unansweredCodes[] = $element->code;
            }
        }

        return new ParsedAssessment($responsesByElement, $unansweredCodes, $defaultedCellCount, $warnings, $template);
    }

    /**
     * D-12: "Yes" / "No", case-insensitive and trimmed. Returns null for blank or unrecognised values.
     */
    private function interpret(string $value): ?bool
    {
        return match (Str::lower($value)) {
            'yes' => true,
            'no' => false,
            default => null,
        };
    }

    private function normaliseText(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    private function questionNumber(int $row, int $firstRow): int
    {
        return $row - $firstRow + 1;
    }
}
