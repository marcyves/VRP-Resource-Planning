# Phase 1 — terminologie par entreprise

**EN:** [phase-1-terminology.md](../en/phase-1-terminology.md)

## Résumé

La phase 1 permet de basculer les **libellés** de l’application selon le profil de l’entreprise, sans modifier le schéma ni les routes.

## Composants

### Profil entreprise

- Colonne : `companies.terminology_profile`
- Valeurs : `education` (défaut) | `consulting` | `medical`
- Constantes : `Company::PROFILE_EDUCATION`, `Company::PROFILE_CONSULTING`, `Company::PROFILE_MEDICAL`
- UI : **Mon entreprise → Modifier** (liste « Contexte métier »)

### Résolution de locale

Classe : `App\Support\TerminologyLocale`

```text
APP_LOCALE (fr | en | it)
        +
terminology_profile (education | consulting | medical)
        ↓
education  → fr, en, it
consulting → fr_consulting, en_consulting, it_consulting
medical    → fr_medical, en_medical, it_medical
```

`TerminologyLocale::resolve()` sert les routes métier d’un utilisateur connecté. Il lit `APP_LOCALE` et le profil entreprise (`TERMINOLOGY_PROFILE` seulement si l’argument entreprise est null). Il ne lit **pas** `session('locale')`.

### Pages publiques (invités)

`SetGuestLocale` (groupe `web`) applique `session('locale')` aux invités seulement, et seulement si la valeur est `fr`, `en` ou `it`. `GET /langue/{locale}` (`WelcomeController::locale`) écrit cette clé de session. Le marketing, le login et `/demande-acces` n’exécutent pas `SetTerminologyLocale` : ils restent sur les fichiers de base `resources/lang/{fr,en,it}/messages.php`. Un utilisateur connecté qui clique le sélecteur enregistre quand même la session ; la requête suivante ne l’applique pas.

Détail : [v2-design-system-css.md](v2-design-system-css.md#langue-invité).

### Middleware

- `App\Http\Middleware\SetTerminologyLocale` — groupe `auth` dans `routes/web.php`. Libellés une fois connecté.
- `App\Http\Middleware\SetGuestLocale` — groupe `web`, **invités seulement**. Lit `session('locale')` si elle est dans `config('terminology.base_locales')` (`fr`, `en`, `it`). L’en-tête public pose cette clé via `GET /langue/{locale}`. Il ne s’exécute pas pour un utilisateur connecté, et il n’applique pas de profil terminologique.

### Fichiers de langue

```text
resources/lang/fr/messages.php
resources/lang/fr_consulting/messages.php   # merge fr + overrides.php
resources/lang/fr_medical/...
resources/lang/en_consulting/...
resources/lang/en_medical/...
resources/lang/it_consulting/...
resources/lang/it_medical/...
```

Locale historique `en_proj` : variante officielle **`en_consulting`**.

### Configuration

- `config/terminology.php`

### Messages flash & PDF

- Clés `messages.*` dans les contrôleurs
- PDF : `messages.invoice_line_group` dans `Tools.php`

## Tests & migration

```bash
php artisan migrate
php artisan test --filter=TerminologyLocaleTest
```

Migration : `2026_05_29_120000_add_terminology_profile_to_companies_table`

## Diagramme

```mermaid
flowchart TD
    U[Utilisateur] --> C[Company]
    C -->|terminology_profile| P{education / consulting / medical}
    C -->|APP_LOCALE| L[fr en it]
    P --> T[messages.*]
    L --> T
    T --> V[Blade __]
    M[Modèles School Course…] --> DB[(Schéma inchangé)]
    V --> M
```

## Liens

- [Configuration](configuration.md)
- [Libellés consulting](libelles-consulting.md)
- [Libellés médical](libelles-medical.md)
- [Design system — langue invité](v2-design-system-css.md#langue-invité)
