/*
  Foto de la danza (carpeta public/danzas), hechas de C:\folkcost\imagenes:
    morenada.webp (hombre y mujer juntos) · morenada-hombre.webp (foto "varon") · morenada-mujer.webp (foto "mujer")
  Se usa cuando el traje todavía no tiene foto propia.
*/
const DANZAS = ["morenada", "caporal", "diablada", "tinku", "saya", "llamerada", "kullawada"]
const ARCHIVO: Record<string, string> = { caporal: "caporales" }

/** "hombre" o "mujer" según la categoría y el nombre del traje. */
function lado(tipo?: string | null, nombre = ""): "hombre" | "mujer" {
  const n = nombre.toLowerCase()
  if (tipo === "Mujer" || /femenin|cholita|niña|mujer|pollera/.test(n)) return "mujer"
  if (tipo === "Hombre" || /moreno|masculin|hombre|varón|niño\b/.test(n)) return "hombre"
  return "hombre"   // niño o unisex: la foto vertical del primer traje
}

export function imagenDanza(danza?: string | null, nombre = "", tipo?: string | null): string {
  const texto = `${danza ?? ""} ${nombre}`.toLowerCase()
  const clave = DANZAS.find((d) => texto.includes(d)) ?? "morenada"
  const l = tipo !== undefined ? lado(tipo, nombre) : null
  return `/danzas/${ARCHIVO[clave] ?? clave}${l ? `-${l}` : ""}.webp`
}

export default function IlustracionDanza({ danza, nombre, tipo, className = "" }: { danza?: string | null; nombre: string; tipo?: string | null; className?: string }) {
  return (
    <div className={`relative overflow-hidden bg-noche-900 ${className}`}>
      <img src={imagenDanza(danza, nombre, tipo)} alt={nombre} loading="lazy" className="absolute inset-0 h-full w-full object-cover" />
    </div>
  )
}
