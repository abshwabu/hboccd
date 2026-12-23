@if (auth()->check() && config('broadcasting.default') === 'reverb')
    <script>
        window.hboccdUserId = @js(auth()->id());
    </script>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/js/app.js'])
    @endif
@endif
