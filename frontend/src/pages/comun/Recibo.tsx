import { useEffect } from "react"
import { Link, useParams, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, fecha, fechaHora, nombreSalida } from "../../lib/formato"
import { useCarga } from "../../lib/useCarga"
import { Boton, Cargando, ErrorCarga } from "../../components/ui"
import BotonVolver from "../../components/ui/BotonVolver"
import ImagenPrivada from "../../components/ui/ImagenPrivada"

interface DatosRecibo {
  numero: string
  emitido_en: string
  negocio: { nombre: string; giro: string; direccion: string; ciudad: string; telefono: string; whatsapp: string; correo: string; moneda: string }
  cliente: { name: string; email: string; telefono: string } | null
  pedido: { id: number; codigo: string; tipo: "alquiler" | "confeccion"; estado_nombre: string; traje: string; danza: string; salida: number | null; nombre_grupo: string | null; evento: string | null; fecha_entrega: string; fecha_devolucion: string | null; cantidad: number }
  lineas: { talla: string; cantidad: number; precio: number; subtotal: number }[]
  descuento: number
  recargo_atraso: number
  cita_en: string | null
  requisitos_recojo: string[]
  garantia: { documento: string; objetos_dejados: string | null; monto_efectivo: number; registrada_en: string | null; devuelta_en: string | null } | null
  comprobante_url: string | null
  comprobante_estado: string | null
  monto_total: number
  adelanto_requerido: number
  porcentaje_reserva: number
  pagos: { fecha: string; tipo: string; metodo: string; referencia: string | null; monto: number }[]
  total_pagado: number
  saldo: number
  verificacion: string
  qr: string
}

const METODO: Record<string, string> = { efectivo: "Efectivo", transferencia: "Transferencia", qr: "Pago QR" }
const TIPO_PAGO: Record<string, string> = { adelanto: "Adelanto (reserva)", saldo: "Saldo", otro: "Otro" }

