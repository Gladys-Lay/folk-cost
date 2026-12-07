import { Link, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, ESTADO_COTIZACION, fecha, GRUPO, nombreSalida, textoTallas } from "../../lib/formato"
import type { Cotizacion, Pedido } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { BotonLink, Cargando, EstadoPedido, ErrorCarga, FotoVestimenta, Insignia, Vacio } from "../../components/ui"

type Pestana = "alquiler" | "confeccion" | "cotizaciones"
const PESTANAS: [Pestana, string][] = [["alquiler", "Alquileres"], ["confeccion", "Confecciones"], ["cotizaciones", "Cotizaciones"]]

/* Mis pedidos: alquileres, pedidos de confección y cotizaciones del cliente. */
export default function MisPedidos() {
  const [params, setParams] = useSearchParams()
  const pestana = (params.get("ver") as Pestana) ?? "alquiler"
  const pedidos = useCarga(() => api<Pedido[]>("/mis-pedidos"))
  const cotizaciones = useCarga(() => api<Cotizacion[]>("/mis-pedidos/cotizaciones"))

  const lista = (pedidos.datos ?? []).filter((p) => p.tipo === pestana)
  const cuenta = (t: Pestana) => t === "cotizaciones" ? cotizaciones.datos?.filter((c) => c.estado === "enviada").length : (pedidos.datos ?? []).filter((p) => p.tipo === t && !["devuelto", "cancelado"].includes(p.estado) && !(p.tipo === "confeccion" && p.estado === "entregado")).length

  return (
    <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-3xl font-bold text-noche-900">Mis pedidos</h1>
          <p className="mt-1 text-sm text-gray-500">Alquileres, confecciones y cotizaciones, con su estado y saldo.</p>
        </div>
        <div className="flex gap-2">
          <BotonLink to="/catalogo" variante="secundario">Alquilar</BotonLink>
          <BotonLink to="/confeccion">Pedir confección</BotonLink>
        </div>
      </div>

      <div className="mt-6 flex gap-1 rounded-xl bg-gray-100 p-1" role="tablist">
        {PESTANAS.map(([t, texto]) => (
          <button key={t} role="tab" aria-selected={pestana === t} onClick={() => setParams({ ver: t }, { replace: true })}
            className={`min-w-0 flex-1 truncate rounded-lg px-2 py-2 text-xs font-semibold transition sm:px-4 sm:text-sm ${pestana === t ? "bg-white text-noche-900 shadow-sm" : "text-gray-600 hover:text-noche-900"}`}>
            {texto}{(cuenta(t) ?? 0) > 0 && <span className="ml-1 rounded-full bg-marca-500 px-1.5 py-0.5 text-[10px] text-noche-900 sm:ml-2 sm:text-[11px]">{cuenta(t)}</span>}
          </button>
        ))}
      </div>

      <div className="mt-6">
        {pestana === "cotizaciones" ? (
          cotizaciones.cargando ? <Cargando /> : cotizaciones.error ? <ErrorCarga mensaje={cotizaciones.error} reintentar={cotizaciones.recargar} /> : !cotizaciones.datos?.length ? (
            <div className="rounded-2xl border border-gray-200 bg-white"><Vacio titulo="No tienes cotizaciones" descripcion="Pide la confección de trajes para tu grupo y el taller te enviará el precio." accion={<BotonLink to="/confeccion">Pedir confección</BotonLink>} /></div>
          ) : (
            <ul className="grid gap-4 md:grid-cols-2">
              {cotizaciones.datos.map((c) => (
                <li key={c.id}>
                  <Link to={`/mis-pedidos/cotizaciones/${c.id}`} className="flex h-full gap-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-marca-400 hover:shadow-md">
                    <FotoVestimenta url={c.vestimenta?.imagen_url} nombre={c.vestimenta?.nombre ?? ""} danza={c.vestimenta?.danza?.nombre} tipo={c.vestimenta?.tipo} className="h-24 w-20 shrink-0 rounded-xl sm:h-28 sm:w-24" />
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-start justify-between gap-2">
                        <p className="font-semibold text-noche-900">{c.vestimenta?.nombre}{c.nombre_grupo ? ` · ${c.nombre_grupo}` : ""}</p>
                        <Insignia tono={ESTADO_COTIZACION[c.estado].tono}>{ESTADO_COTIZACION[c.estado].nombre}</Insignia>
                      </div>
                      <p className="mt-0.5 text-sm text-gray-500">{c.cantidad} prendas · {textoTallas(c.tallas)} · para el {fecha(c.fecha_requerida)}</p>
                      <p className="mt-2 text-sm">{c.estado === "solicitada" ? <span className="text-gray-500">Estimado {bs(c.monto_total)} · el taller está revisando</span> : <strong className="text-noche-900">Total {bs(c.monto_total)}</strong>}
                        {c.estado === "enviada" && <span className="ml-2 font-semibold text-marca-600">Responde antes del {fecha(c.valida_hasta)} →</span>}</p>
                    </div>
                  </Link>
                </li>
              ))}
            </ul>
          )
        ) : pedidos.cargando ? <Cargando /> : pedidos.error ? <ErrorCarga mensaje={pedidos.error} reintentar={pedidos.recargar} /> : !lista.length ? (
          <div className="rounded-2xl border border-gray-200 bg-white">
            {pestana === "alquiler"
              ? <Vacio titulo="Todavía no tienes alquileres" descripcion="Elige trajes disponibles del catálogo." accion={<BotonLink to="/catalogo">Ver catálogo</BotonLink>} />
              : <Vacio titulo="Todavía no tienes pedidos de confección" descripcion="Se crean cuando aceptas una cotización." accion={<BotonLink to="/confeccion">Pedir confección</BotonLink>} />}
          </div>
        ) : (
          <ul className="grid gap-4 md:grid-cols-2">
            {lista.map((p) => (
              <li key={p.id}>
                <Link to={`/mis-pedidos/${p.id}`} className="flex h-full gap-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-marca-400 hover:shadow-md">
                  <FotoVestimenta url={p.vestimenta?.imagen_url} nombre={p.vestimenta?.nombre ?? ""} danza={p.vestimenta?.danza?.nombre} tipo={p.vestimenta?.tipo} className="h-24 w-20 shrink-0 rounded-xl sm:h-28 sm:w-24" />
                  <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                      <p className="font-semibold text-noche-900">{p.vestimenta?.nombre} <span className="ml-1 align-middle"><Insignia tono={p.grupo === "grande" ? "azul" : "gris"}>{GRUPO[p.grupo]}</Insignia></span></p>
                      <EstadoPedido estado={p.estado} />
                    </div>
                    <p className="mt-0.5 text-sm text-gray-500">{p.cantidad} prenda(s) · {textoTallas(p.tallas)}{p.tipo === "alquiler" ? ` · ${nombreSalida(p.salida ?? 1)}` : ""}{p.evento ? ` · ${p.evento}` : ""}</p>
                    <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                      <span className="font-semibold text-noche-900">{bs(p.monto_total)}</span>
                      {p.saldo > 0 && p.estado !== "cancelado" && <span className="text-amber-700">Saldo {bs(p.saldo)}</span>}
                      <span className="text-gray-500">{p.tipo === "alquiler" ? `Recojo ${fecha(p.fecha_entrega)} · Devolución ${fecha(p.fecha_devolucion)}` : `Entrega ${fecha(p.fecha_entrega)}`}</span>
                      {p.estado === "pendiente" && <span className="font-medium text-amber-700">Deja tu adelanto para reservar</span>}
                      {p.atraso && <span className="font-medium text-red-600">{p.atraso === "devolucion" ? "Devolución atrasada" : "Entrega atrasada"}</span>}
                    </div>
                  </div>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  )
}
