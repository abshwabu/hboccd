@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Gate Log Ref:</strong> {{ $data['gate_log_no'] ?? '-' }}</td>
            <td><strong>Vehicle / Plate:</strong> {{ $data['vehicle_plate'] ?? '-' }}</td>
            <td><strong>Driver:</strong> {{ $data['driver_name'] ?? '-' }}</td>
            <td><strong>PO / DN Ref:</strong> {{ $data['po_no'] ?? '-' }}</td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th>SKU / Product</th>
                <th class="num">Ordered</th>
                <th class="num">DN Qty</th>
                <th class="num">Received</th>
                <th class="num">Accepted</th>
                <th class="num">Damaged</th>
                <th>Prod Date</th>
                <th>Expiry Date</th>
                <th>Quality / Decision</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] ?? [] as $line)
                <tr>
                    <td>{{ $line['product'] ?? $line['description'] ?? '' }}</td>
                    <td class="num">{{ $line['ordered'] ?? 0 }}</td>
                    <td class="num">{{ $line['delivery_note_qty'] ?? 0 }}</td>
                    <td class="num">{{ $line['received'] ?? 0 }}</td>
                    <td class="num">{{ $line['accepted'] ?? 0 }}</td>
                    <td class="num">{{ $line['damaged'] ?? 0 }}</td>
                    <td>{{ $line['production_date'] ?? '-' }}</td>
                    <td>{{ $line['expiry_date'] ?? '-' }}</td>
                    <td>{{ $line['quality_decision'] ?? 'Accepted' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (! empty($data['empties']))
        <h4>Returnables Section</h4>
        @include('documents::components.empties-table', ['empties' => $data['empties']])
    @endif

    <div style="border: 1px solid #d1d5db; padding: 6px; margin-bottom: 10px;">
        <strong>Variance &amp; Claim Box:</strong> {{ $data['variance_claim_notes'] ?? 'No variance / claim raised.' }}
    </div>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Driver'],
            ['role' => 'Storekeeper'],
            ['role' => 'Supervisor'],
            ['role' => 'Gate Officer'],
        ],
    ])
@endsection