/* Recibo imprimible (también se puede "Guardar como PDF" desde la ventana de impresión). */
export default function Recibo({ admin = false }: { admin?: boolean }) {
  const { id } = useParams()
  const [params] = useSearchParams()
  const gracias = !admin && params.get("gracias") === "1"
  const { datos: r, cargando, error, recargar } = useCarga(() => api<DatosRecibo>(admin ? `/admin/pedidos/${id}/recibo` : `/mis-pedidos/${id}/recibo`), [id])
  useEffect(() => {
    if (r) document.title = `Recibo ${r.numero}`
  }, [r])

  if (cargando) return <Cargando />
  if (error || !r) return <div className="mx-auto max-w-2xl p-6"><ErrorCarga mensaje={error || "Recibo no encontrado."} reintentar={recargar} /></div>
  const p = r.pedido

  return (
    <div className="min-h-screen bg-gray-100 py-8 print:bg-white print:py-0">
      <div className="mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3 px-4 print:hidden">
        <BotonVolver respaldo={admin ? `/admin/pedidos/${id}` : `/mis-pedidos/${id}`} />
        <Boton onClick={() => window.print()}>Imprimir o guardar PDF</Boton>
      </div>
      {gracias && (
        <section className="mx-auto mb-4 max-w-3xl rounded-2xl border border-green-200 bg-green-50 p-6 text-green-900 print:hidden">
          <p className="text-2xl font-semibold">¡Gracias por usar {r.negocio.nombre}!</p>
          <p className="mt-1 text-sm">{r.comprobante_estado === "aprobado" ? "Verificamos tu comprobante y aprobamos tu pago" : "Recibimos tu pago"} de {bs(r.total_pagado)}. Este es tu recibo: puedes imprimirlo o guardarlo como PDF.</p>
          {r.cita_en && (
            <div className="mt-4 flex flex-wrap items-center gap-4 rounded-xl bg-white p-4 text-noche-900 shadow-sm">
              <div>
                <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">Pasa por la tienda el</p>
                <p className="text-lg font-semibold first-letter:uppercase">{new Date(r.cita_en).toLocaleDateString("es-BO", { timeZone: "America/La_Paz", weekday: "long", day: "numeric", month: "long" })}</p>
              </div>
              <div>
                <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">A las</p>
                <p className="text-lg font-semibold tabular-nums">{new Date(r.cita_en).toLocaleTimeString("es-BO", { timeZone: "America/La_Paz", hour: "2-digit", minute: "2-digit", hour12: false })}</p>
              </div>
              <p className="text-sm text-gray-600">{r.negocio.direccion}, {r.negocio.ciudad}</p>
            </div>
          )}
          {r.requisitos_recojo.length > 0 && <p className="mt-3 text-sm"><strong>No olvides traer:</strong> {r.requisitos_recojo.join(" y ").toLowerCase()}.</p>}
          <p className="mt-1 text-xs">También te enviamos la cita a tu correo.</p>
        </section>
      )}
      <article className="recibo mx-auto max-w-3xl bg-white p-8 text-sm text-gray-800 shadow-sm print:max-w-none print:p-0 print:shadow-none">
        <header className="flex items-start justify-between gap-6 border-b-2 border-noche-900 pb-4">
          <div>
            <h1 className="font-serif text-2xl text-noche-900">{r.negocio.nombre}</h1>
            <p className="text-xs text-gray-600">{r.negocio.giro}</p>
            <p className="mt-1 text-xs text-gray-600">{r.negocio.direccion} · {r.negocio.ciudad}</p>
            <p className="text-xs text-gray-600">Tel. {r.negocio.telefono} · WhatsApp +{r.negocio.whatsapp} · {r.negocio.correo}</p>
          </div>
          <div className="text-right">
            <p className="text-xs uppercase tracking-wide text-gray-500">Recibo</p>
            <p className="font-mono text-lg font-semibold text-noche-900">{r.numero}</p>
            <p className="text-xs text-gray-500">Emitido: {fechaHora(r.emitido_en)}</p>
            <p className="mt-1 inline-block rounded border border-gray-300 px-2 py-0.5 text-xs font-medium">{p.estado_nombre}</p>
          </div>
        </header>

        <section className="grid grid-cols-2 gap-6 py-4">
          <div>
            <h2 className="text-xs font-semibold uppercase tracking-wide text-gray-500">Cliente</h2>
            <p className="font-medium text-gray-900">{r.cliente?.name}</p>
            <p className="text-xs text-gray-600">{r.cliente?.email} · Cel. {r.cliente?.telefono}</p>
            {p.nombre_grupo && <p className="text-xs text-gray-600">Grupo: {p.nombre_grupo}</p>}
          </div>
          <div>
            <h2 className="text-xs font-semibold uppercase tracking-wide text-gray-500">{p.tipo === "alquiler" ? "Alquiler" : "Confección"}</h2>
            <p className="font-medium text-gray-900">{p.traje} <span className="font-normal text-gray-500">({p.danza})</span></p>
            {p.tipo === "alquiler" && p.salida && <p className="text-xs text-gray-600">{nombreSalida(p.salida)}</p>}
            {p.evento && <p className="text-xs text-gray-600">Evento: {p.evento}</p>}
            <p className="text-xs text-gray-600">{p.tipo === "alquiler" ? `Recojo ${fecha(p.fecha_entrega)} · Devolución ${fecha(p.fecha_devolucion)}` : `Entrega ${fecha(p.fecha_entrega)}`}</p>
            {r.cita_en && <p className="text-xs font-semibold text-gray-800">Cita para recoger: {fechaHora(r.cita_en)}</p>}
          </div>
        </section>

        <table className="w-full border-collapse text-left">
          <thead><tr className="border-b border-gray-300 text-xs uppercase text-gray-500"><th className="py-2">Talla</th><th className="py-2 text-right">Cantidad</th><th className="py-2 text-right">Precio por prenda</th><th className="py-2 text-right">Subtotal</th></tr></thead>
          <tbody>
            {r.lineas.map((l) => (
              <tr key={l.talla} className="border-b border-gray-100"><td className="py-1.5">{l.talla}</td><td className="py-1.5 text-right tabular-nums">{l.cantidad}</td><td className="py-1.5 text-right tabular-nums">{bs(l.precio)}</td><td className="py-1.5 text-right tabular-nums">{bs(l.subtotal)}</td></tr>
            ))}
          </tbody>
          <tfoot className="tabular-nums">
            {r.descuento > 0 && <tr><td colSpan={3} className="pt-2 text-right text-gray-600">Ahorro por oferta</td><td className="pt-2 text-right text-green-700">−{bs(r.descuento)}</td></tr>}
            {r.recargo_atraso > 0 && <tr><td colSpan={3} className="pt-2 text-right text-gray-600">Recargo por devolución atrasada</td><td className="pt-2 text-right text-red-700">+{bs(r.recargo_atraso)}</td></tr>}
            <tr><td colSpan={3} className="pt-2 text-right font-semibold">Total ({p.cantidad} prendas)</td><td className="pt-2 text-right text-base font-semibold">{bs(r.monto_total + r.recargo_atraso)}</td></tr>
            <tr><td colSpan={3} className="text-right text-xs text-gray-500">Adelanto para reservar ({Math.round(r.porcentaje_reserva * 100)} %)</td><td className="text-right text-xs text-gray-500">{bs(r.adelanto_requerido)}</td></tr>
          </tfoot>
        </table>

        <section className="mt-6">
          <h2 className="text-xs font-semibold uppercase tracking-wide text-gray-500">Pagos registrados</h2>
          {!r.pagos.length ? <p className="mt-1 text-xs text-gray-500">Todavía no hay pagos registrados.</p> : (
            <table className="mt-1 w-full text-left text-xs">
              <tbody>
                {r.pagos.map((g, i) => (
                  <tr key={i} className="border-b border-gray-100"><td className="py-1">{fecha(g.fecha)}</td><td>{TIPO_PAGO[g.tipo] ?? g.tipo}</td><td>{METODO[g.metodo] ?? g.metodo}{g.referencia ? ` · ${g.referencia}` : ""}</td><td className="text-right tabular-nums">{bs(g.monto)}</td></tr>
                ))}
              </tbody>
            </table>
          )}
          <div className="mt-3 flex justify-end gap-8 tabular-nums">
            <p>Pagado: <strong>{bs(r.total_pagado)}</strong></p>
            <p>Saldo: <strong className={r.saldo > 0 ? "text-red-700" : "text-green-700"}>{bs(r.saldo)}</strong></p>
          </div>
        </section>

        {r.comprobante_url && (
          <section className="mt-6 flex flex-wrap items-center gap-4 rounded-lg border border-gray-200 p-3">
            <ImagenPrivada url={r.comprobante_url} alt="Comprobante del pago por QR" className="h-36 w-auto rounded-md border border-gray-100 object-contain" />
            <div className="text-sm">
              <h2 className="text-xs font-semibold uppercase tracking-wide text-gray-500">Comprobante del pago por QR</h2>
              <p className="mt-1 text-gray-700">{r.comprobante_estado === "aprobado" ? "Verificado y aprobado por el taller." : r.comprobante_estado === "pendiente" ? "En revisión por el taller." : r.comprobante_estado === "rechazado" ? "Rechazado por el taller." : "Enviado por el cliente."}</p>
            </div>
          </section>
        )}

        {r.garantia && (
          <section className="mt-6 rounded-lg border-2 border-noche-900 p-3">
            <h2 className="text-xs font-semibold uppercase tracking-wide text-noche-900">Garantía {r.garantia.devuelta_en ? "devuelta" : "recibida"}</h2>
            <dl className="mt-1 grid grid-cols-[auto_1fr] gap-x-4 text-sm text-gray-800">
              <dt className="text-gray-600">Documento</dt><dd>{r.garantia.documento}</dd>
              <dt className="text-gray-600">Efectivo</dt><dd>{bs(r.garantia.monto_efectivo)}</dd>
              <dt className="text-gray-600">Objetos</dt><dd>{r.garantia.objetos_dejados || "Ninguno"}</dd>
              <dt className="text-gray-600">Recibida</dt><dd>{fechaHora(r.garantia.registrada_en)}</dd>
              {r.garantia.devuelta_en && <><dt className="text-gray-600">Devuelta</dt><dd>{fechaHora(r.garantia.devuelta_en)}</dd></>}
            </dl>
            <p className="mt-1 text-xs text-gray-600">Del documento no se guarda su número ni sus datos.</p>
          </section>
        )}
        {!r.garantia && r.requisitos_recojo.length > 0 && (
          <section className="mt-6 rounded-lg border-2 border-noche-900 p-3">
            <h2 className="text-xs font-semibold uppercase tracking-wide text-noche-900">Al recoger los trajes debes dejar como garantía</h2>
            <ul className="mt-1 list-disc pl-5 text-sm text-gray-800">
              {r.requisitos_recojo.map((x) => <li key={x}>{x}</li>)}
            </ul>
            <p className="mt-1 text-xs text-gray-600">Se te devuelven cuando entregues los trajes completos y en buen estado.</p>
          </section>
        )}

      </article>
      {!admin && (
        <div className="mx-auto mt-6 flex max-w-3xl flex-wrap justify-center gap-3 px-4 print:hidden">
          <Link to="/mis-pedidos" className="rounded-lg bg-noche-900 px-6 py-3 text-sm font-semibold text-white hover:bg-noche-700">Ver todos mis pedidos</Link>
          <Link to="/catalogo" className="rounded-lg px-6 py-3 text-sm font-semibold text-noche-900 ring-1 ring-inset ring-noche-900/20 hover:bg-white">Seguir viendo trajes</Link>
        </div>
      )}
    </div>
  )
}
