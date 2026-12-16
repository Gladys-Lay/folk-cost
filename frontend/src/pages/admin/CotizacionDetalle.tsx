import { useEffect, useState } from "react"
import { Link, useParams } from "react-router-dom"
import { api, API_URL, ApiError, mensajeDe } from "../../lib/api"
import ImagenPrivada from "../../components/ui/ImagenPrivada"
import { bs, ESTADO_COTIZACION, fecha, fechaHora, GRUPO, num, textoTallas } from "../../lib/formato"
import type { CalculoConfeccion, Cotizacion } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Dato, Encabezado, Entrada, ErrorCarga, Insignia, Modal, Tabla, Tarjeta, td, th, useAvisar } from "../../components/ui"
import DisenoElegido from "../../components/confeccion/DisenoElegido"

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
  // Revisión del adelanto (10 %) que pagó el cliente
  const [revision, setRevision] = useState<"aceptar" | "rechazar" | null>(null)
  const [motivo, setMotivo] = useState("")
  const [errorRevision, setErrorRevision] = useState("")
  const [revisando, setRevisando] = useState(false)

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

  const editable = c && ["solicitada", "enviada"].includes(c.estado) && c.adelanto_estado !== "revision"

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
  // Cotización ya enviada cuyo total cambiaría con los precios de hoy (se avisa para no confundir)
  const cambioPrecios = Boolean(vista && c.estado === "enviada" && Math.abs(vista.monto_total - c.calculo.monto_total) >= 0.01)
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

  const revisarAdelanto = async () => {
    if (revision === "rechazar" && motivo.trim().length < 5) return setErrorRevision("Escribe el motivo (mínimo 5 letras): el cliente lo verá en su correo.")
    setRevisando(true)
    try {
      const r = await api<{ message: string }>(`/admin/cotizaciones/${c.id}/adelanto/${revision}`, { method: "POST", body: revision === "rechazar" ? { motivo: motivo.trim() } : {} })
      avisar(r.message)
      setRevision(null)
      setMotivo("")
      recargar()
    } catch (e) {
      setErrorRevision(mensajeDe(e))
    } finally {
      setRevisando(false)
    }
  }
  const abrirRevision = (q: "aceptar" | "rechazar") => { setErrorRevision(""); setMotivo(""); setRevision(q) }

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
          [c.adelanto_estado === "revision" ? "Aceptar el adelanto" : "Adelanto aceptado", Boolean(c.adelanto_en)],
          ["Pasa a Pedidos", Boolean(c.pedido && c.adelanto_en)],
        ].map(([t, hecho], i) => (
          <li key={t as string} className="flex items-center gap-2">
            <span className={`flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ${hecho ? "bg-marca-500 text-noche-900" : "bg-gray-100 text-gray-500"}`}>{hecho ? "✓" : i + 1}</span>
            <span className={hecho ? "font-semibold text-noche-900" : "text-gray-500"}>{t as string}</span>
          </li>
        ))}
      </ol>

      {errores.general && <div className="mb-4"><Alerta>{errores.general}</Alerta></div>}
      {c.adelanto_estado === "revision" && (
        <section className="mb-5 flex flex-col gap-4 rounded-2xl border-2 border-amber-300 bg-amber-50 p-4 sm:flex-row sm:items-center">
          {c.tiene_comprobante
            ? <ImagenPrivada url={`${API_URL}/comprobantes/cotizacion/${c.id}`} alt="Comprobante del adelanto" className="h-40 w-32 shrink-0 rounded-xl object-cover ring-1 ring-amber-200" />
            : <div className="flex h-40 w-32 shrink-0 items-center justify-center rounded-xl bg-white p-2 text-center text-xs text-gray-600 ring-1 ring-amber-200">Pagado desde el QR<br />{c.adelanto_referencia?.replace("Pago QR ", "")}</div>}
          <div className="flex-1 text-sm text-amber-900">
            <h2 className="font-serif text-lg font-bold text-noche-900">Adelanto por aceptar</h2>
            <p className="mt-1">{c.cliente?.name} pagó <strong className="text-noche-900">{bs(c.adelanto_requerido)}</strong> ({Math.round((c.adelanto_requerido / Math.max(1, c.monto_total)) * 100)} % de {bs(c.monto_total)}) el {c.adelanto_enviado_en ? fechaHora(c.adelanto_enviado_en) : ""}</p>
            <p className="mt-1 text-xs">Revisa en tu banco que el dinero llegó. Al aceptar, la cotización queda aceptada, se registra el cobro y el pedido pasa a <strong>Pedidos</strong> para confeccionarse.</p>
            <div className="mt-3 flex flex-wrap gap-2">
              <Boton onClick={() => abrirRevision("aceptar")}>Aceptar adelanto</Boton>
              <Boton variante="secundario" onClick={() => abrirRevision("rechazar")}>Rechazar</Boton>
            </div>
          </div>
        </section>
      )}
      {c.estado === "enviada" && c.adelanto_estado !== "revision" && <div className="mb-4"><Alerta tipo="info">Enviada el {fechaHora(c.enviada_en!)}. El cliente tiene hasta el {fecha(c.valida_hasta)} para aceptarla. Puedes corregirla y volver a enviarla.</Alerta></div>}
      {c.estado === "aceptada" && c.pedido && c.adelanto_en && <div className="mb-4"><Alerta tipo="exito">Adelanto aceptado el {fechaHora(c.adelanto_en)}. El pedido <Link to={`/admin/pedidos/${c.pedido.id}`} className="font-semibold underline">{c.pedido.codigo}</Link> ya está en Pedidos: cámbialo a «En confección» cuando empiecen a coser.</Alerta></div>}
      {c.estado === "aceptada" && c.pedido && !c.adelanto_en && c.adelanto_estado !== "revision" && <div className="mb-4"><Alerta tipo="info">El cliente aceptó el {fechaHora(c.respondida_en!)} (pedido <Link to={`/admin/pedidos/${c.pedido.id}`} className="font-semibold underline">{c.pedido.codigo}</Link>). Falta que pague el adelanto.</Alerta></div>}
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

          {!!c.colores?.length && <Tarjeta titulo="Telas y colores elegidos por el cliente"><DisenoElegido colores={c.colores} /></Tarjeta>}

          <Tarjeta titulo={vista ? "Materiales por prenda (precios de hoy)" : "Materiales por prenda (precios de la cotización)"} sinPadding>
            {cambioPrecios && (
              <p className="border-b border-amber-200 bg-amber-50 px-5 py-2.5 text-xs text-amber-800">
                Los precios de los materiales cambiaron desde que se envió: el cliente tiene <b>{bs(c.calculo.monto_total)}</b>. Si vuelves a enviar la cotización, verá <b>{bs(vista!.monto_total)}</b>.
              </p>
            )}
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
            <Tarjeta titulo="Adelanto por QR" acciones={c.adelanto_en ? <Insignia tono="verde">Aceptado</Insignia> : c.adelanto_estado === "revision" ? <Insignia tono="ambar">Por aceptar</Insignia> : null}>
              {c.adelanto_en ? (
                <div className="space-y-2 text-sm">
                  <p className="text-lg font-semibold tabular-nums text-noche-900">{bs(c.adelanto_monto)}</p>
                  <p className="text-gray-600">Aceptado el {fechaHora(c.adelanto_en)}{c.pedido ? <> · registrado en <Link className="text-marca-600" to={`/admin/pedidos/${c.pedido.id}`}>{c.pedido.codigo}</Link></> : null}</p>
                  {c.tiene_comprobante && <ImagenPrivada url={`${API_URL}/comprobantes/cotizacion/${c.id}`} alt="Comprobante del adelanto" className="h-32 rounded-lg object-cover" />}
                </div>
              ) : c.adelanto_estado === "revision" ? (
                <p className="text-sm text-amber-800">El cliente pagó {bs(c.adelanto_requerido)}. Acéptalo o recházalo en el recuadro amarillo de arriba.</p>
              ) : (
                <div className="space-y-1 text-sm text-gray-500">
                  <p>Sin adelanto. Debe pagar {bs(c.adelanto_requerido)} cuando reciba el precio final.</p>
                  {c.adelanto_motivo_rechazo && <p className="text-red-600">Último comprobante rechazado: {c.adelanto_motivo_rechazo}</p>}
                </div>
              )}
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

      <Modal abierto={Boolean(revision)} titulo={revision === "aceptar" ? "Aceptar el adelanto" : "Rechazar el adelanto"} alCerrar={() => setRevision(null)} pie={<>
        <Boton variante="secundario" onClick={() => setRevision(null)}>Volver</Boton>
        <Boton cargando={revisando} variante={revision === "rechazar" ? "peligro" : undefined} onClick={revisarAdelanto}>{revision === "aceptar" ? "Sí, aceptar" : "Rechazar"}</Boton>
      </>}>
        {revision === "aceptar" ? (
          <p className="text-sm text-gray-600">Confirmas que recibiste <b>{bs(c.adelanto_requerido)}</b> de {c.cliente?.name}. La cotización {c.codigo} queda aceptada y el pedido de confección pasa a <b>Pedidos</b> como reservado. Se avisa al cliente por correo.</p>
        ) : (
          <Campo etiqueta="Motivo (lo verá el cliente)" error={errorRevision}>
            <AreaTexto rows={3} maxLength={255} value={motivo} onChange={(e) => setMotivo(e.target.value)} placeholder="Ej. El monto no llegó a la cuenta del negocio." />
          </Campo>
        )}
        {revision === "aceptar" && errorRevision && <div className="mt-3"><Alerta>{errorRevision}</Alerta></div>}
      </Modal>

      <Modal abierto={confirmar} titulo="Enviar cotización" alCerrar={() => setConfirmar(false)} pie={<>
        <Boton variante="secundario" onClick={() => setConfirmar(false)}>Volver</Boton>
        <Boton cargando={enviando} onClick={enviar}>Enviar</Boton>
      </>}>
        <p className="text-sm text-gray-600">{c.cliente?.name} recibirá por correo el precio de <b>{bs(k.precio_unitario)}</b> por prenda, en total <b>{bs(k.monto_total)}</b> por {k.cantidad} prendas. Podrá aceptarla o rechazarla desde su panel.</p>
      </Modal>
    </>
  )
}
