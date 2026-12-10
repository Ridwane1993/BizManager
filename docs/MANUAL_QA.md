# Checklist de validation navigateur manuelle

Cette checklist complète les tests automatisés : elle vérifie le comportement réel de l’application dans un navigateur (clics, JavaScript, rendu, sessions, e-mails et PDF).

> **Important** : utilise un environnement de développement ou de test. Ne lance pas ces scénarios contre la base de production.

---

## Préparation

```powershell
cd C:\Dev\BizManager
php artisan serve
npm run dev
```

Ouvrir ensuite : http://127.0.0.1:8000

Vérifier dans le `.env` de développement :

```dotenv
MAIL_MAILER=log
```

Les e-mails seront écrits dans `storage/logs/laravel.log` au lieu d’être réellement envoyés.

### Comptes nécessaires

- [ ] Un compte administrateur dans l’**entreprise A**
- [ ] Un compte administrateur ou employé dans l’**entreprise B**
- [ ] Un utilisateur non-admin dans l’entreprise A, pour tester les permissions

### Légende

- `✓` : conforme
- `✗` : anomaly / à corriger
- `N/A` : non applicable

---

## 1. Inscription et entreprise

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 1.1 | Créer une nouvelle entreprise depuis `/register` | Redirection vers `/dashboard`, utilisateur connecté avec le rôle `admin` | [ ] | |
| 1.2 | Vérifier `auth()->user()->company_id` en base | L’utilisateur est rattaché à la nouvelle entreprise | [ ] | |
| 1.3 | Générer un code d’invitation depuis `Utilisateurs` | Code affiché, valable 24 h, stocké uniquement haché en base | [ ] | |
| 1.4 | S’inscrire avec le code d’invitation | L’utilisateur rejoint l’entreprise existante, aucun doublon d’entreprise | [ ] | |
| 1.5 | S’inscrire avec un code invalide ou expiré | Erreur `join_code`, aucun utilisateur créé | [ ] | |
| 1.6 | Réutiliser un code déjà consommé | Refusé | [ ] | |

---

## 2. Connexion, session et permissions

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 2.1 | Se connecter avec un compte valide | Redirection vers `/dashboard` | [ ] | |
| 2.2 | Accéder à une page protégé en mode invité | Redirection vers `/login` | [ ] | |
| 2.3 | Se déconnecter puis revenir en arrière dans le navigateur | Accès refusé, pas de fuite de données | [ ] | |
| 2.4 | Se connecter avec un employé | Les actions réservées aux admins sont masquées ou refusées | [ ] | |
| 2.5 | Enregistrer/ utiliser une passkey si disponible | Enregistrement et connexion fonctionnels, messages clairs sinon | [ ] | |

---

## 3. Catalogue : catégories et produits

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 3.1 | Créer une catégorie | Elle apparaît dans la liste | [ ] | |
| 3.2 | Créer une catégorie avec le même nom | Refusé (unicité par entreprise) | [ ] | |
| 3.3 | Modifier une catégorie utilisée par un produit | Modification acceptée sans casser le produit | [ ] | |
| 3.4 | Supprimer une catégorie utilisée | Refusé avec message explicite | [ ] | |
| 3.5 | Créer un produit avec prix, stock et seuil d’alerte | Produit enregistré, valeurs cohérentes en fiche | [ ] | |
| 3.6 | Créer un produit avec une référence existante | Refusé (unicité par entreprise) | [ ] | |
| 3.7 | Modifier un produit sans changer sa référence | Modification acceptée | [ ] | |
| 3.8 | Rechercher un produit par nom ou référence | Résultats filtrés | [ ] | |
| 3.9 | Filtrer les produits en stock faible | Seuls les produits sous le seuil apparaissent | [ ] | |

---

## 4. Clients et fournisseurs

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 4.1 | Créer un client | Client visible dans la liste | [ ] | |
| 4.2 | Modifier un client | Données mises à jour | [ ] | |
| 4.3 | Rechercher un client | Résultats filtrés par nom ou e-mail | [ ] | |
| 4.4 | Supprimer un client sans vente | Suppression acceptée | [ ] | |
| 4.5 | Supprimer un client avec ventes | Refusé avec message explicite | [ ] | |
| 4.6 | Créer et modifier un fournisseur | Même comportement que le client | [ ] | |
| 4.7 | Supprimer un fournisseur avec achats | Refusé avec message explicite | [ ] | |

