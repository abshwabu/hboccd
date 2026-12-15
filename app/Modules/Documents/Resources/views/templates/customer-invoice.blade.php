@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Customer:</strong> {{ $data['customer'] ?? 'Walk-in' }}</td>
            <td><strong>FS Number:</strong> {{ $data['fs_number'] ?? '-' }}</td>
            <td><strong>Channel:</strong> {{ strtoupper($data['channel'] ?? 'DEPOT') }}</td>
        </tr>
    </table>

    <h4>1. Full Goods</h4>
    @include('documents::components.line-table', ['lines' => $data['goods_lines'] ?? $data['lines'] ?? [], 'totals' => []])

    <h4>2. Empties Deposit &amp; 3. Empties Credit</h4>
    @include('documents::components.empties-table', ['empties' => $data['empties'] ?? []])

    <table class="data-table">
        <tr>
            <td><strong>Empties Still Owed:</strong> {{ $data['empties_still_owed'] ?? '0 cases' }}</td>
            <td><strong>Payment Method / Ref:</strong> {{ $data['payment_summary'] ?? 'Cash / Pending' }}</td>
            <td class="num"><strong>Net Payable: ETB {{ $data['net_due'] ?? '0.00' }}</strong></td>
        </tr>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Cashier'],
            ['role' => 'Customer / Collector'],
        ],
    ])
@endsection
