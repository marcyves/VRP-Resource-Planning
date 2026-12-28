# V2 — Navigation et modules

**EN:** [v2-navigation-modules.md](../en/v2-navigation-modules.md)

## Coque applicative

| Élément | Fichiers | Rôle |
|---------|----------|------|
| Sidebar | `resources/views/layouts/navigation.blade.php`, `resources/js/sidebar.js`, `resources/css/shell.css`, `navigation.css` | Menu principal, mode compact, logo, déconnexion |
| Topbar | `resources/views/layouts/topbar.blade.php` | Titre de page, thème, bascule Éditer/Parcourir devant le nom (lien direct vers le profil). La bascule ne fait que masquer les contrôles. Les lecteurs sont bloqués par `tenant.writer` — [administration plateforme](administration-plateforme.md#rôle-lecteur) |
| Layout | `resources/views/layouts/app.blade.php` | Grille sidebar + contenu |

### Menu latéral (ordre — utilisateur entreprise)

**Quotidien**

1. **Agenda** → `planning.index` — calendrier mois / semaine. La barre de période affiche heures, nombre d’écoles et budget TTC ; ce bloc mène à Facturer s’il reste du non facturé. Import ICS : action **Importer un calendrier** (`calendar.index`) — [import-calendrier.md](import-calendrier.md)
2. **Facturer** → `billing.prepare` — clients avec séances non facturées du mois, puis section de préparation (`school.show?panel=billing`)

**Activité**

3. **Écoles** (libellé terminologique) → `home`
4. **Groupes** → `group.index` (catalogue). Les groupes d’une école restent l’onglet de sa fiche. Création depuis la fiche cours, ou rattachement d’un groupe existant via **Groupes disponibles** ([gestion des groupes](gestion-groupes.md)).
5. **Programmes** (libellé terminologique) → `program.index`

**Finance**

6. **Factures** → `treasury.invoices.index`
7. **Dépenses** → `treasury.expenses.index`
8. **Banque** → `treasury.bank.index`

**Plus**

9. **Entreprise** → `company.show`
10. **Profil** → `profile.edit`
11. **Connexions** (admin) → `login-stats.index`

Sidebar super admin : entreprises, facturation électronique, connexions, **Trafic landing** (`super-admin.landing-traffic.index`).

Le bloc de marque (logo et nom) ouvre la Synthèse (`treasury.index`) pour un utilisateur d'entreprise, et la liste des entreprises pour un super admin. L'entrée **Factures** reste surlignée sur la liste des factures, sur la Synthèse et sur les Catégories.

`nav.billing` redirige vers `billing.prepare`. La sidebar est dépliée par défaut ; le mode compact n’est actif que si `vrp-sidebar-compact` vaut `true` dans `localStorage`. Sous ~800 px, le bouton menu ouvre cette même liste.

## Page d’accueil

| Route | Nom | Contrôleur | Contenu |
|-------|-----|------------|---------|
| `/home` | `home` | `SchoolController@index` | Liste des écoles, stats facturation, graphique, lien plan de charge annuel |
| `/dashboard` | `dashboard` | redirect | Alias → `home` |

La connexion par mot de passe (`AuthenticatedSessionController::store`) et le middleware invité envoient vers `User::homePath()` : `/home` pour un utilisateur d’entreprise, `/super-admin/companies` pour un super admin. `redirect()->intended()` gagne si une URL a été mémorisée avant la connexion. `SchoolHomeBudgetTest` vérifie que la connexion d’un admin d’entreprise arrive sur `home`. `RouteServiceProvider::HOME` reste `/planning` et sert à l’**inscription** et à la **vérification d’e-mail**. `tests/Feature/Auth/AuthenticationTest.php` affirme encore cette constante ; ce test échoue parce que `store()` renvoie `/home`.

### Indicateurs par école (liste)

- **Facturé TTC** — somme de `invoices.amount + COALESCE(invoices.bonus_amount, 0)` dont `bill_date` est dans l’année de session (TTC des sessions plus prime hors cours ; `amountTtc()` n’est pas appelé)
- **Non facturé TTC** — séances avec `invoice_id` vide, valorisées par `planningGain` puis × 1,2

La liste passe toujours une année concrète à `User::getSchoolsAndBudget()` (`current_year` en session, sinon l’année en cours). Le facturé est une sous-requête corrélée, pas un `LEFT JOIN` plus `GROUP BY schools.id`. MySQL 8 en `ONLY_FULL_GROUP_BY` refuse `schools.name` après cette jointure externe (corrigé le 2026-11-15, `SchoolHomeBudgetTest`). Le non facturé est sommé en PHP (`getUnbilledStatsBySchool`) à partir du début et de la fin réels. Les écoles sans cours cette année-là forment une liste inactive à part (`getNoCourse`). Changer de mois dans **Facturer** écrase `current_year` : cette liste suit donc l’année du mois de facturation.

## Onglets de module

| Composant | Module | Onglets |
|-----------|--------|---------|
| `treasury-module-tabs` | Factures | Factures · Synthèse · Catégories (`treasury.categories`) |
| `referential-module-tabs` | Référentiel | Programmes · Groupes |
| `settings-module-tabs` | Paramètres | Entreprise · profil |

Les actions **Créer facture** / **Créer dépense** sont des boutons dans les pages (plus des onglets). La facturation école propose **Facturer** par cours, et **Facturer tout le mois** seulement si le mois est entièrement non facturé — voir [Facturation par école](v2-facturation-par-ecole.md#périmètre--un-cours-ou-tout-le-mois).  
`workload-module-tabs` n’est plus utilisé sur le chemin quotidien (lien « plan de charge annuelle » depuis `/home`).

## Vues agenda (mois / semaine)

`PlanningController@index` mémorise la vue en session (`planning_view`). Query `?view=month` ou `?view=week` ; valeur inconnue → **mois**. Bascule : `resources/views/components/planning-view-toggle.blade.php`.

| Vue | Période | Grille | Correspondance session |
|-----|---------|--------|------------------------|
| **Mois** (défaut) | Mois calendaire (`Planning::getDetails`) | Cellules mois 7 colonnes (`planning-day`) | Date ISO complète de `begin` |
| **Semaine** | Lundi–dimanche (`Planning::getDetailsBetween`) | Grille horaire 08:00–20:00 (`planning-week-agenda`) | Date ISO complète de `begin` (pas le numéro du jour) |

Précédent / suivant (`planning.previous` / `planning.next`) passe par `Tools::shiftPlanningPeriod()` : **±1 semaine** en vue semaine (mois/année suivent le lundi), **±1 mois** en vue mois. Le début de semaine est dans `planning_week_start` ; changer le sélecteur de mois le remet au premier lundi de ce mois (ou aujourd’hui si le mois affiché est le mois courant).

Les totaux de la période visible sont dans `.planning-toolbar__stats` sur la barre de période, à gauche de la bascule mois/semaine (`PlanningBillingSummary::fromPlanning` sur les mêmes lignes planning que la grille). Les heures somment `courses.session_length` de ces lignes, pas `sessionDurationHours()`. Le nombre d’écoles compte chaque école qui a une séance dans la période, y compris celles déjà entièrement facturées. Le budget est la somme des `amount_ttc` par école (`round(HT × 1,2, 2)`). S’il reste au moins une école avec des séances non facturées, le bloc de stats est un lien vers `billing.prepare` ; sinon c’est du texte. Les événements hors 08:00–20:00 sont clampés / masqués (`Tools::weekEventPosition()`). Les jours du mois adjacent ont le style `--outside`.

Aujourd’hui utilise `calToday` sur la cellule du mois et `week-agenda__day-head--today` / `week-agenda__column--today` sur la semaine. Le fond est `--cal-today-bg` (`#fde8e8`, sombre `#4a2c32`) ; la date utilise `--cal-today-date`. Le week-end utilise `calDay--weekend` et `week-agenda__*--weekend`, fond `--cal-weekend-bg` (`#eceff3`, sombre `#243044`). Les tokens sont dans `global.css` et `theme.css`.

L’agenda liste les sessions par **date de séance**, pas par `courses.year`. Un cours 2026 avec une séance en janvier 2027 apparaît bien en naviguant janvier 2027.

### Créer une session depuis la grille

Nécessite le mode **Edit** **et** un cours sélectionné dans le fil d’Ariane (`session('course_id')`). Sans cours, les numéros de jour sont désactivés (`planning_select_course_first`).

Le formulaire caché `#planning-create-form` poste vers `planning.create.start` (`PlanningController::startCreate`). `resources/js/planning-calendar.js` recopie `data-create-hour` / `data-create-minutes` dans le formulaire avant l’envoi.

| Déclencheur | Heure par défaut |
|-------------|------------------|
| Numéro du jour (mois) ou en-tête de jour (semaine) | 08:00 |
| Créneau horaire semaine (08h–19h) | Cette heure, `:00` |

`startCreate` stocke `planning_create_date`, `planning_create_course_id`, heure et minutes, puis redirige vers `planning.create` (PRG). L’heure est validée `8–19`.

### Menus déroulants école et cours

`App\Support\SchoolCourseOptions` alimente le fil d’Ariane de l’agenda, la sélection d’école du planning, la liste de cours à l’édition d’une séance, et les sélecteurs école/cours de l’import calendrier. Un cours est utilisable quand `courses.active` est vrai (`Course::scopeActive`).

| Surface | Méthode | Exclus |
|---------|---------|--------|
| Écoles du fil d’Ariane agenda et plan de charge | `schoolsFor` | Écoles sans cours actif, tri par nom. Le fil **facture** garde `User::getSchools()` (tous les clients). |
| Cours du fil d’Ariane agenda | `coursesForSchool` | Cours archivés de l’école choisie. La liste **ne suit pas** `current_year` de l’agenda : un cours 2026 reste sélectionnable en 2027. |
| Édition de séance | `coursesForCompany` | Cours archivés, toute l’entreprise. |
| Import calendrier | `schoolsFor`, `coursesForSchool` | Mêmes filtres. Les groupes restent `$user->getGroups()`. |

Tri : `Course::applyListOrder` — année, semestre, nom d’école, nom de programme, nom de cours. Le fil d’Ariane affiche `(libellé programme) nom du cours` (`Course::programListLabel()`, description courte si elle existe). Le formulaire d’édition n’affiche que le nom du cours.

`PlanningController::selectSchool` répond **403** si l’école n’est pas dans `schoolsFor`. `selectCourse` charge un cours **actif** de l’entreprise (`findOrFail` : un id archivé est un **404**).

L’id courant reste dans la liste même s’il est archivé : `session('course_id')` dans le fil d’Ariane, `planning.course_id` à l’édition. Reposter cet id archivé vers `planning.selectCourse` reste un 404 — la requête POST n’a pas d’exception.

Les tableaux de cours (`School::getCourses`) ne filtrent pas : un cours archivé reste sur `school.show`. La fiche cours ne propose pas le flag (`CourseController::courseRules()`). La migration `2026_10_06_120000_add_active_flag_to_courses_table` ajoute `courses.active`, booléen, défaut **true**.

### Formulaire nouvelle séance

`GET planning.create` (`resources/views/planning/create.blade.php`) exige `planning_create_date` et `planning_create_course_id`. L’un des deux manque → retour à l’agenda.

Trois rangées (`planning-session-form__row--when`, `--billing-create`, `--assignments`) :

| Rangée | Champs | Persisté |
|--------|--------|----------|
| Quand | Date (lecture seule), début, fin | `plannings.begin` / `end` |
| Facturation | Durée standard (éditable), tarif horaire, montant de l’intervention | Rien. La durée n’est écrite ni sur le cours ni sur la séance. `billable_rate` n’est pas posté (défaut de colonne **1**). |
| Affectation | Groupe, nom du cours (lecture seule) | `group_id`, `course_id`. `location` vaut `na`. |

- La durée standard part de `courses.session_length` (virgule ou point). Changer le début ou la durée recalcule la fin ; changer la fin recalcule le champ durée (Alpine sur le fieldset).
- Préremplissage serveur : `Tools::planningEndFromSessionLength` — heures × 60, arrondi au multiple de 5 minutes le plus proche. Exemple : 10:00 et `2,5` → 12:30.
- `store` garde la fin soumise si elle est **strictement après** le début. Si fin ≤ début, repli sur le même helper avec la `session_length` soumise. `courses.session_length` n’est pas mis à jour.
- Heures de début **8–21**, heures de fin **8–23**, minutes par pas de 5.
- Le tarif horaire est `courses.rate` (stocké **HT**). Le montant d’intervention est `Tools::planningGain(begin, end, rate, 1)` — durée × tarif. La ligne de l’agenda reste en TTC (`gain × 1,2`) ; ce formulaire non.
- Groupes : liens actifs du cours (`getLinkedGroups(true)`). La valeur `0` crée un groupe et une ligne `group_course` depuis les champs inline.
- Les libellés suivent le profil de terminologie.
- Un enregistrement réussi efface `course` / `course_id` du fil d’Ariane et renvoie vers `planning.index`.

### Formulaire d’édition

`planning.edit` reprend les trois rangées (`--when`, `--billing`, `--assignments`).

| Rangée | Champs | Notes |
|--------|--------|-------|
| Quand | Jour, mois, année, début, fin | Années = année de la séance ± 2. Heures de début et de fin **8–21** (la création autorise une fin à 22–23). |
| Facturation | Durée indicative, tarif horaire, taux facturable, montant facturé | Durée, tarif et montant en lecture seule. Seul `billable_rate` est posté. |
| Affectation | Groupe, cours | Cours utilisables de toute l’entreprise ; le cours courant reste s’il est archivé. |

- Le navigateur recalcule durée et montant quand l’horaire, le cours ou le taux change. Montant = heures × tarif du cours choisi × `Tools::billableMultiplier(billable_rate, rate)`. Un taux ≤ 0 compte pour **1**. Une valeur égale au tarif horaire du cours compte pour **1** (anciennes lignes d’import). Toute autre valeur **> 1** est un pourcentage (`/ 100`).
- `update` écrit `begin`, `end`, `group_id`, `course_id` et `billable_rate`. Il ne reconstruit pas la fin depuis une durée standard, et il ne refuse pas fin ≤ début.
- Un `invoice_id` désactive le fieldset et bloque l’enregistrement (`session_locked_by_invoice`). Les actions de duplication sont masquées.
- Les groupes sont les liens actifs du cours chargé pour ce GET, plus le groupe courant s’il est inactif. Changer le cours ne met à jour que l’aperçu du tarif ; la liste des groupes n’est pas rechargée.
- Succès : `school.show?panel=billing` si `school_id` est en session, sinon `planning.index`.

### Duplication de session

Depuis une cellule jour, un événement semaine ou l’édition de session (mode Edit) : copier une session vers **demain**, **la semaine suivante** ou une **date libre**, sans ressaisir cours, groupe, lieu ni taux.

| Offset | Horaires cibles |
|--------|-----------------|
| `tomorrow` | Même heure, +1 jour |
| `next_week` | Même heure, +1 semaine |
| `custom` | Date choisie, heure de début d’origine ; durée conservée |

Bloqué si la source a un `invoice_id`. Refusé si une autre session du même `group_id` chevauche. Route : `POST /planning/{id}/duplicate` (`PlanningController::duplicate`).

La date libre utilise la boîte de dialogue native `#planning-duplicate-dialog` (pas Alpine). Les boutons posent `data-duplicate-url` et `data-duplicate-date` ; `planning-calendar.js` les recopie sur le formulaire. Même dialogue sur la grille mois, les événements semaine et la page d’édition.

## Plan de charge vs liste écoles

| Écran | Route | Usage |
|-------|-------|-------|
| **Liste écoles** | `home` / `school.index` | Porte d’entrée, vue financière synthétique |
| **Plan de charge** | `school.dashboard` | KPIs annuels, tableaux de cours par école |

## Fichiers clés

- `routes/web.php` — `nav.billing`, `home`, ressources métier
- `app/Http/Controllers/BillingNavController.php` — raccourci Facturation
- `resources/views/components/sidebar-nav-group.blade.php`
- `resources/views/components/treasury-module-tabs.blade.php`
- `resources/views/components/planning-view-toggle.blade.php` — bascule mois / semaine
- `resources/views/components/planning-week-agenda.blade.php` — grille horaire + création sur créneau
- `resources/js/planning-calendar.js` — heure de création, dialogues natifs duplication/suppression
- `app/Support/SchoolCourseOptions.php` — listes d’écoles et de cours utilisables
- `app/Http/View/Composers/BreadcrumbComposer.php` — cours de l’agenda (actifs, quelle que soit l’année catalogue)
- `resources/views/planning/create.blade.php`, `edit.blade.php` — formulaires de séance en trois rangées
- `app/Http/Utility/Tools.php` — `planningEndFromSessionLength`, `planningGain`
- `resources/js/sidebar.js` — persistance de la sidebar compacte

## Voir aussi

- [V2 — vue d’ensemble](v2-interface-utilisateur.md)
- [V2 — facturation par école](v2-facturation-par-ecole.md)
- [V2 — trésorerie & rapprochement bancaire](v2-tresorerie-rapprochement-bancaire.md)
- [V2 — mode école mentoring](v2-mode-ecole-mentoring.md)
- [Import calendrier](import-calendrier.md)
