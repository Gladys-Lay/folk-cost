import { createContext, useContext, useEffect, useState, type ReactNode } from "react"
import { api } from "./api"

/* Datos del negocio que el administrador edita en Configuración (WhatsApp, redes, dirección, reglas...). */
export interface Negocio {
  nombre_negocio: string
  giro: string
  eslogan: string
  descripcion: string
  whatsapp: string
  telefono: string
  correo: string
  direccion: string
  ciudad: string
  horario: string
  mapa_url: string
  facebook: string
  instagram: string
  tiktok: string
  moneda: string
  politicas: string
  porcentaje_reserva: number
  porcentaje_atraso: number
  titular_qr: string
  qr_url: string | null
  grupo_grande_desde: number
  recargo_grupo_pequeno: number
  dias_max_flete: number
}

const POR_DEFECTO: Negocio = {
  nombre_negocio: "Folk Cost", giro: "Alquiler y confección de vestimentas folklóricas", titular_qr: "", qr_url: null, eslogan: "Alquiler y confección de vestimentas folklóricas bolivianas", descripcion: "",
  whatsapp: "", telefono: "", correo: "", direccion: "", ciudad: "La Paz, Bolivia", horario: "", mapa_url: "",
  facebook: "", instagram: "", tiktok: "", moneda: "Bs", politicas: "",
  porcentaje_reserva: 0.3, porcentaje_atraso: 0.1, grupo_grande_desde: 24, recargo_grupo_pequeno: 0.3, dias_max_flete: 3,
}

const Ctx = createContext<{ negocio: Negocio; recargar: () => void }>({ negocio: POR_DEFECTO, recargar: () => {} })

export function NegocioProvider({ children }: { children: ReactNode }) {
  const [negocio, setNegocio] = useState<Negocio>(POR_DEFECTO)
  const recargar = () => { api<Negocio>("/configuracion").then((n) => setNegocio({ ...POR_DEFECTO, ...n })).catch(() => {}) }
  useEffect(recargar, [])
  return <Ctx.Provider value={{ negocio, recargar }}>{children}</Ctx.Provider>
}

export const useNegocio = () => useContext(Ctx)

/** Enlace de WhatsApp con un mensaje ya escrito. */
export const enlaceWhatsapp = (numero: string, mensaje = "Hola, quisiera información sobre sus trajes folklóricos.") =>
  numero ? `https://wa.me/${numero.replace(/\D/g, "")}?text=${encodeURIComponent(mensaje)}` : "#"
