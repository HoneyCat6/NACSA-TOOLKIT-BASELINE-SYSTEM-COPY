<?php

namespace App\Services;

use App\Enums\AuditCategory;
use App\Models\Assessment;
use App\Models\AssessmentDraft;
use App\Models\NcsbElement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assessments answered in the system: start, autosave, submit, discard (DECISIONS D-72 – D-74).
 *
 * Submitting goes through the same scoring, trend, alert and deadline steps as an uploaded workbook.
 */
class AssessmentDraftService
{
    public function __construct(
        private ExcelParserService $parser,
        private AssessmentImportService $importer,
        private AuditService $audit,
    ) {}

    /**
     * @param  array{ncsb_template_id: int, sector_id?: ?int, cycle_label: string, assessment_date: string}  $attributes
     */
    public function start(array $attributes, User $officer): AssessmentDraft
    {
        return DB::transaction(function () use ($attributes, $officer): AssessmentDraft {
            $draft = AssessmentDraft::query()->create([
                ...$attributes,
                'created_by' => $officer->id,
                'updated_by' => $officer->id,
                'answers' => [],
                'sector_levels' => [],
            ]);

            $this->audit->log('assessment.draft_started', AuditCategory::Compliance, $draft, [
                'cycle_label' => $draft->cycle_label,
                'template' => $draft->template->version,
                'sector_id' => $draft->sector_id,
            ], $officer);

            return $draft;
        });
    }

    /**
     * Merge only the elements that were sent, so officers working on different elements do not overwrite each other.
     *
     * @param  array<string, list<?bool>>  $answers  element code => answers in question order
     * @param  array<int, ?int>  $sectorLevels  sector construct ID => level
     */
    public function save(AssessmentDraft $draft, array $answers, array $sectorLevels, User $officer): AssessmentDraft
    {
        return DB::transaction(function () use ($draft, $answers, $sectorLevels, $officer): AssessmentDraft {
            $draft = AssessmentDraft::query()->lockForUpdate()->findOrFail($draft->id);

            $draft->update([
                'answers' => [...$draft->answers, ...array_map($this->inSequence(...), $answers)],
                'sector_levels' => array_replace($draft->sector_levels, $sectorLevels),
                'updated_by' => $officer->id,
            ]);

            return $draft;
        });
    }

    /**
     * Score a complete draft as a new cycle and remove the draft.
     *
     * @throws ValidationException when elements are still unanswered
     */
    public function submit(AssessmentDraft $draft, string $cycleLabel, CarbonInterface $assessmentDate, User $officer): Assessment
    {
        return DB::transaction(function () use ($draft, $cycleLabel, $assessmentDate, $officer): Assessment {
            $draft = AssessmentDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $sector = $this->importer->lockSector($draft->sector_id, $assessmentDate);
            $elements = $draft->applicableElements();
            $incomplete = $elements->reject(fn (NcsbElement $element): bool => $draft->isAnswered($element));

            if ($incomplete->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'answers' => 'Answer every element before submitting. Still incomplete: '.$incomplete->pluck('code')->join(', ').'.',
                ]);
            }

            $parsed = $this->parser->interpretAnswers($elements, $this->asToolkitAnswers($draft), $draft->template);

            $assessment = $this->importer->record($parsed, [
                'created_by' => $officer->id,
                'assessment_date' => $assessmentDate,
                'cycle_label' => $cycleLabel,
                'original_filename' => null,
                'stored_path' => null,
                'file_hash' => null,
            ], $officer, $sector, $draft->sector_levels);

            $this->audit->log('assessment.submitted', AuditCategory::Compliance, $assessment, [
                'cycle_label' => $cycleLabel,
                'template' => $draft->template->version,
                'overall_band' => $assessment->overall_band->value,
                'sector_id' => $sector?->id,
                'started_by' => $draft->created_by,
            ], $officer);

            $draft->delete();

            return $assessment;
        });
    }

    public function discard(AssessmentDraft $draft, User $officer): void
    {
        DB::transaction(function () use ($draft, $officer): void {
            $this->audit->log('assessment.draft_discarded', AuditCategory::Compliance, $draft, [
                'cycle_label' => $draft->cycle_label,
                'elements_answered' => $draft->applicableElements()->filter($draft->isAnswered(...))->count(),
            ], $officer);

            $draft->delete();
        });
    }

    /**
     * The toolkit is answered in order and stops at the first "No": anything after a "No" or a gap is blank.
     *
     * @param  list<?bool>  $answers
     * @return list<?bool>
     */
    private function inSequence(array $answers): array
    {
        $open = true;
        $sequence = [];

        foreach ($answers as $answer) {
            $sequence[] = $open ? $answer : null;
            $open = $open && $answer === true;
        }

        return $sequence;
    }

    /**
     * @return array<string, list<?string>>
     */
    private function asToolkitAnswers(AssessmentDraft $draft): array
    {
        return array_map(fn (array $answers): array => array_map(fn (?bool $answer): ?string => match ($answer) {
            true => 'Yes',
            false => 'No',
            null => null,
        }, $answers), $draft->answers);
    }
}
