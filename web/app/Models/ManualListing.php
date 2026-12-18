<?php

namespace App\Models;

use Database\Factories\ManualListingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What an admin typed in. Visitors never see this row directly: the fetcher
 * turns it into a JobListing on its next run.
 */
#[Fillable(['title', 'company', 'location', 'remote_type', 'level', 'salary', 'description', 'url', 'expires_at'])]
class ManualListing extends Model
{
    /** @use HasFactory<ManualListingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
        ];
    }
}
