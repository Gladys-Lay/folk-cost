import { useEffect, useState, type FormEvent } from "react"
import { api, ApiError, mensajeDe } from "../../lib/api"
import type { Usuario } from "../../lib/tipos"
import { limpiar, reglas, REQUISITOS_CONTRASENA, type Errores } from "../../lib/validar"
import { Alerta, Boton, Campo, Entrada, EntradaContrasena, Modal, RequisitosContrasena, useAvisar } from "../../components/ui"

/* Registrar un cliente nuevo (con contraseña) o editar los datos de uno existente. */
export default function UsuarioModal({ abierto, usuario, alCerrar, alGuardar }: { abierto: boolean; usuario?: Usuario | null; alCerrar: () => void; alGuardar: (u: Usuario) => void }) {
  const avisar = useAvisar()
  const editando = Boolean(usuario)
  const [f, setF] = useState({ name: "", email: "", telefono: "", password: "", password_confirmation: "" })
  const [errores, setErrores] = useState<Errores>({})
  const [guardando, setGuardando] = useState(false)

  useEffect(() => {
    if (!abierto) return
    setErrores({})
    setF({ name: usuario?.name ?? "", email: usuario?.email ?? "", telefono: usuario?.telefono ?? "", password: "", password_confirmation: "" })
  }, [abierto, usuario])

  const guardar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      name: reglas.nombre(f.name),
      email: reglas.correo(f.email),
      telefono: reglas.celular(f.telefono),
      ...(editando ? {} : {
        password: reglas.contrasena(f.password),
        password_confirmation: f.password !== f.password_confirmation ? "Las contraseñas no coinciden." : "",
      }),
    })
    setErrores(errs)
    if (Object.keys(errs).length) return
    setGuardando(true)
    try {
      const cuerpo = editando ? { name: f.name.trim(), email: f.email.trim(), telefono: f.telefono.trim() } : { ...f, name: f.name.trim(), email: f.email.trim() }
      const r = await api<{ message: string; cliente: Usuario }>(editando ? `/admin/clientes/${usuario!.id}` : "/admin/clientes", { method: editando ? "PATCH" : "POST", body: cuerpo })
      avisar(r.message)
      alGuardar(r.cliente)
    } catch (err) {
      setErrores(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })
    } finally {
      setGuardando(false)
    }
  }

  return (
    <Modal abierto={abierto} titulo={editando ? "Editar cliente" : "Registrar cliente"} alCerrar={alCerrar}>
      <form onSubmit={guardar} className="space-y-4" noValidate>
        {errores.general && <Alerta>{errores.general}</Alerta>}
        <Campo etiqueta="Nombre o fraternidad" error={errores.name}>
          <Entrada value={f.name} maxLength={120} autoComplete="off" onChange={(e) => setF({ ...f, name: e.target.value })} error={errores.name} />
        </Campo>
        <div className="grid gap-4 sm:grid-cols-2">
          <Campo etiqueta="Correo" error={errores.email}>
            <Entrada type="email" value={f.email} maxLength={150} autoComplete="off" onChange={(e) => setF({ ...f, email: e.target.value })} error={errores.email} />
          </Campo>
          <Campo etiqueta="Celular" error={errores.telefono}>
            <Entrada inputMode="numeric" value={f.telefono} placeholder="71234567" onChange={(e) => setF({ ...f, telefono: e.target.value.replace(/\D/g, "").slice(0, 8) })} error={errores.telefono} />
          </Campo>
        </div>
        {!editando && <>
          <Campo etiqueta="Contraseña inicial" error={errores.password}>
            <EntradaContrasena value={f.password} autoComplete="new-password" onChange={(e) => setF({ ...f, password: e.target.value })} error={errores.password} />
          </Campo>
          <RequisitosContrasena valor={f.password} requisitos={REQUISITOS_CONTRASENA} />
          <Campo etiqueta="Repite la contraseña" error={errores.password_confirmation}>
            <EntradaContrasena value={f.password_confirmation} autoComplete="new-password" onChange={(e) => setF({ ...f, password_confirmation: e.target.value })} error={errores.password_confirmation} />
          </Campo>
          <p className="text-xs text-gray-500">El cliente recibirá un correo de bienvenida y podrá cambiar su contraseña desde «Mi cuenta».</p>
        </>}
        <div className="flex justify-end gap-2">
          <Boton type="button" variante="secundario" onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando}>{editando ? "Guardar cambios" : "Registrar"}</Boton>
        </div>
      </form>
    </Modal>
  )
}
