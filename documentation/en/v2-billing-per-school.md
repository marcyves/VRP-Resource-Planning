# V2 — Billing per school

**FR:** [v2-facturation-par-ecole.md](../fr/v2-facturation-par-ecole.md)

## Major change

**Billing preparation** for one client lives on the school sheet (`school/show?panel=billing`). Sidebar **Invoice** is the month list in front of that sheet (`/facturer`). The old Scheduling tab (`/billing`) is no longer the entry point.

### Before (v1)

- Scheduling tabs: Planning · Calendar · **Billing preparation** · By date
- Global view across all schools

### After (v2)

- Sidebar **Invoice** opens a month list of clients that still have unbilled sessions (`/facturer`).
- Preparing one client stays on `school/show?panel=billing`.
- Legacy `/billing*` still redirects to the school in session.

## Monthly list (`/facturer`)

`BillingNavController` (`billing.prepare`). No school is required in session (`BillingNavTest`).

| Route | Name | Effect |
|-------|------|--------|
| `GET /facturer` | `billing.prepare` | Month already in the agenda session |
| `GET /facturer/previous` | `billing.prepare.previous` | −1 month |
| `GET /facturer/next` | `billing.prepare.next` | +1 month |
| `GET /nav/billing` | `nav.billing` | Redirect to `billing.prepare` |

Previous and next, and the list itself, write the session keys the agenda already uses: `current_year`, `current_month`, and `billing_year`, all set from that calendar month. Paging Invoice therefore moves the agenda period and the year filter on the school list.

Rows come from `Planning::getDetails` for that month, grouped by `PlanningBillingSummary::fromPlanning`. HT is `Tools::planningGain`. TTC is `round(HT × 1.2, 2)` per school (the class writes the literal `1.2`, the same value as `Tools::VAT_MULTIPLIER`).

The three figures under the period cover **every** school with a session that month, including schools that are fully invoiced:

| Figure | Formula |
|--------|---------|
| Already invoiced | `round(monthTotal − monthRemaining, 2)` |
| Still to invoice | sum of `unbilled_amount_ttc` |
| Total | sum of `amount_ttc` |

Cards use `.resource-grid` / `.billing-prepare-card` (same grid as schools and groups). A card appears only when `unbilled_sessions > 0`. Sort: unbilled session count, then unbilled HT, then hours (`courses.session_length` on the planning row — sort only, not displayed). The invoiced figure on a card is `amount_ttc − unbilled_amount_ttc`. **Prepare** opens `school.show` with `panel=billing`.

An empty card list still shows the period totals and `messages.billing_prepare_empty`.

The period title uses `TerminologyLocale::normalizeBaseLocale` and Carbon `translatedFormat('F')`, then the year.

## School detail screen

Component: `resources/views/components/school-billing-section.blade.php`

| Block | Description |
|-------|-------------|
| Period selector | Previous / next month, month dropdown |
| **By date** toggle | Chronological vs by-course grouping (`school_billing_by_date` session) |
| Session tables | Group, schedule, hours, **HT**, **TTC**, invoice # |
| Totals | Hours and ex-VAT / incl-VAT amounts per course and school |
| Actions (Edit mode) | **Invoice** one course, or assign / **Invoice entire month** when the month is fully unbilled |

### Session line amounts

Each intervention row shows HT and TTC next to hours (`Tools::getBillingInformation()`):

| Column | Source |
|--------|--------|
| Hours | `sessionDurationHours()` — badge warns when duration ≠ course `session_length` |
| HT | `planningGain()` stored as `gain` |
| TTC | `gain_ttc` = `round(gain * Tools::VAT_MULTIPLIER, 2)` (VAT multiplier **1.2**) |
| Invoice # | `planning.invoice_id` |

Course and school **totals** still print `gain` HT and `gain * 1.2` TTC inline — they do not sum the per-row rounded `gain_ttc` values.

`@money` already appends `€` (`AppServiceProvider`). Line cells use `@money($schedule['gain'])` / `@money($schedule['gain_ttc'])` with **no extra euro sign**. Totals use `number_format(...) € HT / ... € TTC`.

