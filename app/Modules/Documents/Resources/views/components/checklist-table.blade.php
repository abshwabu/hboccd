<table class="data-table">
    <thead>
        <tr>
            <th>Checklist Item</th>
            <th style="width: 80px;">Result</th>
            <th>Notes</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($items as $item)
            <tr>
                <td>{{ $item['label'] ?? $item['key'] ?? '' }}</td>
                <td>{{ ! empty($item['passed']) ? 'PASS' : 'FAIL' }}</td>
                <td>{{ $item['note'] ?? '' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
