<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $result->title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111827; }
        header { border-bottom: 2px solid #b91c1c; padding-bottom: 8px; margin-bottom: 12px; }
        h1 { font-size: 16px; margin: 0 0 4px 0; }
        .meta { font-size: 9px; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: left; }
        th { background: #f3f4f6; font-weight: bold; }
        tfoot td { background: #fef2f2; font-weight: bold; }
        .num { text-align: right; }
    </style>
</head>
<body>
    <header>
        <h1>Haji Buno OCCD ERP — {{ $result->title }}</h1>
        <div class="meta">
            Scope: {{ $result->consolidated ? 'Consolidated (All Branches)' : 'Branch #'.($result->branchId ?? '-') }}
            | Generated: {{ $result->generatedAt }}
            | Currency: ETB
        </div>
    </header>

    <table>
        <thead>
            <tr>
                @foreach ($result->columns as $col)
                    <th class="{{ in_array($col->type, ['money', 'integer', 'decimal'], true) ? 'num' : '' }}">
                        {{ $col->label }}
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($result->rows as $row)
                <tr>
                    @foreach ($result->columns as $col)
                        <td class="{{ in_array($col->type, ['money', 'integer', 'decimal'], true) ? 'num' : '' }}">
                            {{ $row[$col->key] ?? '' }}
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($result->columns) }}">No records match the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
        @if ($result->summary !== [])
            <tfoot>
                <tr>
                    @foreach ($result->columns as $idx => $col)
                        <td class="{{ in_array($col->type, ['money', 'integer', 'decimal'], true) ? 'num' : '' }}">
                            @if (array_key_exists($col->key, $result->summary))
                                {{ $result->summary[$col->key] }}
                            @elseif ($idx === 0)
                                TOTAL
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
