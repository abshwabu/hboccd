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

## Services, Contracts & DTOs

- `WalkInParty` DTO (`App\Modules\Parties\DTOs\WalkInParty`) — counter walk-in value object (`id_number` required, `name` optional; `hasCredit()` and `hasBalance()` always `false`).
- `CustomerTermsDTO` — effective-dated `creditLimit`, `termsDays`, `priceTierId`, and `tierCode`.
- `CustomerAccountServiceContract` / `CustomerAccountService`:
  - `activateAccount(...)` — manager activates a `pending` customer and sets initial limit, terms, and tier.
  - `proposeTermChange(...)` / `approveTermChange(...)` / `rejectTermChange(...)` — effective-dated limit/tier change workflow enforcing SoD Rule 10 (proposer cannot approve).
  - `effectiveTerms($customer, $date)` — returns the approved terms effective on `$date`.

## Filament Screens

- `CustomerResource` (Sales group) with 5 tabs (`Profile`, `Credit`, `Collectors`, `Vehicles`, `Documents`), `Activate Account` action, and `TermChangesRelationManager`.
- `phone` and `id_number` fields/columns are gated by the `parties.customers.view_pii` permission.
- Trade licence and ID copies use the shared private-disk `AttachmentUpload` component and `Core\Contracts\AttachmentServiceContract`.

## Permissions

- `parties.customers.{view,create,edit,approve,export,view_pii}`
- `parties.suppliers.{view,create,edit,export}`

## Cross-Module Communication

Other modules interact with `Parties` only through `Contracts/`, `DTOs/`, and `Events/`.
