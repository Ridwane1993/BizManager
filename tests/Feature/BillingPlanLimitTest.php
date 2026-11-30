<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Support\CompanySubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingPlanLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.enabled' => true]);
    }

    public function test_company_cannot_exceed_plan_user_limit(): void
    {
        config(['billing.plans.starter.limits.users' => 2]);

        $company = Company::create([
            'name' => 'Limited Co',
            'slug' => 'limited-co',
            'trial_ends_at' => now()->addDays(7),
        ]);

        $admin = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);
        User::factory()->create([
            'company_id' => $company->id,
            'role' => 'employee',
        ]);

        $this->assertFalse(CompanySubscription::canAddUser($company));

        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Third User',
                'email' => 'third@example.com',
                'role' => 'employee',
                'password' => 'Secure-password-123',
                'password_confirmation' => 'Secure-password-123',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'third@example.com']);
    }

    public function test_registration_join_code_respects_plan_user_limit(): void
    {
        config(['billing.plans.starter.limits.users' => 1]);

        $company = Company::create([
            'name' => 'Join Limit Co',
            'slug' => 'join-limit-co',
            'join_code' => hash('sha256', 'JOIN123'),
            'join_code_expires_at' => now()->addDay(),
            'trial_ends_at' => now()->addDays(7),
        ]);
        User::factory()->create(['company_id' => $company->id, 'role' => 'admin']);

        $this->from('/register')
            ->post('/register', [
                'join_code' => 'JOIN123',
                'name' => 'Blocked User',
                'email' => 'blocked@example.com',
                'password' => 'Secure-password-123',
                'password_confirmation' => 'Secure-password-123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('join_code');

        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.com']);
    }
}
