@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Vehicle Plate:</strong> {{ $data['vehicle_plate'] ?? '-' }}</td>
            <td><strong>Driver:</strong> {{ $data['driver'] ?? '-' }}</td>
            <td><strong>Odometer:</strong> {{ $data['odometer_km'] ?? 0 }} km</td>
            <td><strong>Result:</strong> {{ strtoupper($data['result'] ?? 'PENDING') }}</td>
        </tr>
    </table>

    @include('documents::components.checklist-table', ['items' => $data['checklist'] ?? []])
    @include('documents::components.photo-thumbnails', ['photos' => $data['photos'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Driver'],
            ['role' => 'Fleet / Gate Inspector'],
        ],
    ])
@endsection
