# V2 - Treasury and bank reconciliation

**FR:** [v2-tresorerie-rapprochement-bancaire.md](../fr/v2-tresorerie-rapprochement-bancaire.md)

## Intent

The **Treasury** module groups global financial tracking in one place:

- issued and paid invoices;
- invoice creation from the current school context;
- bank accounts and statement imports;
- invoice, expense, and expense report reconciliation;
- expense reports and standalone expenses.

The bank flow is designed to connect real bank operations to VRP records without changing the billing preparation workflow on each school detail page.

## Main entry points

| Screen | Route | Controller / view |
|--------|-------|-------------------|
| Treasury summary | `/treasury` | `TreasuryController@index`, `resources/views/treasury/index.blade.php` |
| Invoice list | `/treasury/invoices` | `TreasuryController@invoices`, `resources/views/treasury/invoices.blade.php` |
| Bank accounts and imports | `/treasury/bank` | `BankController@index`, `resources/views/treasury/bank/index.blade.php` |
| Imported statement details | `/treasury/bank/imports/{import}` | `BankController@show`, `resources/views/treasury/bank/show.blade.php` |
| Expense report | `/treasury/reports/{expenseReport}` | `TreasuryController@showReport`, `resources/views/treasury/report.blade.php` |
| Expenses | `/treasury/expenses` | `TreasuryController@expenses`, `resources/views/treasury/expenses.blade.php` |
| Categories | `/treasury/categories` | `ExpenseCategoryController@index`, `resources/views/treasury/expense-categories.blade.php` |
| Create / edit expense | `/treasury/expenses/create`, `/treasury/expenses/{expense}/edit` | `TreasuryController`, `resources/views/treasury/expense-form.blade.php` |

Legacy `/treasury/reconciliation*` URLs redirect to the bank screens. `GET /treasury/expenses/categories` redirects to `/treasury/categories`.

## Expenses and expense reports

Outflows are company-scoped (`expenses.company_id`, `expense_reports.company_id`). There is no separate “create report” screen: the first expense that opts into a report creates that month’s row. One report per company, year, and month (`unique` on those three columns).

| Kind | Storage | Screen |
|------|---------|--------|
| Report line | `expenses.expense_report_id` set | `/treasury` `#expense-reports` |
| Standalone expense | `expense_report_id` null | `#standalone-expenses` |

