@extends('layouts.app')

@section('title', 'Abonnement')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Abonnement</h1>
            <p class="text-muted mb-0">Gérez l'abonnement de votre entreprise.</p>
        </div>
        @if ($subscription)
            <form method="POST" action="{{ route('billing.portal') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary">
                    <i class="bi bi-credit-card me-1"></i> Gérer la facturation
                </button>
            </form>
        @endif
    </div>

    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if (request('checkout') === 'success')
        <div class="alert alert-success">
            <i class="bi bi-check-circle me-2"></i>
            Paiement confirmé. Votre abonnement sera activé dès réception de la confirmation Stripe.
        </div>
    @elseif (request('checkout') === 'cancel')
        <div class="alert alert-warning">
            <i class="bi bi-info-circle me-2"></i>
            Paiement annulé. Vous pouvez choisir un plan à tout moment.
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-center">
                <div class="col-md-3">
                    <div class="text-muted small">Entreprise</div>
                    <div class="fw-semibold">{{ $company->name }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Statut</div>
                    @if ($company->subscribed('default'))
                        <span class="badge bg-success">Abonnement actif</span>
                    @elseif ($company->onGenericTrial())
                        <span class="badge bg-info text-dark">Essai jusqu'au {{ $company->trialEndsAt()?->format('d/m/Y') }}</span>
                    @else
                        <span class="badge bg-warning text-dark">Aucun abonnement actif</span>
                    @endif
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Plan actuel</div>
                    <div class="fw-semibold">{{ $currentPlan['name'] ?? 'Aucun' }}</div>
                    <div class="small text-muted">{{ $userCount }} utilisateur(s){{ $userLimit ? ' / '.$userLimit : '' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Abonnement Stripe</div>
                    @if ($subscription)
                        <div class="fw-semibold">{{ ucfirst($subscription->stripe_status) }}</div>
                        <div class="small text-muted">
                            @if ($subscription->ends_at)
                                Fin de période : {{ $subscription->ends_at->format('d/m/Y') }}
                            @else
                                Renouvellement automatique
                            @endif
                        </div>
                    @else
                        <div class="text-muted">Aucun abonnement enregistré.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if (! config('cashier.secret'))
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Stripe n'est pas encore configuré. Ajoutez les variables <code>STRIPE_*</code> dans <code>.env</code> pour activer le checkout réel.
        </div>
    @endif

    <div class="row g-4">
        @foreach ($plans as $plan)
            @php($isCurrent = ($currentPlan['key'] ?? null) === $plan['key'])
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm h-100 {{ $isCurrent ? 'border border-primary' : '' }}">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <h2 class="h5 mb-0">{{ $plan['name'] }}</h2>
                            @if ($isCurrent)
                                <span class="badge bg-primary">Plan actuel</span>
                            @endif
                        </div>
                        <p class="text-muted">{{ $plan['description'] }}</p>
                        <div class="mb-3">
                            @if (! empty($plan['prices']['monthly']))
                                <div class="d-flex align-items-baseline gap-2">
                                    <span class="h4 mb-0">{{ $plan['prices']['monthly'] }}</span>
                                    <span class="text-muted">/ mois</span>
                                </div>
                            @endif
                            @if (! empty($plan['prices']['yearly']))
                                <div class="small text-muted mt-1">
                                    {{ ! empty($plan['prices']['monthly']) ? 'ou ' : '' }}{{ $plan['prices']['yearly'] }} / an
                                </div>
                            @endif
                        </div>
                        <ul class="list-unstyled mb-4">
                            @foreach ($plan['features'] as $feature)
                                <li class="mb-2"><i class="bi bi-check-circle text-success me-2"></i>{{ $feature }}</li>
                            @endforeach
                        </ul>

                        <div class="mt-auto">
                            <form method="POST" action="{{ route('billing.checkout') }}" class="d-grid gap-2">
                                @csrf
                                <input type="hidden" name="plan" value="{{ $plan['key'] }}">
                                <input type="hidden" name="billing_period" value="monthly">
                                <button type="submit" class="btn {{ $isCurrent ? 'btn-outline-primary' : 'btn-primary' }}">Choisir {{ $plan['name'] }} (mensuel)</button>
                            </form>
                            <form method="POST" action="{{ route('billing.checkout') }}" class="d-grid gap-2 mt-2">
                                @csrf
                                <input type="hidden" name="plan" value="{{ $plan['key'] }}">
                                <input type="hidden" name="billing_period" value="yearly">
                                <button type="submit" class="btn btn-outline-primary">Choisir {{ $plan['name'] }} (annuel)</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

</div>
@endsection
