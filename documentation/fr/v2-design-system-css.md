# V2 — Design system CSS

**EN:** [v2-design-system-css.md](../en/v2-design-system-css.md)

## Architecture

Point d’entrée unique : `resources/css/app.css` (chargé par Vite).

```
global.css / semantic.css   → tokens, reset, typographie
theme.css                   → mode sombre (html[data-theme="dark"])
layout.css / shell.css      → grille app, sidebar, topbar
navigation.css              → menu latéral
buttons.css / forms.css     → boutons, champs, nice-form
tables.css                  → data-table, tableaux factures
cards.css / alerts.css      → cartes, messages
… domaines métier …         → schools, plannings, bills, treasury, etc.
login.css                   → overrides résiduels page maintenance
marketing.css               → canvas public landing / auth (importé en dernier)
tw-compat.css               → utilitaires résiduels (migration)
```

> Pas de Tailwind en dépendance npm. L’UI s’appuie sur des classes sémantiques et des composants Blade.

## Tokens principaux

Définis dans `global.css` (clair) et surchargés dans `theme.css` (sombre) :

| Token | Usage |
|-------|--------|
| `--brand-primary` | Actions, liens actifs |
| `--surface-page` / `--surface-card` | Fonds page et panneaux |
| `--text-heading` / `--text-muted` | Titres, labels secondaires |
| `--border-standard` | Contours cartes et champs |
| `--shadow-sm` … `--shadow-lg` | Élévation |
| `--rounded-lg` / `--rounded-xl` | Rayons de bordure |

## Composants UI récurrents

| Classe / composant | Fichier CSS | Usage |
|--------------------|-------------|--------|
| `.btn`, `.btn-primary`, `.btn-secondary` | `buttons.css` | Actions |
| `.nice-form`, `.nice-form--embedded` | `forms.css` | Formulaires structurés |
| `.data-table`, `.data-table--flat` | `tables.css` | Listes sessions, mapping, factures |
| `.resource-grid`, `.school-stat` | `cards.css`, `schools.css` | Grilles de listes (écoles, groupes, programmes) |
| `.planning-controls`, `.period-nav` | `plannings.css` | Navigation mensuelle |
| `.kpi-grid` | `dashboard.css` | Indicateurs plan de charge |
| `.module-tabs` | via composant Blade | Onglets de module |
| `.marketing-page`, `.marketing-hero`, `.marketing-auth-card` | `marketing.css` | Landing publique et auth |

## Composants Blade associés

| Composant | Rôle |
|-----------|------|
| `x-app-layout` | Layout authentifié |
| `x-marketing-layout` | Canvas public (landing) ; `narrow` / `title` optionnels |
| `x-guest-layout` | Même layout marketing avec `narrow=true` (login, demande de compte, mots de passe, register, maintenance) |
| `x-module-tabs` | Onglets génériques |
| `x-kpi-grid` | Tuiles KPI |
| `x-period-selector` | Mois précédent / sélecteur / suivant |
| `x-school-billing-section` | Bloc préparation facturation |
| `x-table-invoices` | Tableau factures avec totaux |
| `x-button-primary` / `x-button-secondary` | Boutons stylés |
| `x-group-table` / `x-program-table` | Grilles `.resource-grid` + cartes |
| `x-group-card` / `x-program-card` | Carte ressource (liste) |
| `x-confirm-delete-modal` | Confirmation suppression (Alpine store) |

Stores Alpine : `createDeleteStore()` dans `resources/js/delete-store.js` (`groupDelete`, `programDelete`, `documentDelete`). La suppression et la duplication à date libre des sessions d’agenda utilisent des `<dialog>` natifs dans `resources/js/planning-calendar.js`, pas Alpine.

## Canvas marketing public

Les pages invitées partagent `resources/views/layouts/marketing.blade.php` (`x-marketing-layout`). Source visuelle : `DESIGN.md` à la racine (et `.impeccable/design.json`). Périmètre produit : `PRODUCT.md` — la priorité design est le **prospect non authentifié**.

Le site public est un petit ensemble de routes, pas une seule page longue. `WelcomeController` les rend. L’accueil garde les ancres `#fonctionnalites`, `#tarifs` et `#a-propos` ; l’en-tête et le pied lient les routes nommées.

| Surface | Route | Nom | Vue |
|---------|-------|-----|-----|
| Accueil | `/` | `welcome` | `welcome.blade.php` |
| Fonctionnalités | `/fonctionnalites` | `marketing.product` | `marketing/product.blade.php` |
| Tarifs | `/tarifs` | `marketing.pricing` | `marketing/pricing.blade.php` |
| À propos | `/a-propos` | `marketing.about` | `marketing/about.blade.php` |
| Mentions légales | `/mentions-legales` | `marketing.legal` | `marketing/legal.blade.php` |
| Langue | `GET /langue/{fr\|en\|it}` | `locale.switch` | redirection (pas de vue) |
| Login, mot de passe, register | Vues Breeze | — | `x-guest-layout` (`narrow`) |
| Demande de compte | `/demande-acces` | `account-request.create` | `x-guest-layout` (`narrow`) |
| Maintenance | `maintenance.blade.php` | — | `x-guest-layout` (`narrow`) |

Partials communs dans `resources/views/marketing/partials/` : `feature-grid`, `pricing-offer`, `screens`, `cta-band`. Les mentions légales sont seulement dans le pied ; le menu d’en-tête est Fonctionnalités, Tarifs, À propos.

