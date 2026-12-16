import { Link } from "react-router-dom"
import { api } from "../../lib/api"
import { useAuth } from "../../lib/auth"
import { bs, fecha } from "../../lib/formato"
import { enlaceWhatsapp, useNegocio } from "../../lib/negocio"
import type { Cotizacion, Pedido } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Cargando, EstadoPedido } from "../../components/ui"
import { IconoWhatsapp } from "../../components/ui/Iconos"

/* Panel de inicio del usuario: lo primero que ve el cliente después de iniciar sesión. */
const ACCIONES = [
  { to: "/catalogo", titulo: "Alquilar un traje", texto: "Precios por salida, tallas disponibles y reserva con QR.", icono: "M5 8h14l-1 12H6L5 8Zm4 0V6a3 3 0 0 1 6 0v2" },
  { to: "/confeccion", titulo: "Pedir confección", texto: "Trajes nuevos para tu grupo: eliges tela y color.", icono: "M4 20 14 10M14 10l3-3 3 3-3 3Z" },
  { to: "/mis-pedidos", titulo: "Mis pedidos", texto: "Estado, saldo, garantía y recibos.", icono: "M9 5h6M9 3h6a1 1 0 0 1 1 1v1h2a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h2V4a1 1 0 0 1 1-1Z" },
]

interface Pendiente { clave: string; texto: string; detalle: string; to: string; boton: string; urgente?: boolean }

/** Lo que el cliente tiene que hacer ahora, a partir de sus pedidos y cotizaciones. */
function pendientes(pedidos: Pedido[], cotizaciones: Cotizacion[]): Pendiente[] {
  const lista: Pendiente[] = []
  for (const c of cotizaciones) {
    if (!["enviada", "aceptada"].includes(c.estado) || c.adelanto_estado !== "sin_pagar" || (c.pedido && c.pedido.estado !== "pendiente")) continue
    lista.push(c.adelanto_motivo_rechazo
      ? { clave: `c${c.id}`, texto: "Sube otro comprobante del adelanto", detalle: `${c.vestimenta?.nombre} × ${c.cantidad}: el taller no pudo verificar tu pago.`, to: `/mis-pedidos/cotizaciones/${c.id}`, boton: "Subir comprobante", urgente: true }
      : { clave: `c${c.id}`, texto: "Paga el adelanto de tu confección", detalle: `${c.vestimenta?.nombre} × ${c.cantidad}: ${bs(c.adelanto_requerido)} para confirmarla (vale hasta el ${fecha(c.valida_hasta)}).`, to: `/mis-pedidos/cotizaciones/${c.id}`, boton: "Pagar adelanto" })
  }
  for (const p of pedidos) {
    const ir = `/mis-pedidos/${p.id}`
    if (p.tipo === "alquiler" && p.estado === "pendiente" && p.comprobante_estado !== "pendiente") {
      lista.push(p.comprobante_estado === "rechazado"
        ? { clave: `p${p.id}`, texto: "Sube otro comprobante de tu reserva", detalle: `${p.vestimenta?.nombre}: el taller no pudo verificar tu pago.`, to: ir, boton: "Subir comprobante", urgente: true }
        : { clave: `p${p.id}`, texto: "Paga la reserva de tu alquiler", detalle: `${p.vestimenta?.nombre}: ${bs(Math.max(0, (p.adelanto_requerido ?? 0) - p.total_pagado))} por QR para reservar.`, to: ir, boton: "Pagar reserva" })
    } else if (p.tipo === "alquiler" && p.estado === "reservado") {
      lista.push({ clave: `p${p.id}`, texto: "Recoge tus trajes", detalle: `${p.vestimenta?.nombre}: el ${fecha(p.fecha_entrega)}. Lleva tu garantía.`, to: ir, boton: "Ver detalle" })
    } else if (p.tipo === "alquiler" && p.estado === "entregado") {
      lista.push({ clave: `p${p.id}`, texto: p.atraso ? "Tu devolución está atrasada" : "Devuelve los trajes", detalle: `${p.vestimenta?.nombre}: hasta el ${fecha(p.fecha_devolucion)}.`, to: ir, boton: "Ver detalle", urgente: Boolean(p.atraso) })
    } else if (p.tipo === "confeccion" && p.estado === "listo") {
      lista.push({ clave: `p${p.id}`, texto: "Tu confección está lista", detalle: `${p.vestimenta?.nombre} × ${p.cantidad}: pasa a recogerla${p.saldo > 0 ? ` (saldo ${bs(p.saldo)})` : ""}.`, to: ir, boton: "Ver detalle" })
    }
  }
  return lista
}

