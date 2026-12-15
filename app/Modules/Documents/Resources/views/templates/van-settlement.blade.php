@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Trip No:</strong> {{ $data['trip_no'] ?? $documentNumber }}</td>
            <td><strong>Salesman:</strong> {{ $data['salesman'] ?? '-' }}</td>
            <td><strong>Vehicle:</strong> {{ $data['vehicle'] ?? '-' }}</td>
            <td><strong>Route:</strong> {{ $data['route'] ?? '-' }}</td>
        </tr>
    </table>

    <h4>1. Stock Section (Load + Top-ups - Breakage - Return = Sold)</h4>
    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])

    <h4>2. Empties Section</h4>
    @include('documents::components.empties-table', ['empties' => $data['empties'] ?? []])

    <h4>3. Cash, Bank &amp; Documents Reconciliation</h4>
    @include('documents::components.variance-table', ['variances' => $data['variances'] ?? []])

    <div style="border: 1px solid #d1d5db; padding: 6px; margin-bottom: 10px;">
        <strong>Variance Explanation:</strong> {{ $data['variance_explanation'] ?? 'Balanced / No variance.' }}
    </div>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Salesman'],
            ['role' => 'Storekeeper'],
            ['role' => 'Cashier'],
            ['role' => 'Supervisor'],
        ],
    ])
@endsection
