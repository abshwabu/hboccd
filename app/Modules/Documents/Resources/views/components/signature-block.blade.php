<table class="sig-grid">
    <tr>
        @foreach ($signatures as $sig)
            <td>
                <div class="sig-line"></div>
                <div><strong>{{ $sig['role'] ?? 'Signature' }}</strong></div>
                <div>Name: {{ $sig['name'] ?? '____________________' }}</div>
                <div>Date: {{ $sig['date'] ?? '____-__-__' }}</div>
            </td>
        @endforeach
    </tr>
</table>
