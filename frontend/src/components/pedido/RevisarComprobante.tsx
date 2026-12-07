import { useEffect, useState } from "react"
import { api, mensajeDe } from "../../lib/api"
import { bs, fecha, fechaHora } from "../../lib/formato"
import type { Pedido } from "../../lib/tipos"
import { Alerta, AreaTexto, Boton, Campo, Entrada, Modal, useAvisar } from "../ui"
import ImagenPrivada from "../ui/ImagenPrivada"

/*
  Revisión del comprobante de pago por QR (solo el taller):
  ve la foto en grande, la compara con lo que llegó a su banco y
  - Aprueba → se registra el adelanto, el pedido queda reservado y al cliente le llega su recibo.
  - Rechaza (falso o no coincide) → se avisa al cliente con el motivo para que suba otro.
*/
const MOTIVOS = ["El dinero no llegó a la cuenta", "El monto no coincide", "La imagen no es un comprobante válido", "El comprobante es de otro pedido"]

export default function RevisarComprobante({ pedido: p, abierto, alCerrar, alTerminar }: { pedido: Pedido | null; abierto: boolean; alCerrar: () => void; alTerminar: () => void }) {
  const avisar = useAvisar()
  const [modo, setModo] = useState<"ver" | "rechazar">("ver")
  const [referencia, setReferencia] = useState("")
  const [motivo, setMotivo] = useState("")
  const [error, setError] = useState("")
  const [enviando, setEnviando] = useState(false)

  useEffect(() => { if (abierto) { setModo("ver"); setReferencia(""); setMotivo(""); setError("") } }, [abierto, p?.id])
  if (!p) return null
  const monto = p.estado === "pendiente" ? Math.max(0, (p.adelanto_requerido ?? 0) - p.total_pagado) : p.saldo

  const enviar = async (accion: "aprobar" | "rechazar") => {
    if (accion === "rechazar" && motivo.trim().length < 5) return setError("Escribe el motivo del rechazo (se le envía al cliente).")
    setEnviando(true)
    setError("")
    try {
      const r = await api<{ message: string }>(`/admin/pedidos/${p.id}/comprobante/${accion}`, { method: "POST", body: accion === "aprobar" ? { referencia: referencia.trim() || null } : { motivo: motivo.trim() } })
      avisar(r.message)
      alTerminar()
    } catch (e) {
      setError(mensajeDe(e))
    } finally {
      setEnviando(false)
    }
  }

  return (
    <Modal abierto={abierto} titulo={`Comprobante de ${p.cliente?.name ?? "cliente"} · ${p.codigo}`} alCerrar={alCerrar} ancho="max-w-3xl" pie={modo === "ver" ? <>
      <Boton variante="peligro" onClick={() => setModo("rechazar")}>Rechazar</Boton>
      <Boton cargando={enviando} onClick={() => enviar("aprobar")}>Aprobar pago de {bs(monto)}</Boton>
    </> : <>
      <Boton variante="secundario" onClick={() => setModo("ver")}>Volver</Boton>
      <Boton variante="peligro" cargando={enviando} onClick={() => enviar("rechazar")}>Rechazar comprobante</Boton>
    </>}>
      <div className="grid gap-5 md:grid-cols-[minmax(0,1fr)_16rem]">
        <div className="flex max-h-[60vh] items-start justify-center overflow-auto rounded-xl bg-gray-100 p-2">
          {p.comprobante_url ? <ImagenPrivada url={p.comprobante_url} alt="Comprobante enviado por el cliente" className="max-h-[58vh] w-auto rounded-lg object-contain" /> : <p className="p-6 text-sm text-gray-500">Sin imagen.</p>}
        </div>
        <div className="space-y-3 text-sm">
          <div className="rounded-xl bg-marca-50 p-3">
            <p className="text-xs uppercase tracking-wide text-marca-700">Debe haber pagado</p>
            <p className="text-2xl font-bold tabular-nums text-noche-900">{bs(monto)}</p>
            <p className="text-xs text-gray-600">Motivo / glosa: {p.estado === "pendiente" ? "Adelanto" : "Saldo"} {p.codigo}</p>
          </div>
          <dl className="space-y-1.5 text-gray-700">
            <div><dt className="inline text-gray-500">Cliente: </dt><dd className="inline font-medium">{p.cliente?.name}</dd></div>
            {p.cliente?.telefono && <div><dt className="inline text-gray-500">Celular: </dt><dd className="inline">{p.cliente.telefono}</dd></div>}
            <div><dt className="inline text-gray-500">Traje: </dt><dd className="inline">{p.vestimenta?.nombre} · {p.cantidad} prenda(s)</dd></div>
            <div><dt className="inline text-gray-500">Recojo: </dt><dd className="inline">{fecha(p.fecha_entrega)}{p.cita_en ? ` · cita ${fechaHora(p.cita_en)}` : ""}</dd></div>
            {p.comprobante_en && <div><dt className="inline text-gray-500">Enviado: </dt><dd className="inline">{fechaHora(p.comprobante_en)}</dd></div>}
          </dl>
          <p className="rounded-lg bg-gray-50 p-2 text-xs text-gray-600">Revisa en la app de tu banco que llegó un depósito por ese monto, con la misma fecha y la glosa del pedido.</p>
          {modo === "ver" ? (
            <Campo etiqueta="N.° de transacción (opcional)" ayuda="Quedará en el cobro.">
              <Entrada maxLength={100} value={referencia} onChange={(e) => setReferencia(e.target.value)} placeholder="Ej.: 778899" />
            </Campo>
          ) : (
            <div className="space-y-2">
              <p className="font-semibold text-red-700">¿Por qué lo rechazas?</p>
              <div className="flex flex-wrap gap-1.5">
                {MOTIVOS.map((m) => <button key={m} type="button" onClick={() => setMotivo(m)} className={`rounded-full px-2.5 py-1 text-xs ring-1 ring-inset ${motivo === m ? "bg-red-600 text-white ring-red-600" : "text-gray-700 ring-gray-300 hover:ring-red-400"}`}>{m}</button>)}
              </div>
              <AreaTexto rows={2} maxLength={255} value={motivo} onChange={(e) => setMotivo(e.target.value)} placeholder="El cliente recibirá este motivo por correo." />
            </div>
          )}
          {error && <Alerta>{error}</Alerta>}
        </div>
      </div>
    </Modal>
  )
}
