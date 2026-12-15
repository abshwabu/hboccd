@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Customer / Vehicle:</strong> {{ $data['party'] ?? '-' }}</td>
            <td><strong>Invoice / Dispatch Ref:</strong> {{ $data['reference_no'] ?? '-' }}</td>
            <td><strong>Release Status:</strong> {{ strtoupper($data['status'] ?? 'AUTHORIZED') }}</td>
        </tr>
    </table>

    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Storekeeper'],
            ['role' => 'Gate Officer'],
            ['role' => 'Driver / Collector'],
        ],
    ])
@endsection
