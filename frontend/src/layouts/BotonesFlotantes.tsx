import { useEffect, useRef, useState } from "react"
import { useTema } from "../lib/tema"

/*
  Flecha flotante: solo aparece mientras el usuario hace scroll.
  - Si baja la página → flecha para ir al final.
  - Si sube la página → flecha para volver arriba.
  Se esconde sola 2,5 s después de dejar de moverse. El cambio claro/oscuro está en el encabezado (BotonTema).
*/
function Icono({ d, clase = "h-5 w-5" }: { d: string; clase?: string }) {
  return <svg viewBox="0 0 24 24" className={clase} fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={d} /></svg>
}

/** sobreWhatsapp: en las páginas públicas la flecha va encima del botón de WhatsApp (abajo a la derecha). */
export default function BotonesFlotantes({ sobreWhatsapp = false }: { sobreWhatsapp?: boolean }) {
  const [direccion, setDireccion] = useState<"arriba" | "abajo" | null>(null)
  const ultimo = useRef(0)
  const temporizador = useRef<number | undefined>(undefined)
  const automatico = useRef(false)

  useEffect(() => {
    ultimo.current = window.scrollY
    const alMover = () => {
      const y = window.scrollY
      const max = document.documentElement.scrollHeight - window.innerHeight
      const diff = y - ultimo.current
      ultimo.current = y
      if (automatico.current) return
      if (Math.abs(diff) < 4) return
      if (diff > 0 && y < max - 40) setDireccion("abajo")
      else if (diff < 0 && y > 40) setDireccion("arriba")
      else setDireccion(null)
      window.clearTimeout(temporizador.current)
      temporizador.current = window.setTimeout(() => setDireccion(null), 2500)
    }
    window.addEventListener("scroll", alMover, { passive: true })
    return () => { window.removeEventListener("scroll", alMover); window.clearTimeout(temporizador.current) }
  }, [])

  const ir = () => {
    const arriba = direccion === "arriba"
    window.clearTimeout(temporizador.current)
    setDireccion(null)
    const destino = arriba ? 0 : document.documentElement.scrollHeight
    window.scrollTo({ top: destino, behavior: "smooth" })
    // Mientras baja/sube sola no vuelve a aparecer la flecha
    automatico.current = true
    window.setTimeout(() => { automatico.current = false; ultimo.current = window.scrollY }, 1200)
  }

  return (
    <button type="button" onClick={ir}
      onMouseEnter={() => window.clearTimeout(temporizador.current)}
      onMouseLeave={() => { temporizador.current = window.setTimeout(() => setDireccion(null), 1200) }} tabIndex={direccion ? 0 : -1} aria-hidden={!direccion}
      aria-label={direccion === "arriba" ? "Subir al inicio de la página" : "Bajar al final de la página"}
      className={`no-imprimir fixed ${sobreWhatsapp ? "bottom-[5.5rem] right-6" : "bottom-5 right-4"} z-50 flex h-12 w-12 items-center justify-center rounded-full bg-noche-900/90 text-white shadow-xl shadow-black/30 ring-1 ring-white/10 backdrop-blur-md transition-all duration-300 hover:bg-noche-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-marca-400 ${direccion ? "translate-y-0 opacity-100" : "pointer-events-none translate-y-4 opacity-0"}`}>
      {direccion === "arriba" ? <Icono d="M12 19V5M5 12l7-7 7 7" /> : <Icono d="M12 5v14M19 12l-7 7-7-7" />}
    </button>
  )
}

/** Botón de modo claro / oscuro (va en el encabezado, al lado de "Mi panel"). */
export function BotonTema() {
  const { oscuro, alternar } = useTema()
  return (
    <button type="button" onClick={alternar} aria-label={oscuro ? "Cambiar a modo claro" : "Cambiar a modo oscuro"} title={oscuro ? "Modo claro" : "Modo oscuro"}
      className="flex h-9 w-9 items-center justify-center rounded-lg text-white ring-1 ring-inset ring-white/15 transition hover:bg-white/10">
      {oscuro
        ? <Icono clase="h-[18px] w-[18px]" d="M12 3v2M12 19v2M5 5l1.5 1.5M17.5 17.5 19 19M3 12h2M19 12h2M5 19l1.5-1.5M17.5 6.5 19 5M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z" />
        : <Icono clase="h-[18px] w-[18px]" d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z" />}
    </button>
  )
}
