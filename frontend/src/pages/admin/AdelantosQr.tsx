import { Link, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, fecha, fechaHora } from "../../lib/formato"
import type { Paginado } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Cargando, Encabezado, Entrada, ErrorCarga, Paginacion, Tabla, Tarjeta, td, th, Vacio } from "../../components/ui"

interface PagoQr {
  id: number
  monto: number
  tipo: "adelanto" | "saldo" | "otro"
  referencia: string | null
  fecha_pago: string
  created_at: string
  pedido: { id: number; codigo: string; tipo: string; monto_total: number; cliente: { name: string; telefono: string } | null; vestimenta: { nombre: string } | null }
  registrado_por: { name: string } | null
}
interface PorRevisar { id: number; codigo: string; monto_total: number; comprobante_en: string; cliente: { name: string; telefono: string } | null; vestimenta: { nombre: string } | null }
interface Respuesta { pagos: Paginado<PagoQr>; total: number; por_revisar: PorRevisar[] }

/* Registro de adelantos pagados por QR: nombres, fechas y montos. Es de solo lectura (no se edita ni se borra). */
export default function AdelantosQr() {
  const [params, setParams] = useSearchParams()
  const { datos, cargando, error, recargar } = useCarga(() => api<Respuesta>(`/admin/adelantos-qr?${params}`), [params.toString()])
  const filtro = (k: string, v: string) => {
    const n = new URLSearchParams(params)
    if (v) n.set(k, v)
    else n.delete(k)
    if (k !== "page") n.delete("page")
    setParams(n, { replace: true })
  }

  return (
    <>
      <Encabezado titulo="Adelantos por QR" descripcion="Registro de los adelantos que los clientes pagaron con el QR del negocio. Solo se puede consultar: no se edita ni se borra." />
      {!!datos?.por_revisar.length && (
        <Tarjeta titulo={`Comprobantes por revisar (${datos.por_revisar.length})`} className="mb-6" sinPadding>
          <Tabla>
            <thead><tr><th className={th}>Cliente</th><th className={th}>Pedido</th><th className={th}>Enviado</th><th className={`${th} text-right`}>Total del pedido</th></tr></thead>
            <tbody className="divide-y divide-gray-100">
              {datos.por_revisar.map((p) => (
                <tr key={p.id}>
                  <td className={td}>{p.cliente?.name}<p className="text-xs text-gray-500">Cel. {p.cliente?.telefono}</p></td>
                  <td className={td}><Link to={`/admin/pedidos/${p.id}`} className="font-medium text-marca-600">{p.codigo}</Link><p className="text-xs text-gray-500">{p.vestimenta?.nombre}</p></td>
                  <td className={td}>{fechaHora(p.comprobante_en)}</td>
                  <td className={`${td} text-right tabular-nums`}>{bs(p.monto_total)}</td>
                </tr>
              ))}
            </tbody>
          </Tabla>
          <p className="px-4 py-3 text-xs text-gray-500">Abre el pedido, revisa la foto del comprobante y registra el pago con la referencia del banco.</p>
        </Tarjeta>
      )}
      <Tarjeta sinPadding>
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          <label className="text-xs text-gray-500">Desde<Entrada type="date" value={params.get("desde") ?? ""} onChange={(e) => filtro("desde", e.target.value)} /></label>
          <label className="text-xs text-gray-500">Hasta<Entrada type="date" value={params.get("hasta") ?? ""} onChange={(e) => filtro("hasta", e.target.value)} /></label>
          <label className="min-w-56 flex-1 text-xs text-gray-500">Buscar<Entrada placeholder="Nombre del cliente o código" defaultValue={params.get("q") ?? ""} onChange={(e) => filtro("q", e.target.value)} /></label>
          {datos && <p className="ml-auto text-sm text-gray-600">Total recibido por QR: <strong className="text-noche-900">{bs(datos.total)}</strong></p>}
        </div>
        {cargando ? <Cargando /> : error ? <div className="p-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.pagos.data.length ? (
          <Vacio titulo="No hay adelantos por QR con esos filtros" />
        ) : (
          <>
            <Tabla>
              <thead><tr><th className={th}>Fecha de pago</th><th className={th}>Cliente</th><th className={th}>Pedido</th><th className={th}>Referencia del banco</th><th className={th}>Registró</th><th className={`${th} text-right`}>Monto</th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {datos.pagos.data.map((g) => (
                  <tr key={g.id}>
                    <td className={td}>{fecha(g.fecha_pago)}<p className="text-xs text-gray-400">registrado {fechaHora(g.created_at)}</p></td>
                    <td className={td}><span className="font-medium text-gray-900">{g.pedido.cliente?.name}</span><p className="text-xs text-gray-500">Cel. {g.pedido.cliente?.telefono}</p></td>
                    <td className={td}><Link to={`/admin/pedidos/${g.pedido.id}`} className="text-marca-600">{g.pedido.codigo}</Link><p className="text-xs text-gray-500">{g.pedido.vestimenta?.nombre}</p></td>
                    <td className={`${td} font-mono text-xs`}>{g.referencia ?? "—"}</td>
                    <td className={td}>{g.registrado_por?.name ?? "—"}</td>
                    <td className={`${td} text-right font-semibold tabular-nums`}>{bs(g.monto)}</td>
                  </tr>
                ))}
              </tbody>
            </Tabla>
            <Paginacion pagina={datos.pagos.current_page} ultima={datos.pagos.last_page} total={datos.pagos.total} desde={datos.pagos.from} hasta={datos.pagos.to} alCambiar={(p) => filtro("page", String(p))} />
          </>
        )}
      </Tarjeta>
    </>
  )
}
