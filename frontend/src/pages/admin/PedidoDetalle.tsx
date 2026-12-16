import { useState, type FormEvent } from "react"
import { Link, useParams } from "react-router-dom"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { bs, ESTADOS, fecha, fechaHora, GRUPO, hoyISO, METODOS, nombreSalida, soloEnteros, textoTallas, TIPOS_PAGO, type Estado } from "../../lib/formato"
import ImagenPrivada from "../../components/ui/ImagenPrivada"
import RevisarComprobante from "../../components/pedido/RevisarComprobante"
import type { Pedido } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { limpiar, reglas, type Errores } from "../../lib/validar"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Dato, Encabezado, Entrada, EstadoPedido, ErrorCarga, Insignia, Modal, Selector, Tarjeta, useAvisar } from "../../components/ui"
import Seguimiento from "../../components/pedido/Seguimiento"
import { DesglosePedido } from "../../components/pedido/Resumen"
import RegistrarRecojo from "../../components/pedido/RegistrarRecojo"
import { CamposGarantia, cuerpoGarantia, DetalleGarantia, errorGarantia, garantiaDesde, garantiaPara, garantiaVacia, ReglaGarantia, type DatosGarantia } from "../../components/pedido/Garantia"

const TEXTO_ACCION: Record<Estado, string> = {
  pendiente: "",
  reservado: "Reservar",
  en_confeccion: "Empezar confección",
  listo: "Marcar como listo",
  entregado: "Entregar trajes",
  devuelto: "Registrar devolución",
  cancelado: "Cancelar pedido",
}

/* Qué significa elegir cada estado en «Corregir estado» */
const AYUDA_CORRECCION: Record<string, string> = {
  reservado: "No se entregó: las prendas vuelven a quedar reservadas, se borra el registro de entrega y se anula la garantía recibida.",
  entregado: "Se entregó, pero todavía no lo devolvieron: las prendas vuelven a estar con el grupo, se quita el recargo por atraso y la garantía vuelve a quedar en custodia del taller.",
  listo: "No se entregó: la confección vuelve a quedar lista para entregar y se borra el registro de entrega.",
}

