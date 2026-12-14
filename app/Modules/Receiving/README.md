# Receiving Module (Module 06 — Gate and Receiving)

## Responsibility

Owns reusable operational checklists, gate logs, blind-count goods receipt notes (GRN), quality/returnables receiving checks, sign-offs, stock posting, automatic claim creation, and putaway (`REC-01` to `REC-12`, `PUR-05` handling).

## Tables

| Table | Purpose |
| --- | --- |
| `checklist_templates` | Company-wide reusable checklist templates (`code`, `name`, `items` JSON with `key`, `label`, `mandatory`) |
| `checklist_runs` | Branch-scoped (`BelongsToBranch`, `Auditable`) morph-linked checklist completions (`template_id`, `subject_type`, `subject_id`, `answers`, `is_complete`, `completed_by`, `completed_at`) |
| `gate_logs` | Branch-scoped (`BelongsToBranch`, `Auditable`) truck arrival & security gate log (`gate_log_no`, `arrived_at`, `truck_plate`, `driver_name`, `driver_id_number`, `load_number`, `seal_number`, `documents_received` JSON, `po_id`, `status`, `security_user_id`, `client_uuid`) |
| `goods_receipts` | Branch-scoped (`BelongsToBranch`, `Auditable`, `PostableDocument`) blind-count GRN header (`grn_no`, `po_id`, `gate_log_id`, `received_at`, `status`, `storekeeper_id`, `supervisor_id`, `is_unordered`, `deviation_id`, `requires_supervisor_signoff`, returnables JSON) |
| `goods_receipt_lines` | GRN SKU lines (`ordered_qty`, `delivery_note_qty`, `counted_qty`, `damaged_qty`, `accepted_qty`, `production_date`, `expiry_date`, `batch_code`, `location_id`, `quality_issue`, `decision`, `shelf_life_flagged`, `remaining_shelf_life_days`) |
| `document_signoffs` | Branch-scoped (`BelongsToBranch`, `Auditable`) morph sign-offs (`driver`, `storekeeper`, `supervisor`, `gate_officer`; `confirmation_pin`, `password_reentry`, `driver_ack`) |
| `putaway_tasks` | Branch-scoped (`BelongsToBranch`, `Auditable`, `Printable`) putaway assignments (`from_location_id`, `suggested_location_id`, `confirmed_location_id`, `override_reason`, `pallet_label_data` JSON with QR payload) |

## Seeded Templates (`ChecklistTemplateSeeder`)

- `gate_pre_offload` — **Gate Pre-Offload Checklist** (`seals_intact`, `documents_match`, `vehicle_clean`, `ppe_worn`, `forklift_operator_licensed`, `area_clear`).
- `pre_grn_sign` — **Pre-GRN-Sign Checklist** (all 6 pre-offload controls plus batch/expiry capture and discrepancy logging).

## Services, Contracts & DTOs

- `ChecklistServiceContract` / `ChecklistService`:
  - `recordRun($templateCode, $subject, $branchId, $answers, $user): ChecklistStatusDTO` — normalizes answers, computes mandatory completion, and stamps `completed_by` / `completed_at` when all mandatory items are ticked.
  - `status($templateCode, $subject): ChecklistStatusDTO`, `isComplete($templateCode, $subject): bool`, `assertComplete($templateCode, $subject): void` — blocks document progression until every mandatory item is ticked.
- `GateLogServiceContract` / `GateLogService`:
  - `recordArrival($data, $securityOfficer)` (numbered via `DocumentNumber::next('gate_log', ...)`, idempotent by `client_uuid`), `admit()` (blocks until `delivery_note` and `bottler_invoice` are flagged), `startOffloading()` (blocks until `gate_pre_offload` checklist is complete), `release()`, and `attachPhoto()` (`document` / `seal` photos via `AttachmentServiceContract`).
- `GoodsReceiptServiceContract` / `GoodsReceiptService`:
  - `createDraft()` (numbered via `DocumentNumber::next('goods_receipt', ...)`; enforces GM-approved `unordered_receipt` Deviation Log when `is_unordered = true` with `po_id = null`).
  - `blindCountView()` (strictly excludes `ordered_qty` and `delivery_note_qty`), `attachLinePhoto()`, `recordBlindCount()` (shelf-life flagging against `products.min_remaining_shelf_life_days` defaulting to `quarantine`, mandatory REC-05 photos for non-`accept` decisions, returnables recorded via `Empties\Contracts\BottlerEmptiesRecorder`).
  - `compare()` (returns HTTP 409 via `BlindCountNotCompletedException` before count is saved; reveals Ordered / On Delivery Note / Received / Accepted / Damaged-or-Rejected, raises `ClaimServiceContract::createFromDiscrepancy()` automatically for shortages/damage/rejects, and flags `requires_supervisor_signoff` above `tolerance_receiving`).
