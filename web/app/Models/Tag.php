<?php

namespace App\Models;

use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A technology detected in listings. Rows are written by the Go fetcher
 * from the dictionary in its code; the website only reads them.
 */
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    // Keys are the values in the category column, values are what users see.
    public const CATEGORIES = [
        'language' => 'Bahasa',
        'framework' => 'Framework',
        'database' => 'Database',
        'cloud' => 'Cloud',
        'tool' => 'Tool',
    ];

    /**
     * @return BelongsToMany<JobListing, $this>
     */
    public function jobListings(): BelongsToMany
    {
        return $this->belongsToMany(JobListing::class, 'job_listing_tags');
    }
}
