import { useEffect, useState } from "react"
import { Link, useParams } from "react-router-dom"
import { api, API_URL, ApiError, mensajeDe } from "../../lib/api"
import ImagenPrivada from "../../components/ui/ImagenPrivada"
import { bs, ESTADO_COTIZACION, fecha, fechaHora, GRUPO, num, textoTallas } from "../../lib/formato"
import type { CalculoConfeccion, Cotizacion } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Dato, Encabezado, Entrada, ErrorCarga, Insignia, Modal, Tabla, Tarjeta, td, th, useAvisar } from "../../components/ui"

/* Revisión de una cotización: cálculo automático + ajuste del taller + envío al cliente. */
export default function CotizacionDetalle() {
  const { id } = useParams()
  const avisar = useAvisar()
  const { datos: c, cargando, error, recargar } = useCarga(() => api<Cotizacion>(`/admin/cotizaciones/${id}`), [id])

  const [ajuste, setAjuste] = useState("0")
  const [mensaje, setMensaje] = useState("")
  const [fechaReq, setFechaReq] = useState("")
  const [vista, setVista] = useState<CalculoConfeccion | null>(null)
  const [errores, setErrores] = useState<Record<string, string>>({})
  const [confirmar, setConfirmar] = useState(false)
  const [enviando, setEnviando] = useState(false)

  useEffect(() => {
    if (!c) return
    setAjuste(String(c.ajuste ?? 0))
    setMensaje(c.mensaje_taller ?? "")
    setFechaReq(c.fecha_requerida?.slice(0, 10) ?? "")
  }, [c])

  const marcarCita = async (estado: "atendida" | "no_asistio" | "pendiente") => {
    if (!c) return
    try {
      const r = await api<{ message: string }>(`/admin/cotizaciones/${c.id}/cita`, { method: "POST", body: { estado } })
      avisar(r.message)
      recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
    }
  }

  const editable = c && ["solicitada", "enviada"].includes(c.estado)

  // Vista previa del precio con el ajuste (el servidor recalcula con los precios actuales de materiales)
  useEffect(() => {
    if (!c || !editable) return
    const n = Number(ajuste)
    if (ajuste.trim() === "" || Number.isNaN(n)) return
    const t = setTimeout(() => {
      api<CalculoConfeccion>(`/admin/cotizaciones/${c.id}/calcular`, { method: "POST", body: { ajuste: n } }).then(setVista).catch(() => setVista(null))
    }, 350)
    return () => clearTimeout(t)
  }, [ajuste, c, editable])

  if (cargando) return <Cargando />
  if (error || !c) return <ErrorCarga mensaje={error || "Cotización no encontrada."} reintentar={recargar} />

  const k = vista ?? c.calculo
  const est = ESTADO_COTIZACION[c.estado]

  const validar = () => {
    const e: Record<string, string> = {}
    const n = Number(ajuste)
    if (ajuste.trim() === "" || Number.isNaN(n)) e.ajuste = "El ajuste debe ser un número (usa 0 si no hay ajuste)."
    else if (k && k.precio_calculado + n <= 0) e.ajuste = "Con ese descuento el precio por prenda quedaría en cero o negativo."
    if (mensaje.length > 1500) e.mensaje_taller = "El mensaje no puede pasar de 1500 caracteres."
    if (fechaReq && fechaReq <= new Date().toISOString().slice(0, 10)) e.fecha_requerida = "La fecha de entrega debe ser posterior a hoy."
    setErrores(e)
    return !Object.keys(e).length
  }

  const enviar = async () => {
    setEnviando(true)
    try {
      const r = await api<{ message: string }>(`/admin/cotizaciones/${c.id}/enviar`, { method: "POST", body: { ajuste: Number(ajuste), mensaje_taller: mensaje || null, fecha_requerida: fechaReq || null } })
      avisar(r.message)
      setConfirmar(false)
      recargar()
    } catch (e) {
      setConfirmar(false)
      setErrores(e instanceof ApiError ? { ...e.errores, general: e.message } : { general: mensajeDe(e) })
    } finally {
      setEnviando(false)
    }
  }

  return (
    <>
      <Encabezado titulo={c.nombre_grupo ?? `Cotización ${c.codigo}`} descripcion={`${c.codigo} · solicitada el ${fechaHora(c.created_at)}`}
        volver={{ to: "/admin/cotizaciones", texto: "Cotizaciones" }}
        acciones={<Insignia tono={est.tono}>{est.nombre}</Insignia>} />

      {/* Pasos de la cotización: dónde está y qué falta */}
      <ol className="mb-5 grid gap-2 rounded-2xl border border-gray-200 bg-white p-4 text-xs sm:grid-cols-5">
        {[
          ["Revisar el cálculo", true],
          ["Ajustar y enviar el precio", c.estado !== "solicitada"],
          ["Cita en el taller", Boolean(c.cita_en)],
          ["Adelanto por QR", Boolean(c.adelanto_en)],
          ["Pedido creado", Boolean(c.pedido)],
        ].map(([t, hecho], i) => (
          <li key={t as string} className="flex items-center gap-2">
            <span className={`flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ${hecho ? "bg-marca-500 text-noche-900" : "bg-gray-100 text-gray-500"}`}>{hecho ? "✓" : i + 1}</span>
            <span className={hecho ? "font-semibold text-noche-900" : "text-gray-500"}>{t as string}</span>
          </li>
        ))}
      </ol>

      {errores.general && <div className="mb-4"><Alerta>{errores.general}</Alerta></div>}
      {c.estado === "enviada" && <div className="mb-4"><Alerta tipo="info">Enviada el {fechaHora(c.enviada_en!)}. El cliente tiene hasta el {fecha(c.valida_hasta)} para aceptarla. Puedes corregirla y volver a enviarla.</Alerta></div>}
      {c.estado === "aceptada" && c.pedido && <div className="mb-4"><Alerta tipo="exito">El cliente aceptó el {fechaHora(c.respondida_en!)}. Se creó el pedido <Link to={`/admin/pedidos/${c.pedido.id}`} className="font-semibold underline">{c.pedido.codigo}</Link>: registra el adelanto para empezar la confección.</Alerta></div>}
      {c.estado === "rechazada" && <div className="mb-4"><Alerta>El cliente rechazó la cotización el {fechaHora(c.respondida_en!)}.</Alerta></div>}
      {c.estado === "vencida" && <div className="mb-4"><Alerta>La cotización venció el {fecha(c.valida_hasta)} sin respuesta del cliente.</Alerta></div>}

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Tarjeta titulo="Solicitud">
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
              <Dato etiqueta="Traje">{c.vestimenta?.nombre}</Dato>
              <Dato etiqueta="Danza">{c.vestimenta?.danza?.nombre ?? "—"}</Dato>
              <Dato etiqueta="Evento">{c.evento ?? "—"}</Dato>
              <Dato etiqueta="Prendas">{c.cantidad} · {GRUPO[c.grupo]}</Dato>
              <Dato etiqueta="Tallas">{textoTallas(c.tallas)}</Dato>
              <Dato etiqueta="Para el">{fecha(c.fecha_requerida)}</Dato>
            </div>
            {c.notas_cliente && <p className="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-700"><span className="block text-xs font-medium text-gray-500">Nota del cliente</span>{c.notas_cliente}</p>}
          </Tarjeta>

          <Tarjeta titulo="Materiales por prenda (precios actuales)" sinPadding>
            <Tabla>
              <thead><tr><th className={th}>Componente</th><th className={th}>Material</th><th className={`${th} text-right`}>Cantidad</th><th className={`${th} text-right`}>Precio</th><th className={`${th} text-right`}>Subtotal</th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {k.lineas.map((l) => (
                  <tr key={l.receta_id}>
                    <td className={td}>{l.componente}</td>
                    <td className={td}>{l.material}{l.personalizable && <span className="ml-1.5 text-xs text-marca-600">(a elección)</span>}</td>
                    <td className={`${td} text-right tabular-nums`}>{num(l.cantidad)} {l.unidad}</td>
                    <td className={`${td} text-right tabular-nums`}>{bs(l.precio_unitario)}</td>
                    <td className={`${td} text-right tabular-nums`}>{bs(l.subtotal)}</td>
                  </tr>
                ))}
              </tbody>
            </Tabla>
          </Tarjeta>


          <div className="grid gap-6 sm:grid-cols-2">
            <Tarjeta titulo="Cita en el taller" acciones={c.cita_estado && <Insignia tono={c.cita_estado === "atendida" ? "verde" : c.cita_estado === "no_asistio" ? "rojo" : "azul"}>{{ pendiente: "Programada", atendida: "Atendida", no_asistio: "No asistió" }[c.cita_estado]}</Insignia>}>
              {c.cita_en ? (
                <div className="space-y-3 text-sm">
                  <p className="text-lg font-semibold text-noche-900">{fechaHora(c.cita_en)}</p>
                  <div className="flex flex-wrap gap-2">
                    {c.cita_estado !== "atendida" && <Boton variante="secundario" onClick={() => marcarCita("atendida")}>Vino a la cita</Boton>}
                    {c.cita_estado !== "no_asistio" && <Boton variante="fantasma" onClick={() => marcarCita("no_asistio")}>No asistió</Boton>}
                    {c.cita_estado !== "pendiente" && <Boton variante="fantasma" onClick={() => marcarCita("pendiente")}>Volver a programada</Boton>}
                  </div>
                </div>
              ) : <p className="text-sm text-gray-500">El cliente todavía no agendó una cita.</p>}
            </Tarjeta>
            <Tarjeta titulo="Adelanto por QR" acciones={c.adelanto_en && <Insignia tono="verde">Pagado</Insignia>}>
              {c.adelanto_en ? (
                <div className="space-y-2 text-sm">
                  <p className="text-lg font-semibold tabular-nums text-noche-900">{bs(c.adelanto_monto)}</p>
                  <p className="text-gray-600">Pagado el {fechaHora(c.adelanto_en)}{c.pedido ? <> · registrado en <Link className="text-marca-600" to={`/admin/pedidos/${c.pedido.id}`}>{c.pedido.codigo}</Link></> : null}</p>
                  {c.tiene_comprobante && <ImagenPrivada url={`${API_URL}/comprobantes/cotizacion/${c.id}`} alt="Comprobante del adelanto" className="h-32 rounded-lg object-cover" />}
                </div>
              ) : <p className="text-sm text-gray-500">Sin adelanto. Debe pagar {bs(c.adelanto_requerido)} cuando reciba el precio final.</p>}
            </Tarjeta>
          </div>
        </div>

        <div className="space-y-6">
          <Tarjeta titulo="Cliente" acciones={<Link to={`/admin/clientes/${c.cliente?.id}`} className="text-sm text-marca-600">Ver ficha</Link>}>
            <p className="font-medium text-gray-900">{c.cliente?.name}</p>
            <p className="text-sm text-gray-600">{c.cliente?.email} · Cel. {c.cliente?.telefono}</p>
          </Tarjeta>
          <Tarjeta titulo="Precio por prenda">
            <dl className="space-y-1.5 text-sm [&_dd]:whitespace-nowrap [&_dd]:pl-3 [&_dd]:tabular-nums">
              <div className="flex justify-between"><dt className="text-gray-600">Materiales</dt><dd>{bs(k.costo_materiales)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Mano de obra (+{Math.round(k.factor_complejidad * 100)} % complejidad)</dt><dd>{bs(k.costo_mano_obra)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Utilidad ({Math.round(k.porcentaje_utilidad * 100)} %)</dt><dd>{bs(k.utilidad)}</dd></div>
              {k.recargo_grupo > 0 && <div className="flex justify-between"><dt className="text-gray-600">Grupo pequeño (+{Math.round(k.porcentaje_recargo_grupo * 100)} %)</dt><dd>{bs(k.recargo_grupo)}</dd></div>}
              <div className="flex justify-between border-t border-gray-100 pt-1.5"><dt className="text-gray-600">Precio calculado</dt><dd>{bs(k.precio_calculado)}</dd></div>
              {k.ajuste !== 0 && <div className="flex justify-between"><dt className="text-gray-600">{k.ajuste < 0 ? "Descuento" : "Ajuste"}</dt><dd>{bs(k.ajuste)}</dd></div>}
              <div className="flex justify-between font-semibold"><dt>Por prenda</dt><dd>{bs(k.precio_unitario)}</dd></div>
              <div className="flex justify-between text-lg font-semibold text-noche-900"><dt>Total ({k.cantidad})</dt><dd>{bs(k.monto_total)}</dd></div>
            </dl>
            <p className="mt-2 text-xs text-gray-500">Tiempo estimado de confección: {k.dias_confeccion} días.</p>
          </Tarjeta>

          {editable && (
            <Tarjeta titulo={c.estado === "solicitada" ? "Enviar cotización" : "Corregir y reenviar"}>
              <div className="space-y-4">
                <Campo etiqueta="Ajuste por prenda (Bs)" error={errores.ajuste} ayuda="Negativo para un descuento, positivo para bordados o extras.">
                  <Entrada type="number" step="0.5" value={ajuste} onChange={(e) => setAjuste(e.target.value)} error={errores.ajuste} />
                </Campo>
                <Campo etiqueta="Fecha de entrega" error={errores.fecha_requerida} ayuda="Cámbiala si el taller necesita más tiempo.">
                  <Entrada type="date" value={fechaReq} onChange={(e) => setFechaReq(e.target.value)} error={errores.fecha_requerida} />
                </Campo>
                <Campo etiqueta="Mensaje para el cliente" error={errores.mensaje_taller}>
                  <AreaTexto rows={4} maxLength={1500} value={mensaje} onChange={(e) => setMensaje(e.target.value)} placeholder="Ej. Incluye bordado del nombre de la fraternidad en la espalda." />
                </Campo>
                <Boton className="w-full" onClick={() => validar() && setConfirmar(true)}>{c.estado === "solicitada" ? "Enviar al cliente" : "Reenviar al cliente"}</Boton>
              </div>
            </Tarjeta>
          )}
          {!editable && c.mensaje_taller && <Tarjeta titulo="Mensaje enviado"><p className="text-sm text-gray-700">{c.mensaje_taller}</p></Tarjeta>}
        </div>
      </div>

      <Modal abierto={confirmar} titulo="Enviar cotización" alCerrar={() => setConfirmar(false)} pie={<>
        <Boton variante="secundario" onClick={() => setConfirmar(false)}>Volver</Boton>
        <Boton cargando={enviando} onClick={enviar}>Enviar</Boton>
      </>}>
        <p className="text-sm text-gray-600">{c.cliente?.name} recibirá por correo el precio de <b>{bs(k.precio_unitario)}</b> por prenda, en total <b>{bs(k.monto_total)}</b> por {k.cantidad} prendas. Podrá aceptarla o rechazarla desde su panel.</p>
      </Modal>
    </>
  )
}
