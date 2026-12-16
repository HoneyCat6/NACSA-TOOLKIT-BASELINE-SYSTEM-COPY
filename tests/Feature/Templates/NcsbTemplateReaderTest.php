<?php

namespace Tests\Feature\Templates;

use App\Exceptions\TemplateValidationException;
use App\Services\NcsbTemplateReader;
use Closure;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ToolkitWorkbook;
use Tests\TestCase;

class NcsbTemplateReaderTest extends TestCase
{
    /**
     * The hand-checked v1.4 reference data (PRD Appendix A) is the known answer for what the reader must find.
     */
    public function test_reads_the_official_toolkit_exactly_as_the_reference_data(): void
    {
        $definition = $this->app->make(NcsbTemplateReader::class)->read(base_path('docs/reference/NCSB-SelfAssessment-v1.4.xlsx'));
        $reference = json_decode(file_get_contents(config('ncsb.reference_data')), true, flags: JSON_THROW_ON_ERROR)['elements'];

        $this->assertEquals(array_map(fn (array $element): array => Arr::except($element, 'code'), $reference), $definition->elements);
        $this->assertSame(config('ncsb.sheets'), $definition->layout['sheets']);
        $this->assertSame(125, $definition->questionCount());
    }

    public function test_reads_an_added_element_and_changed_thresholds(): void
    {
        $workbook = ToolkitWorkbook::blankWithCloudSecurity()
            ->setCell(ToolkitWorkbook::ScoringSheet, 'E3', '=IFS(D3>=5,3,D3>=4,2,D3>=1,1,TRUE,0)');

        $elements = $this->app->make(NcsbTemplateReader::class)->read($workbook->toUploadedFile()->getRealPath())->elements;

        $this->assertCount(34, $elements);
        $this->assertSame([1, 4, 5], [$elements[0]['threshold_l1'], $elements[0]['threshold_l2'], $elements[0]['threshold_l3']]);
        $this->assertSame(
            ['PROTECT', 'Cloud Security', 128, 130, 3, 'b) Policy applied.'],
            array_values(Arr::only($elements[33], ['domain', 'name', 'first_row', 'last_row', 'question_count', 'requirement_l2'])),
        );
    }

    #[DataProvider('unusableWorkbooks')]
    public function test_rejects_a_workbook_it_cannot_score_from(Closure $workbook, string $message): void
    {
        $this->expectExceptionObject(new TemplateValidationException($message));

        $this->app->make(NcsbTemplateReader::class)->read($workbook()->toUploadedFile()->getRealPath());
    }

    /**
     * @return array<string, array{Closure(): ToolkitWorkbook, string}>
     */
    public static function unusableWorkbooks(): array
    {
        return [
            'a required sheet is missing' => [
                fn () => ToolkitWorkbook::blank()->renameSheet('CS Baseline Model', 'Model'),
                "Sheet 'CS Baseline Model' missing. Upload the official blank NCSB toolkit.",
            ],
            'a required column is missing' => [
                fn () => ToolkitWorkbook::blank()->setCell(ToolkitWorkbook::QuestionnaireSheet, 'H2', 'Notes'),
                "Column 'Response (Yes / No)' not found in sheet 'CS Baseline Questionnaires'.",
            ],
            'it is already answered' => [
                fn () => ToolkitWorkbook::allYes(),
                'Row 3 already has an answer. Upload the blank toolkit here, or use "Upload completed toolkit" for a finished assessment.',
            ],
            'a domain is unknown' => [
                fn () => ToolkitWorkbook::blank()->setCell(ToolkitWorkbook::QuestionnaireSheet, 'C8', 'GOVERNANCE'),
                "Element 'Cyber Security Objectives' (row 8) has an unknown domain 'GOVERNANCE'.",
            ],
            'an element has no scoring formula' => [
                fn () => ToolkitWorkbook::blank()->setCell(ToolkitWorkbook::ScoringSheet, 'D4', '3'),
                "No scoring formula found for element 'Cyber Security Objectives' (rows 8–10) in sheet 'CS Baseline Scoring Dashboard'.",
            ],
            'a scoring formula calls another function' => [
                fn () => ToolkitWorkbook::blank()->setCell(ToolkitWorkbook::ScoringSheet, 'E4', '=IF(D4=0,WEBSERVICE("http://127.0.0.1/"),1)'),
                "The scoring formula for element 'Cyber Security Objectives' is not a plain Yes-count comparison.",
            ],
            'a level cannot be reached' => [
                fn () => ToolkitWorkbook::blank()->setCell(ToolkitWorkbook::ScoringSheet, 'E4', '=IF(D4=0,0,2)'),
                "The scoring formula for element 'Cyber Security Objectives' does not run from Level 0 to Level 3.",
            ],
        ];
    }
}
