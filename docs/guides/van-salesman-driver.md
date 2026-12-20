# Quick Guide — Van Salesman & Driver (Field PWA `/field`)

- **Pre-Trip Inspection**: Complete the pre-trip checklist with photos before gate-out (`/api/field/v1/fleet/pre-trip-inspection`). Any failed critical item blocks gate-out and opens a corrective work order.
- **Loading & Top-Ups**: Confirm opening load and any midday top-ups via joint count with the storekeeper.
- **Fuel Receipts**: Capture fuel logs with odometer reading and receipt photo (`/api/field/v1/fleet/fuel-logs`).
- **End-of-Day Settlement**: Return unsold stock, breakage, empties, cash, and bank slips; settlement derives sold quantities automatically and requires 4-way sign-off.