The summary year is session `current_year`. The value `all` still uses the current calendar year for the closing card, the report list, and standalone expenses. `/treasury/expenses` shows the annual TTC total of expense reports (standalone lines excluded) in the year header next to the year filter. The category catalog is a tab of **Invoices**, not of Expenses — see [Expense categories](#expense-categories).

### Create and edit

UI buttons (create, edit, delete, validate, pay) render only when `User::getMode()` is `Edit`. `TreasuryController` does **not** check that mode. Any signed-in tenant user who can call the route can write. A record from another company is **403**.

`GET /treasury/expenses/create` (button **Create expense**) does not pass `standalone=1`, so **Include in expense report** starts checked. Uncheck it for a standalone line; the payment-date field is shown only then. **Create standalone expense** opens `?standalone=1` (checkbox unchecked). Editing a standalone expense keeps the checkbox unchecked. In both cases **Category** is the same field as on expense-report lines (company datalist, new names allowed). `?report_id=` prefills that report and returns **403** unless status is `draft`.

| Field | Constraint |
|-------|------------|
| `expense_date`, `label` | Required. Label max 255 |
| `amount` | Required numeric ≥ 0. This is the **incl-VAT** amount used in totals, the PDF, and bank matching |
| `tax_amount` | Optional numeric **0–100**. It is a **VAT percent**, not a currency amount (label “Tax %”). Empty is stored as **20**. Ex-VAT = `amount / (1 + percent/100)`, unless VAT is not recoverable |
| `vat_non_recoverable` | Optional checkbox. When set, `Expense::amountHt()` returns the TTC amount (the report treats excl. VAT as equal to incl. VAT). A stored rate of 0 does the same |
| `payment_date` | Standalone only. Forced to `null` when the line is on a report |
| `vendor`, `category`, `payment_method` | Optional, max 255. Vendor datalist is distinct values already used by the company. `expenses.category` stores the name. The expense-form datalist is **debit** catalog names plus names already used on expenses; credit categories are omitted. A new name is saved by `ExpenseCategory::rememberForCompany` as a debit row (`is_credit` false), with no folder |
| `notes` | Validated and fillable, but the form has **no notes input** |
| Report link | Checkbox `include_in_expense_report` **or** a posted `expense_report_id`. The month comes from `expense_date` via `firstOrCreate` on `(company_id, year, month)`, except a non-recurring post that sends `expense_report_id` (that id is used as-is) |

**Recurring** (`is_recurring`, frequency `monthly` or `yearly`, `recurring_until` on or after `expense_date`): `store` inserts one row per period from the start date through `recurring_until` inclusive (`addMonthNoOverflow` / `addYearNoOverflow`). Each row resolves its own month’s report when the checkbox is on. `update` rewrites **that row only** and does not generate the rest of the series.

Lines that belong to a report can be edited or deleted while the report is `draft` or `validated`. A `paid` report returns **403** (`ensureExpenseIsEditable`). Standalone lines stay editable. Saving an edit, or deleting a line, on a `validated` report sets that report back to `draft` and clears `submitted_at` (`reopenValidatedReport`). If the edit also attaches the line to another validated report, that report is reopened too. The edit form still posts a hidden `expense_report_id`, and the server treats any filled id as attachment, so unchecking **Include in expense report** does **not** detach the line.

`store` does **not** require the target report to be `draft`. `firstOrCreate` will attach a new line to a validated or paid report for that month. The `?report_id=` create path is the one that checks draft.

### Report status

`expense_reports.status` defaults to `draft`. Values in use: `draft`, `validated`, `paid`. There is no `submitted` status. The closing card label **Submitted** is the **draft** total. `submitted_at` is a date filled when the report is validated.

| Action | From | To | Effect |
|--------|------|-----|--------|
| Validate | `draft` | `validated` | Sets `submitted_at` if empty |
| Cancel validation | `validated` | `draft` | Clears `submitted_at` |
| Mark paid | `validated` | `paid` | Requires `payment_date`; sets `reimbursed_at`; fills `submitted_at` if empty |
| Cancel payment | `paid` | `validated` | Clears `reimbursed_at` |

Validate on a paid report is **403**. Pay when status is neither `validated` nor `paid` is **403**. The beneficiary printed on the report screen and the PDF is the **signed-in user’s name**, not a stored field. PDF route: `GET /treasury/reports/{expenseReport}/pdf`, filename `note-de-frais-{YYYY}-{MM}.pdf`.

### Closing card

`#treasury-balance` is not `BankBalanceService`:

- opening amount from `companies.billing_bank_account_id` when that account exists (**active is not checked**), otherwise the year’s `TreasuryBalance` (created at 0 on 1 January if missing);
- plus `Invoice::amountTtc()` for invoices with `paid_at` set and `bill_date` in that year (sessions TTC plus any off-course bonus; a legacy HT `amount` is normalized first);
- minus draft, validated, and paid report totals (every status);
- minus every standalone `amount` for the year, whether or not `payment_date` is set.

`InvoiceDashboardService` and `BankBalanceService` still prefer the **active** billing account. Do not read this card as that bank balance.

## Expense categories

Categories are company-scoped (`expense_categories.company_id`). The screen is a tab of **Invoices** (`treasury-module-tabs`: Invoices, Summary, Categories), route `GET /treasury/categories`. The sidebar **Invoices** item stays active there.

Create, edit, delete, and sort buttons render only in `Edit` mode. The controller does not check that mode. A category or folder from another company is **403**.

| Kind | Storage | Where it is offered |
|------|---------|---------------------|
| Debit (default) | `is_credit` false | Expense-form datalist, and debit statement lines |
| Credit | `is_credit` true | Credit statement lines only. Not on the expense form |

Names are unique per company, compared case-insensitively (max 255). Folders (`expense_category_folders`) are optional and unique the same way. One folder may hold both kinds. Sort moves a category among siblings that share its folder **and** its kind. Deleting a folder clears `folder_id` on its categories and appends them to the unfiled list. It does not delete the categories. Deleting a category that already has bank matches is refused. The danger flash is “This category cannot be deleted because it is used in a bank match.” The row stays. Renaming updates `expenses.category` for that company from the old name to the new one.

The page has two client-side views (Alpine, not stored): **List** and **Yearly**.

Amounts come only from bank matches whose target is the category (`ExpenseCategoryLedger`). Filling **Category** on an expense does not change these totals. The year is session `current_year`. The value `all` drops the year filter, so every statement `operation_date` is included. Each movement is `matched_amount` (TTC), dated by that operation date, labeled with the statement line. The list shows TTC only. Expanding a row lists date, statement label, source **Bank match**, and TTC. Matches whose category name is no longer in the catalog, and a blank name, stay under unfiled **debit**.

The year matrix lists debit categories, then credit categories, then one **Invoices** row. That row is every company invoice with a `bill_date` in the same year, summed with `Invoice::amountTtc()` by month. It is not a catalog category, and it is not limited to paid invoices. The toolbar repeats the three footer totals:

| Row | Formula |
|-----|---------|
| Debit | Sum of debit-category months |
| Credit | Sum of credit-category months **plus** the Invoices row |
| Treasury | Credit − debit |

A positive treasury total is styled positive; a negative one is styled negative. Credit categories show a green credit badge. Debit categories show no kind badge.

## Invoice amounts and PDF files

Invoices store session / on-demand `amount` as **TTC** on current create and edit. An optional off-course bonus lives in `bonus_amount` (TTC). The create form prices the PDF line in **HT**; rules, the bonus line, the series lock, and the `cmd=detailed` pitfall are in [Invoice amounts](v2-billing-per-school.md#invoice-amounts). `Invoice::amountHt()` and `Invoice::amountTtc()` add that bonus and normalize bank matching, including older planning invoices whose stored amount may equal the HT planning total. The PDF footer uses those two methods (Total HT, TVA 20%, Total TTC) and does not sum the designation lines. Bank matching compares the credit to `amountTtc()`, so a bonus raises the amount that must fit the remainder.

The invoice list shows grand HT / TTC. Edit and delete stay available only for the unpaid last invoice of the company (`latestIdForCompany`). Older rows keep greyed icons.

The invoice PDF action (`GET /invoice/{invoice}`) is resilient to missing files: `InvoiceController@show` calls `InvoiceService::ensurePdfOnDisk()` before returning `Storage::download()`. If the expected file (`invoices/{company bill prefix}{invoice id}.pdf`) is absent, the service rebuilds it from the database:

1. linked planning rows already attached to the invoice number;
2. planning details for the invoice `bill_date` month, school, and optional `invoices.course_id`;
3. a fallback manual line using the invoice description and HT amount.

The invoice list prints `invoices.comment` under the description. Scope rules, the PDF **Désignation** comment, and the CII note are in [Billing per school](v2-billing-per-school.md#invoice-scope-one-course-or-the-whole-month).

## Bank import workflow

1. Create a bank on `/treasury/bank`.
2. Add an account from the **+** card modal on that bank. Account number is required (max 64). Label, opening date, opening amount, RIB, and IBAN are optional.
3. Optionally mark one account as the company's **billing bank account** from the account card.
4. Import a statement from that same account card (`.xlsx`, max 10 MB). A successful import opens the statement screen.
5. Review the parsed lines. Delete an import from the history table on `/treasury/bank`. The statement screen has no delete button. `DELETE /treasury/bank/imports/{import}` is what the history button calls.
6. Match each line that is not fully reconciled.

### Import constraints

| Constraint | Detail |
|------------|--------|
| File type | `.xlsx` only (`statement_file`, max 10 MB) |
| Parser | `App\Services\BankStatement\CaBankStatementParser` |
| Expected columns | Date, label, debit in euros, credit in euros |
| Scope | Every bank, account, import, line, and reconciliation is scoped by `company_id` |

The parser stores a `BankStatementImport` and one `BankStatementLine` per operation. Credit amounts are positive; debit amounts are negative.

## Matching rules

`App\Services\BankStatement\BankReconciliationService` creates polymorphic `BankReconciliation` rows.

| Bank line | Match target | Rules |
|-----------|--------------|-------|
| Credit | One invoice | Invoice must belong to the same company, not already have a bank reconciliation, and match the bank credit using `Invoice::amountTtc()` (sessions plus off-course bonus) |
| Credit | Invoice group | At least two invoices, same school, total TTC within EUR 0.02 of the bank line |
| Debit | Standalone expense | Expense must belong to the same company, have `expense_report_id` null, and not already have a bank reconciliation. Lines on a note de frais are omitted: they were paid on the personal account |
| Debit | Expense report | Suggested reports belong to the same company, are not already reconciled, and have status `validated` or `paid`. The match target is the **reimbursement** of the note. The UI shows only the report mention and its month, never the individual expenses |
| Debit or credit | Category of the same kind | Catalog filtered by `is_credit` matching the line (`expenseCategoryCandidates`). Folder titles are optgroup labels. The option text is the category name only. `matched_amount` is the line's absolute amount, not the remainder. No side effect on expenses, invoices, or reports. A kind mismatch is rejected |

Auto-suggestions prefer amount matches within **EUR 0.02** of the **amount still to match** and dates within **45 days**. For invoice credits, the compared amount is TTC, even when a legacy row needs HT/TTC normalization. If no strict suggestion exists, the screen can still show unmatched invoices whose TTC fits the remainder, so operators should verify amount, date, and label before confirming a match.

Invoice suggestions are also limited to `bill_date` from **1 December of the previous calendar year** through **31 December of the current calendar year** (`now()->year`, not the session year). A credit line offers invoices, invoice groups, and credit categories. A debit line offers standalone expenses, expense reports, and debit categories.

A bank line is fully reconciled when the sum of its `matched_amount` values is within **EUR 0.02** of the absolute line amount (`BankStatementLine::isReconciled()`). While the remainder is greater than EUR 0.02, the screen shows **Partial match** and the **amount still to match**. Only invoice matches store each invoice's TTC and must fit that remainder. An expense, an expense report, or a category stores the line's full absolute amount and does not check the remainder. Do not category-match a line that already has a partial invoice match: the category row adds the whole line amount on top of the invoices already linked.

Each line that is not fully reconciled keeps its own dropdown. In Edit mode, when at least one such line is on screen, a checkbox column and one **Match** button post `line_ids[]` and `match_refs[{line id}]` to `POST /treasury/bank/imports/{import}/match` (`BankController@matchMany`). Choosing a dropdown value checks that line. Lines with an empty choice are skipped. Each selected line is applied on its own: an earlier success is kept if a later line fails. All selected lines matched → bulk success (a single line uses the usual match flash, including the remainder text). Some skipped → flash with matched and skipped counts. None matched → error flash.

## Side effects

Matching is not just a link operation:

- matching an invoice sets `Invoice::paid_at` to the bank operation date if it was empty;
- matching a standalone expense sets `Expense::payment_date` to the bank operation date if it was empty;
- matching an expense report sets `status = paid`, `reimbursed_at` to the bank operation date, and fills `submitted_at` if needed;
- matching a category only writes the `BankReconciliation` row.

Unmatching deletes the reconciliation rows for the statement line. It does **not** automatically revert `paid_at`, `payment_date`, or expense report status fields.

## Treasury balances and KPIs

`InvoiceDashboardService` builds monthly invoice KPIs for the summary screen (`/treasury`). Session `current_year` = `all` uses the current calendar year.

KPI cards on the first row: issued, collected, **invoices to collect**, planned. Amounts use `Invoice::amountTtc()` and `amountHt()` (bonus included).

| KPI | Rule |
|-----|------|
| Issued | `bill_date` in the year |
| Collected | `paid_at` in the year (an invoice issued last year and paid this year counts here, not in issued) |
| To collect | Issued **this year** and `paid_at` still empty. Hint: “Issued this year, not yet paid”. This is **not** issued minus collected: last year’s unpaid invoices are omitted, and last year’s invoices paid this year inflate collected without reducing issued |
| Planned | Unbilled planning HT, projected TTC (`× 1.2`) for the chart |

The monthly table lists issued, collected, hours, real hourly rate, planned, and bank balance. It does not repeat the “to collect” column.

The closing card formula (draft reports labeled **Submitted**, billing account used even when inactive, paid invoices via `amountTtc()`) is under [Expenses and expense reports](#closing-card).

`BankBalanceService` uses the active billing bank account when one is configured. Otherwise it falls back to the yearly `TreasuryBalance` opening amount and deduplicated company statement lines.

Statement-line deduplication uses account, operation date, label, debit, and credit. The row index is not part of the balance deduplication key.

## Operational checklist

- Configure bank account opening date and opening amount before relying on balance KPIs.
- Select the billing bank account when only one account should drive invoice dashboard bank balances.
- Use grouped invoice matching when a client pays several invoices at once. If not every invoice is identified yet, match the ones that fit and leave the remainder still to match.
- Treat unmatch as a link removal only; adjust payment fields manually if the previous match marked a record paid incorrectly.
- Uncheck **Include in expense report** when the charge should stay off the monthly note. The create button starts with that box checked.
- Treat `tax_amount` as a VAT percent (default 20), and `amount` as incl-VAT.
- Check **VAT not recoverable** when the tax cannot be deducted. The note then prints HT equal to TTC.
- Point a statement line at a category when it is not an invoice, a standalone expense, or a note reimbursement. Debit lines only offer debit categories; credit lines only offer credit categories.
- Read category totals from bank matches. Filling **Category** on an expense does not move those totals.

## Troubleshooting

| Symptom | Check |
|---------|-------|
| Import rejected | File is `.xlsx`, has recognizable Date / label / debit / credit columns, and contains operation rows |
| Bank import not visible | The import and selected bank account belong to the authenticated user's company |
| Line remains unreconciled | Sum of matched amounts differs from the absolute bank amount by more than EUR 0.02. An **amount still to match** means a partial match: continue with the missing invoices. |
| Invoice absent from suggestions | It may already have a bank reconciliation, belong to another company, belong to a different client than invoices already matched, or exceed the amount still to match. Matching uses `amountTtc()`, which includes an off-course bonus |
| Edit or delete greyed on an unpaid invoice | Only the latest id in the company series can be altered. Older unpaid invoices show `invoice_series_locked` |
| “To collect” differs from issued minus collected | The card is unpaid invoices **issued this year**. Collected includes payments of earlier years |
| Expense report absent from suggestions | Suggestions only include reports that are `validated` or `paid` and not already reconciled |
| Individual expenses of a note appear as match candidates | They should not. Debit matching lists standalone expenses (`expense_report_id` null) and the report reimbursement (mention + month), not the lines paid on the personal account |
| New expense landed on a validated note | `store` uses `firstOrCreate` for that month and does not require `draft`. The line can still be edited until the note is `paid`. Saving that edit reopens the note to `draft` |
| Edit or delete of a validated note returned 403 | That block applies only when the note is `paid`. Draft and validated notes stay editable. A save or a delete on a validated note reopens it to `draft` and clears `submitted_at` |
| Unchecking “include in report” kept the line on the note | Edit posts a hidden `expense_report_id`; a filled id still attaches the line |
| Category total stays at zero after categorizing an expense | Totals count bank matches to that category (`ExpenseCategoryLedger`), not `expenses.category` |
| Credit category missing on a debit line, or the reverse | The dropdown keeps only categories whose `is_credit` matches the line |
| Delete category shows a danger flash and the row stays | The category already has bank reconciliations |
| No delete button on the statement screen | Delete the import from the history table on `/treasury/bank` |
| “Submitted” total looks like a fourth status | That row is `status = draft` |

## Key files

| File | Role |
|------|------|
| `routes/web.php` | Treasury, bank import, match, and legacy redirect routes |
| `app/Http/Controllers/BankController.php` | Bank/account CRUD, statement import, filtering, single and bulk match, unmatch |
| `app/Http/Controllers/ExpenseCategoryController.php` | Category and folder CRUD, list totals, year matrix |
| `app/Services/ExpenseCategoryLedger.php` | Bank-match movements; invoices folded into the credit total; treasury = credit − debit |
| `app/Models/ExpenseCategory.php` | Debit/credit kind, folder grouping for the match dropdown |
| `app/Services/BankStatement/CaBankStatementParser.php` | XLSX statement parsing |
| `app/Services/BankStatement/BankReconciliationService.php` | Candidate lookup, matching rules, side effects |
| `app/Services/InvoiceService.php` | Invoice PDF path resolution, regeneration, and planning/manual line reconstruction |
| `app/Services/BankBalanceService.php` | Balance resolution and statement-line deduplication |
| `app/Services/InvoiceDashboardService.php` | Monthly invoice, outstanding, planned work, and bank KPI data |
| `app/Models/Invoice.php` | Grand totals with bonus; last-id series lock |
| `app/Http/Controllers/TreasuryController.php` | Summary, expenses, report status, report PDF |
| `app/Models/Expense.php`, `app/Models/ExpenseReport.php` | Standalone lines and monthly notes |
| `app/Models/BankReconciliation.php` | Polymorphic link to invoices, expenses, expense reports, and categories |
| `resources/views/components/treasury-module-tabs.blade.php` | Treasury tab navigation |

## See also

- [V2 - navigation and modules](v2-navigation-modules.md)
- [V2 - billing per school](v2-billing-per-school.md)
- [Electronic invoicing](electronic-invoicing.md)
