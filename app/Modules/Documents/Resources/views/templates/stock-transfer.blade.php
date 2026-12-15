@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Transfer Type:</strong> {{ strtoupper($data['type'] ?? 'LOCATION') }}</td>
            <td><strong>From:</strong> {{ $data['from_location'] ?? '-' }}</td>
            <td><strong>To:</strong> {{ $data['to_location'] ?? '-' }}</td>
        </tr>
    </table>

    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Dispatched By'],
            ['role' => 'Received By'],
            ['role' => 'Supervisor'],
        ],
    ])
@endsection
