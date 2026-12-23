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
        th { text-align: left; font-size: 8.5pt; color: #556462; border-bottom: 1pt solid #a9b9b6; padding: 5pt 8pt 5pt 0; }
        td { border-bottom: 0.5pt solid #d3dcda; padding: 6pt 8pt 6pt 0; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .advice { color: #556462; }
        .bad { color: #b3261e; font-weight: bold; }
        .wait { color: #7a5c00; font-weight: bold; }
        .good { color: #0f5a33; }
    </style>
</head>
<body>
    <table class="masthead">
        <tr>
            <td class="brand">CONNEXIS</td>
            <td class="meta">Dibuat {{ now()->translatedFormat('j F Y, H.i') }}</td>
        </tr>
    </table>

    @yield('content')
</body>
</html>
