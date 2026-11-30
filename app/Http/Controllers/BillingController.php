<?php

namespace App\Http\Controllers;

use App\Support\CompanySubscription;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Paddle\Checkout;
use Throwable;

class BillingController extends Controller
{
    public function index(Request $request): View
    {
        return $this->renderIndex($request);
    }

    public function checkout(Request $request): View|RedirectResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $validated = $request->validate([
            'plan' => ['required', 'string', 'in:'.implode(',', array_keys(config('billing.plans', [])))],
            'billing_period' => ['required', 'string', 'in:monthly,yearly'],
        ]);

        $plan = config('billing.plans.'.$validated['plan']);
        $priceId = $plan[$validated['billing_period'].'_price_id'] ?? null;

        if (! is_string($priceId) || $priceId === '') {
            return back()->with('error', 'Ce plan n’est pas encore disponible. Contactez le support.');
        }

        if (! config('cashier.api_key')) {
            return back()->with('error', 'Paiement Paddle non configuré. Ajoutez PADDLE_* dans .env pour activer le checkout.');
        }

        if (! $company->email) {
            $company->forceFill(['email' => $request->user()->email])->save();
        }

        try {
            $checkout = $company->subscribe($priceId, 'default')
                ->returnTo(route('billing.index'));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Impossible de démarrer le checkout Paddle. Vérifiez la configuration Paddle.');
        }

        return $this->renderIndex($request, $checkout);
    }

    public function portal(Request $request): RedirectResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $subscription = $company->subscription('default');
        if ($subscription === null) {
            return back()->with('error', 'Aucun abonnement Paddle actif à gérer.');
        }

        if (! config('cashier.api_key')) {
            return back()->with('error', 'Configuration Paddle manquante.');
        }

        try {
            return $subscription->redirectToUpdatePaymentMethod();
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Impossible d’ouvrir le portail de facturation Paddle.');
        }
    }

    private function renderIndex(Request $request, ?Checkout $checkout = null): View
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $plans = collect(config('billing.plans'))
            ->map(function (array $plan, string $key): array {
                return array_merge($plan, ['key' => $key]);
            })
            ->values();

        $plan = CompanySubscription::planFor($company);

        return view('billing.index', [
            'company' => $company,
            'plans' => $plans,
            'subscription' => $company->subscription('default'),
            'currentPlan' => $plan,
            'userLimit' => CompanySubscription::userLimit($company),
            'userCount' => $company->users()->count(),
            'checkout' => $checkout,
        ]);
    }
}
