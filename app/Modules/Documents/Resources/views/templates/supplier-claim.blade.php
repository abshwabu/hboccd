@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Supplier:</strong> {{ $data['supplier'] ?? '-' }}</td>
            <td><strong>GRN / Invoice Ref:</strong> {{ $data['reference_no'] ?? '-' }}</td>
            <td><strong>Claim Amount:</strong> ETB {{ $data['amount'] ?? '0.00' }}</td>
        </tr>
        <tr>
            <td colspan="3"><strong>Reason / Discrepancy:</strong> {{ $data['reason'] ?? '-' }}</td>
        </tr>
    </table>

    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])
    @include('documents::components.photo-thumbnails', ['photos' => $data['photos'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Prepared By'],
            ['role' => 'Branch Manager'],
            ['role' => 'Supplier Representative'],
        ],
    ])
@endsection
