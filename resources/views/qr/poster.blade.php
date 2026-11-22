<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Kebun Komunal QR poster</title>
    <style>
        @page { size: A5 portrait; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; color: #1c1917; background: #f5f5f4; }
        .poster { width: 148mm; min-height: 210mm; margin: 0 auto; padding: 14mm 12mm; background: #fff; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6mm; }
        h1 { margin: 0; font-size: 26pt; }
        h2 { margin: 0; font-size: 15pt; font-weight: 600; color: #b45309; }
        .qr svg { width: 100mm; height: 100mm; }
        p { margin: 0; font-size: 12pt; line-height: 1.4; }
        .url { font-size: 10pt; color: #57534e; word-break: break-all; }
        .tools { text-align: center; padding: 12px; }
        .tools button { font-size: 16px; padding: 10px 20px; }
        @media print { body { background: #fff; } .tools { display: none; } .poster { min-height: 210mm; } }
    </style>
</head>
<body>
    <div class="tools"><button onclick="window.print()">Print</button></div>
    <div class="poster">
        <h1>Kebun Komunal</h1>
        <h2>Scan to check your duty and fill in the report</h2>
        <div class="qr">{!! $svg !!}</div>
        <p>Sign in once on your phone and tick <strong>Remember me</strong>.<br>Next time you scan, you are already in.</p>
        <p class="url">{{ $target }}</p>
    </div>
</body>
</html>
