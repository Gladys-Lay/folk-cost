import { useLocation, useNavigate } from "react-router-dom"

/** «← Volver»: regresa a la pantalla de donde se vino (o a «respaldo» si el recibo se abrió directo, p. ej. desde un correo). */
export default function BotonVolver({ respaldo, texto = "Volver" }: { respaldo: string; texto?: string }) {
  const navegar = useNavigate()
  const ubicacion = useLocation()
  return (
    <button type="button" onClick={() => (ubicacion.key !== "default" ? navegar(-1) : navegar(respaldo))}
      className="inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold text-noche-900 ring-1 ring-inset ring-gray-300 transition hover:bg-white">
      <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round"><path d="M19 12H5M12 19l-7-7 7-7" /></svg>
      {texto}
    </button>
  )
}
