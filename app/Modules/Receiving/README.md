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

## Filament & Field PWA Screens

- `ChecklistTemplateResource` (`/admin/checklist-templates`, Operations group) — manage reusable checklist templates.
- `ChecklistRunResource` (`/admin/checklist-runs`, Operations group) — view branch-scoped checklist completion records.
- `GateLogResource` (`/admin/gate-logs`, Operations group) — back-office gate log view and `Admit` / `Start Offloading` / `Release` actions.
- `GoodsReceiptResource` (`/admin/goods-receipts`, Operations group) — back-office GRN view (hiding `ordered_qty` and `delivery_note_qty` while `draft`).
- Field PWA Security Officer Gate Screen (`resources/field/views/GateLogView.vue` at `/field/gate`) — scan/type plate, flag documents, capture document & seal photos, and sync offline arrivals via `receiving.gate_log.arrive` + `/api/field/v1/gate-logs`.
- Field GRN API (`/api/field/v1/goods-receipts/*`) — `POST /goods-receipts`, `GET|POST /goods-receipts/{id}/blind-count`, `POST /goods-receipts/{id}/lines/{lineId}/photos`, `GET /goods-receipts/{id}/comparison` (409 before count).

## Permissions

- `receiving.checklists.{view,create,edit,approve,post,reverse,export}`
- `receiving.gate_logs.{view,create,edit,approve,post,reverse,export}`
- `receiving.goods_receipts.{view,create,edit,approve,post,reverse,export}`

## Cross-Module Communication

Other modules (including Housekeeping and Dispatch) interact with `Receiving` only through `Contracts/`, `DTOs/`, and `Events/`.
