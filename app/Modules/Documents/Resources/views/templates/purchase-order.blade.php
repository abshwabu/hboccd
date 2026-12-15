@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Supplier:</strong> {{ $data['supplier'] ?? '-' }}</td>
            <td><strong>Load No:</strong> {{ $data['load_no'] ?? '-' }}</td>
            <td><strong>Fiscal Invoice No:</strong> {{ $data['fiscal_invoice_no'] ?? '-' }}</td>
        </tr>
        <tr>
            <td><strong>Arrival Date:</strong> {{ $data['arrival_date'] ?? '-' }}</td>
            <td><strong>Delivery Location:</strong> {{ $data['delivery_location'] ?? '-' }}</td>
            <td><strong>Plant:</strong> {{ $data['plant'] ?? '-' }}</td>
        </tr>
        <tr>
            <td colspan="3"><strong>Prepared By:</strong> {{ $data['prepared_by'] ?? '-' }}</td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th>Code</th>
                <th>Product</th>
                <th>UOM</th>
                <th class="num">Qty</th>
                <th class="num">Unit Price (ETB)</th>
                <th class="num">Total (ETB)</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] ?? [] as $line)
                <tr>
                    <td>{{ $line['code'] ?? '' }}</td>
                    <td>{{ $line['product'] ?? $line['description'] ?? '' }}</td>
                    <td>{{ $line['uom'] ?? 'Case' }}</td>
                    <td class="num">{{ $line['qty'] ?? 0 }}</td>
                    <td class="num">{{ $line['unit_price'] ?? '0.0000' }}</td>
                    <td class="num">{{ $line['total'] ?? '0.00' }}</td>
                    <td>{{ $line['remarks'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (! empty($data['empties']))
        <h4>Empties to Return</h4>
        @include('documents::components.empties-table', ['empties' => $data['empties']])
    @endif

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Prepared By'],
            ['role' => 'Checked By'],
            ['role' => 'Approved By'],
        ],
    ])
@endsection
