<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @@page { margin: 26px 22px 30px 22px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8px; color: #111827; }
        h1 { font-size: 15px; margin: 0 0 6px 0; }
        .meta { color: #4b5563; margin-bottom: 8px; line-height: 1.6; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #1f2937; color: #ffffff; text-align: left; padding: 4px 5px; font-size: 8px; }
        td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .right { text-align: right; }
        .summary { margin-bottom: 10px; width: auto; }
        .summary td { border: 1px solid #d1d5db; padding: 3px 8px; }
        .summary td.label { background: #f3f4f6; font-weight: bold; }
        .empty { text-align: center; color: #6b7280; padding: 14px; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>

    <div class="meta">
        @foreach ($meta as $label => $value)
            <b>{{ $label }}:</b> {{ $value }}@if (! $loop->last) &nbsp;&nbsp;|&nbsp;&nbsp; @endif
        @endforeach
    </div>

    @if (count($summary) > 0)
        <table class="summary">
            @foreach ($summary as $label => $value)
                <tr>
                    <td class="label">{{ $label }}</td>
                    <td class="right">{{ $value }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th @if ($column['right']) class="right" @endif>{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $index => $cell)
                        <td @if ($columns[$index]['right']) class="right" @endif>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ count($columns) }}">Bu filtrelerle kayıt bulunamadı.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
