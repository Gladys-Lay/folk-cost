import { Link, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, fecha, fechaHora, METODOS, TIPOS_PAGO } from "../../lib/formato"
import AdelantosPorAceptar from "../../components/pedido/AdelantosPorAceptar"
import type { Cotizacion, Paginado } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Cargando, Encabezado, Entrada, ErrorCarga, Insignia, Paginacion, Selector, Tabla, Tarjeta, td, th, Vacio } from "../../components/ui"

interface PagoQr {
  id: number
  monto: number
  metodo: "efectivo" | "transferencia" | "qr"
  tipo: "adelanto" | "saldo" | "recargo" | "otro"
  referencia: string | null
  fecha_pago: string
  created_at: string
  pedido: { id: number; codigo: string; tipo: string; monto_total: number; cliente: { name: string; telefono: string } | null; vestimenta: { nombre: string } | null }
  registrado_por: { name: string } | null
}
interface PorRevisar { id: number; codigo: string; monto_total: number; comprobante_en: string; cliente: { name: string; telefono: string } | null; vestimenta: { nombre: string } | null }
interface Respuesta { pagos: Paginado<PagoQr>; total: number; por_metodo: Record<string, number>; por_revisar: PorRevisar[] }

/*
  Pagos: todos los cobros (QR, efectivo y transferencia; adelantos y saldos) en un solo registro de SOLO LECTURA.
  Un cobro mal registrado se anula desde su pedido, que avisa al cliente por correo. Reemplaza a «Adelantos por QR».
*/
export default function Pagos() {
  const [params, setParams] = useSearchParams()
  const { datos, cargando, error, recargar } = useCarga(() => api<Respuesta>(`/admin/pagos?${params}`), [params.toString()])
  const adelantos = useCarga(() => api<{ adelantos_por_aceptar: Cotizacion[] }>("/admin/cotizaciones?por_pagina=1&estado=enviada"), [])
  const filtro = (k: string, v: string) => {
    const n = new URLSearchParams(params)
    if (v) n.set(k, v)
    else n.delete(k)
    if (k !== "page") n.delete("page")
    setParams(n, { replace: true })
  }

  return (
    <>
      <Encabezado titulo="Pagos" descripcion="Todos los cobros del negocio: adelantos y saldos, por QR, efectivo o transferencia. Solo se consulta: un cobro se anula desde su pedido." />
      <AdelantosPorAceptar lista={adelantos.datos?.adelantos_por_aceptar} />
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
          <label className="text-xs text-gray-500">Método<Selector value={params.get("metodo") ?? ""} onChange={(e) => filtro("metodo", e.target.value)}>
            <option value="">Todos</option>{Object.entries(METODOS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </Selector></label>
          <label className="text-xs text-gray-500">Concepto<Selector value={params.get("tipo") ?? ""} onChange={(e) => filtro("tipo", e.target.value)}>
            <option value="">Todos</option>{Object.entries(TIPOS_PAGO).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </Selector></label>
          <label className="text-xs text-gray-500">Servicio<Selector value={params.get("servicio") ?? ""} onChange={(e) => filtro("servicio", e.target.value)}>
            <option value="">Todos</option><option value="alquiler">Alquiler</option><option value="confeccion">Confección</option>
          </Selector></label>
          <label className="min-w-56 flex-1 text-xs text-gray-500">Buscar<Entrada placeholder="Nombre del cliente o código" defaultValue={params.get("q") ?? ""} onChange={(e) => filtro("q", e.target.value)} /></label>
        </div>
        <div className="flex flex-wrap gap-x-6 gap-y-1 border-b border-gray-100 px-4 py-3 text-sm text-gray-600">
          <span>Total cobrado: <strong className="text-noche-900">{bs(datos?.total ?? 0)}</strong></span>
          {Object.entries(METODOS).map(([k, v]) => <span key={k}>{v}: <strong className="text-noche-900">{bs(datos?.por_metodo?.[k] ?? 0)}</strong></span>)}
        </div>
        {cargando ? <Cargando /> : error ? <div className="p-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.pagos.data.length ? (
          <Vacio titulo="No hay cobros con esos filtros" />
        ) : (
          <>
            <Tabla>
              <thead><tr><th className={th}>Fecha de pago</th><th className={th}>Cliente</th><th className={th}>Pedido</th><th className={th}>Cobro</th><th className={th}>Referencia</th><th className={th}>Registró</th><th className={`${th} text-right`}>Monto</th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {datos.pagos.data.map((g) => (
                  <tr key={g.id}>
                    <td className={td}>{fecha(g.fecha_pago)}<p className="text-xs text-gray-400">registrado {fechaHora(g.created_at)}</p></td>
                    <td className={td}><span className="font-medium text-gray-900">{g.pedido.cliente?.name}</span><p className="text-xs text-gray-500">Cel. {g.pedido.cliente?.telefono}</p></td>
                    <td className={td}><Link to={`/admin/pedidos/${g.pedido.id}`} className="text-marca-600">{g.pedido.codigo}</Link><p className="text-xs text-gray-500">{g.pedido.vestimenta?.nombre}</p></td>
                    <td className={td}><Insignia tono={g.metodo === "qr" ? "azul" : g.metodo === "efectivo" ? "verde" : "gris"}>{METODOS[g.metodo] ?? g.metodo}</Insignia><p className="mt-0.5 text-xs text-gray-500">{TIPOS_PAGO[g.tipo] ?? g.tipo} · {g.pedido.tipo === "alquiler" ? "alquiler" : "confección"}</p></td>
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
