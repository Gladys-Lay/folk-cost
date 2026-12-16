{{-- Recibo de pago que se adjunta al correo del cliente (se abre en el navegador y se puede imprimir). --}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Recibo {{ $r['numero'] }} — {{ $r['negocio']['nombre'] }}</title>
<style>
  body { font-family: Arial, Helvetica, sans-serif; color: #2a1d14; background: #f5f0e8; margin: 0; padding: 24px; }
  .hoja { max-width: 720px; margin: 0 auto; background: #fff; padding: 32px; border-radius: 12px; }
  h1 { font-family: Georgia, serif; margin: 0; font-size: 26px; }
  .gris { color: #6b5a48; font-size: 12px; }
  .cab { display: flex; justify-content: space-between; border-bottom: 2px solid #1c130d; padding-bottom: 12px; gap: 16px; }
  .num { font-family: monospace; font-size: 18px; font-weight: bold; text-align: right; }
  .sello { display: inline-block; border: 1px solid #86efac; background: #f0fdf4; color: #166534; padding: 2px 8px; border-radius: 6px; font-size: 12px; }
  table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 14px; }
  th { text-align: left; font-size: 11px; text-transform: uppercase; color: #6b5a48; border-bottom: 1px solid #ddd; padding: 6px 4px; }
  td { padding: 6px 4px; border-bottom: 1px solid #f0ebe3; }
  .der { text-align: right; white-space: nowrap; }
  .total td { font-weight: bold; font-size: 16px; border: 0; }
  .garantia { margin-top: 20px; border: 2px solid #1c130d; border-radius: 8px; padding: 10px 14px; font-size: 13px; }
  .gracias { margin-top: 24px; text-align: center; color: #6b5a48; font-size: 13px; }
  @media print { body { background: #fff; padding: 0; } .hoja { border-radius: 0; } }
</style>
</head>
<body>
<div class="hoja">
  <div class="cab">
    <div>
      <h1>{{ $r['negocio']['nombre'] }}</h1>
      <div class="gris">{{ $r['negocio']['giro'] }}</div>
      <div class="gris">{{ $r['negocio']['direccion'] }} · {{ $r['negocio']['ciudad'] }}</div>
      <div class="gris">WhatsApp +{{ $r['negocio']['whatsapp'] }} · {{ $r['negocio']['correo'] }}</div>
    </div>
    <div>
      <div class="gris" style="text-align:right">RECIBO DE PAGO</div>
      <div class="num">{{ $r['numero'] }}</div>
      <div class="gris" style="text-align:right">Emitido: {{ \Illuminate\Support\Carbon::parse($r['emitido_en'])->timezone(config('folkcost.zona_horaria'))->format('d/m/Y H:i') }}</div>
      <div style="text-align:right;margin-top:4px"><span class="sello">{{ $r['pedido']['estado_nombre'] }}</span></div>
    </div>
  </div>

  <p style="font-size:14px">
    <strong>Cliente:</strong> {{ $r['cliente']['name'] ?? '' }} · {{ $r['cliente']['email'] ?? '' }} · Cel. {{ $r['cliente']['telefono'] ?? '' }}<br>
    <strong>{{ $r['pedido']['tipo'] === 'alquiler' ? 'Alquiler' : 'Confección' }}:</strong> {{ $r['pedido']['traje'] }} ({{ $r['pedido']['danza'] }})<br>
    @if ($r['pedido']['tipo'] === 'alquiler')
      <strong>Recojo:</strong> {{ \Illuminate\Support\Carbon::parse($r['pedido']['fecha_entrega'])->format('d/m/Y') }} · <strong>Devolución:</strong> {{ $r['pedido']['fecha_devolucion'] ? \Illuminate\Support\Carbon::parse($r['pedido']['fecha_devolucion'])->format('d/m/Y') : '—' }}<br>
    @else
      <strong>Entrega:</strong> {{ \Illuminate\Support\Carbon::parse($r['pedido']['fecha_entrega'])->format('d/m/Y') }}<br>
    @endif
    @if ($r['cita_en'])
      <strong>Tu cita en la tienda:</strong> {{ \Illuminate\Support\Carbon::parse($r['cita_en'])->timezone(config('folkcost.zona_horaria'))->format('d/m/Y H:i') }}
    @endif
  </p>

  <table>
    <tr><th>Talla</th><th class="der">Cantidad</th><th class="der">Precio</th><th class="der">Subtotal</th></tr>
    @foreach ($r['lineas'] as $l)
      <tr><td>{{ $l['talla'] }}</td><td class="der">{{ $l['cantidad'] }}</td><td class="der">Bs {{ number_format($l['precio'], 0, ',', '.') }}</td><td class="der">Bs {{ number_format($l['subtotal'], 0, ',', '.') }}</td></tr>
    @endforeach
    @if ($r['descuento'] > 0)
      <tr><td colspan="3" class="der">Ahorro por oferta</td><td class="der">−Bs {{ number_format($r['descuento'], 0, ',', '.') }}</td></tr>
    @endif
    @if ($r['recargo_atraso'] > 0)
      <tr><td colspan="3" class="der">Recargo por devolución atrasada</td><td class="der">+Bs {{ number_format($r['recargo_atraso'], 0, ',', '.') }}</td></tr>
    @endif
    <tr class="total"><td colspan="3" class="der">Total</td><td class="der">Bs {{ number_format($r['monto_total'] + $r['recargo_atraso'], 0, ',', '.') }}</td></tr>
  </table>

  <table>
    <tr><th>Fecha</th><th>Concepto</th><th>Método</th><th class="der">Monto</th></tr>
    @foreach ($r['pagos'] as $p)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($p['fecha'])->format('d/m/Y') }}</td><td>{{ ['adelanto' => 'Adelanto', 'saldo' => 'Saldo', 'recargo' => 'Recargo por atraso', 'otro' => 'Otro'][$p['tipo']] ?? $p['tipo'] }}</td><td>{{ ['qr' => 'Pago QR', 'efectivo' => 'Efectivo', 'transferencia' => 'Transferencia'][$p['metodo']] ?? $p['metodo'] }}</td><td class="der">Bs {{ number_format($p['monto'], 0, ',', '.') }}</td></tr>
    @endforeach
    <tr class="total"><td colspan="3" class="der">Pagado</td><td class="der">Bs {{ number_format($r['total_pagado'], 0, ',', '.') }}</td></tr>
    <tr class="total"><td colspan="3" class="der">Saldo por pagar</td><td class="der" style="color:#b91c1c">Bs {{ number_format($r['saldo'], 0, ',', '.') }}</td></tr>
  </table>

  @if (! empty($r['requisitos_recojo']))
    <div class="garantia">
      <strong>Al recoger los trajes debes dejar como garantía:</strong>
      <ul style="margin:6px 0">@foreach ($r['requisitos_recojo'] as $x)<li>{{ $x }}</li>@endforeach</ul>
      <span class="gris">Se te devuelven cuando entregues los trajes completos y en buen estado.</span>
    </div>
  @endif

  <p class="gracias">¡Gracias por usar {{ $r['negocio']['nombre'] }}! Puedes imprimir este recibo o guardarlo como PDF (Ctrl + P).</p>
</div>
</body>
</html>
