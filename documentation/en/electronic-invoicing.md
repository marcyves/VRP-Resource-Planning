# Electronic invoicing (operational)

**FR:** [facturation-electronique.md](../fr/facturation-electronique.md)

> **Not in production.** SuperPDP is a POC. Go-live preparation is underway; do **not** set `E_INVOICE_ALLOW_PRODUCTION=true` or point tenants on vrp.xdm-consulting.fr at the live PA until Marc explicitly says so.

Operational guide for the **implemented** PA-agnostic layer and SuperPDP POC. Strategy, phases, and regulatory context live in the [roadmap](roadmap-electronic-invoicing.md).

## Intent

VRP prepares invoices (planning, PDF, legal identifiers) and can **submit structured e-invoices** to a certified Plateforme agréée (PA). Domain code talks only to `ElectronicInvoicePlatform`; SuperPDP is the first adapter.

## Architecture (as coded)

```text
Treasury → Invoices
  POST /invoice/{invoice}/submit-electronic
    → ElectronicInvoiceService::submit()
        → ElectronicInvoiceValidator
        → SuperPdpPlatform::submitOutbound()
            → ElectronicInvoiceCiiBuilder (CII EN 16931 XML)
            → SuperPdpClient::convertInvoice(cii → factur-x)
            → SuperPdpClient::sendInvoicePdf(...)   # Factur-X PDF from convert, not the TCPDF file
        → invoice status = transmitted + pdp_reference

POST /webhooks/e-invoice/superpdp  (CSRF excluded)
  → verifyWebhook (HMAC) → parseWebhook → applyEvent
```

| Piece | Path |
|-------|------|
| Contract | `app/Contracts/ElectronicInvoicePlatform.php` |
| Binding | `app/Providers/ElectronicInvoicingServiceProvider.php` |
| Orchestration | `app/Services/ElectronicInvoicing/ElectronicInvoiceService.php` |
| Validator | `app/Services/ElectronicInvoicing/ElectronicInvoiceValidator.php` |
| CII builder | `app/Services/ElectronicInvoicing/ElectronicInvoiceCiiBuilder.php` |
| Null driver | `app/Platforms/NullElectronicInvoicePlatform.php` |
| SuperPDP | `app/Platforms/SuperPdp/` |
| Config | `config/electronic-invoicing.php` |
| UI submit | `resources/views/components/table-invoices.blade.php` |

Drivers: `null` (default when `E_INVOICE_PLATFORM` is unset/other) or `superpdp`. B2Brouter is **not** implemented yet. The coded contract is submit + webhook only (`isConfigured`, `submitOutbound`, `parseWebhook`, `verifyWebhook`) — no company registration or inbound fetch yet.

**Production lock:** `E_INVOICE_ALLOW_PRODUCTION` defaults to `false`. `SUPERPDP_ENV` defaults to `sandbox`. If `SUPERPDP_ENV=production` without the allow flag, `isConfigured()` is false (submit button hidden; `superpdp:send-test` refused). `superpdp:test` may still check OAuth and prints a warning.

**Per-tenant switch:** `companies.electronic_invoicing_enabled` defaults **false**. The **e** button (Treasury and school show) requires the process platform **and** this flag. Go-live runbook: [electronic-invoicing-go-live.md](electronic-invoicing-go-live.md).

## Configuration

```env
# Leave unset on production tenants
# E_INVOICE_PLATFORM=superpdp
E_INVOICE_ALLOW_PRODUCTION=false
SUPERPDP_ENV=sandbox
SUPERPDP_BASE_URL=https://api.superpdp.tech

# production credentials (unused while the lock is off)
SUPERPDP_CLIENT_ID=
SUPERPDP_CLIENT_SECRET=

# sandbox credentials (used when SUPERPDP_ENV=sandbox)
SUPERPDP_SANDBOX_CLIENT_ID=
SUPERPDP_SANDBOX_CLIENT_SECRET=

# optional: skip OAuth and use a bearer token
# SUPERPDP_ACCESS_TOKEN=

# required for status callbacks unless stored in super-admin → Electronic invoicing
# SUPERPDP_WEBHOOK_SECRET=
```

Auth flow: `client_credentials` against `POST /oauth2/token`, token cached (`superpdp.access_token.{env}.{md5(client_id)}`, TTL = `expires_in − 60s`). Sandbox vs production credentials are selected by `SuperPdpConfig::activeCredentials()`.

Check connectivity:

```bash
php artisan superpdp:test
```

Optional helpers:

| Command | Role |
|---------|------|
| `php artisan superpdp:send-test` | Send SuperPDP-generated sandbox invoice |
| `php artisan superpdp:send-test --invoice={id}` | Submit a ready VRP invoice |
| `php artisan superpdp:setup-tricatel` | Seed sandbox buyer school (Tricatel / PEPPOL address) |
| `php artisan superpdp:go-live-check` | Print go-live checklist (no secrets) |

