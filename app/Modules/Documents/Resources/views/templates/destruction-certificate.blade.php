@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Destruction Method:</strong> {{ $data['method'] ?? '-' }}</td>
            <td><strong>Location:</strong> {{ $data['location'] ?? '-' }}</td>
            <td><strong>Total Value Destroyed:</strong> ETB {{ $data['total_value'] ?? '0.00' }}</td>
        </tr>
    </table>

    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])
    @include('documents::components.photo-thumbnails', ['photos' => $data['photos'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Quality & Safety Officer'],
            ['role' => 'Witness 1'],
            ['role' => 'Witness 2'],
        ],
    ])
@endsection
