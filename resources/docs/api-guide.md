API REST de **JE RELAIS**, la plateforme des observateurs citoyens de REFLET TV. Elle est consommée par l’application mobile Android et iOS. Toutes les règles métier vivent côté serveur : l’application affiche et envoie, le serveur contrôle.

## Conventions

| Sujet | Règle |
|---|---|
| Adresse | `https://<domaine>/api/v1`. Un changement incompatible donnera `/api/v2` ; la v1 reste servie pendant la transition. |
| Format | JSON, champs en `snake_case`, dates ISO 8601 en UTC (`2026-10-21T07:40:00Z`), identifiants UUID. |
| En-têtes | `Accept: application/json` sur **toutes** les requêtes (sinon les erreurs reviennent en HTML). `Content-Type: application/json`, sauf l’envoi des pièces de candidature (`multipart/form-data`). |
| Langue | Messages d’erreur et libellés en français, prêts à afficher. |
| Enveloppe | Les ressources sont dans `data`, les informations annexes dans `meta`. |
| Pagination | `GET /relais` et `GET /diffusions` renvoient 20 éléments par page : `data`, `links` (`first`, `last`, `prev`, `next`) et `meta` (`current_page`, `last_page`, `per_page`, `total`…). Page suivante : `?page=2`. |

## Authentification

Un compte est identifié par son **numéro de téléphone** et protégé par un **mot de passe d’au moins 8 caractères**. Chaque appareil reçoit **son propre jeton** (Sanctum), révocable à distance par la coordination si le téléphone est perdu. Les codes de vérification font **4 chiffres**, sont valables 5 minutes et **arrivent par SMS** (fournisseur MTarget, expéditeur affiché sur le téléphone). Sur un environnement sans fournisseur de SMS (développement, recette), aucun SMS ne part et le code est toujours `1234`. L’écran de saisie est le même dans les deux cas. Si le fournisseur refuse l’envoi, l’API répond **503** « L’envoi du SMS a échoué. Réessayez dans quelques instants. »

**Inscription** (3 appels) :

1. `POST /auth/register` avec `phone` : envoie le code par SMS. Un numéro qui a déjà un compte est refusé (**422** sur `phone`) : proposer la connexion.
2. `POST /auth/register/verify` avec `phone` et `code` : le numéro est retenu comme vérifié pendant **30 minutes**.
3. `POST /auth/register/complete` avec le même `phone`, `password` et `password_confirmation` (au moins 8 caractères), et, facultatifs, `last_name`, `first_names`, `gender` (`femme` ou `homme`) et `birth_date` au format **JJ/MM/AAAA** (`26/04/2000`). Le compte est **actif** : la personne est Relais (numéro et badge). Aucun jeton n’est renvoyé : ouvrir l’écran de connexion.

La personne se connecte ensuite avec `POST /auth/login` et peut **envoyer des relais tout de suite**. L’identité saisie à l’inscription pré-remplit le profil ; pièce d’identité, commune, selfie et photo de profil se complètent plus tard dans le profil (voir « Vérification d’identité et commissions ») : ils n’empêchent ni la connexion ni l’envoi de relais.

**Connexion** : `POST /auth/login` avec seulement `phone` et `password`. La description de l’appareil (`device_name`, `platform`, `app_version`) est facultative : sans elle, la plateforme est déduite du User-Agent. Après 5 mots de passe erronés sur un même numéro, il est bloqué 15 minutes (**429**).

**Mot de passe oublié** (3 étapes) : 1. `POST /auth/otp` (code par SMS) ; 2. `POST /auth/verify` (numéro et code) renvoie un jeton ; 3. `POST /auth/password/reset` avec ce jeton, dans les 15 minutes : `password` et `password_confirmation`, sans l’ancien. Un numéro sans compte est refusé à l’étape 2 : proposer l’inscription.

Ensuite :

