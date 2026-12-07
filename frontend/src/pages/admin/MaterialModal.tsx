import { useEffect, useState, type FormEvent } from "react"
import { api, ApiError, mensajeDe } from "../../lib/api"
import type { Material } from "../../lib/tipos"
import { limpiar, reglas, type Errores } from "../../lib/validar"
import { Alerta, Boton, Campo, Entrada, Modal, Selector } from "../../components/ui"

export const CATEGORIAS = ["Tela", "Decoración", "Pedrería", "Bordado", "Accesorio"]
const UNIDADES = ["metro", "unidad", "par", "docena", "carrete", "bolsa"]

/** Crear o editar un material. El stock solo se pone al crear; después se mueve con el kardex. */
export default function MaterialModal({ material, abierto, alCerrar, alGuardar }: { material: Material | null; abierto: boolean; alCerrar: () => void; alGuardar: (m: Material) => void }) {
  const vacio = { nombre: "", categoria: "Tela", unidad: "metro", precio_unitario: "", stock: "0", stock_minimo: "0", activo: true }
  const [f, setF] = useState(vacio)
  const [errores, setErrores] = useState<Errores>({})
  const [guardando, setGuardando] = useState(false)

  useEffect(() => {
    setErrores({})
    setF(material ? { nombre: material.nombre, categoria: material.categoria, unidad: material.unidad, precio_unitario: String(material.precio_unitario), stock: String(material.stock), stock_minimo: String(material.stock_minimo), activo: material.activo } : vacio)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [material, abierto])

  const guardar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      nombre: f.nombre.trim().length < 2 ? "Escribe el nombre del material." : "",
      precio_unitario: reglas.numero(f.precio_unitario, "precio", { mayorQue: 0 }),
      stock: material ? "" : reglas.numero(f.stock, "stock inicial", { min: 0 }),
      stock_minimo: reglas.numero(f.stock_minimo, "stock mínimo", { min: 0 }),
    })
    setErrores(errs)
    if (Object.keys(errs).length) return

    const { stock, ...resto } = f
    const cuerpo = { ...resto, precio_unitario: Number(f.precio_unitario), stock_minimo: Number(f.stock_minimo), ...(material ? {} : { stock: Number(stock) }) }
    setGuardando(true)
    try {
      const m = await api<Material>(material ? `/admin/materiales/${material.id}` : "/admin/materiales", { method: material ? "PUT" : "POST", body: cuerpo })
      alGuardar(m)
    } catch (err) {
      setErrores(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })
    } finally {
      setGuardando(false)
    }
  }

  return (
    <Modal abierto={abierto} titulo={material ? "Editar material" : "Nuevo material"} alCerrar={alCerrar}>
      <form onSubmit={guardar} className="space-y-4" noValidate>
        {errores.general && <Alerta>{errores.general}</Alerta>}
        <Campo etiqueta="Nombre" error={errores.nombre}><Entrada value={f.nombre} maxLength={120} onChange={(e) => setF({ ...f, nombre: e.target.value })} error={errores.nombre} /></Campo>
        <div className="grid grid-cols-2 gap-3">
          <Campo etiqueta="Categoría" error={errores.categoria}><Selector value={f.categoria} onChange={(e) => setF({ ...f, categoria: e.target.value })}>{CATEGORIAS.map((c) => <option key={c}>{c}</option>)}</Selector></Campo>
          <Campo etiqueta="Unidad" error={errores.unidad}><Selector value={f.unidad} onChange={(e) => setF({ ...f, unidad: e.target.value })}>{UNIDADES.map((u) => <option key={u}>{u}</option>)}</Selector></Campo>
          <Campo etiqueta="Precio por unidad (Bs)" error={errores.precio_unitario}><Entrada type="number" step="0.01" min="0" value={f.precio_unitario} onChange={(e) => setF({ ...f, precio_unitario: e.target.value })} error={errores.precio_unitario} /></Campo>
          <Campo etiqueta="Stock mínimo" error={errores.stock_minimo} ayuda="Debajo de esto se avisa"><Entrada type="number" step="0.01" min="0" value={f.stock_minimo} onChange={(e) => setF({ ...f, stock_minimo: e.target.value })} error={errores.stock_minimo} /></Campo>
          {!material && <Campo etiqueta="Stock inicial" error={errores.stock}><Entrada type="number" step="0.01" min="0" value={f.stock} onChange={(e) => setF({ ...f, stock: e.target.value })} error={errores.stock} /></Campo>}
        </div>
        {material && <p className="text-xs text-gray-500">El stock se cambia desde el detalle del material, registrando una entrada, salida o ajuste.</p>}
        <label className="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" checked={f.activo} onChange={(e) => setF({ ...f, activo: e.target.checked })} className="rounded border-gray-300" /> Activo (disponible para vestimentas y personalización)</label>
        <div className="flex justify-end gap-2 pt-2">
          <Boton type="button" variante="secundario" onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando}>Guardar</Boton>
        </div>
      </form>
    </Modal>
  )
}
