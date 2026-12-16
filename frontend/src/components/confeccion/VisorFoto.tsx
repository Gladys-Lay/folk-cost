import { useRef, useState, type PointerEvent } from "react"
import { FotoVestimenta } from "../ui"

/*
  Foto del traje en el paso «Elige telas y colores».
  Con los botones se gira, se acerca o se aleja; con el dedo o el mouse se mueve para ver un detalle.
  Si el traje tiene varias fotos, «Otra foto» pasa a la siguiente.
*/
export default function VisorFoto({ fotos, nombre, danza, tipo }: { fotos: string[]; nombre: string; danza?: string | null; tipo?: string | null }) {
  const [indice, setIndice] = useState(0)
  const [pos, setPos] = useState({ x: 0, y: 0 })
  const [giro, setGiro] = useState(0)
  const [zoom, setZoom] = useState(1)
  const arrastre = useRef<{ x: number; y: number; px: number; py: number } | null>(null)

  const bajar = (e: PointerEvent<HTMLDivElement>) => {
    e.currentTarget.setPointerCapture(e.pointerId)
    arrastre.current = { x: e.clientX, y: e.clientY, px: pos.x, py: pos.y }
  }
  const mover = (e: PointerEvent<HTMLDivElement>) => {
    const a = arrastre.current
    if (!a) return
    const limite = 60 + 120 * (zoom - 1)
    setPos({ x: Math.max(-limite, Math.min(limite, a.px + e.clientX - a.x)), y: Math.max(-limite, Math.min(limite, a.py + e.clientY - a.y)) })
  }
  const soltar = () => { arrastre.current = null }
  const centrar = () => { setPos({ x: 0, y: 0 }); setGiro(0); setZoom(1) }

  const boton = "flex h-10 w-10 items-center justify-center rounded-full bg-white text-noche-900 shadow-sm ring-1 ring-marca-200 transition hover:bg-marca-50 disabled:opacity-40"
  const url = fotos[indice] ?? null
  return (
    <div>
      <div
        className="relative aspect-[3/4] cursor-grab touch-none select-none overflow-hidden rounded-xl bg-noche-900 active:cursor-grabbing"
        onPointerDown={bajar} onPointerMove={mover} onPointerUp={soltar} onPointerCancel={soltar}
        aria-label={`Foto de ${nombre}. Arrastra para moverla`}
      >
        <div className="absolute inset-0 transition-transform duration-300 ease-out"
          style={{ transform: `translate(${pos.x}px, ${pos.y}px) rotate(${giro}deg) scale(${zoom})` }}>
          <FotoVestimenta key={url ?? "sin-foto"} url={url} nombre={nombre} danza={danza} tipo={tipo} className="pointer-events-none h-full w-full" />
        </div>
        {fotos.length > 1 && <span className="pointer-events-none absolute right-3 top-3 rounded-full bg-black/55 px-2 py-0.5 text-xs font-semibold text-white">{indice + 1} / {fotos.length}</span>}
      </div>
      <p className="mt-2 text-center text-sm font-semibold text-noche-900">{nombre}</p>
      <div className="mt-2 flex flex-wrap items-center justify-center gap-2" role="toolbar" aria-label="Mover la foto">
        <button type="button" className={boton} onClick={() => setGiro(giro - 15)} aria-label="Girar a la izquierda" title="Girar a la izquierda">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round"><path d="M3 12a9 9 0 1 0 3-6.7" /><path d="M3 4v5h5" /></svg>
        </button>
        <button type="button" className={boton} onClick={() => setGiro(giro + 15)} aria-label="Girar a la derecha" title="Girar a la derecha">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round"><path d="M21 12a9 9 0 1 1-3-6.7" /><path d="M21 4v5h-5" /></svg>
        </button>
        <button type="button" className={boton} onClick={() => setZoom(Math.max(1, +(zoom - 0.25).toFixed(2)))} disabled={zoom <= 1} aria-label="Alejar" title="Alejar">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round"><path d="M5 12h14" /></svg>
        </button>
        <button type="button" className={boton} onClick={() => setZoom(Math.min(2.5, +(zoom + 0.25).toFixed(2)))} disabled={zoom >= 2.5} aria-label="Acercar" title="Acercar">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round"><path d="M12 5v14M5 12h14" /></svg>
        </button>
        {fotos.length > 1 && (
          <button type="button" onClick={() => { setIndice((indice + 1) % fotos.length); centrar() }}
            className="h-10 rounded-full bg-noche-900 px-4 text-sm font-semibold text-marca-400 transition hover:bg-noche-800">
            Otra foto
          </button>
        )}
        <button type="button" onClick={centrar} className="h-10 rounded-full px-3 text-sm font-medium text-marca-600 hover:text-marca-700">Centrar</button>
      </div>
    </div>
  )
}
