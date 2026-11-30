<?php

namespace App\Http\Middleware;

use App\Support\CompanySubscription;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyIsSubscribed
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('billing.enabled', true)) {
            return $next($request);
        }

        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $company = $user->company;

        if ($company === null) {
            abort(403, 'Votre compte n’est associé à aucune entreprise.');
        }

        if (CompanySubscription::hasAccess($company)) {
            return $next($request);
        }

        if ($request->routeIs('billing.*', 'logout', 'profile.*', 'passkey.*', 'two-factor.*', 'password.*', 'user-profile-information.*')) {
            return $next($request);
        }

        return redirect()
            ->route('billing.index')
            ->with('error', 'Un abonnement actif est requis pour accéder à BizManager.');
    }
}
