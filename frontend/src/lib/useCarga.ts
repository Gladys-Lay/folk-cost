import { useCallback, useEffect, useState } from "react"
import { mensajeDe } from "./api"

/** Carga datos de la API y expone { datos, cargando, error, recargar }. */
export function useCarga<T>(cargar: () => Promise<T>, deps: unknown[] = []) {
  const [datos, setDatos] = useState<T | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState("")

  // eslint-disable-next-line react-hooks/exhaustive-deps
  const ejecutar = useCallback(cargar, deps)

  const recargar = useCallback(async () => {
    setCargando(true)
    setError("")
    try {
      setDatos(await ejecutar())
    } catch (e) {
      setError(mensajeDe(e))
    } finally {
      setCargando(false)
    }
  }, [ejecutar])

  useEffect(() => {
    recargar()
  }, [recargar])

  return { datos, setDatos, cargando, error, recargar }
}
