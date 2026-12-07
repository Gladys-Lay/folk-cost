import { useState } from "react"
import { useSearchParams } from "react-router-dom"
import { api, mensajeDe } from "../../lib/api"
import { fechaHora } from "../../lib/formato"
import type { Paginado } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { AreaTexto, Boton, Campo, Cargando, Encabezado, ErrorCarga, Insignia, Modal, Paginacion, Tarjeta, useAvisar, Vacio } from "../../components/ui"

interface Consulta {
  id: number
  nombre: string
  email: string
  telefono: string | null
  asunto: "alquiler" | "confeccion" | "ninos" | "otro"
  mensaje: string
  estado: "nueva" | "atendida"
  respuesta: string | null
  atendida_en: string | null
  created_at: string
}
const ASUNTO = { alquiler: "Alquiler", confeccion: "Confección", ninos: "Trajes para niños", otro: "Otra consulta" }

/* Bandeja de mensajes del formulario de Contacto. */
export default function Consultas() {
  const avisar = useAvisar()
  const [params, setParams] = useSearchParams()
  const estado = params.get("estado") ?? "nueva"
  const consulta = new URLSearchParams(params)
  if (estado) consulta.set("estado", estado)
  else consulta.delete("estado")
  const { datos, cargando, error, recargar } = useCarga(() => api<Paginado<Consulta> & { nuevas: number }>(`/admin/consultas?${consulta}`), [consulta.toString()])
  const [abierta, setAbierta] = useState<Consulta | null>(null)
  const [respuesta, setRespuesta] = useState("")
  const [guardando, setGuardando] = useState(false)

  const filtro = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    n.set(clave, valor)
    if (clave !== "page") n.delete("page")
    setParams(n, { replace: true })
  }

  const atender = async () => {
    if (!abierta) return
    setGuardando(true)
    try {
      const r = await api<{ message: string }>(`/admin/consultas/${abierta.id}`, { method: "PATCH", body: { respuesta: respuesta.trim() || null } })
      avisar(r.message)
      setAbierta(null)
      recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
    } finally {
      setGuardando(false)
    }
  }

  const pestanas = [{ v: "nueva", t: `Nuevas${datos ? ` (${datos.nuevas})` : ""}` }, { v: "atendida", t: "Atendidas" }, { v: "", t: "Todas" }]

  return (
    <>
      <Encabezado titulo="Consultas" descripcion="Mensajes que llegan desde la página de Contacto. Responde por WhatsApp o correo y márcalas como atendidas." />
      <div className="mb-4 flex gap-2" role="tablist">
        {pestanas.map((p) => (
          <button key={p.v} role="tab" aria-selected={estado === p.v} onClick={() => filtro("estado", p.v)}
            className={`rounded-full border px-3.5 py-1.5 text-sm font-medium transition ${estado === p.v ? "border-noche-900 bg-noche-900 text-white" : "border-gray-200 bg-white text-gray-700 hover:border-marca-500"}`}>{p.t}</button>
        ))}
      </div>
      {cargando ? <Cargando /> : error ? <ErrorCarga mensaje={error} reintentar={recargar} /> : !datos?.data.length ? (
        <Tarjeta><Vacio titulo={estado === "nueva" ? "No hay consultas nuevas" : "No hay consultas"} /></Tarjeta>
      ) : (
        <div className="space-y-3">
          {datos.data.map((c) => (
            <Tarjeta key={c.id}>
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <p className="font-medium text-gray-900">{c.nombre} <span className="ml-1 text-sm font-normal text-gray-500">{c.email}{c.telefono && ` · ${c.telefono}`}</span></p>
                  <p className="text-xs text-gray-500">{fechaHora(c.created_at)} · {ASUNTO[c.asunto]}</p>
                </div>
                {c.estado === "nueva" ? <Insignia tono="ambar">Nueva</Insignia> : <Insignia tono="verde">Atendida</Insignia>}
              </div>
              <p className="mt-3 whitespace-pre-line text-sm text-gray-700">{c.mensaje}</p>
              {c.respuesta && <p className="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600"><span className="block text-xs font-medium text-gray-500">Respuesta · {c.atendida_en && fechaHora(c.atendida_en)}</span>{c.respuesta}</p>}
              <div className="mt-3 flex flex-wrap gap-2 text-sm">
                {c.telefono && <a className="rounded-lg border border-gray-200 px-3 py-1.5 font-medium text-gray-700 hover:border-marca-500" target="_blank" rel="noreferrer" href={`https://wa.me/591${c.telefono}?text=${encodeURIComponent(`Hola ${c.nombre}, te escribimos por tu consulta en Folk Cost.`)}`}>WhatsApp</a>}
                <a className="rounded-lg border border-gray-200 px-3 py-1.5 font-medium text-gray-700 hover:border-marca-500" href={`mailto:${c.email}?subject=${encodeURIComponent("Tu consulta en Folk Cost")}`}>Correo</a>
                {c.estado === "nueva" && <Boton className="py-1.5" onClick={() => { setAbierta(c); setRespuesta("") }}>Marcar como atendida</Boton>}
              </div>
            </Tarjeta>
          ))}
          <Paginacion pagina={datos.current_page} ultima={datos.last_page} total={datos.total} desde={datos.from} hasta={datos.to} alCambiar={(p) => filtro("page", String(p))} />
        </div>
      )}

      <Modal abierto={Boolean(abierta)} titulo="Marcar como atendida" alCerrar={() => setAbierta(null)} pie={<>
        <Boton variante="secundario" onClick={() => setAbierta(null)}>Volver</Boton>
        <Boton cargando={guardando} onClick={atender}>Guardar</Boton>
      </>}>
        <Campo etiqueta="¿Qué se le respondió? (opcional, queda como registro)">
          <AreaTexto rows={4} maxLength={2000} value={respuesta} onChange={(e) => setRespuesta(e.target.value)} />
        </Campo>
      </Modal>
    </>
  )
}
