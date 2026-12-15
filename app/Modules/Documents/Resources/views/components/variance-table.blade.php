<table class="data-table">
    <thead>
        <tr>
            <th>Metric / Item</th>
            <th class="num">Expected</th>
            <th class="num">Actual</th>
            <th class="num">Variance</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($variances as $row)
            <tr>
                <td>{{ $row['label'] ?? '' }}</td>
                <td class="num">{{ $row['expected'] ?? '0' }}</td>
                <td class="num">{{ $row['actual'] ?? '0' }}</td>
                <td class="num">{{ $row['variance'] ?? '0' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
