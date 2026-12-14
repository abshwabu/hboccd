# Receiving Module (Module 06 — Gate and Receiving)

## Responsibility

Owns reusable operational checklists, gate logs, blind-count goods receipt notes (GRN), quality/returnables receiving checks, sign-offs, stock posting, automatic claim creation, and putaway (`REC-01` to `REC-12`, `PUR-05` handling).

## Tables

| Table | Purpose |
| --- | --- |
| `checklist_templates` | Company-wide reusable checklist templates (`code`, `name`, `items` JSON with `key`, `label`, `mandatory`) |
| `checklist_runs` | Branch-scoped (`BelongsToBranch`, `Auditable`) morph-linked checklist completions (`template_id`, `subject_type`, `subject_id`, `answers`, `is_complete`, `completed_by`, `completed_at`) |

## Seeded Templates (`ChecklistTemplateSeeder`)

- `gate_pre_offload` — **Gate Pre-Offload Checklist** (`seals_intact`, `documents_match`, `vehicle_clean`, `ppe_worn`, `forklift_operator_licensed`, `area_clear`).
- `pre_grn_sign` — **Pre-GRN-Sign Checklist** (all 6 pre-offload controls plus batch/expiry capture and discrepancy logging).

## Services, Contracts & DTOs

- `ChecklistServiceContract` / `ChecklistService`:
  - `recordRun($templateCode, $subject, $branchId, $answers, $user): ChecklistStatusDTO` — normalizes answers, computes mandatory completion, and stamps `completed_by` / `completed_at` when all mandatory items are ticked.
  - `status($templateCode, $subject): ChecklistStatusDTO`, `isComplete($templateCode, $subject): bool`, `assertComplete($templateCode, $subject): void` — blocks document progression until every mandatory item is ticked.

## Filament Screens

- `ChecklistTemplateResource` (`/admin/checklist-templates`, Operations group) — manage reusable checklist templates.
- `ChecklistRunResource` (`/admin/checklist-runs`, Operations group) — view branch-scoped checklist completion records.

## Permissions

- `receiving.checklists.{view,create,edit,approve,post,reverse,export}`
- `receiving.goods_receipts.{view,create,edit,approve,post,reverse,export}`

## Cross-Module Communication

Other modules (including Housekeeping and Dispatch) interact with `Receiving` only through `Contracts/`, `DTOs/`, and `Events/`.
