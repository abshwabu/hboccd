# UAT Script — Storekeeper

| Case ID | Scenario | Steps | Expected Result | Pass/Fail |
| --- | --- | --- | --- | --- |
| UAT-SK-01 | Blind GRN Receipt | Log gate-in, open GRN, enter physical count (1,644 good, 6 damaged) with prod/expiry dates | Delivery-note qty hidden until entered; 6 cases routed to quarantine; GRN PDF has 4 signature blocks | |
| UAT-SK-02 | FEFO Picking | Pick 10 cases of Coke 300ml when 2 batches exist | System allocates oldest non-expired batch first; expired batch blocked | |
| UAT-SK-03 | Blind Stock Count | Print stock count sheet, enter physical count | Sheet has no system qty column; variance routed to supervisor | |

## Sign-Off

| Role | Name | Signature | Date |
| --- | --- | --- | --- |
| Storekeeper | | | |
| Warehouse Lead | | | |
