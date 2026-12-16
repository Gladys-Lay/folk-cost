import { useState } from "react"
import { Link, useSearchParams } from "react-router-dom"
import { api, mensajeDe } from "../../lib/api"
import { bs, num } from "../../lib/formato"
import type { Material } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Encabezado, Entrada, ErrorCarga, Insignia, Modal, Selector, Tabla, Tarjeta, td, th, useAvisar, Vacio } from "../../components/ui"
import MaterialModal, { CATEGORIAS } from "./MaterialModal"

export default function Materiales() {
  const [params, setParams] = useSearchParams()
  const avisar = useAvisar()
  const { datos, cargando, error, recargar } = useCarga(() => api<Material[]>(`/admin/materiales?${params}`), [params.toString()])
  const [modal, setModal] = useState<{ abierto: boolean; material: Material | null }>({ abierto: false, material: null })
  // Cambiar el stock rápido: entrada (compra), salida (uso o pérdida) o ajuste a la cantidad contada
  const [stock, setStock] = useState<{ material: Material; tipo: string; cantidad: string; motivo: string } | null>(null)
  const [errorStock, setErrorStock] = useState("")
  const [guardandoStock, setGuardandoStock] = useState(false)
  const guardarStock = async () => {
    if (!stock) return
    const n = Number(stock.cantidad.replace(",", "."))
    if (!stock.cantidad || Number.isNaN(n) || n < 0 || (stock.tipo !== "ajuste" && n === 0)) return setErrorStock("Escribe una cantidad válida.")
    if (stock.tipo === "salida" && n > stock.material.stock) return setErrorStock(`Solo hay ${num(stock.material.stock)} ${stock.material.unidad}.`)
    if (stock.motivo.trim().length < 3) return setErrorStock("Escribe el motivo (ej.: compra en la Huyustus).")
    setGuardandoStock(true)
    try {
      await api(`/admin/materiales/${stock.material.id}/movimientos`, { method: "POST", body: { tipo: stock.tipo, cantidad: n, motivo: stock.motivo.trim() } })
      avisar("Stock actualizado.")
      setStock(null)
      recargar()
    } catch (e) {
      setErrorStock(mensajeDe(e))
    } finally {
      setGuardandoStock(false)
    }
  }

  const filtro = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    if (valor) n.set(clave, valor)
    else n.delete(clave)
    setParams(n, { replace: true })
  }

  return (
    <>
      <Encabezado titulo="Materiales e inventario" descripcion="Precios y stock de telas, decoración, pedrería y accesorios." acciones={<Boton onClick={() => setModal({ abierto: true, material: null })}>Nuevo material</Boton>} />
      <Tarjeta sinPadding>
        <div className="grid gap-3 border-b border-gray-100 p-4 sm:grid-cols-4">
          <Entrada placeholder="Buscar material..." defaultValue={params.get("q") ?? ""} onChange={(e) => filtro("q", e.target.value)} aria-label="Buscar" />
          <Selector value={params.get("categoria") ?? ""} onChange={(e) => filtro("categoria", e.target.value)} aria-label="Categoría">
            <option value="">Todas las categorías</option>
            {CATEGORIAS.map((c) => <option key={c}>{c}</option>)}
          </Selector>
          <label className="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" checked={params.get("stock_bajo") === "1"} onChange={(e) => filtro("stock_bajo", e.target.checked ? "1" : "")} className="rounded border-gray-300" />
            Solo stock bajo
          </label>
        </div>
        {cargando ? <Cargando /> : error ? <div className="px-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.length ? <Vacio titulo="No hay materiales con esos filtros" /> : (
          <Tabla>
            <thead><tr><th className={th}>Material</th><th className={th}>Categoría</th><th className={`${th} text-right`}>Precio</th><th className={`${th} text-right`}>Stock</th><th className={`${th} text-right`}>Mínimo</th><th className={th}>Estado</th><th className={th}></th></tr></thead>
            <tbody className="divide-y divide-gray-100">
              {datos.map((m) => (
                <tr key={m.id} className="hover:bg-gray-50">
                  <td className={td}><Link to={`/admin/materiales/${m.id}`} className="font-medium text-marca-600 hover:text-marca-700">{m.nombre}</Link><p className="text-xs text-gray-400">Usado en {m.vestimentas_count} vestimenta(s)</p></td>
                  <td className={td}>{m.categoria}</td>
                  <td className={`${td} text-right tabular-nums`}>{bs(m.precio_unitario)} <span className="text-xs text-gray-400">/{m.unidad}</span></td>
                  <td className={`${td} text-right tabular-nums ${m.stock_bajo ? "font-semibold text-red-600" : ""}`}>{num(m.stock)} {m.unidad}</td>
                  <td className={`${td} text-right tabular-nums text-gray-500`}>{num(m.stock_minimo)}</td>
                  <td className={td}>{!m.activo ? <Insignia>Deshabilitado</Insignia> : m.stock_bajo ? <Insignia tono="rojo">Stock bajo</Insignia> : <Insignia tono="verde">OK</Insignia>}</td>
                  <td className={`${td} text-right`}>
                    <span className="inline-flex gap-3">
                      <button className="text-sm font-semibold text-marca-600 hover:text-marca-700" onClick={() => { setErrorStock(""); setStock({ material: m, tipo: "entrada", cantidad: "", motivo: "" }) }}>Stock ±</button>
                      <button className="text-sm text-gray-500 hover:text-gray-900" onClick={() => setModal({ abierto: true, material: m })}>Editar</button>
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </Tabla>
        )}
      </Tarjeta>
      <Modal abierto={Boolean(stock)} titulo={stock ? `Stock de ${stock.material.nombre}` : ""} alCerrar={() => setStock(null)} pie={<>
        <Boton variante="secundario" onClick={() => setStock(null)}>Cancelar</Boton>
        <Boton cargando={guardandoStock} onClick={guardarStock}>Guardar</Boton>
      </>}>
        {stock && (
          <div className="space-y-4">
            <p className="rounded-lg bg-gray-50 px-3 py-2 text-sm">Stock actual: <strong>{num(stock.material.stock)} {stock.material.unidad}</strong></p>
            <div className="grid grid-cols-3 gap-2" role="radiogroup">
              {[["entrada", "+ Entrada", "Compra"], ["salida", "− Salida", "Uso o pérdida"], ["ajuste", "= Ajuste", "Cantidad contada"]].map(([v, t, d]) => (
                <button key={v} type="button" role="radio" aria-checked={stock.tipo === v} onClick={() => setStock({ ...stock, tipo: v })}
                  className={`rounded-xl border p-2 text-left text-sm ${stock.tipo === v ? "border-marca-500 bg-marca-50 ring-1 ring-marca-500" : "border-gray-200"}`}>
                  <span className="block font-semibold">{t}</span><span className="text-xs text-gray-500">{d}</span>
                </button>
              ))}
            </div>
            <Campo etiqueta={stock.tipo === "ajuste" ? `Cantidad real en el taller (${stock.material.unidad})` : `Cantidad (${stock.material.unidad})`}>
              <Entrada inputMode="decimal" value={stock.cantidad} onChange={(e) => setStock({ ...stock, cantidad: e.target.value.replace(/[^0-9.,]/g, "") })} />
            </Campo>
            {stock.cantidad && !Number.isNaN(Number(stock.cantidad.replace(",", "."))) && (
              <p className="text-sm text-gray-600">Quedará en: <strong>{num(stock.tipo === "entrada" ? stock.material.stock + Number(stock.cantidad.replace(",", ".")) : stock.tipo === "salida" ? stock.material.stock - Number(stock.cantidad.replace(",", ".")) : Number(stock.cantidad.replace(",", ".")))} {stock.material.unidad}</strong></p>
            )}
            <Campo etiqueta="Motivo"><AreaTexto rows={2} maxLength={255} value={stock.motivo} onChange={(e) => setStock({ ...stock, motivo: e.target.value })} placeholder="Compra, inventario físico, material dañado…" /></Campo>
            {errorStock && <Alerta>{errorStock}</Alerta>}
            <p className="text-xs text-gray-500">Cada cambio queda en el historial (kardex) del material.</p>
          </div>
        )}
      </Modal>
      <MaterialModal
        abierto={modal.abierto}
        material={modal.material}
        alCerrar={() => setModal({ abierto: false, material: null })}
        alGuardar={() => { avisar(modal.material ? "Material actualizado." : "Material creado."); setModal({ abierto: false, material: null }); recargar() }}
      />
    </>
  )
}
