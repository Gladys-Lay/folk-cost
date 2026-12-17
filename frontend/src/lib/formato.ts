const moneda = new Intl.NumberFormat("es-BO", { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const numero = new Intl.NumberFormat("es-BO", { maximumFractionDigits: 2 })

const entero = new Intl.NumberFormat("es-BO", { maximumFractionDigits: 0 })
/** Montos en bolivianos: los precios del sistema son enteros (Bs 1.112); solo los materiales pueden llevar centavos (Bs 9,50). */
export const bs = (n: number | null | undefined) => {
  const v = Number(n ?? 0)
  return `Bs ${Number.isInteger(Math.round(v * 100) / 100) ? entero.format(v) : moneda.format(v)}`
}
/** Bloquea letras, punto, coma, "e" y signos en campos que solo aceptan números enteros. */
export const soloEnteros = (e: { key: string; preventDefault: () => void; ctrlKey?: boolean; metaKey?: boolean }) => {
  if (e.key.length === 1 && !/[0-9]/.test(e.key) && !e.ctrlKey && !e.metaKey) e.preventDefault()
}
export const num = (n: number | null | undefined) => numero.format(Number(n ?? 0))

/** "2026-11-17" o ISO → "17/11/2026" (sin desfase de zona horaria para fechas sin hora). */
/**
 * Fecha dd/mm/aaaa. Una fecha sola («2026-12-16») se muestra tal cual; una fecha con hora del servidor
 * (en UTC, «2026-12-17T03:05:00Z») se pasa primero a la hora de Bolivia, para que un pedido hecho
 * el 16 a las 23:05 no aparezca como del 17.
 */
export function fecha(valor: string | null | undefined) {
  if (!valor) return "—"
  const dia = valor.length > 10 && valor.includes("T")
    ? new Date(valor).toLocaleDateString("en-CA", { timeZone: "America/La_Paz" })
    : valor.slice(0, 10)
  const [a, m, d] = dia.split("-")
  return `${d}/${m}/${a}`
}

export function fechaHora(valor: string | null | undefined) {
  if (!valor) return "—"
  return new Date(valor).toLocaleString("es-BO", { dateStyle: "short", timeStyle: "short" })
}

export const hoyISO = () => {
  const d = new Date()
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
}

export const sumarDias = (iso: string, dias: number) => {
  const d = new Date(`${iso}T12:00:00`)
  d.setDate(d.getDate() + dias)
  return d.toISOString().slice(0, 10)
}

export const ESTADOS = {
  pendiente: { nombre: "Sin adelanto", clase: "bg-amber-50 text-amber-800 ring-amber-200" },
  reservado: { nombre: "Reservado", clase: "bg-sky-50 text-sky-800 ring-sky-200" },
  en_confeccion: { nombre: "En confección", clase: "bg-blue-50 text-blue-800 ring-blue-200" },
  listo: { nombre: "Listo para entregar", clase: "bg-violet-50 text-violet-800 ring-violet-200" },
  entregado: { nombre: "Entregado", clase: "bg-marca-50 text-marca-700 ring-marca-200" },
  devuelto: { nombre: "Devuelto", clase: "bg-emerald-50 text-emerald-800 ring-emerald-200" },
  cancelado: { nombre: "Cancelado", clase: "bg-gray-100 text-gray-600 ring-gray-200" },
} as const

export type Estado = keyof typeof ESTADOS

export const METODOS: Record<string, string> = { efectivo: "Efectivo", transferencia: "Transferencia", qr: "QR" }

export const TIPOS_PAGO: Record<string, string> = { adelanto: "Adelanto (reserva)", saldo: "Saldo", recargo: "Recargo por atraso", otro: "Otro" }
export const TALLAS = ["S", "M", "L", "XL"] as const
export const GRUPO: Record<string, string> = { grande: "Grupo grande", pequeno: "Grupo pequeño" }

export const nombreSalida = (n: number) => (n <= 1 ? "1ra salida (estreno)" : n === 2 ? "2da salida" : n === 3 ? "3ra salida o más" : `${n}ª salida`)
export const textoTallas = (t: Record<string, number> | null | undefined) =>
  Object.entries(t ?? {}).filter(([, n]) => n > 0).map(([k, n]) => `${k}: ${n}`).join(" · ") || "—"

export const TIPO_PEDIDO: Record<string, string> = { alquiler: "Alquiler", confeccion: "Confección" }
export const CATEGORIA: Record<string, string> = { Mujer: "Mujer", Hombre: "Hombre", "Niño": "Niño", Unisex: "Ambos" }
export const ESTADO_COTIZACION: Record<string, { nombre: string; tono: "gris" | "azul" | "verde" | "rojo" | "ambar" }> = {
  solicitada: { nombre: "En revisión del taller", tono: "ambar" },
  enviada: { nombre: "Cotización enviada", tono: "azul" },
  aceptada: { nombre: "Aceptada", tono: "verde" },
  rechazada: { nombre: "Rechazada", tono: "rojo" },
  vencida: { nombre: "Vencida", tono: "gris" },
}
