@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Customer:</strong> {{ $data['customer'] ?? '-' }}</td>
            <td><strong>Invoice Ref:</strong> {{ $data['invoice_no'] ?? '-' }}</td>
            <td><strong>Deposit Credit:</strong> ETB {{ $data['credit_etb'] ?? '0.00' }}</td>
        </tr>
    </table>

    @include('documents::components.empties-table', ['empties' => $data['empties'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Empties Clerk'],
            ['role' => 'Customer'],
        ],
    ])
@endsection
