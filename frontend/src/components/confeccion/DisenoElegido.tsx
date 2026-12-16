import type { ColorPieza } from "../../lib/tipos"

/** Telas y colores que eligió el cliente: cada pieza con su tela y un círculo del tono (lo ven el cliente y el taller). */
export default function DisenoElegido({ colores }: { colores: ColorPieza[] }) {
  return (
    <ul className="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
      {colores.map((c) => (
        <li key={c.componente} className="flex items-center gap-3 px-4 py-3">
          <span aria-hidden="true" className="h-8 w-8 shrink-0 rounded-full ring-2 ring-white shadow-[0_0_0_1px_rgba(0,0,0,0.15)]" style={{ background: c.hex }} />
          <span className="min-w-0 flex-1 text-sm">
            <strong className="block text-noche-900">{c.componente}</strong>
            <span className="block truncate text-gray-600">{c.material}</span>
          </span>
          <span className="shrink-0 text-sm font-medium text-gray-700">{c.nombre}</span>
        </li>
      ))}
    </ul>
  )
}