- Envoyer `Authorization: Bearer <jeton>` sur chaque requête protégée (bouton **Authorize** ci-dessus pour essayer).
- `PUT /devices/current` après chaque connexion ou mise à jour de l’application : jeton de notifications push (FCM) et version installée.
- `POST /auth/logout` détruit le jeton de l’appareil.

Le jeton est valable **60 jours** (date dans `expires_at`), puis une nouvelle connexion est nécessaire. Il devient invalide plus tôt (réponse **401**) après une déconnexion, une révocation à distance, une radiation du Relais ou la suppression du compte : l’application doit alors revenir à l’écran de connexion.

**Compte de test des stores (App Store, Google Play)** : un numéro dédié, communiqué par l’équipe Laravel, se connecte comme n’importe quel Relais (`POST /auth/login` avec numéro et mot de passe). Pour ce numéro seulement, aucun SMS ne part : le code demandé par `POST /auth/otp` (mot de passe oublié) est un code fixe, connu de l’équipe et des testeurs des stores. Rien à coder côté application : c’est le même parcours, à renseigner dans les informations de test d’App Store Connect et de Google Play Console.

Les comptes de l’équipe (coordonnateurs, rédaction, administration) n’ont pas accès à l’API : ils passent par la console web, avec double authentification.

Numéros acceptés : numéro ivoirien à 10 chiffres (`0700000001`, `07 00 00 00 01`) ou format international (`+2250700000001`).

## Vérification d’identité et commissions

Le Relais complète son profil quand il le souhaite ; il est **obligatoire seulement pour recevoir ses commissions** (voir « Mes gains et portefeuille »). Ni la connexion ni l’envoi de relais n’en dépendent.

**En une seule requête :** `POST /identity` (multipart) avec `last_name`, `first_name`, `gender`, `birth_date` (`26/04/2000`), `commune` et/ou `localite`, `document_type` (une `value` de `GET /auth/register/options`), et les fichiers : faces de la pièce selon `sides` (`recto` + `verso`, ou `page`), `selfie`. Le dossier part aussitôt en vérification (`submitted`). Tout ou rien : **422** liste chaque champ ou fichier à corriger, sans rien enregistrer.

Suivi : `GET /identity` — `submitted` (en cours), puis `verified` (`gains_eligible: true`) ou `rejected` (motif dans `decision_comment` : renvoyer la même requête corrigée). Le statut est aussi dans `GET /me`.

**Modifier :** `PUT /identity`, mêmes champs et photos que `POST /identity`, **tous facultatifs** : seuls les éléments envoyés changent ; dès que le dossier est complet, il part en vérification. Le type de pièce décide des photos : `recto` + `verso` ou `page` (`sides`). Le `selfie` sert aussi de photo du badge.



## Parcours d’un candidat

1. Inscription (`POST /auth/register`, `POST /auth/register/verify`, `POST /auth/register/complete`) : compte actif et Relais dès le mot de passe choisi.
2. Lecture des listes du formulaire : `GET /candidature/options`, `GET /communes`, `GET /communes/{commune}/localites`.
3. Remplissage en trois étapes, enregistrées à chaque modification : `PUT /candidature/steps/identite`, `…/territoire`, `…/profil`.
4. Pièces : `POST /candidature/documents` (photo de profil, recto, verso, selfie ; autorisation parentale si mineur admis).
5. Textes juridiques : `GET /legal`, puis `POST /consents` avec les `uuid` des versions en vigueur.
6. Formation et quiz : `GET /formation`, `GET /quiz`, `POST /quiz/attempts`.
7. Dépôt : `POST /candidature/submit`. Le serveur renvoie **422** avec la liste des éléments manquants tant que le dossier est incomplet.
8. Suivi : `GET /candidature` (statut, motif de refus, complément demandé). Une fois accepté, le compte devient **Relais** et `GET /me/badge` répond.

Statuts d’une candidature : `draft` (à compléter) · `submitted` (reçue) · `under_review` (en examen) · `on_hold` (en attente) · `complement_requested` (complément demandé, dossier de nouveau modifiable) · `accepted` · `rejected` (avec motif).

