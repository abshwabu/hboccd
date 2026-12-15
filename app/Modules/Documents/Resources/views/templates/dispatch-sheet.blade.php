@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Vehicle Plate:</strong> {{ $data['vehicle_plate'] ?? '-' }}</td>
            <td><strong>Driver / Salesman:</strong> {{ $data['driver_or_salesman'] ?? '-' }}</td>
            <td><strong>Seal Number:</strong> {{ $data['seal_no'] ?? '-' }}</td>
        </tr>
    </table>

    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])

    <div style="border: 1px solid #d1d5db; padding: 6px; margin-bottom: 10px;">
        <strong>Joint-Count Verification:</strong> Storekeeper and Driver/Salesman confirm loaded quantities and intact seal #{{ $data['seal_no'] ?? '________' }}.
    </div>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Storekeeper (Joint Count)'],
            ['role' => 'Driver / Salesman (Joint Count)'],
            ['role' => 'Gate Officer'],
        ],
    ])
@endsection
