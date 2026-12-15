@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Product / Batch:</strong> {{ $data['product'] ?? '-' }} ({{ $data['batch'] ?? '-' }})</td>
            <td><strong>Decision:</strong> {{ strtoupper($data['decision'] ?? 'PENDING') }}</td>
            <td><strong>Qty (Units):</strong> {{ $data['qty_units'] ?? 0 }}</td>
        </tr>
        <tr>
            <td colspan="3"><strong>Quality Notes:</strong> {{ $data['notes'] ?? '-' }}</td>
        </tr>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Quality & Safety Officer'],
            ['role' => 'Warehouse Manager'],
            ['role' => 'Branch Manager'],
        ],
    ])
@endsection
