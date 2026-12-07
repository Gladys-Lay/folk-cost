import { ESTADOS, fechaHora, type Estado } from "../../lib/formato"
import type { Pedido } from "../../lib/tipos"

/** Línea de avance del pedido + historial. Alquiler: reserva → entrega → devolución. Confección: reserva → confección → listo → entrega. */
export default function Seguimiento({ pedido }: { pedido: Pedido }) {
  const pasos: Estado[] = pedido.tipo === "confeccion"
    ? ["pendiente", "reservado", "en_confeccion", "listo", "entregado"]
    : ["pendiente", "reservado", "entregado", "devuelto"]
  const actual = pasos.indexOf(pedido.estado)

  return (
    <div>
      {pedido.estado === "cancelado" ? (
        <p className="rounded-lg bg-gray-100 px-4 py-3 text-sm text-gray-700">Este pedido fue cancelado.</p>
      ) : (
        <ol className="grid gap-2" style={{ gridTemplateColumns: `repeat(${pasos.length}, minmax(0, 1fr))` }}>
          {pasos.map((p, i) => (
            <li key={p} className="text-center">
              <div className={`mx-auto h-1.5 rounded-full ${i <= actual ? "bg-marca-500" : "bg-gray-200"}`} />
              <p className={`mt-2 text-[11px] leading-tight sm:text-xs ${i <= actual ? "font-medium text-gray-900" : "text-gray-400"}`}>{ESTADOS[p].nombre}</p>
            </li>
          ))}
        </ol>
      )}
      {pedido.atraso && (
        <p className="mt-4 rounded-lg bg-red-50 px-4 py-2 text-sm font-medium text-red-700">
          {pedido.atraso === "entrega" ? "La entrega está atrasada." : `La devolución de los trajes está atrasada: se cobrará un recargo extra${pedido.recargo_atraso_estimado ? ` (Bs ${pedido.recargo_atraso_estimado})` : ""}.`}
        </p>
      )}
      <ul className="mt-5 space-y-3">
        {[...(pedido.historial ?? [])].reverse().map((h) => (
          <li key={h.id} className="flex gap-3 text-sm">
            <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-gray-300" />
            <div>
              <p className="text-gray-900"><span className="font-medium">{ESTADOS[h.estado].nombre}</span> <span className="text-gray-400">· {fechaHora(h.created_at)}</span></p>
              {h.comentario && <p className="text-gray-600">{h.comentario}</p>}
              {h.usuario && <p className="text-xs text-gray-400">por {h.usuario.name}</p>}
            </div>
          </li>
        ))}
      </ul>
    </div>
  )
}
