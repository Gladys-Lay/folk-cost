import type { ReactNode } from "react"
import { Navigate, useLocation } from "react-router-dom"
import { inicioSegunRol, useAuth } from "../lib/auth"
import { Cargando } from "../components/ui"

/* Protege una página: sin sesión manda al login (y vuelve después); con otro rol manda a su inicio. */
export default function RequiereRol({ rol, children }: { rol: "admin" | "cliente"; children: ReactNode }) {
  const { usuario, cargando } = useAuth()
  const ubicacion = useLocation()

  if (cargando) return <Cargando texto="Verificando sesión..." />
  if (!usuario) return <Navigate to="/login" replace state={{ desde: ubicacion.pathname + ubicacion.search }} />
  if (usuario.rol !== rol) return <Navigate to={inicioSegunRol(usuario)} replace />
  return <>{children}</>
}