## Envoyer un relais

**Une seule requête, pas de brouillon.** `POST /relais` en `multipart/form-data` avec tout le contenu et les fichiers : `category`, `title`, `description`, `urgency`, la position `lat` + `lng` (ou `declared_commune`), les protections `has_minors` (`true`/`false`), `people_consent`, `credit_mode` (`anonymous`, `named` ou `pseudonym`, avec `credit_name` pour un pseudonyme), `appel` pour répondre à un appel, et **`files[]`** : 1 à 10 fichiers (photos, vidéos, sons), **100 Mo maximum chacun**. Le relais est aussitôt reçu par le coordonnateur (`received`), routé vers la commune du GPS (sinon la commune déclarée). Tout ou rien : **422** avec un message par champ, rien n’est créé. `client_uuid` (facultatif) évite les doublons après une coupure.

Chaque fichier est ensuite contrôlé en tâche de fond (type réel, antivirus, empreinte, durée, vignette) : `uploaded` → `processing` → `ready` ou `rejected` (raison dans `rejection`), visible avec `GET /relais/{relais}`.

**Modifier** : `PUT /relais/{relais}`, mêmes champs **tous facultatifs** (seuls les éléments envoyés et non vides changent), `files[]` pour ajouter des fichiers, `remove_medias[]` (uuid) pour en retirer. Possible tant que le relais est `received` (pas encore pris en charge) et quand un complément est demandé (`complement_requested`) : la modification sert alors de réponse (`message` facultatif) et le relais revient dans la file. **409** ensuite.

**Vidéo de plus de 100 Mo ou réseau instable** : envoi en morceaux reprenable — `POST /relais` en JSON avec la liste des fichiers (`medias` : `client_uuid`, `kind`, `mime`, `size`, `sha256`), puis dépôt des morceaux sur les URL de `uploads` et `POST /medias/{media}/complete` ; le relais part quand le dernier fichier est clos.

Statuts d’un relais vus par le Relais : `uploading` (fichiers en cours d’envoi) · `received` (reçu, en vérification) · `complement_requested` (le coordonnateur pose une question : `complement_request` ; réponse par `PUT /relais/{relais}` ou `POST /relais/{relais}/complement`) · `validated` · `rejected` (motif dans `rejection`) · `selected` (choisi par la rédaction) · `broadcast` (diffusé) · `archived`.

Limites par défaut, modifiables par l’administration et lisibles dans `GET /settings` : vidéo de 3 minutes, audio de 10 minutes, 10 médias par relais. Taille : 100 Mo par fichier en une requête, 500 Mo en envoi par morceaux.

## Mes gains et portefeuille

Quand un relais est **validé**, l'administration ou le superviseur **décide de le rémunérer ou non, et du montant** (libre, variable d'un relais à l'autre). La somme est alors **créditée sur le portefeuille** du Relais (notification `gains.earned`) ; elle peut ensuite être corrigée (`gains.updated`) ou annulée (`gains.cancelled`) tant qu'elle n'est pas retirée. Un relais validé n'est donc pas forcément rémunéré. Le Relais **retire ensuite directement** vers l'un de ses deux numéros Mobile Money : le retrait part immédiatement (notification `gains.paid`). Seul un retrait que le prestataire n'a pas pu envoyer attend l'administration, qui le paie ou le refuse (notification `gains.withdrawal_rejected`, la somme revient dans le portefeuille).