---

## 5. Ventes : workflow brouillon → validation → annulation

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 5.1 | Créer une vente en **brouillon** | Statut « En attente », stock inchangé | [ ] | |
| 5.2 | Ajouter plusieurs produits et vérifier le total | Sous-totaux et total corrects en `fr-FR` / FCFA | [ ] | |
| 5.3 | Valider une vente en brouillon | Statut « Terminée », stock décrémenté | [ ] | |
| 5.4 | Tenter de valider avec stock insuffisant | Refus clair, stock inchangé | [ ] | |
| 5.5 | Annuler une vente validée | Statut « Annulée », stock restauré | [ ] | |
| 5.6 | Annuler une vente déjà facturée | Refusé | [ ] | |
| 5.7 | Modifier une vente en brouillon | Lignes produits conservées, totaux recalculés | [ ] | |
| 5.8 | Filtrer les ventes par statut et par dates | Résultats cohérents | [ ] | |

> **Note** : l’annulation d’une vente validée crée un mouvement compensatoire `return` (par exemple `+3`) sans supprimer la sortie `-3`. L’historique reste auditable et le stock net revient à sa valeur initiale.

---

## 6. Achats : workflow brouillon → réception → annulation

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 6.1 | Créer un achat en **brouillon** | Statut « En attente », stock inchangé | [ ] | |
| 6.2 | Ajouter plusieurs produits avec prix d’achat | Total correct | [ ] | |
| 6.3 | Réceptionner un achat en brouillon | Statut « Reçu », stock incrémenté | [ ] | |
| 6.4 | Annuler un achat réceptionné | Statut « Annulé », stock restauré à la baisse | [ ] | |
| 6.5 | Modifier un achat en brouillon | Lignes conservées, totaux recalculés | [ ] | |
| 6.6 | Filtrer les achats par statut et par dates | Résultats cohérents | [ ] | |

---

## 7. Mouvements de stock manuels

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 7.1 | Créer une entrée de stock | Stock augmenté, mouvement visible dans l’historique | [ ] | |
| 7.2 | Créer une sortie de stock | Stock diminué | [ ] | |
| 7.3 | Créer un ajustement avec quantité négative | Accepté, aide JS adaptée dans le formulaire | [ ] | |
| 7.4 | Créer un mouvement avec quantité `0` hors ajustement | Refusé | [ ] | |
| 7.5 | Modifier un mouvement manuel | Stock recalculé correctement | [ ] | |
| 7.6 | Tenter de modifier/supprimer un mouvement automatique | Refusé | [ ] | |

---

## 8. Facturation avancée

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 8.1 | Créer une facture depuis une vente terminée | Facture créée avec snapshot client/produits | [ ] | |
| 8.2 | Vérifier la date d’échéance par défaut | 30 jours après la date d’émission (ou valeur configurée) | [ ] | |
| 8.3 | Saisir une date d’échéance passée | Refusé | [ ] | |
| 8.4 | Vérifier le calcul TVA/total dans le formulaire | Recalcul JS correct, total serveur cohérent | [ ] | |
| 8.5 | Télécharger le PDF | PDF lisible, montants et statut corrects | [ ] | |
| 8.6 | Envoyer la facture par e-mail | E-mail présent dans `storage/logs/laravel.log`, PDF joint | [ ] | |
| 8.7 | Envoyer une facture dont le client n’a pas d’e-mail | Erreur claire, aucun envoi | [ ] | |
| 8.8 | Enregistrer un paiement partiel | Statut « Partiellement payée », montant restant correct | [ ] | |
| 8.9 | Enregistrer un montant supérieur au restant dû | Refusé avec erreur sur `amount` | [ ] | |
| 8.10 | Compléter le paiement | Statut « Payée » | [ ] | |
| 8.11 | Marquer manuellement payée / non payée | Statut mis à jour | [ ] | |
| 8.12 | Tenter d’annuler une vente facturée | Refusé | [ ] | |
| 8.13 | Corriger une facture non envoyée, non réglée et sans paiement | Taux, échéance et notes modifiables ; totaux recalculés | [ ] | |
| 8.14 | Supprimer un paiement saisi par erreur | Paiement retiré, statut et restant dus recalculés | [ ] | |
| 8.15 | Supprimer une facture non envoyée puis la recréer depuis la vente | Suppression autorisée, nouvelle facture possible | [ ] | |

