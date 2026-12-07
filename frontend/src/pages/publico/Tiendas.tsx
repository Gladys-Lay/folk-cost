import { Link, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import type { Danza, Tienda } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Cargando, ErrorCarga, Insignia, Selector, Vacio } from "../../components/ui"
import { IconoTelefono, IconoUbicacion } from "../../components/ui/Iconos"
import { enlaceWhatsapp } from "../../lib/negocio"

/* Tiendas afiliadas: directorio de tiendas por danza, con dirección y teléfono. */
export default function Tiendas() {
  const [params, setParams] = useSearchParams()
  const danza = params.get("danza") ?? ""
  const { datos: danzas } = useCarga(() => api<Danza[]>("/catalogo/danzas"))
  const { datos, cargando, error, recargar } = useCarga(() => api<Tienda[]>(`/tiendas${danza ? `?danza_id=${danza}` : ""}`), [danza])

  return (
    <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6">
      <p className="text-sm font-semibold uppercase tracking-[0.18em] text-marca-600">Tiendas afiliadas</p>
      <h1 className="mt-1 text-4xl font-bold text-noche-900">Tiendas de trajes folklóricos</h1>
      <p className="mt-2 max-w-3xl text-gray-600">Tiendas aliadas que alquilan sus trajes por nuestra web. Reservas y pagas aquí, y recoges en la tienda.</p>
      <div className="mt-6 max-w-xs">
        <Selector aria-label="Danza" value={danza} onChange={(e) => setParams(e.target.value ? { danza: e.target.value } : {}, { replace: true })}>
          <option value="">Todas las danzas</option>
          {danzas?.map((d) => <option key={d.id} value={d.id}>{d.nombre}</option>)}
        </Selector>
      </div>
      {cargando ? <Cargando /> : error ? <ErrorCarga mensaje={error} reintentar={recargar} /> : !datos?.length ? (
        <div className="mt-8"><Vacio titulo="No hay tiendas para esa danza" /></div>
      ) : (
        <div className="mt-8 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
          {datos.map((t) => (
            <article key={t.id} className="flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white">
              {t.foto_url ? <img src={t.foto_url} alt="" className="aspect-[16/9] w-full object-cover" /> : <div className="aguayo h-2" aria-hidden="true" />}
              <div className="flex flex-1 flex-col p-5">
                <h2 className="font-serif text-xl font-bold text-noche-900">{t.nombre}</h2>
                <p className="text-sm text-marca-600">{t.giro}</p>
                {t.descripcion && <p className="mt-2 text-sm text-gray-600">{t.descripcion}</p>}
                <div className="mt-3 flex flex-wrap gap-1">{t.danzas.map((d) => <Insignia key={d.id} tono="ambar">{d.nombre}</Insignia>)}</div>
                <ul className="mt-4 space-y-1.5 text-sm text-gray-700">
                  <li className="flex gap-2"><IconoUbicacion className="mt-0.5 h-4 w-4 shrink-0 text-marca-600" />{t.direccion}, {t.ciudad}</li>
                  <li className="flex gap-2"><IconoTelefono className="mt-0.5 h-4 w-4 shrink-0 text-marca-600" />{t.telefono}{t.telefono_fijo ? ` · ${t.telefono_fijo}` : ""}</li>
                </ul>
                <div className="mt-auto flex flex-wrap gap-2 pt-5">
                  <Link to={`/tiendas/${t.id}`} className="rounded-lg bg-noche-900 px-4 py-2 text-sm font-semibold text-white hover:bg-noche-700">Ver trajes ({t.vestimentas_count})</Link>
                  <a href={enlaceWhatsapp(`591${t.telefono}`, `Hola ${t.nombre}, vi sus trajes en Folk Cost.`)} target="_blank" rel="noreferrer" className="rounded-lg px-4 py-2 text-sm font-semibold text-[#1f7a4d] ring-1 ring-inset ring-[#1f7a4d]/30 hover:bg-green-50">WhatsApp</a>
                  {t.mapa_url && <a href={t.mapa_url} target="_blank" rel="noreferrer" className="rounded-lg px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-inset ring-gray-200 hover:bg-gray-50">Mapa</a>}
                </div>
              </div>
            </article>
          ))}
        </div>
      )}
    </div>
  )
}
