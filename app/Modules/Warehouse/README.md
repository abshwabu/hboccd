# Warehouse Module (Module 04 — Warehouse Core)

## Responsibility

Owns the physical warehouse structure (zones, locations, batches) and (in subsequent tasks) the stock engine: stock balances, append-only stock ledger, FEFO allocation, transfers, and live stock views.

## Tables

| Table | Purpose |
| --- | --- |
| `zones` | Branch-scoped (`BelongsToBranch`) warehouse zones (`main`, `sub_main`, `receiving`, `loading_bay`, `quarantine`, `empties`, `expired_hold`, `returns`) |
| `locations` | Branch-scoped (`BelongsToBranch`) bin/rack locations (`code` e.g. `A-03-2`, `aisle`, `rack`, `level`, `capacity_units` in integer base units, `max_stack_height`, `pick_priority`, `status`, `shareable_rule` JSON) |
| `batches` | Product production/expiry lots (`unique(product_id, batch_code)`, `production_date`, `expiry_date`, `blocked_at`, `blocked_reason`) |

## Importers & Seeders

- `LocationsImportDefinition` (`warehouse.locations`) — registered in `ImportRegistryContract` for branch-scoped Excel/CSV import of zones and locations.
- `WarehouseLayoutSeeder` — idempotently seeds all 8 zone types and 13 realistic locations per branch (`SHA` and `KOF`).

## Filament Screens

- `ZoneResource`, `LocationResource`, and `BatchResource` (with Block/Unblock actions) under the `Warehouse` navigation group.

## Permissions

- `warehouse.stock.{view,create,edit,approve,post,reverse,export,view_cost}`

## Cross-Module Communication

Other modules interact with `Warehouse` only through `Contracts/`, `DTOs/`, and `Events/`.
