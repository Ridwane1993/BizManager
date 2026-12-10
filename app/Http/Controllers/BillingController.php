<?php

namespace App\Http\Controllers;

use App\Support\CompanySubscription;
use App\Support\PlanPrices;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class BillingController extends Controller
{
    public function index(Request $request): View
    {
        return $this->renderIndex($request);
    }

    public function checkout(Request $request): RedirectResponse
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

        if (! config('cashier.secret')) {
            return back()->with('error', 'Paiement Stripe non configuré. Ajoutez STRIPE_SECRET dans .env pour activer le checkout.');
        }

        if (! $company->email) {
            $company->forceFill(['email' => $request->user()->email])->save();
        }

        $activeSubscription = $company->subscription('default');

        if ($activeSubscription !== null && $activeSubscription->valid()) {
            if ($activeSubscription->hasPrice($priceId)) {
                return back()->with('success', 'Ce plan est déjà actif sur votre abonnement.');
            }

            try {
                $activeSubscription->swap($priceId);

                return back()->with('success', 'Votre abonnement a été mis à jour. Le changement de plan sera appliqué à votre prochaine facture.');
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Impossible de modifier l’abonnement Stripe. Réessayez ou contactez le support.');
            }
        }

        try {
            $checkout = $company->newSubscription('default', $priceId)
                ->checkout([
                    'success_url' => route('billing.index').'?checkout=success',
                    'cancel_url' => route('billing.index').'?checkout=cancel',
                    'allow_promotion_codes' => true,
                ]);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Impossible de démarrer le checkout Stripe. Vérifiez la configuration Stripe.');
        }

        return $checkout->redirect();
    }

    public function portal(Request $request): RedirectResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        if ($company->subscription('default') === null) {
            return back()->with('error', 'Aucun abonnement Stripe actif à gérer.');
        }

        if (! config('cashier.secret')) {
            return back()->with('error', 'Configuration Stripe manquante.');
        }

        try {
            return redirect()->away($company->billingPortalUrl(route('billing.index')));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Impossible d’ouvrir le portail de facturation Stripe.');
        }
    }

    private function renderIndex(Request $request): View
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $plans = collect(config('billing.plans'))
            ->map(function (array $plan, string $key): array {
                return array_merge($plan, [
                    'key' => $key,
                    'prices' => PlanPrices::forPlan($plan),
                ]);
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
        ]);
    }
}
