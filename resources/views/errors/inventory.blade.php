<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $status }} · {{ $title }} | Inventario WM</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; display: grid; min-height: 100svh; place-items: center; padding: 1rem; font: 1rem/1.55 system-ui, sans-serif; background: #edf4ff; color: #172b45; }
        main { width: min(100%, 34rem); padding: clamp(1.3rem,5vw,3rem); border-radius: 1rem; border-top: .35rem solid #2563eb; background: white; }
        strong { color: #1d56bd; }
        h1 { font-size: clamp(1.5rem,5vw,2rem); line-height: 1.2; margin: 1rem 0; }
        a { display: inline-block; padding: .75rem 1.1rem; margin-top: .7rem; background: #1d4ed8; color: white; font-weight: 600; text-decoration: none; border-radius: .6rem; }
        a:focus-visible { outline: 3px solid currentColor; outline-offset: -5px; }
        @media (prefers-color-scheme: dark) {
            body { background: #0f172a; color: #f1f5f9; }
            main { background: #1e293b; }
            strong { color: #a8ceff; }
            a { background: #94bdff; color: #102442; }
        }
    </style>
</head>
<body>
    <main>
        <strong>Inventario WM · Error {{ $status }}</strong>
        <h1>{{ $title }}</h1>
        <p>{{ $detail }}</p>
        <a href="{{ route('login', [], false) }}">Volver al inicio</a>
    </main>
</body>
</html>
