# BizManager

BizManager est une application Laravel de gestion commerciale destinée aux petites et moyennes entreprises. L’interface est en français et les données métier sont isolées par entreprise.

## Fonctionnalités

- Tableau de bord avec ventes, factures impayées, dépenses du mois, alertes de stock, ventes récentes et produits les plus vendus.
- Rapports de période pour les ventes terminées, les achats reçus et les dépenses, avec export CSV.
- Gestion des produits, catégories, clients et fournisseurs; les listes des produits et clients sont filtrables et paginées.
- Enregistrement des ventes et achats avec workflow brouillon → validation/réception → annulation; le stock n’est modifié qu’à la validation et restauré lors d’une annulation; listes filtrables et paginées par numéro, tiers, statut et période.
- Création de factures à partir des ventes validées, avec date d’échéance, instantané client/produits et calcul de la taxe.
- Génération du PDF côté serveur, envoi de la facture par e-mail avec pièce jointe, enregistrement de paiements partiels et suivi du restant dû.
- Recherche et filtres de factures par numéro, client et statut de paiement (non payée, partielle, payée).
- Suivi des mouvements de stock et des dépenses, avec catégories de dépenses et filtres par période, catégorie ou description.
- Recherche globale de produits, clients, fournisseurs, ventes, achats, factures et dépenses.
- Comptes utilisateurs, inscription, authentification et contrôle d’accès par rôle.
- Abonnement SaaS via Laravel Cashier (Stripe) : essai initial, plans Starter/Pro/Business, limites d’utilisateurs par plan et gestion du moyen de paiement.

## Prérequis

- PHP 8.2 ou ultérieur et Composer.
- MySQL configuré et accessible depuis l’application.
- Node.js et npm pour compiler les ressources front-end.

## Installation locale (PowerShell)

Depuis la racine du projet :

```powershell
composer install
if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
}
```

Configurez ensuite les paramètres de l’application et de la base MySQL dans `.env` (`APP_URL`, `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`). Si `.env` existe déjà, modifiez uniquement les valeurs nécessaires ; ne le remplacez pas.

Pour une nouvelle installation uniquement, générez la clé d’application :

```powershell
php artisan key:generate
```

Avant d’appliquer des migrations, vérifiez que `.env` pointe vers la bonne base et examinez leur état :

```powershell
php artisan migrate:status
php artisan migrate --pretend
```

Si les migrations affichées sont bien attendues, appliquez-les avec `php artisan migrate`. Cette commande modifie le schéma de la base. Ne lancez pas `migrate:fresh` ni `db:wipe` sur une base contenant des données.

Installez et compilez les ressources, puis démarrez le serveur :

```powershell
npm install
npm run build
php artisan serve
```

L’application est alors disponible à l’adresse indiquée par Artisan, généralement `http://127.0.0.1:8000`.

Pour le développement avec Vite, la file d’attente et les journaux Laravel, utilisez `composer run dev` dans un terminal dédié.

## Tests et formatage

```powershell
php artisan test
composer test:coverage
vendor\bin\pint --test
```

La suite de tests utilise SQLite en mémoire via `phpunit.xml` et ne doit pas écrire dans la base MySQL configurée pour l’application. `composer test:coverage` nécessite un pilote de couverture (PCOV ou Xdebug) et fait échouer la commande sous 50 % de couverture.

Pour vérifier les dépendances, lancez `composer audit` et `npm audit --omit=dev`. Les correctifs disponibles sont appliqués via `composer update` et `npm update`; les avis restants qui exigent une montée de version majeure (par exemple Laravel 12 → 13) doivent être planifiés séparément, avec une passe de tests complète.

## Accès, abonnements et données

Les pages métier nécessitent une authentification. À l’inscription, un utilisateur peut créer une entreprise ou rejoindre une entreprise existante lorsque le flux d’inscription lui fournit un code d’accès. Ce code est valable 24 heures et à usage unique. Les opérations métier sont limitées à l’entreprise de l’utilisateur connecté et aux autorisations associées à son rôle.

