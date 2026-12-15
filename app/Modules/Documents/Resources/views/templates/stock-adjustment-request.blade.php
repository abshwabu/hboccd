@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Reason:</strong> {{ $data['reason'] ?? '-' }}</td>
            <td><strong>Independent Recount Ref:</strong> {{ $data['independent_recount_ref'] ?? '-' }}</td>
            <td><strong>Total Value:</strong> ETB {{ $data['total_value'] ?? '0.00' }}</td>
        </tr>
        <tr>
            <td colspan="3"><strong>Explanation &amp; Corrective Action:</strong> {{ $data['explanation'] ?? '-' }}</td>
        </tr>
    </table>

    @include('documents::components.variance-table', ['variances' => $data['variances'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Requested By'],
            ['role' => 'Branch Manager'],
            ['role' => 'General Manager'],
        ],
    ])
@endsection
