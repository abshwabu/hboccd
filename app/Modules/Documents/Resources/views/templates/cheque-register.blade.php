@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <thead>
            <tr>
                <th>Cheque No</th>
                <th>Customer / Drawer</th>
                <th>Bank</th>
                <th>Due Date</th>
                <th>Status</th>
                <th class="num">Amount (ETB)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] ?? [] as $line)
                <tr>
                    <td>{{ $line['cheque_no'] ?? '' }}</td>
                    <td>{{ $line['customer'] ?? '' }}</td>
                    <td>{{ $line['bank'] ?? '' }}</td>
                    <td>{{ $line['due_date'] ?? '' }}</td>
                    <td>{{ strtoupper($line['status'] ?? '') }}</td>
                    <td class="num">{{ $line['amount'] ?? '0.00' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Cashier'],
            ['role' => 'Finance Manager'],
        ],
    ])
@endsection
