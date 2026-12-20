# UAT Script — Finance & Accountant

| Case ID | Scenario | Steps | Expected Result | Pass/Fail |
| --- | --- | --- | --- | --- |
| UAT-FN-01 | Bottler Invoice Tax Math | Post bottler invoice (A 912,313.11; D 147,000.00) | B 228,078.28; E 1,287,391.39; F 193,108.71; G 1,480,500.10; H 31,779.39; payable 1,448,720.71 | |
| UAT-FN-02 | Trial Balance & Stock Tie-Out | Open `/admin/reports` -> Trial Balance & Stock Valuation | Total Debits == Total Credits; GL `1200` == Stock Valuation | |
| UAT-FN-03 | Overdue Credit Auto-Block | Run credit check on customer with 1 overdue invoice | Customer automatically blocked from new credit sales | |

## Sign-Off

| Role | Name | Signature | Date |
| --- | --- | --- | --- |
| Finance Officer | | | |
| Finance Manager | | | |