Seul `WelcomeController::index` (`GET /`) redirige un utilisateur connecté, vers `User::homePath()` (`/home`, ou `/super-admin/companies` pour un super admin). Fonctionnalités, tarifs, à propos et mentions légales s’affichent aussi avec une session connectée.

`x-guest-layout` force `narrow`. Cela masque `.marketing-menu`. Les liens de langue, la bascule de thème et les actions connexion / demande d’accès restent.

### Langue invité

`SetGuestLocale` est dans le groupe `web`, après `StartSession`. Pour un invité, un `session('locale')` présent dans `config('terminology.base_locales')` (`fr`, `en`, `it`) devient `App::setLocale`. Une requête authentifiée ignore ce middleware.

`WelcomeController::locale` enregistre cette valeur de session et redirige en arrière (repli `route('welcome')`). Le `whereIn` de la route et `abort_unless` rejettent tout ce qui n’est pas `fr|en|it` (**404**).

Ces pages n’exécutent **pas** `SetTerminologyLocale`. La copie reste dans `resources/lang/{fr,en,it}/messages.php` (`landing_*`). `TERMINOLOGY_PROFILE` et les surcharges entreprise (`fr_consulting`, `fr_medical`, …) ne s’appliquent pas. Un clic connecté sur le sélecteur écrit quand même `session('locale')` ; la requête suivante l’ignore. Les écrans métier gardent `APP_LOCALE` plus le profil entreprise — [phase-1-terminologie.md](phase-1-terminologie.md#pages-publiques-invités).

### Contraintes (code + `LandingPageTest`)

| Règle | Détail |
|-------|--------|
| Chrome wordmark | L’en-tête affiche seulement `config('app.name')`. Ne **pas** réintroduire `marketing-brand__logo` ni `public/images/VRP.jpeg` comme marque d’en-tête |
| Pas d’eyebrow | `messages.landing_eyebrow` existe encore dans les fichiers de langue mais n’est pas utilisé ; le titre hero est seul |
| Skip link | `.marketing-skip` → `#main-content` est obligatoire |
| En-tête dans le flux | `.marketing-header` est `position: relative` (z-index 50). Un positionnement sticky et un `backdrop-filter` sur cette barre la peignaient par-dessus l’offre `/tarifs`. Laisser les deux désactivés |
| Thème partagé | La bascule d’en-tête marketing utilise la même clé `vrp-theme` que la coque connectée |
| Inversion canvas | En thème sombre, les primaires header/hero passent papier-sur-encre ; la bande CTA finale reste clair-sur-navy **dans tous les thèmes** |
| Régions isolées | `body.marketing-page .marketing-main > section` ne doit pas hériter du chrome panneaux/listes de l’app |
| Copie | Uniquement `messages.landing_*` — bloc tarif dédié (0 € le premier mois, puis 10 € / mois) ; pas de témoignages ni logos clients inventés |
| Illustration hero | `public/images/VRP-login.jpg` est une image, pas une marque (`aria-hidden`) |
| Aperçu social résiduel | `x-metas` pointe encore itemprop / twitter:image vers `http://vrp.xdm-consulting.fr/images/VRP.jpeg`. Ce n’est **pas** le chrome d’en-tête |
| Layout guest inutilisé | `resources/views/layouts/guest.blade.php` embarque encore `VRP.jpeg` ; les pages invitées en prod utilisent `layouts/marketing.blade.php` |

`/`, les quatre routes marketing, `/login` invité et `/demande-acces` enregistrent une visite (`landing.traffic`). `GET /langue/…` ne l’enregistre pas. Écart entre `page` et `landing_path` : [administration-plateforme.md](administration-plateforme.md#trafic-landing-plateforme).

Couverture : `tests/Feature/LandingPageTest.php`. Mail de demande de compte : [administration-plateforme.md](administration-plateforme.md#demande-de-compte-demande-acces).

## Mode sombre

- Bascule via topbar **ou** en-tête marketing → attribut `data-theme="dark"` sur `<html>`
- Tokens recalculés dans `theme.css` ; les pages marketing surchargent aussi `--marketing-*` dans `marketing.css`
- Préférence persistée (clé `localStorage` `vrp-theme` / script layout)

## Directives Blade utilitaires

Enregistrées dans `AppServiceProvider` :

| Directive | Rendu |
|-----------|--------|
| `@money($x)` | `number_format($x, 2)€` |
| `@moneyVAT($x)` | Montant TTC |
| `@monthName($m)` | Nom du mois localisé |

**Attention :** ne pas ajouter `€` après `@money` (le symbole est déjà inclus).

## Maintenance CSS

Lors de la v2, les classes legacy inutilisées ont été retirées (ex. `.cool-box`, `.card-wide`, `.mapping-table` isolé, grilles groupes obsolètes, modales Bootstrap dans `app.css`). Les modales passent par `<x-modal>` (Alpine) et `modals.css` — ne pas réintroduire `.modal-dialog` / `.modal.fade`.

Privilégier les patterns `.data-table` et `nice-form` pour les nouveaux écrans.

## Build front

```bash
npm run dev    # développement (Vite HMR)
npm run build  # production
```

## Voir aussi

- [V2 — revue de code & refactor listes](v2-revue-code-refactoring-listes.md)
- [V2 — vue d’ensemble](v2-interface-utilisateur.md)
- [Administration plateforme](administration-plateforme.md) — landing publique vs `/register`
- [Configuration](configuration.md)
