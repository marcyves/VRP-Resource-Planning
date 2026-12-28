# V2 — Mode école (formation / mentoring)

**EN:** [v2-school-mode-mentoring.md](../en/v2-school-mode-mentoring.md)

## Intention

Une même entreprise peut mélanger **écoles classiques** et **écoles de mentoring**.  
Le mode est **par école** (`schools.context`), pas au niveau entreprise — les écrans globaux (agenda, liste écoles, trésorerie, référentiel) **ne changent pas** de libellés.

| Mode | Valeur | Programme | Cours | Groupe |
|------|--------|-----------|-------|--------|
| Formation (défaut) | `education` | Programme | Cours | Groupe |
| Mentoring | `mentoring` | Parcours | Activité | Étudiant |

## Panneaux de la fiche école

`school.show` est à onglets via `?panel=` (`resources/views/components/school-detail-tabs.blade.php`) :

| Panneau | Query | Contenu |
|---------|-------|---------|
| Cours / activités | `courses` (défaut) | Tableau des cours. La facturation n’est pas sur ce panneau |
| Facturation | `billing` | Tableaux de sessions et actions de facture (`school-billing-section`). `?focus=billing` sélectionne ce panneau |
| Groupes / étudiants | `groups` | Groupes liés actifs/inactifs (occurrences toutes années) |
| Détails | `details` | Adresse et identifiants légaux (`address` redirige ici). La suppression de l’école est la zone de danger de ce panneau, mode Édition seulement. Une école qui a encore des cours affiche `school_delete_has_courses` et reste |
| Documents | `documents` | Documents de l’école (PDF/DOC/DOCX, max 4 Mo — [parcours de création](parcours-creation-ecole.md)) |

Une bande de synthèse est au-dessus de chaque panneau : sessions passées non facturées, factures impayées de cette école (toutes années) et prochaine session. Chiffres : [facturation par école](v2-facturation-par-ecole.md#bande-de-synthèse). Après édition, la redirection atterrit sur `?panel=details`.

## Où ça s’applique

- Fiche école (`school.show`) — badge Mentoring, en-têtes tableau cours, colonne facturation « groupe → étudiant », libellés d’onglets via `@schoolMsg`
- Formulaire d’édition (`school.edit`) — sélecteur « Mode de l’école »
- Fiche cours / activité — libellés mentoring ; section « disponibles » pour rattacher un groupe / étudiant existant (formation et mentoring)
- Création / édition de groupe depuis un cours (`returnCourseId`) — partage `schoolContextSchool`

## Changement d’école dans le fil d’Ariane

Sur show/edit école, changer l’école du fil d’Ariane doit ouvrir **cette** école (pas rebondir vers l’URL précédente qui ré-écraserait la session).

| Entrée | Comportement |
|--------|--------------|
| `PlanningController` / `InvoiceController` `selectSchool` | Réécrit `/school/{id}` et `/school/{id}/edit` vers la nouvelle école, query string conservée |
| Session | Pose `school`, `school_id`, `last_school_id` ; vide le contexte cours |

## Où ça ne s’applique pas

Agenda, `/home`, trésorerie, sidebar, référentiel global (Programmes uniquement), plan de charge sans partage de contexte.

## Technique

| Élément | Emplacement |
|---------|-------------|
| Colonne | `schools.context` (défaut `education`) |
| Helper | `App\Support\SchoolContext` (`allowsMultiCourseLink`, `msg`) |
| Overlay i18n | `resources/lang/{fr,en}/school_mentoring.php` |
| Blade | `@schoolMsg('course')` — lit `schoolContextSchool` partagé |
| Partage | `SchoolController@show` / `@edit`, et `GroupController` en contexte cours |
| Onglets | `school-detail-tabs` + chargement du panneau dans `SchoolController@show` |

Sans école partagée (dashboard, etc.), `@schoolMsg` retombe sur `messages.*`.

## Voir aussi

- [Gestion des groupes](gestion-groupes.md) — rattachement d’un groupe / étudiant à plusieurs cours
- [V2 — navigation & modules](v2-navigation-modules.md)
- [V2 — facturation par école](v2-facturation-par-ecole.md)
- [Import calendrier](import-calendrier.md)
