import { useState } from "react"
import { useNavigate, useParams } from "react-router-dom"
import { api, mensajeDe } from "../../lib/api"
import { bs, ESTADO_COTIZACION, fecha, fechaHora, GRUPO, num, textoTallas } from "../../lib/formato"
import type { Cotizacion } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import CitaAdelantoCotizacion from "../../components/pedido/CitaAdelantoCotizacion"
import { Alerta, Boton, BotonLink, Cargando, Dato, Encabezado, ErrorCarga, Insignia, Modal, Tabla, Tarjeta, td, th, useAvisar } from "../../components/ui"
import DisenoElegido from "../../components/confeccion/DisenoElegido"

/* Cotización de confección: el cliente revisa el precio que envió el taller y la acepta o rechaza. */
export default function MiCotizacion() {
  const { id } = useParams()
  const avisar = useAvisar()
  const navegar = useNavigate()
  const { datos: c, setDatos, cargando, error, recargar } = useCarga(() => api<Cotizacion>(`/mis-pedidos/cotizaciones/${id}`), [id])
  const [confirmar, setConfirmar] = useState<null | boolean>(null)
  const [enviando, setEnviando] = useState(false)

  if (cargando) return <Cargando />
  if (error || !c) return <div className="mx-auto max-w-3xl px-4 py-10"><ErrorCarga mensaje={error || "Cotización no encontrada."} reintentar={recargar} /></div>

  const k = c.calculo
  const responder = async (acepta: boolean) => {
    setEnviando(true)
    try {
      const r = await api<{ message: string; cotizacion: Cotizacion }>(`/mis-pedidos/cotizaciones/${c.id}/responder`, { method: "POST", body: { acepta } })
      avisar(r.message)
      setConfirmar(null)
      if (acepta && r.cotizacion.pedido) navegar(`/mis-pedidos/${r.cotizacion.pedido.id}`)
      else recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
      setConfirmar(null)
      recargar()
    } finally {
      setEnviando(false)
    }
  }

  return (
    <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6">
      <Encabezado titulo={`Cotización de confección`} descripcion={`${c.codigo} · solicitada el ${fecha(c.created_at)}`} volver={{ to: "/mis-pedidos?ver=cotizaciones", texto: "Mis pedidos" }}
        acciones={<Insignia tono={ESTADO_COTIZACION[c.estado].tono}>{ESTADO_COTIZACION[c.estado].nombre}</Insignia>} />

      {c.estado === "solicitada" && <div className="mb-4"><Alerta tipo="info">El taller está revisando tu solicitud. Te avisaremos por correo cuando la cotización esté lista. El precio de abajo es el estimado del sistema.</Alerta></div>}
      {c.estado === "enviada" && (
        <div className="mb-4 rounded-2xl border border-marca-200 bg-marca-50 p-5">
          <p className="font-serif text-xl font-bold text-noche-900">Tu cotización está lista: {bs(c.monto_total)}</p>
          <p className="mt-1 text-sm text-gray-700">Vale hasta el <strong>{fecha(c.valida_hasta)}</strong>. Para confirmarla paga el adelanto con QR y sube el comprobante (abajo, junto al precio): el taller lo revisa y, al aceptarlo, tu pedido pasa a confección. También puedes agendar una cita para verla en detalle.</p>
          {c.mensaje_taller && <p className="mt-3 rounded-lg bg-white px-4 py-3 text-sm text-gray-700"><strong>Mensaje del taller:</strong> {c.mensaje_taller}</p>}
          {c.adelanto_estado === "revision" ? (
            <p className="mt-3 rounded-lg bg-amber-50 px-4 py-2 text-sm font-medium text-amber-900 ring-1 ring-amber-200">⏳ Enviaste el adelanto: el taller lo está revisando para confirmar tu pedido.</p>
          ) : (
            <div className="mt-4 flex flex-wrap gap-2">
              <a href="#adelanto" className="inline-flex items-center rounded-lg bg-marca-500 px-4 py-2 text-sm font-semibold text-noche-900 shadow-sm hover:bg-marca-400">Pagar adelanto ({bs(c.adelanto_requerido)})</a>
              <Boton variante="secundario" onClick={() => setConfirmar(false)}>Rechazar</Boton>
            </div>
          )}
        </div>
      )}
      {c.estado === "aceptada" && c.pedido && <div className="mb-4"><Alerta tipo="exito">Aceptaste esta cotización. <BotonLink to={`/mis-pedidos/${c.pedido.id}`} variante="fantasma">Ver tu pedido de confección →</BotonLink></Alerta></div>}
      {c.estado === "vencida" && <div className="mb-4"><Alerta>Esta cotización venció sin respuesta. Escríbenos o pide una nueva.</Alerta></div>}

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Tarjeta titulo="Detalle">
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
              <Dato etiqueta="Traje">{c.vestimenta?.nombre}</Dato>
              <Dato etiqueta="Grupo">{c.nombre_grupo ?? GRUPO[c.grupo]}</Dato>
              <Dato etiqueta="Evento">{c.evento ?? "—"}</Dato>
              <Dato etiqueta="Prendas">{c.cantidad}</Dato>
              <Dato etiqueta="Tallas">{textoTallas(c.tallas)}</Dato>
              <Dato etiqueta="Entrega">{fecha(c.fecha_requerida)}</Dato>
            </div>
            {c.notas_cliente && <p className="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-700">“{c.notas_cliente}”</p>}
          </Tarjeta>
          {!!c.colores?.length && <Tarjeta titulo="Telas y colores que elegiste"><DisenoElegido colores={c.colores} /></Tarjeta>}

          <Tarjeta titulo="Materiales por prenda" sinPadding>
            <ul className="divide-y divide-gray-100 sm:hidden">
              {k.lineas.map((l) => (
                <li key={l.receta_id} className="flex items-start justify-between gap-3 px-4 py-3 text-sm">
                  <div><p className="font-medium text-gray-900">{l.componente}</p><p className="text-xs text-gray-500">{l.material} · {num(l.cantidad)} {l.unidad}</p></div>
                  <span className="font-semibold tabular-nums text-noche-900">{bs(l.subtotal)}</span>
                </li>
              ))}
            </ul>
            <div className="hidden sm:block"><Tabla>
              <thead><tr><th className={th}>Componente</th><th className={th}>Material</th><th className={`${th} text-right`}>Cantidad</th><th className={`${th} text-right`}>Subtotal</th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {k.lineas.map((l) => (
                  <tr key={l.receta_id}><td className={td}>{l.componente}</td><td className={td}>{l.material}</td><td className={`${td} text-right tabular-nums`}>{num(l.cantidad)} {l.unidad}</td><td className={`${td} text-right tabular-nums`}>{bs(l.subtotal)}</td></tr>
                ))}
              </tbody>
            </Tabla></div>
          </Tarjeta>
          <Tarjeta titulo="Precio">
            <dl className="space-y-2 text-sm [&_dd]:tabular-nums">
              <div className="flex justify-between"><dt className="text-gray-600">Materiales</dt><dd>{bs(k.costo_materiales)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Mano de obra</dt><dd>{bs(k.costo_mano_obra)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Utilidad del taller</dt><dd>{bs(k.utilidad)}</dd></div>
              {k.recargo_grupo > 0 && <div className="flex justify-between"><dt className="text-gray-600">Recargo grupo pequeño</dt><dd>{bs(k.recargo_grupo)}</dd></div>}
              {c.ajuste !== 0 && <div className="flex justify-between text-emerald-700"><dt>{c.ajuste < 0 ? "Descuento del taller" : "Ajuste del taller"}</dt><dd>{bs(c.ajuste)}</dd></div>}
              <div className="flex justify-between border-t border-gray-100 pt-2 font-medium"><dt>Por prenda</dt><dd>{bs(c.precio_unitario)}</dd></div>
              <div className="flex justify-between text-lg font-semibold text-noche-900"><dt>Total ({c.cantidad})</dt><dd>{bs(c.monto_total)}</dd></div>
            </dl>
            {c.enviada_en && <p className="mt-3 text-xs text-gray-500">Enviada el {fechaHora(c.enviada_en)}</p>}
          </Tarjeta>
        </div>
        <div className="space-y-6">
        <CitaAdelantoCotizacion cotizacion={c} alCambiar={(nueva) => setDatos(nueva)} />
        </div>
      </div>

      <Modal abierto={confirmar !== null} titulo={confirmar ? "Aceptar cotización" : "Rechazar cotización"} alCerrar={() => setConfirmar(null)}>
        <p className="text-sm text-gray-600">
          {confirmar ? `Se creará tu pedido de confección por ${bs(c.monto_total)}. Para empezar, paga el adelanto con QR desde esta página.` : "¿Seguro que quieres rechazar esta cotización?"}
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <Boton variante="secundario" onClick={() => setConfirmar(null)}>Volver</Boton>
          <Boton variante={confirmar ? "primario" : "peligro"} cargando={enviando} onClick={() => responder(Boolean(confirmar))}>{confirmar ? "Sí, aceptar" : "Sí, rechazar"}</Boton>
        </div>
      </Modal>
    </div>
  )
}
