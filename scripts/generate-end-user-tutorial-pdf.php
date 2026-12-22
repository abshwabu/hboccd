<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$generatedAt = date('Y-m-d H:i').' EAT (Africa/Addis_Ababa)';

$chapters = [
    [
        'num' => 1,
        'title' => 'Getting Started: Logging In & Navigating the Platform',
        'body' => <<<'HTML'
<p>Welcome to the <strong>Haji Buno OCCD ERP</strong>. This system runs your Coca-Cola distribution business across both branches—<strong>Shashemene (SHA)</strong> and <strong>Kofele (KOF)</strong>—plus a safe <strong>Training Demo Branch (TRN)</strong> for practice.</p>
<h3>1.1 Opening the System</h3>
<ul>
  <li><strong>Back Office (Desktop / Laptop):</strong> Open your browser and go to <code>/</code> (it automatically sends you to <code>/admin/login</code>).</li>
  <li><strong>Field App (Phone / Tablet PWA):</strong> Open <code>/field</code> on your mobile browser. You can tap <em>Add to Home Screen</em> to use it like an app, even when internet is weak or offline.</li>
</ul>
<h3>1.2 Logging In</h3>
<ol>
  <li>Enter your <strong>Email Address</strong> and <strong>Password</strong> provided by your Administrator.</li>
  <li>Click <strong>Sign in</strong>. You will land on your dashboard.</li>
  <li><em>Security note:</em> After 5 failed login attempts in a minute, login is temporarily paused. Always click <strong>Sign out</strong> when leaving a shared computer.</li>
</ol>
<h3>1.3 Switching Branches</h3>
<p>In the top-right corner of the back office is the <strong>Branch Switcher</strong>. Branch staff only see their own branch’s data. Multi-branch leaders (like the Owner/GM) can switch between <strong>SHA</strong>, <strong>KOF</strong>, or view <strong>Consolidated</strong> reports.</p>
<h3>1.4 The Back-Office Menu</h3>
<table>
  <thead><tr><th>Menu Group</th><th>Who Uses It</th><th>What You Do There</th></tr></thead>
  <tbody>
    <tr><td>Operations</td><td>Managers, Gate, Storekeeper</td><td>Daily overview, gate logs, receiving, approvals</td></tr>
    <tr><td>Purchasing</td><td>Purchasing, Finance</td><td>Purchase orders, bottler invoices, claims, supplier payments</td></tr>
    <tr><td>Warehouse</td><td>Storekeeper, Warehouse Lead</td><td>Stock balances, FEFO, transfers, blind counts, adjustments</td></tr>
    <tr><td>Empties</td><td>Empties Clerk, Supervisor</td><td>Customer &amp; bottler empties balances, weekly reconciliations</td></tr>
    <tr><td>Sales</td><td>Cashier, Depot Sales</td><td>Customer orders, invoices, payments, gate passes, day closing</td></tr>
    <tr><td>Van</td><td>Van Salesman, Supervisor</td><td>Trip loading, top-ups, breakage, daily van settlement</td></tr>
    <tr><td>Credit</td><td>Credit Controller, Manager</td><td>Credit blocks, collections, cheques, aging, returns, promotions</td></tr>
    <tr><td>Finance</td><td>Accountant, Finance Manager</td><td>Journals, bank reconciliation, expenses, statements, month-end close</td></tr>
    <tr><td>HR</td><td>HR Officer, Payroll</td><td>Employees, attendance, leave, payroll runs, licences, safety</td></tr>
    <tr><td>Fleet</td><td>Fleet Manager, Inspector</td><td>Vehicles, document expiry board, fuel, work orders, cost dashboard</td></tr>
    <tr><td>Reports</td><td>All Authorized Roles</td><td>Owner Dashboard &amp; all 57 exportable Excel/PDF reports</td></tr>
    <tr><td>Administration</td><td>System Admin</td><td>Imports, settings, users, roles, audit logs, cut-over controls</td></tr>
  </tbody>
</table>
<div class="tip"><strong>Golden Rule — Separation of Duties (SoD):</strong> The person who <em>prepares</em> a document can never <em>approve</em> or <em>post</em> the same document. If the system shows an SoD error, ask a colleague with the approving role to review it.</div>
HTML,
    ],
    [
        'num' => 2,
        'title' => 'Master Data & Pricing Setup',
        'body' => <<<'HTML'
<p>Before recording daily transactions, the Administrator and Finance/Catalog team keep master records up to date. Every price, tax rate, and threshold is <strong>effective-dated</strong>—meaning old invoices never change when a new price starts.</p>
<ol>
  <li><strong>Chart of Accounts:</strong> Defines asset, liability, equity, revenue, and expense accounts (e.g. Cash <code>1010</code>, Bank <code>1020</code>, Receivables <code>1100</code>, Inventory <code>1200</code>, Empties <code>1250</code>, Payables <code>2010</code>).</li>
  <li><strong>Products (SKUs):</strong> Each SKU records its code, brand, pack size, <em>units per case</em> (e.g. 24 for 300ml RGB), weight (kg), excise class (soft drink vs carbonated mineral water), and returnable flag.</li>
  <li><strong>Price Components &amp; Price Lists:</strong> Enter the bottler unit price (4 decimal places) and fixed service charge per case. Shelf prices are maintained per channel/tier. One user proposes a price change; a different manager approves it.</li>
  <li><strong>Returnables &amp; Links:</strong> Define returnable crates/bottles and their deposit value (ETB), and link each returnable full-goods SKU to its empty-case item.</li>
  <li><strong>Customers:</strong> Account customers have a code, ID/licence, phone, route, price tier, <strong>credit limit (ETB)</strong>, and payment terms (days). Walk-in customers never get credit or a balance.</li>
  <li><strong>Suppliers, Banks &amp; Routes:</strong> Maintain bottler details (e.g. EABSC), company bank accounts, and delivery routes.</li>
  <li><strong>Warehouse Locations:</strong> Each branch has 8 zones (main, sub-main, receiving, loading bay, quarantine, empties, expired hold, returns) with capacity limits in base units.</li>
  <li><strong>Employees &amp; Vehicles:</strong> Register staff (with driving/forklift licence expiry dates for operators) and vehicles (plate, capacity, odometer, insurance &amp; roadworthiness expiry dates).</li>
</ol>
HTML,
    ],
    [
        'num' => 3,
        'title' => 'Importing Starting Data & Go-Live Cut-Over',
        'body' => <<<'HTML'
<p>When launching a branch for the first time (Shashemene first, then Kofele), load starting data cleanly via <strong>Administration &rarr; Imports</strong> (<code>/admin/imports</code>).</p>
<h3>3.1 Standard 5-Step Import Process</h3>
<ol>
  <li><strong>Download Template:</strong> Choose the import type and download the CSV or Excel (<code>.xlsx</code>) template.</li>
  <li><strong>Fill Your Data:</strong> Do not rename column headers. Double-check dates (<code>YYYY-MM-DD</code>) and ensure no missing expiry dates or blank weights.</li>
  <li><strong>Run Dry Run:</strong> Upload the file and click <strong>Dry Run</strong>. Nothing is saved yet. Review the error/warning list and fix any red errors.</li>
  <li><strong>Commit:</strong> Once clean, click <strong>Commit</strong>. The system imports in safe transactional batches and shows a <strong>Reconciliation Block</strong> (rows in file vs imported, file total vs system total).</li>
  <li><strong>Idempotent Re-Run:</strong> Re-uploading the same file will never duplicate opening balances or master records.</li>
</ol>
<h3>3.2 Recommended Import Order</h3>
<p><strong>Master data first:</strong> Accounts &rarr; Products &rarr; Price Components &rarr; Price Lists &rarr; Returnables &rarr; Banks &rarr; Suppliers &rarr; Routes &rarr; Customers &rarr; Locations &rarr; Employees &rarr; Vehicles.</p>
<p><strong>Opening balances second</strong> (all post as immutable <code>OpeningBalance</code> documents dated the cut-over date): Opening Stock &rarr; Customer Open Invoices &rarr; Customer Prepaid &rarr; Empties Balances &rarr; Supplier Balances &rarr; Open Claims &rarr; Bank &amp; Cash &rarr; Employee Loans &rarr; Fixed Assets &rarr; Opening Trial Balance (debits must equal credits).</p>
<h3>3.3 Cut-Over Day</h3>
<ol>
  <li>Freeze legacy transactions for the branch (<code>erp:cutover:freeze SHA</code>) and take a database snapshot.</li>
  <li>Run <code>erp:cutover:check SHA</code> to verify all master-data checks and all 5 GL cross-checks show <strong>0.00 variance</strong>.</li>
  <li><strong>4-Way Sign-Off:</strong> Four <em>different</em> users must sign off: General Manager, Finance Lead, Warehouse Lead, and Sales Lead.</li>
  <li>Open the branch for live operations (<code>erp:cutover:open SHA</code>). During the parallel run, key any paper/downtime documents within <strong>24 hours</strong> with their original manual number and date.</li>
</ol>
HTML,
    ],
    [
        'num' => 4,
        'title' => 'Purchasing from the Bottler',
        'body' => <<<'HTML'
<ol>
  <li><strong>Review Replenishment Flags:</strong> Check low-stock alerts so you order before running out.</li>
  <li><strong>Create Purchase Order (PO):</strong> Enter supplier, delivery location, plant, load number, and lines (SKU, cases, unit price). Save and submit.</li>
  <li><strong>Approve PO:</strong> A second authorized manager approves the PO. Print the PO PDF if needed.</li>
  <li><strong>Record Bottler Invoice:</strong> Enter the fiscal invoice number and lines. The system calculates exact taxes automatically (rounded half-up to 2 decimals):
    <table>
      <thead><tr><th>Line</th><th>Formula</th><th>Description</th></tr></thead>
      <tbody>
        <tr><td>A</td><td>sum(qty &times; unit price)</td><td>Goods base value</td></tr>
        <tr><td>B</td><td>25% &times; A</td><td>Soft drinks excise</td></tr>
        <tr><td>C</td><td>10% &times; A</td><td>Carbonated mineral water excise</td></tr>
        <tr><td>D</td><td>sum(qty &times; service charge/case)</td><td>Fixed service charge (no excise)</td></tr>
        <tr><td>E</td><td>A + B + C + D</td><td>Subtotal before VAT</td></tr>
        <tr><td>F</td><td>15% &times; E</td><td>VAT</td></tr>
        <tr><td>G</td><td>E + F</td><td>Gross total</td></tr>
        <tr><td>H</td><td>3% &times; (A + D)</td><td>Withholding tax (WHT)</td></tr>
        <tr><td><strong>Payable</strong></td><td><strong>G &minus; H</strong></td><td><strong>Net payable to bottler</strong></td></tr>
      </tbody>
    </table>
  </li>
  <li><strong>3-Way Match:</strong> The system compares <em>PO vs GRN vs Invoice</em>. Any shortage, damage, or quality issue creates a <strong>Supplier Claim</strong> with a tracking deadline.</li>
  <li><strong>Credit Notes &amp; Payments:</strong> Record bottler credit notes against claims. When paying the supplier, create a Payment Voucher (approved by a different user) and post it to update the Supplier Ledger and GL.</li>
</ol>
HTML,
    ],
    [
        'num' => 5,
        'title' => 'Gate-In, Blind Receiving (GRN) & Putaway',
        'body' => <<<'HTML'
<ol>
  <li><strong>Gate Officer Logs Arrival:</strong> Open the Gate Log, record the truck plate, driver name, seal number, arrival time, and linked PO.</li>
  <li><strong>Receiving Checklist:</strong> Inspect the truck (seal intact, cleanliness, stacking safety) before unloading begins.</li>
  <li><strong>Blind Physical Count (GRN):</strong> The Storekeeper enters <em>actual counted cases</em>, accepted qty, damaged/quarantine qty, <strong>production date</strong>, and <strong>expiry date</strong>. Delivery-note quantities stay hidden until the count is entered so counting is honest.</li>
  <li><strong>Returnables Section:</strong> Count any empty crates/bottles sent back on the truck.</li>
  <li><strong>4-Role Sign-Off &amp; Post:</strong> Driver, Storekeeper, Supervisor, and Gate Officer sign the GRN. Once posted, stock enters the warehouse ledger automatically (good stock to <em>receiving</em>, damaged stock to <em>quarantine</em>).</li>
  <li><strong>Putaway:</strong> Move accepted stock from the receiving bay to its proper storage bin/location in the warehouse.</li>
</ol>
HTML,
    ],
    [
        'num' => 6,
        'title' => 'Warehouse Operations: FEFO, Counts, Adjustments & Transfers',
        'body' => <<<'HTML'
<h3>6.1 FEFO Rule (First-Expired, First-Out)</h3>
<p>Always pick and release the <strong>oldest non-expired batch first</strong>. The system automatically blocks picking expired stock and refuses newer batches while an older batch is available. Only a supervisor with override permission can bypass FEFO by entering a mandatory reason (logged permanently).</p>
<h3>6.2 Blind Stock Counts &amp; Adjustments</h3>
<ol>
  <li>Print the <strong>Blind Stock Count Sheet</strong> (it intentionally hides system quantities).</li>
  <li>Count physically (cases + loose units) and enter results.</li>
  <li>Any variance opens an investigation and requires an independent recount.</li>
  <li>Submit a <strong>Stock Adjustment Request</strong> with reason code and explanation. A different manager (and the GM for high-value adjustments) must approve before posting.</li>
</ol>
<h3>6.3 Quarantine &amp; Destruction</h3>
<p>Damaged, expired, or suspect batches are moved to <em>quarantine</em> or <em>expired hold</em>. They cannot be sold. Disposal requires a Quality &amp; Safety decision and a printable <strong>Destruction Certificate signed by two witnesses</strong> with photo evidence.</p>
<h3>6.4 Transfers</h3>
<p>Use stock transfers to move goods between warehouse locations, or between branches (when inter-branch transfers are enabled). In-transit stock stays visible until the receiving user confirms receipt.</p>
HTML,
    ],
    [
        'num' => 7,
        'title' => 'Empties & Returnables Management',
        'body' => <<<'HTML'
<p>Returnable crates and bottles are tracked like money in an append-only <strong>Empties Ledger</strong>—both in <strong>cases</strong> and in <strong>ETB deposit value</strong>.</p>
<ul>
  <li><strong>Receiving Empties:</strong> Record customer, van, or warehouse empties returns by condition: <em>good</em>, <em>damaged</em>, <em>foreign</em>, or <em>broken</em>.</li>
  <li><strong>Deposits &amp; Credits:</strong> When a customer buys returnable cases, deposit is charged on the invoice. Returned good empties immediately give an empties credit on the same invoice or as a return slip.</li>
  <li><strong>Customer &amp; Bottler Balances:</strong> Check at any time how many cases a customer owes us and how many cases we owe the bottler.</li>
  <li><strong>Weekly Reconciliation:</strong> Every week, count physical empties in the yard and compare against the system balance. Variances over the 1% target are escalated and flagged on the Owner Dashboard.</li>
</ul>
HTML,
    ],
    [
        'num' => 8,
        'title' => 'Depot Counter Sales — Step by Step',
        'body' => <<<'HTML'
<ol>
  <li><strong>Select Customer:</strong> Choose an approved <em>Account Customer</em> or a <em>Walk-in Customer</em>. (Walk-ins must pay cash or bank transfer—never credit.)</li>
  <li><strong>Create Order &amp; Invoice:</strong> Enter SKUs and quantities. Every customer invoice shows <strong>three line types</strong>:
    <ul>
      <li><strong>1. Full Goods</strong> (price incl. VAT)</li>
      <li><strong>2. Returnable Deposit</strong> (deposit on returnable cases taken)</li>
      <li><strong>3. Empties Credit</strong> (deposit value of good empties returned)</li>
    </ul>
    <p><em>Example:</em> 10 cases &times; 765.00 (7,650.00) + 10 &times; 750.00 deposit (7,500.00) &minus; 6 &times; 750.00 empties credit (4,500.00) = <strong>ETB 10,650.00 net due</strong>, and the account customer owes <strong>4 cases</strong>.</p>
  </li>
  <li><strong>Record FS Number:</strong> Enter the fiscal receipt (FS) number printed from your fiscal machine.</li>
  <li><strong>Collect Payment:</strong> Accepted methods are <strong>Cash</strong>, <strong>Bank Transfer</strong> (must include bank name &amp; transaction reference), <strong>Cheque</strong>, <strong>Prepaid</strong>, or <strong>Approved Credit</strong>. <em>Mobile money is not accepted.</em></li>
  <li><strong>Release &amp; Gate Pass:</strong> Print the <strong>Gate Pass</strong> only after payment is confirmed (or credit is approved). The Gate Officer verifies the pass before release.</li>
  <li><strong>End-of-Day Closing:</strong> Count cash in the drawer, compare against system receipts, complete the Depot Closing Checklist, and print the <strong>Depot End-of-Day Closing Sheet</strong> for manager sign-off.</li>
</ol>
HTML,
    ],
    [
        'num' => 9,
        'title' => 'Picking, Loading, Dispatch & Gate-Out',
        'body' => <<<'HTML'
<ol>
  <li><strong>Generate Pick List:</strong> The system suggests FEFO batches and storage locations.</li>
  <li><strong>Pick &amp; Check:</strong> Picker pulls the cases; Checker confirms quantities match the pick list.</li>
  <li><strong>Pre-Trip Vehicle Inspection:</strong> The driver/inspector completes the pre-trip checklist (tyres, brakes, lights, tarp, fuel, cleanliness) with photos. <strong>If any critical item fails, gate-out is blocked automatically</strong> and a corrective work order opens in Fleet.</li>
  <li><strong>Dispatch Sheet &amp; Seal:</strong> Load the truck via joint count (Storekeeper + Driver/Salesman). Record the <strong>seal number</strong> on the Dispatch Sheet and sign.</li>
  <li><strong>Gate-Out:</strong> The Gate Officer confirms the Dispatch Sheet, intact seal, and passed Pre-Trip Inspection before opening the gate.</li>
</ol>
HTML,
    ],
    [
        'num' => 10,
        'title' => 'Van & Delivery Sales (Field PWA at /field)',
        'body' => <<<'HTML'
<p>Van salesmen use the mobile app at <code>/field</code>. It works even without mobile data—entries save on the phone and sync safely when online (duplicate syncs never double-post).</p>
<ol>
  <li><strong>Morning Opening Load:</strong> Confirm the cases loaded onto the van and record the starting odometer reading (<code>odometer_out</code>).</li>
  <li><strong>During the Day:</strong> Record any midday stock top-ups, breakage (with photos/notes), empties collected, and fuel fills with receipt photos. <em>Note: Van salesmen do not type individual cash sales lines.</em></li>
  <li><strong>Return to Depot:</strong> Record ending odometer (<code>odometer_in</code>). The system calculates exact distance driven.</li>
  <li><strong>Daily Settlement (<code>/admin/van-settlement</code>):</strong> Enter physical counted returns, breakage, empties, cash, and bank slips. The system automatically derives:
    <p><code>Sold Qty = Opening Load + Top-Ups &minus; Breakage &minus; Counted Returns</code></p>
    <p>It compares expected cash against counted cash (e.g. expected <code>69,315.00</code> vs counted <code>69,215.00</code> = <code>&minus;100.00</code> variance).</li>
  <li><strong>4-Way Sign-Off:</strong> Print the Van Daily Settlement Form and have the <strong>Salesman, Storekeeper, Cashier, and Supervisor</strong> sign.</li>
</ol>
HTML,
    ],
    [
        'num' => 11,
        'title' => 'Credit Control, Collections, Returns & Promotions',
        'body' => <<<'HTML'
<ul>
  <li><strong>Automatic Overdue Block:</strong> Any account customer with even <strong>one overdue invoice</strong> is automatically blocked from new credit sales until cleared.</li>
  <li><strong>Collections &amp; Cheques:</strong> Record incoming collections against open invoices. Track post-dated cheques until cleared; a bounced cheque immediately re-opens the customer debt and blocks credit.</li>
  <li><strong>Aging &amp; Statements:</strong> Generate customer statements showing both AR money balance and empties cases owed.</li>
  <li><strong>Customer Returns:</strong> Returned goods must be inspected and routed to sellable stock or quarantine, issuing a credit note where approved.</li>
  <li><strong>Promotions:</strong> Configure volume discounts or free-goods rules with effective start/end dates and manager approval.</li>
</ul>
HTML,
    ],
    [
        'num' => 12,
        'title' => 'Finance & Accounting',
        'body' => <<<'HTML'
<ul>
  <li><strong>Automatic Posting:</strong> Every posted GRN, sales invoice, payment, settlement, expense, and payroll run creates balanced double-entry journal entries automatically.</li>
  <li><strong>Bank Reconciliation:</strong> Upload or enter bank statement lines and match them to company receipts and payments.</li>
  <li><strong>Operating Expenses:</strong> Record petty cash/cash/bank expenses with receipt attachments and manager approval before posting.</li>
  <li><strong>Fixed Assets:</strong> Track vehicles, coolers, and equipment with straight-line monthly depreciation.</li>
  <li><strong>Financial Statements (<code>/admin/financial-statements</code>):</strong> View Trial Balance, Income Statement (P&amp;L), and Balance Sheet by branch or consolidated.</li>
  <li><strong>Month-End Close:</strong> Once all reconciliations balance, close and lock the fiscal period so no backdated entries can alter reported numbers.</li>
</ul>
HTML,
    ],
    [
        'num' => 13,
        'title' => 'HR & Payroll',
        'body' => <<<'HTML'
<ul>
  <li><strong>Employees:</strong> Maintain staff records, branch assignment, bank details, and active/on-leave status.</li>
  <li><strong>Attendance, Leave &amp; Shifts:</strong> Record daily attendance, approve leave requests, and manage warehouse/driver shift schedules.</li>
  <li><strong>Monthly Payroll Run:</strong> Calculates gross pay, progressive Ethiopian income tax, employee pension (7%), employer pension (11%), loan/advance deductions, and shortage recoveries. Requires separate maker/checker approval before posting to Finance.</li>
  <li><strong>Employee Self-Service:</strong> Staff can view only their own posted payslips via <code>/api/field/v1/hr/my-payslips</code>.</li>
  <li><strong>Safety &amp; Licences (<code>/admin/hr-dashboard</code>):</strong> Tracks driver/forklift licence expiries, PPE issues, training, and fire drills. Expired licences block dispatch automatically.</li>
</ol>
HTML,
    ],
    [
        'num' => 14,
        'title' => 'Fleet Management',
        'body' => <<<'HTML'
<ul>
  <li><strong>Vehicle Register &amp; Expiry Board (<code>/admin/fleet-operations</code>):</strong> Tracks all vehicles, odometer readings, and raises alerts at <strong>30, 14, and 7 days</strong> before insurance or roadworthiness expiry. Expired documents block dispatch.</li>
  <li><strong>Fuel &amp; Odometer Tracking:</strong> Flags inconsistent odometer readings (lower than previous) and abnormal fuel economy (more than &plusmn;30% from the rolling average).</li>
  <li><strong>Maintenance Plans &amp; Work Orders:</strong> Schedule preventive services by km or days. Starting a work order sets the vehicle to <em>maintenance</em> so it cannot be dispatched; completing it logs labour/parts cost and restores the vehicle to <em>active</em>.</li>
  <li><strong>Incidents:</strong> Record accidents, breakdowns, or theft (police report reference is mandatory for accidents and theft).</li>
  <li><strong>Cost Dashboard (<code>/admin/fleet-cost-dashboard</code>):</strong> Compares <em>depot</em> (0.00 vehicle cost) vs <em>van</em> and <em>delivery</em> channels, showing <code>L/100km</code>, cost per trip, and cost per case delivered.</li>
</ul>
HTML,
    ],
    [
        'num' => 15,
        'title' => 'Reports, Owner Dashboard & Printing Forms',
        'body' => <<<'HTML'
<h3>15.1 Owner Dashboard (<code>/admin/owner-dashboard</code>)</h3>
<p>Gives the Owner/GM an instant view of both branches or consolidated: sales vs previous period, cash &amp; bank position, stock value, receivables &amp; overdue, empties exposure, open claims, pending approvals/deviations, and 5 KPI scorecards (count accuracy 99%, breakage 0.5%, FEFO 100%, GRN timeliness 95%, empties variance 1%).</p>
<h3>15.2 Using the 57 Reports (<code>/admin/reports</code>)</h3>
<ol>
  <li>Pick a report from the dropdown (Operations, Sales, Credit, Empties, Finance, HR &amp; Fleet, or Control).</li>
  <li>Set your <strong>Date From / Date To</strong> and branch scope.</li>
  <li>Click <strong>Export Excel</strong> or <strong>Export PDF</strong>. Very large reports (&gt; 93 days) run in the background and send you a notification when ready.</li>
  <li><em>Permissions:</em> Cost and margin columns are only visible to users with the <code>view_cost</code> permission.</li>
</ol>
<h3>15.3 Scheduled Email Reports</h3>
<p>Daily, weekly, and monthly reports can be emailed automatically (e.g. weekly near-expiry list to Sales and monthly KPI pack to the Owner).</p>
<h3>15.4 Printing Official Forms (26 PDF Templates)</h3>
<p>Every major business document (PO, GRN, Gate Pass, Blind Count Sheet, Destruction Certificate, Dispatch Sheet, Customer Invoice, Van Settlement, Day Closing Sheet, Payslip, Vehicle Inspection, etc.) prints to A4 PDF with the <strong>Haji Buno OCCD</strong> header, document number, <strong>deep-link QR code</strong>, signature blocks, and page numbers (<code>Page x of y</code>).</p>
<p><strong>Reprints:</strong> Posted documents print from frozen data so numbers never change. Every reprint after Copy #1 automatically displays a visible red <strong>COPY</strong> watermark and increments the print counter.</p>
HTML,
    ],
    [
        'num' => 16,
        'title' => 'Common Rules, Troubleshooting & Quick Reference',
        'body' => <<<'HTML'
<table>
  <thead><tr><th>Message / Situation</th><th>Why It Happened</th><th>What To Do</th></tr></thead>
  <tbody>
    <tr><td>“Separation of duties violation”</td><td>You tried to approve/sign a document you already created or signed</td><td>Ask a second authorized colleague to perform the approval</td></tr>
    <tr><td>“Gate-out is blocked”</td><td>Pre-trip inspection failed, seal missing, or payment/credit not cleared</td><td>Fix the failed inspection item (or clear payment) and re-check</td></tr>
    <tr><td>“Customer is credit-blocked”</td><td>Customer has at least one overdue invoice or exceeded their limit</td><td>Collect the overdue balance or switch to Cash/Bank payment</td></tr>
    <tr><td>“FEFO override required”</td><td>A newer batch was picked while an older non-expired batch is in stock</td><td>Pick the older batch, or ask a supervisor to record an override reason</td></tr>
    <tr><td>“Document is immutable”</td><td>You tried to edit or delete a posted invoice, ledger row, or opening balance</td><td>Create a <strong>reversal</strong> or adjustment document instead</td></tr>
    <tr><td>“No CSS / styling on login”</td><td>Browser cache or assets not published after an update</td><td>Hard-refresh (<code>Ctrl+Shift+R</code>); Admin runs <code>php artisan filament:assets</code></td></tr>
  </tbody>
</table>
<h3>Daily Quick Checklist</h3>
<ul>
  <li><strong>Morning:</strong> Gate logs trucks &rarr; Pre-trip inspections &rarr; Van opening loads &rarr; Check near-expiry &amp; blocked-credit alerts.</li>
  <li><strong>Daytime:</strong> Blind GRNs &rarr; FEFO picks &rarr; Depot invoices with FS numbers &rarr; Confirm bank transfers &rarr; Log fuel receipts.</li>
  <li><strong>Evening:</strong> Van daily settlements (4-way sign-off) &rarr; Depot day closing checklist &rarr; Deposit cash &rarr; Check <code>/admin/owner-dashboard</code>.</li>
</ul>
<div class="tip"><strong>Need Help?</strong> Contact your Branch Manager or System Administrator. For technical incidents, Administrators can check <code>GET /api/health</code> and follow <code>docs/OPERATIONS.md</code>.</div>
HTML,
    ],
];

