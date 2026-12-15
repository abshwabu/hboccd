@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <thead>
            <tr>
                <th>Employee</th>
                <th class="num">Gross (ETB)</th>
                <th class="num">Income Tax</th>
                <th class="num">Pension (7%)</th>
                <th class="num">Deductions</th>
                <th class="num">Net Pay (ETB)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['lines'] ?? [] as $line)
                <tr>
                    <td>{{ $line['employee'] ?? '' }}</td>
                    <td class="num">{{ $line['gross'] ?? '0.00' }}</td>
                    <td class="num">{{ $line['income_tax'] ?? '0.00' }}</td>
                    <td class="num">{{ $line['pension_employee'] ?? '0.00' }}</td>
                    <td class="num">{{ $line['other_deductions'] ?? '0.00' }}</td>
                    <td class="num">{{ $line['net_pay'] ?? '0.00' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Prepared By (HR)'],
            ['role' => 'Reviewed By (Finance)'],
            ['role' => 'Approved By (GM)'],
        ],
    ])
@endsection
