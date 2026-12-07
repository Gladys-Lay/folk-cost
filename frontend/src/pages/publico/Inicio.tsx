import { Link } from "react-router-dom"
import { api } from "../../lib/api"
import { enlaceWhatsapp, useNegocio } from "../../lib/negocio"
import type { Danza } from "../../lib/tipos"
import CarruselDanzas from "../../components/inicio/CarruselDanzas"
import { useCarga } from "../../lib/useCarga"
import IlustracionDanza from "../../components/danzas/IlustracionDanza"
import { IconoWhatsapp } from "../../components/ui/Iconos"

/*
  Página de inicio pública, sencilla: banner fijo, carrusel de danzas
  y un solo bloque para confección y contacto. Los dibujos de danzantes son fijos (sin animación).
*/
export default function Inicio() {
  const { negocio: n } = useNegocio()
  const { datos: danzas } = useCarga(() => api<(Danza & { vestimentas_count?: number })[]>("/catalogo/danzas"))
  const pct = Math.round(n.porcentaje_reserva * 100)

  const portada = (
    <section className="seccion-oscura relative overflow-hidden bg-noche-900">
      <div className="mx-auto grid min-h-[30rem] max-w-7xl items-center gap-10 px-4 py-14 sm:px-6 md:min-h-[34rem] lg:grid-cols-2">
        <div>
          <h1 className="text-4xl font-bold leading-tight text-white sm:text-5xl">
            Trajes folklóricos <span className="text-marca-400">para alquilar y confeccionar</span>
          </h1>
          <p className="mt-5 max-w-lg text-lg text-noche-300">Elige tu danza, la talla y la fecha. Reservas pagando el {pct} % con QR.</p>
          <div className="mt-8 flex flex-wrap gap-3">
            <Link to="/catalogo" className="rounded-lg bg-marca-500 px-6 py-3.5 text-sm font-semibold text-noche-900 hover:bg-marca-400">Ver catálogo</Link>
          </div>
        </div>
        <div className="hidden grid-cols-4 gap-3 lg:grid">
          {([["Morenada", "Mujer"], ["Caporales", "Hombre"], ["Diablada", "Mujer"], ["Tinku", "Hombre"]] as const).map(([d, t]) => (
            <IlustracionDanza key={d} danza={d} nombre={d} tipo={t} className="aspect-[3/5] rounded-2xl ring-1 ring-white/10" />
          ))}
        </div>
      </div>
    </section>
  )

  return (
    <>
      {portada}

      {/* Danzas en carrusel */}
      <section className="mx-auto max-w-7xl px-4 py-14 sm:px-6">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <h2 className="text-3xl font-bold text-noche-900">Elige tu danza</h2>
          <Link to="/catalogo?tipo=Niño" className="text-sm font-semibold text-marca-600 hover:text-marca-700">Trajes para niños →</Link>
        </div>
        <div className="mt-6"><CarruselDanzas danzas={danzas ?? []} /></div>
      </section>

      {/* Confección y contacto */}
      <section className="mx-auto grid max-w-7xl gap-6 px-4 py-14 sm:px-6 md:grid-cols-2">
        <div className="seccion-oscura rounded-3xl bg-noche-900 p-8 text-white">
          <h2 className="text-2xl font-bold">Confección para fraternidades</h2>
          <p className="mt-2 text-noche-300">Trajes nuevos por cantidad para tu bloque o grupo. Te enviamos la cotización del taller.</p>
          <Link to="/confeccion" className="mt-6 inline-block rounded-lg bg-marca-500 px-5 py-3 text-sm font-semibold text-noche-900 hover:bg-marca-400">Pedir cotización</Link>
        </div>
        <div className="rounded-3xl border border-gray-200 bg-white p-8">
          <h2 className="text-2xl font-bold text-noche-900">¿Tienes dudas?</h2>
          <p className="mt-2 text-gray-600">{n.direccion}, {n.ciudad} · {n.horario}</p>
          <div className="mt-6 flex flex-wrap gap-3">
            <a href={enlaceWhatsapp(n.whatsapp, "Hola, quiero información sobre los trajes.")} target="_blank" rel="noreferrer"
              className="inline-flex items-center gap-2 rounded-lg bg-[#1f7a4d] px-5 py-3 text-sm font-semibold text-white hover:bg-[#186640]">
              <IconoWhatsapp className="h-5 w-5" /> WhatsApp {n.whatsapp.replace(/^591/, "")}
            </a>
            <Link to="/contacto" className="rounded-lg px-5 py-3 text-sm font-semibold text-gray-700 ring-1 ring-inset ring-gray-200 hover:bg-gray-50">Escribir mensaje</Link>
          </div>
        </div>
      </section>
    </>
  )
}
