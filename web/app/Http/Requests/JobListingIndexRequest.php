<?php

namespace App\Http\Requests;

use App\Models\JobListing;
use App\Queries\JobSearch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query string filters of the job list, e.g. /?q=laravel&level=junior.
 */
class JobListingIndexRequest extends FormRequest
{
    /**
     * Invalid filters only come from edited URLs. Redirecting "back" could
     * point at the same bad URL and loop, so go to the plain list instead.
     */
    protected $redirectRoute = 'jobs.index';

    public function authorize(): bool
    {
        return true; // public page
    }

    public function rules(): array
    {
        return [
            'experience' => ['nullable', Rule::in([...range(0, JobSearch::MAX_YEARS), JobSearch::UNKNOWN_YEARS])],
            'q' => ['nullable', 'string', 'max:100'],
            'in_description' => ['nullable', 'boolean'],
            'location' => ['nullable', 'string', 'max:100'],
            'remote' => ['nullable', Rule::in(array_keys(JobListing::REMOTE_TYPES))],
            'level' => ['nullable', Rule::in(array_keys(JobListing::LEVELS))],
            'tag' => ['nullable', 'string', 'max:50', Rule::exists('tags', 'slug')],
        ];
    }
}
