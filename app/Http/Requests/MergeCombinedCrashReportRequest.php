<?php

namespace App\Http\Requests;

use App\Models\CombinedCrashReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MergeCombinedCrashReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept the target as "12", "#12" or a pasted crash report link.
     */
    protected function prepareForValidation(): void
    {
        $target = trim((string) $this->input('target'));

        if (preg_match('~/combined/(\d+)~', $target, $matches) || preg_match('~^#?(\d+)$~', $target, $matches)) {
            $target = $matches[1];
        }

        $this->merge(['target' => $target]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var CombinedCrashReport $combinedCrashReport */
        $combinedCrashReport = $this->route('combinedCrashReport');

        return [
            'target' => [
                'required',
                'integer',
                Rule::notIn([$combinedCrashReport->id]),
                Rule::exists('combined_crash_reports', 'id'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target.required' => 'Enter the number or link of the crash report to merge into.',
            'target.integer' => 'Enter a crash report number like #123, or paste its link.',
            'target.not_in' => 'A crash report cannot be merged into itself.',
            'target.exists' => 'There is no crash report with that number.',
        ];
    }

    public function targetCombinedCrashReport(): CombinedCrashReport
    {
        return CombinedCrashReport::query()->findOrFail($this->integer('target'));
    }
}
