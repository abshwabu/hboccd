# UAT Script — Van Salesman & Driver (Field PWA)

| Case ID | Scenario | Steps | Expected Result | Pass/Fail |
| --- | --- | --- | --- | --- |
| UAT-VS-01 | Pre-Trip Inspection Fail | Submit pre-trip checklist in `/field` with `brakes = false` + photos | Gate-out blocked; corrective work order auto-opened | |
| UAT-VS-02 | Offline Fuel Receipt Capture | Capture fuel log with odometer & receipt photo while offline, then reconnect | Syncs idempotently once; odometer updated; anomaly flagged if outlier | |
| UAT-VS-03 | Van Daily Settlement | Return unsold stock, breakage, empties, and counted cash | Sold qty derived automatically; variance computed; 4-way sign-off required | |

## Sign-Off

| Role | Name | Signature | Date |
| --- | --- | --- | --- |
| Van Salesman | | | |
| Sales Supervisor | | | |