export default function PedidoDetalle() {
  const { id } = useParams()
  const avisar = useAvisar()
  const { datos: p, cargando, error, recargar } = useCarga(() => api<Pedido>(`/admin/pedidos/${id}`), [id])

  const [revisando, setRevisando] = useState(false)
  const [cambio, setCambio] = useState<Estado | null>(null)
  const [comentario, setComentario] = useState("")
  const [errorCambio, setErrorCambio] = useState("")
  const [guardando, setGuardando] = useState(false)

  const [pagoAbierto, setPagoAbierto] = useState(false)
  const [pago, setPago] = useState({ monto: "", metodo: "efectivo", referencia: "", fecha_pago: hoyISO(), tipo: "" })
  const [erroresPago, setErroresPago] = useState<Errores>({})

  const [notas, setNotas] = useState<string | null>(null)
  const [recibio, setRecibio] = useState("")
  const [corregir, setCorregir] = useState(false)
  const [motivo, setMotivo] = useState("")
  const [estadoCorrecto, setEstadoCorrecto] = useState("")
  const [entrega, setEntrega] = useState<{ entregado_en: string; recibido_por: string; motivo: string } | null>(null)
  const [errorEntrega, setErrorEntrega] = useState("")
  const [garantia, setGarantia] = useState<DatosGarantia>(garantiaVacia)
  const [editGarantia, setEditGarantia] = useState<DatosGarantia | null>(null)
  const [recojo, setRecojo] = useState(false)
  const [errorGarantiaEdit, setErrorGarantiaEdit] = useState("")

  if (cargando) return <Cargando />
  if (error || !p) return <ErrorCarga mensaje={error || "Pedido no encontrado."} reintentar={recargar} />
  const minimo = p.adelanto_minimo ?? 1
  const esAdelanto = p.estado === "pendiente"
    const esAlquiler = p.tipo === "alquiler"
  // El servidor solo envía los cambios válidos para el tipo; la reserva se hace registrando el adelanto
  const transiciones = (p.transiciones ?? []).filter((t) => t !== "reservado")

  const guardarGarantia = async () => {
    if (!editGarantia) return
    const err = errorGarantia(editGarantia, p.reglas_garantia)
    if (err) return setErrorGarantiaEdit(err)
    setGuardando(true)
    try {
      avisar((await api<{ message: string }>(`/admin/pedidos/${p.id}/garantia`, { method: "PATCH", body: { garantia: cuerpoGarantia(editGarantia) } })).message)
      setEditGarantia(null)
      recargar()
    } catch (e) {
      setErrorGarantiaEdit(mensajeDe(e))
    } finally {
      setGuardando(false)
    }
  }

  const confirmarCambio = async () => {
    if (!cambio) return
    if (cambio === "cancelado" && !comentario.trim()) return setErrorCambio("Indica el motivo de la cancelación.")
    if (cambio === "entregado" && !/^[\p{L}\s.'-]{3,120}$/u.test(recibio.trim())) return setErrorCambio("Escribe el nombre de quien recibe los trajes (solo letras).")
    if (cambio === "entregado" && esAlquiler && errorGarantia(garantia, p.reglas_garantia)) return setErrorCambio(errorGarantia(garantia, p.reglas_garantia))
    setGuardando(true)
    setErrorCambio("")
    try {
      const r = await api<{ message: string }>(`/admin/pedidos/${p.id}/estado`, { method: "PATCH", body: { estado: cambio, comentario: comentario || null, recibido_por: cambio === "entregado" ? recibio.trim() : null,
        garantia: cambio === "entregado" && esAlquiler ? cuerpoGarantia(garantia) : undefined } })
      avisar(`${r.message} Se avisó al cliente por correo.`)
      setCambio(null)
      setComentario("")
      setGarantia(garantiaVacia())
      recargar()
    } catch (e) {
      setErrorCambio(mensajeDe(e))
    } finally {
      setGuardando(false)
    }
  }

  const registrarPago = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      monto: reglas.numero(pago.monto, "monto", { mayorQue: 0 }) || (!/^\d+$/.test(pago.monto) ? "Escribe bolivianos enteros, sin centavos." : "") || (Number(pago.monto) > p.saldo ? `No puede ser mayor al saldo (${bs(p.saldo)}).` : "")
        || (esAdelanto && Number(pago.monto) + p.total_pagado < minimo ? `El adelanto para reservar es el ${Math.round((p.porcentaje_reserva ?? 0.3) * 100)} %: al menos ${bs(minimo)}.` : ""),
      referencia: pago.metodo !== "efectivo" && !pago.referencia.trim() ? "Indica el número de comprobante." : "",
      fecha_pago: !pago.fecha_pago ? "Indica la fecha." : pago.fecha_pago > hoyISO() ? "La fecha no puede ser futura." : "",
    })
    setErroresPago(errs)
    if (Object.keys(errs).length) return
    setGuardando(true)
    try {
      await api(`/admin/pedidos/${p.id}/pagos`, { method: "POST", body: { ...pago, tipo: pago.tipo || null, monto: Number(pago.monto), referencia: pago.referencia || null } })
      avisar(esAdelanto ? (esAlquiler ? "Adelanto registrado: el alquiler quedó reservado y sus prendas salieron del catálogo." : "Adelanto registrado: la confección quedó reservada.") : "Cobro registrado. Se envió el comprobante al cliente.")
      setPagoAbierto(false)
      setPago({ monto: "", metodo: "efectivo", referencia: "", fecha_pago: hoyISO(), tipo: "" })
      recargar()
    } catch (err) {
      setErroresPago(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })
    } finally {
      setGuardando(false)
    }
  }

  const anularPago = async (pagoId: number) => {
    if (!confirm("¿Anular este cobro?")) return
    try {
      await api(`/admin/pedidos/${p.id}/pagos/${pagoId}`, { method: "DELETE" })
      avisar("Cobro anulado.")
      recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
    }
  }

  const guardarNotas = async () => {
    try {
      await api(`/admin/pedidos/${p.id}/notas`, { method: "PATCH", body: { notas_taller: notas } })
      avisar("Notas guardadas.")
      setNotas(null)
      recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
    }
  }

  // En un pedido devuelto solo queda por cobrar el recargo por atraso (si hubo)
  const puedePagar = p.estado !== "cancelado" && p.saldo > 0

  const confirmarCorreccion = async () => {
    if (!estadoCorrecto) return setErrorCambio("Elige cuál es el estado correcto del pedido.")
    if (motivo.trim().length < 5) return setErrorCambio("Explica por qué se corrige (mínimo 5 letras).")
    setGuardando(true)
    try {
      avisar((await api<{ message: string }>(`/admin/pedidos/${p.id}/corregir`, { method: "PATCH", body: { motivo: motivo.trim(), estado: estadoCorrecto } })).message)
      setCorregir(false)
      setMotivo("")
      recargar()
    } catch (e) {
      setErrorCambio(mensajeDe(e))
    } finally {
      setGuardando(false)
    }
  }

  const guardarEntrega = async () => {
    if (!entrega) return
    if (!entrega.entregado_en) return setErrorEntrega("Indica la fecha y hora de la entrega.")
    if (new Date(entrega.entregado_en) > new Date()) return setErrorEntrega("La fecha de entrega no puede ser futura.")
    if (!/^[\p{L}\s.'-]{3,120}$/u.test(entrega.recibido_por.trim())) return setErrorEntrega("Escribe el nombre de quien recibió (solo letras).")
    setGuardando(true)
    try {
      avisar((await api<{ message: string }>(`/admin/pedidos/${p.id}/entrega`, { method: "PATCH", body: { ...entrega, entregado_en: new Date(entrega.entregado_en).toISOString() } })).message)
      setEntrega(null)
      recargar()
    } catch (e) {
      setErrorEntrega(mensajeDe(e))
    } finally {
      setGuardando(false)
    }
  }

  return (
    <>
      <Encabezado
        titulo={`${p.cliente?.name} · ${p.vestimenta?.nombre}`}
        descripcion={`${esAlquiler ? "Alquiler" : "Confección"} ${p.codigo} · ${GRUPO[p.grupo]} · solicitado el ${fecha(p.created_at)}`}
        volver={{ to: `/admin/${esAlquiler ? "alquileres" : "confeccion"}${p.grupo === "pequeno" ? "?grupo=pequeno" : ""}`, texto: esAlquiler ? "Alquileres" : "Confección grupal" }}
        acciones={<>
          {transiciones.map((t) => (
            <Boton
              key={t}
              variante={t === "cancelado" ? "secundario" : "primario"}
              disabled={t === "entregado" && p.saldo > 0}
              title={t === "entregado" && p.saldo > 0 ? `Primero registra el cobro del saldo (${bs(p.saldo)})` : undefined}
              onClick={() => { setCambio(t); setErrorCambio(""); if (t === "entregado") setGarantia(garantiaPara(p.reglas_garantia)) }}
            >{TEXTO_ACCION[t]}</Boton>
          ))}
          {p.correccion && <Boton variante="secundario" onClick={() => { setCorregir(true); setErrorCambio(""); setEstadoCorrecto(p.correccion ?? "") }}>Corregir estado</Boton>}
          <Link to={`/admin/pedidos/${p.id}/recibo`} className="inline-flex items-center rounded-lg px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-inset ring-gray-200 hover:bg-gray-50">Imprimir recibo</Link>
          {puedePagar && <Boton variante={esAdelanto ? "primario" : "secundario"} onClick={() => { setPagoAbierto(true); setErroresPago({}); if (esAdelanto) setPago({ ...pago, monto: String(minimo) }) }}>{esAdelanto ? "Registrar adelanto y reservar" : p.estado === "devuelto" ? "Cobrar recargo por atraso" : "Registrar cobro"}</Boton>}
        </>}
      />

      {esAdelanto && (
        <div className="mb-4"><Alerta tipo="info">Esta solicitud todavía no tiene adelanto. Registra el {Math.round((p.porcentaje_reserva ?? 0.3) * 100)} % ({bs(minimo)}) para reservarla{p.reserva_confirmada_en ? " (el cliente ya confirmó la reserva con su código)" : ""}: {esAlquiler ? "las prendas se apartan y dejan de verse en el catálogo" : "se podrá empezar la confección"}.</Alerta></div>
      )}
      {p.comprobante_url && (
        <div className={`mb-4 flex flex-wrap items-start gap-4 rounded-2xl border p-4 ${p.comprobante_estado === "pendiente" ? "border-amber-200 bg-amber-50" : p.comprobante_estado === "rechazado" ? "border-red-200 bg-red-50" : "border-emerald-200 bg-emerald-50"}`}>
          <button type="button" onClick={() => setRevisando(true)} title="Ver en grande"><ImagenPrivada url={p.comprobante_url} alt="Comprobante de pago del cliente" className="h-40 rounded-lg border border-white object-cover shadow-sm" /></button>
          <div className="min-w-0 flex-1 text-sm text-gray-800">
            <p className="font-semibold">
              {p.comprobante_estado === "pendiente" ? "Comprobante del pago por QR — por verificar" : p.comprobante_estado === "rechazado" ? "Comprobante rechazado" : "Comprobante verificado y aprobado"}
            </p>
            <p className="text-xs text-gray-600">Enviado el {fechaHora(p.comprobante_en!)}{p.comprobante_revisado_en ? ` · revisado el ${fechaHora(p.comprobante_revisado_en)}` : ""}</p>
            {p.comprobante_estado === "rechazado" && p.comprobante_motivo && <p className="mt-1 text-red-700">Motivo: {p.comprobante_motivo}. El cliente puede subir otro.</p>}
            {p.comprobante_estado === "pendiente" && (
              <>
                <p className="mt-1">Revisa en tu banco que el dinero llegó. Al aprobar, el pedido queda reservado y el cliente recibe su recibo por correo.</p>
                <Boton className="mt-3" onClick={() => setRevisando(true)}>Revisar y aprobar o rechazar</Boton>
              </>
            )}
          </div>
        </div>
      )}
      <RevisarComprobante pedido={p} abierto={revisando} alCerrar={() => setRevisando(false)} alTerminar={() => { setRevisando(false); recargar() }} />
      {["reservado", "listo"].includes(p.estado) && p.saldo > 0 && (
        <div className="mb-4"><Alerta tipo="info">Para entregar los trajes, primero registra el cobro del saldo de {bs(p.saldo)}.</Alerta></div>
      )}
      {p.atraso && <div className="mb-4"><Alerta>{p.atraso === "entrega" ? `La entrega estaba prevista para el ${fecha(p.fecha_entrega)}.` : `La devolución estaba prevista para el ${fecha(p.fecha_devolucion)}: el grupo todavía tiene los trajes. Al registrar la devolución se cobrará un recargo (${bs(p.recargo_atraso_estimado)}).`}</Alerta></div>}
      {(p.recargo_atraso ?? 0) > 0 && <div className="mb-4"><Alerta>Devolución atrasada: se cobró un recargo = <strong>{bs(p.recargo_atraso)}</strong> (sumado al saldo).</Alerta></div>}
      {p.cita_en && !["entregado", "devuelto", "cancelado"].includes(p.estado) && <div className="mb-4"><Alerta tipo="info">Cita para recoger: <strong>{fechaHora(p.cita_en)}</strong> (la eligió el cliente al finalizar su reserva).</Alerta></div>}
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <Tarjeta titulo={esAlquiler ? "Alquiler y cálculo" : "Confección y cálculo"} sinPadding acciones={<EstadoPedido estado={p.estado} />}>
            <div className="grid grid-cols-2 gap-4 border-b border-gray-100 p-5 sm:grid-cols-4">
              <Dato etiqueta="Traje">{p.vestimenta?.nombre}</Dato>
              <Dato etiqueta="Servicio">{esAlquiler ? `Alquiler · ${nombreSalida(p.salida ?? 1)}` : "Confección (estreno)"}</Dato>
              <Dato etiqueta="Prendas">{p.cantidad} · {textoTallas(p.tallas)}</Dato>
              <Dato etiqueta="Grupo / evento">{[p.nombre_grupo, p.evento].filter(Boolean).join(" · ") || "—"}</Dato>
              <Dato etiqueta={esAlquiler ? "Recojo" : "Entrega"}>{fecha(p.fecha_entrega)}</Dato>
              {esAlquiler
                ? <Dato etiqueta="Devolución">{fecha(p.fecha_devolucion)}</Dato>
                : <Dato etiqueta="Cotización">{p.cotizacion_id ? <Link to={`/admin/cotizaciones/${p.cotizacion_id}`} className="text-marca-600 hover:text-marca-700">Ver cotización</Link> : "—"}</Dato>}
              <Dato etiqueta="Reservado">{p.reservado_en ? fechaHora(p.reservado_en) : "Sin adelanto"}</Dato>
              <Dato etiqueta="Entregado">{p.entregado_en ? <>{fechaHora(p.entregado_en)}{p.recibido_por && <span className="block text-xs text-gray-500">Recibió: {p.recibido_por}</span>}
                <button className="text-xs font-medium text-marca-600 hover:text-marca-700" onClick={() => { setErrorEntrega(""); setEntrega({ entregado_en: p.entregado_en!.slice(0, 16), recibido_por: p.recibido_por ?? "", motivo: "" }) }}>Editar registro</button></> : "—"}</Dato>
              <Dato etiqueta="Devuelto">{p.devuelto_en ? fechaHora(p.devuelto_en) : "—"}</Dato>
              {(p.descuento ?? 0) > 0 && <Dato etiqueta="Oferta aplicada">−{bs(p.descuento)}</Dato>}
            </div>
            <DesglosePedido pedido={p} />
          </Tarjeta>


          {esAlquiler && <Tarjeta titulo="Garantía" acciones={p.garantia && !p.garantia.devuelta
            ? <button className="text-xs font-medium text-marca-600 hover:text-marca-700" onClick={() => { setErrorGarantiaEdit(""); setEditGarantia(garantiaDesde(p.garantia!)) }}>Corregir</button> : undefined}>
            {p.garantia ? <DetalleGarantia garantia={p.garantia} admin />
              : p.estado === "entregado" ? (
                <div className="space-y-3 text-sm">
                  <p className="rounded-lg bg-amber-50 px-3 py-2 text-amber-900 ring-1 ring-amber-200">Este alquiler se entregó <strong>sin anotar la garantía</strong>. Regístrala ahora con lo que dejó el cliente.</p>
                  <Boton className="w-full" onClick={() => { setErrorGarantiaEdit(""); setEditGarantia(garantiaPara(p.reglas_garantia)) }}>Registrar garantía</Boton>
                </div>
              ) : p.estado === "reservado" ? (
                <div className="space-y-3 text-sm">
                  <p className="text-gray-600">Se registra cuando el cliente <strong>recoge los trajes</strong>: documento (solo el tipo), efectivo y objetos que deja.</p>
                  <Boton className="w-full" onClick={() => setRecojo(true)}>Registrar recojo y garantía</Boton>
                </div>
              ) : <p className="text-sm text-gray-500">Se registra al <strong>entregar los trajes</strong>: documento (solo el tipo), efectivo y objetos que deja el cliente. Se devuelve al registrar la devolución.</p>}
          </Tarjeta>}

          {!esAlquiler && <Tarjeta titulo="Materiales para la confección" sinPadding>
            <ul className="divide-y divide-gray-100 text-sm">
              {p.detalles?.map((d) => {
                const necesita = d.cantidad * p.cantidad
                const antes = ["pendiente", "reservado"].includes(p.estado)
                const falta = antes && (d.material.stock ?? 0) < necesita
                return (
                  <li key={d.id} className="flex items-center justify-between px-5 py-2.5">
                    <Link to={`/admin/materiales/${d.material.id}`} className="text-gray-700 hover:text-marca-700">{d.material.nombre}</Link>
                    <span className={`tabular-nums ${falta ? "font-medium text-red-600" : "text-gray-600"}`}>
                      {necesita} {d.material.unidad} {antes && <>· en stock {d.material.stock}</>}
                    </span>
                  </li>
                )
              })}
            </ul>
            {["pendiente", "reservado"].includes(p.estado) && <p className="px-5 pb-4 text-xs text-gray-500">Al empezar la confección se descuentan del inventario.</p>}
          </Tarjeta>}

          <Tarjeta titulo="Seguimiento">
            <Seguimiento pedido={p} />
          </Tarjeta>
        </div>

        <div className="space-y-6">
          <Tarjeta titulo="Cliente" acciones={<Link to={`/admin/clientes/${p.cliente?.id}`} className="text-sm text-marca-600">Ver ficha</Link>}>
            <p className="font-medium text-gray-900">{p.cliente?.name}</p>
            <p className="text-sm text-gray-600">{p.cliente?.email}</p>
            <p className="text-sm text-gray-600">Cel. {p.cliente?.telefono}</p>
            {p.notas_cliente && <div className="mt-4"><Dato etiqueta="Notas del cliente"><span className="whitespace-pre-line">{p.notas_cliente}</span></Dato></div>}
          </Tarjeta>

          <Tarjeta titulo={`Prendas del pedido (${p.prendas?.length ?? 0} de ${p.cantidad})`} sinPadding>
            {p.prendas?.length ? (
              <ul className="grid grid-cols-2 gap-2 p-3">
                {p.prendas.map((pr) => (
                  <li key={pr.id} className="rounded-lg bg-gray-50 px-3 py-2 text-sm ring-1 ring-gray-100">
                    <span className="font-mono font-medium text-noche-900">{pr.codigo}</span>
                    <span className="block text-xs text-gray-500">Talla {pr.talla} · {nombreSalida(pr.pivot?.salida ?? pr.salidas + 1)}</span>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="px-5 py-4 text-sm text-gray-500">
                {esAlquiler ? "Las prendas se apartan cuando se registra el adelanto." : "Las prendas nuevas se registran cuando la confección esté lista."}
              </p>
            )}
          </Tarjeta>
          <Tarjeta titulo="Cobros y adelanto">
            <dl className="space-y-1.5 text-sm">
              <div className="flex justify-between"><dt className="text-gray-600">Total</dt><dd className="tabular-nums">{bs(p.monto_total)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Adelanto de reserva</dt><dd className="tabular-nums text-emerald-700">{bs((p.pagos ?? []).filter((x) => x.tipo === "adelanto").reduce((s, x) => s + x.monto, 0))}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Total cobrado</dt><dd className="tabular-nums text-emerald-700">{bs(p.total_pagado)}</dd></div>
              <div className="flex justify-between font-semibold"><dt>Saldo</dt><dd className={`tabular-nums ${p.saldo > 0 && p.estado !== "cancelado" ? "text-amber-700" : ""}`}>{bs(p.estado === "cancelado" ? 0 : p.saldo)}</dd></div>
            </dl>
            <ul className="mt-4 divide-y divide-gray-100 border-t border-gray-100 text-sm">
              {p.pagos?.length ? p.pagos.map((pg) => (
                <li key={pg.id} className="flex items-center justify-between py-2">
                  <div>
                    <p className="tabular-nums font-medium">{bs(pg.monto)} <span className="text-xs font-normal text-gray-500">· {TIPOS_PAGO[pg.tipo]}</span></p>
                    <p className="text-xs text-gray-500">{fecha(pg.fecha_pago)} · {METODOS[pg.metodo]}{pg.referencia ? ` · ${pg.referencia}` : ""}{pg.registrado_por ? ` · ${pg.registrado_por.name}` : ""}</p>
                  </div>
                  {(!["entregado", "devuelto"].includes(p.estado) || pg.tipo === "recargo") && <button onClick={() => anularPago(pg.id)} className="text-xs text-gray-400 hover:text-red-600">Anular</button>}
                </li>
              )) : <li className="py-3 text-gray-500">Sin cobros. Falta el adelanto de reserva.</li>}
            </ul>
          </Tarjeta>

          <Tarjeta titulo="Notas internas del taller">
            <AreaTexto value={notas ?? p.notas_taller ?? ""} onChange={(e) => setNotas(e.target.value)} maxLength={2000} placeholder="Solo las ve el taller" />
            {notas !== null && <Boton className="mt-2" onClick={guardarNotas}>Guardar notas</Boton>}
          </Tarjeta>
        </div>
      </div>

      <Modal abierto={cambio !== null} titulo={cambio ? TEXTO_ACCION[cambio] : ""} alCerrar={() => setCambio(null)} pie={<>
        <Boton variante="secundario" onClick={() => setCambio(null)}>Volver</Boton>
        <Boton variante={cambio === "cancelado" ? "peligro" : "primario"} cargando={guardando} onClick={confirmarCambio}>Confirmar</Boton>
      </>}>
        <p className="text-sm text-gray-600">
          El pedido pasará a <b>{cambio && ESTADOS[cambio].nombre}</b> y el cliente recibirá un correo.
          {cambio === "en_confeccion" && " Se descontarán los materiales del inventario."}
          {cambio === "listo" && !esAlquiler && ` Se registrarán ${p.cantidad} prendas nuevas (estreno) para este pedido.`}
          {cambio === "entregado" && " Las prendas quedarán como alquiladas."}
          {cambio === "devuelto" && " Las prendas vuelven al catálogo con una salida más."}
          {cambio === "devuelto" && p.garantia && !p.garantia.devuelta && ` Devuelve al cliente su garantía (${p.garantia.documento}${p.garantia.monto_efectivo ? `, ${bs(p.garantia.monto_efectivo)}` : ""}${p.garantia.objetos_dejados ? `, ${p.garantia.objetos_dejados}` : ""}).`}
          {cambio === "cancelado" && " Las prendas apartadas vuelven a estar disponibles."}
          {cambio === "cancelado" && p.estado === "en_confeccion" && " Los materiales volverán al inventario."}
        </p>
        {cambio === "entregado" && (
          <Campo etiqueta="¿Quién recibe los trajes? (obligatorio)" className="mt-4">
            <Entrada value={recibio} maxLength={120} onChange={(e) => setRecibio(e.target.value)} placeholder={p.cliente?.name} />
          </Campo>
        )}
        {cambio === "entregado" && esAlquiler && (
          <div className="mt-4 rounded-xl border border-amber-200 bg-amber-50/60 p-4">
            <p className="mb-3 text-sm font-semibold text-gray-900">Garantía que deja el cliente <span className="font-normal text-gray-500">(se le envía por correo como constancia)</span></p>
            {p.reglas_garantia && <ReglaGarantia reglas={p.reglas_garantia} />}
            <CamposGarantia valor={garantia} alCambiar={setGarantia} />
          </div>
        )}
        <Campo etiqueta={cambio === "cancelado" ? "Motivo (obligatorio)" : "Mensaje para el cliente (opcional)"} className="mt-4">
          <AreaTexto value={comentario} onChange={(e) => setComentario(e.target.value)} maxLength={255} />
        </Campo>
        {errorCambio && <div className="mt-3"><Alerta>{errorCambio}</Alerta></div>}
      </Modal>

      <Modal abierto={editGarantia !== null} titulo={p.garantia ? "Corregir garantía" : "Registrar garantía"} alCerrar={() => setEditGarantia(null)} pie={<>
        <Boton variante="secundario" onClick={() => setEditGarantia(null)}>Volver</Boton>
        <Boton cargando={guardando} onClick={guardarGarantia}>Guardar</Boton>
      </>}>
        {editGarantia && p.reglas_garantia && <ReglaGarantia reglas={p.reglas_garantia} />}
        {editGarantia && <CamposGarantia valor={editGarantia} alCambiar={setEditGarantia} />}
        {errorGarantiaEdit && <div className="mt-3"><Alerta>{errorGarantiaEdit}</Alerta></div>}
      </Modal>

      <Modal abierto={corregir} titulo="Corregir estado" alCerrar={() => setCorregir(false)} pie={<>
        <Boton variante="secundario" onClick={() => setCorregir(false)}>Volver</Boton>
        <Boton cargando={guardando} onClick={confirmarCorreccion}>Corregir</Boton>
      </>}>
        <p className="text-sm text-gray-600">Ahora el pedido figura como <Insignia tono="gris">{ESTADOS[p.estado].nombre}</Insignia>. Úsalo solo si se registró por error: queda anotado en el historial y se avisa al cliente.</p>
        <Campo etiqueta="¿Cuál es el estado correcto?" className="mt-4">
          <Selector value={estadoCorrecto} onChange={(e) => setEstadoCorrecto(e.target.value)}>
            <option value="" disabled>{ESTADOS[p.estado].nombre} (actual)</option>
            {(p.correcciones ?? (p.correccion ? [p.correccion] : [])).map((e) => (
              <option key={e} value={e}>{ESTADOS[e].nombre}</option>
            ))}
          </Selector>
        </Campo>
        {estadoCorrecto && <p className="mt-2 rounded-lg bg-lienzo px-3 py-2 text-xs text-gray-600">{AYUDA_CORRECCION[estadoCorrecto] ?? ""}</p>}
        {/* Avisos antes de corregir: recargo ya cobrado (no se permite) y garantía ya devuelta al cliente */}
        {p.estado === "devuelto" && Number(p.recargo_atraso ?? 0) > 0 && p.total_pagado > p.monto_total && (
          <p className="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">Ya se cobró el recargo por atraso. Primero anula ese cobro en «Cobros y adelanto»; si no, el saldo quedaría negativo.</p>
        )}
        {p.estado === "devuelto" && p.garantia?.devuelta && (
          <p className="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
            La garantía figura como devuelta al cliente{p.garantia.monto_efectivo > 0 ? ` (incluye ${bs(p.garantia.monto_efectivo)} en efectivo)` : ""}.
            Al corregir vuelve a quedar «en custodia del taller»: si ya se la entregaste, pídesela otra vez.
          </p>
        )}
        <Campo etiqueta="Motivo (obligatorio)" className="mt-4"><AreaTexto value={motivo} maxLength={255} onChange={(e) => setMotivo(e.target.value)} placeholder="Ej. Se marcó entregado por error, el grupo recoge mañana." /></Campo>
        {errorCambio && <div className="mt-3"><Alerta>{errorCambio}</Alerta></div>}
      </Modal>

      <Modal abierto={Boolean(entrega)} titulo="Editar registro de entrega" alCerrar={() => setEntrega(null)} pie={<>
        <Boton variante="secundario" onClick={() => setEntrega(null)}>Volver</Boton>
        <Boton cargando={guardando} onClick={guardarEntrega}>Guardar</Boton>
      </>}>
        {entrega && <div className="space-y-4">
          <Campo etiqueta="Fecha y hora de la entrega"><Entrada type="datetime-local" max={new Date().toISOString().slice(0, 16)} value={entrega.entregado_en} onChange={(e) => setEntrega({ ...entrega, entregado_en: e.target.value })} /></Campo>
          <Campo etiqueta="Quién recibió"><Entrada value={entrega.recibido_por} maxLength={120} onChange={(e) => setEntrega({ ...entrega, recibido_por: e.target.value })} /></Campo>
          <Campo etiqueta="Motivo del cambio (opcional)"><Entrada value={entrega.motivo} maxLength={255} onChange={(e) => setEntrega({ ...entrega, motivo: e.target.value })} /></Campo>
          {errorEntrega && <Alerta>{errorEntrega}</Alerta>}
        </div>}
      </Modal>

      <Modal abierto={pagoAbierto} titulo={esAdelanto ? "Registrar adelanto de reserva" : "Registrar cobro"} alCerrar={() => setPagoAbierto(false)}>
        <form onSubmit={registrarPago} className="space-y-4" noValidate>
          {erroresPago.general && <Alerta>{erroresPago.general}</Alerta>}
          <p className="text-sm text-gray-600">Saldo pendiente: <b>{bs(p.saldo)}</b>{esAdelanto && <> · Adelanto mínimo: <b>{bs(minimo)}</b></>}</p>
          <div className="grid grid-cols-2 gap-3">
            <Campo etiqueta="Monto (Bs)" error={erroresPago.monto}>
              <Entrada type="number" step="1" min="1" inputMode="numeric" onKeyDown={soloEnteros} value={pago.monto} onChange={(e) => setPago({ ...pago, monto: e.target.value })} error={erroresPago.monto} />
            </Campo>
            <Campo etiqueta="Fecha" error={erroresPago.fecha_pago}>
              <Entrada type="date" max={hoyISO()} value={pago.fecha_pago} onChange={(e) => setPago({ ...pago, fecha_pago: e.target.value })} error={erroresPago.fecha_pago} />
            </Campo>
            <Campo etiqueta="Método" error={erroresPago.metodo}>
              <Selector value={pago.metodo} onChange={(e) => setPago({ ...pago, metodo: e.target.value })}>
                {Object.entries(METODOS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </Selector>
            </Campo>
            {!esAdelanto && (
              <Campo etiqueta="Tipo">
                <Selector value={pago.tipo} onChange={(e) => setPago({ ...pago, tipo: e.target.value })}>
                  <option value="">Saldo</option>
                  <option value="adelanto">Adelanto</option>
                  <option value="otro">Otro</option>
                </Selector>
              </Campo>
            )}
            <Campo etiqueta={pago.metodo === "efectivo" ? "Referencia (opcional)" : "N.° de comprobante"} error={erroresPago.referencia}>
              <Entrada value={pago.referencia} maxLength={60} onChange={(e) => setPago({ ...pago, referencia: e.target.value })} error={erroresPago.referencia} />
            </Campo>
          </div>
          <div className="flex justify-between gap-2">
            <Boton type="button" variante="fantasma" onClick={() => setPago({ ...pago, monto: String(p.saldo) })}>Cobrar todo el saldo</Boton>
            <Boton type="submit" cargando={guardando}>{esAdelanto ? "Registrar y reservar" : "Registrar"}</Boton>
          </div>
        </form>
      </Modal>
      <RegistrarRecojo pedido={recojo ? p : null} alCerrar={() => setRecojo(false)} alTerminar={() => { setRecojo(false); recargar() }} />
    </>
  )
}
