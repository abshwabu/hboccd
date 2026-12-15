@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Payee:</strong> {{ $data['payee'] ?? '-' }}</td>
            <td><strong>Method:</strong> {{ strtoupper($data['method'] ?? 'BANK') }}</td>
            <td><strong>Bank / Ref:</strong> {{ $data['reference'] ?? '-' }}</td>
            <td class="num"><strong>Amount: ETB {{ $data['amount'] ?? '0.00' }}</strong></td>
        </tr>
        <tr>
            <td colspan="4"><strong>Description:</strong> {{ $data['description'] ?? '-' }}</td>
        </tr>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Prepared By'],
            ['role' => 'Approved By'],
            ['role' => 'Received By'],
        ],
    ])
@endsection