export default function MiPanel() {
  const { usuario } = useAuth()
  const { negocio: n } = useNegocio()
  const pedidos = useCarga(() => api<Pedido[]>("/mis-pedidos"))
  const cotizaciones = useCarga(() => api<Cotizacion[]>("/mis-pedidos/cotizaciones"))

  const enCurso = (pedidos.datos ?? []).filter((p) => !["devuelto", "cancelado"].includes(p.estado) && !(p.tipo === "confeccion" && p.estado === "entregado"))
  const tareas = pendientes(pedidos.datos ?? [], cotizaciones.datos ?? [])
  const saldo = enCurso.reduce((s, p) => s + Math.max(p.saldo, 0), 0)
  const hora = new Date().getHours()
  const saludo = hora < 12 ? "Buenos días" : hora < 19 ? "Buenas tardes" : "Buenas noches"

  return (
    <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6">
      <div className="seccion-oscura overflow-hidden rounded-3xl bg-noche-900 p-8 text-white">
        <p className="text-sm text-noche-300">{saludo},</p>
        <h1 className="mt-1 text-3xl font-bold sm:text-4xl">{usuario?.name}</h1>
        <p className="mt-2 text-noche-300">¿Qué necesitas hoy para tu próxima entrada?</p>
        <dl className="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
          {[
            ["Alquileres en curso", String(enCurso.filter((p) => p.tipo === "alquiler").length)],
            ["Confecciones en curso", String(enCurso.filter((p) => p.tipo === "confeccion").length)],
            ["Saldo por pagar", bs(saldo)],
          ].map(([t, v]) => (
            <div key={t} className="rounded-2xl border border-white/10 bg-white/5 p-4">
              <dt className="text-xs text-noche-300">{t}</dt>
              <dd className="mt-1 font-serif text-2xl font-bold text-marca-400">{v}</dd>
            </div>
          ))}
        </dl>
      </div>

      {!!tareas.length && (
        <section className="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5" aria-labelledby="pendientes">
          <h2 id="pendientes" className="font-serif text-lg font-bold text-noche-900">Tienes {tareas.length === 1 ? "1 cosa pendiente" : `${tareas.length} cosas pendientes`}</h2>
          <ul className="mt-3 space-y-2">
            {tareas.map((t) => (
              <li key={t.clave} className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-3 ring-1 ring-amber-100">
                <div className="min-w-0">
                  <p className={`text-sm font-semibold ${t.urgente ? "text-red-700" : "text-noche-900"}`}>{t.texto}</p>
                  <p className="text-xs text-gray-600">{t.detalle}</p>
                </div>
                <Link to={t.to} className="shrink-0 rounded-lg bg-marca-500 px-4 py-2 text-sm font-semibold text-noche-900 hover:bg-marca-400">{t.boton}</Link>
              </li>
            ))}
          </ul>
        </section>
      )}

      <div className="mt-8 grid gap-4 sm:grid-cols-3">
        {ACCIONES.map((a) => (
          <Link key={a.titulo} to={a.to} className="group rounded-2xl border border-gray-200 bg-white p-5 transition hover:-translate-y-0.5 hover:border-marca-400 hover:shadow-md">
            <span className="flex h-10 w-10 items-center justify-center rounded-full bg-marca-50 text-marca-600 group-hover:bg-marca-500 group-hover:text-noche-900">
              <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={a.icono} /></svg>
            </span>
            <p className="mt-3 font-semibold text-noche-900">{a.titulo}</p>
            <p className="mt-1 text-xs text-gray-500">{a.texto}</p>
          </Link>
        ))}
      </div>

      <div className="mt-8 grid gap-6 lg:grid-cols-2">
        <section className="rounded-2xl border border-gray-200 bg-white">
          <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
            <h2 className="font-serif text-lg font-bold text-noche-900">Pedidos en curso</h2>
            <Link to="/mis-pedidos" className="text-sm font-semibold text-marca-600">Ver todos →</Link>
          </div>
          {pedidos.cargando ? <Cargando /> : !enCurso.length ? <p className="px-5 py-6 text-sm text-gray-500">No tienes pedidos en curso.</p> : (
            <ul className="divide-y divide-gray-100">
              {enCurso.slice(0, 5).map((p) => (
                <li key={p.id}>
                  <Link to={`/mis-pedidos/${p.id}`} className="flex flex-wrap items-center justify-between gap-2 px-5 py-3 hover:bg-gray-50">
                    <div>
                      <p className="text-sm font-medium text-gray-900">{p.tipo === "alquiler" ? "Alquiler" : "Confección"} · {p.vestimenta?.nombre}</p>
                      <p className="text-xs text-gray-500">{p.cantidad} prendas · {p.tipo === "alquiler" ? (p.estado === "entregado" ? `devolver el ${fecha(p.fecha_devolucion)}` : `recojo ${fecha(p.fecha_entrega)}`) : `entrega ${fecha(p.fecha_entrega)}`}</p>
                    </div>
                    <EstadoPedido estado={p.estado} />
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </section>
        <section className="rounded-2xl border border-gray-200 bg-white">
          <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
            <h2 className="font-serif text-lg font-bold text-noche-900">Mis cotizaciones</h2>
            <Link to="/mis-pedidos?ver=cotizaciones" className="text-sm font-semibold text-marca-600">Ver todas →</Link>
          </div>
          {cotizaciones.cargando ? <Cargando /> : !(cotizaciones.datos ?? []).length ? <p className="px-5 py-6 text-sm text-gray-500">Aún no pediste ninguna confección.</p> : (
            <ul className="divide-y divide-gray-100">
              {(cotizaciones.datos ?? []).slice(0, 4).map((c) => (
                <li key={c.id}>
                  <Link to={`/mis-pedidos/cotizaciones/${c.id}`} className="flex items-center justify-between gap-2 px-5 py-3 hover:bg-gray-50">
                    <div>
                      <p className="text-sm font-medium text-gray-900">{c.vestimenta?.nombre} × {c.cantidad}</p>
                      <p className="text-xs text-gray-500">{c.adelanto_estado === "aceptado" ? "Adelanto aceptado" : c.adelanto_estado === "revision" ? "Adelanto en revisión" : c.estado === "solicitada" ? "El taller está calculando el precio" : c.estado === "enviada" ? `Precio listo · vale hasta el ${fecha(c.valida_hasta)}` : c.estado === "aceptada" ? "Aceptada" : c.estado === "vencida" ? "Vencida" : "Rechazada"}</p>
                    </div>
                    <span className="font-semibold text-noche-900">{bs(c.monto_total)}</span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
          <div className="border-t border-gray-100 px-5 py-4">
            <a href={enlaceWhatsapp(n.whatsapp)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 text-sm font-semibold text-[#1f7a4d]"><IconoWhatsapp className="h-4 w-4" /> ¿Dudas? Escríbenos por WhatsApp</a>
          </div>
        </section>
      </div>
    </div>
  )
}
