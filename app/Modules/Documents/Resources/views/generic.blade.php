@extends('documents::layouts.document')

@section('content')
    @if (! empty($data['lines']) && is_array($data['lines']))
        @include('documents::components.line-table', [
            'lines' => $data['lines'],
            'totals' => $data['totals'] ?? [],
        ])
    @endif

    @if (! empty($data['empties']) && is_array($data['empties']))
        @include('documents::components.empties-table', ['empties' => $data['empties']])
    @endif

    @if (! empty($data['checklist']) && is_array($data['checklist']))
        @include('documents::components.checklist-table', ['items' => $data['checklist']])
    @endif

    @if (! empty($data['variances']) && is_array($data['variances']))
        @include('documents::components.variance-table', ['variances' => $data['variances']])
    @endif

    @if (! empty($data['photos']) && is_array($data['photos']))
        @include('documents::components.photo-thumbnails', ['photos' => $data['photos']])
    @endif

    @if (! empty($data['signatures']) && is_array($data['signatures']))
        @include('documents::components.signature-block', ['signatures' => $data['signatures']])
    @endif
@endsection
