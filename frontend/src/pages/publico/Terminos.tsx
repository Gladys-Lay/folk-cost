import TextoTerminos from "../../components/TextoTerminos"

/* Términos y condiciones: cada sección en su tarjeta, repartidas en 3 columnas en computadora. */
export default function Terminos() {
  return (
    <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6">
      <h1 className="font-serif text-4xl font-bold text-noche-900">Términos y condiciones</h1>
      <div className="mt-6"><TextoTerminos columnas /></div>
    </div>
  )
}