> **Règle de correction** : le client, les produits et les prix unitaires restent figés. Une facture envoyée, réglée ou déjà associée à un paiement ne peut plus être corrigée ni supprimée.

---

## 9. Dépenses et catégories de dépenses

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 9.1 | Créer une catégorie de dépense | Visible dans la liste | [ ] | |
| 9.2 | Créer un doublon de catégorie | Refusé (unicité par entreprise) | [ ] | |
| 9.3 | Créer une dépense | Montant et date corrects | [ ] | |
| 9.4 | Modifier une dépense | Données mises à jour | [ ] | |
| 9.5 | Filtrer les dépenses par dates et catégorie | Résultats cohérents | [ ] | |
| 9.6 | Supprimer une dépense | Suppression acceptée | [ ] | |

---

## 10. Rapports et tableau de bord

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 10.1 | Ouvrir `/dashboard` | Graphiques chargés, chiffres cohérents | [ ] | |
| 10.2 | Changer la période des ventes (semaine/mois/trimestre) | Graphique et libellés mis à jour sans rechargement | [ ] | |
| 10.3 | Ouvrir les rapports avec période par défaut | Données affichées | [ ] | |
| 10.4 | Filtrer les rapports par dates | Totaux cohérents | [ ] | |
| 10.5 | Saisir une date de fin avant la date de début | Erreur claire | [ ] | |
| 10.6 | Exporter un rapport CSV | Fichier téléchargé, contenu filtré | [ ] | |
| 10.7 | Export avec filtre invalide | Redirection avec erreurs de session | [ ] | |

---

## 11. Utilisateurs et rôles

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 11.1 | Créer un utilisateur depuis `Utilisateurs` | Utilisateur rattaché à l’entreprise courante | [ ] | |
| 11.2 | Modifier son nom, e-mail et rôle | Modification enregistrée | [ ] | |
| 11.3 | Laisser le mot de passe vide lors d’une modification | Mot de passe inchangé | [ ] | |
| 11.4 | Retirer son propre rôle admin | Refusé | [ ] | |
| 11.5 | Retirer le rôle admin du dernier administrateur | Refusé | [ ] | |
| 11.6 | Supprimer son propre compte | Refusé | [ ] | |
| 11.7 | Supprimer le dernier administrateur | Refusé | [ ] | |
| 11.8 | Se connecter avec l’utilisateur créé | Connexion fonctionnelle | [ ] | |

---

## 12. Isolation multi-entreprise

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 12.1 | Avec le compte A, ouvrir un utilisateur du compte B | 404 / accès refusé | [ ] | |
| 12.2 | Avec le compte A, ouvrir un produit du compte B | 404 / accès refusé | [ ] | |
| 12.3 | Tenter de créer une vente avec un client du compte B | Erreur de validation `client_id` | [ ] | |
| 12.4 | Tenter de créer une facture pour une vente du compte B | Accès refusé | [ ] | |
| 12.5 | Vérifier que la recherche globale du compte A n’affiche rien du compte B | Aucune donnée étrangère | [ ] | |
| 12.6 | Vérifier que les rapports du compte A excluent le compte B | Totaux isolés | [ ] | |

---

## 13. Interface, responsive et accessibilité

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 13.1 | Ouvrir l’application sur grand écran | Mise en page correcte | [ ] | |
| 13.2 | Ouvrir sur mobile ou réduire la fenêtre | Sidebar toggle fonctionnel, pas de débordement | [ ] | |
| 13.3 | Parcourir un formulaire au clavier | Champs atteignables, focus visible | [ ] | |
| 13.4 | Déclencher une erreur de validation | Alertes lisibles, erreurs près des champs | [ ] | |
| 13.5 | Vérifier les messages de succès | Alertes affichées après création/modification/suppression | [ ] | |

