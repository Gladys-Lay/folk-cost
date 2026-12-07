import { fechaHora } from "../../lib/formato"
import type { Pedido } from "../../lib/tipos"

/*
  Seguimiento para el cliente: avanza con lo que él mismo va haciendo
  (solicitar → confirmar con el código → pagar el adelanto → reservar la cita → recoger → devolver).
  En confección, después del adelanto sigue lo que hace el taller (confección → listo → entrega).
*/
interface Paso { titulo: string; hecho: boolean; cuando?: string | null; ayuda: string }

export function pasosDe(p: Pedido): Paso[] {
  const pagado = p.total_pagado > 0 || !["pendiente", "cancelado"].includes(p.estado)
  const recogido = ["entregado", "devuelto"].includes(p.estado)
  if (p.tipo === "confeccion") {
    const enTaller = ["en_confeccion", "listo", "entregado"].includes(p.estado)
    return [
      { titulo: "Solicitud enviada", hecho: true, cuando: p.created_at, ayuda: "Registraste tu pedido de confección." },
      { titulo: "Adelanto pagado", hecho: pagado, cuando: p.reservado_en, ayuda: "Paga el adelanto con el QR para empezar." },
      { titulo: "En confección", hecho: enTaller, ayuda: "El taller está confeccionando tus trajes." },
      { titulo: "Listo para recoger", hecho: ["listo", "entregado"].includes(p.estado), ayuda: "Te avisaremos cuando estén listos." },
      { titulo: "Entregado", hecho: p.estado === "entregado", cuando: p.entregado_en, ayuda: "Recoges tus trajes y pagas el saldo." },
    ]
  }
  return [
    { titulo: "Solicitud enviada", hecho: true, cuando: p.created_at, ayuda: "Registraste tu alquiler." },
    { titulo: "Reserva confirmada", hecho: Boolean(p.reserva_confirmada_en) || pagado, cuando: p.reserva_confirmada_en, ayuda: "Confirma con el código que llega a tu correo." },
    { titulo: "Comprobante enviado", hecho: Boolean(p.comprobante_en && p.comprobante_estado !== "rechazado") || pagado, cuando: p.comprobante_en, ayuda: p.comprobante_estado === "rechazado" ? "Tu comprobante fue rechazado: paga con el QR y sube el correcto." : "Paga el adelanto con el QR, sube tu comprobante y elige la hora de tu cita." },
    { titulo: "Pago verificado", hecho: pagado, cuando: p.reservado_en, ayuda: "El taller está revisando tu comprobante. Te llegará el recibo por correo." },
    { titulo: "Trajes recogidos", hecho: recogido, cuando: p.entregado_en, ayuda: "Pasa por la tienda con tu carnet y una factura de luz, agua o gas." },
    { titulo: "Trajes devueltos", hecho: p.estado === "devuelto", cuando: p.devuelto_en, ayuda: "Devuelve los trajes hasta la fecha acordada." },
  ]
}

export default function SeguimientoCliente({ pedido: p }: { pedido: Pedido }) {
  if (p.estado === "cancelado") return <p className="rounded-lg bg-gray-100 px-4 py-3 text-sm text-gray-700">Este pedido fue cancelado.</p>
  const pasos = pasosDe(p)
  const actual = pasos.findIndex((x) => !x.hecho)
  const fechaPaso = (x: Paso) => (x.cuando && x.hecho ? (x.titulo === "Cita reservada" ? `Cita: ${fechaHora(x.cuando)}` : fechaHora(x.cuando)) : null)

  return (
    <div>
      <ol className="grid gap-3 sm:gap-2" style={{ gridTemplateColumns: `repeat(${pasos.length}, minmax(0, 1fr))` }}>
        {pasos.map((x, i) => {
          const esActual = i === actual
          return (
            <li key={x.titulo} className="relative text-center">
              {i > 0 && <span className={`absolute right-1/2 top-4 h-0.5 w-full -translate-y-1/2 ${x.hecho ? "bg-marca-500" : "bg-gray-200"}`} aria-hidden="true" />}
              <span className={`relative z-10 mx-auto flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold ${x.hecho ? "bg-marca-500 text-noche-900" : esActual ? "bg-white text-marca-700 ring-2 ring-marca-500" : "bg-gray-100 text-gray-400"}`}>
                {x.hecho ? "✓" : i + 1}
              </span>
              <p className={`mt-2 hidden text-xs leading-tight sm:block ${x.hecho ? "font-semibold text-gray-900" : esActual ? "font-semibold text-marca-700" : "text-gray-400"}`}>{x.titulo}</p>
              {fechaPaso(x) && <p className="mt-0.5 hidden text-[10px] text-gray-500 sm:block">{fechaPaso(x)}</p>}
            </li>
          )
        })}
      </ol>
      {/* En celular: el nombre del paso actual debajo de los círculos */}
      <p className="mt-3 text-center text-sm font-semibold text-noche-900 sm:hidden">
        {actual >= 0 ? `Paso ${actual + 1} de ${pasos.length}: ${pasos[actual].titulo}` : "¡Pedido completado!"}
      </p>
      {actual >= 0 && (
        <p className="mt-5 rounded-lg bg-marca-50 px-4 py-2.5 text-sm text-marca-800">
          <strong>Siguiente paso:</strong> {pasos[actual].ayuda}
        </p>
      )}
      {p.atraso && (
        <p className="mt-3 rounded-lg bg-red-50 px-4 py-2 text-sm font-medium text-red-700">
          {p.atraso === "entrega" ? "La entrega está atrasada." : `La devolución está atrasada: se cobrará un recargo extra${p.recargo_atraso_estimado ? ` (Bs ${p.recargo_atraso_estimado})` : ""}.`}
        </p>
      )}
    </div>
  )
}
