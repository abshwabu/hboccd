@if (! empty($photos))
    <div style="margin-top: 10px;">
        <strong>Attached Photos</strong>
        <div style="margin-top: 4px;">
            @foreach ($photos as $photo)
                <span style="display: inline-block; border: 1px solid #d1d5db; padding: 3px; margin-right: 6px; font-size: 8px;">
                    {{ $photo['label'] ?? basename((string) ($photo['path'] ?? 'photo')) }}
                </span>
            @endforeach
        </div>
    </div>
@endif
