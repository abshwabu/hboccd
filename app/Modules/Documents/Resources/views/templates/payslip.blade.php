@extends('documents::layouts.document')

@section('content')
    <table class="data-table">
        <tr>
            <td><strong>Employee:</strong> {{ $data['employee_name'] ?? '-' }}</td>
            <td><strong>Period:</strong> {{ $data['period'] ?? '-' }}</td>
            <td><strong>Gross Pay:</strong> ETB {{ $data['gross_pay'] ?? '0.00' }}</td>
            <td class="num"><strong>Net Pay: ETB {{ $data['net_pay'] ?? '0.00' }}</strong></td>
        </tr>
    </table>

    @include('documents::components.line-table', ['lines' => $data['lines'] ?? [], 'totals' => $data['totals'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'HR / Payroll Officer'],
            ['role' => 'Employee'],
        ],
    ])
@endsection
