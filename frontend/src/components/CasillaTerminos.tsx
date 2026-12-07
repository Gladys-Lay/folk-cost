import { useState } from "react"
import { Boton, Modal } from "./ui"
import TextoTerminos from "./TextoTerminos"

/* Casilla obligatoria "Acepto los términos y condiciones" con ventana para leerlos. */
export default function CasillaTerminos({ valor, alCambiar, error }: { valor: boolean; alCambiar: (v: boolean) => void; error?: string }) {
  const [abierto, setAbierto] = useState(false)
  return (
    <div>
      <label className="flex items-start gap-2 text-sm text-gray-700">
        <input type="checkbox" checked={valor} onChange={(e) => alCambiar(e.target.checked)} aria-invalid={Boolean(error)}
          className="mt-0.5 h-4 w-4 rounded border-gray-300 accent-marca-500" />
        <span>Leí y acepto los <button type="button" onClick={() => setAbierto(true)} className="font-semibold text-marca-600 underline hover:text-marca-700">términos y condiciones</button></span>
      </label>
      {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
      <Modal abierto={abierto} titulo="Términos y condiciones" alCerrar={() => setAbierto(false)} ancho="max-w-2xl"
        pie={<Boton onClick={() => { alCambiar(true); setAbierto(false) }}>Aceptar</Boton>}>
        <div className="max-h-[60vh] overflow-y-auto pr-2"><TextoTerminos /></div>
      </Modal>
    </div>
  )
}
