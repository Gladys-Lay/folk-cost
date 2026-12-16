import { Link, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, ESTADO_COTIZACION, fecha, fechaHora, GRUPO } from "../../lib/formato"
import type { Cotizacion, Paginado } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import AdelantosPorAceptar from "../../components/pedido/AdelantosPorAceptar"
import { Cargando, Encabezado, Entrada, ErrorCarga, Insignia, Paginacion, Tabla, Tarjeta, td, th, Vacio } from "../../components/ui"

type Respuesta = Paginado<Cotizacion> & { por_estado: Record<string, number>; adelantos_por_aceptar: Cotizacion[] }

const PESTANAS = [
  { valor: "solicitada", texto: "Por revisar" },
  { valor: "enviada", texto: "Esperando al cliente" },
  { valor: "aceptada", texto: "Aceptadas" },
  { valor: "rechazada", texto: "Rechazadas" },
  { valor: "vencida", texto: "Vencidas" },
  { valor: "", texto: "Todas" },
]

/* Cotizaciones de confección: el taller revisa el cálculo, ajusta el precio y lo envía al cliente. */
export default function Cotizaciones() {
  const [params, setParams] = useSearchParams()
  const estado = params.get("estado") ?? "solicitada"
  const consulta = new URLSearchParams(params)
  if (estado) consulta.set("estado", estado)
  else consulta.delete("estado")
  const { datos, cargando, error, recargar } = useCarga(() => api<Respuesta>(`/admin/cotizaciones?${consulta}`), [consulta.toString()])

  const filtro = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    n.set(clave, valor)
    if (clave !== "page") n.delete("page")
    setParams(n, { replace: true })
  }
  const total = (e: string) => (e ? datos?.por_estado?.[e] ?? 0 : Object.values(datos?.por_estado ?? {}).reduce((a, b) => a + b, 0))

  return (
    <>
      <Encabezado titulo="Cotizaciones" descripcion="Solicitudes de confección: revisa el cálculo automático, ajusta el precio si hace falta y envíalo al cliente por correo. Cuando el cliente paga el adelanto, lo aceptas aquí y el pedido pasa a Pedidos." />
      <AdelantosPorAceptar lista={datos?.adelantos_por_aceptar} />
      <div className="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Estado">
        {PESTANAS.map((p) => (
          <button key={p.valor} role="tab" aria-selected={estado === p.valor} onClick={() => filtro("estado", p.valor)}
            className={`rounded-full border px-3.5 py-1.5 text-sm font-medium transition ${estado === p.valor ? "border-noche-900 bg-noche-900 text-white" : "border-gray-200 bg-white text-gray-700 hover:border-marca-500"}`}>
            {p.texto} <span className="ml-1 text-xs opacity-70">{datos ? total(p.valor) : ""}</span>
          </button>
        ))}
      </div>
      <Tarjeta sinPadding>
        <div className="flex flex-wrap gap-3 border-b border-gray-100 p-4">
          <Entrada className="max-w-sm" placeholder="Buscar por cliente o grupo..." defaultValue={params.get("q") ?? ""} onChange={(e) => filtro("q", e.target.value)} aria-label="Buscar" />
        </div>
        {cargando ? <Cargando /> : error ? <div className="px-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.data.length ? (
          <Vacio titulo="No hay cotizaciones en este estado" descripcion="Las solicitudes llegan desde la página «Confección por cantidad»." />
        ) : (
          <>
            <Tabla>
              <thead><tr><th className={th}>Solicitud</th><th className={th}>Cliente</th><th className={th}>Traje</th><th className={`${th} text-right`}>Prendas</th><th className={th}>Para el</th><th className={`${th} text-right`}>Total</th><th className={th}>Estado</th><th className={th}>Cita</th><th className={th}>Adelanto</th><th className={th}></th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {datos.data.map((c) => (
                  <tr key={c.id} className="hover:bg-gray-50">
                    <td className={td}>
                      <Link to={`/admin/cotizaciones/${c.id}`} className="font-medium text-marca-600 hover:text-marca-700">{c.nombre_grupo ?? "Sin nombre de grupo"}</Link>
                      <p className="text-xs text-gray-400">{c.codigo} · {fecha(c.created_at)}</p>
                    </td>
                    <td className={td}>{c.cliente?.name}<p className="text-xs text-gray-400">{c.cliente?.telefono}</p></td>
                    <td className={td}>{c.vestimenta?.nombre}</td>
                    <td className={`${td} text-right tabular-nums`}>{c.cantidad}<p className="text-xs text-gray-400">{GRUPO[c.grupo]}</p></td>
                    <td className={td}>{fecha(c.fecha_requerida)}</td>
                    <td className={`${td} text-right tabular-nums`}>{bs(c.monto_total)}</td>
                    <td className={td}><Insignia tono={ESTADO_COTIZACION[c.estado].tono}>{ESTADO_COTIZACION[c.estado].nombre}</Insignia></td>
                    <td className={td}>{c.cita_en ? <span className="whitespace-nowrap text-xs">{fechaHora(c.cita_en)}<br /><span className={c.cita_estado === "atendida" ? "text-emerald-700" : c.cita_estado === "no_asistio" ? "text-red-600" : "text-marca-700"}>{{ pendiente: "Programada", atendida: "Atendida", no_asistio: "No asistió" }[c.cita_estado ?? "pendiente"]}</span></span> : <span className="text-xs text-gray-400">Sin cita</span>}</td>
                    <td className={td}>{c.adelanto_en ? <Insignia tono="verde">Aceptado {bs(c.adelanto_monto)}</Insignia> : c.adelanto_estado === "revision" ? <Insignia tono="ambar">Por aceptar</Insignia> : <span className="text-xs text-gray-400">—</span>}</td>
                    <td className={td}><Link to={`/admin/cotizaciones/${c.id}`} className="whitespace-nowrap text-sm font-semibold text-marca-600 hover:text-marca-700">{c.estado === "solicitada" ? "Revisar y enviar →" : "Abrir →"}</Link></td>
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
