<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Throwable;

class PlanPrices
{
    /**
     * Devises Stripe sans décimales : le montant est déjà exprimé à l'unité.
     *
     * @var array<int, string>
     */
    private const ZERO_DECIMAL_CURRENCIES = [
        'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga',
        'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf',
    ];

    /**
     * Retourne les libellés de prix mensuel et annuel d'un plan.
     *
     * @param  array<string, mixed>  $plan
     * @return array{monthly: string|null, yearly: string|null}
     */
    public static function forPlan(array $plan): array
    {
        return [
            'monthly' => self::label($plan['monthly_price_id'] ?? null),
            'yearly' => self::label($plan['yearly_price_id'] ?? null),
        ];
    }

    /**
     * Récupère le prix Stripe et le formate, ou retourne null si indisponible.
     */
    public static function label(?string $priceId): ?string
    {
        if (! is_string($priceId) || $priceId === '' || ! config('cashier.secret')) {
            return null;
        }

        try {
            $price = Cache::remember(
                'stripe.price.'.$priceId,
                now()->addHours(6),
                function () use ($priceId): array {
                    $price = Cashier::stripe()->prices->retrieve($priceId);

                    return [
                        'unit_amount' => $price->unit_amount ?? null,
                        'currency' => $price->currency ?? null,
                    ];
                },
            );
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return self::format($price);
    }

    /**
     * @param  array{unit_amount: int|null, currency: string|null}  $price
     */
    private static function format(array $price): ?string
    {
        $amount = $price['unit_amount'] ?? null;

        if (! is_int($amount)) {
            return null;
        }

        $currency = strtolower((string) ($price['currency'] ?? config('cashier.currency', 'xof')));
        $isZeroDecimal = in_array($currency, self::ZERO_DECIMAL_CURRENCIES, true);
        $decimals = $isZeroDecimal ? 0 : 2;

        return number_format($amount / (10 ** $decimals), $decimals, ',', ' ')
            .' '.self::symbol($currency);
    }

    private static function symbol(string $currency): string
    {
        return match ($currency) {
            'xof', 'xaf' => 'FCFA',
            'eur' => '€',
            'usd' => '$',
            'gbp' => '£',
            default => strtoupper($currency),
        };
    }
}
