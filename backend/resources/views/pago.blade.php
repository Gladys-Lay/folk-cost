@php
    $moneda = fn ($n) => 'Bs '.number_format((float) $n, 2, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @if (empty($invalido) && empty($confirmar) && in_array($estado[0], ['pendiente', 'revision'], true))
        {{-- Se vuelve a cargar sola: si el taller registra el pago, el estado cambia sin tocar nada --}}
        <meta http-equiv="refresh" content="20">
    @endif
    <title>{{ empty($invalido) ? 'Pago por QR' : 'Enlace no válido' }} · {{ $negocio['nombre_negocio'] }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f5f3f0; color: #1c130d; padding: 20px 14px 32px; line-height: 1.4; }
        main { max-width: 380px; margin: 0 auto; }
        .marca { text-align: center; font-size: 13px; color: #6b5d52; margin-bottom: 12px; }
        .marca b { color: #1c130d; }
        .tarjeta { background: #fff; border: 1px solid #e5e1dc; border-radius: 16px; padding: 16px; }
        .tarjeta + .tarjeta { margin-top: 12px; }
        .banco { display: flex; align-items: center; justify-content: center; gap: 8px; font-weight: 700; font-size: 15px; }
        .banco span { display: inline-flex; width: 28px; height: 28px; border-radius: 50%; background: #1c130d; color: #e7b53c; align-items: center; justify-content: center; font-size: 13px; }
        .qr { display: block; width: 100%; max-width: 250px; margin: 12px auto 0; }
        .qr.apagado { opacity: .25; }
        .monto { text-align: center; margin-top: 10px; }
        .monto small { display: block; font-size: 12px; color: #6b5d52; }
        .monto strong { font-size: 28px; letter-spacing: -.5px; }
        .estado { display: table; margin: 8px auto 0; font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 999px; }
        .estado.pendiente { background: #fdf3d8; color: #7a5a00; }
        .estado.revision { background: #e6effb; color: #1e4f8f; }
        .estado.pagado { background: #e3f4e8; color: #1d6b37; }
        .estado.vencido { background: #f9e3e1; color: #9b2c22; }
        dl { font-size: 13px; }
        dl div { display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; border-bottom: 1px solid #f0ece8; }
        dl div:last-child { border-bottom: 0; }
        dt { color: #6b5d52; }
        dd { text-align: right; font-weight: 500; }
        .mono { font-family: ui-monospace, Consolas, monospace; }
        h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .6px; color: #6b5d52; margin-bottom: 6px; }
        .total dd { font-weight: 700; }
        .contacto { font-size: 13px; }
        .contacto p + p { margin-top: 4px; }
        .contacto a { color: #1c130d; }
        .pie { text-align: center; font-size: 11px; color: #8a7d72; margin-top: 16px; }
        .boton { display: block; width: 100%; margin-top: 14px; padding: 13px 16px; border: 0; border-radius: 12px; background: #1c130d; color: #fff; font: inherit; font-size: 15px; font-weight: 600; text-align: center; text-decoration: none; cursor: pointer; }
        .boton.claro { background: #fff; color: #1c130d; border: 1px solid #d9d3cc; margin-top: 8px; }
        .nota { font-size: 11px; color: #8a7d72; text-align: center; margin-top: 6px; }
        .exito { margin-top: 12px; border-radius: 12px; background: #e3f4e8; color: #1d6b37; padding: 12px; font-size: 13px; text-align: center; }
        .exito b { display: block; font-size: 15px; margin-bottom: 2px; }
        .falla { margin-top: 12px; border-radius: 12px; background: #f9e3e1; color: #9b2c22; padding: 12px; font-size: 13px; text-align: center; }
        .confirmar h1 { font-size: 17px; text-align: center; margin-bottom: 4px; }
        .confirmar .monto strong { font-size: 32px; }
        .aviso { text-align: center; font-size: 14px; }
        .aviso h1 { font-size: 18px; margin-bottom: 6px; }
    </style>
</head>
<body>
<main>
    <p class="marca"><b>{{ $negocio['nombre_negocio'] }}</b> · {{ $negocio['ciudad'] }}</p>

    @if (!empty($invalido))
        <section class="tarjeta aviso">
            <h1>Enlace no válido</h1>
            <p>Este código QR no corresponde a ningún pago o fue modificado. Pide uno nuevo desde tu cuenta.</p>
        </section>
    @else
        @php $urlPagar = $base.'/pagar'; @endphp

        @if ($confirmar)
            {{-- Paso 2: confirmación, como en la app del banco --}}
            <section class="tarjeta confirmar">
                <div class="banco"><span>$</span>{{ $qr['banco'] }}</div>
                <h1 style="margin-top:14px">Confirmar pago</h1>
                <div class="monto">
                    <small>{{ $d['concepto'] }}</small>
                    <strong>BOB {{ number_format($d['monto'], 2, '.', ',') }}</strong>
                </div>
                <dl style="margin-top:10px">
                    <div><dt>Para</dt><dd>{{ $qr['beneficiario'] }}</dd></div>
                    <div><dt>Cuenta</dt><dd class="mono">{{ $qr['cuenta'] }}</dd></div>
                    <div><dt>Motivo</dt><dd>{{ $qr['motivo'] }}</dd></div>
                </dl>
                <form method="post" action="{{ $urlPagar }}">
                    <button type="submit" class="boton">Confirmar y cancelar</button>
                </form>
                <a class="boton claro" href="{{ $base }}">Volver</a>
                <p class="nota">Pago simulado: no se mueve dinero real.</p>
            </section>
        @else
            <section class="tarjeta">
                <div class="banco"><span>$</span>{{ $qr['banco'] }}</div>
                <img class="qr {{ $estado[0] === 'pagado' || $vencido ? 'apagado' : '' }}" src="{{ $qr['imagen'] }}" alt="Código QR de pago">
                <div class="monto">
                    <small>{{ $d['concepto'] }}</small>
                    <strong>BOB {{ number_format($d['importe'], 2, '.', ',') }}</strong>
                </div>
                <span class="estado {{ $estado[0] }}">{{ $estado[1] }}</span>

                @if ($trx && $estado[0] === 'pagado')
                    <div class="exito"><b>Pago realizado</b>Transacción <span class="mono">{{ $trx }}</span><br>El pago llegó al taller.</div>
                @endif
                @if ($errorPago)
                    <div class="falla">{{ $errorPago }}</div>
                @endif
                @if ($pagable)
                    <a class="boton" href="{{ $base }}?paso=confirmar">Cancelar BOB {{ number_format($d['monto'], 2, '.', ',') }}</a>
                    <p class="nota">Pago simulado · cuenta de demostración</p>
                @elseif (!empty($subirComprobante))
                    <p class="nota">Escanea este QR con la app de tu banco. Después sube la foto del comprobante en tu cuenta: el taller lo verifica.</p>
                @endif
            </section>
        @endif

        @unless ($confirmar)
        <section class="tarjeta">
            <h2>Datos del pago</h2>
            <dl>
                <div><dt>Cuenta</dt><dd class="mono">{{ $qr['cuenta'] }}</dd></div>
                <div><dt>Beneficiario</dt><dd>{{ $qr['beneficiario'] }}</dd></div>
                <div><dt>Motivo</dt><dd>{{ $qr['motivo'] }}</dd></div>
                <div><dt>Vigencia</dt><dd>hasta el {{ $qr['vigencia'] }}</dd></div>
            </dl>
        </section>

        <section class="tarjeta">
            <h2>Detalle <span class="mono">{{ $d['codigo'] }}</span></h2>
            <dl>
                @foreach ($d['filas'] as $etiqueta => $valor)
                    <div><dt>{{ $etiqueta }}</dt><dd>{{ $valor }}</dd></div>
                @endforeach
            </dl>
            <p class="nota">🔒 Por tu privacidad este enlace no muestra tu nombre ni los datos de tu pedido. Míralos completos en tu cuenta.</p>
        </section>

        @if ($d['montos'])
            <section class="tarjeta">
                <h2>Montos</h2>
                <dl>
                    @foreach ($d['montos'] as $etiqueta => $valor)
                        <div class="{{ $loop->first ? 'total' : '' }}"><dt>{{ $etiqueta }}</dt><dd>{{ $moneda($valor) }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endif

        @endunless

        <section class="tarjeta contacto">
            <h2>¿Dudas?</h2>
            <p>{{ $negocio['direccion'] }}, {{ $negocio['ciudad'] }}</p>
            <p>Tel. {{ $negocio['telefono'] }} · <a href="https://wa.me/{{ preg_replace('/\D/', '', $negocio['whatsapp']) }}">WhatsApp</a></p>
            <p>{{ $negocio['horario'] }}</p>
        </section>

        <p class="pie">{{ config('folkcost.banco_demo') ? 'Pago simulado · cuenta de demostración · proyecto académico' : $negocio['nombre_negocio'] }}<br>Consultado el {{ $consultado }}</p>
    @endif
</main>
</body>
</html>
