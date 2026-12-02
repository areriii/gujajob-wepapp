<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <style>
        @font-face { font-family: 'ReportThai'; src: url('{{ $fontRegular }}') format('truetype'); font-weight: normal; font-style: normal; }
        @font-face { font-family: 'ReportThai'; src: url('{{ $fontBold }}') format('truetype'); font-weight: bold; font-style: normal; }
        @page { margin: 14px 16px 26px 16px; }
        body { font-family: 'ReportThai', sans-serif; font-size: {{ $fontSize }}; color: #111827; line-height: 1.05; }
        h1 { margin: 0 0 2px 0; font-size: {{ $titleSize }}; }
        .meta { margin: 0 0 8px 0; color: #4b5563; font-size: {{ $metaSize }}; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 0.5px solid #9ca3af; padding: 1px 3px; vertical-align: top; }
        th { background: #e5edf7; font-weight: bold; text-align: left; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        td.num { text-align: right; }
        .sql { margin: 0 0 8px 0; padding: 5px 7px; border: 0.5px solid #cbd5e1; background: #f6f8fb;
               font-family: Courier, monospace; font-size: {{ $metaSize }}; white-space: pre-wrap; }
        .footer { position: fixed; bottom: -18px; left: 0; right: 0; text-align: center; color: #6b7280; font-size: {{ $metaSize }}; }
    </style>
</head>
<body>
    <div class="footer">หน้า <span class="pagenum"></span></div>

    <h1>{{ $title }}</h1>
    <p class="meta">{{ $subtitle }}</p>

    @isset($sql)
        <pre class="sql">{{ $sql }}</pre>
    @endisset

    <table>
        <thead>
            <tr>@foreach ($columns as $c)<th>{{ $c }}</th>@endforeach</tr>
        </thead>
        <tbody>
            @foreach ($rows as $r)
                <tr>
                    @foreach ($columns as $c)
                        <td class="{{ $numeric[$c] ? 'num' : '' }}">{{ $r[$c] }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
