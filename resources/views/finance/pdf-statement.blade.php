<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>{{ $title }} — Haji Buno OCCD ERP</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; margin: 22px; }
        .header { border-bottom: 2px solid #b91c1c; padding-bottom: 10px; margin-bottom: 16px; }
        .brand { font-size: 14px; font-weight: 700; color: #b91c1c; letter-spacing: 0.02em; }
        .title { font-size: 16px; font-weight: 700; margin: 4px 0 2px; color: #0f172a; }
        .meta { font-size: 9px; color: #475569; }
        h3 { font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; color: #334155; margin: 14px 0 6px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f1f5f9; font-size: 9px; text-transform: uppercase; color: #334155; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .total-row td { background: #f8fafc; font-weight: 700; border-top: 1.5px solid #94a3b8; border-bottom: 1.5px solid #94a3b8; }
        .grand-box { margin-top: 10px; padding: 10px 12px; background: #fef2f2; border: 1px solid #fecaca; border-radius: 4px; font-size: 12px; font-weight: 700; }
        .footer { margin-top: 20px; font-size: 8px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">HAJI BUNO OCCD ERP — Official Coca-Cola Distributor</div>
        <div class="title">{{ $title }}</div>
        <div class="meta">{{ $subtitle }} &nbsp;|&nbsp; Scope: {{ $scope }} &nbsp;|&nbsp; Generated: {{ now()->format('Y-m-d H:i') }} &nbsp;|&nbsp; Currency: ETB</div>
    </div>

    @if ($statementType === 'trial_balance')
        <table>
            <thead>
                <tr>
                    <th style="width: 12%;">Code</th>
                    <th style="width: 38%;">Account Name</th>
                    <th style="width: 14%;">Type</th>
                    <th class="num" style="width: 12%;">Debit</th>
                    <th class="num" style="width: 12%;">Credit</th>
                    <th class="num" style="width: 12%;">Net</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['accounts'] as $acct)
                    <tr>
                        <td>{{ $acct['code'] }}</td>
                        <td>{{ $acct['name'] }}</td>
                        <td>{{ ucfirst((string) $acct['type']) }}</td>
                        <td class="num">{{ \App\Support\Rounding::formatMoney($acct['debit']) }}</td>
                        <td class="num">{{ \App\Support\Rounding::formatMoney($acct['credit']) }}</td>
                        <td class="num">{{ \App\Support\Rounding::formatMoney($acct['net']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">No posted journal entries found.</td></tr>
                @endforelse
                <tr class="total-row">
                    <td colspan="3" class="num">TOTAL</td>
                    <td class="num">{{ \App\Support\Rounding::formatMoney($report['total_debit']) }}</td>
                    <td class="num">{{ \App\Support\Rounding::formatMoney($report['total_credit']) }}</td>
                    <td class="num">{{ $report['balanced'] ? 'BALANCED' : 'MISMATCH' }}</td>
                </tr>
            </tbody>
        </table>
    @elseif ($statementType === 'income_statement')
        <h3>Revenue &amp; Income</h3>
        <table>
            <thead>
                <tr>
                    <th style="width: 16%;">Code</th>
                    <th style="width: 64%;">Account Name</th>
                    <th class="num" style="width: 20%;">Amount (ETB)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['income'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No revenue posted in this period.</td></tr>
                @endforelse
                <tr class="total-row">
                    <td colspan="2" class="num">TOTAL REVENUE</td>
                    <td class="num">{{ \App\Support\Rounding::formatMoney($report['total_income']) }}</td>
                </tr>
            </tbody>
        </table>

        <h3>Cost of Goods Sold &amp; Operating Expenses</h3>
        <table>
            <thead>
                <tr>
                    <th style="width: 16%;">Code</th>
                    <th style="width: 64%;">Account Name</th>
                    <th class="num" style="width: 20%;">Amount (ETB)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['expenses'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No expenses posted in this period.</td></tr>
                @endforelse
                <tr class="total-row">
                    <td colspan="2" class="num">TOTAL COGS &amp; EXPENSES</td>
                    <td class="num">{{ \App\Support\Rounding::formatMoney($report['total_expenses']) }}</td>
                </tr>
            </tbody>
        </table>

        <div class="grand-box">
            NET PROFIT / (LOSS): ETB {{ \App\Support\Rounding::formatMoney($report['net_profit']) }}
        </div>
    @elseif ($statementType === 'balance_sheet')
        <h3>Assets</h3>
        <table>
            <thead>
                <tr>
                    <th style="width: 16%;">Code</th>
                    <th style="width: 64%;">Asset Account</th>
                    <th class="num" style="width: 20%;">Balance (ETB)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['assets'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No asset balances recorded.</td></tr>
                @endforelse
                <tr class="total-row">
                    <td colspan="2" class="num">TOTAL ASSETS</td>
                    <td class="num">{{ \App\Support\Rounding::formatMoney($report['total_assets']) }}</td>
                </tr>
            </tbody>
        </table>

        <h3>Liabilities</h3>
        <table>
            <thead>
                <tr>
                    <th style="width: 16%;">Code</th>
                    <th style="width: 64%;">Liability Account</th>
                    <th class="num" style="width: 20%;">Balance (ETB)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['liabilities'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No liability balances recorded.</td></tr>
                @endforelse
                <tr class="total-row">
                    <td colspan="2" class="num">TOTAL LIABILITIES</td>
                    <td class="num">{{ \App\Support\Rounding::formatMoney($report['total_liabilities']) }}</td>
                </tr>
            </tbody>
        </table>

        <h3>Equity &amp; Current Period Earnings</h3>
        <table>
            <thead>
                <tr>
                    <th style="width: 16%;">Code</th>
                    <th style="width: 64%;">Equity Account</th>
                    <th class="num" style="width: 20%;">Balance (ETB)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['equity'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td>—</td>
                    <td>Current Period Earnings (Net Profit / Loss)</td>
                    <td class="num">{{ \App\Support\Rounding::formatMoney($report['current_earnings']) }}</td>
                </tr>
                <tr class="total-row">
                    <td colspan="2" class="num">TOTAL LIABILITIES &amp; EQUITY</td>
                    <td class="num">{{ \App\Support\Rounding::formatMoney($report['liabilities_and_equity']) }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <div class="footer">
        Haji Buno OCCD ERP — System-generated financial statement.
    </div>
</body>
</html>
