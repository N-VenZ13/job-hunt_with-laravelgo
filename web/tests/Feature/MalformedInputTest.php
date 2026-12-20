<?php

namespace Tests\Feature;

use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MalformedInputTest extends TestCase
{
    use RefreshDatabase;

    public static function brokenUrls(): array
    {
        return [
            'keyword' => ['/?q=%FF'],
            'location' => ['/?location=%FF'],
            'tag' => ['/?tag=%FF'],
            'inside an array' => ['/?q[a][]=%FF'],
        ];
    }

    #[DataProvider('brokenUrls')]
    public function test_a_query_string_that_is_not_utf8_is_a_bad_request(string $url): void
    {
        $this->get($url)->assertBadRequest();
    }

    public function test_a_form_field_that_is_not_utf8_is_a_bad_request(): void
    {
        $this->post(route('login'), ['email' => "\xFF@example.com", 'password' => 'password'])->assertBadRequest();

        $this->actingAs(User::factory()->create())
            ->post(route('alerts.store'), ['keyword' => "Lar\xFFavel"])
            ->assertBadRequest();
        $this->assertDatabaseCount('job_alerts', 0);
    }

    public function test_ordinary_text_in_any_language_still_works(): void
    {
        JobListing::factory()->create(['title' => 'Développeur 開発者 Senior']);

        $this->get(route('jobs.index', ['q' => 'développeur 開発者']))->assertOk()->assertSee('1 lowongan');
    }

    public function test_an_id_too_large_for_the_database_is_not_found(): void
    {
        $tooLarge = '99999999999999999999';
        $largestAllowed = str_repeat('9', 18);
        $alert = JobAlert::factory()->create();

        foreach ([$tooLarge, $largestAllowed] as $id) {
            $this->get("/jobs/{$id}")->assertNotFound();
        }

        $this->actingAs($alert->user);
        $this->get("/jobs/{$tooLarge}/track")->assertNotFound();
        $this->get("/alerts/{$tooLarge}/edit")->assertNotFound();
        $this->delete("/applications/{$tooLarge}")->assertNotFound();
        $this->get("/admin/listings/{$tooLarge}/edit")->assertNotFound();
        $this->get("/alerts/{$alert->id}/edit")->assertOk();
    }
}
