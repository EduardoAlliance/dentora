<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Estado de cuenta</title>
    <style>
        @page { margin: 18mm; }
        * { box-sizing: border-box; }
        body { font-family: 'Helvetica Neue', Arial, sans-serif; color: #1f2937; font-size: 12px; margin: 0; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f766e; padding-bottom: 10px; margin-bottom: 14px; }
        .clinic-name { font-size: 16px; font-weight: 700; color: #0f766e; margin: 0; }
        .clinic-meta { font-size: 10px; color: #6b7280; margin: 2px 0 0; line-height: 1.4; }
        .logo { max-height: 64px; max-width: 180px; }
        h2 { font-size: 14px; margin: 0 0 8px; color: #111827; }
        .section { margin-bottom: 16px; }
        .patient-grid { display: flex; flex-wrap: wrap; gap: 8px 28px; font-size: 11px; }
        .patient-grid div { min-width: 150px; }
        .summary { display: flex; gap: 10px; flex-wrap: wrap; margin: 10px 0; }
        .summary .box { flex: 1; min-width: 120px; border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px; }
        .summary .box span { display: block; font-size: 10px; color: #6b7280; text-transform: uppercase; letter-spacing: .03em; }
        .summary .box strong { font-size: 15px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #e5e7eb; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; font-size: 10px; text-transform: uppercase; letter-spacing: .03em; color: #374151; }
        td.num, th.num { text-align: right; }
        .legend { margin-top: 18px; font-size: 10px; color: #9ca3af; border-top: 1px dashed #d1d5db; padding-top: 8px; }
        .footer { margin-top: 24px; text-align: center; font-size: 10px; color: #9ca3af; }
        .amount { font-variant-numeric: tabular-nums; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <p class="clinic-name">{{ $settings->name ?? 'Consultorio' }}</p>
            <p class="clinic-meta">
                {{ $settings->address ?? '' }}
                @if(!empty($settings->rfc))<br>RFC: {{ $settings->rfc }}@endif
                @if(!empty($settings->phone))<br>Tel: {{ $settings->phone }}@endif
                @if(!empty($settings->email))<br>{{ $settings->email }}@endif
            </p>
        </div>
        @if($logoBase64)
            <img src="{{ $logoBase64 }}" class="logo" alt="logo">
        @endif
    </div>

    <h2>Estado de cuenta</h2>

    <div class="section">
        <div class="patient-grid">
            <div><strong>Paciente:</strong> {{ $data['patient']['name'] ?? '—' }}</div>
            <div><strong>CURP:</strong> {{ $data['patient']['curp'] ?? '—' }}</div>
            <div><strong>Email:</strong> {{ $data['patient']['email'] ?? '—' }}</div>
            <div><strong>Teléfono:</strong> {{ $data['patient']['phone'] ?? '—' }}</div>
        </div>
    </div>

    <div class="summary">
        <div class="box"><span>Presupuestado</span><strong class="amount">${{ number_format($data['summary']['budgeted_pending'] ?? 0, 2) }}</strong></div>
        <div class="box"><span>Facturado</span><strong class="amount">${{ number_format($data['summary']['invoiced_total'] ?? 0, 2) }}</strong></div>
        <div class="box"><span>Pagado</span><strong class="amount">${{ number_format($data['summary']['paid_total'] ?? 0, 2) }}</strong></div>
        <div class="box"><span>Saldo</span><strong class="amount">${{ number_format($data['summary']['balance'] ?? 0, 2) }}</strong></div>
    </div>

    <div class="section">
        <h2>Facturas</h2>
        <table>
            <thead>
                <tr>
                    <th>Folio</th>
                    <th>Fecha</th>
                    <th>Estado</th>
                    <th class="num">Total</th>
                    <th class="num">Pagado</th>
                    <th class="num">Saldo</th>
                </tr>
            </thead>
            <tbody>
                @forelse($data['invoices'] as $invoice)
                    <tr>
                        <td>{{ $invoice['invoice_number'] }}</td>
                        <td>{{ isset($invoice['issued_at']) ? \Carbon\Carbon::parse($invoice['issued_at'])->format('d/m/Y') : '—' }}</td>
                        <td>{{ $invoice['status'] }}</td>
                        <td class="num amount">${{ number_format($invoice['total'], 2) }}</td>
                        <td class="num amount">${{ number_format($invoice['paid'], 2) }}</td>
                        <td class="num amount">${{ number_format($invoice['balance'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">Sin facturas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="section">
        <h2>Pagos</h2>
        @php
            $methodLabels = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'other' => 'Otro'];
        @endphp
        <table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Factura</th>
                    <th>Método</th>
                    <th>Referencia</th>
                    <th>Recibido por</th>
                    <th class="num">Monto</th>
                </tr>
            </thead>
            <tbody>
                @forelse($data['payments'] as $payment)
                    <tr>
                        <td>{{ isset($payment['paid_at']) ? \Carbon\Carbon::parse($payment['paid_at'])->format('d/m/Y H:i') : '—' }}</td>
                        <td>{{ $payment['invoice_number'] ?? '—' }}</td>
                        <td>{{ $methodLabels[$payment['method']] ?? $payment['method'] }}</td>
                        <td>{{ $payment['reference'] ?? '—' }}</td>
                        <td>{{ $payment['received_by_name'] ?? '—' }}</td>
                        <td class="num amount">${{ number_format($payment['amount'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">Sin pagos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="legend">
        Documento informativo interno, <strong>NO es CFDI</strong>. Los montos son referenciales y no tienen validez fiscal.
    </div>

    <div class="footer">
        Generado el {{ \Carbon\Carbon::now()->format('d/m/Y H:i') }}
    </div>
</body>
</html>
