{{ $clinicName }}

@if (!empty($greetingName))
Hola {{ $greetingName }},

@endif
{{ $body }}

@if (!empty($actionUrl) && !empty($actionLabel))
{{ $actionLabel }}: {{ $actionUrl }}

@endif
@if (!empty($footerNote))
{{ $footerNote }}

@endif
{{ $clinicName }}
@if (!empty($clinicAddress))
{{ $clinicAddress }}
@endif
@if (!empty($clinicPhone))
{{ $clinicPhone }}
@endif
@if (!empty($clinicEmail))
{{ $clinicEmail }}
@endif