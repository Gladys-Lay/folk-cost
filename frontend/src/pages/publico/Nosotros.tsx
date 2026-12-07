import { Link } from "react-router-dom"
import { useNegocio } from "../../lib/negocio"
import IlustracionDanza from "../../components/danzas/IlustracionDanza"

/* Nosotros: quiénes somos, qué hacemos y cómo trabajamos. */
const VALORES = [
  ["Tradición", "Respetamos los diseños, colores y símbolos de cada danza: cada traje cuenta la historia de su pueblo."],
  ["Calidad", "Telas, pedrería y bordado en hilo metálico seleccionados; revisamos cada prenda antes de entregarla."],
  ["Cumplimiento", "Entregamos en la fecha acordada: tu entrada no espera."],
  ["Transparencia", "Precios claros: ves el cálculo de materiales y mano de obra antes de decidir."],
]

export default function Nosotros() {
  const { negocio: n } = useNegocio()
  return (
    <>
      <section className="seccion-oscura bg-noche-900">
        <div className="mx-auto grid max-w-7xl items-center gap-10 px-4 py-16 sm:px-6 lg:grid-cols-2">
          <div>
            <p className="text-sm font-semibold uppercase tracking-[0.18em] text-marca-400">Nosotros</p>
            <h1 className="mt-2 text-4xl font-bold text-white sm:text-5xl">{n.nombre_negocio}</h1>
            <p className="mt-5 text-lg text-noche-300">{n.descripcion}</p>
            <p className="mt-4 text-noche-300">Alquilamos trajes listos para bailar y confeccionamos por cantidad para fraternidades, bloques, colegios y universidades, en {n.ciudad}.</p>
          </div>
          <div className="grid gap-3">{["Morenada", "Diablada"].map((d) => <IlustracionDanza key={d} danza={d} nombre={d} className="aspect-[16/9] rounded-2xl" />)}</div>
        </div>
      </section>
      <section className="mx-auto max-w-7xl px-4 py-16 sm:px-6">
        <h2 className="text-3xl font-bold text-noche-900">Lo que nos mueve</h2>
        <div className="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {VALORES.map(([t, d]) => (
            <div key={t} className="rounded-2xl border border-gray-200 bg-white p-6">
              <div className="h-1 w-10 rounded-full bg-marca-500" aria-hidden="true" />
              <h3 className="mt-4 font-serif text-xl font-bold text-noche-900">{t}</h3>
              <p className="mt-2 text-sm text-gray-600">{d}</p>
            </div>
          ))}
        </div>
        <div className="mt-12 flex flex-wrap gap-3">
          <Link to="/catalogo" className="rounded-lg bg-marca-500 px-6 py-3 text-sm font-semibold text-noche-900 hover:bg-marca-400">Ver catálogo</Link>
          <Link to="/contacto" className="rounded-lg bg-noche-900 px-6 py-3 text-sm font-semibold text-white hover:bg-noche-700">Contáctanos</Link>
        </div>
      </section>
    </>
  )
}
