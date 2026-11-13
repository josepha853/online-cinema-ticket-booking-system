<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #222; font-size: 9px; }
        h1 { font-size: 18px; margin-bottom: 4px; text-transform: capitalize; }
        p { color: #666; margin-top: 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ccc; padding: 5px; text-align: left; vertical-align: top; }
        th { background: #f0f0f0; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <h1>{{ $report }}</h1>
    <p>Generated {{ now()->format('Y-m-d H:i:s') }} UTC</p>
    @if ($limited)
        <p>PDF exports are limited to the first 1,000 rows. Use CSV for the complete result set.</p>
    @endif
    @if ($rows->isEmpty())
        <p>No data matched the selected filters.</p>
    @else
        <table>
            <thead>
                <tr>
                    @foreach (array_keys((array) $rows->first()) as $column)
                        <th>{{ str_replace('_', ' ', $column) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ((array) $row as $value)
                            <td>{{ is_scalar($value) || $value === null ? $value : json_encode($value) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
