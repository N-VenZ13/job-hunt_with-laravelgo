<?php

namespace App\Http\Requests;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Who may update is checked earlier, by the policy in the controller middleware.
 */
class UpdateJobApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ApplicationStatus::class)],
            // The quick status form on the tracker page sends no notes field.
            // validated() only holds fields that were sent, so the update
            // leaves the notes written on the job page alone; an emptied
            // textarea is sent and becomes null.
            'notes' => ['nullable', 'string', 'max:'.JobApplication::NOTES_MAX_LENGTH],
        ];
    }

    public function attributes(): array
    {
        return [
            'notes' => 'catatan',
        ];
    }
}
