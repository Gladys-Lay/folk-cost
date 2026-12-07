import { useEffect, useRef, useState, type FormEvent } from "react"
import { ApiError, mensajeDe } from "../../lib/api"
import { Alerta, Boton, Campo, EntradaCodigo, Modal } from "./index"

/*
  Ventana para confirmar una acción sensible con el código OTP de 6 dígitos que llega al correo.
  Al abrirse pide el código automáticamente; "confirmar" recibe el código escrito.
*/
export default function ModalOtp({ abierto, titulo, descripcion, pedir, confirmar, alCerrar, textoBoton = "Confirmar" }: {
  abierto: boolean
  titulo: string
  descripcion: string
  pedir: () => Promise<{ message: string }>
  confirmar: (codigo: string) => Promise<void>
  alCerrar: () => void
  textoBoton?: string
}) {
  const [codigo, setCodigo] = useState("")
  const [error, setError] = useState("")
  const [aviso, setAviso] = useState("")
  const [enviando, setEnviando] = useState(false)
  const [espera, setEspera] = useState(0)
  const pedido = useRef(false)

  const enviar = async () => {
    setError("")
    try {
      setAviso((await pedir()).message)
      setEspera(60)
    } catch (e) {
      setError(mensajeDe(e))
    }
  }

  useEffect(() => {
    if (!abierto) {
      pedido.current = false
      return
    }
    setCodigo("")
    setError("")
    if (!pedido.current) {
      pedido.current = true
      enviar()
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [abierto])

  // Cuenta regresiva para "enviar de nuevo"
  useEffect(() => {
    if (espera <= 0) return
    const t = setTimeout(() => setEspera(espera - 1), 1000)
    return () => clearTimeout(t)
  }, [espera])

  const enviarCodigo = async (e: FormEvent) => {
    e.preventDefault()
    if (!/^\d{6}$/.test(codigo)) return setError("Escribe los 6 dígitos del código.")
    setEnviando(true)
    try {
      await confirmar(codigo)
    } catch (err) {
      setError(err instanceof ApiError ? err.errores.codigo ?? Object.values(err.errores)[0] ?? err.message : mensajeDe(err))
    } finally {
      setEnviando(false)
    }
  }

  return (
    <Modal abierto={abierto} titulo={titulo} alCerrar={alCerrar}>
      <form onSubmit={enviarCodigo} className="space-y-4" noValidate>
        <p className="text-sm text-gray-600">{descripcion}</p>
        {aviso && !error && <Alerta tipo="info">{aviso}</Alerta>}
        <Campo etiqueta="Código de verificación" error={error}>
          <EntradaCodigo valor={codigo} alCambiar={(v) => { setCodigo(v); setError("") }} error={error} />
        </Campo>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <button type="button" disabled={espera > 0} onClick={enviar} className="text-sm font-medium text-marca-600 hover:text-marca-700 disabled:text-gray-400">
            {espera > 0 ? `Enviar de nuevo en ${espera} s` : "Enviar el código de nuevo"}
          </button>
          <div className="flex gap-2">
            <Boton type="button" variante="secundario" onClick={alCerrar}>Cancelar</Boton>
            <Boton type="submit" cargando={enviando}>{textoBoton}</Boton>
          </div>
        </div>
        <p className="text-xs text-gray-500">No compartas este código con nadie. El taller nunca te lo pedirá por teléfono ni por WhatsApp.</p>
      </form>
    </Modal>
  )
}
