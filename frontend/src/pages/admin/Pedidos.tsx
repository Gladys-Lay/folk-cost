import { useState } from "react"
import { Link, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, ESTADOS, fecha, fechaHora, nombreSalida, textoTallas } from "../../lib/formato"
import ImagenPrivada from "../../components/ui/ImagenPrivada"
import RevisarComprobante from "../../components/pedido/RevisarComprobante"
import AdelantosPorAceptar from "../../components/pedido/AdelantosPorAceptar"
import RegistrarRecojo from "../../components/pedido/RegistrarRecojo"
import type { Cotizacion, Paginado, Pedido } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Cargando, Encabezado, Entrada, EstadoPedido, ErrorCarga, Insignia, Paginacion, Selector, Tabla, Tarjeta, td, th, Vacio } from "../../components/ui"

type Servicio = "alquiler" | "confeccion" | ""
type Respuesta = Paginado<Pedido> & { activos_por_grupo: { grande: number; pequeno: number }; activos_por_tipo: { alquiler: number; confeccion: number } }

const DESCRIPCION: Record<string, string> = {
  alquiler: "Trajes alquilados: reservas, recojos con su garantía y devoluciones.",
  confeccion: "Trajes que el taller confecciona. Elige «En confección» para ver solo lo que se está cosiendo.",
  "": "Todos los pedidos de alquiler y confección, con su estado.",
}

