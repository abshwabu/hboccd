@extends('documents::layouts.document')

@section('content')
    <p><strong>BLIND STOCK COUNT SHEET</strong> — Record physical count only (system quantities intentionally omitted).</p>

    <table class="data-table">
        <thead>
            <tr>
                <th>Location</th>
                <th>SKU / Product</th>
                <th>Batch</th>
                <th class="num">Physical Cases</th>
                <th class="num">Physical Loose Units</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] ?? [] as $line)
                <tr>
                    <td>{{ $line['location'] ?? '' }}</td>
                    <td>{{ $line['product'] ?? '' }}</td>
                    <td>{{ $line['batch'] ?? '' }}</td>
                    <td class="num">{{ $line['counted_cases'] ?? '' }}</td>
                    <td class="num">{{ $line['counted_loose'] ?? '' }}</td>
                    <td>{{ $line['remarks'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Counter 1'],
            ['role' => 'Counter 2 (Independent)'],
            ['role' => 'Count Supervisor'],
        ],
    ])
@endsection