## Submit workflow

1. Create an invoice → status set to **`ready`** (`InvoiceController::store`).
2. Ensure PDF exists on disk (`invoices/{bill_prefix}{id}.pdf`). Missing PDF blocks submit.
3. The **e** button (Edit mode only) appears on **Treasury → Invoices** and **school show** (`school/show`) when the platform is configured **and** the company opt-in is on, the invoice is **unpaid**, and status is **`ready`**. Hidden for draft, paid, `transmitted`, `accepted`, or `rejected`.
4. `POST invoice.submitElectronic` validates then submits. No automatic `draft` → `ready` promotion.
5. On success: status **`transmitted`**, `pdp_reference` set, `rejection_reason` cleared.

### Validation rules (blocking)

| Rule | Source |
|------|--------|
| Status must be `ready` | `invoices.electronic_invoice_status` |
| Invoice not paid | `paid_at` null |
| Invoice date present | `bill_date` |
| Amount > 0 | `amount` |
| Issuer SIREN (9 digits) or SIRET (14 digits) + full address | `companies` |
| Client SIREN or SIRET (same formats) + full address | `schools` |
| PDF present in storage | `Storage::exists(...)` |

Paid tracking (`paid_at`) stays independent of e-invoice status.

### Payload note

Outbound uses **CII XML → Factur-X** via SuperPDP convert API. The TCPDF PDF stays for VRP display; it is **not** the structured payload sent as the e-invoice.

Line amounts come from `InvoiceService::resolveLines()` (type `T` rows): linked planning first, otherwise `Tools::getInvoiceDetails()` for the invoice month, school, and optional `invoices.course_id`. An off-course bonus is appended as its own type `T` line (quantity 1, unit HT) and is included in the CII line totals and grand total. If none qualify, the builder falls back to `invoice.amount / 1.2` as a single C62 line and does **not** add `bonus_amount`. VAT in the CII builder is currently fixed at **20%**. Due date in CII is **issue date + 1 day**.

A non-empty `invoices.comment` is an extra `IncludedNote` with subject code **`AAI`**, after the fixed French notes `PMT`, `PMD`, and `AAB`. It is not a priced line. PDF placement is in [Billing per school — invoice comment](v2-billing-per-school.md#invoice-comment).

Sandbox without a school `electronic_address` can inject default routing (`SUPERPDP_SANDBOX_BUYER_*`). If the school has `electronic_address`, that value is used instead (`CiiTradeParty::fromSchool`).

## Webhooks

| Item | Value |
|------|-------|
| Route | `POST /webhooks/e-invoice/{platform}` — only `superpdp` accepted (other platforms → 404) |
| CSRF | Excluded in `VerifyCsrfToken` (`webhooks/e-invoice/*`) |
| Auth | HMAC-SHA256 of raw body; headers `X-SuperPDP-Signature` or `X-Webhook-Signature`. Secret: **super-admin → Electronic invoicing** first (encrypted), then optional `SUPERPDP_WEBHOOK_SECRET` |
| Success | HTTP 204 |

Status mapping (substring match on payload `status` / `status_code`):

| Payload hint | `PlatformEventType` | Invoice update |
|--------------|---------------------|----------------|
| reject / refus | `outbound.rejected` | `rejected` + reason |
| accept / valid | `outbound.accepted` | `accepted` |
| other | `outbound.submitted` | `transmitted` |

Invoice lookup: `pdp_reference` first, then numeric part of `external_id` as VRP invoice id. Inbound reception (`inbound.received`) is parsed as a type but **not** persisted yet.

## Constraints and pitfalls

- Without `E_INVOICE_PLATFORM=superpdp` and valid **sandbox** credentials, the UI submit button stays hidden (`isConfigured()` → false). The status column stays visible.
- `SUPERPDP_ENV=production` without `E_INVOICE_ALLOW_PRODUCTION=true` also hides submit and blocks `superpdp:send-test`.
- Missing SIREN/address or PDF yields a flash danger + warning list of validation messages.
- Webhooks without an HMAC secret (UI-stored or `SUPERPDP_WEBHOOK_SECRET`) always return **401**. Unmatched invoices return **204** (logged). Unexpected errors return **500**.
- VAT in the CII builder is currently fixed at **20%** (independent of company/course rates).
- Supplier invoice reception UI is not built yet.
- The PA needs **both** the process lock and the per-company opt-in. Enabling production env without opt-in still emits for nobody.
- Logs: `storage/logs/e-invoice.log`. Optional `E_INVOICE_ALERT_EMAIL`.
- Production cut-over: [electronic-invoicing-go-live.md](electronic-invoicing-go-live.md).

## See also

- [Roadmap — electronic invoicing](roadmap-electronic-invoicing.md)
- [V2 — treasury & bank reconciliation](v2-treasury-bank-reconciliation.md)
- [V2 — billing per school](v2-billing-per-school.md)
- [Configuration](configuration.md)
