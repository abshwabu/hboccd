# UAT Script — Supervisor / Branch Manager

| Case ID | Scenario | Steps | Expected Result | Pass/Fail |
| --- | --- | --- | --- | --- |
| UAT-SU-01 | FEFO Override with Reason | Approve FEFO override with mandatory reason | Override logged in `fefo_overrides` and visible in FEFO compliance report | |
| UAT-SU-02 | SoD Enforcement | Attempt to approve own stock adjustment or work order | System rejects with clear Separation-of-Duties error message | |
| UAT-SU-03 | Parallel Run Reconciliation | Enter daily paper totals (stock, cash, empties) | System computes exact differences vs system totals | |

## Sign-Off

| Role | Name | Signature | Date |
| --- | --- | --- | --- |
| Branch Manager | | | |
| General Manager | | | |
