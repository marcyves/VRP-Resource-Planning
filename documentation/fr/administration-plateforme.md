# Administration plateforme et provisionnement multi-tenant

**EN:** [platform-administration.md](../en/platform-administration.md)

## Intention

VRP est multi-tenant. Un compte **super administrateur** gère les entreprises et leurs premiers utilisateurs depuis l'espace plateforme, tandis que les modules métier restent limités à une seule entreprise.

Le parcours plateforme sert à contrôler l'onboarding :

- créer un premier super administrateur en ligne de commande ;
- se connecter à `/super-admin/companies` ;
- créer chaque entreprise avec son préfixe de facturation, son profil terminologique et son premier administrateur ;
- ajouter les autres utilisateurs depuis la fiche entreprise.

L'inscription publique est désactivée par défaut et ne provisionne pas d'entreprise. Utiliser le parcours super admin pour l'onboarding courant. Les invités arrivent sur `/` (`WelcomeController`) et demandent un compte sur `/demande-acces`.

## Modèle d'accès

| Acteur | Données requises | Zone autorisée | Comportement frontière |
|--------|------------------|----------------|------------------------|
| Super admin | `status_id` résout vers `super admin`, `company_id = null` | `/super-admin/companies` | Les routes tenant redirigent vers la liste des entreprises |
| Admin tenant | `company_id` renseigné, rôle `Status::ADMIN` | `/home`, modules métier, `/admin/login-stats` | `/super-admin/*` renvoie 403 ; les stats de connexion sont limitées à l'entreprise |
| Éditeur tenant | `company_id` renseigné, rôle `Status::EDITOR` | `/home` et modules métier, y compris les écritures | `/admin/login-stats` et `/super-admin/*` renvoient 403. Le mode Parcourir masque les boutons ; les endpoints d'écriture répondent quand même |
| Lecteur tenant | `company_id` renseigné, rôle `Status::READER` | GET de `/home` et des modules métier, plus les POST de navigation et de profil listés plus bas | Toute autre requête mutante renvoie 403 |
| Utilisateur connecté sans entreprise | Pas super admin et pas de `company_id` | Aucune | Le middleware tenant renvoie 403 |

Les frontières de routes sont dans `routes/web.php` :

- `/super-admin/*` utilise `auth` et l'alias middleware `superadmin` ;
- `/home` et `/dashboard` utilisent `auth`, `verified`, `tenant` et `SetTerminologyLocale` (GET seulement) ;
- les autres routes métier utilisent `auth`, `tenant`, `tenant.writer` et `SetTerminologyLocale` ;
- après login, la redirection passe par `User::homePath()`.

## Rôle lecteur

La bascule Éditer/Parcourir n'est pas une frontière d'autorisation. `User::getMode()` renvoie `Browse` pour quiconque n'est ni admin ni éditeur, et les vues masquent alors les contrôles d'écriture. `EnsureTenantWriter` (alias `tenant.writer`) refuse l'écriture.

| Requête | Lecteur | Éditeur, y compris en mode Parcourir |
|---------|---------|--------------------------------------|
| Méthode sûre (GET, HEAD, OPTIONS) | Autorisée | Autorisée |
| POST, PUT, PATCH, DELETE sur une route métier | 403 | Autorisée |
| Routes de navigation et de profil de la liste blanche | Autorisées | Autorisées |

La liste blanche : `date.select`, `school.semester`, `school.year`, `planning.period`, `planning.selectSchool`, `planning.selectCourse`, `invoice.selectSchool`, `profile.update`, `profile.destroy`, `profile.switch`.

`profile.switch` peut enregistrer `users.mode = Edit` pour un lecteur. Le `getMode()` suivant renvoie quand même Browse, et les écritures métier restent en 403. Un éditeur passé en Parcourir peut encore appeler ces endpoints directement.

`ProfileUpdateRequest` n'accepte ni `status_id` ni `company_id`. `ProfileController::update` ne remplit que les champs validés : enregistrer le profil ne change ni le rôle ni l'entreprise. Les rôles s'attribuent depuis la fiche entreprise du super admin.

