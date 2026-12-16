import { useEffect, useState } from "react"
import { Link } from "react-router-dom"
import { api, API_URL, mensajeDe } from "../../lib/api"
import { bs, fechaHora, hoyISO, sumarDias } from "../../lib/formato"
import { useNegocio } from "../../lib/negocio"
import type { Cotizacion } from "../../lib/tipos"
import { Alerta, Boton, Campo, Entrada, Insignia, Modal, Selector, Tarjeta, useAvisar } from "../ui"
import ImagenPrivada from "../ui/ImagenPrivada"
import TarjetaQr, { type QrPago } from "./TarjetaQr"

/*
  Bajo el precio de la cotización:
  1) Cita en el taller (fecha y hora) para ver en detalle modelos, telas y tallas; el cliente ve cómo va su cita.
  2) Adelanto (10 %) por QR: sube la foto del pago y confirma "¿estás seguro?" → queda EN REVISIÓN.
  3) El administrador acepta el adelanto: se confirma el pedido y aparece el recibo del adelanto.
*/
const ZONA = "America/La_Paz"
const diaLargo = (iso: string) => new Date(iso).toLocaleDateString("es-BO", { timeZone: ZONA, weekday: "long", day: "numeric", month: "long", year: "numeric" })
const hora = (iso: string) => new Date(iso).toLocaleTimeString("es-BO", { timeZone: ZONA, hour: "2-digit", minute: "2-digit", hour12: false })
const diaISO = (iso: string) => new Date(iso).toLocaleDateString("en-CA", { timeZone: ZONA })

function estadoCita(c: Cotizacion): { texto: string; tono: "verde" | "rojo" | "azul" | "ambar" | "gris"; detalle: string } {
  if (c.cita_estado === "atendida") return { texto: "Atendida", tono: "verde", detalle: "Ya viniste al taller. ¡Gracias por tu visita!" }
  if (c.cita_estado === "no_asistio") return { texto: "No asististe", tono: "rojo", detalle: "El taller marcó que no pudiste venir. Agenda otra fecha cuando puedas." }
  const cita = new Date(c.cita_en!)
  const dias = Math.round((new Date(`${diaISO(c.cita_en!)}T12:00:00`).getTime() - new Date(`${hoyISO()}T12:00:00`).getTime()) / 86400000)
  if (cita.getTime() < Date.now()) return { texto: "Por confirmar", tono: "ambar", detalle: "La hora de tu cita ya pasó; el taller confirmará tu asistencia." }
  if (dias === 0) return { texto: "Hoy", tono: "azul", detalle: `Te esperamos hoy a las ${hora(c.cita_en!)}.` }
  if (dias === 1) return { texto: "Mañana", tono: "azul", detalle: "Tu cita es mañana. Trae tus ideas o fotos de referencia." }
  return { texto: "Reservada", tono: "azul", detalle: `Faltan ${dias} días para tu cita.` }
}

