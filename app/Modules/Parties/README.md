# Parties Module (Module 03 — Parties & Import Framework)

## Responsibility

Owns customers, authorised collectors, customer vehicles, effective-dated credit/tier changes, walk-in counter party value object (`WalkInParty`), and (in subsequent tasks) suppliers, banks, routes, reason codes, and the reusable Excel import framework.

## Tables

| Table | Purpose |
| --- | --- |
| `customers` | Branch-scoped (`BelongsToBranch`, `Archivable`, `Auditable`) account and other-party customers; walk-ins are never persisted here (CUS-09) |
| `customer_vehicles` | Registered vehicle plates linked to a customer |
| `authorised_collectors` | Authorised collection personnel (`name`, `id_number`, `phone`, `is_active`) per customer |
| `customer_term_changes` | Effective-dated, audited credit limit (`DECIMAL(18,2)`), payment terms, and price tier changes subject to SoD Rule 10 |
| `suppliers` | Supplier master (`bottler`, `plant`, `other`), seeded with East Africa Bottling S.C. |
| `supplier_plants` | Supply/bottling plants belonging to a supplier |
| `banks` | Partner banks (seeded with Commercial Bank of Oromia and Awash Bank) |
| `bank_accounts` | Branch-scoped (`BelongsToBranch`) company and collection bank accounts |
| `routes` | Branch-scoped (`BelongsToBranch`) sales & delivery routes |
| `outlets` | Branch-scoped (`BelongsToBranch`) outlets on a route (optionally linked to a customer) |
| `reason_codes` | Standardised reason codes for `stock_count` (`A`–`G`), `short_pick` (`S`, `D`, `L`, `O`), `adjustment`, and `loss` |

## Services, Contracts & DTOs

- `WalkInParty` DTO (`App\Modules\Parties\DTOs\WalkInParty`) — counter walk-in value object (`id_number` required, `name` optional; `hasCredit()` and `hasBalance()` always `false`).
- `CustomerTermsDTO` — effective-dated `creditLimit`, `termsDays`, `priceTierId`, and `tierCode`.
- `CustomerAccountServiceContract` / `CustomerAccountService`:
  - `activateAccount(...)` — manager activates a `pending` customer (must differ from `created_by` proposer) and sets initial limit, terms, and tier.
  - `proposeTermChange(...)` / `approveTermChange(...)` / `rejectTermChange(...)` — effective-dated limit/tier change workflow enforcing SoD Rule 10 (proposer cannot approve).
  - `effectiveTerms($customer, $date)` — returns the approved terms effective on `$date`.
  - `canBeInvoiced($customer)` / `assertCanBeInvoiced($customer)` — contract exposed for Module 09 (`Sales`) blocking invoices to `pending`, `blocked`, or `closed` customers.
  - `activeCollectors($customer)` — returns only active authorised collectors (`is_active = true`).

## Events & Settings Keys

- Mutations on customers, collectors, vehicles, term changes, suppliers, banks, routes, and reason codes are audited via `Auditable` and SoD actions recorded in `document_actions` (`SodActions::CREDIT_LIMIT_PROPOSE/APPROVE`, `SodActions::PRICE_CHANGE_PROPOSE/APPROVE`).
- No module-specific settings keys yet (consumes Core branch context and access permissions).

## Filament Screens & Seeders

- `CustomerResource` (Sales group) with 5 tabs (`Profile`, `Credit`, `Collectors`, `Vehicles`, `Documents`), `Activate Account` action, and `TermChangesRelationManager`.
- `SupplierResource` (Purchasing group) with `plants` repeater.
- `BankResource` (Finance group) with branch-scoped `accounts` repeater.
- `RouteResource` (Sales group) with branch-scoped `outlets` repeater.
- `ReasonCodeResource` (Administration group) maintenance screen with type filter.
- `PartiesReferenceSeeder` idempotently seeds East Africa Bottling S.C. + plants, Commercial Bank of Oromia & Awash Bank, and all required stock-count, short-pick, adjustment, and loss reason codes.
- `phone` and `id_number` fields/columns are gated by the `parties.customers.view_pii` permission.
- Trade licence and ID copies use the shared private-disk `AttachmentUpload` component and `Core\Contracts\AttachmentServiceContract`.

## Permissions

- `parties.customers.{view,create,edit,approve,export,view_pii}`
- `parties.suppliers.{view,create,edit,export}`
- `parties.banks.{view,create,edit,export}`
- `parties.routes.{view,create,edit,export}`
- `parties.reason_codes.{view,create,edit,export}`

## Cross-Module Communication

Other modules interact with `Parties` only through `Contracts/`, `DTOs/`, and `Events/`.
