# Group management

**FR:** [gestion-groupes.md](../fr/gestion-groupes.md)

## Model (unchanged DB)

| Concept | Role |
|---------|------|
| **Group** (`groups`) | Company resource: name, size, year. |
| **Course link** (`group_course`) | Pivot attaching a group to one or more courses. |
| **Active** | Shown in planning. |
| **Archived** | Hidden from planning; links kept. |

Schema stays many-to-many. **Training and mentoring**: a group (or student) can be linked to **several** courses / activities. Mentoring labels stay distinct (student, activity).

## Recommended workflow

1. Open a **school**, then a **course** (or activity).
2. On the course page: **Create group** / student → auto-linked to that course.
3. **Schedule**: only active groups linked to the course appear.
4. **Reuse**: “Available groups” (mentoring: “Available students”) to attach an existing group to this course.
5. **Archive** / **unlink** from the course page.

**Activity → Groups** (`group.index`): browse catalog (active / inactive). **Create** from the course page.

## Archive vs unlink

| Action | Effect |
|--------|--------|
| **Archive** | Global: hidden from current work; `group_course` links kept. |
| **Unlink** | Removes link to **this** course. |
| **Delete** | Removes the group (blocked if sessions exist). |

## Implementation

- `CourseController@show` — groups hub; “available” section in Edit mode (training and mentoring).
- `GroupController::linkGroupToCourse` — attaches via `group_course` (several courses allowed).
- `SchoolContext::allowsMultiCourseLink` — true whenever a school is in context.
- `group.index` — catalog; create via `group.new` from a course.

## Links

- [School mode mentoring](v2-school-mode-mentoring.md)
- [Training data model](training-data-model.md)
- [V2 — navigation](v2-navigation-modules.md)
- [Calendar import](calendar-import.md)
