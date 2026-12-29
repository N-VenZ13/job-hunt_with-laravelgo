<?php

namespace App\Http\Requests;

use App\Models\JobAlert;
use App\Models\JobListing;
use App\Queries\JobSearch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create and update of a job alert. Who may do it is checked earlier, by the
 * policy in the controller middleware.
 */
class JobAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * An unticked checkbox is not sent at all, so a missing value means off.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        // Same values the job list filters accept, so every alert can be
        // turned into a list search and back.
        return [
            'keyword' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
            'remote_type' => ['nullable', Rule::in(array_keys(JobListing::REMOTE_TYPES))],
            'level' => ['nullable', Rule::in(array_keys(JobListing::LEVELS))],
            'experience' => ['nullable', Rule::in(array_keys(JobSearch::experienceChoices()))],
            'tag_id' => ['nullable', 'integer', Rule::exists('tags', 'id')],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'keyword' => 'kata kunci',
            'remote_type' => 'tipe kerja',
            'experience' => 'pengalaman',
            'tag_id' => 'teknologi',
        ];
    }

    /**
     * An alert without any filter would match every new job.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $filters = array_filter($this->only(JobAlert::FILTERS), filled(...));

                if ($filters === []) {
                    $validator->errors()->add('filters', 'Isi minimal satu: kata kunci, lokasi, pengalaman, level, tipe kerja, atau teknologi.');
                }
            },
        ];
    }
}
