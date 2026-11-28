<?php

namespace App\Http\Requests;

use App\Models\CombinedCrashReport;
use App\Models\CrashReport;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SplitCombinedCrashReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reports' => ['required', 'array', 'min:1'],
            'reports.*' => ['required', 'string', 'distinct', Rule::in($this->combinedCrashReport()->crashReports()->pluck('trace_hash')->all())],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $reportCount = $this->combinedCrashReport()->crashReports()->count();

                if (is_array($this->input('reports')) && count($this->input('reports')) >= $reportCount) {
                    $validator->errors()->add('reports', 'Leave at least one coalesced report in this crash report.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reports.required' => 'Select at least one coalesced report to split off.',
            'reports.min' => 'Select at least one coalesced report to split off.',
            'reports.*.distinct' => 'Each coalesced report can only be selected once.',
            'reports.*.in' => 'Only coalesced reports of this crash report can be split off.',
        ];
    }

    /**
     * @return Collection<int, CrashReport>
     */
    public function selectedCrashReports(): Collection
    {
        return $this->combinedCrashReport()->crashReports()->whereIn('trace_hash', $this->validated('reports'))->get();
    }

    private function combinedCrashReport(): CombinedCrashReport
    {
        return $this->route('combinedCrashReport');
    }
}
