<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $days = max((int) config('billing.trial_days', 14), 0);
        $trialEndsAt = now()->addDays($days);

        DB::table('companies')
            ->whereNull('trial_ends_at')
            ->orderBy('id')
            ->chunkById(100, function ($companies) use ($trialEndsAt): void {
                $ids = collect($companies)
                    ->filter(function ($company): bool {
                        $hasActiveSubscription = Schema::hasTable('subscriptions')
                            && Schema::hasColumn('subscriptions', 'billable_type')
                            && DB::table('subscriptions')
                                ->where('billable_type', Company::class)
                                ->where('billable_id', $company->id)
                                ->where('type', 'default')
                                ->whereIn('status', ['active', 'trialing', 'past_due', 'paused'])
                                ->exists();

                        if ($hasActiveSubscription) {
                            return false;
                        }

                        $hasGenericTrial = Schema::hasTable('customers')
                            && DB::table('customers')
                                ->where('billable_type', Company::class)
                                ->where('billable_id', $company->id)
                                ->whereNotNull('trial_ends_at')
                                ->where('trial_ends_at', '>', now())
                                ->exists();

                        return ! $hasGenericTrial;
                    })
                    ->pluck('id')
                    ->all();

                if ($ids !== []) {
                    DB::table('companies')->whereIn('id', $ids)->update(['trial_ends_at' => $trialEndsAt]);
                }
            });
    }

    public function down(): void
    {
        // No-op : impossible de distinguer de façon fiable les essais rattrapés des essais légitimes.
    }
};