---

## 14. Journalisation et erreurs

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 14.1 | Déclencher une erreur applicative | Aucune trace sensible (mot de passe, token) dans `storage/logs/laravel.log` | [ ] | |
| 14.2 | Vérifier l’e-mail de facture dans les logs | Contenu lisible, pièce jointe présente | [ ] | |
| 14.3 | Tester `GET /up` | Réponse saine | [ ] | |
| 14.4 | Vérifier la console navigateur | Aucune erreur JavaScript bloquante sur les parcours testés | [ ] | |

---

## 15. Abonnements et essai

| # | Scénario | Résultat attendu | OK | Observé |
|---|---|---|---|---|
| 15.1 | Créer une nouvelle entreprise | Essai initial de 14 jours (ou `BILLING_TRIAL_DAYS`), accès aux modules métier | [ ] | |
| 15.2 | Passer `trial_ends_at` dans le passé puis ouvrir une page métier | Redirection vers `/billing` avec message explicite | [ ] | |
| 15.3 | Ouvrir `/billing` | Statut, plan actuel et nombre d’utilisateurs cohérents | [ ] | |
| 15.4 | Ajouter un utilisateur au-delà de la limite du plan | Refus avec message, aucun utilisateur créé | [ ] | |
| 15.5 | S’inscrire avec un code d’invitation d’une entreprise sans abonnement ni essai | Refusé sur `join_code` | [ ] | |
| 15.6 | Lancer un checkout sans clés Stripe configurées | Message d’erreur explicite, pas de page 500 | [ ] | |
| 15.7 | Lancer un checkout avec des clés Stripe de test valides | Redirection vers Stripe Checkout, retour vers `/billing` après paiement | [ ] | |
| 15.8 | Envoyer un webhook Stripe signé vers `POST /stripe/webhook` | Webhook accepté, abonnement enregistré localement | [ ] | |
| 15.9 | Exécuter `php artisan billing:backfill-trials --dry-run` | Entreprises concernées listées, base inchangée | [ ] | |
| 15.10 | Exécuter `php artisan billing:backfill-trials` | Essai accordé aux entreprises sans abonnement ni essai | [ ] | |
| 15.11 | Depuis `/billing`, choisir un autre plan alors qu’un abonnement est actif | Abonnement Stripe modifié, aucun second abonnement créé | [ ] | |
| 15.12 | Depuis `/billing`, cliquer sur le plan déjà actif | Message informatif, aucun nouveau checkout | [ ] | |
| 15.13 | Ouvrir `/billing` avec des prix Stripe configurés | Montants mensuel et annuel affichés (format FCFA), cohérents avec le dashboard Stripe | [ ] | |
| 15.14 | Rendre Stripe indisponible (clé invalide ou réseau coupé) puis ouvrir `/billing` | Page affichée sans montant, pas de page 500 | [ ] | |

> **Note** : en développement, `stripe listen --forward-to http://127.0.0.1:8000/stripe/webhook` fournit le secret `STRIPE_WEBHOOK_SECRET` et relaie les événements. Utilisez les clés `pk_test_…` / `sk_test_…` tant que l’application n’est pas en production.

---

## Synthèse

| Indicateur | Valeur |
|---|---|
| Date de validation | |
| Navigateur / version | |
| Environnement | |
| Scénarios réussis | |
| Scénarios en échec | |
| Anomalies bloquantes | |

### Anomalies détectées

| # | Scénario | Gravité | Description | Correctif proposé |
|---|---|---|---|---|
| 1 | 5.1 | Mineur | Le total d’une vente à `28,50` s’affichait `29` en liste et en fiche | Corrigé : tous les montants FCFA sont affichés avec 2 décimales |
| 2 | 19 | Mineur | Le formulaire de vente affichait `9,5` au lieu de `9,50` | Corrigé : formateur JS à 2 décimales, comme la facture |

### Conclusion

- [ ] Prêt pour mise en production
- [ ] Prêt avec réserves
- [ ] Non prêt — corrections nécessaires

Signature : ______________________________
