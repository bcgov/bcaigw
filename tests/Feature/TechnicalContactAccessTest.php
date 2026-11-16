<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TechnicalContactAccessTest extends TestCase
{
    use RefreshDatabase;

    private function applicationFor(User $creator, string $technicalEmail): Application
    {
        return Application::forceCreate([
            'public_id' => Str::ulid()->toBase32(),
            'name' => 'Test App',
            'ministry_organization' => 'Test Ministry',
            'purpose_use_case' => 'Testing',
            'primary_contact_name' => 'Primary',
            'primary_contact_email' => 'primary@example.com',
            'technical_contact_name' => 'Tech',
            'technical_contact_email' => $technicalEmail,
            'environments' => [],
            'expected_requests_per_minute' => 10,
            'expected_tokens_per_month' => 1000,
            'data_classification' => 'public',
            'requested_models' => [],
            'requested_capabilities' => [],
            'status' => Application::STATUS_DRAFT,
            'created_by' => $creator->id,
        ]);
    }

    public function test_technical_contact_match_is_case_and_whitespace_insensitive(): void
    {
        $creator = User::factory()->create();
        $application = $this->applicationFor($creator, 'Tech.Person@Example.com');
        $techUser = User::factory()->create(['email' => '  tech.person@example.com ']);
        $stranger = User::factory()->create(['email' => 'other@example.com']);

        $this->assertTrue($application->isTechnicalContact($techUser));
        $this->assertFalse($application->isTechnicalContact($stranger));
    }

    public function test_technical_contact_can_view_but_not_change_or_reveal_secrets(): void
    {
        $creator = User::factory()->create();
        $application = $this->applicationFor($creator, 'tech@example.com');
        $techUser = User::factory()->create(['email' => 'tech@example.com']);
        $policy = new ApplicationPolicy;

        $this->assertTrue($policy->view($techUser, $application));
        $this->assertFalse($policy->update($techUser, $application));
        $this->assertFalse($policy->manageMembers($techUser, $application));
        $this->assertFalse($policy->revealSecret($techUser, $application));
    }

    public function test_unrelated_user_cannot_view_application(): void
    {
        $creator = User::factory()->create();
        $application = $this->applicationFor($creator, 'tech@example.com');
        $stranger = User::factory()->create(['email' => 'other@example.com']);

        $this->assertFalse((new ApplicationPolicy)->view($stranger, $application));
    }

    public function test_accessible_by_includes_technical_contact_applications(): void
    {
        $creator = User::factory()->create();
        $techUser = User::factory()->create(['email' => 'tech@example.com']);
        $this->applicationFor($creator, 'TECH@example.com');
        $this->applicationFor($creator, 'someone@example.com');

        $visible = Application::query()->accessibleBy($techUser)->get();

        $this->assertCount(1, $visible);
    }
}
