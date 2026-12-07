import { useEffect, useState } from "react"
import { useNavigate } from "react-router-dom"
import type { Danza } from "../../lib/tipos"
import IlustracionDanza from "../danzas/IlustracionDanza"

/*
  Carrusel 3D de danzas (tipo "coverflow"): la tarjeta del centro grande y al frente,
  las de los lados más pequeñas y giradas hacia atrás. Flechas blancas redondas a los lados.
  Avanza solo cada 4 s (se detiene con el mouse encima). Clic en una tarjeta lateral la trae al centro;
  clic en la del centro abre el catálogo de esa danza. También se puede deslizar con el dedo.
*/
export default function CarruselDanzas({ danzas }: { danzas: (Danza & { vestimentas_count?: number })[] }) {
  const [actual, setActual] = useState(0)
  const [pausa, setPausa] = useState(false)
  const [toqueX, setToqueX] = useState<number | null>(null)
  const ir = useNavigate()
  const n = danzas.length

  const mover = (dir: number) => setActual((a) => (a + dir + n) % n)

  useEffect(() => {
    if (pausa || n < 2 || window.matchMedia?.("(prefers-reduced-motion: reduce)").matches) return
    const t = setInterval(() => setActual((a) => (a + 1) % n), 4000)
    return () => clearInterval(t)
  }, [pausa, n])

  if (!n) return null

  // Posición relativa de cada tarjeta respecto a la del centro (−2 … 2), dando la vuelta
  const offset = (i: number) => {
    let d = i - actual
    if (d > n / 2) d -= n
    if (d < -n / 2) d += n
    return d
  }

  return (
    <div className="relative select-none" aria-roledescription="carrusel" aria-label="Danzas"
      onMouseEnter={() => setPausa(true)} onMouseLeave={() => setPausa(false)}
      onTouchStart={(e) => setToqueX(e.touches[0].clientX)}
      onTouchEnd={(e) => { if (toqueX !== null) { const dx = e.changedTouches[0].clientX - toqueX; if (Math.abs(dx) > 40) mover(dx < 0 ? 1 : -1) } setToqueX(null) }}>
      <div className="relative mx-auto h-[24rem] overflow-hidden sm:h-[28rem]" style={{ perspective: "1200px" }}>
        {danzas.map((d, i) => {
          const o = offset(i)
          const visible = Math.abs(o) <= 2
          const centro = o === 0
          return (
            <div key={d.id}
              className="absolute left-1/2 top-1/2 w-56 transition-all duration-500 ease-out sm:w-72"
              style={{
                transform: `translate(-50%, -50%) translateX(${o * 62}%) scale(${1 - Math.abs(o) * 0.14}) rotateY(${o * -12}deg)`,
                zIndex: 10 - Math.abs(o),
                opacity: visible ? 1 - Math.abs(o) * 0.15 : 0,
                pointerEvents: visible ? "auto" : "none",
              }}>
              <button type="button" tabIndex={centro ? 0 : -1} aria-label={centro ? `Ver trajes de ${d.nombre}` : `Mostrar ${d.nombre}`}
                onClick={() => (centro ? ir(`/catalogo?danza=${d.id}`) : setActual(i))}
                className={`group relative block w-full overflow-hidden rounded-2xl text-left shadow-2xl transition ${centro ? "shadow-black/40 ring-2 ring-marca-400" : "shadow-black/25"}`}>
                <IlustracionDanza danza={d.nombre} nombre={d.nombre} tipo={i % 2 ? "Hombre" : "Mujer"} className="aspect-[3/4] w-full" />
                {!centro && <span className="absolute inset-0 bg-white/10" aria-hidden="true" />}
                <span className="sobre-foto absolute left-3 top-3 flex items-center gap-2 rounded-full bg-[#fffdf8] py-1 pl-1 pr-3 text-xs font-semibold text-[#1c130d] shadow">
                  <span className="flex h-6 w-6 items-center justify-center rounded-full bg-noche-900 text-[10px] font-bold text-marca-400">{d.nombre.slice(0, 2).toUpperCase()}</span>
                  {d.nombre}
                </span>
                {centro && (
                  <span className="sobre-foto absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 to-transparent px-4 pb-3 pt-10 text-sm font-semibold text-white">
                    {d.vestimentas_count != null ? `${d.vestimentas_count} traje(s)` : "Ver trajes"} · Ver catálogo →
                  </span>
                )}
              </button>
            </div>
          )
        })}
      </div>
      <button type="button" onClick={() => mover(-1)} aria-label="Danza anterior"
        className="absolute left-2 top-1/2 z-20 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white text-2xl text-noche-900 shadow-lg ring-1 ring-black/5 transition hover:scale-105 sm:left-6">‹</button>
      <button type="button" onClick={() => mover(1)} aria-label="Danza siguiente"
        className="absolute right-2 top-1/2 z-20 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white text-2xl text-noche-900 shadow-lg ring-1 ring-black/5 transition hover:scale-105 sm:right-6">›</button>
      <div className="mt-3 flex justify-center gap-1.5">
        {danzas.map((d, i) => (
          <button key={d.id} type="button" onClick={() => setActual(i)} aria-label={`Ir a ${d.nombre}`}
            className={`h-2 rounded-full transition-all ${i === actual ? "w-6 bg-marca-500" : "w-2 bg-gray-300"}`} />
        ))}
      </div>
    </div>
  )
}
