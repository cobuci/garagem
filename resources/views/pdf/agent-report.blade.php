<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 30px 34px 48px; }
        body { color: #1f2937; font-family: 'DejaVu Sans', sans-serif; font-size: 10px; line-height: 1.5; }
        .brand-table, .metrics-table, .report-table { border-collapse: collapse; width: 100%; }
        .brand-mark { background: #2563eb; border-radius: 10px; color: #fff; font-size: 20px; font-weight: bold; height: 42px; text-align: center; vertical-align: middle; width: 42px; }
        .brand-name { color: #2563eb; font-size: 11px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
        .report-title { color: #111827; font-size: 22px; font-weight: bold; margin: 3px 0; }
        .muted { color: #6b7280; }
        .top-rule { background: #2563eb; height: 3px; margin: 18px 0; }
        .summary { background: #eff6ff; border-left: 3px solid #2563eb; color: #1e3a8a; margin: 16px 0; padding: 10px 12px; }
        .metrics-table { margin: 12px 0 18px; }
        .metric-cell { background: #f8fafc; border: 1px solid #e5e7eb; padding: 10px 12px; vertical-align: top; }
        .metric-label { color: #64748b; font-size: 8px; font-weight: bold; letter-spacing: .5px; text-transform: uppercase; }
        .metric-value { color: #111827; font-size: 15px; font-weight: bold; margin-top: 4px; }
        .section { margin-top: 20px; }
        .section-title { border-bottom: 1px solid #dbeafe; color: #1e3a8a; font-size: 13px; font-weight: bold; margin: 0 0 8px; padding-bottom: 5px; }
        .section-description, .paragraph { margin: 5px 0 9px; }
        .report-table { margin: 9px 0 14px; table-layout: auto; }
        .report-table thead { display: table-header-group; }
        .report-table th { background: #1f2937; color: #fff; font-size: 8px; font-weight: bold; padding: 8px 7px; text-align: left; }
        .report-table td { border-bottom: 1px solid #e5e7eb; padding: 7px; vertical-align: top; }
        .report-table tr:nth-child(even) td { background: #f8fafc; }
        .report-table tr { page-break-inside: avoid; }
        .footer { border-top: 1px solid #e5e7eb; bottom: -28px; color: #94a3b8; font-size: 8px; left: 0; padding-top: 6px; position: fixed; right: 0; text-align: center; }
    </style>
</head>
<body>
    <table class="brand-table">
        <tr>
            <td style="width: 54px;"><div class="brand-mark">G</div></td>
            <td>
                <div class="brand-name">{{ $brand }}</div>
                <h1 class="report-title">{{ $report['title'] }}</h1>
                @if(! empty($report['period']))
                    <div class="muted">{{ $report['period'] }}</div>
                @endif
            </td>
            <td class="muted" style="text-align: right; vertical-align: top; width: 185px;">{{ $generatedAt }}</td>
        </tr>
    </table>

    <div class="top-rule"></div>

    @if(! empty($report['summary']))
        <div class="summary">{{ $report['summary'] }}</div>
    @endif

    @if(! empty($report['metrics']))
        <table class="metrics-table">
            <tr>
                @foreach($report['metrics'] as $metric)
                    <td class="metric-cell" style="width: {{ 100 / count($report['metrics']) }}%;">
                        <div class="metric-label">{{ $metric['label'] }}</div>
                        <div class="metric-value">{{ $metric['value'] }}</div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    @foreach($report['sections'] as $section)
        <section class="section">
            <h2 class="section-title">{{ $section['title'] }}</h2>
            @if(! empty($section['description']))
                <p class="section-description">{{ $section['description'] }}</p>
            @endif
            @foreach($section['paragraphs'] ?? [] as $paragraph)
                <p class="paragraph">{{ $paragraph }}</p>
            @endforeach
            @if(! empty($section['headers']))
                <table class="report-table">
                    <thead>
                        <tr>
                            @foreach($section['headers'] as $header)
                                <th>{{ $header }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($section['rows'] ?? [] as $row)
                            <tr>
                                @foreach($row as $cell)
                                    <td>{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($section['headers']) }}" class="muted">Nenhum registro encontrado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </section>
    @endforeach

    <footer class="footer">{{ $brand }} · Documento preparado a partir dos dados consultados no sistema</footer>
</body>
</html>
