import { useEffect, useState } from "react"
import { Link, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, CATEGORIA, num } from "../../lib/formato"
import type { Danza, Vestimenta } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Cargando, Entrada, ErrorCarga, FotoVestimenta, Insignia, Selector, Vacio } from "../../components/ui"

/*
  Catálogo de alquiler: solo trajes con prendas disponibles. Cuando todas las prendas de un traje
  están reservadas, desaparece y vuelve al devolverlas (con su nueva salida).
  Categorías: Todo, Mujer, Hombre y Niños. Buscador por nombre del traje o de la danza, y filtros por danza, talla y precio.
*/
const PESTANAS = [["", "Todo"], ["Mujer", "Mujer"], ["Hombre", "Hombre"], ["Niño", "Niños"]]
const PILDORA = ["bg-marca-500/15 text-marca-700", "bg-sky-500/10 text-sky-800", "bg-emerald-500/10 text-emerald-800"]

export default function Catalogo() {
  const [params, setParams] = useSearchParams()
  const filtros = { tipo: params.get("tipo") ?? "", danza_id: params.get("danza") ?? "", ofertas: params.get("ofertas") ?? "", orden: params.get("orden") ?? "nombre", q: params.get("q") ?? "", talla: params.get("talla") ?? "" }
  const ninos = filtros.tipo === "Niño"

  const { datos: danzas } = useCarga(() => api<Danza[]>("/catalogo/danzas"))
  const { datos, cargando, error, recargar } = useCarga(
    () => api<Vestimenta[]>(`/catalogo/vestimentas?${new URLSearchParams(Object.entries(filtros).filter(([, v]) => v))}`),
    [params.toString()]
  )

  const cambiar = (clave: string, valor: string) => {
    const nuevo = new URLSearchParams(params)
    if (valor) nuevo.set(clave, valor)
    else nuevo.delete(clave)
    setParams(nuevo, { replace: true })
  }

  // El buscador espera a que el cliente deje de escribir para no consultar en cada letra
  const [texto, setTexto] = useState(filtros.q)
  useEffect(() => {
    const t = setTimeout(() => { if (texto.trim() !== filtros.q) cambiar("q", texto.trim()) }, 350)
    return () => clearTimeout(t)
  }, [texto]) // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6">
      <p className="text-sm font-semibold uppercase tracking-[0.18em] text-marca-600">{ninos ? "Trajes infantiles" : "Catálogo de alquiler"}</p>
      <h1 className="mt-1 text-4xl font-bold text-noche-900">{ninos ? "Trajes para niños" : "Trajes disponibles"}</h1>
      <p className="mt-2 max-w-3xl text-gray-600">
        {ninos
          ? "Vestimentas folklóricas infantiles por danza y talla (4 a 14 años). Precio de alquiler por prenda y por evento."
          : "Precio de alquiler por prenda y por evento. Cada traje indica si es de 1ra salida (estreno), 2da o 3ra: mientras más salidas, más barato."}
        {" "}¿Necesitas trajes nuevos para tu grupo? <Link to="/confeccion" className="font-semibold text-marca-600 hover:text-marca-700">Pide una cotización de confección</Link>.
      </p>

      <div className="mt-6 flex flex-wrap gap-2" role="tablist" aria-label="Categoría">
        {PESTANAS.map(([valor, texto]) => (
          <button key={texto} role="tab" aria-selected={filtros.tipo === valor} onClick={() => cambiar("tipo", valor)}
            className={`rounded-full px-5 py-2 text-sm font-semibold transition ${filtros.tipo === valor ? "bg-noche-900 text-marca-400" : "bg-white text-gray-700 ring-1 ring-inset ring-gray-200 hover:ring-marca-400"}`}>
            {texto}
          </button>
        ))}
        <button role="tab" aria-selected={filtros.ofertas === "1"} onClick={() => cambiar("ofertas", filtros.ofertas ? "" : "1")}
          className={`rounded-full px-5 py-2 text-sm font-semibold transition ${filtros.ofertas ? "bg-red-700 text-white" : "bg-white text-red-700 ring-1 ring-inset ring-red-200 hover:ring-red-400"}`}>
          % Ofertas
        </button>
      </div>

      <div className="mt-4 grid gap-3 rounded-2xl border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr]">
        <Entrada type="search" aria-label="Buscar traje" placeholder="Buscar traje: caporal, morenada..." maxLength={60} value={texto} onChange={(e) => setTexto(e.target.value)} className="sm:col-span-2 lg:col-span-1" />
        <Selector aria-label="Danza" value={filtros.danza_id} onChange={(e) => cambiar("danza", e.target.value)}>
          <option value="">Todas las danzas</option>
          {danzas?.map((d) => <option key={d.id} value={d.id}>{d.nombre}</option>)}
        </Selector>
        <Selector aria-label="Talla" value={filtros.talla} onChange={(e) => cambiar("talla", e.target.value)}>
          <option value="">Todas las tallas</option>
          {(ninos ? ["4", "6", "8", "10", "12", "14"] : filtros.tipo ? ["S", "M", "L", "XL"] : ["S", "M", "L", "XL", "4", "6", "8", "10", "12", "14"]).map((t) => (
            <option key={t} value={t}>{/^\d/.test(t) ? `Talla ${t} (niño)` : `Talla ${t}`}</option>
          ))}
        </Selector>
        <Selector aria-label="Ordenar" value={filtros.orden} onChange={(e) => cambiar("orden", e.target.value)}>
          <option value="nombre">Ordenar por nombre</option>
          <option value="populares">Más alquilados</option>
          <option value="precio_asc">Precio: menor a mayor</option>
          <option value="precio_desc">Precio: mayor a menor</option>
        </Selector>
      </div>

      {error ? <ErrorCarga mensaje={error} reintentar={recargar} /> : cargando || !datos ? <Cargando /> : datos.length === 0 ? (
        <div className="mt-8"><Vacio titulo={filtros.q ? `No encontramos «${filtros.q}»` : "No hay trajes disponibles con esos filtros"} descripcion="Puede que estén todos reservados: vuelven al catálogo cuando los devuelven. También puedes pedir su confección." /></div>
      ) : (
        <div className="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          {datos.map((v) => (
            <Link key={v.id} to={`/catalogo/${v.id}`} className="group flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white transition hover:-translate-y-0.5 hover:border-marca-400 hover:shadow-lg">
              <div className="relative">
                <FotoVestimenta url={v.imagen_url} nombre={v.nombre} danza={v.danza?.nombre} tipo={v.tipo} className="aspect-[4/5] w-full" />
                {v.novedad && <span className="absolute left-3 top-3 rounded-full bg-marca-500 px-2.5 py-1 text-xs font-bold text-noche-900">Novedad</span>}
                {(v.oferta_vigente ?? 0) > 0 && <span className="absolute right-3 top-3 rounded-full bg-red-700 px-2.5 py-1 text-xs font-bold text-white">−{v.oferta_vigente} %</span>}
              </div>
              <div className="flex flex-1 flex-col p-5">
                <div className="flex flex-wrap gap-2">
                  <Insignia>{v.danza?.nombre}</Insignia>
                  <Insignia>{CATEGORIA[v.tipo] ?? v.tipo}</Insignia>
                  <Insignia tono="verde">{num(v.disponibles)} disponibles</Insignia>
                </div>
                <h2 className="mt-3 font-serif text-lg font-bold text-noche-900 group-hover:text-marca-600">{v.nombre}</h2>
                <ul className="mt-3 space-y-1.5" aria-label="Salidas disponibles">
                  {v.salidas?.filter((s) => s.disponibles > 0).map((s) => (
                    <li key={s.salida} className="flex items-center justify-between text-sm">
                      <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${PILDORA[s.salida - 1]}`}>{s.nombre}</span>
                      <span className="text-gray-500">{s.disponibles} · {s.precio_lista && s.precio_lista > s.precio && <s className="mr-1 text-xs">{bs(s.precio_lista)}</s>}<strong className="font-semibold text-noche-900">{bs(s.precio)}</strong></span>
                    </li>
                  ))}
                </ul>
                <div className="mt-auto flex items-end justify-between pt-4">
                  <div>
                    <p className="text-xs text-gray-500">Alquiler desde</p>
                    <p className="text-lg font-semibold text-noche-900">{bs(v.precio_desde)}</p>
                  </div>
                  <span className="text-sm font-semibold text-marca-600 group-hover:text-marca-700">Ver traje →</span>
                </div>
              </div>
            </Link>
          ))}
        </div>
      )}
    </div>
  )
}
