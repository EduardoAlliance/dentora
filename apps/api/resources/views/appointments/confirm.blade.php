<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confirmación de cita</title>
    <style>
        :root { color-scheme: light dark; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f4f5f7;
            font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
            color: #1f2937;
        }
        .card {
            background: #fff;
            border-radius: 16px;
            padding: 32px;
            max-width: 420px;
            width: 90%;
            box-shadow: 0 10px 30px rgba(0,0,0,.08);
            text-align: center;
        }
        .icon {
            width: 56px; height: 56px;
            margin: 0 auto 16px;
            border-radius: 999px;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px;
        }
        .ok { background: #dcfce7; }
        .bad { background: #fee2e2; }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { margin: 0; color: #4b5563; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon {{ $ok ? 'ok' : 'bad' }}">{{ $ok ? '✓' : '!' }}</div>
        <h1>{{ $ok ? 'Cita confirmada' : 'No se pudo confirmar' }}</h1>
        <p>{{ $message }}</p>
    </div>
</body>
</html>
