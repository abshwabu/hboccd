# UAT Script — Owner / General Manager

| Case ID | Scenario | Steps | Expected Result | Pass/Fail |
| --- | --- | --- | --- | --- |
| UAT-OW-01 | Owner Dashboard Consolidated | Open `/admin/owner-dashboard` in consolidated mode | Shows SHA + KOF sales vs previous period, cash, stock, AR, empties, claims, KPI tiles | |
| UAT-OW-02 | Cost & Margin Visibility | Run `sales.by_sku` as Owner vs non-`view_cost` user | Owner sees COGS & margin; non-privileged user sees revenue only | |
| UAT-OW-03 | PDF Reprint Watermark | Print posted invoice twice | First print has no watermark; second print shows `COPY` watermark & frozen numbers | |

## Sign-Off

| Role | Name | Signature | Date |
| --- | --- | --- | --- |
| Owner / GM | | | |
| Project Lead | | | |
