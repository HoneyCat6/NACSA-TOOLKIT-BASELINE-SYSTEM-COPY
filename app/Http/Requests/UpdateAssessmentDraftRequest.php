<?php

namespace App\Http\Requests;

use App\Models\AssessmentDraft;
use App\Models\NcsbElement;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Autosave of the elements and sector ratings that changed (DECISIONS D-72).
 */
class UpdateAssessmentDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->draft());
    }

    /**
     * Only this draft's applicable elements are accepted, each with one answer per question.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $elements = $this->draft()->applicableElements();
        $constructIds = $this->draft()->sector?->constructs()->pluck('id') ?? collect();

        return [
            'answers' => ['sometimes', 'array:'.$elements->pluck('code')->implode(',')],
            ...$elements->mapWithKeys(fn (NcsbElement $element): array => [
                "answers.{$element->code}" => ['sometimes', 'list', 'size:'.$element->question_count],
            ])->all(),
            'answers.*.*' => ['nullable', 'boolean'],
            // With no constructs `array:` would accept any key, so the list must then be empty.
            'sector_levels' => $constructIds->isEmpty() ? ['sometimes', 'array', 'size:0'] : ['sometimes', 'array:'.$constructIds->implode(',')],
            'sector_levels.*' => ['nullable', 'integer', 'between:0,3'],
        ];
    }

    /**
     * @return array<string, list<?bool>>
     */
    public function answers(): array
    {
        return array_map(
            fn (array $answers): array => array_map(fn (mixed $answer): ?bool => $answer === null ? null : (bool) $answer, $answers),
            $this->validated('answers', []),
        );
    }

    /**
     * @return array<int, ?int>
     */
    public function sectorLevels(): array
    {
        return array_map(fn (mixed $level): ?int => $level === null ? null : (int) $level, $this->validated('sector_levels', []));
    }

    private function draft(): AssessmentDraft
    {
        return $this->route('draft');
    }
}