/*
  Pedidos: UNA sola lista con pestañas por servicio (Alquiler · Confección · Todos) y filtro por grupo.
  Reemplaza a las antiguas páginas «Alquileres» y «Confección en proceso», que mostraban los mismos pedidos.
*/
export default function Pedidos() {
  const [params, setParams] = useSearchParams()
  const servicio = (["alquiler", "confeccion"].includes(params.get("servicio") ?? "") ? params.get("servicio") : "") as Servicio
  const grupo = params.get("grupo") ?? ""
  const consulta = new URLSearchParams(params)
  consulta.delete("servicio")
  if (servicio) consulta.set("tipo", servicio)
  const soloComprobantes = params.get("comprobante") === "1"
  if (soloComprobantes) consulta.delete("grupo")
  if (!params.get("estado")) consulta.set("estado", "activos")
  if (params.get("estado") === "todos") consulta.delete("estado")
  const { datos, cargando, error, recargar } = useCarga(() => api<Respuesta>(`/admin/pedidos?${consulta}`), [consulta.toString()])

  // Comprobantes de reservas pagadas por QR que esperan la revisión del taller
  const verificar = useCarga(() => (servicio === "confeccion" ? Promise.resolve([] as Pedido[]) : api<Pedido[]>(`/admin/comprobantes-por-verificar${servicio ? `?tipo=${servicio}` : ""}`)), [servicio])
  const [revisando, setRevisando] = useState<Pedido | null>(null)
  const [recojo, setRecojo] = useState<Pedido | null>(null)
  // Adelantos de confección pagados que el administrador debe aceptar para que el pedido entre aquí
  const adelantos = useCarga(() => (servicio === "alquiler" ? Promise.resolve(null) : api<{ adelantos_por_aceptar: Cotizacion[] }>("/admin/cotizaciones?por_pagina=1&estado=enviada")), [servicio])

  const filtro = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    if (valor) n.set(clave, valor)
    else n.delete(clave)
    if (clave !== "page") n.delete("page")
    if (clave === "servicio") n.delete("estado")   // cada pestaña empieza en «En curso»
    setParams(n, { replace: true })
  }

  const pestana = (s: Servicio, texto: string, cuantos?: number) => (
    <button type="button" role="tab" aria-selected={servicio === s} onClick={() => filtro("servicio", s)}
      className={`flex-1 rounded-xl px-4 py-2.5 text-sm font-semibold transition sm:flex-none sm:px-6 ${servicio === s ? "bg-white text-noche-900 shadow-sm ring-1 ring-gray-200" : "text-gray-600 hover:bg-white/60"}`}>
      {texto}{cuantos !== undefined && <span className="ml-2 rounded-full bg-marca-500 px-2 py-0.5 text-xs text-noche-900">{cuantos}</span>}
    </button>
  )

  return (
    <>
      <Encabezado titulo="Pedidos" descripcion={DESCRIPCION[servicio]}
        acciones={servicio === "confeccion" && <Link to="/admin/cotizaciones" className="text-sm font-semibold text-marca-600 hover:text-marca-700">Ver cotizaciones →</Link>} />
      <AdelantosPorAceptar lista={adelantos.datos?.adelantos_por_aceptar} />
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
      <RegistrarRecojo pedido={recojo} alCerrar={() => setRecojo(null)} alTerminar={() => { setRecojo(null); recargar() }} />
      <RevisarComprobante pedido={revisando} abierto={Boolean(revisando)} alCerrar={() => setRevisando(null)} alTerminar={() => { setRevisando(null); verificar.recargar(); recargar() }} />
      <div className="mb-4 flex gap-2 rounded-2xl bg-gray-100 p-1.5" role="tablist" aria-label="Servicio">
        {pestana("alquiler", "Alquiler", datos?.activos_por_tipo.alquiler)}
        {pestana("confeccion", "Confección", datos?.activos_por_tipo.confeccion)}
        {pestana("", "Todos")}
      </div>
      <Tarjeta sinPadding>
        <div className="grid gap-3 border-b border-gray-100 p-4 sm:grid-cols-2 lg:grid-cols-5">
          <Entrada placeholder="Buscar cliente o evento..." defaultValue={params.get("q") ?? ""} onChange={(e) => filtro("q", e.target.value)} aria-label="Buscar cliente o evento" />
          <Selector value={grupo} onChange={(e) => filtro("grupo", e.target.value)} aria-label="Grupo">
            <option value="">Todos los grupos</option>
            <option value="grande">Grandes · 24 o más ({datos?.activos_por_grupo.grande ?? "…"})</option>
            <option value="pequeno">Pequeños · menos de 24 ({datos?.activos_por_grupo.pequeno ?? "…"})</option>
          </Selector>
          <Selector value={params.get("estado") ?? ""} onChange={(e) => filtro("estado", e.target.value)} aria-label="Estado">
            <option value="">En curso</option>
            <option value="atrasados">Atrasados</option>
            <option value="todos">Todos</option>
            {Object.entries(ESTADOS).filter(([k]) => servicio !== "alquiler" || !["en_confeccion", "listo"].includes(k)).map(([k, v]) => <option key={k} value={k}>{v.nombre}</option>)}
          </Selector>
          <Entrada type="date" value={params.get("desde") ?? ""} onChange={(e) => filtro("desde", e.target.value)} aria-label="Recojo desde" title="Recojo desde" />
          <Entrada type="date" value={params.get("hasta") ?? ""} onChange={(e) => filtro("hasta", e.target.value)} aria-label="Recojo hasta" title="Recojo hasta" />
        </div>
        {cargando ? <Cargando /> : error ? <div className="px-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.data.length ? (
          <Vacio titulo={`No hay pedidos${servicio === "alquiler" ? " de alquiler" : servicio === "confeccion" ? " de confección" : ""}${grupo === "grande" ? " de grupos grandes" : grupo === "pequeno" ? " de grupos pequeños" : ""} con esos filtros`} />
        ) : (
          <>
            <Tabla>
              <thead><tr>
                <th className={th}>Cliente</th>{!servicio && <th className={th}>Servicio</th>}<th className={th}>Traje y prendas</th><th className={th}>Grupo / evento</th><th className={th}>{servicio === "confeccion" ? "Entrega" : "Recojo → devolución"}</th>
                <th className={th}>Estado</th><th className={`${th} text-right`}>Total</th><th className={`${th} text-right`}>Saldo</th>
              </tr></thead>
              <tbody className="divide-y divide-gray-100">
                {datos.data.map((p) => (
                  <tr key={p.id} className="hover:bg-gray-50">
                    <td className={td}>
                      <Link to={`/admin/pedidos/${p.id}`} className="font-medium text-noche-900 hover:text-marca-700">{p.cliente?.name}</Link>
                      <p className="text-xs text-gray-500">{p.cliente?.telefono}</p>
                    </td>
                    {!servicio && <td className={td}><Insignia tono={p.tipo === "alquiler" ? "verde" : "ambar"}>{p.tipo === "alquiler" ? "Alquiler" : "Confección"}</Insignia></td>}
                    <td className={td}>
                      {p.vestimenta?.nombre}{p.vestimenta?.tipo === "Niño" && <span className="ml-1.5"><Insignia tono="ambar">Infantil</Insignia></span>}
                      <p className="text-xs text-gray-500">{p.cantidad} prendas · {textoTallas(p.tallas)} · grupo {p.grupo === "grande" ? "grande" : "pequeño"}</p>
                      {p.tipo === "alquiler" && <p className="mt-0.5"><Insignia>{nombreSalida(p.salida ?? 1)}</Insignia></p>}
                    </td>
                    <td className={td}>{p.nombre_grupo ?? ""}{p.nombre_grupo && p.evento ? " · " : ""}{p.evento ?? ""}{!p.nombre_grupo && !p.evento && <span className="text-gray-400">—</span>}</td>
                    <td className={td}>
                      {p.tipo === "alquiler" ? `${fecha(p.fecha_entrega)} → ${fecha(p.fecha_devolucion)}` : fecha(p.fecha_entrega)}
                      {p.atraso && <p className="text-xs font-semibold text-red-600">{p.atraso === "entrega" ? "Entrega atrasada" : "Devolución atrasada"}</p>}
                    </td>
                    <td className={td}><EstadoPedido estado={p.estado} />{p.comprobante_estado === "pendiente" && <button type="button" onClick={(e) => { e.preventDefault(); e.stopPropagation(); setRevisando(p) }} className="mt-1 block whitespace-nowrap text-xs font-semibold text-amber-700 underline">Comprobante por verificar</button>}
                      {p.comprobante_estado === "rechazado" && <p className="mt-1 whitespace-nowrap text-xs font-semibold text-red-600">Comprobante rechazado</p>}
                      {p.tipo === "alquiler" && p.estado === "reservado" && (
                        <button type="button" onClick={() => setRecojo(p)} className="mt-1.5 block whitespace-nowrap rounded-lg bg-noche-900 px-2.5 py-1 text-xs font-semibold text-white hover:bg-noche-700">Registrar recojo</button>
                      )}
                      {p.garantia && (
                        <p className={`mt-1 max-w-[12rem] text-xs ${p.garantia.devuelta ? "text-gray-400" : "font-medium text-sky-700"}`} title={p.garantia.observaciones ?? undefined}>
                          🛡 {p.garantia.documento}{p.garantia.monto_efectivo ? ` · ${bs(p.garantia.monto_efectivo)}` : ""}{p.garantia.objetos_dejados ? ` · ${p.garantia.objetos_dejados}` : ""}
                          <span className="block">{p.garantia.devuelta ? "Garantía devuelta" : "En custodia"}</span>
                        </p>
                      )}</td>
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
