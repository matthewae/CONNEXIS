{{-- Colours repeat the tokens in resources/css/app.css, which PDF files cannot read. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 42pt 42pt 54pt; }
        body { font-family: helvetica, sans-serif; font-size: 9.5pt; line-height: 1.4; color: #14201f; }
        .masthead { border-bottom: 2pt solid #0e3a39; padding-bottom: 8pt; margin-bottom: 16pt; }
        .masthead td { padding: 0; border: 0; vertical-align: bottom; }
        .brand { font-size: 11pt; font-weight: bold; color: #0e3a39; }
        .meta { text-align: right; color: #556462; font-size: 8.5pt; }
        h1 { font-size: 16pt; line-height: 1.2; margin: 0 0 3pt; }
        .intro { color: #556462; margin: 0 0 14pt; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        thead tr { page-break-after: avoid; }
        th { text-align: left; font-size: 8.5pt; color: #556462; border-bottom: 1pt solid #a9b9b6; padding: 5pt 8pt 5pt 0; }
        td { border-bottom: 0.5pt solid #d3dcda; padding: 6pt 8pt 6pt 0; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .advice { color: #556462; }
        .bad { color: #b3261e; font-weight: bold; }
        .wait { color: #7a5c00; font-weight: bold; }
        .good { color: #0f5a33; }
        h2 { font-size: 11pt; margin: 16pt 0 3pt; page-break-after: avoid; }
        p { margin: 0 0 8pt; }
        .number { text-align: right; }
        td.number { white-space: nowrap; }
        th:last-child, td:last-child { padding-right: 0; }
        .mark { color: #b3261e; font-weight: bold; margin: 0 0 6pt; }
        .before td { color: #556462; }
        .sum { page-break-before: avoid; }
        .sum td { border-top: 1pt solid #0e3a39; border-bottom: 0; font-weight: bold; }
        .dense th, .dense td { padding-top: 4pt; padding-bottom: 4pt; font-size: 8.5pt; }
        .nowrap { white-space: nowrap; }
        .fixed { table-layout: fixed; }
        .days th, .days td { padding-left: 1pt; padding-right: 1pt; }
        .center { text-align: center; }
        .off { background: #edf1f0; }
        .own { page-break-after: avoid; }
        .own td { border-bottom: 0; font-weight: bold; padding-top: 6pt; }
        .own .label { font-weight: normal; }
        .detail td { padding-top: 0; padding-bottom: 4pt; border-bottom: 0; }
        .detail td:first-child { padding-left: 12pt; }
        .item { margin-top: 14pt; page-break-after: avoid; }
        .label { color: #556462; font-size: 8.5pt; }
        .facts { margin-bottom: 14pt; }
        .facts td { width: 50%; border: 0; padding: 0 12pt 0 0; }
        .totals { width: 52%; margin-left: 48%; margin-top: 6pt; page-break-inside: avoid; }
        .totals td { border: 0; padding: 3pt 0; }
        .totals .grand td { border-top: 1pt solid #0e3a39; font-size: 11pt; font-weight: bold; padding-top: 5pt; }
        .signing td { height: 23pt; }
        .signatures { margin-top: 28pt; page-break-inside: avoid; }
        .signatures td { border: 0; }
        .signatures .space { height: 46pt; }
    </style>
</head>
<body>
    @section('masthead')
    <table class="masthead">
        <tr>
            <td class="brand">
                {{ $company->name() ?: 'CONNEXIS' }}
                @if ($details = implode(', ', array_filter([$company->address(), $company->contact()])))
                    <div class="advice" style="font-size: 8.5pt; font-weight: normal">{{ $details }}</div>
                @endif
                @if ($company->taxNumber() !== '')
                    <div class="advice" style="font-size: 8.5pt; font-weight: normal">NPWP {{ $company->taxNumber() }}</div>
                @endif
            </td>
            <td class="meta">Dibuat {{ now()->translatedFormat('j F Y, H.i') }}</td>
        </tr>
    </table>
    @show

    @yield('content')
</body>
</html>
