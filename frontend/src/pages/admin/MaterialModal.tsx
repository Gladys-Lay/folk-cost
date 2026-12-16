import { useEffect, useState, type FormEvent } from "react"
import { api, ApiError, mensajeDe } from "../../lib/api"
import type { Material } from "../../lib/tipos"
import { limpiar, reglas, type Errores } from "../../lib/validar"
import { Alerta, Boton, Campo, Entrada, Modal, Selector } from "../../components/ui"
import { TONOS } from "../../lib/tonos"

export const CATEGORIAS = ["Tela", "Decoración", "Pedrería", "Bordado", "Accesorio"]
const UNIDADES = ["metro", "unidad", "par", "docena", "carrete", "bolsa"]

/** Crear o editar un material. Al editar, «¿Cuánto queda?» registra un ajuste en el kardex (queda el historial del cambio). */
export default function MaterialModal({ material, abierto, alCerrar, alGuardar }: { material: Material | null; abierto: boolean; alCerrar: () => void; alGuardar: (m: Material) => void }) {
  const vacio = { nombre: "", categoria: "Tela", unidad: "metro", precio_unitario: "", stock: "0", stock_minimo: "0", activo: true, colores: TONOS.map((t) => t.id) as string[] }
  const [f, setF] = useState(vacio)
  const [errores, setErrores] = useState<Errores>({})
  const [guardando, setGuardando] = useState(false)
  const [queda, setQueda] = useState("")
  const [afectados, setAfectados] = useState<string[] | null>(null)
  const [motivoStock, setMotivoStock] = useState("")

  useEffect(() => {
    setErrores({})
    setQueda(material ? String(Number(material.stock)) : "")
    setAfectados(null)
    setMotivoStock("")
    setF(material ? { nombre: material.nombre, categoria: material.categoria, unidad: material.unidad, precio_unitario: String(material.precio_unitario), stock: String(material.stock), stock_minimo: String(material.stock_minimo), activo: material.activo, colores: material.colores ?? TONOS.map((t) => t.id) } : vacio)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [material, abierto])

  const cambioStock = Boolean(material) && queda !== "" && Number(queda) !== Number(material?.stock)

  const guardar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      nombre: f.nombre.trim().length < 2 ? "Escribe el nombre del material." : "",
      precio_unitario: reglas.numero(f.precio_unitario, "precio", { mayorQue: 0 }),
      stock: material ? "" : reglas.numero(f.stock, "stock inicial", { min: 0 }),
      stock_minimo: reglas.numero(f.stock_minimo, "stock mínimo", { min: 0 }),
      queda: material ? reglas.numero(queda, "cantidad que queda", { min: 0 }) : "",
    })
    setErrores(errs)
    if (Object.keys(errs).length) return

    const { stock, ...resto } = f
    const cuerpo = { ...resto, colores: f.categoria === "Tela" ? (f.colores.length === TONOS.length ? null : f.colores) : null, precio_unitario: Number(f.precio_unitario), stock_minimo: Number(f.stock_minimo), ...(material ? {} : { stock: Number(stock) }) }
    setGuardando(true)
    try {
      // «¿Cuánto queda?» viaja en la misma petición: el servidor guarda el material y el ajuste del kardex juntos
      const m = await api<Material>(material ? `/admin/materiales/${material.id}` : "/admin/materiales", {
        method: material ? "PUT" : "POST",
        body: material && cambioStock ? { ...cuerpo, stock_contado: Number(queda), motivo_ajuste: motivoStock.trim() || null } : cuerpo,
      })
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
        {f.categoria === "Tela" && (
          <fieldset>
            <legend className="text-sm font-medium text-gray-700">Tonos en que consigues esta tela</legend>
            <p className="text-xs text-gray-500">El cliente solo puede elegir estos al escoger telas y colores; los demás le salen con candado.</p>
            <div className="mt-2 flex flex-wrap gap-2">
              {TONOS.map((t) => {
                const marcado = f.colores.includes(t.id)
                return (
                  <label key={t.id} className={`flex cursor-pointer items-center gap-1.5 rounded-full py-1 pl-1 pr-3 text-xs font-medium ring-1 ${marcado ? "bg-marca-50 text-noche-900 ring-marca-400" : "bg-white text-gray-500 ring-gray-200"}`}>
                    <input type="checkbox" className="sr-only" checked={marcado} onChange={() => setF({ ...f, colores: marcado ? f.colores.filter((x) => x !== t.id) : [...f.colores, t.id] })} />
                    <span className="h-5 w-5 rounded-full ring-1 ring-gray-300" style={{ background: t.hex }} />{t.nombre}
                  </label>
                )
              })}
            </div>
            {f.colores.length === 0 && <p className="mt-1 text-xs text-amber-700">Sin tonos: la tela se ofrece en su único diseño (ej. aguayo multicolor).</p>}
          </fieldset>
        )}
        <div className="rounded-xl border border-gray-200 p-4">
          <p className="text-sm font-semibold text-noche-900">Estado y existencias</p>
          <div className="mt-3 grid grid-cols-2 gap-3">
            <Campo etiqueta="Estado" ayuda={f.activo ? "Se puede usar en trajes y personalización" : "No aparece para trajes nuevos ni para el cliente"}>
              <Selector value={f.activo ? "1" : "0"} onChange={(e) => {
                const activo = e.target.value === "1"
                setF({ ...f, activo })
                // Al deshabilitar, se consulta qué trajes visibles usan este material en su receta
                if (!activo && material && afectados === null) {
                  api<{ trajes_afectados: string[] }>(`/admin/materiales/${material.id}`).then((r) => setAfectados(r.trajes_afectados)).catch(() => setAfectados([]))
                }
              }}>
                <option value="1">Habilitado</option>
                <option value="0">Deshabilitado</option>
              </Selector>
            </Campo>
            {material && (
              <Campo etiqueta={`¿Cuánto queda? (${f.unidad})`} error={errores.queda || errores.stock_contado}
                ayuda={Number(queda) <= Number(f.stock_minimo) && queda !== "" ? "Está en el mínimo o debajo: stock bajo" : `Mínimo: ${f.stock_minimo || 0} ${f.unidad}`}>
                <Entrada type="number" step="0.01" min="0" value={queda} onChange={(e) => setQueda(e.target.value)} error={errores.queda} />
              </Campo>
            )}
          </div>
          {!f.activo && material?.activo && afectados && afectados.length > 0 && (
            <div className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">
              <p><b>Se usa en {afectados.length} traje(s) del catálogo:</b> {afectados.join(", ")}.</p>
              <p className="mt-1">Mientras esté deshabilitado, esos trajes <b>no se podrán cotizar</b>. Cambia este material en su receta o vuelve a habilitarlo.</p>
            </div>
          )}
          {cambioStock && (
            <div className="mt-3 space-y-2">
              <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                Pasará de <strong>{Number(material!.stock)}</strong> a <strong>{Number(queda)} {f.unidad}</strong>. Se guarda como ajuste en el historial del material.
              </p>
              <Campo etiqueta="Motivo del cambio (opcional)"><Entrada maxLength={255} value={motivoStock} placeholder="Ej. Conteo de fin de mes" onChange={(e) => setMotivoStock(e.target.value)} /></Campo>
            </div>
          )}
        </div>
        <div className="flex justify-end gap-2 pt-2">
          <Boton type="button" variante="secundario" onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" cargando={guardando}>Guardar</Boton>
        </div>
      </form>
    </Modal>
  )
}
