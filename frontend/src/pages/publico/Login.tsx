import { useState, type FormEvent } from "react"
import { Link, Navigate, useLocation, useNavigate } from "react-router-dom"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { inicioSegunRol, useAuth, type DesafioOtp } from "../../lib/auth"
import type { Usuario } from "../../lib/tipos"
import { limpiar, reglas, type Errores } from "../../lib/validar"
import CasillaTerminos from "../../components/CasillaTerminos"
import { Alerta, Boton, Campo, Entrada, EntradaCodigo, EntradaContrasena } from "../../components/ui"
import TarjetaAcceso from "./TarjetaAcceso"

export default function Login() {
  const { usuario, ingresar, verificarIngreso } = useAuth()
  const navegar = useNavigate()
  const estado = useLocation().state as { desde?: string; mensaje?: string; email?: string } | null

  const [email, setEmail] = useState(estado?.email ?? "")
  const [password, setPassword] = useState("")
  const [recordar, setRecordar] = useState(true)
  const [terminos, setTerminos] = useState(false)
  const [errores, setErrores] = useState<Errores>({})
  const [cargando, setCargando] = useState(false)
  // Segundo paso (solo administrador desde un equipo nuevo): código OTP enviado al correo
  const [desafio, setDesafio] = useState<DesafioOtp | null>(null)
  const [codigo, setCodigo] = useState("")
  const [confiar, setConfiar] = useState(true)
  const [aviso, setAviso] = useState("")

  if (usuario) return <Navigate to={inicioSegunRol(usuario)} replace />

  const enviar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({ email: reglas.requerido(email, "correo") || reglas.correo(email), password: reglas.requerido(password, "contraseña"),
      terminos: terminos ? "" : "Para ingresar debes aceptar los términos y condiciones." })
    setErrores(errs)
    if (Object.keys(errs).length) return

    setCargando(true)
    try {
      const r = await ingresar(email.trim(), password, recordar)
      if ("requiere_otp" in r) {
        setDesafio(r)
        setCodigo("")
        return
      }
      irA(r)
    } catch (err) {
      setErrores(err instanceof ApiError && Object.keys(err.errores).length ? { general: Object.values(err.errores)[0] } : { general: mensajeDe(err) })
    } finally {
      setCargando(false)
    }
  }

  function irA(u: Usuario) {
    const desde = estado?.desde
    navegar(desde && (u.rol === "admin" ? desde.startsWith("/admin") : !desde.startsWith("/admin")) ? desde : inicioSegunRol(u), { replace: true })
  }

  const verificar = async (e: FormEvent) => {
    e.preventDefault()
    if (!/^\d{6}$/.test(codigo)) return setErrores({ codigo: "Escribe los 6 dígitos del código." })
    setErrores({})
    setCargando(true)
    try {
      irA(await verificarIngreso(desafio!.desafio, codigo, confiar, recordar))
    } catch (err) {
      setErrores(err instanceof ApiError && err.errores.codigo ? { codigo: err.errores.codigo } : { general: mensajeDe(err) })
    } finally {
      setCargando(false)
    }
  }

  const reenviar = async () => {
    try {
      const r = await api<{ message: string }>("/auth/login/reenviar", { method: "POST", body: { desafio: desafio!.desafio } })
      setAviso(r.message)
      setErrores({})
    } catch (err) {
      setErrores({ general: mensajeDe(err) })
    }
  }

  if (desafio) {
    return (
      <TarjetaAcceso pestana="login" titulo="Verifica que eres tú" descripcion={`Te enviamos un código de 6 dígitos a ${desafio.correo}. Vence en ${desafio.minutos} minutos.`}
        pie={<button type="button" onClick={() => setDesafio(null)} className="font-semibold text-marca-600 hover:text-marca-700">← Volver a ingresar</button>}>
        <form onSubmit={verificar} className="space-y-4" noValidate>
          <Alerta tipo="info">Por seguridad, el panel administrativo pide un código cuando se ingresa desde un equipo nuevo.</Alerta>
          {aviso && <Alerta tipo="exito">{aviso}</Alerta>}
          {errores.general && <Alerta>{errores.general}</Alerta>}
          <Campo etiqueta="Código de verificación" error={errores.codigo}>
            <EntradaCodigo valor={codigo} alCambiar={setCodigo} error={errores.codigo} />
          </Campo>
          <label className="flex items-center gap-2 text-sm text-gray-600">
            <input type="checkbox" checked={confiar} onChange={(e) => setConfiar(e.target.checked)} className="h-4 w-4 rounded border-gray-300 accent-marca-500" />
            Confiar en este equipo (no volver a pedir el código aquí)
          </label>
          <Boton type="submit" variante="oscuro" cargando={cargando} className="w-full py-3">Verificar e ingresar</Boton>
          <p className="text-center text-sm text-gray-500">¿No llegó? Revisa Spam o <button type="button" onClick={reenviar} className="font-semibold text-marca-600 hover:text-marca-700">envíalo de nuevo</button>.</p>
        </form>
      </TarjetaAcceso>
    )
  }

  return (
    <TarjetaAcceso
      pestana="login"
      titulo="¡Hola de nuevo!"
      descripcion="Ingresa para reservar trajes y seguir tus pedidos."
      pie={<>¿No tienes cuenta? <Link to="/registro" className="font-semibold text-marca-600 hover:text-marca-700">Regístrate</Link></>}
    >
      <form onSubmit={enviar} className="space-y-4" noValidate>
        {estado?.mensaje && <Alerta tipo="exito">{estado.mensaje}</Alerta>}
        {estado?.desde && !estado.mensaje && <Alerta tipo="info">Inicia sesión para continuar.</Alerta>}
        {errores.general && <Alerta>{errores.general}</Alerta>}
        <Campo etiqueta="Correo electrónico" error={errores.email}>
          <Entrada icono="correo" type="email" autoComplete="email" autoFocus value={email} onChange={(e) => setEmail(e.target.value)} error={errores.email} placeholder="tucorreo@gmail.com" />
        </Campo>
        <Campo etiqueta="Contraseña" error={errores.password}>
          <EntradaContrasena conIcono autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} error={errores.password} placeholder="Tu contraseña" />
        </Campo>
        <div className="flex items-center justify-between text-sm">
          <label className="flex items-center gap-2 text-gray-600">
            <input type="checkbox" checked={recordar} onChange={(e) => setRecordar(e.target.checked)} className="h-4 w-4 rounded border-gray-300 accent-marca-500" />
            Recordarme
          </label>
          <Link to="/recuperar-contrasena" state={{ email }} className="font-medium text-marca-600 hover:text-marca-700">¿Olvidaste tu contraseña?</Link>
        </div>
        <CasillaTerminos valor={terminos} alCambiar={(v) => { setTerminos(v); setErrores((e) => ({ ...e, terminos: "" })) }} error={errores.terminos || errores.acepta_terminos} />
        <Boton type="submit" variante="oscuro" cargando={cargando} className="w-full py-3">Ingresar <span aria-hidden="true">→</span></Boton>
      </form>
    </TarjetaAcceso>
  )
}
