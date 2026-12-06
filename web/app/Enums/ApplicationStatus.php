<?php

namespace App\Enums;

/**
 * Where a user is with one job, from bookmarking it to the final answer.
 * The backing values are what the database stores.
 */
enum ApplicationStatus: string
{
    case Saved = 'saved';
    case Applied = 'applied';
    case Interview = 'interview';
    case Offer = 'offer';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Saved => 'Disimpan',
            self::Applied => 'Dilamar',
            self::Interview => 'Interview',
            self::Offer => 'Tawaran',
            self::Rejected => 'Ditolak',
        };
    }
}
