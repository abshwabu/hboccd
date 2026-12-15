@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Customer:</strong> {{ $data['customer'] ?? '-' }}</td>
            <td><strong>AR Balance:</strong> ETB {{ $data['ar_balance'] ?? '0.00' }}</td>
            <td><strong>Empties Balance:</strong> {{ $data['empties_balance'] ?? '0 cases (ETB 0.00)' }}</td>
        </tr>
    </table>

    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Credit Controller'],
            ['role' => 'Customer Acknowledgement'],
        ],
    ])
@endsection
