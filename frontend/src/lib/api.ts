/*
  Conexión con la API de Laravel.
  - Agrega el token de sesión a cada petición.
  - Convierte los errores de Laravel (422, 401, 403...) en un ApiError con mensajes en español.
*/
export const API_URL: string = import.meta.env.VITE_API_URL ?? "http://localhost:8000/api"

const TOKEN_KEY = "folkcost-token"

/* "Recordarme": con la casilla marcada el token se guarda en el equipo (localStorage);
   sin marcar, solo dura mientras el navegador esté abierto (sessionStorage). */
export const token = {
  leer: () => localStorage.getItem(TOKEN_KEY) ?? sessionStorage.getItem(TOKEN_KEY),
  guardar: (t: string, recordar = true) => {
    token.borrar()
    ;(recordar ? localStorage : sessionStorage).setItem(TOKEN_KEY, t)
  },
  borrar: () => {
    localStorage.removeItem(TOKEN_KEY)
    sessionStorage.removeItem(TOKEN_KEY)
  },
}

export class ApiError extends Error {
  status: number
  errores: Record<string, string>

  constructor(message: string, status: number, errores: Record<string, string> = {}) {
    super(message)
    this.status = status
    this.errores = errores
  }
}

/** Se llama cuando la sesión vence (401): el AuthProvider lo usa para cerrar sesión. */
let alVencerSesion: (() => void) | null = null
export const onSesionVencida = (fn: () => void) => {
  alVencerSesion = fn
}

type Opciones = Omit<RequestInit, "body"> & { body?: unknown }

export async function api<T = unknown>(ruta: string, opciones: Opciones = {}): Promise<T> {
  const t = token.leer()
  const esFormulario = opciones.body instanceof FormData

  let respuesta: Response
  try {
    respuesta = await fetch(`${API_URL}${ruta}`, {
      ...opciones,
      headers: {
        Accept: "application/json",
        ...(esFormulario || opciones.body === undefined ? {} : { "Content-Type": "application/json" }),
        ...(t ? { Authorization: `Bearer ${t}` } : {}),
        ...opciones.headers,
      },
      body: esFormulario ? (opciones.body as FormData) : opciones.body === undefined ? undefined : JSON.stringify(opciones.body),
    })
  } catch {
    throw new ApiError("No se pudo conectar con el servidor. Revisa que el backend esté encendido (php artisan serve).", 0)
  }

  if (respuesta.status === 204) return undefined as T
  const datos = await respuesta.json().catch(() => ({}))

  if (!respuesta.ok) {
    if (respuesta.status === 401 && t) {
      token.borrar()
      alVencerSesion?.()
    }
    const errores: Record<string, string> = {}
    for (const [campo, mensajes] of Object.entries((datos?.errors ?? {}) as Record<string, string[]>)) {
      errores[campo] = mensajes[0]
    }
    throw new ApiError(datos?.message ?? "Ocurrió un error inesperado.", respuesta.status, errores)
  }

  return datos as T
}

/** Descarga un archivo (CSV de reportes) usando el token de sesión. */
export async function descargar(ruta: string, nombre: string) {
  const r = await fetch(`${API_URL}${ruta}`, { headers: { Authorization: `Bearer ${token.leer()}` } })
  if (!r.ok) throw new ApiError("No se pudo descargar el archivo.", r.status)
  const url = URL.createObjectURL(await r.blob())
  const a = Object.assign(document.createElement("a"), { href: url, download: nombre })
  a.click()
  URL.revokeObjectURL(url)
}

export const mensajeDe = (e: unknown) => (e instanceof Error ? e.message : "Ocurrió un error inesperado.")
