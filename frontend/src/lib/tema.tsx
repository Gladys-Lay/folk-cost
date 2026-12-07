import { createContext, useContext, useEffect, useState, type ReactNode } from "react"

/* Modo claro / oscuro. Se guarda en el navegador y respeta la preferencia del sistema la primera vez. */
const Ctx = createContext({ oscuro: false, alternar: () => {} })
const CLAVE = "folkcost_tema"

function inicial(): boolean {
  try {
    const guardado = localStorage.getItem(CLAVE)
    if (guardado) return guardado === "oscuro"
  } catch { /* sin almacenamiento */ }
  return window.matchMedia?.("(prefers-color-scheme: dark)").matches ?? false
}

export function TemaProvider({ children }: { children: ReactNode }) {
  const [oscuro, setOscuro] = useState(inicial)

  useEffect(() => {
    document.documentElement.classList.toggle("oscuro", oscuro)
    try { localStorage.setItem(CLAVE, oscuro ? "oscuro" : "claro") } catch { /* sin almacenamiento */ }
  }, [oscuro])

  return <Ctx.Provider value={{ oscuro, alternar: () => setOscuro((o) => !o) }}>{children}</Ctx.Provider>
}

export const useTema = () => useContext(Ctx)
