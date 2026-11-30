<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panduan Anggota · {{ config('app.name') }}</title>
    <style>
        :root { --ink: #18181b; --mute: #71717a; --line: #e4e4e7; --pri: #b45309; --bg: #fafafa; }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--ink); font: 16px/1.65 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        header { background: #fff; border-bottom: 1px solid var(--line); position: sticky; top: 0; z-index: 5; }
        header div { max-width: 40rem; margin: 0 auto; padding: .75rem 1rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; }
        header a { color: var(--pri); text-decoration: none; font-weight: 600; }
        main { max-width: 40rem; margin: 0 auto; padding: 1rem 1rem 4rem; }
        h1 { font-size: 1.6rem; line-height: 1.25; margin: 1rem 0; }
        h2 { font-size: 1.3rem; margin: 2.25rem 0 .5rem; padding-top: .5rem; scroll-margin-top: 4rem; }
        h3 { font-size: 1.05rem; margin: 1.5rem 0 .25rem; scroll-margin-top: 4rem; }
        a { color: var(--pri); }
        img { max-width: 100%; height: auto; display: block; margin: .75rem auto; border: 1px solid var(--line); border-radius: 12px; }
        ul, ol { padding-left: 1.4rem; }
        li { margin: .3rem 0; }
        code { background: #f4f4f5; padding: .1rem .35rem; border-radius: 4px; font-size: .9em; }
        hr { border: 0; border-top: 1px solid var(--line); margin: 2rem 0; }
        p { margin: .75rem 0; }
        @media print { header { display: none; } body { background: #fff; } img { max-width: 16rem; break-inside: avoid; } h2 { break-after: avoid; } }
    </style>
</head>
<body>
    <header>
        <div>
            <span>{{ config('app.name') }}</span>
            <a href="{{ url('/admin') }}">Masuk ke aplikasi</a>
        </div>
    </header>
    <main>
        {!! $html !!}
    </main>
</body>
</html>
