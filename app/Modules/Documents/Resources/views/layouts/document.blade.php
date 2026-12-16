<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $documentTitle }} — {{ $documentNumber }}</title>
    <style>
        @page { margin: 18mm 14mm 20mm 14mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #111827; margin: 0; }
        .watermark {
            position: fixed;
            top: 38%;
            left: 18%;
            font-size: 96px;
            font-weight: bold;
            color: rgba(185, 28, 28, 0.12);
            transform: rotate(-30deg);
            z-index: -1;
            letter-spacing: 12px;
        }
        .doc-header { width: 100%; border-bottom: 2px solid #b91c1c; padding-bottom: 8px; margin-bottom: 12px; }
        .doc-header td { vertical-align: top; }
        .company-name { font-size: 16px; font-weight: bold; color: #b91c1c; }
        .branch-name { font-size: 11px; color: #374151; margin-top: 2px; }
        .doc-title { font-size: 14px; font-weight: bold; text-transform: uppercase; margin-top: 6px; }
        .meta-box { text-align: right; font-size: 10px; }
        .qr-cell { width: 80px; text-align: right; }
        table.data-table { width: 100%; border-collapse: collapse; margin: 8px 0 12px 0; }
        table.data-table thead { display: table-header-group; }
        table.data-table tfoot { display: table-row-group; }
        table.data-table tr { page-break-inside: avoid; }
        table.data-table th, table.data-table td { border: 1px solid #d1d5db; padding: 5px 6px; }
        table.data-table th { background: #f3f4f6; font-weight: bold; text-align: left; }
        table.data-table tfoot td { background: #fef2f2; font-weight: bold; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .doc-footer {
            position: fixed;
            bottom: -12mm;
            left: 0;
            right: 0;
            border-top: 1px solid #d1d5db;
            padding-top: 4px;
            font-size: 8px;
            color: #4b5563;
        }
        .sig-grid { width: 100%; border-collapse: collapse; margin-top: 18px; page-break-inside: avoid; }
        .sig-grid td { width: 33%; padding: 8px 10px 4px 0; vertical-align: bottom; }
        .sig-line { border-bottom: 1px solid #111827; height: 24px; margin-bottom: 4px; }
    </style>
</head>
<body>
    @if ($isCopy)
        <div class="watermark">COPY</div>
    @endif

    <table class="doc-header">
        <tr>
            <td>
                <div class="company-name">{{ $companyName }}</div>
                <div class="branch-name">Official Coca-Cola Distributor — {{ $branchName }} Branch</div>
                <div class="doc-title">{{ $documentTitle }}</div>
            </td>
            <td class="meta-box">
                <div><strong>Document No:</strong> {{ $documentNumber }}</div>
                <div><strong>Date:</strong> {{ $documentDate }}</div>
                <div><strong>Currency:</strong> ETB</div>
                @if ($isCopy)
                    <div style="color: #b91c1c; font-weight: bold;">COPY #{{ $copyNumber }}</div>
                @endif
            </td>
            <td class="qr-cell">
                <img src="{{ $qrDataUri }}" alt="QR" width="68" height="68">
            </td>
        </tr>
    </table>

    @yield('content')

    <div class="doc-footer">
        <table style="width: 100%;">
            <tr>
                <td>Printed by: {{ $printedBy }} | Printed at: {{ $printedAt }} | Print #{{ $copyNumber }}</td>
                <td style="text-align: right;">Page <span class="pagenum">1</span></td>
            </tr>
        </table>
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $pdf->page_text(500, 815, "Page {PAGE_NUM} of {PAGE_COUNT}", null, 8, [0.3, 0.3, 0.3]);
        }
    </script>
</body>
</html>
