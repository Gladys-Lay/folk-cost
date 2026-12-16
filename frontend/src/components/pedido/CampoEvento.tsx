import { api } from "../../lib/api"
import { fecha } from "../../lib/formato"
import type { Evento } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Campo, Entrada, Selector } from "../ui"

/** Lo que el cliente indicó: un evento del calendario (id) u otro que no está registrado (texto). Nunca los dos. */
export interface EventoElegido { evento_id: number | null; otro: string | null }
export const SIN_EVENTO: EventoElegido = { evento_id: null, otro: null }

/** Campos que se envían a la API: evento_id, o el nombre escrito en «evento» si es otro. */
export const cuerpoEvento = (e: EventoElegido) => ({ evento_id: e.evento_id, evento: e.evento_id ? null : e.otro?.trim() || null })

/*
  Evento del pedido o de la cotización: una lista con los eventos del calendario del negocio,
  más «Otro evento…» (aparece un campo para escribirlo) y «Sin evento».
*/
export default function CampoEvento({ valor, alCambiar, className }: { valor: EventoElegido; alCambiar: (e: EventoElegido) => void; className?: string }) {
  const { datos: eventos } = useCarga(() => api<Evento[]>("/eventos"))
  const seleccion = valor.evento_id ? String(valor.evento_id) : valor.otro !== null ? "otro" : ""
  return (
    <div className={`grid gap-3 sm:grid-cols-2 ${className ?? ""}`}>
      <Campo etiqueta="Evento (opcional)">
        <Selector value={seleccion} onChange={(e) => {
          const v = e.target.value
          alCambiar(v === "" ? SIN_EVENTO : v === "otro" ? { evento_id: null, otro: valor.otro ?? "" } : { evento_id: Number(v), otro: null })
        }}>
          <option value="">Sin evento</option>
          {eventos?.map((x) => <option key={x.id} value={x.id}>{x.nombre}{x.fecha_inicio ? ` · ${fecha(x.fecha_inicio)}` : ""}</option>)}
          <option value="otro">Otro evento…</option>
        </Selector>
      </Campo>
      {seleccion === "otro" && (
        <Campo etiqueta="¿Cuál?">
          <Entrada maxLength={120} autoFocus value={valor.otro ?? ""} placeholder="Ej.: Aniversario del colegio" onChange={(e) => alCambiar({ evento_id: null, otro: e.target.value })} />
        </Campo>
      )}
    </div>
  )
}