Table layout (`resources/css/bills.css`): `table-layout: fixed`; group 30% with ellipsis; schedule 25ch; hours 10ch; money 15ch; bill 10ch.

## Billing session keys

| Key | Role |
|-----|------|
| `billing_year` | **Calendar** year for the billing period (separate from academic `current_year`) |
| `current_month` | Displayed month |
| `school_billing_by_date` | Whether by-date view is active |

Initialization: `billing_year` defaults to current year if missing (`Tools::getBillingYear`).

## Routes

| Route | Action |
|-------|--------|
| `school/{school}/billing/previous` | Previous month |
| `school/{school}/billing/next` | Next month |
| `school/{school}/billing/by-date` | Toggle by-date view |
| `school/{school}/billing/jump-unbilled` | Jump to latest earlier month with unbilled sessions |
| `school/{school}/billing/set-bill` | Attach invoice to month's sessions |

Legacy: `/billing*` redirects to `school.show?panel=billing` when a school is in session (`BillingController::redirectToSchoolBilling`). With no school in session it goes to the school list.

## Summary band

`school-summary-band` is rendered on every school panel, above the tab content (`SchoolController::schoolSummary`).

| Figure | Rule |
|--------|------|
| Unbilled | Sessions with `begin <= now` and an empty `invoice_id`. HT is the sum of `planningGain`. TTC is `amountTtcFromHt` of that sum (one conversion, not a sum of rounded line TTC). Link: `?panel=billing` |
| Outstanding | Every unpaid invoice of this school, any issue year (`paid_at` null). HT and TTC use `amountHt()` / `amountTtc()` (bonus included). Link: invoice list with `school_id` and `payment=unpaid`. This is not the Summary “to collect” card, which keeps only invoices issued this year |
| Next session | First planning with `begin > now`, or an em dash |

## Amount calculation

Centralized in `App\Http\Utility\Tools`:

- `sessionDurationHours()` — actual session duration
- `billableMultiplier()` — normalizes billable rate (calendar import fix)
- `planningGain()` — ex-VAT session amount (`gain`)
- `gain_ttc` — `round(gain * VAT_MULTIPLIER, 2)` for the TTC column

Used by billing preparation **and** school list « unbilled » stats.

The footer **monthly gain** / **hour rate** strip under the school totals uses the same HT `monthlyGain` without a VAT label — do not confuse it with the TTC budget on the agenda period toolbar.

## Link with Treasury

Invoices created from the school billing section are listed under **Treasury**. When a credit bank statement line is matched to an invoice, bank reconciliation sets `Invoice::paid_at` to the bank operation date if it was still empty.

### Invoice scope: one course or the whole month

Edit mode only. Each course header is one row: course name, billing date, and the action (`bills.css` `.billing-course-header`, `flex-wrap: nowrap`).

| Situation | What the screen offers |
|-----------|------------------------|
| Course has at least one session with empty `planning.invoice_id` | Date + **Invoice** (`invoice_create_this_course`). GET `invoice.create` with `from_school_billing=1`, `school_id`, `course_id`, `month`, `year`, `cmd=detailed`. |
| Every session of that course already has an invoice | **Invoice already assigned**. This screen does not open a second invoice for that course. |
| Every session of the month is unbilled | Footer: assign an existing invoice (`school.billing.setBill`, no `course_id`) and **Invoice entire month** (same create URL, no `course_id`). |
| Month is mixed | Footer actions stay hidden. Unbilled courses still show **Invoice**. |

`invoices.course_id` (nullable FK to `courses`, `nullOnDelete`, migration `2026_10_19_100000_add_comment_and_course_id_to_invoices_table`) stores the scope. A whole-month invoice keeps it `null`. `Invoice::course()`.

`InvoiceController::resolveCourseForSchool`: a blank `course_id` means the month; a course that is not on that school is **403**. The school must be in `User::getSchools()` or create and store also return **403**. Readers are **403**; admins and editors may create.