`GET /admin/login-stats` est dans le groupe `tenant.writer`, mais `LoginStatisticsController` renvoie 403 tant que `User::isAdmin()` est faux.

## Accès inter-entreprises

Deviner l'id d'une autre entreprise n'ouvre pas l'enregistrement. La plupart de ces contrôles renvoient **404**, sans confirmer l'id.

| Surface | Autre entreprise |
|---------|------------------|
| Show, édition, mise à jour, suppression d'école | 404 |
| Édition, mise à jour, duplication, suppression de planning. Mise à jour qui poste le cours ou le groupe d'une autre entreprise | 404 |
| Show, suppression et upload de document (`document.store`) | 404 |
| Historique calendrier | Ligne absente. Réimport et suppression : 404 |
| Téléchargement de facture et `POST invoice.payed` | 404. `GET /invoice/payed/{id}` n'est pas routé (405) |
| Édition, mise à jour, suppression de facture | 403 après le route-model binding (`authorizeInvoice`) |
| Id de cours ou de groupe dans un mapping calendrier | Retiré par `tenantMappings` ; l'import continue sans cette cible |

Les nouveaux fichiers d'école sont sur le disque privé `local`. Une URL ICS distante doit passer `SafeRemoteUrl` avant d'être téléchargée. Détail : [documents d'école](parcours-creation-ecole.md#documents-de-lécole), [URL ICS distantes](import-calendrier.md#url-ics-distantes).

Couverture : `tests/Feature/TenantIsolationTest.php`.

## Runbook de démarrage

1. Exécuter les migrations pour créer le statut `super admin` et rendre `users.company_id` nullable :

   ```bash
   php artisan migrate
   ```

2. Créer le premier compte plateforme :

   ```bash
   php artisan vrp:create-super-admin admin@example.com "Admin plateforme"
   ```

   La commande demande le mot de passe de façon interactive sauf si `--password=` est fourni. Elle valide l'unicité de l'e-mail et les règles de mot de passe Laravel, crée un utilisateur sans `company_id`, puis assigne `Status::superAdminId()`. Éviter `--password` en shell interactif : la valeur peut rester dans l'historique.

3. Se connecter sur `/login`. Un super admin est redirigé vers `/super-admin/companies`.

4. Garder `VRP_ALLOW_REGISTRATION=false` sauf si l'ancien parcours `/register` doit volontairement être exposé.

## Création d'une entreprise

Depuis `/super-admin/companies/create`, un super admin renseigne :

| Champ | Contrainte | Effet |
|-------|------------|-------|
| Nom entreprise | requis, max 255 caractères | Crée `companies.name` |
| Préfixe facture | requis, max 10 caractères, alphanumérique, unique | Stocké en majuscules dans `companies.bill_prefix` |
| Profil terminologique | `education`, `consulting` ou `medical` | Pilote les libellés tenant via `SetTerminologyLocale` |
| Nom/e-mail/mot de passe admin | requis ; e-mail unique ; confirmation mot de passe | Crée le premier utilisateur de l'entreprise |

`CompanyProvisioner` exécute l'opération dans une transaction. Il crée l'entreprise, crée le premier admin tenant avec `status_id = Status::ADMIN` et `mode = Edit`, puis synchronise les coordonnées de contact de l'entreprise depuis cet admin.

## Gestion des utilisateurs tenant

Sur `/super-admin/companies/{company}`, le super admin peut ajouter des utilisateurs à l'entreprise sélectionnée.

| Rôle | Statut stocké | Mode |
|------|---------------|------|
| Administrateur | `Status::ADMIN` | `Edit` |
| Éditeur | `Status::EDITOR` | `Edit` |
| Lecteur | `Status::READER` | `Browse` |

La requête accepte uniquement ces trois rôles tenant ; l'UI ne crée pas de super administrateur à l'intérieur d'une entreprise. Si l'entreprise n'a pas encore de contact et que le nouvel utilisateur est admin, `CompanyUserProvisioner` le définit comme contact.

## Frontières des données tenant

La plupart des données métier sont atteintes via le `company_id` de l'utilisateur connecté.

- Les écoles, factures et groupes sont chargés avec des filtres utilisateur/entreprise.
- Les programmes portent maintenant un `company_id` obligatoire ; `ProgramController` ouvre uniquement les programmes de l'entreprise courante et rattache les nouveaux programmes à cette entreprise.
- Les cours sont filtrés via leur école. La création et la modification de cours exigent aussi un `program_id` appartenant à l'entreprise courante.
- La terminologie vient de `companies.terminology_profile` ; la variable `TERMINOLOGY_PROFILE` sert seulement de repli quand aucune entreprise n'est chargée.

Pour ajouter une fonctionnalité tenant, suivre le même modèle : route protégée par `tenant` et `tenant.writer`, requêtes filtrées sur l'entreprise de l'utilisateur courant. Un enregistrement étranger absent doit répondre 404, pas afficher les données d'un autre tenant.

## Suppression d'entreprise

La suppression depuis l'espace super admin appelle `CompanyDeleter` dans une transaction. Elle supprime les références contact et compte bancaire de facturation, puis supprime ou détache les données de l'entreprise :

- écoles et leurs mappings calendrier, sources calendrier, documents, liens école-utilisateur, cours, liens groupe-cours et plannings de cours ;
- groupes de l'entreprise et plannings de groupes ;
- factures et programmes de l'entreprise ;
- utilisateurs tenant et leurs liens école-utilisateur ;
- ligne `companies`.

Cette action est destructive et n'est pas un soft delete. Exporter ou sauvegarder les données tenant avant confirmation en production.

## Contrôle de l'inscription

| Réglage | Défaut | Comportement |
|---------|--------|--------------|
| `VRP_ALLOW_REGISTRATION` | `false` | Les requêtes GET et POST `/register` renvoient 404 |
| `VRP_ALLOW_REGISTRATION=true` | opt-in | Le formulaire d'inscription publique est disponible |
| `VRP_ACCOUNT_REQUEST_EMAIL` | `MAIL_FROM_ADDRESS` si la clé est **absente** | Destinataire de `/demande-acces` |

L'inscription publique crée seulement un compte utilisateur ; elle ne crée ni entreprise ni rôle tenant. Pour l'onboarding de production, garder l'inscription désactivée et créer les tenants depuis `/super-admin/companies`.

### Demande de compte (`/demande-acces`)

La page d'accueil et le login pointent vers **Demander un compte** (`account-request.create`). Ce n'est **pas** un auto-provisionnement. Le chrome public est le layout marketing (wordmark seul — [design system CSS](v2-design-system-css.md#canvas-marketing-public)).

1. L'invité envoie nom d'entreprise, contact, e-mail, téléphone optionnel, profil terminologique, message (`StoreAccountRequestRequest` ; POST limité `5,1`).
2. `AccountRequestController` envoie `AccountRequestMail` à `config('vrp.account_request_email')`.
3. L'utilisateur voit un flash de succès. Aucune ligne user/company n'est créée.
4. Un opérateur provisionne ensuite le tenant depuis `/super-admin/companies`.

Si `VRP_ACCOUNT_REQUEST_EMAIL` est présent mais **vide** (comme dans `.env.example`), Laravel n'applique pas le repli `MAIL_FROM_ADDRESS`. Le formulaire redirige quand même en succès ; le contrôleur `report()` une `RuntimeException` et n'envoie rien.

Couverture : `tests/Feature/LandingPageTest.php`.

## Dépannage

| Symptôme | Vérification |
|----------|--------------|
| 403 super admin sur `/super-admin/companies` | L'utilisateur a un `status_id` correspondant à la ligne `super admin` |
| Super admin envoyé vers `/home` puis redirigé | Comportement normal : le middleware tenant renvoie vers l'espace plateforme |
| 403 utilisateur tenant sur les pages métier | L'utilisateur n'est pas super admin et doit avoir un `company_id` |
| Création entreprise refusée sur le préfixe | Préfixe alphanumérique, 10 caractères max, unique entre entreprises |
| Un cours ne peut pas utiliser un programme | Le programme appartient à une autre entreprise ou n'a pas de `company_id` |
| `/register` renvoie 404 | `VRP_ALLOW_REGISTRATION` vaut false, le défaut |
| Demande de compte OK mais pas d'e-mail | `VRP_ACCOUNT_REQUEST_EMAIL` est vide ; omettre la clé pour retomber sur `MAIL_FROM_ADDRESS`, ou renseigner une vraie boîte |
| POST `/demande-acces` en 429 | Limiteur `5,1` sur `account-request.store` |
| Un utilisateur connecté voit encore `/` | `WelcomeController::index` doit rediriger vers `User::homePath()` ; vérifier la session |
| Un utilisateur connecté ouvre `/tarifs` (et les autres routes marketing) | Attendu. Seul `GET /` redirige |
| Un POST lecteur renvoie 403 alors que des boutons étaient visibles | `status_id` vaut `Status::READER`. Éditer/Parcourir n'accorde pas les écritures |
| Un éditeur en Parcourir modifie quand même les données par requête directe | Attendu. `tenant.writer` autorise `isAdmin()` et `isEditor()` |
| Un `status_id` posté sur le profil n'a aucun effet | Le champ est absent de `ProfileUpdateRequest` |

## Fichiers clés

| Fichier | Rôle |
|---------|------|
| `app/Console/Commands/CreateSuperAdminCommand.php` | Commande de bootstrap |
| `app/Http/Middleware/EnsureSuperAdmin.php` | Protection des routes plateforme |
| `app/Http/Middleware/EnsureTenantUser.php` | Garde les routes métier dans le périmètre entreprise |
| `app/Http/Middleware/EnsureTenantWriter.php` | 403 sur les écritures hors éditeur, avec liste blanche navigation/profil |
| `app/Support/SafeRemoteUrl.php` | Contrôle SSRF des URL ICS distantes |
| `app/Http/Controllers/SuperAdmin/CompanyController.php` | Liste, création, modification et suppression entreprise |
| `app/Http/Controllers/SuperAdmin/CompanyUserController.php` | Ajout d'utilisateurs tenant |
| `app/Http/Controllers/AccountRequestController.php` | Mail invité `/demande-acces` |
| `app/Http/Controllers/WelcomeController.php` | Routes publiques ; seul `index` redirige un utilisateur connecté |
| `app/Http/Middleware/SetGuestLocale.php` | Applique `session('locale')` pour les invités |
| `resources/views/layouts/marketing.blade.php` | Chrome public (wordmark, menu de routes, liens de langue, skip link, bascule de thème) |
| `app/Services/CompanyProvisioner.php` | Création transactionnelle entreprise + premier admin |
| `app/Services/CompanyUserProvisioner.php` | Création utilisateur tenant et synchronisation contact |
| `app/Services/CompanyDeleter.php` | Nettoyage destructif d'un tenant |
| `config/vrp.php` | Gardes `VRP_ALLOW_REGISTRATION` et `VRP_ACCOUNT_REQUEST_EMAIL` |
| `config/terminology.php` | Profils terminologiques disponibles |
| `tests/Feature/SuperAdmin/*` | Couverture routes plateforme et provisioning |
| `tests/Feature/LandingPageTest.php` | Accueil + demande de compte |
| `tests/Feature/ProgramCompanyScopeTest.php` | Isolation tenant des programmes |
| `tests/Feature/TenantIsolationTest.php` | 404 inter-entreprises, 403 lecteur, verrou de rôle sur le profil, `SafeRemoteUrl` |

## Pièges fréquents

- Garder `VRP_ALLOW_REGISTRATION=false` sur les déploiements multi-tenant pilotés. L'inscription publique crée un utilisateur sans contexte tenant ; le middleware métier exige `company_id` pour accéder aux modules classiques.
- Ne pas traiter Éditer/Parcourir comme une autorisation. Un lecteur est `Status::READER` ; le contrôle serveur est `tenant.writer`. Masquer un bouton ne suffit pas.
- Ne pas traiter `/demande-acces` comme une inscription. Cela envoie seulement un mail aux opérateurs.
- Ne pas rattacher de données métier à un super admin. Le compte plateforme a volontairement `company_id = null`.
- Choisir les préfixes facture avec soin. Ils sont uniques, mis en majuscules et utilisés pour associer d'anciens identifiants facture de planning.
- Exécuter les migrations avant de créer le premier super admin ; sinon le statut requis et `users.company_id` nullable peuvent manquer.

## Statistiques de connexion

Les événements `Login`, `Failed` et `Lockout` sont enregistrés dans `login_events` (IP, identifiant tenté, horodatage, géolocalisation, `company_id` si connu).

| Acteur | Écran | Périmètre |
|--------|-------|-----------|
| Super admin | `/super-admin/login-stats` | Tous les événements, y compris les échecs sans entreprise |
| Admin d'entreprise | `/admin/login-stats` | Événements de son `company_id` (succès et échecs rattachés à ses utilisateurs) |
| Éditeur / lecteur | — | 403 |

Géolocalisation : fichier local GeoLite2-City si présent, sinon HTTP sans clé (`ipwho.is`) avec timeout court et cache. Une absence de géoloc n'empêche jamais la connexion. Voir [Configuration](configuration.md).

## Trafic landing (plateforme)

Visites first-party des routes marketing publiques (`/`, `/fonctionnalites`, `/tarifs`, `/a-propos`, `/mentions-legales`), plus `/login` et `/demande-acces` pour les invités. Super-admin uniquement : `/super-admin/landing-traffic`. Pas de `company_id`. Rien n’est envoyé à Google Analytics ni à un autre tiers. `DNT` / `Sec-GPC` : pas d’enregistrement. Les requêtes authentifiées ne sont pas journalisées (`LandingVisitRecorder::declined` dès qu’un utilisateur est présent). L’IP brute est hachée (`ip_hash`) et jamais affichée. Le pays n’est rempli que depuis le MMDB GeoLite2 local (le même que les stats de connexion) — pas d’appel HTTP de géoloc.

La colonne `page` n’a que trois valeurs : `login`, `register` (`/register` et `/demande-acces`), et `landing` pour **toute autre** route suivie, y compris produit, tarifs, à propos et mentions. On les distingue par `landing_path`. Le filtre **Accueil** de l’écran inclut donc `/tarifs` et les autres chemins marketing. `locale` est la locale invité après `SetGuestLocale` (langue de session, sinon `APP_LOCALE`).

Un clic sur `[data-landing-cta]` (`login`, `register`, `pricing`) poste `/landing-visits/cta` (throttle 30/minute). Cela écrit `cta` sur la dernière ligne de ce cookie visiteur dont `page = landing` et `cta` est encore nul. Une visite de `/tarifs` est elle-même une ligne `landing` : un clic suivant peut donc marquer cette ligne plutôt que la visite d’accueil. Ouvrir `/login` ou `/demande-acces` pose `cta` tout de suite au nom de la page.

`LANDING_TRAFFIC_ENABLED=false` coupe l’enregistrement. Les robots (`UserAgentParser`) et le prefetch (`Sec-Purpose` / `Purpose` contenant `prefetch`) sont ignorés. Seules les réponses GET en HTTP 200 sont stockées.

| Route | `page` enregistré | `landing_path` |
|-------|-------------------|----------------|
| `/` | `landing` | `/` |
| `/fonctionnalites`, `/tarifs`, `/a-propos`, `/mentions-legales` | `landing` | ce chemin |
| `/login` invité | `login` | `/login` |
| `/demande-acces` invité | `register` | `/demande-acces` |

`LandingVisitRecorder::pageFromRequest` n’émet que `landing`, `login` ou `register` (noms de route `register` et `account-request.create`). Le filtre **Accueil** du super-admin est `page=landing` : il inclut fonctionnalités, tarifs, à propos et mentions légales. `landing_path` distingue ces URL. `GET /register` a aussi le middleware et stockerait `page=register`, mais `VRP_ALLOW_REGISTRATION` vaut false par défaut, la réponse est **404**, et aucune ligne n’est écrite. `GET /langue/{locale}` n’a pas le middleware `landing.traffic` et n’est pas stocké.

Rien n’est envoyé à Google Analytics ni à un autre tiers. Une ligne est ignorée si `LANDING_TRAFFIC_ENABLED` vaut false, si le visiteur est authentifié, si `DNT` ou `Sec-GPC` est posé (`landing_traffic.respect_dnt`), si `UserAgentParser::isBot` correspond (user-agent vide, et jetons tels que `curl` ou `bot`), si la réponse n’est pas HTTP 200, ou si la requête est un prefetch (`Purpose` / `Sec-Purpose`). Le cookie visiteur est `vrp_lv` (UUID, un an, httpOnly, SameSite `lax`, secure en HTTPS). L’IP brute est hachée (`ip_hash`, avec `app.key`) et jamais affichée. Le pays ne vient que du MMDB GeoLite2 local (le même fichier que les stats de connexion) — pas d’appel HTTP de géoloc. Pas de `company_id`.

Les clics sur `[data-landing-cta]` (`login`, `register`, `pricing`) font un POST `/landing-visits/cta` (limiteur `30,1`). `markCta` écrit cette valeur sur la dernière ligne `page=landing` du visiteur dont `cta` est encore null. Une vue `/tarifs` est elle-même `page=landing`, donc le clic tarif peut tamponner cette ligne. Ouvrir `/login` ou `/demande-acces` pose `cta` sur la nouvelle ligne et tamponne aussi la ligne landing précédente.

Super-admin uniquement : `/super-admin/landing-traffic`. Horodatage stocké en UTC, affiché en `Europe/Rome` (`LANDING_TRAFFIC_TIMEZONE`).

Carte des routes publiques : [v2-design-system-css.md](v2-design-system-css.md#canvas-marketing-public).

Si `php artisan migrate` n’est pas disponible sur IONOS :

```sql
CREATE TABLE `landing_visits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `visited_at` timestamp NOT NULL,
  `visitor_id` char(36) NOT NULL,
  `is_returning` tinyint(1) NOT NULL DEFAULT 0,
  `page` varchar(32) NOT NULL,
  `locale` varchar(8) DEFAULT NULL,
  `accept_language` varchar(255) DEFAULT NULL,
  `os` varchar(64) DEFAULT NULL,
  `device_type` varchar(16) DEFAULT NULL,
  `browser` varchar(64) DEFAULT NULL,
  `referer_url` text DEFAULT NULL,
  `referer_host` varchar(255) DEFAULT NULL,
  `keywords` varchar(255) DEFAULT NULL,
  `utm_source` varchar(255) DEFAULT NULL,
  `utm_medium` varchar(255) DEFAULT NULL,
  `utm_campaign` varchar(255) DEFAULT NULL,
  `utm_content` varchar(255) DEFAULT NULL,
  `utm_term` varchar(255) DEFAULT NULL,
  `landing_path` varchar(255) NOT NULL,
  `landing_query` text DEFAULT NULL,
  `country` varchar(64) DEFAULT NULL,
  `ip_hash` varchar(64) DEFAULT NULL,
  `cta` varchar(16) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `landing_visits_visited_at_index` (`visited_at`),
  KEY `landing_visits_visitor_id_index` (`visitor_id`),
  KEY `landing_visits_referer_host_index` (`referer_host`),
  KEY `landing_visits_locale_index` (`locale`),
  KEY `landing_visits_device_type_index` (`device_type`),
  KEY `landing_visits_utm_source_index` (`utm_source`),
  KEY `landing_visits_page_index` (`page`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## Voir aussi

- [Configuration](configuration.md)
- [Phase 1 — terminologie](phase-1-terminologie.md)
- [V2 — navigation et modules](v2-navigation-modules.md)
