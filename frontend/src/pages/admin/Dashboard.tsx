import { useState } from "react"
import { Link } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, fecha, GRUPO, type Estado } from "../../lib/formato"
import { useCarga } from "../../lib/useCarga"
import { Cargando, Encabezado, EstadoPedido, ErrorCarga, Insignia, Tarjeta, Vacio } from "../../components/ui"
import { GraficoBarras, GraficoColumnas, Indicador } from "../../components/charts"

type Periodo = "dia" | "semana" | "mes"
interface FilaPeriodo { periodo: string; alquiler: number; confeccion: number; grande: number; pequeno: number; prendas: number; monto: number }
interface PedidoCorto { id: number; codigo: string; tipo: "alquiler" | "confeccion"; cliente: string; vestimenta: string; grupo: string; cantidad: number; estado: Estado; fecha_entrega: string; fecha_devolucion: string; atraso: string | null; evento: string | null }
interface Resumen {
  en_curso: { alquiler: number; confeccion: number }
  fletes_activos: { grande: number; pequeno: number }
  cotizaciones_por_revisar: number
  cotizaciones_esperando: number
  consultas_nuevas: number
  comprobantes_por_revisar: number
  mas_alquilados: { id: number; nombre: string; veces: number; prendas: number }[]
  sin_adelanto: number
  atrasados: number
  prendas: Record<string, number>
  cobrado_mes: number
  adelantos_mes: number
  saldo_por_cobrar: number
  clientes: number
  en_linea: number
  fletes_por: Record<Periodo, FilaPeriodo[]>
  entregas: { atrasadas: number; en_confeccion: number; terminadas: number }
  garantias?: { en_tienda: number; efectivo: number; hoy: number; atrasadas: number; lista: { pedido_id: number; codigo: string; cliente: string | null; grupo: "grande" | "pequeno"; resumen: string; efectivo: number; devolucion: string | null; atrasada: boolean }[] }
  lista_atrasados: PedidoCorto[]
  proximos_recojos: PedidoCorto[]
}

const MESES = ["ene", "feb", "mar", "abr", "may", "jun", "jul", "ago", "sep", "oct", "nov", "dic"]
const etiqueta = (p: Periodo, iso: string) => (p === "mes" ? `${MESES[Number(iso.slice(5, 7)) - 1]} ${iso.slice(2, 4)}` : fecha(iso).slice(0, 5))
const TITULO: Record<Periodo, string> = { dia: "últimos 14 días", semana: "últimas 8 semanas", mes: "últimos 6 meses" }

function ListaPedidos({ pedidos, vacio }: { pedidos: PedidoCorto[]; vacio: string }) {
  if (!pedidos.length) return <Vacio titulo={vacio} />
  return (
    <ul className="divide-y divide-gray-100">
      {pedidos.map((p) => (
        <li key={p.id}>
          <Link to={`/admin/pedidos/${p.id}`} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
            <div className="min-w-0">
              <p className="truncate text-sm font-medium text-gray-900">{p.cliente} · {p.vestimenta}</p>
              <p className="text-xs text-gray-500">{p.tipo === "alquiler" ? "Alquiler" : "Confección"} · {p.cantidad} prendas · {GRUPO[p.grupo]}{p.evento ? ` · ${p.evento}` : ""}</p>
            </div>
            <div className="flex items-center gap-3">
              <span className={`text-sm ${p.atraso ? "font-medium text-red-600" : "text-gray-600"}`}>
                {p.atraso === "devolucion" ? `Devolvía ${fecha(p.fecha_devolucion)}` : p.atraso === "entrega" ? `Entregaba ${fecha(p.fecha_entrega)}` : `${p.tipo === "alquiler" ? "Recoge" : "Entrega"} ${fecha(p.fecha_entrega)}`}
              </span>
              <EstadoPedido estado={p.estado} />
            </div>
          </Link>
        </li>
      ))}
    </ul>
  )
}

