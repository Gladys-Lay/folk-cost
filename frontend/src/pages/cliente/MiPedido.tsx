import { useState } from "react"
import { Link, useParams } from "react-router-dom"
import { api, mensajeDe } from "../../lib/api"
import { ESTADOS, fecha, fechaHora, GRUPO, nombreSalida, textoTallas } from "../../lib/formato"
import type { Pedido } from "../../lib/tipos"
import { enlaceWhatsapp, useNegocio } from "../../lib/negocio"
import { useCarga } from "../../lib/useCarga"
import { Boton, Cargando, Dato, Encabezado, EstadoPedido, ErrorCarga, FotoVestimenta, Modal, Tarjeta, useAvisar } from "../../components/ui"
import SeguimientoCliente from "../../components/pedido/SeguimientoCliente"
import { DesglosePedido, EstadoCuenta } from "../../components/pedido/Resumen"
import PagoReserva from "../../components/pedido/PagoReserva"
import { DetalleGarantia } from "../../components/pedido/Garantia"

export default function MiPedido() {
  const { id } = useParams()
  const avisar = useAvisar()
  const { negocio: n } = useNegocio()
  const { datos: p, cargando, error, recargar } = useCarga(() => api<Pedido>(`/mis-pedidos/${id}`), [id])
  const [confirmar, setConfirmar] = useState(false)
  const [cancelando, setCancelando] = useState(false)

  if (cargando) return <Cargando />
  if (error || !p) return <div className="mx-auto max-w-3xl px-4"><ErrorCarga mensaje={error || "Pedido no encontrado."} reintentar={recargar} /></div>

  const cancelar = async () => {
    setCancelando(true)
    try {
      await api(`/mis-pedidos/${p.id}/cancelar`, { method: "POST" })
      avisar("Solicitud cancelada.")
      setConfirmar(false)
      recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
    } finally {
      setCancelando(false)
    }
  }

  return (
    <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6">
      <Encabezado
        titulo={`${p.tipo === "alquiler" ? "Alquiler" : "Confección"}: ${p.vestimenta?.nombre ?? ""}`}
        descripcion={`${p.codigo}${p.nombre_grupo ? ` · ${p.nombre_grupo}` : ""}${p.evento ? ` · ${p.evento}` : ""}`}
        volver={{ to: `/mis-pedidos?ver=${p.tipo}`, texto: "Mis pedidos" }}
        acciones={p.estado === "pendiente" && <Boton variante="secundario" onClick={() => setConfirmar(true)}>Cancelar solicitud</Boton>}
      />

      {p.comprobante_estado === "aprobado" && p.estado === "reservado" && (
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-green-200 bg-green-50 p-4 text-green-900">
          <div>
            <p className="text-lg font-semibold">¡Tu pago fue aprobado! Gracias por usar {n.nombre_negocio}.</p>
            <p className="text-sm">Tu reserva está confirmada{p.cita_en ? ` · pasa por la tienda el ${fechaHora(p.cita_en)}` : ""} · También te enviamos el recibo por correo.</p>
          </div>
          <Link to={`/mis-pedidos/${p.id}/recibo?gracias=1`} className="rounded-lg bg-green-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-green-800">Ver mi recibo</Link>
        </div>
      )}

      {/* Seguimiento: avanza según lo que vas haciendo */}
      <Tarjeta titulo="Seguimiento de tu pedido" acciones={<EstadoPedido estado={p.estado} />}>
        <SeguimientoCliente pedido={p} />
      </Tarjeta>

      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          {/* El traje y los datos, juntos */}
          <Tarjeta titulo="Tu pedido">
            <div className="flex flex-col gap-5 sm:flex-row">
              <FotoVestimenta url={p.vestimenta?.imagen_url} nombre={p.vestimenta?.nombre ?? ""} danza={p.vestimenta?.danza?.nombre} tipo={p.vestimenta?.tipo}
                className="mx-auto h-56 w-44 shrink-0 rounded-xl border border-gray-100 sm:mx-0 sm:h-52 sm:w-40" />
              <dl className="grid flex-1 grid-cols-2 gap-4 sm:grid-cols-3">
                <Dato etiqueta="Servicio">{p.tipo === "alquiler" ? `Alquiler · ${nombreSalida(p.salida ?? 1)}` : "Confección"}</Dato>
                <Dato etiqueta="Prendas">{p.cantidad} ({GRUPO[p.grupo]?.toLowerCase()})</Dato>
                <Dato etiqueta="Tallas">{textoTallas(p.tallas)}</Dato>
                <Dato etiqueta={p.tipo === "alquiler" ? "Recojo" : "Entrega"}>{fecha(p.fecha_entrega)}</Dato>
                {p.tipo === "alquiler" && <Dato etiqueta="Devolución">{fecha(p.fecha_devolucion)}</Dato>}
                {p.cita_en && <Dato etiqueta="Tu cita">{fechaHora(p.cita_en)}</Dato>}
                {p.evento && <Dato etiqueta="Evento">{p.evento}</Dato>}
                <Dato etiqueta="Solicitado">{fecha(p.created_at)}</Dato>
                {p.recibido_por && <Dato etiqueta="Recibió">{p.recibido_por}</Dato>}
              </dl>
            </div>
            {p.notas_cliente && <div className="mt-4 border-t border-gray-100 pt-4"><Dato etiqueta="Tus notas"><span className="whitespace-pre-line">{p.notas_cliente}</span></Dato></div>}
          </Tarjeta>

          <div className="grid gap-6 md:grid-cols-2">
            <Tarjeta titulo="Cálculo del precio" sinPadding>
              <DesglosePedido pedido={p} />
            </Tarjeta>
            <Tarjeta titulo="Cobros">
              <EstadoCuenta pedido={p} />
              {p.total_pagado > 0
                ? <Link to={`/mis-pedidos/${p.id}/recibo`} className="mt-4 flex w-full items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold text-marca-700 ring-1 ring-inset ring-marca-300 hover:bg-marca-50">Ver e imprimir recibo</Link>
                : <p className="mt-3 text-xs text-gray-500">Tu recibo aparece aquí cuando pagas el adelanto.</p>}
            </Tarjeta>
          </div>

          <details className="rounded-2xl border border-gray-200 bg-white p-5 text-sm">
            <summary className="cursor-pointer font-semibold text-noche-900">Historial del pedido</summary>
            <ul className="mt-4 space-y-3">
              {[...(p.historial ?? [])].reverse().map((h) => (
                <li key={h.id} className="flex gap-3">
                  <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-marca-400" />
                  <div><p className="text-gray-900">{h.comentario ?? ESTADOS[h.estado].nombre}</p><p className="text-xs text-gray-400">{fechaHora(h.created_at)}</p></div>
                </li>
              ))}
            </ul>
          </details>
        </div>

        <div className="order-first space-y-6 lg:order-none">
          <PagoReserva pedido={p} recargar={recargar} />
          {p.tipo === "alquiler" && p.garantia && (
            <Tarjeta titulo="Tu garantía"><DetalleGarantia garantia={p.garantia} /></Tarjeta>
          )}
          {p.tipo === "alquiler" && !p.garantia && (
            <Tarjeta titulo="Recuerda">
              <ul className="space-y-2 text-sm text-gray-700">
                <li className="flex gap-2"><span className="text-marca-600">●</span><span>Al recoger deja tu <strong>carnet de identidad físico</strong> y una <strong>factura de agua, luz o gas</strong>.</span></li>
                <li className="flex gap-2"><span className="text-marca-600">●</span><span>Devuelve los trajes hasta el <strong>{fecha(p.fecha_devolucion)}</strong>, limpios y completos.</span></li>
                <li className="flex gap-2"><span className="text-marca-600">●</span><span>Si te atrasas se cobra <strong>{Math.round((n.porcentaje_atraso ?? 0.1) * 100)} % extra</strong> del total.</span></li>
              </ul>
            </Tarjeta>
          )}
          <div className="rounded-2xl bg-marca-50 p-5 text-sm">
            <p className="font-semibold text-noche-900">¿Necesitas ayuda con tu pedido?</p>
            <p className="mt-1 text-gray-600">Escríbenos indicando el código {p.codigo}.</p>
            <a href={enlaceWhatsapp(n.whatsapp, `Hola, tengo una consulta sobre mi pedido ${p.codigo}.`)} target="_blank" rel="noreferrer"
              className="mt-3 inline-flex rounded-lg bg-[#1f7a4d] px-4 py-2 font-semibold text-white hover:bg-[#186640]">WhatsApp {n.whatsapp.replace(/^591/, "")}</a>
          </div>
        </div>
      </div>

      <Modal abierto={confirmar} titulo="Cancelar solicitud" alCerrar={() => setConfirmar(false)} pie={<>
        <Boton variante="secundario" onClick={() => setConfirmar(false)}>Volver</Boton>
        <Boton variante="peligro" cargando={cancelando} onClick={cancelar}>Sí, cancelar</Boton>
      </>}>
        <p className="text-sm text-gray-600">¿Seguro que quieres cancelar esta solicitud? Esta acción no se puede deshacer.</p>
      </Modal>
    </div>
  )
}
