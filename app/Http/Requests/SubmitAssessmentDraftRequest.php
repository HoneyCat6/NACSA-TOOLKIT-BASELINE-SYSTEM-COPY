<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCycleDate;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The label and date are confirmed at submission, when another cycle may have been recorded since the draft started.
 * Completeness is checked by AssessmentDraftService under a lock.
 */
class SubmitAssessmentDraftRequest extends FormRequest
{
    use ValidatesCycleDate;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('draft'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'cycle_label' => ['required', 'string', 'max:50', Rule::unique('assessments', 'cycle_label')],
            'assessment_date' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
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
                if (! $validator->errors()->has('assessment_date')) {
                    $this->assertLaterThanLatestCycle($validator, $this->route('draft')->sector_id);
                }
            },
        ];
    }
}
