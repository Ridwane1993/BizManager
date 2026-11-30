<?php

return [
    'enabled' => env('BILLING_ENABLED', true),
    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),

    'plans' => [
        'starter' => [
            'name' => 'Starter',
            'description' => 'Pour démarrer et gérer l’essentiel.',
            'monthly_price_id' => env('PADDLE_STARTER_MONTHLY_PRICE_ID'),
            'yearly_price_id' => env('PADDLE_STARTER_YEARLY_PRICE_ID'),
            'limits' => ['users' => 3],
            'features' => [
                '1 entreprise',
                'Jusqu’à 3 utilisateurs',
                'Produits, ventes, achats et factures',
            ],
        ],
        'pro' => [
            'name' => 'Pro',
            'description' => 'Pour les équipes qui veulent piloter leur activité.',
            'monthly_price_id' => env('PADDLE_PRO_MONTHLY_PRICE_ID'),
            'yearly_price_id' => env('PADDLE_PRO_YEARLY_PRICE_ID'),
            'limits' => ['users' => 10],
            'features' => [
                'Jusqu’à 10 utilisateurs',
                'Rapports et export CSV',
                'Support prioritaire',
            ],
        ],
        'business' => [
            'name' => 'Business',
            'description' => 'Pour les structures avec des besoins avancés.',
            'monthly_price_id' => env('PADDLE_BUSINESS_MONTHLY_PRICE_ID'),
            'yearly_price_id' => env('PADDLE_BUSINESS_YEARLY_PRICE_ID'),
            'limits' => ['users' => null],
            'features' => [
                'Utilisateurs illimités',
                'Multi-utilisateurs et permissions',
                'Accompagnement dédié',
            ],
        ],
    ],
];
