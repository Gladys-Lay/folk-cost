import { useEffect, useRef, useState, type FormEvent } from "react"
import { Link, useLocation, useNavigate } from "react-router-dom"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { limpiar, reglas, REQUISITOS_CONTRASENA, type Errores } from "../../lib/validar"
import { Alerta, Boton, Campo, Entrada, EntradaContrasena, RequisitosContrasena } from "../../components/ui"
import TarjetaAcceso from "./TarjetaAcceso"

/*
  Recuperar contraseña en 3 pasos:
  1) Correo → el sistema envía un código de 6 dígitos (con un mensaje de bienvenida).
  2) Código → se verifica que el correo es del usuario.
  3) Nueva contraseña → con mayúscula, minúscula, número y 8 caracteres.
*/
type Paso = "correo" | "codigo" | "nueva"

const PASOS: { id: Paso; texto: string }[] = [
  { id: "correo", texto: "Correo" },
  { id: "codigo", texto: "Código" },
  { id: "nueva", texto: "Nueva contraseña" },
]

export default function RecuperarContrasena() {
  const navegar = useNavigate()
  const inicial = (useLocation().state as { email?: string } | null)?.email ?? ""

  const [paso, setPaso] = useState<Paso>("correo")
  const [email, setEmail] = useState(inicial)
  const [codigo, setCodigo] = useState("")
  const [permiso, setPermiso] = useState("")
  const [clave, setClave] = useState({ password: "", password_confirmation: "" })
  const [errores, setErrores] = useState<Errores>({})
  const [aviso, setAviso] = useState("")
  const [cargando, setCargando] = useState(false)
  const [espera, setEspera] = useState(0)
  const campoCodigo = useRef<HTMLInputElement>(null)

  useEffect(() => {
    if (espera <= 0) return
    const t = setTimeout(() => setEspera(espera - 1), 1000)
    return () => clearTimeout(t)
  }, [espera])

  const fallo = (err: unknown) =>
    setErrores(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })

  const pedirCodigo = async (e?: FormEvent) => {
    e?.preventDefault()
    const err = reglas.requerido(email, "correo") || reglas.correo(email)
    setErrores(err ? { email: err } : {})
    if (err) return
    setCargando(true)
    try {
      const r = await api<{ message: string }>("/auth/olvide-contrasena", { method: "POST", body: { email: email.trim() } })
      setAviso(r.message)
      setCodigo("")
      setPaso("codigo")
      setEspera(60)
      setTimeout(() => campoCodigo.current?.focus(), 50)
    } catch (err) {
      fallo(err)
    } finally {
      setCargando(false)
    }
  }

  const verificar = async (e: FormEvent) => {
    e.preventDefault()
    if (!/^\d{6}$/.test(codigo)) return setErrores({ codigo: "Escribe los 6 dígitos del código." })
    setCargando(true)
    setErrores({})
    try {
      const r = await api<{ message: string; token_cambio: string }>("/auth/verificar-codigo", { method: "POST", body: { email: email.trim(), codigo } })
      setPermiso(r.token_cambio)
      setAviso(r.message)
      setPaso("nueva")
    } catch (err) {
      fallo(err)
    } finally {
      setCargando(false)
    }
  }

  const cambiar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      password: reglas.contrasena(clave.password),
      password_confirmation: clave.password !== clave.password_confirmation ? "Las contraseñas no coinciden." : "",
    })
    setErrores(errs)
    if (Object.keys(errs).length) return
    setCargando(true)
    try {
      const r = await api<{ message: string }>("/auth/restablecer-contrasena", { method: "POST", body: { email: email.trim(), token_cambio: permiso, ...clave } })
      navegar("/login", { replace: true, state: { mensaje: r.message, email: email.trim() } })
    } catch (err) {
      fallo(err)
    } finally {
      setCargando(false)
    }
  }

  const indice = PASOS.findIndex((p) => p.id === paso)

  return (
    <TarjetaAcceso
      titulo="Recupera tu acceso"
      descripcion="Te enviaremos un código a tu correo para confirmar que la cuenta es tuya."
      frase={["Paso a paso,", "como en el telar."]}
      pie={<Link to="/login" className="font-semibold text-marca-600 hover:text-marca-700">← Volver a iniciar sesión</Link>}
    >
      <ol className="mb-6 grid grid-cols-3 gap-2 text-center text-xs" aria-label="Pasos">
        {PASOS.map((p, i) => (
          <li key={p.id}>
            <div className={`h-1.5 rounded-full ${i <= indice ? "bg-marca-500" : "bg-gray-200"}`} />
            <p className={`mt-1.5 ${i === indice ? "font-medium text-gray-900" : "text-gray-400"}`}>{i + 1}. {p.texto}</p>
          </li>
        ))}
      </ol>

      {errores.general && <div className="mb-4"><Alerta>{errores.general}</Alerta></div>}

      {paso === "correo" && (
        <form onSubmit={pedirCodigo} className="space-y-4" noValidate>
          <Campo etiqueta="Correo electrónico de tu cuenta" error={errores.email}>
            <Entrada icono="correo" type="email" autoComplete="email" autoFocus value={email} onChange={(e) => setEmail(e.target.value)} error={errores.email} placeholder="tucorreo@gmail.com" />
          </Campo>
          <Boton type="submit" variante="oscuro" cargando={cargando} className="w-full py-3">Enviar código <span aria-hidden="true">→</span></Boton>
        </form>
      )}

      {paso === "codigo" && (
        <form onSubmit={verificar} className="space-y-4" noValidate>
          {aviso && <Alerta tipo="info">{aviso} Vence en 15 minutos (si no lo ves, mira en spam).</Alerta>}
          <p className="text-sm text-gray-600">Enviado a <b>{email}</b> · <button type="button" className="text-marca-600 hover:text-marca-700" onClick={() => { setPaso("correo"); setErrores({}) }}>cambiar</button></p>
          <Campo etiqueta="Código de verificación" error={errores.codigo}>
            <Entrada
              ref={campoCodigo}
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={6}
              value={codigo}
              onChange={(e) => setCodigo(e.target.value.replace(/\D/g, "").slice(0, 6))}
              error={errores.codigo}
              placeholder="000000"
              className="text-center font-mono text-2xl tracking-[0.5em]"
            />
          </Campo>
          <Boton type="submit" variante="oscuro" cargando={cargando} className="w-full py-3">Verificar código <span aria-hidden="true">→</span></Boton>
          <p className="text-center text-sm text-gray-500">
            ¿No te llegó?{" "}
            {espera > 0 ? <span>Puedes pedir otro en {espera} s</span> : <button type="button" onClick={() => pedirCodigo()} className="font-medium text-marca-600 hover:text-marca-700">Enviar otro código</button>}
          </p>
        </form>
      )}

      {paso === "nueva" && (
        <form onSubmit={cambiar} className="space-y-4" noValidate>
          {aviso && <Alerta tipo="exito">{aviso}</Alerta>}
          <Campo etiqueta="Nueva contraseña" error={errores.password}>
            <EntradaContrasena conIcono autoComplete="new-password" autoFocus value={clave.password} onChange={(e) => setClave({ ...clave, password: e.target.value })} error={errores.password} />
          </Campo>
          <RequisitosContrasena valor={clave.password} requisitos={REQUISITOS_CONTRASENA} />
          <Campo etiqueta="Repite la nueva contraseña" error={errores.password_confirmation}>
            <EntradaContrasena conIcono autoComplete="new-password" value={clave.password_confirmation} onChange={(e) => setClave({ ...clave, password_confirmation: e.target.value })} error={errores.password_confirmation} />
          </Campo>
          <Boton type="submit" variante="oscuro" cargando={cargando} className="w-full py-3">Guardar contraseña <span aria-hidden="true">→</span></Boton>
        </form>
      )}
    </TarjetaAcceso>
  )
}
