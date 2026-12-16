import { useEffect, useState } from "react"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { bs, fechaHora, hoyISO, nombreSalida, textoTallas } from "../../lib/formato"
import type { Pedido } from "../../lib/tipos"
import { Alerta, Boton, Campo, Entrada, Modal, Selector, useAvisar } from "../ui"
import { CamposGarantia, cuerpoGarantia, errorGarantia, garantiaPara, ReglaGarantia, type DatosGarantia } from "./Garantia"

/*
  Recojo de un alquiler desde la lista (Alquileres / Pedidos), sin entrar al detalle:
  1) si falta el saldo, se cobra aquí mismo;
  2) quién recoge los trajes;
  3) la garantía que deja (documento, efectivo, objetos) según la regla del grupo.
  Al guardar, el pedido pasa a "Entregado" y las prendas quedan como alquiladas.
*/
export default function RegistrarRecojo({ pedido: p, alCerrar, alTerminar }: { pedido: Pedido | null; alCerrar: () => void; alTerminar: () => void }) {
  const avisar = useAvisar()
  const [recibe, setRecibe] = useState("")
  const [garantia, setGarantia] = useState<DatosGarantia>(garantiaPara(null))
  const [metodo, setMetodo] = useState("efectivo")
  const [referencia, setReferencia] = useState("")
  const [error, setError] = useState("")
  const [guardando, setGuardando] = useState(false)

  useEffect(() => {
    if (!p) return
    setRecibe(p.cliente?.name ?? "")
    setGarantia(garantiaPara(p.reglas_garantia))
    setMetodo("efectivo")
    setReferencia("")
    setError("")
  }, [p])

  if (!p) return null
  const saldo = Math.max(0, Math.ceil(p.saldo))
  const grande = p.reglas_garantia?.grupo === "grande"

  const guardar = async () => {
    if (!/^[\p{L}\s.'-]{3,120}$/u.test(recibe.trim())) return setError(grande ? "Escribe el nombre del encargado que recoge (solo letras)." : "Escribe el nombre de quien recoge los trajes (solo letras).")
    const eg = errorGarantia(garantia, p.reglas_garantia)
    if (eg) return setError(eg)
    if (saldo > 0 && metodo !== "efectivo" && !referencia.trim()) return setError("Indica el número de comprobante del pago del saldo.")
    setGuardando(true)
    setError("")
    try {
      if (saldo > 0) {
        await api(`/admin/pedidos/${p.id}/pagos`, { method: "POST", body: { tipo: "saldo", monto: saldo, metodo, referencia: referencia.trim() || null, fecha_pago: hoyISO() } })
      }
      await api(`/admin/pedidos/${p.id}/estado`, { method: "PATCH", body: { estado: "entregado", recibido_por: recibe.trim(), garantia: cuerpoGarantia(garantia) } })
      avisar(`Recojo registrado: ${p.cliente?.name} se llevó los trajes y su garantía quedó en custodia.`)
      alTerminar()
    } catch (e) {
      setError(e instanceof ApiError ? Object.values(e.errores ?? {})[0] ?? e.message : mensajeDe(e))
    } finally {
      setGuardando(false)
    }
  }

  return (
    <Modal abierto titulo="Registrar recojo y garantía" ancho="max-w-2xl" alCerrar={alCerrar} pie={<>
      <Boton variante="secundario" onClick={alCerrar}>Volver</Boton>
      <Boton cargando={guardando} onClick={guardar}>{saldo > 0 ? `Cobrar ${bs(saldo)} y entregar` : "Entregar trajes"}</Boton>
    </>}>
      <div className="space-y-4 text-sm">
        <div className="rounded-xl bg-gray-50 p-3 ring-1 ring-gray-200">
          <p className="font-semibold text-noche-900">{p.cliente?.name} · {p.vestimenta?.nombre}</p>
          <p className="text-xs text-gray-600">{p.cantidad} {p.cantidad === 1 ? "prenda" : "prendas"} · {textoTallas(p.tallas)}{p.salida ? ` · ${nombreSalida(p.salida)}` : ""}{p.evento ? ` · ${p.evento}` : ""}</p>
          {p.cita_en && <p className="mt-1 text-xs text-gray-600">Cita de recojo: {fechaHora(p.cita_en)}</p>}
        </div>

        <section>
          <h3 className="mb-2 font-semibold text-noche-900">1. Saldo</h3>
          {saldo > 0 ? (
            <div className="grid gap-3 sm:grid-cols-2">
              <Campo etiqueta={`Cobrar el saldo: ${bs(saldo)}`}>
                <Selector value={metodo} onChange={(e) => setMetodo(e.target.value)}>
                  <option value="efectivo">Efectivo</option>
                  <option value="qr">QR</option>
                  <option value="transferencia">Transferencia</option>
                </Selector>
              </Campo>
              {metodo !== "efectivo" && <Campo etiqueta="N.º de comprobante"><Entrada value={referencia} maxLength={60} onChange={(e) => setReferencia(e.target.value)} /></Campo>}
            </div>
          ) : <p className="rounded-lg bg-emerald-50 px-3 py-2 text-emerald-800 ring-1 ring-emerald-200">El pedido ya está pagado por completo.</p>}
        </section>

        <section>
          <h3 className="mb-2 font-semibold text-noche-900">2. {grande ? "Encargado que recoge" : "Quién recoge"}</h3>
          <Entrada value={recibe} maxLength={120} onChange={(e) => setRecibe(e.target.value)} placeholder="Nombre y apellido" aria-label="Quién recoge" />
        </section>

        <section>
          <h3 className="mb-2 font-semibold text-noche-900">3. Garantía que deja</h3>
          {p.reglas_garantia && <ReglaGarantia reglas={p.reglas_garantia} />}
          <CamposGarantia valor={garantia} alCambiar={setGarantia} />
          <p className="mt-2 text-xs text-gray-500">Se le envía la constancia de la garantía por correo y se le devuelve cuando entregue los trajes.</p>
        </section>

        {error && <Alerta>{error}</Alerta>}
      </div>
    </Modal>
  )
}
