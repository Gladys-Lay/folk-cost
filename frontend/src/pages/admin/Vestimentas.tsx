import { useState } from "react"
import { Link, useSearchParams } from "react-router-dom"
import Danzas from "./Danzas"
import { api } from "../../lib/api"
import { bs, CATEGORIA } from "../../lib/formato"
import type { Vestimenta } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { BotonLink, Cargando, Encabezado, ErrorCarga, FotoVestimenta, Insignia, Tabla, Tarjeta, td, th, Vacio } from "../../components/ui"

const CATEGORIAS = ["", "Mujer", "Hombre", "Niño", "Unisex"]

/* Catálogo y categorías en una sola pantalla: pestaña "Trajes" y pestaña "Categorías y danzas". */
export default function Vestimentas({ soloNinos = false }: { soloNinos?: boolean }) {
  const [params, setParams] = useSearchParams()
  const verCategorias = params.get("ver") === "categorias"
  const { datos: todos, cargando, error, recargar } = useCarga(() => api<Vestimenta[]>("/admin/vestimentas"))
  const [categoria, setCategoria] = useState("")
  const filtro = soloNinos ? "Niño" : categoria
  const datos = todos?.filter((v) => !filtro || v.tipo === filtro)

  return (
    <>
      <Encabezado titulo={soloNinos ? "Trajes infantiles" : "Catálogo de trajes"}
        descripcion={soloNinos ? "Trajes para niños y niñas por danza, con tallas 4 a 14." : "Trajes del catálogo: fotos, descripción, categoría, precio de alquiler por salida y materiales para confección."}
        acciones={!verCategorias && <BotonLink to="/admin/vestimentas/nueva">Nuevo traje</BotonLink>} />
      <div className="mb-5 flex gap-1 border-b border-gray-200" role="tablist" aria-label="Catálogo">
        {[["", "Trajes"], ["categorias", "Categorías y danzas"]].map(([k, t]) => (
          <button key={k} role="tab" aria-selected={(params.get("ver") ?? "") === k} onClick={() => setParams(k ? { ver: k } : {}, { replace: true })}
            className={`-mb-px border-b-2 px-4 py-2 text-sm font-semibold transition ${(params.get("ver") ?? "") === k ? "border-marca-500 text-noche-900" : "border-transparent text-gray-500 hover:text-gray-800"}`}>{t}</button>
        ))}
      </div>
      {verCategorias ? <Danzas embebido /> : <>
      {!soloNinos && (
        <div className="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Categoría">
          {CATEGORIAS.map((c) => (
            <button key={c} role="tab" aria-selected={categoria === c} onClick={() => setCategoria(c)}
              className={`rounded-full border px-3.5 py-1.5 text-sm font-medium transition ${categoria === c ? "border-noche-900 bg-noche-900 text-white" : "border-gray-200 bg-white text-gray-700 hover:border-marca-500"}`}>
              {c ? CATEGORIA[c] ?? c : "Todos"}
              <span className="ml-1.5 text-xs opacity-70">{todos ? todos.filter((v) => !c || v.tipo === c).length : ""}</span>
            </button>
          ))}
        </div>
      )}
      <Tarjeta sinPadding>
        {cargando ? <Cargando /> : error ? <div className="px-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.length ? (
          <Vacio titulo={soloNinos ? "Aún no hay trajes infantiles" : "No hay trajes en esta categoría"} accion={<BotonLink to="/admin/vestimentas/nueva">Crear la primera</BotonLink>} />
        ) : (
          <Tabla>
            <thead><tr><th className={th}>Traje</th><th className={th}><span className="sr-only">Editar</span></th><th className={th}>Danza</th><th className={th}>Alquiler 1ra · 2da · 3ra</th><th className={`${th} text-right`}>Costo confección</th><th className={`${th} text-right`}>Prendas</th><th className={`${th} text-right`}>Pedidos</th><th className={th}>Catálogo</th></tr></thead>
            <tbody className="divide-y divide-gray-100">
              {datos.map((v) => (
                <tr key={v.id} className="hover:bg-gray-50">
                  <td className={td}>
                    <Link to={`/admin/vestimentas/${v.id}`} className="flex items-center gap-3">
                      <FotoVestimenta url={v.imagen_url} nombre={v.nombre} danza={v.danza?.nombre} tipo={v.tipo} className="h-10 w-10 rounded-lg" />
                      <span><span className="font-medium text-marca-600 hover:text-marca-700">{v.nombre}</span><span className="block text-xs text-gray-400">{CATEGORIA[v.tipo] ?? v.tipo} · {v.materiales_count} materiales</span></span>
                    </Link>
                  </td>
                  <td className={`${td} whitespace-nowrap`}>
                    <Link to={`/admin/vestimentas/${v.id}`} className="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold text-marca-700 ring-1 ring-inset ring-marca-200 hover:bg-marca-50" aria-label={`Editar ${v.nombre}`}>
                      <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" /></svg>
                      Editar
                    </Link>
                  </td>
                  <td className={td}>{v.danza?.nombre}</td>
                  <td className={`${td} tabular-nums`}>{bs(v.precio_salida_1)} · {bs(v.precio_salida_2)} · {bs(v.precio_salida_3)}</td>
                  <td className={`${td} text-right tabular-nums`}>{v.precio_base != null ? bs(v.precio_base) : <span className="text-gray-400">Sin materiales</span>}</td>
                  <td className={`${td} text-right tabular-nums`}><Link to={`/admin/prendas?vestimenta_id=${v.id}`} className="hover:text-marca-700">{v.prendas_disponibles_count} / {v.prendas_count}</Link><span className="block text-xs text-gray-400">disponibles</span></td>
                  <td className={`${td} text-right tabular-nums`}>{v.pedidos_count}</td>
                  <td className={td}>{v.activo ? <Insignia tono="verde">Visible</Insignia> : <Insignia>Oculto</Insignia>}{v.destacado && <span className="ml-1"><Insignia tono="ambar">Destacado</Insignia></span>}</td>
                </tr>
              ))}
            </tbody>
          </Tabla>
        )}
      </Tarjeta>
      </>}
    </>
  )
}
