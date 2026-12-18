<?php

namespace App\Http\Requests;

use App\Models\JobListing;
use App\Models\ManualListing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and update of a manual listing. Who may do it is checked earlier,
 * by the policy in the controller middleware.
 */
class ManualListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Browsers send line breaks as \r\n but count them as one character for
     * maxlength, so a long text could pass there and fail here.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->description)) {
            $this->merge(['description' => str_replace("\r\n", "\n", $this->description)]);
        }
    }

    public function rules(): array
    {
        // The admin picks a date on an Indonesian calendar, so "today" must
        // be today in Jakarta, not in UTC.
        $today = now(config('app.display_timezone'))->toImmutable();

        return [
            'title' => ['required', 'string', 'max:150'],
            'company' => ['required', 'string', 'max:150'],
            'location' => ['required', 'string', 'max:150'],
            'remote_type' => ['nullable', Rule::in(array_keys(JobListing::REMOTE_TYPES))],
            'level' => ['nullable', Rule::in(array_keys(JobListing::LEVELS))],
            'salary' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:10000'],
            // The link is shown to visitors, so "javascript:" and the like
            // must not get through.
            'url' => ['required', 'string', 'url:http,https', 'max:2000'],
            'last_day' => [
                'bail', 'required', 'date_format:Y-m-d',
                'after_or_equal:'.$today->toDateString(),
                'before_or_equal:'.$today->addDays(ManualListing::MAX_DAYS)->toDateString(),
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'judul',
            'company' => 'perusahaan',
            'location' => 'lokasi',
            'remote_type' => 'tipe kerja',
            'salary' => 'gaji',
            'description' => 'deskripsi',
            'url' => 'tautan pengumuman',
            'last_day' => 'tanggal terakhir',
        ];
    }

    public function messages(): array
    {
        return [
            'last_day.after_or_equal' => 'Tanggal terakhir tidak boleh sudah lewat.',
            'last_day.before_or_equal' => 'Tanggal terakhir paling lama '.ManualListing::MAX_DAYS.' hari dari sekarang.',
        ];
    }

    /**
     * The validated input as model attributes.
     *
     * @return array<string, mixed>
     */
    public function listingAttributes(): array
    {
        return [
            ...$this->safe()->except('last_day'),
            'expires_at' => ManualListing::expiryAfter($this->validated('last_day')),
        ];
    }
}
