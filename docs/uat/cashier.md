# UAT Script — Cashier

| Case ID | Scenario | Steps | Expected Result | Pass/Fail |
| --- | --- | --- | --- | --- |
| UAT-CA-01 | Depot Sale with Empties | Invoice 10 cases @ 765.00 + 10x750.00 deposit - 6x750.00 empties credit, record FS no. | Net due = ETB 10,650.00; 4 cases owed on customer empties balance | |
| UAT-CA-02 | Walk-In Credit Block | Attempt credit payment for a walk-in customer | System blocks credit; only cash or bank transfer accepted | |
| UAT-CA-03 | Depot Day Closing | Count cash, complete closing checklist, print closing sheet | Cash variance calculated; closing sheet printed with QR & signatures | |

## Sign-Off

| Role | Name | Signature | Date |
| --- | --- | --- | --- |
| Cashier | | | |
| Branch Manager | | | |
