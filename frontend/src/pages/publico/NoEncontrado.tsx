import { BotonLink } from "../../components/ui"

export default function NoEncontrado() {
  return (
    <div className="mx-auto max-w-md px-4 py-24 text-center">
      <p className="text-sm font-semibold text-marca-600">Error 404</p>
      <h1 className="mt-2 text-3xl font-semibold tracking-tight text-gray-900">Página no encontrada</h1>
      <p className="mt-2 text-gray-600">La dirección no existe o fue movida.</p>
      <BotonLink to="/" className="mt-6">Volver al inicio</BotonLink>
    </div>
  )
}
