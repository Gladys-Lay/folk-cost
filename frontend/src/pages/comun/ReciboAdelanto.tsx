import { useEffect } from "react"
import { Link, useParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, fecha, fechaHora } from "../../lib/formato"
import { useCarga } from "../../lib/useCarga"
import { Boton, Cargando, ErrorCarga } from "../../components/ui"
import BotonVolver from "../../components/ui/BotonVolver"

interface DatosReciboAdelanto {
  numero: string
  emitido_en: string
  pagado_en: string
  negocio: { nombre: string; giro: string; direccion: string; ciudad: string; telefono: string; whatsapp: string; correo: string; titular_qr: string }
  cliente: { name: string; email: string; telefono: string } | null
  cotizacion: string
  pedido: { id: number; codigo: string } | null
  traje: string
  danza: string
  cantidad: number
  precio_unitario: number
  fecha_entrega: string
  monto_total: number
  porcentaje: number
  adelanto: number
  saldo: number
  metodo: string
  cita_en: string | null
  verificacion: string
  qr: string
}

/* Recibo del adelanto de una cotización de confección (solo existe después de pagar). Imprimible o PDF. */
export default function ReciboAdelanto() {
  const { id } = useParams()
  const { datos: r, cargando, error, recargar } = useCarga(() => api<DatosReciboAdelanto>(`/mis-pedidos/cotizaciones/${id}/recibo-adelanto`), [id])
  useEffect(() => {
    if (r) document.title = `Recibo de adelanto ${r.numero}`
  }, [r])

  if (cargando) return <Cargando />
  if (error || !r) return <div className="mx-auto max-w-2xl p-6"><ErrorCarga mensaje={error || "Recibo no encontrado."} reintentar={recargar} /></div>

  return (
    <div className="min-h-screen bg-gray-100 py-8 print:bg-white print:py-0">
      <div className="mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3 px-4 print:hidden">
        <BotonVolver respaldo={`/mis-pedidos/cotizaciones/${id}`} />
        <Boton onClick={() => window.print()}>Imprimir o guardar PDF</Boton>
      </div>
      <article className="recibo mx-auto max-w-3xl bg-white p-8 text-sm text-gray-800 shadow-sm print:max-w-none print:p-0 print:shadow-none">
        <header className="flex items-start justify-between gap-6 border-b-2 border-noche-900 pb-4">
          <div>
            <h1 className="font-serif text-2xl text-noche-900">{r.negocio.nombre}</h1>
            <p className="text-xs text-gray-600">{r.negocio.giro}</p>
            <p className="mt-1 text-xs text-gray-600">{r.negocio.direccion} · {r.negocio.ciudad}</p>
            <p className="text-xs text-gray-600">Tel. {r.negocio.telefono} · WhatsApp +{r.negocio.whatsapp} · {r.negocio.correo}</p>
          </div>
          <div className="text-right">
            <p className="text-xs uppercase tracking-wide text-gray-500">Recibo de adelanto</p>
            <p className="font-mono text-lg font-semibold text-noche-900">{r.numero}</p>
            <p className="text-xs text-gray-500">Emitido: {fechaHora(r.emitido_en)}</p>
            <p className="mt-1 inline-block rounded border border-green-300 bg-green-50 px-2 py-0.5 text-xs font-medium text-green-800">Adelanto pagado</p>
          </div>
        </header>

        <section className="grid grid-cols-2 gap-6 py-4">
          <div>
            <h2 className="text-xs font-semibold uppercase tracking-wide text-gray-500">Cliente</h2>
            <p className="font-medium text-gray-900">{r.cliente?.name}</p>
            <p className="text-xs text-gray-600">{r.cliente?.email} · Cel. {r.cliente?.telefono}</p>
          </div>
          <div>
            <h2 className="text-xs font-semibold uppercase tracking-wide text-gray-500">Confección</h2>
            <p className="font-medium text-gray-900">{r.traje} <span className="font-normal text-gray-500">({r.danza})</span></p>
            <p className="text-xs text-gray-600">Cotización {r.cotizacion}{r.pedido ? ` · Pedido ${r.pedido.codigo}` : ""}</p>
            <p className="text-xs text-gray-600">Entrega {fecha(r.fecha_entrega)}</p>
            {r.cita_en && <p className="text-xs font-semibold text-gray-800">Cita en el taller: {fechaHora(r.cita_en)}</p>}
          </div>
        </section>

        <table className="w-full border-collapse text-left tabular-nums">
          <tbody>
            <tr className="border-b border-gray-100"><td className="py-1.5">{r.cantidad} prendas × {bs(r.precio_unitario)}</td><td className="py-1.5 text-right">{bs(r.monto_total)}</td></tr>
            <tr className="border-b border-gray-100"><td className="py-1.5">Fecha del pago</td><td className="py-1.5 text-right">{fechaHora(r.pagado_en)}</td></tr>
            <tr className="border-b border-gray-100"><td className="py-1.5">Método</td><td className="py-1.5 text-right">{r.metodo} · a nombre de {r.negocio.titular_qr}</td></tr>
            <tr><td className="pt-3 text-base font-semibold">Adelanto pagado ({Math.round(r.porcentaje * 100)} %)</td><td className="pt-3 text-right text-xl font-semibold text-green-700">{bs(r.adelanto)}</td></tr>
            <tr><td className="pt-1 text-gray-600">Saldo a pagar al recoger</td><td className="pt-1 text-right font-semibold text-red-700">{bs(r.saldo)}</td></tr>
          </tbody>
        </table>

      </article>
      {(
        <div className="mx-auto mt-6 flex max-w-3xl flex-wrap justify-center gap-3 px-4 print:hidden">
          <Link to="/mis-pedidos" className="rounded-lg bg-noche-900 px-6 py-3 text-sm font-semibold text-white hover:bg-noche-700">Ver todos mis pedidos</Link>
          <Link to="/catalogo" className="rounded-lg px-6 py-3 text-sm font-semibold text-noche-900 ring-1 ring-inset ring-noche-900/20 hover:bg-white">Seguir viendo trajes</Link>
        </div>
      )}
    </div>
  )
}
