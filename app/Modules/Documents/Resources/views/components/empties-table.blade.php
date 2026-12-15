<table class="data-table">
    <thead>
        <tr>
            <th>Returnable Item</th>
            <th>Condition</th>
            <th class="num">Cases</th>
            <th class="num">Deposit (ETB)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($empties as $row)
            <tr>
                <td>{{ $row['item'] ?? '' }}</td>
                <td>{{ strtoupper($row['condition'] ?? 'GOOD') }}</td>
                <td class="num">{{ $row['cases'] ?? 0 }}</td>
                <td class="num">{{ $row['deposit_etb'] ?? '0.00' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
