import { useState, type FormEvent } from "react"
import { api, ApiError, mensajeDe } from "../../lib/api"
import type { Danza } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { type Errores } from "../../lib/validar"
import { Link } from "react-router-dom"
import { CATEGORIA } from "../../lib/formato"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Encabezado, Entrada, ErrorCarga, Modal, Tabla, Tarjeta, td, th, useAvisar, Vacio } from "../../components/ui"

export default function Danzas({ embebido = false }: { embebido?: boolean }) {
  const avisar = useAvisar()
  const { datos, cargando, error, recargar } = useCarga(() => api<Danza[]>("/admin/danzas"))
  const { datos: tipos } = useCarga(() => api<{ tipo: string; total: number }[]>("/catalogo/categorias"))
  const [editando, setEditando] = useState<Danza | null | "nueva">(null)
  const [f, setF] = useState({ nombre: "", region: "", descripcion: "" })
  const [errores, setErrores] = useState<Errores>({})
  const [guardando, setGuardando] = useState(false)

  const abrir = (d: Danza | "nueva") => {
    setEditando(d)
    setErrores({})
    setF(d === "nueva" ? { nombre: "", region: "", descripcion: "" } : { nombre: d.nombre, region: d.region ?? "", descripcion: d.descripcion ?? "" })
  }

  const guardar = async (e: FormEvent) => {
    e.preventDefault()
    if (f.nombre.trim().length < 3) return setErrores({ nombre: "El nombre debe tener al menos 3 letras." })
    setGuardando(true)
    try {
      const nueva = editando === "nueva"
      await api(nueva ? "/admin/danzas" : `/admin/danzas/${(editando as Danza).id}`, { method: nueva ? "POST" : "PUT", body: f })
      avisar(nueva ? "Danza creada." : "Danza actualizada.")
      setEditando(null)
      recargar()
    } catch (err) {
      setErrores(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })
    } finally {
      setGuardando(false)
    }
  }

  const eliminar = async (d: Danza) => {
    if (!confirm(`¿Eliminar la danza "${d.nombre}"?`)) return
    try {
      await api(`/admin/danzas/${d.id}`, { method: "DELETE" })
      avisar("Danza eliminada.")
      recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
    }
  }

  return (
    <>
      {embebido
        ? <div className="mb-4 flex justify-end"><Boton onClick={() => abrir("nueva")}>Nueva danza</Boton></div>
        : <Encabezado titulo="Categorías" descripcion="El catálogo se organiza por danza y por tipo de traje (mujer, varón o niño)." acciones={<Boton onClick={() => abrir("nueva")}>Nueva danza</Boton>} />}
      <div className="mb-6 grid grid-cols-3 gap-3">
        {(tipos ?? []).filter((t) => t.tipo !== "Unisex" || t.total > 0).map((t) => (
          <Link key={t.tipo} to="/admin/vestimentas" className="elevar rounded-xl border border-gray-200 bg-white px-4 py-3">
            <p className="text-xs font-medium uppercase tracking-wide text-gray-500">{CATEGORIA[t.tipo] ?? t.tipo}</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums text-noche-900">{t.total}</p>
            <p className="text-xs text-gray-500">trajes visibles</p>
          </Link>
        ))}
      </div>
      <h2 className="mb-3 text-lg font-semibold text-noche-900">Danzas</h2>
      <Tarjeta sinPadding>
        {cargando ? <Cargando /> : error ? <div className="px-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.length ? <Vacio titulo="Sin danzas" /> : (
          <Tabla>
            <thead><tr><th className={th}>Danza</th><th className={th}>Región</th><th className={`${th} text-right`}>Trajes</th><th className={th}></th></tr></thead>
            <tbody className="divide-y divide-gray-100">
              {datos.map((d) => (
                <tr key={d.id}>
                  <td className={`${td} whitespace-normal`}><p className="font-medium text-gray-900">{d.nombre}</p><p className="line-clamp-1 text-xs text-gray-400">{d.descripcion}</p></td>
                  <td className={td}>{d.region}</td>
                  <td className={`${td} text-right tabular-nums`}>{d.vestimentas_count}</td>
                  <td className={`${td} text-right`}>
                    <button className="mr-4 text-sm text-gray-500 hover:text-gray-900" onClick={() => abrir(d)}>Editar</button>
                    <button className="text-sm text-gray-400 hover:text-red-600 disabled:opacity-40" disabled={(d.vestimentas_count ?? 0) > 0} title={(d.vestimentas_count ?? 0) > 0 ? "Tiene trajes en el catálogo" : ""} onClick={() => eliminar(d)}>Eliminar</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </Tabla>
        )}
      </Tarjeta>
      <Modal abierto={editando !== null} titulo={editando === "nueva" ? "Nueva danza" : "Editar danza"} alCerrar={() => setEditando(null)}>
        <form onSubmit={guardar} className="space-y-4" noValidate>
          {errores.general && <Alerta>{errores.general}</Alerta>}
          <Campo etiqueta="Nombre" error={errores.nombre}><Entrada value={f.nombre} maxLength={80} onChange={(e) => setF({ ...f, nombre: e.target.value })} error={errores.nombre} /></Campo>
          <Campo etiqueta="Región (opcional)" error={errores.region}><Entrada value={f.region} maxLength={80} onChange={(e) => setF({ ...f, region: e.target.value })} /></Campo>
          <Campo etiqueta="Descripción (opcional)" error={errores.descripcion}><AreaTexto value={f.descripcion} maxLength={1000} onChange={(e) => setF({ ...f, descripcion: e.target.value })} /></Campo>
          <div className="flex justify-end gap-2"><Boton type="button" variante="secundario" onClick={() => setEditando(null)}>Cancelar</Boton><Boton type="submit" cargando={guardando}>Guardar</Boton></div>
        </form>
      </Modal>
    </>
  )
}
