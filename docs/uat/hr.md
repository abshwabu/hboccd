# UAT Script — HR & Payroll

| Case ID | Scenario | Steps | Expected Result | Pass/Fail |
| --- | --- | --- | --- | --- |
| UAT-HR-01 | Employee & Licence Expiry | Register driver with licence expiring in 14 days | Appears on `/admin/hr-dashboard` expiry list; expired licence blocks dispatch | |
| UAT-HR-02 | Monthly Payroll Run | Calculate & post payroll run with Ethiopian income tax & 7%/11% pension | Exact tax/pension computed; payslips printable; GL journal posted | |
| UAT-HR-03 | Employee Self-View Payslip | Fetch `/api/field/v1/hr/my-payslips` as employee | Returns only authenticated employee's own posted payslips | |

## Sign-Off

| Role | Name | Signature | Date |
| --- | --- | --- | --- |
| HR Officer | | | |
| Finance Manager | | | |