Preview lines come from `Tools::getInvoiceDetails(..., $courseId)`. `Planning::getPlanningBySchoolAndDate` filters `plannings.course_id` only when a course is set. On save, `InvoiceService::linkPlanningToInvoice` writes `company bill prefix + invoice id` onto **every** session in that window, including sessions that already had a number. The school screen hides **Invoice entire month** once any session is billed, so a mixed month cannot be restamped in one shot. **Invoice** on a course that is only partly billed still restamps every session of that course for the month. A Treasury create that posts a `course_id` does the same. `BillingController::setBill` overwrites the same way; the assign form is shown only when the month is fully unbilled and it does not send `course_id`.

From school billing, scope is a hidden `course_id`. The hint shows the course name or **Entire month**. Description defaults to the course name. `from_school_billing` redirects to `school.show` with the fragment `#billing`. That fragment does not select the tab. The tab is `?panel=billing` (or `?focus=billing`). The `#billing` anchor exists only when the billing panel is already the one rendered.

Outside school billing, create shows a **Scope** select (`invoice_scope`): empty = entire month, otherwise every course of the school (`$school->courses()`, name order, **including archived** — not `SchoolCourseOptions`). The select does not reload the preview. The preview follows the GET `course_id`; `store` links whatever `course_id` is posted. Re-open create with the intended query to change the lines.

### Invoice amounts

VAT on invoices is fixed: `Tools::VAT_MULTIPLIER` is **1.2** (`Tools::vatRateLabel()` → `20%`). This is not the expense `tax_amount` percent.

`invoices.amount` is the **session / on-demand TTC** on create and on edit: `Tools::amountTtcFromHt($ht)` = `round(HT × 1.2, 2)`. An optional off-course bonus is stored separately in `invoices.bonus_amount` (also TTC). Grand totals used by the PDF footer, the invoice list, bank matching, and the Summary KPIs are `Invoice::amountHt()` / `amountTtc()`, which add that bonus.

`InvoiceController::store` picks the HT first, then converts. It always calls `Tools::getInvoiceDetails` for the posted school, month, year, and course (blank course = whole month), even when the create screen showed an empty preview.

| Situation | HT that is stored (as TTC) | PDF lines |
|-----------|----------------------------|-----------|
| Planning rows exist in that window | `round(planning HT, 2)`. Posted `amount_ht`, `amount_ttc`, and legacy `amount` are ignored. | Planning rows. **P.U. HT** is the hourly rate, quantity is the hours. |
| No planning rows (on-demand, hors agenda) | `Tools::invoiceHtFromForm`. A **positive** `amount_ht` wins. Otherwise a positive `amount_ttc`, then a positive legacy `amount`, is TTC and becomes `round(TTC / 1.2, 2)`. | One type `T` line from `InvoiceService::buildOnDemandLines`: `[description, "20%", HT, 1, 1, "T"]`. **P.U. HT** and the line total are that HT, quantity **1.00**. |

`course_id` is still saved when one was posted.

An HT of **0**, an empty form, or a negative result is rejected (`amount_ht` error `invoice_amount_must_be_positive`). No invoice row is created. `invoiceHtFromForm(0, 120)` still yields 100, because a non-positive HT falls through to a positive TTC.

### Create is atomic

`store` runs the invoice insert, the PDF write, and `linkPlanningToInvoice` inside one `DB::transaction`. The file `invoices/{bill_prefix}{id}.pdf` is not part of that transaction. The flag `pdfWritten` is set immediately before `InvoiceService::saveToDisk`, so a partial write is included. If anything throws after that flag, and the file did not already exist, the catch deletes it. A file that was already on disk (an orphan from an older failure, for example) is left in place. The insert rolls back with the transaction, so a failed save does not leave a numbered invoice without a PDF and does not consume the number. The user sees `invoice_save_error` and stays on the form. A duplicate id fails the same way: the PDF that already belongs to that number is not deleted.

The footer (`InvoiceGenerator::drawInvoiceDetailsTable`) does not sum the lines. **Total HT** is `Invoice::amountHt()`, **Total TVA 20%** is `amountTtc() − amountHt()`, **Total TTC** is `amountTtc()`. Those two methods add the off-course bonus when `bonus_amount` is positive. `amountStoredAsHt()` compares `invoices.amount` only (bonus excluded) with the linked planning HT within 0.02, so a current on-demand row (no matching planning total) is read back as TTC.

