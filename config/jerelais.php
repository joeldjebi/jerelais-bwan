<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Numéros de téléphone
    |--------------------------------------------------------------------------
    |
    | Le numéro est stocké chiffré ; la recherche et la détection de doublons
    | passent par une empreinte HMAC calculée avec cette clé.
    |
    */

    'phone' => [
        'hash_key' => env('PHONE_HASH_KEY') ?: env('APP_KEY'),
        'default_country_code' => '225',
    ],

    /*
    |--------------------------------------------------------------------------
    | Codes de vérification SMS (MOB-01)
    |--------------------------------------------------------------------------
    */

    'otp' => [
        'length' => 4,
        'ttl_minutes' => 5,
        'max_attempts' => 5,
        'requests_per_phone' => 3,
        // Par adresse IP : les opérateurs mobiles partagent une même adresse entre de nombreux abonnés (CGNAT).
        'requests_per_ip' => (int) env('OTP_REQUESTS_PER_IP', 60),
        'requests_window_minutes' => 15,
        'verify_per_ip_per_minute' => (int) env('OTP_VERIFY_PER_IP_PER_MINUTE', 60),
        // Indicatifs autorisés à recevoir un code (protection contre la fraude aux SMS internationaux), séparés par des virgules.
        'allowed_prefixes' => array_values(array_filter(array_map('trim', explode(',', (string) env('OTP_ALLOWED_PREFIXES', '+225'))))),
        // Plafond de SMS de code envoyés par heure sur toute la plateforme : borne le coût d'une attaque. 0 : pas de plafond.
        'global_per_hour' => (int) env('OTP_GLOBAL_PER_HOUR', 300),
        // Code fixe transitoire (ex. 1234) tant qu'aucun fournisseur de SMS n'est branché : voir App\Domain\Auth\Support\OtpPolicy.
        'fixed_code' => env('OTP_FIXED_CODE'),
        // Numéros autorisés à utiliser le code fixe, séparés par des virgules ; vide : tous les numéros.
        'fixed_code_numbers' => env('OTP_FIXED_CODE_NUMBERS', ''),
        // Comptes de test des stores (App Store, Google Play) : ces numéros, et eux seuls, se connectent avec
        // OTP_REVIEW_CODE, sans SMS, même quand un vrai fournisseur de SMS est branché. Vide : désactivé.
        'review_numbers' => env('OTP_REVIEW_NUMBERS', ''),
        'review_code' => env('OTP_REVIEW_CODE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mot de passe de l'application mobile (MOB-01)
    |--------------------------------------------------------------------------
    | Au moins 8 caractères ; numéro bloqué après plusieurs erreurs (toutes adresses IP confondues).
    | Un mot de passe oublié se redéfinit après une connexion par code SMS, sans l'ancien, pendant reset_window_minutes.
    */

    'app_password' => [
        'min_length' => 8,
        'max_failures' => 5,
        'lock_minutes' => 15,
        'reset_window_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Passerelle SMS
    |--------------------------------------------------------------------------
    |
    | « log » écrit le message dans le journal local (développement uniquement,
    | refusé en production). L'agrégateur local sera branché dès qu'il est choisi.
    |
    */

    // « log » : journal local ; « mailpit » : chaque SMS arrive dans Mailpit (recette locale). Jamais en production.
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'sender' => env('SMS_SENDER', 'JE RELAIS'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications push (MOB-21)
    |--------------------------------------------------------------------------
    |
    | « fcm » : Firebase Cloud Messaging (clé du compte de service dans services.fcm.credentials).
    | « log » : journal local (développement). « none » : désactivé, le SMS de secours prend le relais.
    | Un Relais sans appareil joignable par push reçoit le SMS de secours.
    |
    */

    'push' => [
        'driver' => env('PUSH_DRIVER', 'none'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retraits du portefeuille (MOB-26)
    |--------------------------------------------------------------------------
    |
    | « simulation » : le retrait est accepté aussitôt (référence SIM-…), sans envoi d'argent.
    | « manual » : le retrait attend d'être payé par Mobile Money depuis la console.
    | Le prestataire de paiement réel sera branché ici.
    |
    */

    'payouts' => [
        'driver' => env('PAYOUT_DRIVER', 'simulation'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Antivirus (§10)
    |--------------------------------------------------------------------------
    |
    | « clamav » : clamd (conteneur clamav, profil « media » de compose.yaml).
    | « fake » : développement et tests uniquement, refusé en production.
    | Si l'antivirus ne répond pas, le fichier est refusé.
    |
    */

    'antivirus' => [
        'driver' => env('ANTIVIRUS_DRIVER', 'clamav'),
        'host' => env('CLAMAV_HOST', '127.0.0.1'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'timeout' => (int) env('CLAMAV_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pièces du dossier de candidature (MOB-03)
    |--------------------------------------------------------------------------
    */

    /*
    | Sauvegardes de la base (jerelais:backup, jerelais:restore-test). Les médias restent sur Wasabi :
    | versionnement du compartiment et réplication sont configurés côté Wasabi (voir docs/exploitation).
    */
    'backup' => [
        'disk' => env('BACKUP_DISK', 'local'),
        'path' => 'backups',
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),
        'command_prefix' => env('BACKUP_COMMAND_PREFIX', ''),
    ],

    'api' => [
        'per_user_per_minute' => (int) env('API_PER_USER_PER_MINUTE', 120),
        'anonymous_per_ip_per_minute' => (int) env('API_ANONYMOUS_PER_IP_PER_MINUTE', 1200),
    ],

    // Proxys de confiance, séparés par des virgules (ex. « 127.0.0.1 » pour un tunnel local, l'adresse du répartiteur en production).
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Documentation de l'API (/docs/api, /docs/swagger) ouverte sans compte hors local : préproduction pour l'équipe mobile.
    'api_docs_public' => (bool) env('API_DOCS_PUBLIC', false),

    'contact_email' => env('JERELAIS_CONTACT_EMAIL', 'contact@jerelais.test'),

    'media' => [
        // Taille d'un morceau d'envoi multipart (5 Mo minimum imposé par S3, sauf le dernier).
        'part_size_mb' => 8,
        // Envoi en une seule requête (texte + fichiers, POST et PUT /relais) : taille maximale par fichier.
        // Au-delà, l'application utilise l'envoi en morceaux (reprise après coupure). PHP doit l'autoriser (upload_max_filesize).
        'direct_upload_max_mb' => (int) env('MEDIA_DIRECT_UPLOAD_MAX_MB', 100),
        'part_url_minutes' => 30,
        'view_url_minutes' => 15,
    ],

    'candidature' => [
        'document_max_kb' => 10_240,
        'identity_url_minutes' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Démonstration (environnement local uniquement)
    |--------------------------------------------------------------------------
    |
    | Code de double authentification fixe accepté pour faciliter les démos locales.
    | Ignoré dans tout autre environnement.
    |
    */

    'demo' => [
        'two_factor_code' => env('DEMO_TWO_FACTOR_CODE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Paramètres de la plateforme (ADM-23) : valeurs par défaut
    |--------------------------------------------------------------------------
    |
    | Modifiables par l'administrateur ; seules les clés déclarées ici existent.
    | Les clés listées dans « public_settings » sont exposées à l'application mobile.
    |
    */

    'settings' => [
        'media.video_max_seconds' => 180,
        'media.audio_max_seconds' => 600,
        'media.max_medias_per_relais' => 10,
        'media.max_file_size_mb' => 500,
        'validation.sla_urgent_minutes' => 30,
        'validation.sla_normal_minutes' => 240,
        'validation.lock_minutes' => 10,
        'candidature.quiz_min_score' => 70,
        'candidature.minimum_age' => 18,
        'candidature.minors_allowed' => false,
        'appels.local_requires_approval' => false,
        'levels.silver_validated' => 10,
        'levels.gold_validated' => 30,
        'alerts.surge_threshold' => 5,
        'alerts.surge_window_minutes' => 30,
        // Portefeuille des Relais (MOB-26, ADM-27) : retrait minimum en FCFA. La rémunération de chaque relais est
        // décidée par l'administration ou le superviseur, montant libre.
        'gains.min_withdrawal' => 1000,
        'retention.rejected_candidatures_days' => null,
        'retention.inactive_accounts_days' => null,
        'retention.rejected_relais_days' => null,
        'retention.validated_not_broadcast_days' => null,
        'retention.broadcast_relais_days' => null,
    ],

    'public_settings' => [
        'media.video_max_seconds',
        'media.audio_max_seconds',
        'media.max_medias_per_relais',
        'media.max_file_size_mb',
        'candidature.minimum_age',
        'candidature.minors_allowed',
        'levels.silver_validated',
        'levels.gold_validated',
        'gains.min_withdrawal',
    ],

];
