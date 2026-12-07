import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react"
import { api, API_URL, onSesionVencida, token } from "./api"
import type { Usuario } from "./tipos"
import { idDispositivo } from "./dispositivo"

export interface DesafioOtp { requiere_otp: true; desafio: string; correo: string; minutos: number }

interface AuthCtx {
  usuario: Usuario | null
  cargando: boolean
  ingresar: (email: string, password: string, recordar?: boolean) => Promise<Usuario | DesafioOtp>
  verificarIngreso: (desafio: string, codigo: string, recordarEquipo: boolean, recordar?: boolean) => Promise<Usuario>
  registrarse: (datos: Record<string, string | boolean>) => Promise<Usuario>
  salir: () => Promise<void>
  actualizar: (u: Usuario) => void
}

const Ctx = createContext<AuthCtx | null>(null)

/* Guarda quién inició sesión. Al abrir la página, confirma con el backend que el token sigue vigente. */
export function AuthProvider({ children }: { children: ReactNode }) {
  const [usuario, setUsuario] = useState<Usuario | null>(null)
  const [cargando, setCargando] = useState(Boolean(token.leer()))

  useEffect(() => {
    onSesionVencida(() => setUsuario(null))
    if (!token.leer()) return
    api<Usuario>("/auth/yo")
      .then(setUsuario)
      .catch(() => token.borrar())
      .finally(() => setCargando(false))
  }, [])

  /* Bitácora de accesos: mientras la página está abierta avisa cada minuto que sigue activa,
     y al cerrar la pestaña avisa la hora de salida (sendBeacon funciona aunque la página se esté cerrando). */
  useEffect(() => {
    if (!usuario) return
    const latido = setInterval(() => {
      if (document.visibilityState === "visible" && token.leer()) api("/auth/actividad", { method: "POST" }).catch(() => {})
    }, 60_000)
    const alSalir = () => {
      const t = token.leer()
      if (!t) return
      const datos = new FormData()
      datos.append("token", t)
      navigator.sendBeacon(`${API_URL}/auth/salida`, datos)
    }
    window.addEventListener("pagehide", alSalir)
    return () => {
      clearInterval(latido)
      window.removeEventListener("pagehide", alSalir)
    }
  }, [usuario])

  const ingresar = useCallback(async (email: string, password: string, recordar = true): Promise<Usuario | DesafioOtp> => {
    const r = await api<{ token?: string; usuario?: Usuario } & Partial<DesafioOtp>>("/auth/login", { method: "POST", body: { email, password, dispositivo: idDispositivo(), acepta_terminos: true } })
    // El administrador desde un equipo nuevo debe escribir el código OTP que llegó a su correo
    if (r.requiere_otp) return r as DesafioOtp
    token.guardar(r.token!, recordar)
    setUsuario(r.usuario!)
    return r.usuario!
  }, [])

  const verificarIngreso = useCallback(async (desafio: string, codigo: string, recordarEquipo: boolean, recordar = true) => {
    const r = await api<{ token: string; usuario: Usuario }>("/auth/login/verificar", {
      method: "POST", body: { desafio, codigo, dispositivo: idDispositivo(), recordar_equipo: recordarEquipo },
    })
    token.guardar(r.token, recordar)
    setUsuario(r.usuario)
    return r.usuario
  }, [])

  const registrarse = useCallback(async (datos: Record<string, string | boolean>) => {
    const r = await api<{ token: string; usuario: Usuario }>("/auth/registro", { method: "POST", body: datos })
    token.guardar(r.token)
    setUsuario(r.usuario)
    return r.usuario
  }, [])

  const salir = useCallback(async () => {
    try {
      await api("/auth/logout", { method: "POST" })
    } catch {
      /* si el servidor no responde, igual se cierra la sesión local */
    }
    token.borrar()
    setUsuario(null)
  }, [])

  return (
    <Ctx.Provider value={{ usuario, cargando, ingresar, verificarIngreso, registrarse, salir, actualizar: setUsuario }}>
      {children}
    </Ctx.Provider>
  )
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  const c = useContext(Ctx)
  if (!c) throw new Error("useAuth debe usarse dentro de AuthProvider")
  return c
}

// Después de iniciar sesión (o de cambiar la contraseña y volver a entrar) el cliente va al inicio
export const inicioSegunRol = (u: Usuario) => (u.rol === "admin" ? "/admin" : "/mi-panel")
