<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Paddle\Subscription;
use Tests\TestCase;

class BillingSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.enabled' => true]);
    }

    public function test_active_subscriber_can_access_dashboard(): void
    {
        $company = Company::create([
            'name' => 'Subscribed Co',
            'slug' => 'subscribed-co',
            'trial_ends_at' => now()->subDay(),
        ]);

        if (method_exists($company, 'customer')) {
            $company->customer()->create([
                'paddle_id' => 'ctm_test_123',
                'name' => 'Subscribed Co',
                'email' => 'owner@example.com',
                'trial_ends_at' => now()->subDay(),
            ]);
        }

        if (method_exists($company, 'subscriptions')) {
            $company->subscriptions()->create([
                'type' => 'default',
                'paddle_id' => 'sub_test_123',
                'status' => Subscription::STATUS_ACTIVE,
            ]);
        } else {
            $this->markTestSkipped('Cashier Paddle non installe: test abonnement actif ignore.');
        }

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_company_without_subscription_is_redirected_to_billing(): void
    {
        $company = Company::create([
            'name' => 'Trial Expired',
            'slug' => 'trial-expired',
            'trial_ends_at' => now()->subDay(),
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->get(route('products.index'))
            ->assertRedirect(route('billing.index'));
    }

    public function test_company_on_generic_trial_can_access_dashboard(): void
    {
        $company = Company::create([
            'name' => 'Trial Co',
            'slug' => 'trial-co',
            'trial_ends_at' => now()->addDays(7),
        ]);

        if (method_exists($company, 'customer')) {
            $company->customer()->create([
                'paddle_id' => 'ctm_trial_123',
                'name' => 'Trial Co',
                'email' => 'trial@example.com',
                'trial_ends_at' => now()->addDays(7),
            ]);
        }

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_billing_index_is_accessible_without_active_subscription(): void
    {
        $company = Company::create([
            'name' => 'Billing Co',
            'slug' => 'billing-co',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Abonnement');
    }

    public function test_checkout_renders_inline_paddle_checkout(): void
    {
        config([
            'billing.enabled' => true,
            'billing.plans.starter.monthly_price_id' => 'pri_test_monthly',
            'cashier.api_key' => 'test_api_key',
        ]);

        $company = Company::create([
            'name' => 'Checkout Co',
            'slug' => 'checkout-co',
            'email' => 'checkout@example.com',
            'trial_ends_at' => now()->subDay(),
        ]);

        $company->customer()->create([
            'paddle_id' => 'ctm_checkout_123',
            'name' => 'Checkout Co',
            'email' => 'checkout@example.com',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout'), [
                'plan' => 'starter',
                'billing_period' => 'monthly',
            ])
            ->assertOk()
            ->assertSee('Paddle.Checkout.open', false)
            ->assertSee('paddle-checkout-container', false)
            ->assertSee('ctm_checkout_123', false);
    }

    public function test_expired_company_without_subscription_cannot_accept_join_code(): void
    {
        $company = Company::create([
            'name' => 'Expired Join Co',
            'slug' => 'expired-join-co',
            'join_code' => hash('sha256', 'EXPIRED123'),
            'join_code_expires_at' => now()->addDay(),
            'trial_ends_at' => now()->subDay(),
        ]);
        User::factory()->create(['company_id' => $company->id, 'role' => 'admin']);

        $this->from('/register')
            ->post('/register', [
                'join_code' => 'EXPIRED123',
                'name' => 'Late User',
                'email' => 'late@example.com',
                'password' => 'Secure-password-123',
                'password_confirmation' => 'Secure-password-123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('join_code');

        $this->assertDatabaseMissing('users', ['email' => 'late@example.com']);
    }

    public function test_non_admin_user_can_access_billing_and_checkout(): void
    {
        $company = Company::create([
            'name' => 'Employee Billing Co',
            'slug' => 'employee-billing-co',
            'trial_ends_at' => now()->subDay(),
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'employee',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Abonnement');

        $this->actingAs($user)
            ->from(route('billing.index'))
            ->post(route('billing.checkout'), [
                'plan' => 'starter',
                'billing_period' => 'monthly',
            ])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error');
    }
}
