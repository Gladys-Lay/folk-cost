import { useState, type FormEvent } from "react"
import { Link, useSearchParams } from "react-router-dom"
import { api, mensajeDe } from "../../lib/api"
import { fecha, nombreSalida } from "../../lib/formato"
import type { Paginado, Prenda, Vestimenta } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Alerta, Boton, Campo, Cargando, Encabezado, Entrada, ErrorCarga, Insignia, Modal, Paginacion, Selector, Tabla, Tarjeta, td, th, useAvisar, Vacio } from "../../components/ui"

type Respuesta = Paginado<Prenda> & { resumen: Record<string, number> }

const ESTADO_PRENDA: Record<Prenda["estado"], { texto: string; tono: "verde" | "azul" | "ambar" | "gris" | "rojo" }> = {
  disponible: { texto: "Disponible", tono: "verde" },
  reservada: { texto: "Reservada", tono: "azul" },
  alquilada: { texto: "Alquilada", tono: "ambar" },
  mantenimiento: { texto: "Mantenimiento", tono: "gris" },
  baja: { texto: "De baja", tono: "rojo" },
}

/* Inventario de trajes físicos para alquiler: cada prenda con su talla, salidas y en qué alquiler está. */
export default function Prendas() {
  const [params, setParams] = useSearchParams()
  const avisar = useAvisar()
  const { datos, cargando, error, recargar } = useCarga(() => api<Respuesta>(`/admin/prendas?${params}`), [params.toString()])
  const { datos: modelos } = useCarga(() => api<Vestimenta[]>("/admin/vestimentas"))

  const [abierto, setAbierto] = useState(false)
  const [nueva, setNueva] = useState<{ vestimenta_id: string; salidas: string; tallas: Record<string, string> }>({ vestimenta_id: "", salidas: "0", tallas: {} })
  const [errorNueva, setErrorNueva] = useState("")
  const [guardando, setGuardando] = useState(false)

  const filtro = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    if (valor) n.set(clave, valor)
    else n.delete(clave)
    if (clave !== "page") n.delete("page")
    setParams(n, { replace: true })
  }

  const agregar = async (e: FormEvent) => {
    e.preventDefault()
    const tallas = Object.fromEntries(Object.entries(nueva.tallas).map(([t, n]) => [t, Number(n) || 0]))
    if (!nueva.vestimenta_id) return setErrorNueva("Elige el traje.")
    if (!Object.values(tallas).some((n) => n > 0)) return setErrorNueva("Indica cuántas prendas agregar en al menos una talla.")
    setGuardando(true)
    try {
      const r = await api<{ message: string }>("/admin/prendas", { method: "POST", body: { vestimenta_id: Number(nueva.vestimenta_id), salidas: Number(nueva.salidas), tallas } })
      avisar(r.message)
      setAbierto(false)
      setNueva({ vestimenta_id: "", salidas: "0", tallas: {} })
      recargar()
    } catch (err) {
      setErrorNueva(mensajeDe(err))
    } finally {
      setGuardando(false)
    }
  }

  const cambiarEstado = async (p: Prenda, estado: string) => {
    try {
      const r = await api<{ message: string }>(`/admin/prendas/${p.id}`, { method: "PATCH", body: { estado } })
      avisar(r.message)
      recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
    }
  }

  // Editar una prenda: talla, salidas, estado y notas (no se puede si está en un alquiler)
  const [edit, setEdit] = useState<{ prenda: Prenda; talla: string; salidas: string; estado: string; notas: string } | null>(null)
  const [errorEdit, setErrorEdit] = useState("")
  const guardarEdicion = async (e: FormEvent) => {
    e.preventDefault()
    if (!edit) return
    if (!/^\d{1,2}$/.test(edit.salidas)) return setErrorEdit("Las salidas deben ser un número entero entre 0 y 50.")
    setGuardando(true)
    try {
      const r = await api<{ message: string }>(`/admin/prendas/${edit.prenda.id}`, { method: "PATCH", body: { talla: edit.talla, salidas: Number(edit.salidas), estado: edit.estado, notas: edit.notas.trim() || null } })
      avisar(r.message)
      setEdit(null)
      recargar()
    } catch (err) {
      setErrorEdit(mensajeDe(err))
    } finally {
      setGuardando(false)
    }
  }

  const r = datos?.resumen ?? {}
  // Las tallas dependen de la categoría del traje: adultos S–XL, niños 4–14
  const modelo = modelos?.find((m) => String(m.id) === nueva.vestimenta_id)
  const tallasModelo = modelo?.tallas ?? (modelo?.tipo === "Niño" ? ["4", "6", "8", "10", "12", "14"] : ["S", "M", "L", "XL"])

  return (
    <>
      <Encabezado titulo="Prendas para alquiler" descripcion="Cada traje físico del taller: su talla, cuántas salidas tiene y en qué alquiler está." acciones={<Boton onClick={() => { setAbierto(true); setErrorNueva("") }}>Agregar prendas</Boton>} />

      <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
        {(Object.keys(ESTADO_PRENDA) as Prenda["estado"][]).map((e) => (
          <button key={e} onClick={() => filtro("estado", params.get("estado") === e ? "" : e)}
            className={`rounded-xl border bg-white p-3 text-left transition ${params.get("estado") === e ? "border-marca-500 ring-1 ring-marca-500" : "border-gray-200 hover:border-marca-300"}`}>
            <p className="text-xs text-gray-500">{ESTADO_PRENDA[e].texto}</p>
            <p className="text-2xl font-semibold text-noche-900">{r[e] ?? 0}</p>
          </button>
        ))}
      </div>

      <Tarjeta sinPadding>
        <div className="grid gap-3 border-b border-gray-100 p-4 sm:grid-cols-4">
          <Selector aria-label="Modelo" value={params.get("vestimenta_id") ?? ""} onChange={(e) => filtro("vestimenta_id", e.target.value)}>
            <option value="">Todos los modelos</option>
            {modelos?.map((m) => <option key={m.id} value={m.id}>{m.nombre} ({m.tipo === "Unisex" ? "Ambos" : m.tipo})</option>)}
          </Selector>
          <Selector aria-label="Salida" value={params.get("salida") ?? ""} onChange={(e) => filtro("salida", e.target.value)}>
            <option value="">Todas las salidas</option>
            <option value="1">Próxima: 1ra (estreno)</option>
            <option value="2">Próxima: 2da</option>
            <option value="3">Próxima: 3ra o más</option>
          </Selector>
          <Selector aria-label="Talla" value={params.get("talla") ?? ""} onChange={(e) => filtro("talla", e.target.value)}>
            <option value="">Todas las tallas</option>
            <optgroup label="Adultos">{["S", "M", "L", "XL"].map((t) => <option key={t} value={t}>Talla {t}</option>)}</optgroup>
            <optgroup label="Niños">{["4", "6", "8", "10", "12", "14"].map((t) => <option key={t} value={t}>Talla {t}</option>)}</optgroup>
          </Selector>
          <Selector aria-label="Estado" value={params.get("estado") ?? ""} onChange={(e) => filtro("estado", e.target.value)}>
            <option value="">Todos los estados</option>
            {Object.entries(ESTADO_PRENDA).map(([k, v]) => <option key={k} value={k}>{v.texto}</option>)}
          </Selector>
        </div>
        {cargando ? <Cargando /> : error ? <div className="p-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.data.length ? (
          <Vacio titulo="No hay prendas con esos filtros" />
        ) : (
          <>
            <Tabla>
              <thead><tr><th className={th}>Código</th><th className={th}>Traje</th><th className={th}>Talla</th><th className={th}>Salidas</th><th className={th}>Estado</th><th className={th}>Pedido actual</th><th className={th} /></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {datos.data.map((p) => {
                  const actual = p.pedidos?.[0]
                  return (
                    <tr key={p.id} className="hover:bg-gray-50">
                      <td className={`${td} font-mono font-medium`}>{p.codigo}</td>
                      <td className={td}>{p.vestimenta?.nombre}</td>
                      <td className={td}>{p.talla}</td>
                      <td className={td}>{p.salidas} <span className="text-xs text-gray-500">· próxima: {nombreSalida(p.salidas + 1)}</span></td>
                      <td className={td}><Insignia tono={ESTADO_PRENDA[p.estado].tono}>{ESTADO_PRENDA[p.estado].texto}</Insignia></td>
                      <td className={td}>{actual ? <Link to={`/admin/pedidos/${actual.id}`} className="text-marca-600 hover:text-marca-700">{actual.evento ?? actual.codigo}</Link> : <span className="text-gray-400">—</span>}
                        {actual?.fecha_devolucion && <span className="block text-xs text-gray-500">devuelve {fecha(actual.fecha_devolucion)}</span>}</td>
                      <td className={`${td} text-right`}>
                        <span className="inline-flex flex-wrap justify-end gap-x-3 gap-y-1">
                          {p.estado === "disponible" && <button className="text-xs font-medium text-gray-600 hover:text-noche-900" onClick={() => cambiarEstado(p, "mantenimiento")}>A mantenimiento</button>}
                          {p.estado === "mantenimiento" && <><button className="text-xs font-medium text-emerald-700" onClick={() => cambiarEstado(p, "disponible")}>Disponible</button><button className="text-xs font-medium text-red-600" onClick={() => cambiarEstado(p, "baja")}>Dar de baja</button></>}
                          {p.estado === "baja" && <button className="text-xs font-medium text-emerald-700" onClick={() => cambiarEstado(p, "disponible")}>Reactivar</button>}
                          {!["reservada", "alquilada"].includes(p.estado)
                            ? <button className="text-xs font-semibold text-marca-600 hover:text-marca-700" onClick={() => { setErrorEdit(""); setEdit({ prenda: p, talla: p.talla, salidas: String(p.salidas), estado: p.estado, notas: p.notas ?? "" }) }}>Editar</button>
                            : <span className="text-xs text-gray-400">En alquiler</span>}
                        </span>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </Tabla>
            <Paginacion pagina={datos.current_page} ultima={datos.last_page} total={datos.total} desde={datos.from} hasta={datos.to} alCambiar={(p) => filtro("page", String(p))} />
          </>
        )}
      </Tarjeta>

      <Modal abierto={Boolean(edit)} titulo={edit ? `Editar prenda ${edit.prenda.codigo}` : ""} alCerrar={() => setEdit(null)}>
        {edit && (
          <form onSubmit={guardarEdicion} className="space-y-4" noValidate>
            {errorEdit && <Alerta>{errorEdit}</Alerta>}
            <p className="text-sm text-gray-600">{edit.prenda.vestimenta?.nombre}</p>
            <div className="grid gap-4 sm:grid-cols-3">
              <Campo etiqueta="Talla">
                <Selector value={edit.talla} onChange={(e) => setEdit({ ...edit, talla: e.target.value })}>
                  {(edit.prenda.vestimenta?.tipo === "Niño" ? ["4", "6", "8", "10", "12", "14"] : ["S", "M", "L", "XL"]).map((t) => <option key={t} value={t}>{t}</option>)}
                </Selector>
              </Campo>
              <Campo etiqueta="Salidas" ayuda={`Próxima: ${nombreSalida((Number(edit.salidas) || 0) + 1)}`}>
                <Entrada inputMode="numeric" value={edit.salidas} onChange={(e) => setEdit({ ...edit, salidas: e.target.value.replace(/\D/g, "").slice(0, 2) })} />
              </Campo>
              <Campo etiqueta="Estado">
                <Selector value={edit.estado} onChange={(e) => setEdit({ ...edit, estado: e.target.value })}>
                  <option value="disponible">Disponible</option><option value="mantenimiento">Mantenimiento</option><option value="baja">De baja</option>
                </Selector>
              </Campo>
            </div>
            <Campo etiqueta="Notas (opcional)" ayuda="Ej.: le falta un botón, lavado pendiente…">
              <Entrada maxLength={255} value={edit.notas} onChange={(e) => setEdit({ ...edit, notas: e.target.value })} />
            </Campo>
            <div className="flex justify-end gap-2">
              <Boton type="button" variante="secundario" onClick={() => setEdit(null)}>Cancelar</Boton>
              <Boton type="submit" cargando={guardando}>Guardar</Boton>
            </div>
          </form>
        )}
      </Modal>

      <Modal abierto={abierto} titulo="Agregar prendas para alquiler" alCerrar={() => setAbierto(false)}>
        <form onSubmit={agregar} className="space-y-4" noValidate>
          {errorNueva && <Alerta>{errorNueva}</Alerta>}
          <Campo etiqueta="Traje">
            <Selector value={nueva.vestimenta_id} onChange={(e) => setNueva({ ...nueva, vestimenta_id: e.target.value, tallas: {} })}>
              <option value="">Elige...</option>
              {modelos?.map((m) => <option key={m.id} value={m.id}>{m.nombre} ({m.tipo === "Unisex" ? "Ambos" : m.tipo})</option>)}
            </Selector>
          </Campo>
          <div>
            <span className="mb-1.5 block text-sm font-medium text-gray-700">Cantidad por talla</span>
            <div className={`grid gap-2 ${tallasModelo.length > 4 ? "grid-cols-6" : "grid-cols-4"}`}>
              {tallasModelo.map((t) => (
                <label key={t} className="text-center text-sm text-gray-600">{t}
                  <Entrada inputMode="numeric" className="mt-1 text-center" placeholder="0" value={nueva.tallas[t] ?? ""}
                    onChange={(e) => setNueva({ ...nueva, tallas: { ...nueva.tallas, [t]: e.target.value.replace(/\D/g, "").slice(0, 3) } })} />
                </label>
              ))}
            </div>
          </div>
          <Campo etiqueta="¿Cuántas veces ya salieron?" ayuda="0 = nuevas (su próximo alquiler es de estreno)">
            <Selector value={nueva.salidas} onChange={(e) => setNueva({ ...nueva, salidas: e.target.value })}>
              <option value="0">0 — nuevas (1ra salida)</option>
              <option value="1">1 — próxima es 2da salida</option>
              <option value="2">2 — próxima es 3ra salida</option>
              <option value="3">3 o más</option>
            </Selector>
          </Campo>
          <div className="flex justify-end gap-2">
            <Boton type="button" variante="secundario" onClick={() => setAbierto(false)}>Cancelar</Boton>
            <Boton type="submit" cargando={guardando}>Agregar</Boton>
          </div>
        </form>
      </Modal>
    </>
  )
}
