# V2 — School mode (training / mentoring)

**FR:** [v2-mode-ecole-mentoring.md](../fr/v2-mode-ecole-mentoring.md)

## Intent

One company can mix **classic schools** and **mentoring schools**.  
Mode is **per school** (`schools.context`), not company-wide — global screens (agenda, school list, treasury, referential) keep their usual labels.

| Mode | Value | Program | Course | Group |
|------|-------|---------|--------|-------|
| Training (default) | `education` | Program | Course | Group |
| Mentoring | `mentoring` | Pathway | Activity | Student |

## School detail panels

`school.show` is tabbed via `?panel=` (`resources/views/components/school-detail-tabs.blade.php`):

| Panel | Query | Content |
|-------|-------|---------|
| Courses / activities | `courses` (default) | Course table. Billing is not on this panel |
| Billing | `billing` | Session tables and invoice actions (`school-billing-section`). `?focus=billing` selects this panel |
| Groups / students | `groups` | Linked active/inactive groups (occurrences for all years) |
| Details | `details` | Address and legal ids (`address` alias redirects here). School delete is the danger zone on this panel, Edit mode only. A school that still has courses flashes `school_delete_has_courses` and stays |
| Documents | `documents` | School documents (PDF/DOC/DOCX, max 4 MB — see [school creation](school-creation-workflow.md#school-documents)) |

A summary band sits above every panel: past unbilled sessions, unpaid invoices for this school (any year), and the next session. Figures: [billing per school](v2-billing-per-school.md#summary-band). After edit, redirect lands on `?panel=details`.

## Where it applies

- School detail (`school.show`) — Mentoring badge, course table headers, billing “group → student”, tab labels via `@schoolMsg`
- Edit form (`school.edit`) — “School mode” select
- Course / activity page — mentoring labels; “available” section to attach an existing group / student (training and mentoring)
- Group create/edit when opened from a course (`returnCourseId`) — shares `schoolContextSchool`

## Breadcrumb school switch

On school show/edit, changing the breadcrumb school must open **that** school (not bounce to the previous URL which would re-bind session).

| Entry | Behaviour |
|-------|-----------|
| `PlanningController` / `InvoiceController` `selectSchool` | Rewrites `/school/{id}` and `/school/{id}/edit` redirects to the newly selected school, preserving query string |
| Session | Sets `school`, `school_id`, `last_school_id`; clears course context |

## Where it does not apply

Agenda, `/home`, treasury, sidebar, global referential (Programs only), workload views without shared school context.

## Technical

| Piece | Location |
|-------|----------|
| Column | `schools.context` (default `education`) |
| Helper | `App\Support\SchoolContext` (`allowsMultiCourseLink`, `msg`) |
| i18n overlay | `resources/lang/{fr,en}/school_mentoring.php` |
| Blade | `@schoolMsg('course')` — reads shared `schoolContextSchool` |
| Share | `SchoolController@show` / `@edit`, and `GroupController` when course-scoped |
| Tabs | `school-detail-tabs` + `SchoolController@show` panel loading |

Without a shared school (dashboard, etc.), `@schoolMsg` falls back to `messages.*`.

## See also

- [Group management](group-management.md) — attaching a group / student to several courses
- [V2 — navigation & modules](v2-navigation-modules.md)
- [V2 — billing per school](v2-billing-per-school.md)
- [Calendar import](calendar-import.md)
