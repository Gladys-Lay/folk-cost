import { useState } from "react"
import { Link, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, ESTADOS, fecha, fechaHora, nombreSalida, textoTallas } from "../../lib/formato"
import ImagenPrivada from "../../components/ui/ImagenPrivada"
import RevisarComprobante from "../../components/pedido/RevisarComprobante"
import type { Paginado, Pedido } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Cargando, Encabezado, Entrada, EstadoPedido, ErrorCarga, Insignia, Paginacion, Selector, Tabla, Tarjeta, td, th, Vacio } from "../../components/ui"

type Respuesta = Paginado<Pedido> & { activos_por_grupo: { grande: number; pequeno: number } }

const TEXTOS = {
  alquiler: { titulo: "Alquileres", descripcion: "Trajes alquilados por grupos pequeños (menos de 24 prendas), de adultos y de niños. Los grupos grandes están en Pedidos." },
  confeccion: { titulo: "Confección en proceso", descripcion: "Solo los pedidos que el taller está confeccionando ahora." },
  todos: { titulo: "Pedidos", descripcion: "Todos los pedidos de alquiler y confección, con su estado." },
}

/* Pedidos divididos en dos grupos: grandes (24 prendas o más) y pequeños. Sin columna de código. */
export default function Pedidos({ tipo }: { tipo?: "alquiler" | "confeccion" }) {
  const [params, setParams] = useSearchParams()
  // Alquileres = solo grupos pequeños; Confección = solo en proceso; Pedidos = todo, con pestañas por grupo
  const grupo = tipo === "alquiler" ? "pequeno" : params.get("grupo") === "pequeno" ? "pequeno" : "grande"
  const conPestanas = !tipo
  const consulta = new URLSearchParams(params)
  if (tipo !== "confeccion") consulta.set("grupo", grupo)
  const soloComprobantes = params.get("comprobante") === "1"
  if (soloComprobantes) consulta.delete("grupo")
  if (tipo) consulta.set("tipo", tipo)
  if (!params.get("estado")) consulta.set("estado", "activos")
  if (params.get("estado") === "todos") consulta.delete("estado")
  if (tipo === "confeccion") consulta.set("estado", "en_confeccion")
  const { datos, cargando, error, recargar } = useCarga(() => api<Respuesta>(`/admin/pedidos?${consulta}`), [consulta.toString()])

  // Comprobantes de pago por QR que esperan la revisión del taller (solo en Alquileres y Pedidos)
  const verificar = useCarga(() => (tipo === "confeccion" ? Promise.resolve([] as Pedido[]) : api<Pedido[]>(`/admin/comprobantes-por-verificar${tipo ? `?tipo=${tipo}` : ""}`)), [tipo])
  const [revisando, setRevisando] = useState<Pedido | null>(null)

  const filtro = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    if (valor) n.set(clave, valor)
    else n.delete(clave)
    if (clave !== "page") n.delete("page")
    setParams(n, { replace: true })
  }

  const pestana = (g: "grande" | "pequeno", texto: string, detalle: string) => (
    <button type="button" role="tab" aria-selected={grupo === g} onClick={() => filtro("grupo", g === "grande" ? "" : g)}
      className={`flex-1 rounded-xl px-4 py-3 text-left transition sm:flex-none sm:px-6 ${grupo === g ? "bg-white shadow-sm ring-1 ring-gray-200" : "hover:bg-white/60"}`}>
      <span className="flex items-center gap-2 text-sm font-semibold text-noche-900">{texto}
        <span className="rounded-full bg-marca-500 px-2 py-0.5 text-xs text-noche-900">{datos?.activos_por_grupo[g] ?? "…"}</span>
      </span>
      <span className="block text-xs text-gray-500">{detalle}</span>
    </button>
  )

  return (
    <>
      <Encabezado titulo={TEXTOS[tipo ?? "todos"].titulo} descripcion={TEXTOS[tipo ?? "todos"].descripcion}
        acciones={tipo === "confeccion" && <Link to="/admin/cotizaciones" className="text-sm font-semibold text-marca-600 hover:text-marca-700">Ver cotizaciones →</Link>} />
      {!!verificar.datos?.length && (
        <section className="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="font-serif text-lg font-bold text-noche-900">Comprobantes por verificar <span className="ml-1 rounded-full bg-amber-500 px-2 py-0.5 text-sm text-white">{verificar.datos.length}</span></h2>
            <p className="text-xs text-amber-800">Revisa cada pago en tu banco y aprueba o rechaza. El pedido se reserva recién al aprobar.</p>
          </div>
          <ul className="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {verificar.datos.map((p) => (
              <li key={p.id} className="flex gap-3 rounded-xl border border-amber-100 bg-white p-3 shadow-sm">
                <button type="button" onClick={() => setRevisando(p)} className="shrink-0" aria-label="Ver comprobante en grande">
                  {p.comprobante_url && <ImagenPrivada url={p.comprobante_url} alt="Comprobante" className="h-24 w-20 rounded-lg object-cover ring-1 ring-gray-200" />}
                </button>
                <div className="min-w-0 flex-1 text-sm">
                  <p className="truncate font-semibold text-noche-900">{p.cliente?.name}</p>
                  <p className="truncate text-xs text-gray-500">{p.codigo} · {p.vestimenta?.nombre}</p>
                  <p className="mt-1 text-xs text-gray-600">Debe pagar <strong className="text-noche-900">{bs(Math.max(0, (p.adelanto_requerido ?? 0) - p.total_pagado))}</strong> · enviado {p.comprobante_en ? fechaHora(p.comprobante_en) : ""}</p>
                  <button type="button" onClick={() => setRevisando(p)} className="mt-2 rounded-lg bg-noche-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-noche-700">Revisar comprobante</button>
                </div>
              </li>
            ))}
          </ul>
        </section>
      )}
      <RevisarComprobante pedido={revisando} abierto={Boolean(revisando)} alCerrar={() => setRevisando(null)} alTerminar={() => { setRevisando(null); verificar.recargar(); recargar() }} />
      {conPestanas && (
        <div className="mb-4 flex gap-2 rounded-2xl bg-gray-100 p-1.5" role="tablist" aria-label="Grupo">
          {pestana("grande", "Grupos grandes", "24 prendas o más · fraternidades, bloques")}
          {pestana("pequeno", "Grupos pequeños", "Menos de 24 prendas")}
        </div>
      )}
      <Tarjeta sinPadding>
        <div className="grid gap-3 border-b border-gray-100 p-4 sm:grid-cols-4">
          <Entrada placeholder="Buscar cliente o evento..." defaultValue={params.get("q") ?? ""} onChange={(e) => filtro("q", e.target.value)} aria-label="Buscar cliente o evento" />
          {tipo !== "confeccion" && <Selector value={params.get("estado") ?? ""} onChange={(e) => filtro("estado", e.target.value)} aria-label="Estado">
            <option value="">En curso</option>
            <option value="atrasados">Atrasados</option>
            <option value="todos">Todos</option>
            {Object.entries(ESTADOS).filter(([k]) => tipo !== "alquiler" || !["en_confeccion", "listo"].includes(k)).map(([k, v]) => <option key={k} value={k}>{v.nombre}</option>)}
          </Selector>}
          <Entrada type="date" value={params.get("desde") ?? ""} onChange={(e) => filtro("desde", e.target.value)} aria-label="Recojo desde" title="Recojo desde" />
          <Entrada type="date" value={params.get("hasta") ?? ""} onChange={(e) => filtro("hasta", e.target.value)} aria-label="Recojo hasta" title="Recojo hasta" />
        </div>
        {cargando ? <Cargando /> : error ? <div className="px-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.data.length ? (
          <Vacio titulo={tipo === "confeccion" ? "No hay confecciones en proceso" : `No hay pedidos de ${grupo === "grande" ? "grupos grandes" : "grupos pequeños"} con esos filtros`} />
        ) : (
          <>
            <Tabla>
              <thead><tr>
                <th className={th}>Cliente</th>{!tipo && <th className={th}>Servicio</th>}<th className={th}>Traje y prendas</th><th className={th}>Grupo / evento</th><th className={th}>{tipo === "confeccion" ? "Entrega" : "Recojo → devolución"}</th>
                <th className={th}>Estado</th><th className={`${th} text-right`}>Total</th><th className={`${th} text-right`}>Saldo</th>
              </tr></thead>
              <tbody className="divide-y divide-gray-100">
                {datos.data.map((p) => (
                  <tr key={p.id} className="hover:bg-gray-50">
                    <td className={td}>
                      <Link to={`/admin/pedidos/${p.id}`} className="font-medium text-noche-900 hover:text-marca-700">{p.cliente?.name}</Link>
                      <p className="text-xs text-gray-500">{p.cliente?.telefono}</p>
                    </td>
                    {!tipo && <td className={td}><Insignia tono={p.tipo === "alquiler" ? "verde" : "ambar"}>{p.tipo === "alquiler" ? "Alquiler" : "Confección"}</Insignia></td>}
                    <td className={td}>
                      {p.vestimenta?.nombre}{p.vestimenta?.tipo === "Niño" && <span className="ml-1.5"><Insignia tono="ambar">Infantil</Insignia></span>}
                      <p className="text-xs text-gray-500">{p.cantidad} prendas · {textoTallas(p.tallas)}</p>
                      {p.tienda && <p className="text-xs text-marca-700">Tienda: {p.tienda.nombre}</p>}
                      {p.tipo === "alquiler" && <p className="mt-0.5"><Insignia>{nombreSalida(p.salida ?? 1)}</Insignia></p>}
                    </td>
                    <td className={td}>{p.nombre_grupo ?? ""}{p.nombre_grupo && p.evento ? " · " : ""}{p.evento ?? ""}{!p.nombre_grupo && !p.evento && <span className="text-gray-400">—</span>}</td>
                    <td className={td}>
                      {p.tipo === "alquiler" ? `${fecha(p.fecha_entrega)} → ${fecha(p.fecha_devolucion)}` : fecha(p.fecha_entrega)}
                      {p.atraso && <p className="text-xs font-semibold text-red-600">{p.atraso === "entrega" ? "Entrega atrasada" : "Devolución atrasada"}</p>}
                    </td>
                    <td className={td}><EstadoPedido estado={p.estado} />{p.comprobante_estado === "pendiente" && <button type="button" onClick={(e) => { e.preventDefault(); e.stopPropagation(); setRevisando(p) }} className="mt-1 block whitespace-nowrap text-xs font-semibold text-amber-700 underline">Comprobante por verificar</button>}
                      {p.comprobante_estado === "rechazado" && <p className="mt-1 whitespace-nowrap text-xs font-semibold text-red-600">Comprobante rechazado</p>}</td>
                    <td className={`${td} text-right tabular-nums`}>{bs(p.monto_total)}</td>
                    <td className={`${td} text-right tabular-nums ${p.saldo > 0 && p.estado !== "cancelado" ? "text-amber-700" : "text-gray-400"}`}>{p.estado === "cancelado" ? "—" : bs(p.saldo)}</td>
                  </tr>
                ))}
              </tbody>
            </Tabla>
            <Paginacion pagina={datos.current_page} ultima={datos.last_page} total={datos.total} desde={datos.from} hasta={datos.to} alCambiar={(p) => filtro("page", String(p))} />
          </>
        )}
      </Tarjeta>
    </>
  )
}
