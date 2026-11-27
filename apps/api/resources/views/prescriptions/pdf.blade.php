<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Receta {{ $prescription->folio }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        .header { border-bottom: 3px solid #0f766e; padding-bottom: 12px; margin-bottom: 20px; position: relative; }
        .header table { width: 100%; }
        .header h1 { margin: 0 0 2px 0; font-size: 20px; color: #0f766e; }
        .muted { color: #555; font-size: 11px; }
        .logo { max-height: 64px; max-width: 180px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; background: #d1fae5; font-size: 11px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 18px; }
        table.items th, table.items td { border: 1px solid #ddd; padding: 7px 8px; text-align: left; vertical-align: top; }
        table.items th { background: #e7f5f3; }
        .section { margin-top: 16px; }
        .sign { margin-top: 50px; border-top: 1px solid #333; width: 260px; padding-top: 6px; font-size: 11px; }
        .nota { margin-top: 30px; font-size: 10px; color: #666; border-top: 1px solid #ddd; padding-top: 10px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td style="width:70%">
                    @if ($logoBase64)
                        <img src="{{ $logoBase64 }}" alt="Logo" class="logo"><br>
                    @endif
                    <h1>{{ $settings->clinic_name ?? 'Dental System' }}</h1>
                    <div class="muted">
                        @if ($settings->rfc) RFC: {{ $settings->rfc }}<br>@endif
                        @if ($settings->address)
                            {{ $settings->address }}
                            @if ($settings->city || $settings->state)
                                {{ $settings->city ? ', '.$settings->city : '' }}{{ $settings->state ? ', '.$settings->state : '' }}{{ $settings->postal_code ? ' C.P. '.$settings->postal_code : '' }}
                            @endif
                            <br>
                        @endif
                        @if ($settings->phone) Tel: {{ $settings->phone }}<br>@endif
                        @if ($settings->email) {{ $settings->email }}@endif
                    </div>
                </td>
                <td style="text-align:right; vertical-align:top;">
                    <span class="badge">Folio {{ $prescription->folio }}</span>
                    <div class="muted" style="margin-top:8px;">
                        <strong>Fecha:</strong> {{ $prescription->issued_at?->format('d/m/Y H:i') ?? '—' }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table style="width:100%">
        <tr>
            <td style="width:60%">
                <strong>Paciente:</strong> {{ $prescription->patient?->full_name ?? '—' }}<br>
                <div class="muted">
                    @if ($prescription->patient?->curp) CURP: {{ $prescription->patient->curp }}<br>@endif
                    @if ($prescription->patient?->phone) Tel: {{ $prescription->patient->phone }}<br>@endif
                    @if ($prescription->patient?->email) Email: {{ $prescription->patient->email }}@endif
                </div>
            </td>
            <td style="text-align:right">
                <strong>Dentista:</strong> {{ $prescription->dentist?->name ?? '—' }}<br>
                <div class="muted">
                    @if ($prescription->dentist?->specialty) {{ $prescription->dentist->specialty }}<br>@endif
                    @if ($prescription->dentist?->professional_license) Céd. Prof. {{ $prescription->dentist->professional_license }}@endif
                </div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Fármaco</th>
                <th style="width:110px">Dosis</th>
                <th style="width:120px">Frecuencia</th>
                <th style="width:100px">Duración</th>
                <th>Indicaciones</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($prescription->items ?? [] as $item)
            <tr>
                <td>{{ $item['drug'] ?? '—' }}</td>
                <td>{{ $item['dose'] ?? '—' }}</td>
                <td>{{ $item['frequency'] ?? '—' }}</td>
                <td>{{ $item['duration'] ?? '—' }}</td>
                <td>{{ $item['instructions'] ?? '—' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    @if ($prescription->notes)
    <div class="section muted">
        <strong>Notas:</strong> {{ $prescription->notes }}
    </div>
    @endif

    <div class="sign">
        {{ $prescription->dentist?->name ?? '' }}<br>
        @if ($prescription->dentist?->professional_license) Céd. Prof. {{ $prescription->dentist->professional_license }}@endif
    </div>

    <div class="nota">
        @if ($settings->footer_note)
            {{ $settings->footer_note }}<br><br>
        @endif
        Documento informativo de prescripción (Folio {{ $prescription->folio }}).
        No sustituye la valoración médica. Conserve este documento.
    </div>
</body>
</html>
