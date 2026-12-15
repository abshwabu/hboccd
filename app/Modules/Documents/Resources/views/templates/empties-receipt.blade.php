@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Received From:</strong> {{ $data['received_from'] ?? '-' }}</td>
            <td><strong>Reference:</strong> {{ $data['reference'] ?? '-' }}</td>
            <td><strong>Vehicle / Route:</strong> {{ $data['vehicle_or_route'] ?? '-' }}</td>
        </tr>
        <tr>
            <td><strong>Date &amp; Time:</strong> {{ $data['received_at'] ?? $documentDate }}</td>
            <td colspan="2"><strong>Balance After:</strong> {{ $data['balance_after'] ?? '0 cases (ETB 0.00)' }}</td>
        </tr>
    </table>

    @include('documents::components.empties-table', ['empties' => $data['empties'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Empties Clerk'],
            ['role' => 'Customer / Driver'],
            ['role' => 'Supervisor'],
        ],
    ])
@endsection
