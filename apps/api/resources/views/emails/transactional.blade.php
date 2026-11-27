<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject ?? 'Notificación' }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f5f7; font-family:Arial, Helvetica, sans-serif; -webkit-font-smoothing:antialiased;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f5f7; padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background-color:#ffffff; border-radius:12px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,0.08);">

                {{-- Header con branding --}}
                <tr>
                    <td style="padding:28px 32px 20px 32px; border-bottom:1px solid #eceef1;" align="center">
                        @if (!empty($logoBase64))
                            <img src="{{ $logoBase64 }}" alt="{{ $clinicName }}" style="max-width:180px; max-height:56px; display:block; margin:0 auto 8px auto;">
                        @endif
                        <p style="margin:0; font-size:16px; font-weight:bold; color:#0f766e; letter-spacing:0.3px;">
                            {{ $clinicName }}
                        </p>
                    </td>
                </tr>

                {{-- Cuerpo --}}
                <tr>
                    <td style="padding:28px 32px;">
                        @if (!empty($greetingName))
                            <p style="margin:0 0 12px 0; font-size:16px; font-weight:bold; color:#1f2937;">
                                Hola {{ $greetingName }},
                            </p>
                        @endif

                        <p style="margin:0 0 20px 0; font-size:15px; line-height:1.6; color:#374151; white-space:pre-line;">
                            {{ $body }}
                        </p>

                        @if (!empty($actionUrl) && !empty($actionLabel))
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto;">
                                <tr>
                                    <td style="border-radius:8px; background-color:#0f766e;" align="center">
                                        <a href="{{ $actionUrl }}"
                                           style="display:inline-block; padding:12px 32px; font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none; border-radius:8px;">
                                            {{ $actionLabel }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:14px 0 0 0; font-size:12px; color:#9ca3af; text-align:center; word-break:break-all;">
                                {{ $actionUrl }}
                            </p>
                        @endif
                    </td>
                </tr>

                {{-- Footer --}}
                <tr>
                    <td style="padding:20px 32px 28px 32px; border-top:1px solid #eceef1; background-color:#fafbfc;">
                        @if (!empty($footerNote))
                            <p style="margin:0 0 8px 0; font-size:12px; line-height:1.5; color:#9ca3af; text-align:center;">
                                {{ $footerNote }}
                            </p>
                        @endif
                        <p style="margin:0 0 4px 0; font-size:12px; color:#9ca3af; text-align:center;">
                            {{ $clinicName }}
                            @if (!empty($clinicAddress)) · {{ $clinicAddress }} @endif
                        </p>
                        @if (!empty($clinicPhone) || !empty($clinicEmail))
                            <p style="margin:0; font-size:12px; color:#9ca3af; text-align:center;">
                                @if (!empty($clinicPhone)) {{ $clinicPhone }} @endif
                                @if (!empty($clinicPhone) && !empty($clinicEmail)) · @endif
                                @if (!empty($clinicEmail)) {{ $clinicEmail }} @endif
                            </p>
                        @endif
                        <p style="margin:8px 0 0 0; font-size:11px; color:#d1d5db; text-align:center;">
                            Este mensaje fue enviado de forma automática. Si no esperabas este correo, puedes ignorarlo.
                        </p>
                    </td>
                </tr>

            </table>
        </td>
    </tr>
</table>

</body>
</html>