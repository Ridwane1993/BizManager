<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;

class BackfillCompanyTrials extends Command
{
    protected $signature = 'billing:backfill-trials
        {--days= : Nombre de jours d’essai à accorder (défaut : config billing.trial_days)}
        {--dry-run : Affiche les entreprises concernées sans modifier la base}
        {--include-subscribed : Inclut aussi les entreprises avec abonnement actif (non recommandé)}';

    protected $description = 'Accorde un essai initial aux entreprises existantes sans abonnement ni essai.';

    public function handle(): int
    {
        $days = $this->option('days');
        $days = is_numeric($days) ? (int) $days : (int) config('billing.trial_days', 14);
        $days = max($days, 0);
        $dryRun = (bool) $this->option('dry-run');
        $includeSubscribed = (bool) $this->option('include-subscribed');

        $query = Company::query()
            ->whereNull('trial_ends_at')
            ->orderBy('id');

        $companies = $query->get();
        $eligible = $companies->filter(function (Company $company) use ($includeSubscribed): bool {
            if ($includeSubscribed) {
                return true;
            }

            if (method_exists($company, 'subscribed') && $company->subscribed('default')) {
                return false;
            }

            if (method_exists($company, 'onGenericTrial') && $company->onGenericTrial()) {
                return false;
            }

            return true;
        })->values();

        if ($eligible->isEmpty()) {
            $this->info('Aucune entreprise à rattraper.');

            return self::SUCCESS;
        }

        $trialEndsAt = now()->addDays($days);

        $this->line(($dryRun ? '[DRY-RUN] ' : '').$eligible->count().' entreprise(s) concernées, essai jusqu’au '.$trialEndsAt->toDateTimeString().'.');

        foreach ($eligible as $company) {
            $this->line('- #'.$company->id.' '.$company->name);

            if ($dryRun) {
                continue;
            }

            $company->forceFill(['trial_ends_at' => $trialEndsAt])->save();

            if (config('cashier.api_key') && method_exists($company, 'createAsCustomer')) {
                $customer = $company->customer;
                if ($customer) {
                    $customer->update(['trial_ends_at' => $trialEndsAt]);
                } else {
                    $company->createAsCustomer([
                        'name' => $company->name,
                        'email' => $company->email,
                        'trial_ends_at' => $trialEndsAt,
                    ]);
                }
            }
        }

        $this->info($dryRun ? 'Aucune modification appliquée.' : 'Rattrapage terminé.');

        return self::SUCCESS;
    }
}
