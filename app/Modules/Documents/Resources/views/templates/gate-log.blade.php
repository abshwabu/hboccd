@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <thead>
            <tr>
                <th>Entry No</th>
                <th>Direction</th>
                <th>Vehicle Plate</th>
                <th>Driver</th>
                <th>Seal No</th>
                <th>Time In / Out</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] ?? [] as $line)
                <tr>
                    <td>{{ $line['entry_no'] ?? '' }}</td>
                    <td>{{ strtoupper($line['direction'] ?? '') }}</td>
                    <td>{{ $line['plate'] ?? '' }}</td>
                    <td>{{ $line['driver'] ?? '' }}</td>
                    <td>{{ $line['seal_no'] ?? '-' }}</td>
                    <td>{{ $line['timestamp'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Gate Officer'],
            ['role' => 'Security Supervisor'],
        ],
    ])
@endsection
