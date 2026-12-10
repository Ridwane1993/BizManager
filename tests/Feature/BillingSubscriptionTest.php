<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Support\CompanySubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\Checkout\Session;
use Stripe\Price;
use Stripe\StripeClient;
use Stripe\Subscription;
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

        $company->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_123',
            'stripe_status' => 'active',
        ]);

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

    public function test_billing_page_displays_stripe_plan_prices(): void
    {
        config([
            'billing.plans.starter.monthly_price_id' => 'price_starter_monthly',
            'billing.plans.starter.yearly_price_id' => 'price_starter_yearly',
            'cashier.secret' => 'sk_test_123',
        ]);

        $this->fakeStripe();

        $company = Company::create([
            'name' => 'Pricing Co',
            'slug' => 'pricing-co',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertSee('5 000 FCFA')
            ->assertSee('50 000 FCFA')
            ->assertSee('/ mois')
            ->assertSee('/ an');
    }

    public function test_billing_page_renders_when_stripe_price_lookup_fails(): void
    {
        config([
            'billing.plans.starter.monthly_price_id' => 'price_starter_monthly',
            'cashier.secret' => 'sk_test_123',
        ]);

        $fake = new class
        {
            public object $prices;
        };
        $fake->prices = new class
        {
            public function retrieve(string $id): object
            {
                throw new \RuntimeException('Stripe indisponible');
            }
        };

        $this->app->bind(StripeClient::class, fn () => $fake);

        $company = Company::create([
            'name' => 'Offline Pricing Co',
            'slug' => 'offline-pricing-co',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Starter')
            ->assertDontSee('FCFA');
    }

    public function test_checkout_redirects_to_stripe_checkout(): void
    {
        config([
            'billing.plans.starter.monthly_price_id' => 'price_test_monthly',
            'cashier.secret' => 'sk_test_123',
        ]);

        $this->fakeStripe();

        $company = Company::create([
            'name' => 'Checkout Co',
            'slug' => 'checkout-co',
            'email' => 'checkout@example.com',
            'trial_ends_at' => now()->subDay(),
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
            ->assertRedirect('https://checkout.stripe.test/cs_test_123');

        $this->assertNotNull($company->fresh()->stripe_id);
    }

    public function test_checkout_fails_gracefully_without_stripe_configuration(): void
    {
        config([
            'billing.plans.starter.monthly_price_id' => 'price_test_monthly',
            'cashier.secret' => null,
        ]);

        $company = Company::create([
            'name' => 'Unconfigured Co',
            'slug' => 'unconfigured-co',
            'trial_ends_at' => now()->subDay(),
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->from(route('billing.index'))
            ->post(route('billing.checkout'), [
                'plan' => 'starter',
                'billing_period' => 'monthly',
            ])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error');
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

    public function test_non_admin_user_can_access_billing(): void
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
    }

    public function test_current_plan_is_detected_from_stripe_price(): void
    {
        config(['billing.plans.starter.monthly_price_id' => 'price_starter_monthly']);

        $company = Company::create([
            'name' => 'Plan Detection Co',
            'slug' => 'plan-detection-co',
        ]);

        $company->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_plan_123',
            'stripe_status' => 'active',
            'stripe_price' => 'price_starter_monthly',
        ]);

        $this->assertSame('starter', CompanySubscription::currentPlanKey($company));
    }

    public function test_changing_plan_swaps_the_existing_stripe_subscription(): void
    {
        config([
            'billing.plans.starter.monthly_price_id' => 'price_starter_monthly',
            'billing.plans.pro.monthly_price_id' => 'price_pro_monthly',
            'cashier.secret' => 'sk_test_123',
        ]);

        $this->fakeStripe();

        $company = Company::create([
            'name' => 'Swap Co',
            'slug' => 'swap-co',
            'stripe_id' => 'cus_test_123',
        ]);

        $subscription = $company->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_swap_123',
            'stripe_status' => 'active',
            'stripe_price' => 'price_starter_monthly',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->from(route('billing.index'))
            ->post(route('billing.checkout'), [
                'plan' => 'pro',
                'billing_period' => 'monthly',
            ])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('success');

        $this->assertSame('price_pro_monthly', $subscription->fresh()->stripe_price);
        $this->assertSame(1, $company->subscriptions()->count());
    }

    public function test_selecting_the_current_plan_does_not_start_a_new_checkout(): void
    {
        config([
            'billing.plans.starter.monthly_price_id' => 'price_starter_monthly',
            'cashier.secret' => 'sk_test_123',
        ]);

        $company = Company::create([
            'name' => 'Same Plan Co',
            'slug' => 'same-plan-co',
            'stripe_id' => 'cus_test_123',
        ]);

        $company->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_same_123',
            'stripe_status' => 'active',
            'stripe_price' => 'price_starter_monthly',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->from(route('billing.index'))
            ->post(route('billing.checkout'), [
                'plan' => 'starter',
                'billing_period' => 'monthly',
            ])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('success');

        $this->assertSame(1, $company->subscriptions()->count());
    }

    public function test_stripe_webhook_records_subscription_for_company(): void
    {
        config([
            'cashier.webhook.secret' => 'whsec_test_123',
            'billing.plans.starter.monthly_price_id' => 'price_starter_monthly',
        ]);

        $company = Company::create([
            'name' => 'Webhook Co',
            'slug' => 'webhook-co',
            'stripe_id' => 'cus_webhook_123',
            'trial_ends_at' => now()->subDay(),
        ]);

        $payload = json_encode([
            'id' => 'evt_test_123',
            'type' => 'customer.subscription.created',
            'data' => [
                'object' => [
                    'id' => 'sub_webhook_123',
                    'customer' => 'cus_webhook_123',
                    'status' => 'active',
                    'metadata' => ['type' => 'default'],
                    'items' => [
                        'data' => [[
                            'id' => 'si_webhook_123',
                            'price' => [
                                'id' => 'price_starter_monthly',
                                'product' => 'prod_test',
                            ],
                            'quantity' => 1,
                        ]],
                    ],
                ],
            ],
        ]);

        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test_123');

        $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload)->assertOk();

        $this->assertDatabaseHas('subscriptions', [
            'company_id' => $company->id,
            'stripe_id' => 'sub_webhook_123',
            'type' => 'default',
            'stripe_status' => 'active',
            'stripe_price' => 'price_starter_monthly',
        ]);
        $this->assertDatabaseHas('subscription_items', [
            'stripe_id' => 'si_webhook_123',
            'stripe_price' => 'price_starter_monthly',
        ]);
        $this->assertNull($company->fresh()->trial_ends_at);
    }

    public function test_portal_redirects_to_stripe_billing_portal(): void
    {
        config(['cashier.secret' => 'sk_test_123']);

        $this->fakeStripe();

        $company = Company::create([
            'name' => 'Portal Co',
            'slug' => 'portal-co',
            'stripe_id' => 'cus_test_123',
        ]);

        $company->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_portal_123',
            'stripe_status' => 'active',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->post(route('billing.portal'))
            ->assertRedirect('https://billing.stripe.test/session');
    }

    /**
     * Remplace le client Stripe par un double en mémoire : aucun appel réseau.
     */
    private function fakeStripe(): void
    {
        $fake = new class
        {
            public object $customers;

            public object $checkout;

            public object $billingPortal;

            public object $subscriptions;

            public object $prices;
        };

        $fake->customers = new class
        {
            public function create(array $options): object
            {
                return (object) ['id' => 'cus_test_123'];
            }
        };

        $fake->checkout = (object) [
            'sessions' => new class
            {
                public function create(array $payload): object
                {
                    return Session::constructFrom([
                        'id' => 'cs_test_123',
                        'url' => 'https://checkout.stripe.test/cs_test_123',
                    ]);
                }
            },
        ];

        $fake->billingPortal = (object) [
            'sessions' => new class
            {
                public function create(array $payload): array
                {
                    return ['url' => 'https://billing.stripe.test/session'];
                }
            },
        ];

        $fake->subscriptions = new class
        {
            public function retrieve(string $id): Subscription
            {
                return $this->payload($id, 'si_test_old');
            }

            public function update(string $id, array $payload): Subscription
            {
                return $this->payload($id, 'si_test_new');
            }

            private function payload(string $id, string $itemId): Subscription
            {
                return Subscription::constructFrom([
                    'id' => $id,
                    'status' => 'active',
                    'items' => [
                        'object' => 'list',
                        'data' => [[
                            'id' => $itemId,
                            'price' => [
                                'id' => 'price_pro_monthly',
                                'product' => 'prod_test',
                            ],
                            'quantity' => 1,
                        ]],
                    ],
                ]);
            }
        };

        $fake->prices = new class
        {
            public function retrieve(string $id): Price
            {
                $prices = [
                    'price_starter_monthly' => ['unit_amount' => 5000, 'currency' => 'xof'],
                    'price_starter_yearly' => ['unit_amount' => 50000, 'currency' => 'xof'],
                    'price_pro_monthly' => ['unit_amount' => 10000, 'currency' => 'xof'],
                    'price_pro_yearly' => ['unit_amount' => 100000, 'currency' => 'xof'],
                ];

                return Price::constructFrom(array_merge(
                    ['id' => $id],
                    $prices[$id] ?? ['unit_amount' => 0, 'currency' => 'xof'],
                ));
            }
        };

        $this->app->bind(StripeClient::class, fn () => $fake);
    }
}
