@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Customer:</strong> {{ $data['customer'] ?? '-' }}</td>
            <td><strong>Invoice Ref:</strong> {{ $data['invoice_no'] ?? '-' }}</td>
            <td><strong>Vehicle / Driver:</strong> {{ $data['vehicle_plate'] ?? '-' }}</td>
        </tr>
    </table>

    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Delivered By (Driver)'],
            ['role' => 'Received By (Customer)'],
        ],
    ])
@endsection
