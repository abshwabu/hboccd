<table class="data-table">
    <thead>
        <tr>
            <th>Item</th>
            <th class="num">Qty</th>
            <th class="num">Unit Price (ETB)</th>
            <th class="num">Total (ETB)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            <tr>
                <td>{{ $line['description'] ?? $line['name'] ?? '' }}</td>
                <td class="num">{{ $line['qty'] ?? 0 }}</td>
                <td class="num">{{ $line['unit_price'] ?? '0.00' }}</td>
                <td class="num">{{ $line['total'] ?? $line['amount'] ?? '0.00' }}</td>
            </tr>
        @endforeach
    </tbody>
    @if (! empty($totals))
        <tfoot>
            @foreach ($totals as $label => $value)
                <tr>
                    <td colspan="3" class="num">{{ $label }}</td>
                    <td class="num">ETB {{ $value }}</td>
                </tr>
            @endforeach
        </tfoot>
    @endif
</table>
