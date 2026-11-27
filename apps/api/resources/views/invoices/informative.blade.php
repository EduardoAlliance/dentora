<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Factura {{ $invoice->serie }}-{{ $invoice->invoice_number }}</title>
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
        .dentists { margin-top: 16px; padding: 8px 10px; background: #f4faf9; border: 1px solid #d5e8e5; border-radius: 6px; font-size: 11px; }
        .nota { margin-top: 30px; font-size: 10px; color: #666; border-top: 1px solid #ddd; padding-top: 10px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; background: #d1fae5; font-size: 11px; }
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
                    <span class="badge">Folio {{ $invoice->serie }}-{{ $invoice->invoice_number }}</span>
                    @if ($invoice->branch)
                        <div class="muted" style="margin-top:8px;">
                            <strong>Sucursal:</strong> {{ $invoice->branch->name }}<br>
                            @if ($invoice->branch->address)
                                {{ $invoice->branch->address }}
                                @if ($invoice->branch->city) , {{ $invoice->branch->city }}@endif
                                <br>
                            @endif
                            @if ($invoice->branch->phone) Tel: {{ $invoice->branch->phone }}@endif
                        </div>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <table style="width:100%">
        <tr>
            <td style="width:60%">
                <strong>Paciente:</strong> {{ $invoice->patient?->full_name ?? '—' }}<br>
                <div class="muted">
                    @if ($invoice->patient?->curp) CURP: {{ $invoice->patient->curp }}<br>@endif
                    @if ($invoice->patient?->phone) Tel: {{ $invoice->patient->phone }}<br>@endif
                    @if ($invoice->patient?->email) Email: {{ $invoice->patient->email }}@endif
                </div>
            </td>
            <td style="text-align:right">
                <strong>Fecha:</strong> {{ ($invoice->issued_at ?? $invoice->created_at)?->format('d/m/Y H:i') }}<br>
                <strong>Estado:</strong> {{ mb_strtoupper($invoice->status) }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Concepto</th>
                <th style="width:60px">Cant.</th>
                <th style="width:110px">P. unitario</th>
                <th style="width:110px">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items ?? [] as $item)
            <tr>
                <td>{{ $item['description'] ?? '—' }}</td>
                <td>{{ $item['quantity'] ?? 0 }}</td>
                <td>$ {{ number_format($item['unit_price'] ?? 0, 2) }}</td>
                <td>$ {{ number_format(($item['quantity'] ?? 0) * ($item['unit_price'] ?? 0), 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td style="text-align:right">$ {{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
        @if ((float) $invoice->discount > 0)
        <tr><td>Descuento</td><td style="text-align:right">- $ {{ number_format((float) $invoice->discount, 2) }}</td></tr>
        @endif
        <tr><td>IVA ({{ number_format((float) $invoice->tax_rate, 2) }}%)</td><td style="text-align:right">$ {{ number_format((float) $invoice->tax_amount, 2) }}</td></tr>
        <tr class="grand"><td>Total</td><td style="text-align:right">$ {{ number_format((float) $invoice->total, 2) }}</td></tr>
    </table>

    @if ($dentists->isNotEmpty())
    <div class="dentists">
        <strong>Profesionales que atendieron al paciente:</strong><br>
        @foreach ($dentists as $dentist)
            {{ $dentist->name }}
            @if ($dentist->specialty) · {{ $dentist->specialty }}@endif
            @if ($dentist->professional_license) · Céd. Prof. {{ $dentist->professional_license }}@endif
            <br>
        @endforeach
    </div>
    @endif

    @if ($invoice->notes)
    <p class="muted"><strong>Notas:</strong> {{ $invoice->notes }}</p>
    @endif

    @if ($treatmentsWithConsumptions->isNotEmpty())
    <div class="materials" style="margin-top: 20px; page-break-inside: avoid;">
        <h3 style="font-size: 13px; color: #0f766e; border-bottom: 1px solid #d5e8e5; padding-bottom: 4px; margin-bottom: 10px;">
            Materiales utilizados
        </h3>
        <table style="width: 100%; border-collapse: collapse; font-size: 11px;">
            <thead>
                <tr style="background: #e7f5f3;">
                    <th style="border: 1px solid #ddd; padding: 6px 8px; text-align: left;">Procedimiento</th>
                    <th style="border: 1px solid #ddd; padding: 6px 8px; text-align: left;">Material</th>
                    <th style="border: 1px solid #ddd; padding: 6px 8px; text-align: center;">Cant.</th>
                    <th style="border: 1px solid #ddd; padding: 6px 8px; text-align: left;">Unidad</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($treatmentsWithConsumptions as $treatment)
                    @foreach ($treatment->consumptions as $consumption)
                    <tr>
                        <td style="border: 1px solid #ddd; padding: 6px 8px;">
                            {{ $treatment->name }}
                            @if ($treatment->tooth_number)
                                · Diente {{ $treatment->tooth_number }}
                            @endif
                        </td>
                        <td style="border: 1px solid #ddd; padding: 6px 8px;">{{ $consumption->item?->name ?? '—' }}</td>
                        <td style="border: 1px solid #ddd; padding: 6px 8px; text-align: center;">{{ $consumption->quantity }}</td>
                        <td style="border: 1px solid #ddd; padding: 6px 8px;">{{ $consumption->unit ?? '—' }}</td>
                    </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    <div class="nota">
        @if ($settings->footer_note)
            {{ $settings->footer_note }}<br><br>
        @endif
        Este documento es una factura informativa emitida por el consultorio
        (Folio {{ $invoice->serie }}-{{ $invoice->invoice_number }}). No constituye un comprobante
        fiscal CFDI ante el SAT. Para facturación fiscal solicítela en recepción.
    </div>
</body>
</html>