1. **Numéros de retrait (deux au plus)** — `GET /me/payout-accounts` : liste (`uuid`, `method`, `method_label`, `phone`, `holder_name`), `meta.max` (2) et `meta.methods` (opérateurs à proposer : `value` à envoyer, `label` à afficher). `POST /me/payout-accounts` (JSON) : `method` (`wave`, `orange_money`, `mtn_momo`, `moov_money`), `phone` (`0707070707` ou `+2250707070707`), `holder_name` → **201** ; **422** (`errors.phone`) s'il y a déjà deux numéros. `PUT /me/payout-accounts/{uuid}` modifie, `DELETE /me/payout-accounts/{uuid}` supprime (**204**). Les retraits passés gardent le numéro crédité. Les anciennes routes `GET/PUT /me/payout-account` restent valables et portent sur le premier numéro.
2. **Portefeuille** — `GET /me/wallet` : `available` (retirable), `pending` (retrait en attente), `withdrawn` (déjà reçu), `earned` (total gagné), `min_withdrawal`, `can_withdraw` et `blockers` (liste `{code, message}` à afficher quand le retrait est impossible : `identity` identité à vérifier, `payout_account` numéro à saisir, `pending` retrait en attente, `balance` solde sous le minimum), `payout_accounts` (numéros à proposer au moment du retrait), `payout_account` (le premier), `pending_withdrawal`.
3. **Retirer** — `POST /me/wallet/withdrawals` (JSON) `{"amount": 5000, "payout_account": "<uuid>"}` (`payout_account` facultatif : premier numéro par défaut). Le retrait est **immédiat** : **201** avec `status: paid`, `reference`, `method_label` et `phone` du numéro crédité, puis notification `gains.paid`. **Phase de test : l'envoi est simulé** (`provider: simulation`, `simulated: true`, référence `SIM-…`, aucun argent envoyé) ; un vrai prestataire de paiement sera branché plus tard, sans changement de contrat. Si le prestataire échoue, le retrait reste `requested` et l'administration le traite depuis la console. **422** avec le motif dans `errors.amount` si le montant est sous le minimum, au-dessus du solde disponible, si le numéro choisi est inconnu ou si une condition manque.
4. **Mes retraits** — `GET /me/payouts` : `amount`, `status` (`paid` avec `reference` et `paid_at`, `requested` en attente, `rejected` avec `rejection_reason`), **`method_label` et `phone` : le numéro crédité, à afficher sur chaque ligne**, `holder_name`, `provider`, `simulated` ; `meta.total_received`.
5. **Gains crédités** — `GET /me/gains` : une rémunération par relais rémunéré (`amount`, `label` « Rémunération du relais », `relais` uuid et titre), `meta.totals.earned`.

## Images et fichiers

Les fichiers sont stockés en privé. L'API renvoie des **liens signés de courte durée** : l'application les affiche directement (`Image.network`, lecteur vidéo ou PDF), **sans** en-tête `Authorization`.