$tocHtml = '<ol class="toc">';
$bodyHtml = '';
foreach ($chapters as $ch) {
    $t = htmlspecialchars($ch['title'], ENT_QUOTES, 'UTF-8');
    $tocHtml .= "<li><strong>{$t}</strong></li>";
    $bodyHtml .= <<<HTML
    <section class="chapter">
        <div class="chapter-kicker">Chapter {$ch['num']}</div>
        <div class="chapter-title">{$t}</div>
        <div class="chapter-body">{$ch['body']}</div>
    </section>
    HTML;
}
$tocHtml .= '</ol>';

$html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Haji Buno OCCD ERP — End-User Tutorial</title>
    <style>
        @page { margin: 18mm 14mm 18mm 14mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9.5px; line-height: 1.5; color: #111827; }
        .cover { page-break-after: always; text-align: center; padding-top: 120px; }
        .cover-badge { display: inline-block; background: #b91c1c; color: #fff; font-size: 10px; font-weight: bold; padding: 5px 14px; letter-spacing: 1px; text-transform: uppercase; margin-bottom: 18px; }
        .cover h1 { font-size: 28px; color: #b91c1c; margin: 0 0 10px 0; }
        .cover h2 { font-size: 14px; font-weight: normal; color: #374151; margin: 0 0 28px 0; }
        .cover-meta { margin: 40px auto 0 auto; width: 75%; border-top: 2px solid #b91c1c; border-bottom: 1px solid #d1d5db; padding: 14px 0; font-size: 10px; color: #4b5563; line-height: 1.8; }
        .toc-page { page-break-after: always; }
        .toc-page h2 { font-size: 16px; color: #b91c1c; border-bottom: 2px solid #b91c1c; padding-bottom: 4px; }
        ol.toc { padding-left: 18px; font-size: 10px; line-height: 2; }
        .chapter { page-break-before: always; }
        .chapter-kicker { font-size: 8px; font-weight: bold; text-transform: uppercase; color: #b91c1c; letter-spacing: 1px; }
        .chapter-title { font-size: 16px; font-weight: bold; color: #111827; border-bottom: 2px solid #b91c1c; padding-bottom: 4px; margin-bottom: 10px; }
        .chapter-body h3 { font-size: 11px; color: #b91c1c; margin: 12px 0 4px 0; }
        .chapter-body p { margin: 0 0 7px 0; }
        .chapter-body ul, .chapter-body ol { margin: 0 0 7px 0; padding-left: 18px; }
        .chapter-body li { margin-bottom: 3px; }
        .chapter-body table { width: 100%; border-collapse: collapse; margin: 8px 0 12px 0; font-size: 8.5px; }
        .chapter-body thead { display: table-header-group; }
        .chapter-body tr { page-break-inside: avoid; }
        .chapter-body th, .chapter-body td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: left; vertical-align: top; }
        .chapter-body th { background: #f3f4f6; font-weight: bold; }
        .chapter-body code { font-family: Courier, monospace; font-size: 8.5px; background: #f3f4f6; padding: 1px 3px; }
        .tip { border-left: 3px solid #b91c1c; background: #fef2f2; padding: 7px 10px; margin: 10px 0; font-size: 9px; }
        .footer { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 7.5px; color: #6b7280; border-top: 1px solid #d1d5db; padding-top: 3px; }
    </style>
</head>
<body>
    <div class="footer">
        Haji Buno OCCD ERP — End-User Step-by-Step Tutorial (v1.0.0) | Generated: {$generatedAt}
    </div>

    <div class="cover">
        <div class="cover-badge">End-User Training Manual</div>
        <h1>Haji Buno OCCD ERP</h1>
        <h2>Step-by-Step Platform Tutorial<br>From First Login to Month-End Closing &amp; Reporting</h2>
        <div class="cover-meta">
            <strong>Audience:</strong> All Staff — Owner/GM, Branch Managers, Storekeepers, Cashiers,<br>
            Van Salesmen &amp; Drivers, Gate Officers, Credit, Finance, HR &amp; Fleet<br>
            <strong>Branches:</strong> Shashemene (SHA) &amp; Kofele (KOF) · Training Demo (TRN)<br>
            <strong>Currency &amp; Timezone:</strong> ETB · Africa/Addis_Ababa<br>
            <strong>Version:</strong> v1.0.0 · <strong>Generated:</strong> {$generatedAt}
        </div>
    </div>

    <div class="toc-page">
        <h2>Table of Contents</h2>
        {$tocHtml}
    </div>

    {$bodyHtml}

    <script type="text/php">
        if (isset(\$pdf)) {
            \$pdf->page_text(500, 815, "Page {PAGE_NUM} of {PAGE_COUNT}", null, 7.5, [0.35, 0.35, 0.35]);
        }
    </script>
</body>
</html>
HTML;

$options = new Options;
$options->set('defaultFont', 'Helvetica');
$options->set('isRemoteEnabled', false);
$options->set('isPhpEnabled', true);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('a4', 'portrait');
$dompdf->render();

$outPath = dirname(__DIR__).'/docs/Haji_Buno_OCCD_ERP_End_User_Tutorial.pdf';
file_put_contents($outPath, $dompdf->output());

echo "Tutorial PDF generated successfully: {$outPath}\n";
echo 'Size: '.number_format((int) filesize($outPath))." bytes\n";
