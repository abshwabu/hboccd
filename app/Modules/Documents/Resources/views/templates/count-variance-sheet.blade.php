@extends('documents::layouts.document')

@section('content')
    @include('documents::components.variance-table', ['variances' => $data['variances'] ?? []])

    @include('documents::components.signature-block', [
        'signatures' => $data['signatures'] ?? [
            ['role' => 'Warehouse Supervisor'],
            ['role' => 'Branch Manager'],
            ['role' => 'Finance Reviewer'],
        ],
    ])
@endsection