| Où | Champs | Validité |
|---|---|---|
| `GET /relais`, `GET /relais/{uuid}` (et réponses d'envoi ou de modification) : `medias[]` | `url` (fichier original), `thumbnail_url` (vignette JPEG 640 px, photos et vidéos), `mime`, `urls_expire_at` | 15 min |
| `GET /identity` : `files[]` | `url` (image ou PDF selon `mime`), `url_expires_at` | 5 min |
| `GET /me/badge` | `photo_url` (photo du badge, c'est-à-dire le selfie) | 15 min |
| `GET /diffusions` | `image_url` (image publique de la vitrine) | permanent |

- `url` et `thumbnail_url` valent `null` tant que le fichier n'est pas contrôlé (`status` ≠ `ready`) ou s'il a été refusé : afficher un emplacement « en cours de contrôle ».
- Un lien expiré répond **403** : recharger la ressource (par exemple `GET /relais/{uuid}`) pour obtenir de nouveaux liens. Ne pas garder ces liens en cache au-delà de leur date d'expiration ; mettre en cache l'image téléchargée, pas l'URL.
- Selon `mime` : `image/jpeg`, `image/png` → image ; `image/heic` → image HEIC (lisible sur iOS, à convertir ou à remplacer par la vignette sur Android) ; `application/pdf` → visionneuse PDF ; `video/*`, `audio/*` → lecteur.
- **Envoyer de préférence des photos en JPEG** (sur iPhone, convertir le HEIC en JPEG avant l'envoi) : la console de la rédaction les affiche alors directement.

## Erreurs

| Code | Signification | Que faire |
|---|---|---|
| 401 | Jeton absent, invalide ou révoqué. Corps : `{"message": "Unauthenticated."}` | Revenir à l’écran de connexion. |
| 403 | Action non permise pour ce compte : candidat sur une route de Relais, Relais suspendu ou radié qui tente d’envoyer… Avec `"code": "password_required"` : compte sans mot de passe (créé sur le site web). | Afficher le message, ne pas réessayer. Si `password_required` : ouvrir l’écran « Choisissez votre mot de passe ». |
| 404 | Ressource inexistante **ou appartenant à quelqu’un d’autre** (le serveur ne distingue pas les deux). | — |
| 409 | Conflit d’état : dossier déjà déposé, relais déjà envoyé, `client_uuid` déjà utilisé par un autre compte. | Recharger la ressource. |
| 422 | Données invalides. Corps : `{"message": "…", "errors": {"champ": ["…"]}}` | Afficher chaque message sous son champ. |
| 429 | Trop de requêtes. En-tête `Retry-After` (secondes). | Attendre, puis réessayer. |
| 503 | Antivirus momentanément indisponible (pièces), ou envoi du SMS refusé par le fournisseur (« L’envoi du SMS a échoué… »). En-tête `Retry-After`. | Réessayer plus tard. |

## Limites d’appels

- 120 appels par minute et par compte connecté ; 1 200 par minute et par adresse IP sans connexion (les opérateurs partagent souvent une même adresse publique).
- Codes SMS : 3 par numéro et par 15 minutes (quota commun au site et à l’application), 10 par adresse IP.
- Vérification d’un code : 10 par minute et par adresse IP ; 5 essais par code.
- Connexion par mot de passe : 5 essais par minute ; après 5 mots de passe erronés, le numéro est bloqué 15 minutes, toutes adresses IP confondues.
- Création de relais : 60 par minute. Annonce de médias : 120 par minute. Messages et pièces de candidature : 30 par minute. Quiz : 10 tentatives par heure. Export des données : 5 par heure.

## Cache

Les référentiels publics (`/auth/register/options`, `/communes`, `/categories`, `/settings`, `/legal`, `/formation`, `/candidature/options`, `/communes/{commune}/localites`, `/diffusions`) sont envoyés avec `Cache-Control: public, max-age=300` et un `ETag`. L’application peut les garder 5 minutes, puis les revalider avec `If-None-Match` (réponse **304** si rien n’a changé).

## Notifications

Le Relais reçoit une **notification push** (Firebase Cloud Messaging) sur chaque appareil connecté qui a déclaré son jeton, **à chaque événement le concernant** (tableau ci-dessous). Sans appareil joignable, il reçoit un **SMS** à la place pour les décisions importantes (relais validé, rejeté, complément, sélectionné, diffusé ; identité ; candidature ; compte ; messages ; appels ; paiements) ; les autres événements restent en push seulement.

**Ce que l'application doit faire** :

1. Obtenir le jeton FCM de l'appareil (Firebase Messaging, après l'autorisation de notifications sur iOS et sur Android 13 et plus).
2. L'envoyer par `PUT /devices/current` (champ `fcm_token`, groupe « Notifications ») juste après chaque connexion, puis à chaque renouvellement du jeton (`onTokenRefresh`). `push_enabled` passe alors à `true` dans la réponse.
3. Utiliser le **même projet Firebase** que le serveur (fichiers `google-services.json` et `GoogleService-Info.plist`). Un jeton d'un autre projet est refusé et oublié.
4. À la déconnexion (`POST /auth/logout`), le jeton est oublié : plus de notification sur cet appareil.

**Contenu reçu** : un titre et un texte en français, prêts à afficher (bloc `notification`), et un bloc `data` pour ouvrir le bon écran. Toutes les valeurs de `data` sont des chaînes.

| `type` | Quand | Autres champs de `data` | Écran à ouvrir |
|---|---|---|---|
| `relais.status_changed` | Relais reçu, en cours de vérification, validé, rejeté, complément demandé, sélectionné ou diffusé | `uuid` (relais), `status` : `received`, `in_review`, `validated`, `rejected`, `complement_requested`, `selected`, `broadcast` | `GET /relais/{uuid}` |
| `relais.media_rejected` | Un fichier du relais refusé au contrôle (format, antivirus, durée…) | `uuid` (relais), `media` (fichier) | `GET /relais/{uuid}` (motif dans `medias[].rejection`) |
| `relais.showcased` | Relais publié sur la vitrine « Vu sur REFLET TV » | `uuid` (relais) | `GET /diffusions` |
| `identity.decided` | Vérification d'identité traitée | `status` : `verified`, `rejected` | `GET /identity` |
| `candidature.decided` | Candidature traitée | `uuid` (candidature), `status` : `accept`, `reject`, `complement` | `GET /candidature` |
| `account.status_changed` | Compte de Relais suspendu, radié ou réactivé | `status` : `suspended`, `struck_off`, `active` | `GET /me` |
| `account.transferred` | Relais rattaché à une autre commune | `commune` (uuid) | `GET /me` |
| `account.level` | Nouveau niveau atteint (Bronze, Argent, Or) | `level` : `bronze`, `argent`, `or` | `GET /me/stats` |
| `legal.updated` | Nouvelle version de la charte, des conditions ou de la politique de confidentialité | `document` : `charte`, `conditions`, `confidentialite`, `version` | `GET /legal`, puis `POST /consents` |
| `message.received` | Message du coordonnateur | `uuid` (conversation) | `GET /conversations/{uuid}/messages` |
| `appel.created` | Appel à relais dans la zone du Relais | `uuid` (appel) | `GET /appels/{uuid}` |
| `gains.earned` | Rémunération créditée sur le portefeuille (relais rémunéré) | `uuid` (gain), `amount` (FCFA) | `GET /me/wallet` |
| `gains.updated` | Montant d'une rémunération corrigé | `uuid` (gain), `amount` (nouveau montant) | `GET /me/wallet` |
| `gains.cancelled` | Gain annulé par l'administration | `uuid` (gain) | `GET /me/wallet` |
| `gains.withdrawal_rejected` | Demande de retrait refusée (la somme revient dans le portefeuille) | `uuid` (retrait) | `GET /me/payouts` |
| `gains.paid` | Retrait envoyé sur le numéro Mobile Money (immédiat ; simulé en phase de test) | `uuid` (retrait), `amount` (FCFA) | `GET /me/payouts` |
| `announcement` | Annonce de l'administration | `uuid` (annonce), `screen` : écran à ouvrir (`home`, `announcements`, `appels`, `relais`, `gains`, `identity`, `profile`) | `screen`, et `POST /announcements/{uuid}/read` |

**Annonces de l'administration** : l'administration peut écrire à tous les Relais ou à une partie (régions, communes, un Relais, identités à vérifier, coordonnées de paiement manquantes). Chaque annonce arrive en notification push (`type: announcement`) **et** reste dans la boîte de réception de l'application : `GET /announcements` (titre, message, `screen`, `is_read` ; `meta.unread_count` pour la pastille), `POST /announcements/{uuid}/read` quand le Relais l'ouvre, `POST /announcements/read-all`. Groupe « Notifications » de la documentation, avec l'enregistrement du jeton.

Exemple de `data` : `{"type": "relais.status_changed", "uuid": "0193…", "status": "validated"}`. Un `type` inconnu doit être ignoré (ouvrir l'accueil) : d'autres pourront s'ajouter.

Aucune donnée sensible (motif de refus, commentaire) dans la notification : l'application la récupère par l'API.

## Données personnelles

`GET /me/export` renvoie toutes les données du compte (droit d’accès). `DELETE /me` supprime le compte avec `confirm: "SUPPRIMER"` : identité, pièces, positions et messages sont effacés ; les relais déjà diffusés restent anonymes.
