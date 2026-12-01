<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIgnoredTraceFragmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'fragment' => trim((string) $this->input('fragment')),
            'reason' => trim((string) $this->input('reason')) ?: null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'fragment' => ['required', 'string', 'min:4', 'max:255', Rule::unique('ignored_trace_fragments', 'fragment')],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fragment.required' => 'Enter the text a trace must contain to be ignored, e.g. a package name.',
            'fragment.min' => 'Use at least 4 characters so the fragment does not match unrelated crashes.',
            'fragment.max' => 'Keep the fragment under 255 characters.',
            'fragment.unique' => 'That fragment is already ignored.',
            'reason.max' => 'Keep the reason under 255 characters.',
        ];
    }
}
