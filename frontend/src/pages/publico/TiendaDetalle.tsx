import { Link, useParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs } from "../../lib/formato"
import type { Tienda, Vestimenta } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Cargando, ErrorCarga, FotoVestimenta, Insignia, Vacio } from "../../components/ui"

/* Una tienda afiliada con sus datos y sus trajes disponibles. */
export default function TiendaDetalle() {
  const { id } = useParams()
  const { datos: t, cargando, error, recargar } = useCarga(() => api<Tienda>(`/tiendas/${id}`), [id])
  const { datos: trajes } = useCarga(() => api<Vestimenta[]>(`/catalogo/vestimentas?tienda_id=${id}&todos=1`), [id])

  if (cargando) return <Cargando />
  if (error || !t) return <div className="mx-auto max-w-3xl px-4"><ErrorCarga mensaje={error || "Tienda no encontrada."} reintentar={recargar} /></div>

  return (
    <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6">
      <Link to="/tiendas" className="text-sm text-gray-500 hover:text-gray-800">← Todas las tiendas</Link>
      <div className="mt-4 grid gap-8 lg:grid-cols-3">
        <aside className="rounded-2xl border border-gray-200 bg-white p-6">
          {t.foto_url && <img src={t.foto_url} alt="" className="mb-4 aspect-[16/9] w-full rounded-xl object-cover" />}
          <h1 className="font-serif text-3xl font-bold text-noche-900">{t.nombre}</h1>
          <p className="text-marca-600">{t.giro}</p>
          {t.descripcion && <p className="mt-3 text-sm text-gray-600">{t.descripcion}</p>}
          <div className="mt-3 flex flex-wrap gap-1">{t.danzas.map((d) => <Insignia key={d.id} tono="ambar">{d.nombre}</Insignia>)}</div>
          <dl className="mt-5 space-y-2 text-sm">
            <div><dt className="text-gray-500">Dirección</dt><dd className="text-gray-900">{t.direccion}, {t.ciudad}</dd></div>
            <div><dt className="text-gray-500">Celular</dt><dd className="text-gray-900">{t.telefono}</dd></div>
            {t.telefono_fijo && <div><dt className="text-gray-500">Teléfono</dt><dd className="text-gray-900">{t.telefono_fijo}</dd></div>}
            {t.horario && <div><dt className="text-gray-500">Horario</dt><dd className="text-gray-900">{t.horario}</dd></div>}
          </dl>
          {t.mapa_url && <a href={t.mapa_url} target="_blank" rel="noreferrer" className="mt-4 inline-block text-sm font-semibold text-marca-600">Ver en el mapa →</a>}
        </aside>
        <section className="lg:col-span-2">
          <h2 className="font-serif text-2xl font-bold text-noche-900">Trajes de la tienda</h2>
          {!trajes?.length ? <Vacio titulo="Esta tienda todavía no tiene trajes en el catálogo" /> : (
            <div className="mt-4 grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
              {trajes.map((v) => (
                <Link key={v.id} to={`/catalogo/${v.id}`} className="group overflow-hidden rounded-2xl border border-gray-200 bg-white hover:shadow-lg">
                  <FotoVestimenta url={v.imagen_url} nombre={v.nombre} danza={v.danza?.nombre} tipo={v.tipo} className="aspect-[4/5] w-full" />
                  <div className="p-4">
                    <p className="font-semibold text-noche-900">{v.nombre}</p>
                    <p className="text-sm text-gray-600">Desde <strong>{bs(v.precio_desde)}</strong></p>
                    {(v.disponibles ?? 0) > 0 ? <Insignia tono="verde">{v.disponibles} disponibles</Insignia> : <Insignia>Agotado por ahora</Insignia>}
                  </div>
                </Link>
              ))}
            </div>
          )}
        </section>
      </div>
    </div>
  )
}
