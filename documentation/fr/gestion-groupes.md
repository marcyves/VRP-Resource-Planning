# Gestion des groupes

**EN:** [group-management.md](../en/group-management.md)

## Modèle (BDD inchangée)

| Concept | Rôle |
|---------|------|
| **Groupe** (`groups`) | Ressource entreprise : nom, effectif, année. |
| **Lien cours** (`group_course`) | Pivot : rattache un groupe à un ou plusieurs cours. |
| **Actif** (`groups.active`) | Visible dans le planning. |
| **Archivé** | Masqué du planning ; liens conservés. |

Le schéma reste N–N. **Formation et mentoring** : un groupe (ou étudiant) peut être rattaché à **plusieurs** cours / activités. Les libellés mentoring restent distincts (étudiant, activité).

## Parcours recommandé

1. Ouvrir une **école**, puis un **cours** (ou activité).
2. Sur la fiche cours : **Créer un groupe** / étudiant → lié automatiquement à ce cours.
3. **Planifier** : seuls les groupes actifs liés au cours apparaissent.
4. **Réutiliser** : section « Groupes disponibles » (mentoring : « Étudiants disponibles ») pour rattacher un groupe déjà créé à ce cours.
5. **Archiver** / **délier** depuis la fiche cours.

**Activité → Groupes** (`group.index`) : catalogue de consultation (actif / inactif). La **création** se fait depuis la fiche cours.

## Différence archive / délier

| Action | Effet |
|--------|--------|
| **Archiver** | Global : masqué du travail courant ; liens `group_course` conservés. |
| **Délier du cours** | Retire le lien avec **ce** cours. |
| **Supprimer** | Efface le groupe (refusé s’il a des sessions). |

## Implémentation

- `CourseController@show` — hub groupes ; section « disponibles » en mode Édition (formation et mentoring).
- `GroupController::linkGroupToCourse` — rattache via `group_course` (plusieurs cours autorisés).
- `SchoolContext::allowsMultiCourseLink` — vrai dès qu’une école est en contexte.
- `group.index` — catalogue ; création via `group.new` depuis un cours.

## Liens

- [Mode école mentoring](v2-mode-ecole-mentoring.md)
- [Modèle de données](modele-donnees-formation.md)
- [Navigation V2](v2-navigation-modules.md)
- [Import calendrier](import-calendrier.md)
