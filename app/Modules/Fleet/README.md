# Fleet Module (Module 15 — Fleet)

## Responsibility

Owns the vehicle register, driver eligibility (via HR `OperatorLicenceCheck`), document expiry alerts (30/14/7 days), fuel & odometer tracking, maintenance, the pre-trip inspection gate, incidents, and channel cost reports (`FLT-01` to `FLT-06`, `MDM-08`).

## Tables

| Table | Purpose |
| --- | --- |
| `vehicles` | Branch-scoped (`BelongsToBranch`, `Auditable`) vehicle register (`plate`, `type`, `make_model`, `capacity_units`, `capacity_kg`, `weight_limit_kg`, `status`, `assigned_driver_id`, `insurance_expires_on`, `roadworthiness_expires_on`, `odometer_km`) |
| `dispatch_sheets` / `trips` (additive `vehicle_id`) | Links dispatch sheets and van trips to `vehicles.id` while preserving plate lookups |

## Services & Contracts

- `FleetVehicleServiceContract` / `FleetVehicleService` — plate-to-`vehicle_id` backfill, dispatch eligibility (valid HR driving licence + insurance/roadworthiness expiry check), and 30/14/7-day expiry alerts.

## Permissions

- `fleet.vehicles.{view,create,edit}`

## Cross-Module Communication

Other modules interact with `Fleet` only through `Contracts/`, `DTOs/`, and `Events/`.
