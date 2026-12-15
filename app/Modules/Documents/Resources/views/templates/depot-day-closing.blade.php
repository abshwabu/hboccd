@extends('documents::layouts.document')

@section('content')
    <h4>Depot End-of-Day Closing Checklist</h4>
    @include('documents::components.checklist-table', ['items' => $data['checklist'] ?? []])

    <h4>Cash &amp; Bank Summary</h4>
    @include('documents::components.variance-table', ['variances' => $data['variances'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Cashier'],
            ['role' => 'Branch Manager'],
            ['role' => 'Finance Reviewer'],
        ],
    ])
@endsection
