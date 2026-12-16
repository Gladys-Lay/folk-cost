import { useEffect, useRef, useState, type ReactNode } from "react"
import { Link } from "react-router-dom"
import type { Diapositiva } from "../../lib/tipos"

/*
  Carrusel de la portada: la primera vista es el banner ilustrado y luego las imágenes que el administrador
  sube en "Fotos y carrusel". Avanza solo cada 6 segundos (se pausa con el mouse encima o si la persona
  prefiere menos movimiento), con flechas, puntos y teclado.
*/
export default function Carrusel({ portada, diapositivas }: { portada: ReactNode; diapositivas: Diapositiva[] }) {
  const total = diapositivas.length + 1
  const [actual, setActual] = useState(0)
  const [pausa, setPausa] = useState(false)
  const quieto = useRef(typeof window !== "undefined" && window.matchMedia?.("(prefers-reduced-motion: reduce)").matches)

  useEffect(() => {
    if (total < 2 || pausa || quieto.current) return
    const t = setTimeout(() => setActual((a) => (a + 1) % total), 6000)
    return () => clearTimeout(t)
  }, [actual, pausa, total])

  if (total < 2) return <>{portada}</>
  const ir = (i: number) => setActual((i + total) % total)

  return (
    <section aria-roledescription="carrusel" aria-label="Destacados" className="relative overflow-hidden bg-noche-900"
      onMouseEnter={() => setPausa(true)} onMouseLeave={() => setPausa(false)} onFocus={() => setPausa(true)} onBlur={() => setPausa(false)}
      onKeyDown={(e) => { if (e.key === "ArrowLeft") ir(actual - 1); if (e.key === "ArrowRight") ir(actual + 1) }}>
      <div className="flex transition-transform duration-700 ease-out motion-reduce:transition-none" style={{ transform: `translateX(-${actual * 100}%)` }}>
        <div className="w-full shrink-0" aria-hidden={actual !== 0} inert={actual !== 0}>{portada}</div>
        {diapositivas.map((d, i) => (
          <div key={d.id} className="relative w-full shrink-0" role="group" aria-roledescription="diapositiva" aria-label={`${i + 2} de ${total}`} aria-hidden={actual !== i + 1} inert={actual !== i + 1}>
            <img src={d.imagen_url} alt="" className="absolute inset-0 h-full w-full object-cover" loading={i === 0 ? "eager" : "lazy"} />
            <div className="absolute inset-0 bg-gradient-to-r from-noche-950/90 via-noche-950/60 to-transparent" aria-hidden="true" />
            <div className="relative mx-auto flex min-h-[34rem] max-w-7xl flex-col justify-center px-4 py-16 sm:px-6 md:min-h-[40rem] xl:min-h-[44rem]">
              <h2 className="max-w-2xl text-4xl font-bold leading-tight text-white sm:text-5xl">{d.titulo}</h2>
              {d.subtitulo && <p className="mt-4 max-w-xl text-lg text-noche-300">{d.subtitulo}</p>}
              {d.boton && d.enlace && (
                <Link to={d.enlace} className="mt-8 inline-flex w-fit items-center gap-2 rounded-lg bg-marca-500 px-6 py-3.5 text-sm font-semibold text-noche-900 hover:bg-marca-400">
                  {d.boton} <span aria-hidden="true">→</span>
                </Link>
              )}
            </div>
          </div>
        ))}
      </div>
      <button type="button" onClick={() => ir(actual - 1)} aria-label="Anterior" className="absolute left-3 top-1/2 hidden -translate-y-1/2 rounded-full bg-black/40 p-3 text-white backdrop-blur hover:bg-black/60 md:block">‹</button>
      <button type="button" onClick={() => ir(actual + 1)} aria-label="Siguiente" className="absolute right-3 top-1/2 hidden -translate-y-1/2 rounded-full bg-black/40 p-3 text-white backdrop-blur hover:bg-black/60 md:block">›</button>
      <div className="absolute bottom-5 left-1/2 flex -translate-x-1/2 gap-2">
        {Array.from({ length: total }, (_, i) => (
          <button key={i} type="button" onClick={() => ir(i)} aria-label={`Ir a la diapositiva ${i + 1}`} aria-current={actual === i}
            className={`h-2.5 rounded-full transition-all ${actual === i ? "w-8 bg-marca-500" : "w-2.5 bg-white/50 hover:bg-white/80"}`} />
        ))}
      </div>
    </section>
  )
}
