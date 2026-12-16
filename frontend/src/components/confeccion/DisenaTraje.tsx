import { useEffect, useState } from "react"
import { bs, num } from "../../lib/formato"
import { Selector } from "../ui"
import VisorFoto from "./VisorFoto"

export interface Tono { id: string; nombre: string; hex: string }
export interface OpcionMaterial { id: number; nombre: string; precio_unitario: number; unidad: string; categoria?: string; colores?: string[] }
export interface ComponenteReceta {
  receta_id: number; componente: string; cantidad: number; personalizable: boolean
  material: OpcionMaterial & { categoria: string }; opciones: OpcionMaterial[]
}

export interface Pieza {
  nombre: string
  filaTela: ComponenteReceta | null        // fila de tela que el cliente puede cambiar (y pintar)
  tela: OpcionMaterial | null              // tela elegida (o la del modelo)
  coloresDisponibles: string[]             // tonos en que viene la tela elegida
  lineas: { receta_id: number; rol: string; material: string; cantidad: number; unidad: string; precio: number; subtotal: number }[]
  subtotal: number
}

/** Agrupa la receta por pieza y calcula materiales y precio por traje con las telas elegidas. */
export function armarPiezas(componentes: ComponenteReceta[], elecciones: Record<number, number>): Pieza[] {
  const piezas = new Map<string, Pieza>()
  for (const c of componentes) {
    const elegido = c.personalizable ? c.opciones.find((o) => o.id === elecciones[c.receta_id]) ?? c.material : c.material
    const p = piezas.get(c.componente) ?? { nombre: c.componente, filaTela: null, tela: null, coloresDisponibles: [], lineas: [], subtotal: 0 }
    if (!p.filaTela && c.personalizable && c.material.categoria === "Tela") {
      p.filaTela = c
      p.tela = elegido
      p.coloresDisponibles = elegido.colores ?? []
    }
    const subtotal = Math.round(c.cantidad * elegido.precio_unitario * 100) / 100
    p.lineas.push({ receta_id: c.receta_id, rol: p.filaTela === c ? "Tela principal" : c.material.categoria, material: elegido.nombre,
      cantidad: c.cantidad, unidad: elegido.unidad, precio: elegido.precio_unitario, subtotal })
    p.subtotal = Math.round((p.subtotal + subtotal) * 100) / 100
    piezas.set(c.componente, p)
  }
  return [...piezas.values()]
}

const Candado = ({ className = "" }: { className?: string }) => (
  <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" className={className}>
    <rect x="5" y="11" width="14" height="10" rx="2" /><path d="M8 11V7a4 4 0 0 1 8 0v4" />
  </svg>
)

const UNIDADES: Record<string, string> = { metro: "m", unidad: "u.", par: "par", docena: "doc.", carrete: "carrete" }

/* Paso "Elige telas y colores": a la izquierda la foto del traje; a la derecha se elige una pieza, su tela y su tono.
   Los metros y los precios los fija el taller (candado). */
