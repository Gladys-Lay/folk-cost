/* Validaciones del lado del navegador (las mismas reglas que valida el backend). */
export type Errores = Record<string, string>

export const reglas = {
  requerido: (v: unknown, campo: string) =>
    v === undefined || v === null || String(v).trim() === "" ? `El campo ${campo} es obligatorio.` : "",
  correo: (v: string) => (/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? "" : "Escribe un correo electrónico válido."),
  celular: (v: string) => (/^[67]\d{7}$/.test(v.trim()) ? "" : "El celular debe tener 8 dígitos y empezar con 6 o 7."),
  nombre: (v: string) =>
    v.trim().length < 3 ? "El nombre debe tener al menos 3 letras." : /^[\p{L}\s.'-]+$/u.test(v.trim()) ? "" : "El nombre solo puede tener letras y espacios.",
  contrasena: (v: string) => {
    const falta = REQUISITOS_CONTRASENA.filter((r) => !r.cumple(v)).map((r) => r.texto.toLowerCase())
    return falta.length ? `La contraseña necesita: ${falta.join(", ")}.` : ""
  },
  numero: (v: string | number, campo: string, { min, mayorQue }: { min?: number; mayorQue?: number } = {}) => {
    const n = Number(v)
    if (String(v).trim() === "" || Number.isNaN(n)) return `El campo ${campo} debe ser un número.`
    if (min !== undefined && n < min) return `El campo ${campo} debe ser al menos ${min}.`
    if (mayorQue !== undefined && n <= mayorQue) return `El campo ${campo} debe ser mayor que ${mayorQue}.`
    return ""
  },
}

/** Requisitos de una contraseña segura (los mismos que exige el servidor). */
export const REQUISITOS_CONTRASENA = [
  { texto: "Al menos 8 caracteres", cumple: (v: string) => v.length >= 8 },
  { texto: "Una letra mayúscula", cumple: (v: string) => /\p{Lu}/u.test(v) },
  { texto: "Una letra minúscula", cumple: (v: string) => /\p{Ll}/u.test(v) },
  { texto: "Un número", cumple: (v: string) => /\d/.test(v) },
]

/** Devuelve solo los errores no vacíos. */
export const limpiar = (e: Errores): Errores => Object.fromEntries(Object.entries(e).filter(([, v]) => v))
