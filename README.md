# Paiements HMAC et Stripe

Le projet expose deux flux séparés : `POST /api/v1/webhooks/payment` est le webhook simulé HMAC-SHA256 demandé par le cahier des charges de l’examen ; `POST /api/v1/webhooks/stripe` reçoit les événements Stripe réels. Le bouton « Payer avec Stripe » ouvre une page Stripe Checkout hébergée. Le montant vient du prix du cours côté serveur, et seul un webhook signé peut confirmer le paiement.

Configurer `WEBHOOK_SECRET` dans `backend/.env` pour le webhook simulé. La valeur de démonstration `secret_examen_2027` est réservée aux tests locaux.

Configurer ces variables dans `backend/.env` :

- `STRIPE_SECRET_KEY` : clé secrète Stripe (`sk_test_...` pour les essais, `sk_live_...` en production).
- `STRIPE_PUBLISHABLE_KEY` : clé publique du compte. Checkout étant hébergé et créé côté serveur, cette version ne l’utilise pas dans le frontend.
- `STRIPE_WEBHOOK_SECRET` : secret du webhook Stripe (`whsec_...`).
- `STRIPE_CURRENCY` : devise de paiement acceptée par le compte Stripe, par exemple `usd` ou `eur` ; `mga` n’est pas utilisé.
- `STRIPE_MGA_PER_CURRENCY_UNIT` : taux de conversion, c’est-à-dire le nombre d’Ariary correspondant à une unité de `STRIPE_CURRENCY`. Exemple : pour un cours à 50 000 Ar et un taux de 5 000 Ar/USD, la Checkout Session est de 10 USD. Actualiser le taux selon votre source et votre politique de prix.
- `FRONTEND_URL` : origine du frontend, par exemple `http://localhost:5173` en local ou l’URL HTTPS du site en production.

Dans Stripe, créer un endpoint webhook vers `https://<domaine-api>/api/v1/webhooks/stripe` et sélectionner `checkout.session.completed` et `checkout.session.async_payment_succeeded` (ou `payment_intent.succeeded` pour les paiements directs). Copier le secret fourni dans `STRIPE_WEBHOOK_SECRET`. Ne pas configurer le webhook Stripe vers `/webhooks/payment` : cette route vérifie la signature HMAC de l’examen. En local, utiliser Stripe CLI pour transférer les événements vers `http://127.0.0.1:8000/api/v1/webhooks/stripe`, puis placer son secret `whsec_...` dans `.env`.

Après modification de `.env`, exécuter `php artisan config:clear` dans `backend`. Les clés Stripe ne doivent jamais être ajoutées au frontend, commitées dans Git ou partagées publiquement. Stripe n’accepte que les comptes marchands ouverts dans les pays/régions pris en charge ; vérifier l’éligibilité du compte et la devise dans le Dashboard Stripe.
# École Formation — Gestion des étudiants

Plateforme de gestion avec API Laravel 12, authentification Sanctum et interface React + Vite. Les jetons Sanctum sont opaques (non JWT) et s’utilisent avec l’en-tête `Authorization: Bearer <token>`.

## Installation et lancement (5 étapes)

1. Installer les dépendances : depuis `backend/`, exécuter `composer install` ; depuis `frontend/`, exécuter `npm install`.
2. Copier `backend/.env.example` vers `backend/.env`, générer la clé avec `php artisan key:generate` depuis `backend/`, puis renseigner la connexion MySQL. Copier aussi `frontend/.env.example` vers `frontend/.env` si l’API n’est pas à `http://127.0.0.1:8000`.
3. Créer la base `gestion_etudiant`, puis depuis `backend/` exécuter `php artisan migrate --seed`.
4. Démarrer l’API : depuis `backend/`, exécuter `php artisan serve`.
5. Démarrer l’interface : depuis `frontend/`, exécuter `npm run dev`, puis ouvrir l’URL Vite affichée (par défaut `http://localhost:5173`).

## Compte de démonstration

- E-mail : `test@example.com`
- Mot de passe : `password`

Les seeders créent 3 formateurs, 5 cours, 4 étudiants, 6 inscriptions et ce compte utilisateur.

## Fonctionnalités

- Étudiants : recherche, création, modification et suppression.
- Cours : recherche, tri par prix, CRUD, formateur et nombre d’inscriptions ; génération de description marketing IA.
- Formateurs : liste publique et création authentifiée.
- Inscriptions : création, détection des doublons (409), filtres de statut et passage à « terminée ».
- Paiement : Stripe Checkout et webhook Stripe signé.
- Documentation interactive : `http://127.0.0.1:8000/api/documentation` ; spécification OpenAPI dans `backend/openapi.yaml`.
- Collection Postman v2.1 : `backend/collection_ecole_Etudiant.json` ; environnement : `backend/env_dev_Etudiant.json`.

## Configuration IA

Configurer les variables uniquement dans `backend/.env` :

- `OPENAI_API_KEY` : clé émise par le fournisseur choisi.
- `OPENAI_BASE_URL` : URL de base de l’API compatible OpenAI, généralement terminée par `/v1` (ex. `https://openrouter.ai/api/v1`). Ne pas ajouter `/chat/completions` si ce n’est pas nécessaire ; le backend l’ajoute automatiquement et accepte aussi une URL complète.
- `OPENAI_MODEL` : identifiant exact d’un modèle disponible pour cette clé chez ce fournisseur. Les modèles gratuits peuvent être retirés ou momentanément indisponibles.

Après une modification de `.env`, exécuter `php artisan config:clear` depuis `backend/` et redémarrer le serveur Laravel. En cas de refus HTTP 400, l’API renvoie maintenant le message de diagnostic du fournisseur (par exemple modèle inconnu ou indisponible) ; les erreurs sont aussi inscrites dans le journal Laravel sans la clé API. Ne jamais committer `.env` ni une vraie clé API.

## Vérification

Depuis `backend/`, exécuter `php artisan test`. Depuis `frontend/`, exécuter `npm run build`.