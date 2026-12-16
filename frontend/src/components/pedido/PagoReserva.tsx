import { useEffect, useState } from "react"
import { Link } from "react-router-dom"
import { api, mensajeDe } from "../../lib/api"
import { bs, fecha, fechaHora } from "../../lib/formato"
import type { DatosPago, Pedido } from "../../lib/tipos"
import { Alerta, Boton, Campo, Modal, Selector, Tarjeta, useAvisar } from "../ui"
import ModalOtp from "../ui/ModalOtp"
import ImagenPrivada from "../ui/ImagenPrivada"
import TarjetaQr from "./TarjetaQr"
import { textosGarantia, useNegocio } from "../../lib/negocio"

/*
  Reserva del cliente:
  1) Confirma la reserva con el código que llega a su correo.
  2) Paga el 30 % con el QR del negocio, elige la foto del comprobante y la hora para recoger.
  3) "¿Estás seguro?" → el pago queda registrado (aparece en Adelantos por QR del admin), el pedido pasa a reservado
     y el cliente va directo a su recibo con el agradecimiento y el día y la hora para pasar por la tienda.
*/
export default function PagoReserva({ pedido: p, recargar }: { pedido: Pedido; recargar: () => void }) {
  const avisar = useAvisar()
  const { negocio } = useNegocio()
  const g = textosGarantia(negocio)
  const garantiaTexto = p.cantidad >= g.desde ? `Grupo grande: el encargado deja ${g.grande}.` : `Deja ${g.pequeno}.`
  const [otp, setOtp] = useState(false)
  const [pago, setPago] = useState<DatosPago | null>(p.pago ?? null)
  const [archivo, setArchivo] = useState<File | null>(null)
  const [vista, setVista] = useState<string | null>(null)
  const [horas, setHoras] = useState<string[]>([])
  const [hora, setHora] = useState("")
  const [error, setError] = useState("")
  const [seguro, setSeguro] = useState(false)
  const [enviando, setEnviando] = useState(false)

  const pct = Math.round((p.porcentaje_reserva ?? 0.3) * 100)
  const adelanto = p.adelanto_minimo ?? p.adelanto_requerido ?? 0
  const pagado = p.total_pagado > 0

  useEffect(() => {
    if ((pago || pagado) && !horas.length) api<string[]>("/mis-pedidos/horas-cita").then(setHoras).catch(() => {})
  }, [pago, pagado, horas.length])

  useEffect(() => {
    if (!archivo) return setVista(null)
    const u = URL.createObjectURL(archivo)
    setVista(u)
    return () => URL.revokeObjectURL(u)
  }, [archivo])

  // Mientras el QR está en pantalla, revisa cada 4 s si el banco ya avisó el pago (webhook del pago simulado)
  useEffect(() => {
    if (!pago?.qr || p.estado !== "pendiente" || p.comprobante_estado === "pendiente") return
    const t = setInterval(() => {
      api<Pedido>(`/mis-pedidos/${p.id}`)
        .then((n) => {
          if (n.estado === "pendiente") return
          clearInterval(t)
          avisar("¡Pago recibido! El banco confirmó tu adelanto por QR.")
          recargar()
        })
        .catch(() => {})
    }, 4000)
    return () => clearInterval(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pago?.qr, p.estado, p.comprobante_estado, p.id])

  if (["cancelado", "devuelto", "entregado"].includes(p.estado)) return null

  const confirmar = async (codigo: string) => {
    const r = await api<{ message: string; pago: DatosPago }>(`/mis-pedidos/${p.id}/reserva`, { method: "POST", body: { codigo } })
    setPago(r.pago)
    setOtp(false)
    avisar(r.message)
    recargar()
  }

  const elegirFoto = (f: File | undefined) => {
    if (!f) return
    if (!["image/jpeg", "image/png", "image/webp"].includes(f.type)) return setError("La foto debe ser JPG, PNG o WEBP.")
    if (f.size > 4 * 1024 * 1024) return setError("La foto no debe pesar más de 4 MB.")
    setError("")
    setArchivo(f)
  }

  const revisar = () => {
    if (!archivo) return setError("Elige la foto de tu comprobante de pago.")
    if (!hora && !p.cita_en) return setError("Elige la hora en que pasarás por la tienda.")
    setError("")
    setSeguro(true)
  }

  const pagar = async () => {
    if (!archivo) return
    setEnviando(true)
    const datos = new FormData()
    datos.append("comprobante", archivo)
    if (hora && !p.cita_en) datos.append("hora", hora)
    try {
      const r = await api<{ message: string }>(`/mis-pedidos/${p.id}/comprobante`, { method: "POST", body: datos })
      avisar(r.message)
      setSeguro(false)
      setArchivo(null)
      recargar()
    } catch (e) {
      setError(mensajeDe(e))
      setSeguro(false)
    } finally {
      setEnviando(false)
    }
  }

  const guardarHora = async () => {
    if (!hora) return setError("Elige una hora.")
    setEnviando(true)
    try {
      const r = await api<{ message: string }>(`/mis-pedidos/${p.id}/finalizar`, { method: "POST", body: { hora } })
      avisar(r.message)
      recargar()
    } catch (e) {
      setError(mensajeDe(e))
    } finally {
      setEnviando(false)
    }
  }

  const selectorHora = (
    <Campo etiqueta={`Hora para pasar por la tienda el ${fecha(p.fecha_entrega)}`}>
      <Selector value={hora} onChange={(e) => setHora(e.target.value)}>
        <option value="">Elige una hora</option>
        {horas.map((h) => <option key={h} value={h}>{h}</option>)}
      </Selector>
    </Campo>
  )

  return (
    <Tarjeta titulo={pagado ? "Tu reserva" : `Reserva con el ${pct} %`}
      acciones={pagado && <Link to={`/mis-pedidos/${p.id}/recibo`} className="text-sm font-semibold text-marca-600 hover:text-marca-700">Ver recibo</Link>}>

      {/* Ya pagó el adelanto: cita y saldo */}
      {pagado ? (
        <div className="space-y-3 text-sm">
          <div className="rounded-xl border border-green-200 bg-green-50 p-3 text-green-800">
            <p className="font-semibold">{p.comprobante_estado === "aprobado" ? "¡Pago verificado y aprobado!" : "Adelanto pagado"}: {bs(p.total_pagado)}</p>
            {p.cita_en ? <p>Pasa por la tienda el <strong>{fechaHora(p.cita_en)}</strong></p> : <p>Elige a qué hora pasarás a recoger.</p>}
            {p.saldo > 0 && <p className="mt-1 text-xs">Saldo a pagar al recoger: <strong>{bs(p.saldo)}</strong></p>}
          </div>
          {p.comprobante_url && (
            <div className="flex items-center gap-3 rounded-lg bg-white p-2 ring-1 ring-gray-200">
              <ImagenPrivada url={p.comprobante_url} alt="Tu comprobante" className="h-20 w-16 rounded-md object-cover" />
              <p className="text-xs text-gray-600">Tu comprobante del pago por QR{p.comprobante_estado === "aprobado" ? " · verificado por el taller" : ""}.</p>
            </div>
          )}
          {p.tipo === "alquiler" && <p className="text-xs text-gray-600"><strong>Garantía al recoger:</strong> {garantiaTexto}</p>}
          {p.cita_en ? (
            <p className="rounded-lg border border-green-200 bg-white px-3 py-2 text-sm text-green-800"><strong>¡Tu cita está reservada!</strong> Gracias por usar Folk Cost.</p>
          ) : (
            <div className="space-y-2">
              {selectorHora}
              <Boton className="w-full" variante="oscuro" cargando={enviando} onClick={guardarHora}>Reservar mi cita</Boton>
            </div>
          )}
          {error && <p className="text-xs text-red-600">{error}</p>}
          <Link to={`/mis-pedidos/${p.id}/recibo?gracias=1`} className="flex w-full items-center justify-center rounded-lg bg-marca-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-marca-700">Ver mi recibo</Link>
        </div>
      ) : p.comprobante_estado === "pendiente" ? (
        <div className="space-y-3 text-sm">
          <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900">
            <p className="text-base font-semibold">¡Gracias! Tu pago está en revisión</p>
            <p className="mt-1">El taller está verificando tu comprobante. Cuando lo apruebe, tu reserva queda confirmada y te llega el <strong>recibo por correo</strong>.</p>
          </div>
          {p.comprobante_url && <ImagenPrivada url={p.comprobante_url} alt="Tu comprobante" className="h-28 rounded-lg object-cover" />}
          {p.cita_en && <p className="rounded-lg bg-white px-3 py-2 text-gray-700 ring-1 ring-gray-200">Tu cita para recoger: <strong>{fechaHora(p.cita_en)}</strong></p>}
        </div>
      ) : !pago ? (
        <div className="space-y-3 text-sm text-gray-700">
          <p>Para apartar {p.tipo === "alquiler" ? "tus trajes" : "tu confección"} paga el <strong>{pct} % del total</strong>:</p>
          <p className="text-3xl font-semibold tabular-nums text-noche-900">{bs(adelanto)}<span className="ml-2 text-sm font-normal text-gray-500">de {bs(p.monto_total)}</span></p>
          <p className="text-xs text-gray-500">Primero confirma la reserva con el código que te enviaremos al correo; luego verás el QR para pagar.</p>
          <Boton onClick={() => setOtp(true)} className="w-full">Confirmar reserva</Boton>
        </div>
      ) : (
        <div className="space-y-4 text-sm">
          {p.comprobante_estado === "rechazado" && (
            <div className="rounded-xl border border-red-200 bg-red-50 p-3 text-red-800">
              <p className="font-semibold">No pudimos verificar tu comprobante</p>
              {p.comprobante_motivo && <p>Motivo: {p.comprobante_motivo}</p>}
              <p className="mt-1 text-xs">Paga con el QR y sube el comprobante correcto.</p>
            </div>
          )}
          <div className="rounded-xl bg-marca-50 p-3 text-center">
            <p className="text-xs font-medium uppercase tracking-wide text-marca-700">Adelanto ({pct} %) a pagar</p>
            <p className="text-3xl font-semibold tabular-nums text-noche-900">{bs(pago.monto_a_pagar)}</p>
          </div>
          {pago.qr && (
            <div>
              <TarjetaQr qr={pago.qr} />
              <p className="mt-2 text-center text-xs text-gray-600">1. Escanea con la app de tu banco: el monto y el motivo ya vienen cargados.</p>
            </div>
          )}
          <div className="border-t border-gray-100 pt-3">
            <p className="font-medium text-gray-900">2. Foto del comprobante</p>
            {vista && <img src={vista} alt="Comprobante elegido" className="mt-2 h-28 rounded-lg object-cover" />}
            <label className="mt-2 block cursor-pointer rounded-lg border border-dashed border-gray-300 px-3 py-3 text-center text-sm text-gray-600 hover:border-marca-500">
              {archivo ? "Cambiar foto" : "Elegir foto (JPG o PNG, máx. 4 MB)"}
              <input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(e) => { elegirFoto(e.target.files?.[0]); e.target.value = "" }} />
            </label>
          </div>
          <div className="border-t border-gray-100 pt-3">
            <p className="mb-2 font-medium text-gray-900">3. ¿Cuándo pasas por la tienda?</p>
            {p.cita_en ? <p className="text-gray-700">Tu cita ya está reservada: <strong>{fechaHora(p.cita_en)}</strong></p> : selectorHora}
          </div>
          {error && <Alerta>{error}</Alerta>}
          <Boton className="w-full" variante="oscuro" onClick={revisar}>Ya pagué, enviar comprobante</Boton>
        </div>
      )}

      <Modal abierto={seguro} titulo="¿Estás seguro?" alCerrar={() => setSeguro(false)} pie={<>
        <Boton variante="secundario" onClick={() => setSeguro(false)}>No, volver</Boton>
        <Boton cargando={enviando} onClick={pagar}>Sí, enviar comprobante</Boton>
      </>}>
        <div className="space-y-2 text-sm text-gray-700">
          <p>Vas a enviar el comprobante del pago de <strong>{bs(pago?.monto_a_pagar ?? adelanto)}</strong> por QR para <strong>{p.codigo}</strong>.</p>
          <p>Pasarás por la tienda {p.cita_en ? <strong>{fechaHora(p.cita_en)}</strong> : <>el <strong>{fecha(p.fecha_entrega)}</strong> a las <strong>{hora}</strong></>}.</p>
          {p.tipo === "alquiler" && <p className="text-xs"><strong>Garantía al recoger:</strong> {garantiaTexto}</p>}
          {vista && <img src={vista} alt="Comprobante" className="h-24 rounded-lg object-cover" />}
          <p className="text-xs text-gray-500">El taller verificará tu comprobante. Al aprobarlo, te llega tu recibo por correo.</p>
        </div>
      </Modal>
      <ModalOtp abierto={otp} titulo="Confirma tu reserva" textoBoton="Confirmar reserva"
        descripcion={`Te enviamos un código a tu correo. Al confirmarlo verás el QR para pagar ${bs(adelanto)} (${pct} %).`}
        pedir={() => api<{ message: string }>(`/mis-pedidos/${p.id}/reserva/codigo`, { method: "POST" })}
        confirmar={confirmar} alCerrar={() => setOtp(false)} />
    </Tarjeta>
  )
}