BizManager intègre un MVP d’abonnement SaaS via **Laravel Cashier (Stripe)**. Une entreprise nouvellement créée démarre avec une période d’essai (`BILLING_TRIAL_DAYS`, 14 jours par défaut), puis doit disposer d’un abonnement actif pour accéder aux modules métier. Les routes d’abonnement (`/billing`) restent accessibles aux utilisateurs authentifiés pour régulariser la situation, et `BILLING_ENABLED=false` désactive temporairement le contrôle d’accès. La page `/billing` affiche les prix mensuels et annuels récupérés directement depuis Stripe (mis en cache 6 heures) ; si un prix est indisponible, le plan reste affiché sans montant et le checkout renvoie un message d’erreur explicite. Les abonnements sont facturés en euros (`CASHIER_CURRENCY=eur`), tandis que les factures clients de l’application restent en FCFA. Configurez les variables `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` et les identifiants de prix (`STRIPE_*_PRICE_ID`) dans `.env`, puis exposez le webhook Stripe vers `POST /stripe/webhook` (géré par Cashier). Créez un produit et deux prix (mensuel et annuel) par plan dans le dashboard Stripe, puis générez le webhook avec `php artisan cashier:webhook --url=https://votre-domaine/stripe/webhook` (ou manuellement depuis le dashboard, avec les événements `customer.subscription.*` et `customer.updated`). En développement, `stripe listen --all-snapshot --forward-to http://127.0.0.1:8000/stripe/webhook` crée le secret local et relaie les événements (les CLI Stripe récentes exigent `--all-snapshot` ou `--events ...`, `--forward-to` seul est refusé). Le script `scripts/stripe-listen.ps1` automatise l’opération : il lit `STRIPE_SECRET` dans `.env`, récupère le secret de signature via la CLI Stripe, l’écrit dans `STRIPE_WEBHOOK_SECRET`, puis démarre l’écoute (`-Check` pour seulement mettre à jour `.env`).

## Déploiement en production

Le dossier `.env.production.example` est la base de configuration production. Le serveur doit fournir PHP 8.2+ (extensions `bcmath`, `intl`, `mbstring`, `pdo_mysql`, `openssl`), MySQL/MariaDB, Node.js et un document root pointing sur `public/`.

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
cp .env.production.example .env
php artisan key:generate
```

Renseignez ensuite `.env` : `APP_URL` en HTTPS, identifiants DB dédiés (pas de `root`), `MAIL_MAILER=smtp` pour que la réinitialisation de mot de passe fonctionne, `SESSION_SECURE_COOKIE=true` et un `APP_KEY` propre à l’environnement. Activez `MYSQL_ATTR_SSL_CA` si le serveur DB le supporte.

Avant la migration, faites une sauvegarde puis vérifiez le schéma :

```bash
php artisan migrate:status
php artisan migrate --pretend
php artisan migrate
```

Ne lancez **jamais** `db:seed` en production : le seeder crée un administrateur de test (`test@example.com` / `password`). Achevons la mise en place avec :

```bash
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan optimize
```

Les dossiers `storage/`, `bootstrap/cache/` et `public/build/` doivent être accessibles en écriture par le serveur web. `public/hot` ne doit **pas** exister en production : sa présence force Vite à utiliser le serveur de développement local.

Si l’application est placée derrière un reverse proxy ou un load balancer, déclarez les proxies de confiance (`TrustProxies`) afin que Laravel détecte correctement le HTTPS et génère des URLs et cookies sécurisés. Vérifiez également que `storage/app/` est sauvegardé : il contient les PDF et pièces jointes générés.

Le endpoint `GET /up` sert de health-check. Les journaux utilisent le canal `daily` (14 jours de rétention) dès que `LOG_STACK=daily` est défini.

## Sauvegardes et rollback

- Sauvegardez la base avant chaque migration (`mysqldump`) et conservez les fichiers de `storage/app/`.
- Pour annuler une migration employant `down()`, utilisez `php artisan migrate:rollback --step=1`. La migration qui rend `company_id` obligatoire vérifie au préalable qu’aucun enregistrement n’est orphelin et échoue explicitement sinon.
- Après un rollback ou un changement de configuration, régénérez les caches (`php artisan optimize:clear` puis `php artisan optimize`).

## Intégration continue

Le workflow `.github/workflows/ci.yml` exécute, à chaque push et pull request : installation des dépendances, `pint --test`, `composer test:coverage` (seuil minimal 50 %) et `npm run build`. La suite de tests utilise SQLite en mémoire et n’affecte jamais la base applicative.