export default function Dashboard() {
  const { datos: r, cargando, error, recargar } = useCarga(() => api<Resumen>("/admin/reportes/resumen"))
  const [periodo, setPeriodo] = useState<Periodo>("semana")

  if (cargando) return <Cargando />
  if (error || !r) return <ErrorCarga mensaje={error} reintentar={recargar} />

  const filas = r.fletes_por[periodo]
  const totalPeriodo = filas.reduce((s, f) => s + f.alquiler + f.confeccion, 0)
  const mes = new Date().toLocaleDateString("es-BO", { month: "long" })

  return (
    <>
      <Encabezado titulo="Dashboard" descripcion={`Alquileres, confecciones y cotizaciones · ${mes} ${new Date().getFullYear()}`} />

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Indicador titulo="Pedidos en curso" valor={String(r.en_curso.alquiler + r.en_curso.confeccion)} detalle={`${r.en_curso.alquiler} alquileres · ${r.en_curso.confeccion} confecciones`} />
        <Indicador titulo="Entregas o devoluciones atrasadas" valor={String(r.atrasados)} detalle={r.atrasados ? "Revisa la lista de abajo" : "Todo a tiempo"} alerta={r.atrasados > 0} />
        <Indicador titulo="Cobrado este mes" valor={bs(r.cobrado_mes)} detalle={`${bs(r.adelantos_mes)} en adelantos de reserva`} />
        <Indicador titulo="Saldo por cobrar" valor={bs(r.saldo_por_cobrar)} detalle={`${r.sin_adelanto} solicitud(es) sin adelanto`} />
      </div>

      {(r.cotizaciones_por_revisar > 0 || r.consultas_nuevas > 0 || r.comprobantes_por_revisar > 0) && (
        <div className="mt-4 grid grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gap-3">
          {r.comprobantes_por_revisar > 0 && <Link to="/admin/pedidos?comprobante=1&estado=pendiente" className="flex items-center justify-between rounded-xl border border-amber-300 bg-amber-50 px-5 py-3 text-sm hover:border-amber-500">
            <span><b className="text-noche-900">{r.comprobantes_por_revisar} comprobante(s) de pago QR</b><span className="block text-gray-600">Revisa y registra el adelanto</span></span><span className="font-semibold text-marca-600">Ver →</span>
          </Link>}
          {r.cotizaciones_por_revisar > 0 && <Link to="/admin/cotizaciones" className="flex items-center justify-between rounded-xl border border-marca-200 bg-marca-50 px-5 py-3 text-sm hover:border-marca-500">
            <span><b className="text-noche-900">{r.cotizaciones_por_revisar} cotización(es) por revisar</b><span className="block text-gray-600">{r.cotizaciones_esperando} esperando respuesta del cliente</span></span><span className="font-semibold text-marca-600">Revisar →</span>
          </Link>}
          {r.consultas_nuevas > 0 && <Link to="/admin/consultas" className="flex items-center justify-between rounded-xl border border-marca-200 bg-marca-50 px-5 py-3 text-sm hover:border-marca-500">
            <span><b className="text-noche-900">{r.consultas_nuevas} consulta(s) nuevas</b><span className="block text-gray-600">Desde la página de contacto</span></span><span className="font-semibold text-marca-600">Responder →</span>
          </Link>}
        </div>
      )}

      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        <Tarjeta titulo={`Pedidos por ${periodo === "dia" ? "día" : periodo} · ${TITULO[periodo]}`} className="lg:col-span-2" acciones={
          <div className="inline-flex rounded-lg bg-gray-100 p-0.5" role="tablist" aria-label="Agrupar por">
            {(["dia", "semana", "mes"] as Periodo[]).map((p) => (
              <button key={p} role="tab" aria-selected={periodo === p} onClick={() => setPeriodo(p)}
                className={`rounded-md px-3 py-1 text-xs font-medium transition ${periodo === p ? "bg-white text-noche-900 shadow-sm" : "text-gray-600 hover:text-noche-900"}`}>
                {p === "dia" ? "Día" : p === "semana" ? "Semana" : "Mes"}
              </button>
            ))}
          </div>
        }>
          <p className="-mt-2 mb-3 text-sm text-gray-500">{totalPeriodo} pedidos en el periodo (sin cancelados).</p>
          <GraficoColumnas
            datos={filas.map((f) => ({ etiqueta: etiqueta(periodo, f.periodo), valor: f.alquiler + f.confeccion, detalle: `${f.alquiler} alquileres · ${f.confeccion} confecciones · ${f.prendas} prendas · ${bs(f.monto)}` }))}
            formato={(n) => `${n} pedidos`}
          />
        </Tarjeta>
        <div className="space-y-6">
          <Tarjeta titulo="Entregas">
            <GraficoBarras
              datos={[
                { etiqueta: "Atrasadas", valor: r.entregas.atrasadas, detalle: "Entrega o devolución vencida" },
                { etiqueta: "Terminadas", valor: r.entregas.terminadas, detalle: "Listas o entregadas (30 días)" },
                { etiqueta: "En confección", valor: r.entregas.en_confeccion, detalle: "Confecciones en el taller" },
              ]}
              formato={(n) => `${n}`}
            />
          </Tarjeta>
          <Tarjeta titulo="Prendas" acciones={<Link to="/admin/prendas" className="text-sm text-marca-600 hover:text-marca-700">Ver →</Link>}>
            <GraficoBarras
              datos={[
                { etiqueta: "Disponibles", valor: r.prendas.disponible ?? 0, detalle: "En el catálogo" },
                { etiqueta: "Reservadas", valor: r.prendas.reservada ?? 0, detalle: "Con adelanto" },
                { etiqueta: "Alquiladas", valor: r.prendas.alquilada ?? 0, detalle: "Las tienen los grupos" },
              ]}
              formato={(n) => `${n}`}
            />
          </Tarjeta>
        </div>
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <Tarjeta titulo="Atrasados" sinPadding acciones={r.atrasados > 0 && <Insignia tono="rojo">{r.atrasados}</Insignia>}>
          <ListaPedidos pedidos={r.lista_atrasados} vacio="No hay pedidos atrasados" />
        </Tarjeta>
        <Tarjeta titulo="Próximos recojos y entregas (10 días)" sinPadding acciones={<Link to="/admin/pedidos" className="text-sm text-marca-600 hover:text-marca-700">Todos los pedidos →</Link>}>
          <ListaPedidos pedidos={r.proximos_recojos} vacio="No hay recojos próximos" />
        </Tarjeta>
      </div>

      {r.garantias && (
        <Tarjeta titulo="Garantías en custodia" className="mt-6" sinPadding acciones={<Link to="/admin/pedidos?servicio=alquiler&estado=entregado" className="text-sm text-marca-600 hover:text-marca-700">Alquileres →</Link>}>
          <div className="grid grid-cols-2 gap-3 p-5 sm:grid-cols-4">
            {[["En la tienda ahora", String(r.garantias.en_tienda), ""], ["Efectivo en garantía", bs(r.garantias.efectivo), ""], ["Por devolver hoy", String(r.garantias.hoy), ""],
              ["Con atraso", String(r.garantias.atrasadas), r.garantias.atrasadas ? "rojo" : ""]].map(([t, v, tono]) => (
              <div key={t} className={`rounded-xl border px-4 py-3 ${tono ? "border-red-200 bg-red-50" : "border-gray-200"}`}>
                <p className={`text-xs ${tono ? "text-red-700" : "text-gray-500"}`}>{t}</p>
                <p className={`mt-1 text-2xl font-semibold tabular-nums ${tono ? "text-red-700" : "text-noche-900"}`}>{v}</p>
              </div>
            ))}
          </div>
          {r.garantias.lista.length === 0 ? <p className="border-t border-gray-100 px-5 py-4 text-sm text-gray-500">La tienda no tiene garantías guardadas en este momento.</p> : (
            <div className="overflow-x-auto border-t border-gray-100">
              <table className="w-full min-w-[640px] text-sm">
                <thead className="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                  <tr><th className="px-5 py-2">Pedido</th><th className="px-3 py-2">Garantía</th><th className="px-3 py-2 text-right">Efectivo</th><th className="px-5 py-2">Devolución</th></tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {r.garantias.lista.map((g) => (
                    <tr key={g.pedido_id} className="hover:bg-gray-50">
                      <td className="px-5 py-2.5"><Link to={`/admin/pedidos/${g.pedido_id}`} className="font-medium text-noche-900 hover:text-marca-600">{g.codigo}</Link>
                        <span className="block text-xs text-gray-500">{g.cliente}{g.grupo === "grande" ? " · grupo grande" : ""}</span></td>
                      <td className="px-3 py-2.5 text-gray-700">{g.resumen}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{bs(g.efectivo)}</td>
                      <td className="px-5 py-2.5">{g.devolucion ? fecha(g.devolucion) : "—"}{g.atrasada && <span className="ml-2"><Insignia tono="rojo">Atrasada</Insignia></span>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Tarjeta>
      )}

      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <Tarjeta titulo="Trajes más alquilados" acciones={<Link to="/admin/reportes?tipo=mas-alquilados" className="text-sm text-marca-600 hover:text-marca-700">Reporte →</Link>}>
          {!r.mas_alquilados.length ? <p className="text-sm text-gray-500">Todavía no hay alquileres.</p> : (
            <ol className="space-y-2 text-sm">
              {r.mas_alquilados.map((m, i) => (
                <li key={m.id} className="flex items-center justify-between gap-3">
                  <span className="flex items-center gap-3"><span className="w-5 text-right font-serif text-lg text-marca-600">{i + 1}</span>{m.nombre}</span>
                  <span className="tabular-nums text-gray-600">{m.veces} alquileres · {m.prendas} prendas</span>
                </li>
              ))}
            </ol>
          )}
        </Tarjeta>
        <Tarjeta titulo="Adelantos por QR">
          <p className="text-sm text-gray-600">Consulta quién pagó su adelanto con el QR, cuándo y cuánto. Es un registro de solo lectura.</p>
          {r.comprobantes_por_revisar > 0 && <p className="mt-2 text-sm font-semibold text-amber-700">{r.comprobantes_por_revisar} comprobante(s) esperan revisión.</p>}
          <Link to="/admin/pagos" className="mt-3 inline-block text-sm font-semibold text-marca-600">Ver pagos →</Link>
        </Tarjeta>
      </div>
    </>
  )
}
