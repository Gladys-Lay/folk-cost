import { useState, type FormEvent } from "react"
import ModalOtp from "../../components/ui/ModalOtp"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { useAuth } from "../../lib/auth"
import type { Usuario } from "../../lib/tipos"
import { limpiar, reglas, REQUISITOS_CONTRASENA, type Errores } from "../../lib/validar"
import { Alerta, Boton, Campo, Encabezado, Entrada, EntradaContrasena, RequisitosContrasena, Tarjeta, useAvisar } from "../../components/ui"

type CampoPerfil = "name" | "email" | "telefono"

/* Oculta el dato mientras no se edita: "la*****@gmail.com", "7*****67". */
function privado(campo: CampoPerfil, valor: string) {
  if (!valor) return "—"
  if (campo === "email") {
    const [u, d] = valor.split("@")
    return `${u.slice(0, 2)}${"•".repeat(Math.max(3, u.length - 2))}@${d}`
  }
  if (campo === "telefono") return `${valor.slice(0, 1)}${"•".repeat(Math.max(0, valor.length - 3))}${valor.slice(-2)}`
  return valor
}

const ETIQUETAS: Record<CampoPerfil, string> = { name: "Nombre completo", email: "Correo electrónico", telefono: "Celular" }

/* Datos personales (cada uno con su botón "Editar"; mientras no se edita queda en privado) y cambio de contraseña. */
export default function MiCuenta() {
  const { usuario, actualizar } = useAuth()
  const avisar = useAvisar()

  const [editando, setEditando] = useState<CampoPerfil | null>(null)
  const [valor, setValor] = useState("")
  const [mostrar, setMostrar] = useState(false)
  const [erroresDatos, setErroresDatos] = useState<Errores>({})
  const [guardando, setGuardando] = useState(false)

  const empezar = (campo: CampoPerfil) => {
    setEditando(campo)
    setValor((usuario?.[campo] as string | null) ?? "")
    setErroresDatos({})
  }

  const cambiarValor = (v: string) => {
    if (editando === "name") {
      const limpio = v.replace(/[^\p{L}\s.'-]/gu, "")
      setErroresDatos({ name: limpio !== v ? "El nombre solo puede tener letras, sin números ni símbolos." : "" })
      setValor(limpio)
    } else if (editando === "telefono") setValor(v.replace(/\D/g, "").slice(0, 8))
    else setValor(v)
  }

  const guardarDatos = async (e: FormEvent) => {
    e.preventDefault()
    if (!editando) return
    const error = editando === "name" ? reglas.nombre(valor) : editando === "email" ? reglas.correo(valor) : reglas.celular(valor)
    if (error) return setErroresDatos({ [editando]: error })
    // Cambiar el correo es sensible: se confirma con un código enviado al correo actual
    if (editando === "email" && valor.trim().toLowerCase() !== usuario?.email) return setOtp("email")
    setGuardando(true)
    try {
      const r = await api<{ message: string; usuario: Usuario }>("/auth/perfil", { method: "PUT", body: { [editando]: valor.trim() } })
      actualizar(r.usuario)
      avisar(`${ETIQUETAS[editando]} actualizado.`)
      setEditando(null)
    } catch (err) {
      setErroresDatos(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })
    } finally {
      setGuardando(false)
    }
  }

  const [otp, setOtp] = useState<"email" | "clave" | null>(null)

  const confirmarCorreo = async (codigo: string) => {
    const r = await api<{ message: string; usuario: Usuario }>("/auth/perfil", { method: "PUT", body: { email: valor.trim(), codigo } })
    actualizar(r.usuario)
    avisar("Correo actualizado.")
    setOtp(null)
    setEditando(null)
  }

  const [clave, setClave] = useState({ password_actual: "", password: "", password_confirmation: "" })
  const [erroresClave, setErroresClave] = useState<Errores>({})
  const [cambiando, setCambiando] = useState(false)

  const cambiarClave = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      password_actual: reglas.requerido(clave.password_actual, "contraseña actual"),
      password: reglas.contrasena(clave.password) || (clave.password === clave.password_actual ? "La nueva contraseña debe ser distinta de la actual." : ""),
      password_confirmation: clave.password !== clave.password_confirmation ? "Las contraseñas no coinciden." : "",
    })
    setErroresClave(errs)
    if (Object.keys(errs).length) return
    setOtp("clave")
  }

  const confirmarClave = async (codigo: string) => {
    setCambiando(true)
    try {
      const r = await api<{ message: string }>("/auth/contrasena", { method: "PUT", body: { ...clave, codigo } })
      avisar(r.message)
      setClave({ password_actual: "", password: "", password_confirmation: "" })
      setOtp(null)
    } catch (err) {
      // Un error de la contraseña actual se muestra en el formulario; el del código, en la ventana
      if (err instanceof ApiError && !err.errores.codigo) {
        setOtp(null)
        setErroresClave({ ...err.errores, general: Object.keys(err.errores).length ? "" : err.message })
        return
      }
      throw err
    } finally {
      setCambiando(false)
    }
  }

  return (
    <div className={usuario?.rol === "cliente" ? "mx-auto max-w-7xl px-4 py-10 sm:px-6" : ""}>
      <Encabezado titulo="Mi cuenta" descripcion="Tus datos de contacto y tu contraseña." />
      <div className="grid items-stretch gap-6 lg:grid-cols-2">
        <Tarjeta titulo="Datos personales" acciones={
          <button type="button" onClick={() => setMostrar(!mostrar)} className="text-sm font-medium text-marca-600 hover:text-marca-700">
            {mostrar ? "Ocultar datos" : "Mostrar datos"}
          </button>
        }>
          {erroresDatos.general && <div className="mb-4"><Alerta>{erroresDatos.general}</Alerta></div>}
          <ul className="divide-y divide-gray-100">
            {(Object.keys(ETIQUETAS) as CampoPerfil[]).map((campo) => (
              <li key={campo} className="py-3 first:pt-0 last:pb-0">
                {editando === campo ? (
                  <form onSubmit={guardarDatos} className="flex flex-col gap-3 sm:flex-row sm:items-start" noValidate>
                    <Campo etiqueta={ETIQUETAS[campo]} error={erroresDatos[campo]} className="flex-1">
                      <Entrada autoFocus type={campo === "email" ? "email" : "text"} inputMode={campo === "telefono" ? "numeric" : undefined}
                        value={valor} onChange={(e) => cambiarValor(e.target.value)} error={erroresDatos[campo]} />
                    </Campo>
                    <div className="flex gap-2 sm:pt-6">
                      <Boton type="submit" cargando={guardando}>Guardar</Boton>
                      <Boton type="button" variante="secundario" onClick={() => setEditando(null)}>Cancelar</Boton>
                    </div>
                  </form>
                ) : (
                  <div className="flex items-center justify-between gap-3">
                    <div>
                      <p className="text-xs font-medium text-gray-500">{ETIQUETAS[campo]}</p>
                      <p className="mt-0.5 text-sm text-gray-900">{mostrar || campo === "name" ? (usuario?.[campo] as string) || "—" : privado(campo, (usuario?.[campo] as string) ?? "")}</p>
                    </div>
                    <button type="button" onClick={() => empezar(campo)} disabled={editando !== null}
                      className="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium text-marca-600 ring-1 ring-inset ring-gray-200 transition hover:bg-marca-50 disabled:opacity-40">
                      <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" /></svg>
                      Editar<span className="sr-only"> {ETIQUETAS[campo].toLowerCase()}</span>
                    </button>
                  </div>
                )}
              </li>
            ))}
          </ul>
          <p className="mt-4 text-xs text-gray-500">Tu correo y celular se muestran ocultos por privacidad. Pulsa "Mostrar datos" para verlos.</p>
        </Tarjeta>

        <Tarjeta titulo="Cambiar contraseña">
          <form onSubmit={cambiarClave} className="grid gap-4 sm:grid-cols-2" noValidate>
            {erroresClave.general && <div className="sm:col-span-2"><Alerta>{erroresClave.general}</Alerta></div>}
            <Campo etiqueta="Contraseña actual" error={erroresClave.password_actual} className="sm:col-span-2">
              <EntradaContrasena autoComplete="current-password" value={clave.password_actual} onChange={(e) => setClave({ ...clave, password_actual: e.target.value })} error={erroresClave.password_actual} />
            </Campo>
            <Campo etiqueta="Nueva contraseña" error={erroresClave.password}>
              <EntradaContrasena autoComplete="new-password" value={clave.password} onChange={(e) => setClave({ ...clave, password: e.target.value })} error={erroresClave.password} />
            </Campo>
            <Campo etiqueta="Repite la nueva contraseña" error={erroresClave.password_confirmation}>
              <EntradaContrasena autoComplete="new-password" value={clave.password_confirmation} onChange={(e) => setClave({ ...clave, password_confirmation: e.target.value })} error={erroresClave.password_confirmation} />
            </Campo>
            <div className="sm:col-span-2"><RequisitosContrasena valor={clave.password} requisitos={REQUISITOS_CONTRASENA} /></div>
            <div className="flex flex-wrap items-center gap-3 sm:col-span-2"><Boton type="submit" cargando={cambiando}>Cambiar contraseña</Boton>
              <span className="text-xs text-gray-500">Te enviaremos un código a tu correo para confirmar.</span></div>
          </form>
        </Tarjeta>
      </div>
      <ModalOtp abierto={otp === "clave"} titulo="Confirma el cambio de contraseña" descripcion="Escribe el código de 6 dígitos que te enviamos a tu correo."
        pedir={() => api<{ message: string }>("/auth/otp", { method: "POST", body: { proposito: "cambiar_contrasena" } })}
        confirmar={confirmarClave} alCerrar={() => setOtp(null)} textoBoton="Cambiar contraseña" />
      <ModalOtp abierto={otp === "email"} titulo="Confirma el cambio de correo" descripcion={`Te enviamos un código a tu correo actual. Al confirmarlo, tu correo será ${valor.trim()}.`}
        pedir={() => api<{ message: string }>("/auth/otp", { method: "POST", body: { proposito: "cambiar_correo" } })}
        confirmar={confirmarCorreo} alCerrar={() => setOtp(null)} textoBoton="Cambiar correo" />
    </div>
  )
}
