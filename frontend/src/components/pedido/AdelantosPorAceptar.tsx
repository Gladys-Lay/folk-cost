import { Link } from "react-router-dom"
import { API_URL } from "../../lib/api"
import { bs, fechaHora } from "../../lib/formato"
import type { Cotizacion } from "../../lib/tipos"
import ImagenPrivada from "../ui/ImagenPrivada"

/*
  Adelantos de confección (10 %) que el cliente ya pagó y esperan que el administrador los acepte.
  Al aceptarlos, la cotización se acepta y el pedido pasa a Pedidos para confeccionarse.
*/
export default function AdelantosPorAceptar({ lista }: { lista?: Cotizacion[] | null }) {
  if (!lista?.length) return null
  return (
    <section className="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="font-serif text-lg font-bold text-noche-900">
          Adelantos de confección por aceptar <span className="ml-1 rounded-full bg-amber-500 px-2 py-0.5 text-sm text-white">{lista.length}</span>
        </h2>
        <p className="text-xs text-amber-800">Revisa el pago y acéptalo: recién entonces el pedido pasa a Pedidos.</p>
      </div>
      <ul className="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        {lista.map((c) => (
          <li key={c.id} className="flex gap-3 rounded-xl border border-amber-100 bg-white p-3 shadow-sm">
            {c.tiene_comprobante
              ? <ImagenPrivada url={`${API_URL}/comprobantes/cotizacion/${c.id}`} alt="Comprobante" className="h-24 w-20 shrink-0 rounded-lg object-cover ring-1 ring-gray-200" />
              : <div className="flex h-24 w-20 shrink-0 items-center justify-center rounded-lg bg-gray-50 text-center text-[11px] text-gray-500 ring-1 ring-gray-200">Pagado desde el QR</div>}
            <div className="min-w-0 flex-1 text-sm">
              <p className="truncate font-semibold text-noche-900">{c.cliente?.name}</p>
              <p className="truncate text-xs text-gray-500">{c.nombre_grupo ?? c.codigo} · {c.vestimenta?.nombre} · {c.cantidad} trajes</p>
              <p className="mt-1 text-xs text-gray-600">Pagó <strong className="text-noche-900">{bs(c.adelanto_requerido)}</strong> · {c.adelanto_enviado_en ? fechaHora(c.adelanto_enviado_en) : ""}</p>
              <Link to={`/admin/cotizaciones/${c.id}`} className="mt-2 inline-block rounded-lg bg-noche-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-noche-700">Revisar y aceptar</Link>
            </div>
          </li>
        ))}
      </ul>
    </section>
  )
}
