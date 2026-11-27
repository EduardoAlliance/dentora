<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Presupuesto {{ $plan->id }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        .header { border-bottom: 3px solid #0f766e; padding-bottom: 12px; margin-bottom: 20px; position: relative; }
        .header table { width: 100%; }
        .header h1 { margin: 0 0 2px 0; font-size: 20px; color: #0f766e; }
        .muted { color: #555; font-size: 11px; }
        .logo { max-height: 64px; max-width: 180px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 18px; }
        table.items th, table.items td { border: 1px solid #ddd; padding: 7px 8px; text-align: left; }
        table.items th { background: #e7f5f3; }
        .totals { margin-top: 16px; margin-left: auto; width: 280px; }
        .totals td { padding: 3px 0; }
        .totals .grand { font-weight: bold; font-size: 15px; border-top: 2px solid #0f766e; padding-top: 6px; }
        .nota { margin-top: 30px; font-size: 10px; color: #666; border-top: 1px solid #ddd; padding-top: 10px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; background: #d1fae5; font-size: 11px; }
        .status-draft { background: #e5e7eb; }
        .status-proposed { background: #fef3c7; }
        .status-accepted { background: #d1fae5; }
        .status-rejected { background: #fee2e2; }
        .status-completed { background: #dbeafe; }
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
                    <span class="badge status-{{ $plan->status }}">PRESUPUESTO</span>
                    <div class="muted" style="margin-top:8px;">
                        <strong>Folio:</strong> {{ $plan->id }}<br>
                        @if ($plan->valid_until)
                            <strong>Vigencia:</strong> {{ $plan->valid_until->format('d/m/Y') }}<br>
                        @endif
                        @if ($plan->accepted_at)
                            <strong>Aceptado:</strong> {{ $plan->accepted_at->format('d/m/Y') }}
                        @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table style="width:100%">
        <tr>
            <td style="width:60%">
                <strong>Paciente:</strong> {{ $plan->patient?->full_name ?? '—' }}<br>
                <div class="muted">
                    @if ($plan->patient?->curp) CURP: {{ $plan->patient->curp }}<br>@endif
                    @if ($plan->patient?->phone) Tel: {{ $plan->patient->phone }}<br>@endif
                    @if ($plan->patient?->email) Email: {{ $plan->patient->email }}@endif
                </div>
            </td>
            <td style="text-align:right">
                <strong>Elaborado por:</strong> {{ $plan->dentist?->name ?? '—' }}<br>
                <strong>Fecha:</strong> {{ $plan->created_at?->format('d/m/Y') }}
            </td>
        </tr>
    </table>

    @if ($plan->title)
        <p><strong>{{ $plan->title }}</strong>@if ($plan->description) — {{ $plan->description }}@endif</p>
    @endif

    <table class="items">
        <thead>
            <tr>
                <th style="width:50px">Diente</th>
                <th style="width:50px">Cara</th>
                <th>Tratamiento</th>
                <th style="width:60px">Cant.</th>
                <th style="width:110px">P. unitario</th>
                <th style="width:110px">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($plan->treatments ?? [] as $treatment)
            <tr>
                <td>{{ $treatment->tooth_number ?? '—' }}</td>
                <td>{{ $treatment->surface ?? '—' }}</td>
                <td>{{ $treatment->name }}{{ $treatment->procedure ? ' ('.$treatment->procedure->name.')' : '' }}</td>
                <td>1</td>
                <td>$ {{ number_format((float) $treatment->price_mxn, 2) }}</td>
                <td>$ {{ number_format((float) $treatment->price_mxn, 2) }}</td>
            </tr>
            @empty
            <tr><td colspan="6" class="muted">Sin tratamientos registrados.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr class="grand"><td>Total estimado</td><td style="text-align:right">$ {{ number_format((float) $plan->total_estimated_mxn, 2) }}</td></tr>
    </table>

    @if ($plan->notes)
        <p class="muted"><strong>Notas:</strong> {{ $plan->notes }}</p>
    @endif

    @if ($plan->rejected_reason)
        <p class="muted"><strong>Motivo de rechazo:</strong> {{ $plan->rejected_reason }}</p>
    @endif

    <div class="nota">
        @if ($settings->footer_note)
            {{ $settings->footer_note }}<br><br>
        @endif
        Este documento es un presupuesto informativo emitido por el consultorio
        (Folio {{ $plan->id }}). No constituye un comprobante fiscal CFDI ante el SAT.
        Los precios son estimados y están sujetos a cambios según evolución del
        tratamiento. Para aceptar este presupuesto, firme y solicite su folio de aceptación.
    </div>
</body>
</html>