export default function CitaAdelantoCotizacion({ cotizacion: c, alCambiar }: { cotizacion: Cotizacion; alCambiar: (c: Cotizacion) => void }) {
  const avisar = useAvisar()
  const { negocio } = useNegocio()
  const [modalCita, setModalCita] = useState(false)
  const [horas, setHoras] = useState<string[]>([])
  const [dia, setDia] = useState("")
  const [horaElegida, setHoraElegida] = useState("")
  const [errorCita, setErrorCita] = useState("")
  const [guardandoCita, setGuardandoCita] = useState(false)

  const [archivo, setArchivo] = useState<File | null>(null)
  const [vista, setVista] = useState<string | null>(null)
  const [errorPago, setErrorPago] = useState("")
  const [seguro, setSeguro] = useState(false)
  const [pagando, setPagando] = useState(false)

  // QR generado con el monto exacto del adelanto (solo cuando ya hay precio final y falta pagar)
  const [qr, setQr] = useState<QrPago | null>(null)
  const necesitaQr = ["enviada", "aceptada"].includes(c.estado) && !c.adelanto_en && !c.adelanto_enviado_en && !(c.pedido && c.pedido.estado !== "pendiente")
  useEffect(() => {
    if (!necesitaQr) return setQr(null)
    api<QrPago>(`/mis-pedidos/cotizaciones/${c.id}/qr-pago`).then(setQr).catch(() => setQr(null))
  }, [c.id, necesitaQr, c.monto_total])

  // Mientras el QR está en pantalla, revisa cada 4 s si el banco ya avisó el pago (webhook del pago simulado)
  useEffect(() => {
    if (!qr) return
    const t = setInterval(() => {
      api<Cotizacion>(`/mis-pedidos/cotizaciones/${c.id}`)
        .then((n) => {
          if (!n.adelanto_en && !n.adelanto_enviado_en) return
          clearInterval(t)
          avisar("¡Pago recibido! El taller revisará tu adelanto y te avisará cuando lo acepte.")
          alCambiar(n)
        })
        .catch(() => {})
    }, 4000)
    return () => clearInterval(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [qr, c.id])

  useEffect(() => {
    if (!archivo) return setVista(null)
    const u = URL.createObjectURL(archivo)
    setVista(u)
    return () => URL.revokeObjectURL(u)
  }, [archivo])

  if (["rechazada", "vencida"].includes(c.estado) && !c.adelanto_en) return null

  const pct = Math.round((negocio.porcentaje_adelanto_confeccion ?? 0.1) * 100)
  const enRevision = c.adelanto_estado === "revision"
  const precioFinal = ["enviada", "aceptada"].includes(c.estado)
  const pedidoConAdelanto = c.pedido && c.pedido.estado !== "pendiente"
  const ec = c.cita_en ? estadoCita(c) : null

  const abrirCita = async () => {
    setErrorCita("")
    setDia("")
    setHoraElegida("")
    setModalCita(true)
    if (!horas.length) {
      try {
        setHoras(await api<string[]>("/mis-pedidos/cotizaciones/horas-cita"))
      } catch (e) {
        setErrorCita(mensajeDe(e))
      }
    }
  }

  const guardarCita = async () => {
    if (!dia) return setErrorCita("Elige el día de tu cita.")
    if (new Date(`${dia}T12:00:00`).getDay() === 0) return setErrorCita("Los domingos el taller no atiende. Elige otro día.")
    if (!horaElegida) return setErrorCita("Elige la hora de tu cita.")
    setGuardandoCita(true)
    try {
      const r = await api<{ message: string; cotizacion: Cotizacion }>(`/mis-pedidos/cotizaciones/${c.id}/cita`, { method: "POST", body: { fecha: dia, hora: horaElegida } })
      avisar(r.message)
      setModalCita(false)
      alCambiar(r.cotizacion)
    } catch (e) {
      setErrorCita(mensajeDe(e))
    } finally {
      setGuardandoCita(false)
    }
  }

  const elegirFoto = (f: File | undefined) => {
    if (!f) return
    if (!["image/jpeg", "image/png", "image/webp"].includes(f.type)) return setErrorPago("La foto debe ser JPG, PNG o WEBP.")
    if (f.size > 4 * 1024 * 1024) return setErrorPago("La foto no debe pesar más de 4 MB.")
    setErrorPago("")
    setArchivo(f)
  }

  const pagar = async () => {
    if (!archivo) return
    setPagando(true)
    const datos = new FormData()
    datos.append("comprobante", archivo)
    datos.append("confirmo", "1")
    try {
      const r = await api<{ message: string; cotizacion: Cotizacion }>(`/mis-pedidos/cotizaciones/${c.id}/adelanto`, { method: "POST", body: datos })
      avisar(r.message)
      setSeguro(false)
      setArchivo(null)
      alCambiar(r.cotizacion)
    } catch (e) {
      setErrorPago(mensajeDe(e))
      setSeguro(false)
    } finally {
      setPagando(false)
    }
  }

  return (
    <div className="space-y-6">
      {/* 1. Cita en el taller */}
      <Tarjeta titulo="Cita en el taller" acciones={ec && <Insignia tono={ec.tono}>{ec.texto}</Insignia>}>
        {c.cita_en && ec ? (
          <div className="text-sm">
            <div className="flex items-center gap-3 rounded-xl bg-noche-900 p-3 text-white">
              <div className="w-14 shrink-0 rounded-lg bg-white py-1 text-center text-noche-900">
                <p className="text-[10px] font-semibold uppercase">{new Date(c.cita_en).toLocaleDateString("es-BO", { timeZone: ZONA, month: "short" })}</p>
                <p className="text-2xl font-bold leading-none">{new Date(c.cita_en).toLocaleDateString("es-BO", { timeZone: ZONA, day: "numeric" })}</p>
              </div>
              <div>
                <p className="font-semibold first-letter:uppercase">{diaLargo(c.cita_en)}</p>
                <p className="text-2xl font-semibold tabular-nums">{hora(c.cita_en)}</p>
              </div>
            </div>
            <p className="mt-3 text-gray-700">{ec.detalle}</p>
            {negocio.direccion && <p className="mt-1 text-xs text-gray-500">Lugar: {negocio.direccion}{negocio.ciudad ? `, ${negocio.ciudad}` : ""}</p>}
            {c.cita_estado === "pendiente" && (
              <p className="mt-3 rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-green-800">
                <strong>¡Tu cita está reservada!</strong> Gracias por agendarla. Te enviamos los datos a tu correo.
              </p>
            )}
            {c.cita_estado === "no_asistio" && (
              <button type="button" onClick={abrirCita} className="mt-2 text-sm font-semibold text-marca-600 hover:text-marca-700">Agendar otra cita</button>
            )}
          </div>
        ) : (
          <div className="space-y-3 text-sm text-gray-700">
            <p>Ven al taller a ver en detalle los modelos, telas y bordados, y a probar las tallas antes de empezar.</p>
            <Boton className="w-full" variante="oscuro" onClick={abrirCita}>Agendar cita</Boton>
          </div>
        )}
      </Tarjeta>

      {/* 2. Adelanto y 3. recibo */}
      <div id="adelanto" className="scroll-mt-24" />
      <Tarjeta titulo={`Adelanto (${pct} %)`} acciones={c.adelanto_en ? <Insignia tono="verde">Aceptado</Insignia> : enRevision ? <Insignia tono="ambar">En revisión</Insignia> : null}>
        {c.adelanto_en ? (
          <div className="space-y-3 text-sm">
            <div className="rounded-xl border border-green-200 bg-green-50 p-3 text-green-800">
              <p className="text-3xl font-semibold tabular-nums">{bs(c.adelanto_monto)}</p>
              <p>Aceptado por el taller · {fechaHora(c.adelanto_en)}</p>
              <p className="mt-1 text-xs">Saldo al recoger: <strong>{bs(c.monto_total - (c.adelanto_monto ?? 0))}</strong></p>
            </div>
            {c.tiene_comprobante && <ImagenPrivada url={`${API_URL}/comprobantes/cotizacion/${c.id}`} alt="Comprobante del adelanto" className="h-28 rounded-lg object-cover" />}
            <Link to={`/mis-pedidos/cotizaciones/${c.id}/recibo-adelanto`} className="flex w-full items-center justify-center rounded-lg bg-marca-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-marca-700">
              Ver recibo del adelanto
            </Link>
          </div>
        ) : enRevision ? (
          <div className="space-y-3 text-sm">
            <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-900">
              <p className="text-3xl font-semibold tabular-nums">{bs(c.adelanto_requerido)}</p>
              <p className="font-semibold">Tu adelanto está en revisión</p>
              <p className="mt-1 text-xs">Enviado {c.adelanto_enviado_en ? fechaHora(c.adelanto_enviado_en) : ""} · El taller revisará que el pago llegó y lo aceptará; ahí tu pedido de confección queda confirmado y te avisamos por correo.</p>
            </div>
            {c.tiene_comprobante && <ImagenPrivada url={`${API_URL}/comprobantes/cotizacion/${c.id}`} alt="Comprobante del adelanto" className="h-28 rounded-lg object-cover" />}
            <ol className="space-y-1 text-xs text-gray-600">
              <li>✔ Pagaste con el QR y enviaste el comprobante</li>
              <li>⏳ El taller revisa y acepta el adelanto</li>
              <li className="text-gray-400">○ Tu pedido pasa a confección y verás el recibo</li>
            </ol>
          </div>
        ) : !precioFinal ? (
          <div className="space-y-2 text-sm text-gray-700">
            <p className="text-3xl font-semibold tabular-nums text-gray-400">{bs(c.adelanto_requerido)}</p>
            <p>El pago del adelanto se habilita cuando el taller te envíe el <strong>precio final</strong>. Mientras tanto puedes agendar tu cita.</p>
          </div>
        ) : pedidoConAdelanto ? (
          <p className="text-sm text-gray-700">Tu pedido ya tiene el adelanto registrado. Puedes ver tus pagos en <Link className="font-semibold text-marca-600" to={`/mis-pedidos/${c.pedido!.id}`}>tu pedido</Link>.</p>
        ) : (
          <div className="space-y-4 text-sm">
            {c.adelanto_motivo_rechazo && <Alerta>El taller no pudo verificar tu pago anterior: <strong>{c.adelanto_motivo_rechazo}</strong>. Sube el comprobante correcto.</Alerta>}
            <div className="rounded-xl bg-marca-50 p-3 text-center">
              <p className="text-xs font-medium uppercase tracking-wide text-marca-700">Adelanto a pagar</p>
              <p className="text-3xl font-semibold tabular-nums text-noche-900">{bs(c.adelanto_requerido)}</p>
              <p className="text-xs text-gray-500">{pct} % de {bs(c.monto_total)}</p>
            </div>
            {qr ? (
              <div>
                <TarjetaQr qr={qr} />
                <p className="mt-2 text-center text-xs text-gray-600">Escanea con la app de tu banco: el monto y el motivo ya vienen cargados.</p>
              </div>
            ) : <p className="text-center text-xs text-gray-500">Generando el QR…</p>}
            <div className="border-t border-gray-100 pt-3">
              <p className="font-medium text-gray-900">Foto del comprobante</p>
              {vista && <img src={vista} alt="Comprobante elegido" className="mt-2 h-28 rounded-lg object-cover" />}
              <label className="mt-2 block cursor-pointer rounded-lg border border-dashed border-gray-300 px-3 py-3 text-center text-sm text-gray-600 hover:border-marca-500">
                {archivo ? "Cambiar foto" : "Elegir foto (JPG o PNG, máx. 4 MB)"}
                <input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(e) => { elegirFoto(e.target.files?.[0]); e.target.value = "" }} />
              </label>
              {errorPago && <p className="mt-1 text-xs text-red-600">{errorPago}</p>}
            </div>
            <Boton className="w-full" disabled={!archivo} onClick={() => setSeguro(true)}>Enviar comprobante del adelanto</Boton>
            {!archivo && <p className="-mt-2 text-center text-xs text-gray-500">Primero paga con el QR y elige la foto del comprobante.</p>}
          </div>
        )}
      </Tarjeta>

      <Modal abierto={modalCita} titulo="Agendar cita en el taller" alCerrar={() => setModalCita(false)} pie={<>
        <Boton variante="secundario" onClick={() => setModalCita(false)}>Volver</Boton>
        <Boton cargando={guardandoCita} onClick={guardarCita}>Guardar cita</Boton>
      </>}>
        <p className="text-sm text-gray-600">Atendemos de lunes a sábado. Te enviaremos la cita por correo con un archivo para agregarla a tu calendario.</p>
        <div className="mt-4 grid gap-4 sm:grid-cols-2">
          <Campo etiqueta="Día">
            <Entrada type="date" min={hoyISO()} max={sumarDias(hoyISO(), 60)} value={dia} onChange={(e) => setDia(e.target.value)} />
          </Campo>
          <Campo etiqueta="Hora">
            <Selector value={horaElegida} onChange={(e) => setHoraElegida(e.target.value)}>
              <option value="">Elige una hora</option>
              {horas.map((h) => <option key={h} value={h}>{h}</option>)}
            </Selector>
          </Campo>
        </div>
        {errorCita && <div className="mt-3"><Alerta>{errorCita}</Alerta></div>}
      </Modal>

      <Modal abierto={seguro} titulo="¿Estás seguro?" alCerrar={() => setSeguro(false)} pie={<>
        <Boton variante="secundario" onClick={() => setSeguro(false)}>No, volver</Boton>
        <Boton cargando={pagando} onClick={pagar}>Sí, enviar comprobante</Boton>
      </>}>
        <div className="space-y-3 text-sm text-gray-700">
          <p>Vas a enviar el comprobante del adelanto de <strong>{bs(c.adelanto_requerido)}</strong> ({pct} %) para la cotización <strong>{c.codigo}</strong>.</p>
          {c.estado === "enviada" && <p>Cuando el taller acepte tu adelanto, <strong>aceptas la cotización</strong> por {bs(c.monto_total)} y tu pedido de confección pasa a producción.</p>}
          <p className="text-xs text-gray-500">Revisa que el comprobante sea del monto correcto. El taller lo revisa y te avisa por correo; después verás tu recibo del adelanto.</p>
          {vista && <img src={vista} alt="Comprobante" className="h-24 rounded-lg object-cover" />}
        </div>
      </Modal>
    </div>
  )
}
