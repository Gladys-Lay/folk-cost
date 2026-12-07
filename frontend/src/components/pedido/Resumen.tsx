import { bs, fecha, METODOS, nombreSalida, num, TIPOS_PAGO } from "../../lib/formato"
import type { Pedido } from "../../lib/tipos"
import { Tabla, td, th } from "../ui"

/** Cálculo del pedido: alquiler = precio por salida · confección = materiales + mano de obra + utilidad (+30 % grupo pequeño) ± ajuste. */
export function DesglosePedido({ pedido }: { pedido: Pedido }) {
  return (
    <>
      {pedido.tipo === "confeccion" && pedido.detalles && pedido.detalles.length > 0 && (
        <Tabla>
          <thead><tr><th className={th}>Componente</th><th className={th}>Material elegido</th><th className={`${th} text-right`}>Por prenda</th><th className={`${th} text-right`}>Subtotal</th></tr></thead>
          <tbody className="divide-y divide-gray-100">
            {pedido.detalles.map((d) => (
              <tr key={d.id}>
                <td className={td}>{d.componente}</td>
                <td className={td}>{d.material.nombre}</td>
                <td className={`${td} text-right tabular-nums`}>{num(d.cantidad)} {d.material.unidad}</td>
                <td className={`${td} text-right tabular-nums`}>{bs(d.subtotal)}</td>
              </tr>
            ))}
          </tbody>
        </Tabla>
      )}
      <dl className="ml-auto mt-4 max-w-sm space-y-1.5 px-4 pb-4 text-sm">
        {pedido.tipo === "alquiler" ? (
          <>
            <div className="flex justify-between"><dt className="text-gray-600">Alquiler {nombreSalida(pedido.salida ?? 1).toLowerCase()}</dt><dd className="tabular-nums">{bs(pedido.precio_flete)}</dd></div>
            {pedido.precios_tallas && Object.entries(pedido.tallas).map(([t, n]) => (
              <div key={t} className="flex justify-between text-gray-600"><dt>Talla {t} × {n} ({bs(pedido.precios_tallas?.[t])} c/u)</dt><dd className="tabular-nums">{bs((pedido.precios_tallas?.[t] ?? 0) * n)}</dd></div>
            ))}
            {(pedido.descuento ?? 0) > 0 && <div className="flex justify-between text-green-700"><dt>Ahorro por oferta</dt><dd className="tabular-nums">−{bs(pedido.descuento)}</dd></div>}
          </>
        ) : <>
          <div className="flex justify-between"><dt className="text-gray-600">Materiales</dt><dd className="tabular-nums">{bs(pedido.costo_materiales)}</dd></div>
          <div className="flex justify-between"><dt className="text-gray-600">Mano de obra</dt><dd className="tabular-nums">{bs(pedido.costo_mano_obra)}</dd></div>
          <div className="flex justify-between"><dt className="text-gray-600">Utilidad del taller</dt><dd className="tabular-nums">{bs(Math.round((pedido.precio_unitario - pedido.costo_materiales - pedido.costo_mano_obra - pedido.recargo_grupo - pedido.ajuste) * 100) / 100)}</dd></div>
          {pedido.recargo_grupo > 0 && <div className="flex justify-between"><dt className="text-gray-600">Recargo grupo pequeño</dt><dd className="tabular-nums">{bs(pedido.recargo_grupo)}</dd></div>}
          {pedido.ajuste !== 0 && <div className="flex justify-between"><dt className="text-gray-600">{pedido.ajuste < 0 ? "Descuento del taller" : "Ajuste del taller"}</dt><dd className="tabular-nums">{bs(pedido.ajuste)}</dd></div>}
        </>}
        {!pedido.precios_tallas && <div className="flex justify-between border-t border-gray-100 pt-1.5"><dt>Por prenda</dt><dd className="tabular-nums">{bs(pedido.precio_unitario)}</dd></div>}
        {(pedido.recargo_atraso ?? 0) > 0 && <div className="flex justify-between text-red-700"><dt>Recargo por devolución atrasada</dt><dd className="tabular-nums">+{bs(pedido.recargo_atraso)}</dd></div>}
        <div className="flex justify-between border-t border-gray-100 pt-1.5 font-semibold"><dt>Total ({pedido.cantidad} prendas)</dt><dd className="tabular-nums">{bs(pedido.monto_total)}</dd></div>
      </dl>
    </>
  )
}

export function EstadoCuenta({ pedido }: { pedido: Pedido }) {
  const adelanto = (pedido.pagos ?? []).filter((p) => p.tipo === "adelanto").reduce((s, p) => s + p.monto, 0)
  return (
    <div>
      <dl className="space-y-1.5 text-sm">
        <div className="flex justify-between"><dt className="text-gray-600">Total</dt><dd className="tabular-nums">{bs(pedido.monto_total)}</dd></div>
        <div className="flex justify-between"><dt className="text-gray-600">Adelanto de reserva</dt><dd className="tabular-nums text-emerald-700">{bs(adelanto)}</dd></div>
        <div className="flex justify-between"><dt className="text-gray-600">Total cobrado</dt><dd className="tabular-nums text-emerald-700">{bs(pedido.total_pagado)}</dd></div>
        <div className="flex justify-between border-t border-gray-100 pt-1.5 font-semibold"><dt>Saldo</dt><dd className={`tabular-nums ${pedido.saldo > 0 && pedido.estado !== "cancelado" ? "text-amber-700" : ""}`}>{bs(pedido.estado === "cancelado" ? 0 : pedido.saldo)}</dd></div>
      </dl>
      {pedido.pagos && pedido.pagos.length > 0 && (
        <ul className="mt-4 divide-y divide-gray-100 text-sm">
          {pedido.pagos.map((p) => (
            <li key={p.id} className="flex justify-between gap-3 py-2">
              <span className="text-gray-600"><span className="font-medium text-gray-800">{TIPOS_PAGO[p.tipo]}</span> · {fecha(p.fecha_pago)} · {METODOS[p.metodo]}{p.referencia ? ` · ${p.referencia}` : ""}</span>
              <span className="tabular-nums font-medium">{bs(p.monto)}</span>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
