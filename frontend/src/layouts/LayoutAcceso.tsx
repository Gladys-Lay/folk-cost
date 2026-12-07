import { Outlet } from "react-router-dom"
import BotonesFlotantes from "./BotonesFlotantes"
import { EncabezadoPublico } from "./LayoutPublico"

/*
  Fondo de las pantallas de acceso: azul noche con manchas de color que se mueven lentamente
  (como el cielo animado del ejemplo), y la tarjeta centrada encima.
*/
export default function LayoutAcceso() {
  return (
    <div className="seccion-oscura relative min-h-screen overflow-hidden bg-noche-900">
      <div className="puntos absolute inset-0" aria-hidden="true" />
      <div className="pointer-events-none absolute -left-40 -top-40 h-[34rem] w-[34rem] rounded-full bg-marca-500/25 blur-3xl animate-deriva" aria-hidden="true" />
      <div className="pointer-events-none absolute -bottom-48 right-[-10rem] h-[38rem] w-[38rem] rounded-full bg-tejido-magenta/20 blur-3xl animate-deriva [animation-delay:-6s]" aria-hidden="true" />
      <div className="pointer-events-none absolute bottom-10 left-1/3 h-72 w-72 rounded-full bg-tejido-verde/20 blur-3xl animate-deriva [animation-delay:-12s]" aria-hidden="true" />

      {/* El mismo encabezado del sitio: no desaparece al entrar al login o al registro */}
      <EncabezadoPublico />
      <div className="relative z-10 flex min-h-[calc(100vh-64px)] items-center justify-center px-4 py-10">
        <Outlet />
      </div>
      <BotonesFlotantes />
    </div>
  )
}
