@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <thead>
            <tr>
                <th>Credit Note No</th>
                <th>Claim Ref</th>
                <th>Date</th>
                <th>Status</th>
                <th class="num">Amount (ETB)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] ?? [] as $line)
                <tr>
                    <td>{{ $line['credit_note_no'] ?? '' }}</td>
                    <td>{{ $line['claim_no'] ?? '' }}</td>
                    <td>{{ $line['date'] ?? '' }}</td>
                    <td>{{ $line['status'] ?? '' }}</td>
                    <td class="num">{{ $line['amount'] ?? '0.00' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Finance Officer'],
            ['role' => 'Finance Manager'],
        ],
    ])
@endsection
