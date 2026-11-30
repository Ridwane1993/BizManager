<?php

namespace App\Support;

use App\Models\Company;
use Laravel\Paddle\Subscription;

class CompanySubscription
{
    public static function currentPlanKey(Company $company): ?string
    {
        $subscription = $company->subscription('default');
        if (! $subscription instanceof Subscription) {
            return null;
        }

        $priceIds = collect($subscription->items ?? [])->pluck('price_id')->filter()->all();
        if ($priceIds === []) {
            $priceIds = array_filter([$subscription->items()->value('price_id')]);
        }

        foreach (config('billing.plans', []) as $key => $plan) {
            $planPrices = array_filter([
                $plan['monthly_price_id'] ?? null,
                $plan['yearly_price_id'] ?? null,
            ]);

            if ($priceIds !== [] && array_intersect($priceIds, $planPrices) !== []) {
                return $key;
            }
        }

        return null;
    }

    public static function hasAccess(Company $company): bool
    {
        if ($company->subscribed('default')) {
            return true;
        }

        if ($company->onGenericTrial()) {
            return true;
        }

        return $company->trial_ends_at !== null && $company->trial_ends_at->isFuture();
    }

    public static function planFor(Company $company): array
    {
        $key = self::currentPlanKey($company);
        $plans = config('billing.plans', []);

        if ($key !== null && isset($plans[$key])) {
            return array_merge(['key' => $key], $plans[$key]);
        }

        if ($company->onGenericTrial() || ($company->trial_ends_at !== null && $company->trial_ends_at->isFuture())) {
            $default = $plans['starter'] ?? (reset($plans) ?: []);
            $defaultKey = isset($plans['starter']) ? 'starter' : array_key_first($plans);

            return array_merge(['key' => $defaultKey, 'is_trial' => true], $default);
        }

        return ['key' => null, 'name' => 'Aucun', 'limits' => []];
    }

    public static function userLimit(Company $company): ?int
    {
        $plan = self::planFor($company);
        $limit = $plan['limits']['users'] ?? null;

        return is_numeric($limit) ? max((int) $limit, 0) : null;
    }

    public static function canAddUser(Company $company): bool
    {
        $limit = self::userLimit($company);
        if ($limit === null) {
            return true;
        }

        return $company->users()->count() < $limit;
    }
}
