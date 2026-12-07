import { useState, type FormEvent } from "react"
import { Link, Navigate, useLocation, useNavigate } from "react-router-dom"
import { ApiError, mensajeDe } from "../../lib/api"
import { useAuth } from "../../lib/auth"
import { limpiar, reglas, REQUISITOS_CONTRASENA, type Errores } from "../../lib/validar"
import { Alerta, Boton, Campo, Entrada, EntradaContrasena, RequisitosContrasena, useAvisar } from "../../components/ui"
import TarjetaAcceso from "./TarjetaAcceso"
import CasillaTerminos from "../../components/CasillaTerminos"

export default function Registro() {
  const { usuario, registrarse } = useAuth()
  const navegar = useNavigate()
  const ubicacion = useLocation()
  const avisar = useAvisar()
  const [f, setF] = useState({ email: "", name: "", telefono: "", password: "", password_confirmation: "" })
  const [terminos, setTerminos] = useState(false)
  const [errores, setErrores] = useState<Errores>({})
  const [cargando, setCargando] = useState(false)

  if (usuario) return <Navigate to="/" replace />

  const cambiar = (campo: keyof typeof f) => (e: { target: { value: string } }) => setF({ ...f, [campo]: e.target.value })

  // Nombre: solo letras. Si escribe un número u otro símbolo, no se acepta y se avisa al momento.
  const cambiarNombre = (e: { target: { value: string } }) => {
    const limpio = e.target.value.replace(/[^\p{L}\s.'-]/gu, "")
    setF({ ...f, name: limpio })
    setErrores({ ...errores, name: limpio !== e.target.value ? "El nombre solo puede tener letras, sin números ni símbolos." : "" })
  }
  // Celular: solo números
  const cambiarCelular = (e: { target: { value: string } }) => setF({ ...f, telefono: e.target.value.replace(/\D/g, "").slice(0, 8) })

  const enviar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      email: reglas.requerido(f.email, "correo") || reglas.correo(f.email),
      name: reglas.nombre(f.name),
      telefono: reglas.celular(f.telefono),
      password: reglas.contrasena(f.password),
      password_confirmation: f.password !== f.password_confirmation ? "Las contraseñas no coinciden." : "",
      acepta_terminos: terminos ? "" : "Debes aceptar los términos y condiciones.",
    })
    setErrores(errs)
    if (Object.keys(errs).length) return

    setCargando(true)
    try {
      await registrarse({ ...f, email: f.email.trim(), telefono: f.telefono.trim(), acepta_terminos: true })
      avisar("¡Cuenta creada! Te enviamos un correo de bienvenida.")
      navegar((ubicacion.state as { desde?: string } | null)?.desde ?? "/catalogo", { replace: true })
    } catch (err) {
      setErrores(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })
    } finally {
      setCargando(false)
    }
  }

  return (
    <TarjetaAcceso
      pestana="registro"
      titulo="Crea tu cuenta"
      descripcion="Fleta trajes para tu entrada y sigue tus reservas."
      frase={["Tu entrada, con traje.", "Tu reserva, con el 30 % por QR."]}
      pie={<>¿Ya tienes cuenta? <Link to="/login" className="font-semibold text-marca-600 hover:text-marca-700">Inicia sesión</Link></>}
    >
      <form onSubmit={enviar} className="space-y-4" noValidate>
        {errores.general && <Alerta>{errores.general}</Alerta>}
        <Campo etiqueta="Correo electrónico" error={errores.email}>
          <Entrada icono="correo" type="email" autoComplete="email" autoFocus value={f.email} onChange={cambiar("email")} error={errores.email} placeholder="tucorreo@gmail.com" />
        </Campo>
        <Campo etiqueta="Nombre completo" error={errores.name}>
          <Entrada icono="usuario" autoComplete="name" value={f.name} onChange={cambiarNombre} error={errores.name} placeholder="Ej.: María Quispe" />
        </Campo>
        <Campo etiqueta="Celular" error={errores.telefono} ayuda="8 dígitos, por ejemplo 71234567">
          <Entrada icono="telefono" inputMode="numeric" maxLength={8} autoComplete="tel" value={f.telefono} onChange={cambiarCelular} error={errores.telefono} />
        </Campo>
        <Campo etiqueta="Contraseña" error={errores.password}>
          <EntradaContrasena conIcono autoComplete="new-password" value={f.password} onChange={cambiar("password")} error={errores.password} />
        </Campo>
        <RequisitosContrasena valor={f.password} requisitos={REQUISITOS_CONTRASENA} />
        <Campo etiqueta="Repite la contraseña" error={errores.password_confirmation}>
          <EntradaContrasena conIcono autoComplete="new-password" value={f.password_confirmation} onChange={cambiar("password_confirmation")} error={errores.password_confirmation} />
        </Campo>
        <CasillaTerminos valor={terminos} alCambiar={(v) => { setTerminos(v); setErrores((e) => ({ ...e, acepta_terminos: "" })) }} error={errores.acepta_terminos} />
        <Boton type="submit" variante="oscuro" cargando={cargando} className="w-full py-3">Crear cuenta <span aria-hidden="true">→</span></Boton>
      </form>
    </TarjetaAcceso>
  )
}
