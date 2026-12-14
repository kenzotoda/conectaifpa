@php
    $text = $layout['text'];
    $qr = $layout['qr'];
    $textLeft = number_format(297 * ((float) $text['x']) / 100, 2, '.', '');
    $textTop = number_format(210 * ((float) $text['y']) / 100, 2, '.', '');
    $textWidth = number_format(297 * ((float) $text['w']) / 100, 2, '.', '');
    $textSize = number_format(\App\Services\CertificateCanvas::fontSizePt((float) $text['size']), 2, '.', '');
    $textLineHeight = number_format((float) ($text['lineHeight'] ?? 1.45), 2, '.', '');
    $textColor = (string) $text['color'];
    $textAlign = (string) $text['align'];
    $textWeight = (string) $text['weight'];
    $qrLeft = number_format(297 * ((float) $qr['x']) / 100, 2, '.', '');
    $qrTop = number_format(210 * ((float) $qr['y']) / 100, 2, '.', '');
    $qrSize = number_format(297 * ((float) $qr['size']) / 100, 2, '.', '');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 0; size: 297mm 210mm; }
        html, body { margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; color: #10233f; }
        .bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 297mm;
            height: 210mm;
        }
        .text {
            position: absolute;
            left: {{ $textLeft }}mm;
            top: {{ $textTop }}mm;
            width: {{ $textWidth }}mm;
            font-size: {{ $textSize }}pt;
            line-height: {{ $textLineHeight }};
            color: {{ $textColor }};
            text-align: {{ $textAlign }};
            font-weight: {{ $textWeight }};
        }
        .text strong { font-weight: bold; }
        .qr {
            position: absolute;
            left: {{ $qrLeft }}mm;
            top: {{ $qrTop }}mm;
            width: {{ $qrSize }}mm;
            text-align: center;
        }
        .qr img { width: {{ $qrSize }}mm; height: {{ $qrSize }}mm; }
        .qr-caption { font-size: 7pt; color: #334155; margin-top: 0.6mm; }
    </style>
</head>
<body>
<img class="bg" src="{{ $templateDataUri }}" alt="">
<div class="text">{!! $bodyHtml !!}</div>
@if(!empty($qrDataUri))
    <div class="qr">
        <img src="{{ $qrDataUri }}" alt="QR de validação">
        <div class="qr-caption">Validar</div>
    </div>
@endif
</body>
</html>
