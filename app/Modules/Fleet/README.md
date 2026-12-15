# Fleet Module (Module 15 — Fleet)

## Responsibility

Owns the vehicle register, driver eligibility (via HR `OperatorLicenceCheck`), document expiry alerts (30/14/7 days), fuel & odometer tracking, maintenance, the pre-trip inspection gate, incidents, and channel cost reports (`FLT-01` to `FLT-06`, `MDM-08`).

## Tables

| Table | Purpose |
| --- | --- |
| `vehicles` | Branch-scoped (`BelongsToBranch`, `Auditable`) vehicle register (`plate`, `type`, `make_model`, `capacity_units`, `capacity_kg`, `weight_limit_kg`, `status`, `assigned_driver_id`, `insurance_expires_on`, `roadworthiness_expires_on`, `odometer_km`) |
| `dispatch_sheets` / `trips` (additive `vehicle_id`) | Links dispatch sheets and van trips to `vehicles.id` while preserving plate lookups; `trips` also stores `odometer_out`, `odometer_in`, `distance_km` |
| `fuel_logs` | Branch-scoped fuel fills (`litres`, `unit_price`, `total`, `odometer_km`, `km_per_litre`, `odometer_flag`, `abnormal_economy_flag`) |
| `maintenance_plans` / `work_orders` | Preventive maintenance schedules (km/day intervals) and work orders (`requested\|approved\|in_progress\|done`) emitting `WorkOrderCompleted` |
| `pre_trip_templates` / `incidents` | Configurable pre-trip inspection templates per vehicle type and fleet incidents linked to Module 11 `trip_incidents` |

## Services & Contracts

- `FleetVehicleServiceContract` / `FleetVehicleService` — plate-to-`vehicle_id` backfill, dispatch eligibility (valid HR driving licence + insurance/roadworthiness expiry check), and 30/14/7-day expiry alerts.
- `FuelAndOdometerServiceContract` / `FuelAndOdometerService` — fuel log entry with exact `BigDecimal` totals, inconsistent odometer & rolling-average fuel economy anomaly flags, and trip odometer out/in distance tracking.
- `MaintenanceServiceContract` / `MaintenanceService` — work order lifecycle (SoD approval, puts vehicle into `maintenance` blocking dispatch, restores `active` on completion, advances plan `next_due_km`/`next_due_on`, dispatches `WorkOrderCompleted`) and due-soon alerts.
- `FleetCostReportContract` / `FleetCostReportService` — monthly vehicle & channel cost read model (fuel + maintenance + allocated driver cost, litres/100km, cost/trip, cost/case; depot = 0 vehicle cost) exposed for Module 16.

## Screens & Field PWA API

- Back-office Filament pages (navigation group `Fleet`, gated by `fleet.vehicles.view`):
  - `FleetOperationsPage` (`/admin/fleet-operations`): vehicle register, document expiry board (30/14/7 days), recent fuel logs, work orders, and incidents.
  - `FleetCostDashboardPage` (`/admin/fleet-cost-dashboard`): monthly cost dashboard comparing depot, van, and delivery channels plus per-vehicle `litres_per_100km` and `cost_per_case`.
- Field PWA API (`/api/field/v1/fleet`, Sanctum):
  - `POST /api/field/v1/fleet/pre-trip-inspection`: driver pre-trip inspection with optional photo paths (auto-opens corrective work order on any failed item).
  - `POST /api/field/v1/fleet/fuel-logs`: driver fuel receipt capture with `receipt_photo` and odometer/economy checks.

## Events

- `App\Modules\Fleet\Events\WorkOrderCompleted` (`ShouldDispatchAfterCommit`) — dispatched when a work order is completed so Finance can post maintenance expense.

## Permissions

- `fleet.vehicles.{view,create,edit}`

## Settings Keys

- `fleet_expired_doc_mode` — governs expired insurance/roadworthiness handling (`block` default vs `warn`).

## Cross-Module Communication

Other modules interact with `Fleet` only through `Contracts/`, `DTOs/`, and `Events/`.
