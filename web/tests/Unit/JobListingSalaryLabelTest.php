<?php

namespace Tests\Unit;

use App\Models\JobListing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JobListingSalaryLabelTest extends TestCase
{
    public static function salaries(): array
    {
        return [
            'range per year' => [40_000, 55_000, 'USD', 'year', 'USD 40.000–55.000 / tahun'],
            'range per month' => [8_000_000, 12_000_000, 'IDR', 'month', 'IDR 8.000.000–12.000.000 / bulan'],
            'single amount per hour' => [14, 14, 'USD', 'hour', 'USD 14 / jam'],
            'unknown period' => [500, 500, 'USD', null, 'USD 500'],
            'unknown currency' => [45_000, 60_000, null, 'year', '45.000–60.000 / tahun'],
            'no salary' => [null, null, null, null, null],
        ];
    }

    #[DataProvider('salaries')]
    public function test_salary_label(?int $min, ?int $max, ?string $currency, ?string $period, ?string $expected): void
    {
        $job = (new JobListing)->forceFill([
            'salary_min' => $min,
            'salary_max' => $max,
            'salary_currency' => $currency,
            'salary_period' => $period,
        ]);

        $this->assertSame($expected, $job->salary_label);
    }
}
