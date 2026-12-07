import { useState, type FormEvent } from "react"
import { Link, useNavigate, useParams } from "react-router-dom"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { bs, fechaHora, num } from "../../lib/formato"
import type { Material } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { limpiar, reglas, type Errores } from "../../lib/validar"
import { Alerta, Boton, Campo, Cargando, Encabezado, Entrada, ErrorCarga, Insignia, Modal, Selector, Tabla, Tarjeta, td, th, useAvisar, Vacio } from "../../components/ui"
import { Indicador } from "../../components/charts"
import MaterialModal from "./MaterialModal"

interface Movimiento { id: number; tipo: "entrada" | "salida" | "ajuste"; cantidad: number; stock_resultante: number; motivo: string | null; created_at: string; usuario?: { name: string } | null; pedido?: { id: number; codigo: string } | null }
interface Datos { material: Material; vestimentas: { id: number; nombre: string }[]; movimientos: Movimiento[] }

export default function MaterialDetalle() {
  const { id } = useParams()
  const navegar = useNavigate()
  const avisar = useAvisar()
  const { datos, cargando, error, recargar } = useCarga(() => api<Datos>(`/admin/materiales/${id}`), [id])
  const [editar, setEditar] = useState(false)
  const [mov, setMov] = useState<{ abierto: boolean; tipo: string; cantidad: string; motivo: string }>({ abierto: false, tipo: "entrada", cantidad: "", motivo: "" })
  const [errores, setErrores] = useState<Errores>({})
  const [guardando, setGuardando] = useState(false)

  if (cargando) return <Cargando />
  if (error || !datos) return <ErrorCarga mensaje={error} reintentar={recargar} />
  const { material: m, vestimentas, movimientos } = datos

  const registrar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      cantidad: reglas.numero(mov.cantidad, "cantidad", mov.tipo === "ajuste" ? { min: 0 } : { mayorQue: 0 }) || (mov.tipo === "salida" && Number(mov.cantidad) > m.stock ? `Solo hay ${num(m.stock)} ${m.unidad}.` : ""),
      motivo: mov.motivo.trim().length < 3 ? "Describe el motivo (ej. compra a proveedor, merma, conteo)." : "",
    })
    setErrores(errs)
    if (Object.keys(errs).length) return
    setGuardando(true)
    try {
      await api(`/admin/materiales/${m.id}/movimientos`, { method: "POST", body: { tipo: mov.tipo, cantidad: Number(mov.cantidad), motivo: mov.motivo } })
      avisar("Movimiento registrado.")
      setMov({ abierto: false, tipo: "entrada", cantidad: "", motivo: "" })
      recargar()
    } catch (err) {
      setErrores(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })
    } finally {
      setGuardando(false)
    }
  }

  const eliminar = async () => {
    if (!confirm(`¿Eliminar "${m.nombre}"?`)) return
    try {
      await api(`/admin/materiales/${m.id}`, { method: "DELETE" })
      avisar("Material eliminado.")
      navegar("/admin/materiales")
    } catch (e) {
      avisar(mensajeDe(e), "error")
    }
  }

  return (
    <>
      <Encabezado
        titulo={m.nombre}
        descripcion={`${m.categoria} · ${bs(m.precio_unitario)} por ${m.unidad}`}
        volver={{ to: "/admin/materiales", texto: "Materiales" }}
        acciones={<>
          <Boton onClick={() => { setMov({ abierto: true, tipo: "entrada", cantidad: "", motivo: "" }); setErrores({}) }}>Registrar movimiento</Boton>
          <Boton variante="secundario" onClick={() => setEditar(true)}>Editar</Boton>
          <Boton variante="fantasma" onClick={eliminar}>Eliminar</Boton>
        </>}
      />
      <div className="grid gap-4 sm:grid-cols-3">
        <Indicador titulo="Stock actual" valor={`${num(m.stock)} ${m.unidad}`} alerta={m.stock_bajo} detalle={m.stock_bajo ? "Por debajo del mínimo: conviene reponer" : "Nivel adecuado"} />
        <Indicador titulo="Stock mínimo" valor={`${num(m.stock_minimo)} ${m.unidad}`} />
        <Indicador titulo="Valor en inventario" valor={bs(m.stock * m.precio_unitario)} />
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        <Tarjeta titulo="Kardex (movimientos)" sinPadding className="lg:col-span-2">
          {!movimientos.length ? <Vacio titulo="Sin movimientos" /> : (
            <Tabla>
              <thead><tr><th className={th}>Fecha</th><th className={th}>Tipo</th><th className={`${th} text-right`}>Cantidad</th><th className={`${th} text-right`}>Saldo</th><th className={th}>Motivo</th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {movimientos.map((x) => (
                  <tr key={x.id}>
                    <td className={td}>{fechaHora(x.created_at)}<p className="text-xs text-gray-400">{x.usuario?.name ?? "Sistema"}</p></td>
                    <td className={td}><Insignia tono={x.tipo === "entrada" ? "verde" : x.tipo === "salida" ? "ambar" : "gris"}>{x.tipo}</Insignia></td>
                    <td className={`${td} text-right tabular-nums`}>{x.tipo === "entrada" ? "+" : x.tipo === "salida" ? "−" : "±"}{num(x.cantidad)}</td>
                    <td className={`${td} text-right tabular-nums`}>{num(x.stock_resultante)}</td>
                    <td className={`${td} whitespace-normal`}>{x.pedido ? <Link to={`/admin/pedidos/${x.pedido.id}`} className="text-marca-600">{x.motivo}</Link> : x.motivo}</td>
                  </tr>
                ))}
              </tbody>
            </Tabla>
          )}
        </Tarjeta>
        <Tarjeta titulo="Se usa en">
          {!vestimentas.length ? <p className="text-sm text-gray-500">Ninguna vestimenta usa este material.</p> : (
            <ul className="space-y-2 text-sm">{vestimentas.map((v) => <li key={v.id}><Link to={`/admin/vestimentas/${v.id}`} className="text-marca-600 hover:text-marca-700">{v.nombre}</Link></li>)}</ul>
          )}
        </Tarjeta>
      </div>

      <Modal abierto={mov.abierto} titulo="Registrar movimiento de inventario" alCerrar={() => setMov({ ...mov, abierto: false })}>
        <form onSubmit={registrar} className="space-y-4" noValidate>
          {errores.general && <Alerta>{errores.general}</Alerta>}
          <div className="grid grid-cols-2 gap-3">
            <Campo etiqueta="Tipo">
              <Selector value={mov.tipo} onChange={(e) => setMov({ ...mov, tipo: e.target.value })}>
                <option value="entrada">Entrada (compra)</option>
                <option value="salida">Salida (merma, uso)</option>
                <option value="ajuste">Ajuste (conteo físico)</option>
              </Selector>
            </Campo>
            <Campo etiqueta={mov.tipo === "ajuste" ? `Stock contado (${m.unidad})` : `Cantidad (${m.unidad})`} error={errores.cantidad}>
              <Entrada type="number" step="0.01" min="0" value={mov.cantidad} onChange={(e) => setMov({ ...mov, cantidad: e.target.value })} error={errores.cantidad} />
            </Campo>
          </div>
          <Campo etiqueta="Motivo" error={errores.motivo}>
            <Entrada value={mov.motivo} maxLength={255} onChange={(e) => setMov({ ...mov, motivo: e.target.value })} error={errores.motivo} placeholder="Ej. Compra a proveedor, factura 123" />
          </Campo>
          <p className="text-sm text-gray-500">Stock actual: {num(m.stock)} {m.unidad}</p>
          <div className="flex justify-end gap-2"><Boton type="button" variante="secundario" onClick={() => setMov({ ...mov, abierto: false })}>Cancelar</Boton><Boton type="submit" cargando={guardando}>Registrar</Boton></div>
        </form>
      </Modal>
      <MaterialModal abierto={editar} material={m} alCerrar={() => setEditar(false)} alGuardar={() => { avisar("Material actualizado."); setEditar(false); recargar() }} />
    </>
  )
}
