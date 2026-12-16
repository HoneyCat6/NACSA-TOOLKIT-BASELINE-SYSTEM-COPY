<?php

namespace App\Http\Requests;

use App\Models\NcsbTemplate;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Upload a blank NCSB toolkit as a new template version (DECISIONS D-71).
 */
class StoreNcsbTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', NcsbTemplate::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:'.config('ncsb.max_upload_kb')],
            'version' => ['required', 'string', 'max:20', 'regex:/^v\d+(\.\d+)*$/', Rule::unique('ncsb_templates', 'version')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.extensions' => 'Only the official NCSB toolkit (.xlsx) can be uploaded.',
            'file.mimes' => 'The file is not a valid .xlsx workbook.',
            'file.max' => 'The file must not be larger than '.(config('ncsb.max_upload_kb') / 1024).' MB.',
            'version.regex' => 'Write the version as it appears on the toolkit, e.g. v1.5.',
            'version.unique' => 'This version is already in the system.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('file')) {
                    return;
                }

                $existing = NcsbTemplate::query()->where('file_hash', hash_file('sha256', $this->file('file')->getRealPath()))->value('version');

                if ($existing !== null) {
                    $validator->errors()->add('file', "This exact file is already in the system as NCSB {$existing}.");
                }
            },
        ];
    }

    /**
     * "1.5" and "V1.5" both mean v1.5.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('version')) && preg_match('/^\s*v?\s*(\d[\d.]*)\s*$/i', $this->input('version'), $match) === 1) {
            $this->merge(['version' => 'v'.$match[1]]);
        }
    }
}
