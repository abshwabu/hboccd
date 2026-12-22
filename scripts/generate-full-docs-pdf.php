<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use League\CommonMark\GithubFlavoredMarkdownConverter;

$baseDir = dirname(__DIR__);
$converter = new GithubFlavoredMarkdownConverter([
    'html_input' => 'strip',
    'allow_unsafe_links' => false,
]);

$sections = [
    ['title' => 'Part 1: System Architecture & Engineering Standards', 'file' => 'docs/ARCHITECTURE.md'],
    ['title' => 'Part 2: Release Summary & Changelog (v1.0.0)', 'file' => 'CHANGELOG.md'],

    ['title' => 'Module 01: Core (Access, Control, Approvals, SoD & Audit)', 'file' => 'app/Modules/Core/README.md'],
    ['title' => 'Module 02: Catalog (Master Data & Price Engine)', 'file' => 'app/Modules/Catalog/README.md'],
    ['title' => 'Module 03: Parties (Customers, Suppliers, Banks, Routes & Reasons)', 'file' => 'app/Modules/Parties/README.md'],
    ['title' => 'Modules 04, 07 & 10: Warehouse (Stock, FEFO, Counts, Picking & Dispatch)', 'file' => 'app/Modules/Warehouse/README.md'],
    ['title' => 'Module 05: Purchasing (Replenishment, POs, Bottler Invoices, Claims & Payables)', 'file' => 'app/Modules/Purchasing/README.md'],
    ['title' => 'Module 06: Gate & Receiving (Checklists, Gate Log, Blind GRN & Putaway)', 'file' => 'app/Modules/Receiving/README.md'],
    ['title' => 'Module 08: Empties & Returnables (Append-Only Ledger & Reconciliation)', 'file' => 'app/Modules/Empties/README.md'],
    ['title' => 'Module 09: Depot Sales (Invoicing, Payments, Gate Passes & Day Closing)', 'file' => 'app/Modules/Sales/README.md'],
    ['title' => 'Module 11: Van & Delivery Sales (Daily Trip Flow & Settlement)', 'file' => 'app/Modules/Van/README.md'],
    ['title' => 'Module 12: Credit, Collections, Returns & Promotions', 'file' => 'app/Modules/Credit/README.md'],
    ['title' => 'Module 13: Finance & Accounting (GL, Auto-Posting, Statements & Close)', 'file' => 'app/Modules/Finance/README.md'],
    ['title' => 'Module 14: HR & Payroll (Employees, Attendance, Leave, Payroll & Safety)', 'file' => 'app/Modules/Hr/README.md'],
    ['title' => 'Module 15: Fleet (Vehicles, Fuel, Maintenance, Inspection & Cost Reports)', 'file' => 'app/Modules/Fleet/README.md'],
    ['title' => 'Module 16: Reports & Dashboards (Owner Dashboard, 57 Reports & Scheduling)', 'file' => 'app/Modules/Reporting/README.md'],
    ['title' => 'Module 17: Printable Documents (26 A4 PDF Forms, QR Codes & Print Logs)', 'file' => 'app/Modules/Documents/README.md'],
    ['title' => 'Module 18: Data Migration & Go-Live (Importers, Quality Gates & Cut-Over)', 'file' => 'app/Modules/Migration/README.md'],

    ['title' => 'Go-Live Runbook & Pilot Branch Checklist', 'file' => 'docs/GO_LIVE.md'],
    ['title' => 'Operations, Backup, Recovery & Monitoring Guide', 'file' => 'docs/OPERATIONS.md'],
    ['title' => 'Release Checklist (v1.0.0)', 'file' => 'docs/RELEASE_CHECKLIST.md'],

    ['title' => 'Quick Guide: Owner / General Manager', 'file' => 'docs/guides/owner-gm.md'],
    ['title' => 'Quick Guide: Branch Manager', 'file' => 'docs/guides/branch-manager.md'],
    ['title' => 'Quick Guide: Storekeeper & Warehouse Lead', 'file' => 'docs/guides/storekeeper-warehouse.md'],
    ['title' => 'Quick Guide: Cashier & Depot Sales', 'file' => 'docs/guides/cashier-depot-sales.md'],
    ['title' => 'Quick Guide: Van Salesman & Driver (Field PWA)', 'file' => 'docs/guides/van-salesman-driver.md'],
    ['title' => 'Quick Guide: Finance & Accountant', 'file' => 'docs/guides/finance-accountant.md'],
    ['title' => 'Quick Guide: Gate Officer', 'file' => 'docs/guides/gate-officer.md'],
    ['title' => 'Administrator Guide', 'file' => 'docs/guides/admin-guide.md'],

    ['title' => 'UAT Script: Storekeeper', 'file' => 'docs/uat/storekeeper.md'],
    ['title' => 'UAT Script: Cashier', 'file' => 'docs/uat/cashier.md'],
    ['title' => 'UAT Script: Van Salesman & Driver', 'file' => 'docs/uat/salesman.md'],
    ['title' => 'UAT Script: Supervisor / Branch Manager', 'file' => 'docs/uat/supervisor.md'],
    ['title' => 'UAT Script: Finance & Accountant', 'file' => 'docs/uat/finance.md'],
    ['title' => 'UAT Script: HR & Payroll', 'file' => 'docs/uat/hr.md'],
    ['title' => 'UAT Script: Owner / General Manager', 'file' => 'docs/uat/owner.md'],
    ['title' => 'UAT Defects Log Template', 'file' => 'docs/uat/defects-log.md'],
];