- `SignoffServiceContract` / `SignoffService`:
  - `recordDriverSignoff()` (typed & ticked) and `recordUserSignoff()` (`confirmation_pin` or `password_reentry`) for `storekeeper`, `gate_officer`, and `supervisor` (when required), advancing GRN `compared -> signed`.
- `GrnPostingServiceContract` / `GrnPostingService`:
  - `post()` requires both `gate_pre_offload` and `pre_grn_sign` checklists + all sign-offs, blocks `Finance/Accountant`, creates batches, calls `StockServiceContract::receive()` (`available` for accepted, `quarantine` in quarantine zone for damaged/held), updates PO progress (`partly_received`/`received`), makes GRN immutable (`PostableDocument`), and dispatches `GoodsReceiptPosted` after commit.
- `ReceivingGoodsReceivedLookup`: real implementation of `Purchasing\Contracts\GoodsReceivedLookup` exposing posted GRN accepted quantities for three-way matching.
- `PutawaySuggesterContract` / `PutawaySuggester`: suggests storage locations by zone type, free capacity, same SKU+batch consolidation, 30-day issue velocity (`pick_priority`), and older-batch accessibility; generates QR pallet labels (`Printable`); `confirmPutaway()` enforces override reason when changed, verifies `OperatorLicenceCheck`, and transfers stock via `StockServiceContract::transfer()`.
- `OperatorLicenceCheck` contract (default `PermissiveOperatorLicenceCheck`; Module 14 HR binds the real licence verification).
- `NotifyOverdueGrnsJob` (scheduled hourly in `routes/console.php`): alerts branch supervisors when an unposted GRN exceeds `grn_post_deadline_hours`.

## Domain Events (`ShouldDispatchAfterCommit`)

- `GoodsReceiptPosted` — carries GRN lines (`product_id`, `batch_id`, `accepted_cases`, `quarantined_cases`, `unit_price`, `accepted_value`) and `totalAcceptedValue`.

## Filament & Field PWA Screens

- `ChecklistTemplateResource` (`/admin/checklist-templates`, Operations group) — manage reusable checklist templates.
- `ChecklistRunResource` (`/admin/checklist-runs`, Operations group) — view branch-scoped checklist completion records.
- `GateLogResource` (`/admin/gate-logs`, Operations group) — back-office gate log view and `Admit` / `Start Offloading` / `Release` actions.
- `GoodsReceiptResource` (`/admin/goods-receipts`, Operations group) — back-office GRN list and detail with comparison (hidden while `draft`), returnables balance, sign-offs, linked supplier claims, and `Post GRN` action.
- `PutawayTaskResource` (`/admin/putaway-tasks`, Operations group) — confirm suggested putaway location or override with mandatory reason.
- Field PWA Screens (`resources/field/views/`):
  - `GateLogView.vue` (`/field/gate`) — Security Officer plate entry, document flags, document & seal photos, offline sync (`receiving.gate_log.arrive`).
  - `ReceivingCountView.vue` (`/field/receiving`) + `NumericKeypad.vue` — mobile-first blind counting with large numeric keypad, damage/quality decision, REC-05 photo capture, and offline-tolerant sync (`receiving.grn.blind_count`, idempotent by GRN line `client_uuid`).
  - `PutawayView.vue` (`/field/putaway`) — pending putaway task list and one-tap confirmation or location override with reason (`/api/field/v1/putaway-tasks/*`).

## Permissions & Settings Keys

- Permissions:
  - `receiving.checklists.{view,create,edit,approve,post,reverse,export}`
  - `receiving.gate_logs.{view,create,edit,approve,post,reverse,export}`
  - `receiving.goods_receipts.{view,create,edit,approve,post,reverse,export}`
- Effective-dated settings keys (`SettingsContract`):
  - `tolerance_receiving` — branch-scoped maximum variance cases before `requires_supervisor_signoff` is enforced.
  - `grn_post_deadline_hours` — hours after receipt before `NotifyOverdueGrnsJob` alerts supervisors (default `4`).
  - `claim_period_days` — days from delivery date for auto-raised discrepancy claim deadlines (default `7`, used via `ClaimServiceContract`).

## Cross-Module Communication

Other modules (including Housekeeping and Dispatch) interact with `Receiving` only through `Contracts/`, `DTOs/`, and `Events/`.
