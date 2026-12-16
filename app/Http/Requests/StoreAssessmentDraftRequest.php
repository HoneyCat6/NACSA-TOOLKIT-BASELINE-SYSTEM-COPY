<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCycleDate;
use App\Models\AssessmentDraft;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Start an assessment in the system (DECISIONS D-72).
 */
class StoreAssessmentDraftRequest extends FormRequest
{
    use ValidatesCycleDate;

    public function authorize(): bool
    {
        return $this->user()->can('create', AssessmentDraft::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'ncsb_template_id' => ['required', 'integer', Rule::exists('ncsb_templates', 'id')],
            'cycle_label' => ['required', 'string', 'max:50', Rule::unique('assessments', 'cycle_label'), Rule::unique('assessment_drafts', 'cycle_label')],
            'assessment_date' => ['required', 'date', 'before_or_equal:today'],
            'sector_id' => ['nullable', 'integer', Rule::exists('sectors', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ncsb_template_id.required' => 'Choose the NCSB template to answer.',
            'cycle_label.unique' => 'This cycle label is already used by another assessment.',
            'assessment_date.before_or_equal' => 'The assessment date cannot be in the future.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->hasAny(['assessment_date', 'sector_id'])) {
                    $this->assertLaterThanLatestCycle($validator, $this->filled('sector_id') ? $this->integer('sector_id') : null);
                }
            },
        ];
    }
}