$tocHtml = '<ol class="toc">';
$bodyHtml = '';

foreach ($sections as $index => $sec) {
    $path = $baseDir.'/'.$sec['file'];
    if (! is_file($path)) {
        continue;
    }

    $markdown = (string) file_get_contents($path);
    $html = $converter->convert($markdown)->getContent();
    $num = $index + 1;
    $titleEsc = htmlspecialchars($sec['title'], ENT_QUOTES, 'UTF-8');

    $tocHtml .= "<li><strong>{$titleEsc}</strong> <span class=\"toc-file\">({$sec['file']})</span></li>";
    $bodyHtml .= <<<HTML
    <section class="chapter">
        <div class="chapter-kicker">Section {$num}</div>
        <div class="chapter-title">{$titleEsc}</div>
        <div class="chapter-body">{$html}</div>
    </section>
    HTML;
}
$tocHtml .= '</ol>';

$generatedAt = date('Y-m-d H:i').' EAT (Africa/Addis_Ababa)';

$fullHtml = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Haji Buno OCCD ERP — Complete Documentation</title>
    <style>
        @page { margin: 18mm 14mm 18mm 14mm; }
        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 9.5px;
            line-height: 1.45;
            color: #111827;
        }
        .cover {
            page-break-after: always;
            text-align: center;
            padding-top: 120px;
        }
        .cover-badge {
            display: inline-block;
            background: #b91c1c;
            color: #ffffff;
            font-size: 10px;
            font-weight: bold;
            padding: 5px 14px;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 18px;
        }
        .cover h1 {
            font-size: 28px;
            color: #b91c1c;
            margin: 0 0 10px 0;
        }
        .cover h2 {
            font-size: 15px;
            font-weight: normal;
            color: #374151;
            margin: 0 0 28px 0;
        }
        .cover-meta {
            margin: 40px auto 0 auto;
            width: 75%;
            border-top: 2px solid #b91c1c;
            border-bottom: 1px solid #d1d5db;
            padding: 14px 0;
            font-size: 10px;
            color: #4b5563;
            line-height: 1.8;
        }
        .toc-page {
            page-break-after: always;
        }
        .toc-page h2 {
            font-size: 16px;
            color: #b91c1c;
            border-bottom: 2px solid #b91c1c;
            padding-bottom: 4px;
        }
        ol.toc {
            padding-left: 18px;
            font-size: 9px;
            line-height: 1.7;
        }
        .toc-file {
            color: #6b7280;
            font-size: 8px;
        }
        .chapter {
            page-break-before: always;
        }
        .chapter-kicker {
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            color: #b91c1c;
            letter-spacing: 1px;
        }
        .chapter-title {
            font-size: 16px;
            font-weight: bold;
            color: #111827;
            border-bottom: 2px solid #b91c1c;
            padding-bottom: 4px;
            margin-bottom: 10px;
        }
        .chapter-body h1 { font-size: 13px; color: #b91c1c; margin: 12px 0 4px 0; }
        .chapter-body h2 { font-size: 11px; color: #1f2937; margin: 10px 0 4px 0; border-bottom: 1px solid #e5e7eb; padding-bottom: 2px; }
        .chapter-body h3 { font-size: 10px; color: #374151; margin: 8px 0 3px 0; }
        .chapter-body p { margin: 0 0 6px 0; }
        .chapter-body ul, .chapter-body ol { margin: 0 0 6px 0; padding-left: 16px; }
        .chapter-body li { margin-bottom: 2px; }
        .chapter-body table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 10px 0;
            font-size: 8.5px;
        }
        .chapter-body thead { display: table-header-group; }
        .chapter-body tr { page-break-inside: avoid; }
        .chapter-body th, .chapter-body td {
            border: 1px solid #d1d5db;
            padding: 4px 5px;
            text-align: left;
            vertical-align: top;
        }
        .chapter-body th {
            background: #f3f4f6;
            font-weight: bold;
        }
        .chapter-body code {
            font-family: Courier, monospace;
            font-size: 8px;
            background: #f3f4f6;
            padding: 1px 3px;
        }
        .chapter-body pre {
            font-family: Courier, monospace;
            font-size: 7.5px;
            background: #f3f4f6;
            border: 1px solid #e5e7eb;
            padding: 6px;
            white-space: pre-wrap;
            word-wrap: break-word;
            margin: 4px 0 8px 0;
        }
        .footer {
            position: fixed;
            bottom: -11mm;
            left: 0;
            right: 0;
            font-size: 7.5px;
            color: #6b7280;
            border-top: 1px solid #d1d5db;
            padding-top: 3px;
        }
    </style>
</head>
<body>
    <div class="footer">
        Haji Buno OCCD ERP — Complete System Documentation (v1.0.0) | Generated: {$generatedAt}
    </div>

    <div class="cover">
        <div class="cover-badge">Official Technical &amp; User Documentation</div>
        <h1>Haji Buno OCCD ERP</h1>
        <h2>Complete End-to-End Documentation (Modules 00–19)<br>Multi-Branch Official Coca-Cola Distributor ERP — Ethiopia</h2>
        <div class="cover-meta">
            <strong>Version:</strong> v1.0.0<br>
            <strong>Branches:</strong> Shashemene (SHA) &amp; Kofele (KOF) + Training Demo (TRN)<br>
            <strong>Stack:</strong> PHP 8.5 · Laravel 13 · MySQL 8 · Filament 3 · Vue 3 / Pinia / Dexie PWA<br>
            <strong>Currency &amp; Timezone:</strong> ETB · Africa/Addis_Ababa<br>
            <strong>Verification:</strong> 334/334 Pest Tests · Larastan Level 6 Clean · Pint Clean<br>
            <strong>Generated:</strong> {$generatedAt}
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
$dompdf->loadHtml($fullHtml);
$dompdf->setPaper('a4', 'portrait');
$dompdf->render();

$outPath = $baseDir.'/docs/Haji_Buno_OCCD_ERP_Full_Documentation.pdf';
file_put_contents($outPath, $dompdf->output());

echo "PDF generated successfully: {$outPath}\n";
echo 'Size: '.number_format((int) filesize($outPath))." bytes\n";
