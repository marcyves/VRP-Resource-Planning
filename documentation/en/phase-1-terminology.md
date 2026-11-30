# Phase 1 — company terminology

**FR:** [phase-1-terminologie.md](../fr/phase-1-terminologie.md)

## Summary

Phase 1 switches application **labels** by company profile without changing the schema or routes.

## Components

### Company profile

- Column: `companies.terminology_profile`
- Values: `education` (default) | `consulting` | `medical`
- Constants: `Company::PROFILE_EDUCATION`, `Company::PROFILE_CONSULTING`, `Company::PROFILE_MEDICAL`
- UI: **My company → Edit** (“Business context” dropdown)

### Locale resolution

Class: `App\Support\TerminologyLocale`

```text
APP_LOCALE (fr | en | it)
        +
terminology_profile (education | consulting | medical)
        ↓
education  → fr, en, it
consulting → fr_consulting, en_consulting, it_consulting
medical    → fr_medical, en_medical, it_medical
```

`TerminologyLocale::resolve()` is what signed-in tenant routes use. It reads `APP_LOCALE` and the company profile (`TERMINOLOGY_PROFILE` only when the company argument is null). It does **not** read `session('locale')`.

### Public pages (guests)

`SetGuestLocale` (web group) applies `session('locale')` for guests only, and only when the value is `fr`, `en`, or `it`. `GET /langue/{locale}` (`WelcomeController::locale`) writes that session key. Marketing, login, and `/demande-acces` do not run `SetTerminologyLocale`, so they stay on the base files `resources/lang/{fr,en,it}/messages.php`. A signed-in user who hits the switcher still stores the session value; the following request does not apply it.

Detail: [v2-design-system-css.md](v2-design-system-css.md#guest-language).

### Middleware

- `App\Http\Middleware\SetTerminologyLocale` — `auth` route group in `routes/web.php`. Signed-in labels.
- `App\Http\Middleware\SetGuestLocale` — `web` group, **guests only**. Reads `session('locale')` when it is one of `config('terminology.base_locales')` (`fr`, `en`, `it`). The public header sets that key via `GET /langue/{locale}`. It does not run for a signed-in user, and it does not apply a terminology profile.

### Language files

```text
resources/lang/fr/messages.php
resources/lang/fr_consulting/messages.php   # merge fr + overrides.php
resources/lang/fr_medical/...
resources/lang/en_consulting/...
resources/lang/en_medical/...
resources/lang/it_consulting/...
resources/lang/it_medical/...
```

Legacy locale `en_proj`: official replacement is **`en_consulting`**.

### Configuration

- `config/terminology.php`

### Flash messages & PDF

- `messages.*` keys in controllers
- PDF: `messages.invoice_line_group` in `Tools.php`

## Tests & migration

```bash
php artisan migrate
php artisan test --filter=TerminologyLocaleTest
```

Migration: `2026_05_29_120000_add_terminology_profile_to_companies_table`

## Diagram

```mermaid
flowchart TD
    U[User] --> C[Company]
    C -->|terminology_profile| P{education / consulting / medical}
    C -->|APP_LOCALE| L[fr en it]
    P --> T[messages.*]
    L --> T
    T --> V[Blade __]
    M[School Course models…] --> DB[(Unchanged schema)]
    V --> M
```

## Links

- [Configuration](configuration.md)
- [Consulting labels](consulting-labels.md)
- [Medical labels](medical-labels.md)
- [CSS design system — guest language](v2-design-system-css.md#guest-language)