export default function DisenaTraje({ traje, piezas, tonos, elecciones, alElegirTela, colores, alElegirColor }: {
  traje: { nombre: string; fotos: string[]; danza?: string | null; tipo?: string | null }
  piezas: Pieza[]; tonos: Tono[]
  elecciones: Record<number, number>; alElegirTela: (recetaId: number, materialId: number) => void
  colores: Record<string, string>; alElegirColor: (pieza: string, tono: string) => void
}) {
  const [sel, setSel] = useState(() => (piezas.find((p) => p.filaTela) ?? piezas[0])?.nombre ?? "")
  useEffect(() => { if (!piezas.some((p) => p.nombre === sel)) setSel((piezas.find((p) => p.filaTela) ?? piezas[0])?.nombre ?? "") }, [piezas, sel])
  const p = piezas.find((x) => x.nombre === sel) ?? piezas[0]
  if (!p) return null

  const aguayo = !!p.filaTela && p.coloresDisponibles.length === 0
  const tonoId = p.filaTela ? colores[p.nombre] : undefined
  const tono = tonos.find((t) => t.id === tonoId)

  return (
    <div className="grid gap-5 md:grid-cols-[minmax(0,260px)_minmax(0,1fr)] md:items-start">
      <div className="rounded-2xl border border-marca-100 bg-papel p-3">
        <VisorFoto fotos={traje.fotos} nombre={traje.nombre} danza={traje.danza} tipo={traje.tipo} />
      </div>

      <div className="min-w-0 space-y-4">
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="Piezas del traje">
          {piezas.map((x) => {
            const activa = x.nombre === p.nombre
            return (
              <button key={x.nombre} type="button" role="radio" aria-checked={activa} onClick={() => setSel(x.nombre)}
                className={`rounded-xl px-3 py-2.5 text-left transition ${activa ? "bg-marca-50 ring-2 ring-marca-500" : "bg-white ring-1 ring-gray-200 hover:ring-marca-300"}`}>
                <span className="flex items-center gap-1.5 text-sm font-semibold text-noche-900">
                  {x.filaTela && colores[x.nombre] && <span aria-hidden="true" className="h-3 w-3 shrink-0 rounded-full ring-1 ring-black/20" style={{ background: tonos.find((t) => t.id === colores[x.nombre])?.hex }} />}
                  {x.nombre}
                </span>
                <span className="block text-xs text-gray-500">{x.filaTela ? "Personalizable" : "Como el modelo"}</span>
                <span className="mt-1 block text-sm font-semibold tabular-nums text-noche-900">{bs(x.subtotal)}</span>
              </button>
            )
          })}
        </div>

        <div className="rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
          <h3 className="font-serif text-lg font-bold text-noche-900">{p.nombre}</h3>

          {p.filaTela ? (
            <div className="mt-3 space-y-4">
              <label className="block max-w-sm text-sm font-medium text-gray-700">
                Tela
                <Selector className="mt-1.5" value={elecciones[p.filaTela.receta_id] ?? p.filaTela.material.id}
                  onChange={(e) => alElegirTela(p.filaTela!.receta_id, Number(e.target.value))}>
                  {p.filaTela.opciones.map((o) => <option key={o.id} value={o.id}>{o.nombre}</option>)}
                </Selector>
              </label>
              <div>
                <p className="text-sm font-medium text-gray-700">Tono · <span className="font-normal text-gray-600">{aguayo ? "tejido multicolor (no se elige)" : tono?.nombre ?? "—"}</span></p>
                <div className="mt-1.5 flex flex-wrap gap-2">
                  {tonos.map((t) => {
                    const hay = p.coloresDisponibles.includes(t.id)
                    const activo = hay && t.id === tonoId
                    return (
                      <button key={t.id} type="button" disabled={!hay} onClick={() => alElegirColor(p.nombre, t.id)}
                        aria-pressed={activo} aria-label={hay ? t.nombre : `${t.nombre}: no disponible en ${p.tela?.nombre}`}
                        title={hay ? t.nombre : `No viene en ${p.tela?.nombre}`}
                        className={`relative h-10 w-10 rounded-full border-2 border-white transition ${activo ? "ring-[3px] ring-noche-900" : "ring-1 ring-gray-300"} ${hay ? "cursor-pointer hover:scale-105" : "cursor-not-allowed"}`}
                        style={{ background: t.hex }}>
                        {!hay && <span className="absolute inset-0 flex items-center justify-center rounded-full bg-white/65 text-noche-900"><Candado /></span>}
                      </button>
                    )
                  })}
                </div>
              </div>
            </div>
          ) : (
            <p className="mt-3 flex items-center gap-2 rounded-lg bg-lienzo px-3 py-2 text-sm text-gray-700">
              <Candado className="shrink-0 text-marca-600" /> Esta pieza va como el modelo del taller: no se cambia la tela ni el color.
            </p>
          )}

          <div className="mt-4 overflow-x-auto rounded-xl border border-gray-200">
            <table className="w-full min-w-[360px] text-[13px]">
              <thead className="bg-lienzo text-left text-xs font-semibold uppercase tracking-wide text-gray-600">
                <tr><th className="px-3 py-2">Material</th><th className="px-2 py-2">Cuánto entra</th><th className="px-2 py-2">Precio</th><th className="px-3 py-2 text-right">Subtotal</th></tr>
              </thead>
              <tbody className="divide-y divide-gray-100">
                {p.lineas.map((l) => (
                  <tr key={l.receta_id}>
                    <td className="px-3 py-2"><span className="block text-xs text-gray-500">{l.rol}</span><span className="font-medium text-gray-900">{l.material}</span></td>
                    <td className="whitespace-nowrap px-2 py-2 tabular-nums text-gray-700"><Candado className="mr-1 inline text-marca-600" />{num(l.cantidad)} {UNIDADES[l.unidad] ?? l.unidad}</td>
                    <td className="whitespace-nowrap px-2 py-2 tabular-nums text-gray-700"><Candado className="mr-1 inline text-marca-600" />{bs(l.precio)} / {UNIDADES[l.unidad] ?? l.unidad}</td>
                    <td className="whitespace-nowrap px-3 py-2 text-right font-semibold tabular-nums text-noche-900">{bs(l.subtotal)}</td>
                  </tr>
                ))}
              </tbody>
              <tfoot><tr className="bg-marca-50/60 font-semibold text-noche-900"><td className="px-3 py-2" colSpan={3}>Total de la pieza (por traje)</td><td className="px-3 py-2 text-right tabular-nums">{bs(p.subtotal)}</td></tr></tfoot>
            </table>
          </div>
          <p className="mt-2 flex items-center gap-1.5 text-xs text-gray-500"><Candado className="text-marca-600" /> lo define el taller. Cambiar el color no cambia el precio; cambiar la tela sí.</p>
        </div>
      </div>
    </div>
  )
}
