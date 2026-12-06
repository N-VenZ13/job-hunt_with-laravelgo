<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Save to tracker". Any logged-in user may track any job, closed ones
 * included (they may have applied before it closed).
 */
class StoreJobApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'job_listing_id' => ['required', 'integer', 'exists:job_listings,id'],
        ];
    }
}
