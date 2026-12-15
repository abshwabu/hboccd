@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <thead>
            <tr>
                <th>Location</th>
                <th>SKU / Product</th>
                <th>FEFO Batch</th>
                <th>Expiry Date</th>
                <th class="num">Required Qty</th>
                <th class="num">Picked Qty</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] ?? [] as $line)
                <tr>
                    <td>{{ $line['location'] ?? '' }}</td>
                    <td>{{ $line['product'] ?? '' }}</td>
                    <td>{{ $line['batch'] ?? '' }}</td>
                    <td>{{ $line['expiry_date'] ?? '' }}</td>
                    <td class="num">{{ $line['required_qty'] ?? 0 }}</td>
                    <td class="num">{{ $line['picked_qty'] ?? 0 }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Picker'],
            ['role' => 'Checker'],
        ],
    ])
@endsection