Create form (`resources/views/invoice/create.blade.php`): text fields `amount_ht` and `amount_ttc`. Alpine converts live (`× 1.2` / `÷ 1.2`, two decimals). Hint: `invoice_amount_vat_hint`. `mergeInvoiceDecimalFields` strips spaces and NBSP and turns commas into dots before validation. When the GET loaded planning lines (`cmd=detailed` and sessions exist), both fields are **readonly** and prefilled from that HT. The preview total is HT × 1.2, plus the bonus TTC when a bonus amount is typed.

School billing **Invoice** / **Invoice entire month** pass `cmd=detailed`, so the preview matches what `store` will price. Treasury **Create invoice** (`invoice.create?school_id=`) does not pass `cmd`. The preview can be empty and the fields editable while sessions exist for the posted month. `store` then ignores the typed amounts and prices the planning. Change month, year, or scope and the lookup window changes with the posted values; the scope select still does not reload the preview. The same empty preview also hides the bonus fields (see [Off-course bonus](#off-course-bonus)).

Edit (`invoice/edit`): one field named `amount`, label **Amount excl. tax**, value `sessionAmountHt()` (sessions only, bonus excluded). Update treats that field as HT (the legacy create field `amount` is TTC). It stores TTC in `invoices.amount` and regenerates the PDF with `resolveLines`: linked planning, then `getInvoiceDetails`, then one on-demand line from the description and the new HT. Editing the HT of an agenda invoice changes the footer and leaves the line unit prices on the planning rates. Edit and delete are allowed only for the unpaid last invoice in the company series — see [Edit and delete lock](#edit-and-delete-lock).

Tests: `tests/Feature/OnDemandInvoiceAmountTest.php`, `tests/Unit/InvoiceAmountConversionTest.php`, `tests/Feature/InvoiceBonusLineTest.php`, `tests/Feature/InvoiceSeriesLockTest.php`.

### Off-course bonus

Optional priced line on the **same** invoice as the sessions. UI label: **Off-course bonus** (`invoice_bonus`). Default designation: **Bonus**.

| Rule | Detail |
|------|--------|
| When the form shows it | Create: GET loaded planning lines (`count($items) > 0`, so `cmd=detailed` and sessions exist). Edit: `Invoice::hasLinkedSessions()` (`planning.invoice_id` equals prefix + id). |
| On-demand invoices | Create form hides the fields. `store` ignores posted bonus fields when `getInvoiceDetails` returns no rows. |
| Storage | `bonus_label` (max 255) and `bonus_amount` (TTC). Empty or 0 amount stores both as `null`. A blank label becomes the default **Bonus**. |
| Amount | Same HT/TTC pair as the session fields. `Tools::invoiceOptionalHtFromForm`: a positive HT wins; otherwise a positive TTC is converted. Negative is rejected (`bonus_amount_ht`, `invoice_bonus_must_not_be_negative`). |
| PDF | Extra type `T` line after the sessions: `[label, "20%", HT, 1, 1, "T"]`. Quantity **1.00**. Comment still sits under the first course title, not under the bonus. |
| List | Under the description: label · bonus TTC. HT and TTC columns are the grand totals. |
| Home list | `User::getSchoolsAndBudget` sums `invoices.amount + COALESCE(bonus_amount, 0)`. It does **not** call `amountTtc()`, so a legacy HT `amount` is added as stored, then the bonus TTC. |

Treasury create without `cmd=detailed` hides the bonus fields even when sessions exist. `store` still prices the planning and **will** persist a bonus if those fields are posted. Re-open create from school billing (`cmd=detailed`) to see the fields.

On edit, clearing the bonus amount stores `null`. If the invoice no longer has linked sessions, the fields are hidden and `update` clears `bonus_label` / `bonus_amount`.

### Edit and delete lock

`Invoice::canAlterDocument()` is true only when `paid_at` is null **and** the invoice id equals `Invoice::latestIdForCompany` (highest `invoices.id` for that `company_id`, same order as `InvoiceService::calculateNextInvoiceId`). The lock is per company, not per school.

| Situation | Edit / delete | Flash / tooltip |
|-----------|---------------|-----------------|
| Last invoice, unpaid | Allowed | — |
| Last invoice, paid | Refused | `invoice_paid_locked` |
| Older invoice, paid or unpaid | Refused | `invoice_series_locked` (“Only the latest invoice in the numbering series…”) |

`edit`, `update`, and `destroy` redirect to the invoice list with that danger flash. The list greys the edit and delete icons and keeps the tooltip. Payment toggle and e-invoice submit are not part of this lock. The toggle is `POST /invoice/payed/{invoice_id}` (`invoice.payed`) only; GET is 405. Another company’s id is 404. Deleting the latest invoice frees that number: the next create reuses it, and the previous invoice becomes last.

Readers stay **403**. Another company's invoice stays **403**.

### Invoice comment

`invoices.comment` is nullable text, validated `nullable|string|max:2000`. A blank value is stored as `null`.

| Surface | Behavior |
|---------|----------|
| Create and edit | Textarea. Help text: shown on the invoice screen and on the PDF. Edit does not change `course_id`. Only the unpaid last invoice in the company series can be edited. Update regenerates the PDF. |
| Treasury list | Under the description (`.invoice-table__comment`, `white-space: pre-wrap`). |
| PDF | Once, in the **Désignation** column, immediately under the first type `T` line (course title). `InvoiceGenerator::drawDesignationComment`: Helvetica Bold **12 pt** (`setTitleFont`), `MultiCell` width **108**. A multi-course invoice does not repeat it under later titles. With no `T` line, it is drawn once after the last line. It is not under the payment terms. |
| CII | Extra `IncludedNote`, subject code **`AAI`**, after legal notes `PMT`, `PMD`, `AAB`. Whitespace-only comments are omitted. Not a priced line. |

### Document recovery

If the PDF later disappears, viewing the invoice regenerates it with `InvoiceService::ensurePdfOnDisk()`. The service uses linked planning rows first, then `Tools::getInvoiceDetails()` for the invoice month, school, and `course_id`, and finally one manual line from the description and HT amount.

## « Jump to unbilled sessions » button

- Searches backwards month by month for the latest period with at least one session without an invoice
- **Disabled** when no earlier unbilled month exists
- Model methods: `School::findPreviousUnbilledPeriod()`, `hasPreviousUnbilledPeriod()`

## Key files

| File | Role |
|------|------|
| `app/Http/Controllers/BillingNavController.php` | Monthly Invoice list |
| `app/Support/PlanningBillingSummary.php` | Per-school HT / TTC for that list |
| `app/Http/Controllers/BillingController.php` | Period navigation, setBill, jump unbilled |
| `app/Http/Controllers/InvoiceController.php` | HT/TTC amounts, scope, bonus, comment, download, series lock |
| `app/Models/Invoice.php` | `amountHt()` / `amountTtc()` including bonus; `canAlterDocument()` |
| `app/Http/Utility/Tools.php` | VAT 1.2, `invoiceHtFromForm`, `invoiceOptionalHtFromForm`, `getInvoiceDetails` |
| `app/Services/InvoiceService.php` | PDF, regeneration, bonus line, course-scoped planning link |
| `app/Classes/InvoiceGenerator.php` | Comment in the Désignation column |
| `app/Http/Controllers/SchoolController.php` | Billing data on `show` |
| `app/Models/School.php` | `getBillingPlanning()`, unbilled lookup |
| `app/Models/User.php` | `getUnbilledStatsBySchool()` for the list |
| `resources/css/bills.css` | Billing section styles |

## See also

- [V2 — navigation](v2-navigation-modules.md)
- [V2 — treasury & bank reconciliation](v2-treasury-bank-reconciliation.md)
- [Electronic invoicing](electronic-invoicing.md)
- [Training data model](training-data-model.md)
