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
      <div className="rombos-fondo absolute inset-0" aria-hidden="true" />
      <div className="animate-deriva absolute -right-24 -top-32 h-96 w-96 rounded-full bg-marca-500/15 blur-3xl" aria-hidden="true" />
      <div className="relative mx-auto grid min-h-[34rem] max-w-7xl items-center gap-10 px-4 py-16 sm:px-6 md:min-h-[40rem] xl:min-h-[44rem] lg:grid-cols-2">
        <div>
          <p className="ornamento text-xs font-semibold uppercase tracking-[0.2em] text-marca-400">Zona Los Andes · La Paz</p>
          <h1 className="mt-4 text-4xl font-bold leading-tight text-white sm:text-5xl">
            Trajes folklóricos <span className="text-marca-400">para alquilar y confeccionar</span>
          </h1>
          <p className="mt-5 max-w-lg text-lg text-noche-300">Elige tu danza, la talla y la fecha. Reservas pagando el {pct} % con QR y sigues tu pedido sin ir hasta el puesto.</p>
          <div className="mt-8 flex flex-wrap gap-3">
            <Link to="/catalogo" className="brillo rounded-lg bg-marca-500 px-6 py-3.5 text-sm font-semibold text-noche-900 shadow-lg shadow-marca-500/20 transition hover:-translate-y-0.5 hover:bg-marca-400">Ver catálogo</Link>
            <Link to="/confeccion" className="rounded-lg px-6 py-3.5 text-sm font-semibold text-white ring-1 ring-inset ring-white/20 transition hover:-translate-y-0.5 hover:bg-white/5">Pedir confección</Link>
          </div>
          <dl className="mt-10 flex flex-wrap gap-x-8 gap-y-3 text-sm">
            {[["7", "danzas"], ["Precio", "por salida"], [`${pct} %`, "de adelanto por QR"]].map(([a, b]) => (
              <div key={b}><dt className="sr-only">{b}</dt><dd><span className="font-serif text-2xl font-bold text-marca-400">{a}</span> <span className="text-noche-300">{b}</span></dd></div>
            ))}
          </dl>
        </div>
        <div className="hidden grid-cols-4 gap-3 lg:grid">
          {([["Morenada", "Mujer"], ["Caporales", "Hombre"], ["Diablada", "Mujer"], ["Tinku", "Hombre"]] as const).map(([d, t], i) => (
            <div key={d} className="animate-flotar" style={{ animationDelay: `${i * 0.6}s`, marginTop: i % 2 ? "2.5rem" : 0 }}>
              <IlustracionDanza danza={d} nombre={d} tipo={t} className="aspect-[3/5] rounded-2xl shadow-2xl shadow-black/40 ring-1 ring-white/10" />
            </div>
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
          <div>
            <p className="ornamento text-xs font-semibold uppercase tracking-[0.2em] text-marca-600">Las 7 danzas del catálogo</p>
            <h2 className="mt-2 text-3xl font-bold text-noche-900">Elige tu danza</h2>
          </div>
          <Link to="/catalogo?tipo=Niño" className="text-sm font-semibold text-marca-600 hover:text-marca-700">Trajes para niños →</Link>
        </div>
        <div className="mt-6"><CarruselDanzas danzas={danzas ?? []} /></div>
      </section>

      {/* Confección y contacto */}
      <section className="mx-auto grid max-w-7xl gap-6 px-4 py-14 sm:px-6 md:grid-cols-2">
        <div className="seccion-oscura elevar relative overflow-hidden rounded-3xl bg-noche-900 p-8 text-white">
          <div className="rombos-fondo absolute inset-0" aria-hidden="true" />
          <div className="relative">
          <h2 className="text-2xl font-bold">Confección para fraternidades</h2>
          <p className="mt-2 text-noche-300">Trajes nuevos por cantidad para tu bloque o grupo: eliges tela y color de cada pieza y te enviamos la cotización.</p>
          <Link to="/confeccion" className="mt-6 inline-block rounded-lg bg-marca-500 px-5 py-3 text-sm font-semibold text-noche-900 hover:bg-marca-400">Pedir cotización</Link>
          </div>
        </div>
        <div className="elevar rounded-3xl border border-gray-200 bg-white p-8">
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

      {/* Zona Los Andes: de dónde viene la forma de trabajar del sistema, y el mapa del negocio (sale de Configuración) */}
      <section className="mx-auto max-w-7xl px-4 pb-16 sm:px-6">
        <div className="elevar grid overflow-hidden rounded-3xl border border-gray-200 bg-white md:grid-cols-2">
          <div className="relative flex flex-col justify-center gap-4 p-8">
            <p className="ornamento text-xs font-semibold uppercase tracking-[0.2em] text-marca-600">Zona Los Andes · La Paz</p>
            <h2 className="text-2xl font-bold text-noche-900 sm:text-3xl">Hecho como trabajan los puestos de la zona Los Andes</h2>
            <p className="text-gray-600">Precio según la salida del traje, confección por cantidad, adelanto y garantía. Ahora en línea, sin ir hasta el puesto.</p>
            <div className="flex flex-wrap gap-2 text-sm">
              <span className="rounded-full bg-marca-50 px-3 py-1.5 text-noche-900 ring-1 ring-marca-200">{n.direccion}{n.ciudad ? `, ${n.ciudad}` : ""}</span>
              {n.horario && <span className="rounded-full bg-marca-50 px-3 py-1.5 text-noche-900 ring-1 ring-marca-200">{n.horario}</span>}
              {n.mapa_url && <a href={n.mapa_url} target="_blank" rel="noreferrer" className="rounded-full bg-marca-500 px-3 py-1.5 font-semibold text-noche-900 hover:bg-marca-400">Cómo llegar →</a>}
            </div>
          </div>
          <iframe title={`Mapa: ${n.direccion}, ${n.ciudad}`} src={mapaEmbebido(n.mapa_url, `${n.direccion}, ${n.ciudad}`)} loading="lazy"
            referrerPolicy="no-referrer-when-downgrade" className="h-72 w-full border-0 bg-lienzo md:h-full md:min-h-[20rem]" />
        </div>
      </section>
    </>
  )
}

/** Convierte el enlace de Google Maps de Configuración en un mapa que se muestra dentro de la página. */
function mapaEmbebido(url: string, respaldo: string) {
  let lugar = respaldo
  try { lugar = new URL(url).searchParams.get("q") || respaldo } catch { /* enlace vacío o sin ?q= */ }
  return `https://maps.google.com/maps?q=${encodeURIComponent(lugar)}&z=15&output=embed`
}
