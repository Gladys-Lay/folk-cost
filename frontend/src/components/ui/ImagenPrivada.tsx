import { useEffect, useState } from "react"
import { token } from "../../lib/api"

/* Imagen que solo se ve con sesión (ej. comprobante de pago): se descarga con el token y se muestra desde memoria. */
export default function ImagenPrivada({ url, alt, className }: { url: string; alt: string; className?: string }) {
  const [src, setSrc] = useState<string | null>(null)
  const [error, setError] = useState(false)

  useEffect(() => {
    let local: string | null = null
    let vigente = true
    fetch(url, { headers: { Authorization: `Bearer ${token.leer() ?? ""}` } })
      .then((r) => (r.ok ? r.blob() : Promise.reject()))
      .then((b) => {
        local = URL.createObjectURL(b)
        if (vigente) setSrc(local)
      })
      .catch(() => vigente && setError(true))
    return () => {
      vigente = false
      if (local) URL.revokeObjectURL(local)
    }
  }, [url])

  if (error) return <p className="text-xs text-gray-500">No se pudo cargar la imagen.</p>
  if (!src) return <div className={`animate-pulse rounded-lg bg-gray-100 ${className ?? "h-40"}`} />
  return <a href={src} target="_blank" rel="noreferrer"><img src={src} alt={alt} className={className} /></a>
}
