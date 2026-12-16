import { useEffect, useMemo, useState, type FormEvent } from "react"
import { useNavigate, useParams } from "react-router-dom"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { bs, hoyISO, soloEnteros } from "../../lib/formato"
import type { Danza, Material, Vestimenta } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { limpiar, reglas, type Errores } from "../../lib/validar"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Encabezado, Entrada, ErrorCarga, FotoVestimenta, Modal, Selector, Tarjeta, useAvisar } from "../../components/ui"

interface Fila { material_id: string; componente: string; cantidad: string; personalizable: boolean; tipo: string }
const FACTOR = { baja: 0, media: 0.1, alta: 0.25 }
const FILA_VACIA: Fila = { material_id: "", componente: "", cantidad: "", personalizable: false, tipo: "Tela" }

/* Receta: qué tipo de material se puede usar en cada componente del traje */
const TIPOS_PRENDA = ["Tela", "Decoración", "Bordado", "Pedrería"]
const COMPONENTES = ["Chaqueta", "Pantalón", "Pollera", "Blusa", "Manta", "Camisa", "Chaleco", "Capa", "Faldón", "Falda", "Pechera", "Hombreras", "Faja", "Poncho", "Bordado",
  "Botas", "Abarcas", "Sombrero", "Montera", "Máscara", "Matraca", "Rueca", "Honda"]
const sinAcentos = (t: string) => t.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim()
/** Accesorios cuyo nombre corresponde al componente (Botas → «Botas de caporal…», Máscara → «Máscara de diablada…»). */
const accesoriosDe = (componente: string, materiales: Material[]) => {
  const raiz = sinAcentos(componente).slice(0, 4)
  return raiz.length < 4 ? [] : materiales.filter((m) => m.categoria === "Accesorio" && sinAcentos(m.nombre).startsWith(raiz))
}

export default function VestimentaForm() {
  const { id } = useParams()
  const editando = Boolean(id)
  const navegar = useNavigate()
  const avisar = useAvisar()

  const { datos: danzas } = useCarga(() => api<Danza[]>("/admin/danzas"))
  const { datos: materiales } = useCarga(() => api<Material[]>("/admin/materiales"))
  const [recargos, setRecargos] = useState<Record<string, string>>({})
  const { datos: actual, cargando, error } = useCarga(
    () => (id ? api<Vestimenta & { receta: (Fila & { material_id: number; cantidad: number })[] }>(`/admin/vestimentas/${id}`) : Promise.resolve(null)),
    [id]
  )

  const [f, setF] = useState({ danza_id: "", nombre: "", tipo: "Mujer", descripcion: "", complejidad: "media", costo_mano_obra: "", dias_confeccion: "10", precio_salida_1: "", precio_salida_2: "", precio_salida_3: "", oferta: "0", oferta_hasta: "", activo: true, destacado: false })
  const [receta, setReceta] = useState<Fila[]>([{ ...FILA_VACIA }])
  const [foto, setFoto] = useState<File | null>(null)
  const [quitarFoto, setQuitarFoto] = useState(false)
  const [errores, setErrores] = useState<Errores>({})
  const [guardando, setGuardando] = useState(false)
  const [borrar, setBorrar] = useState(false)

  useEffect(() => {
    if (!actual) return
    setF({
      danza_id: String(actual.danza_id), nombre: actual.nombre, tipo: actual.tipo, descripcion: actual.descripcion ?? "",
      complejidad: actual.complejidad, costo_mano_obra: String(actual.costo_mano_obra), dias_confeccion: String(actual.dias_confeccion), precio_salida_1: String(actual.precio_salida_1), precio_salida_2: String(actual.precio_salida_2), precio_salida_3: String(actual.precio_salida_3), activo: actual.activo, destacado: Boolean(actual.destacado),
      oferta: String(actual.oferta ?? 0), oferta_hasta: actual.oferta_hasta ?? "",
    })
    setRecargos(Object.fromEntries(Object.entries(actual.recargo_tallas ?? {}).map(([t, n]) => [t, String(n)])))
    setReceta(actual.receta.map((r) => ({ material_id: String(r.material_id), componente: r.componente, cantidad: String(Math.ceil(Number(r.cantidad))), personalizable: r.personalizable, tipo: "" })))
  }, [actual])

  const porId = useMemo(() => new Map((materiales ?? []).map((m) => [String(m.id), m])), [materiales])
  const costoMateriales = receta.reduce((s, r) => s + (porId.get(r.material_id)?.precio_unitario ?? 0) * (Number(r.cantidad) || 0), 0)
  const manoObra = Number(f.costo_mano_obra) || 0
  const precio = (costoMateriales + manoObra) * (1 + FACTOR[f.complejidad as keyof typeof FACTOR])
  const vistaPrevia = useMemo(() => (foto ? URL.createObjectURL(foto) : null), [foto])

  if (cargando) return <Cargando />
  if (error) return <ErrorCarga mensaje={error} />

  const fila = (i: number, cambios: Partial<Fila>) => setReceta(receta.map((r, j) => (j === i ? { ...r, ...cambios } : r)))
  const lista = materiales ?? []
  // Tipo de material de la fila: el que eligió el admin, o el del material ya guardado
  const tipoDe = (r: Fila) => r.tipo || porId.get(r.material_id)?.categoria || "Tela"
  const esAccesorio = (r: Fila) => accesoriosDe(r.componente, lista).length > 0
  /** Materiales que se ofrecen en la fila: si el componente es un accesorio (Botas), solo los de ese accesorio; si no, los del tipo elegido. */
  const opcionesDe = (r: Fila) => {
    const propios = esAccesorio(r) ? accesoriosDe(r.componente, lista) : lista.filter((m) => m.categoria === tipoDe(r))
    const actualM = porId.get(r.material_id)
    return actualM && !propios.includes(actualM) ? [...propios, actualM] : propios
  }

  const guardar = async (e: FormEvent) => {
    e.preventDefault()
    const errs: Errores = limpiar({
      danza_id: reglas.requerido(f.danza_id, "danza"),
      nombre: f.nombre.trim().length < 3 ? "El nombre debe tener al menos 3 caracteres." : "",
      costo_mano_obra: reglas.numero(f.costo_mano_obra, "costo de mano de obra", { min: 0 }),
      dias_confeccion: reglas.numero(f.dias_confeccion, "días de confección", { min: 1 }),
      tipo: ["Mujer", "Hombre", "Niño", "Unisex"].includes(f.tipo) ? "" : "Elige una categoría.",
      precio_salida_1: reglas.numero(f.precio_salida_1, "precio de 1ra salida", { mayorQue: 0 }),
      precio_salida_2: reglas.numero(f.precio_salida_2, "precio de 2da salida", { mayorQue: 0 }) || (Number(f.precio_salida_2) > Number(f.precio_salida_1) ? "No puede costar más que la 1ra salida." : ""),
      precio_salida_3: reglas.numero(f.precio_salida_3, "precio de 3ra salida", { mayorQue: 0 }) || (Number(f.precio_salida_3) > Number(f.precio_salida_2) ? "No puede costar más que la 2da salida." : ""),
      receta: receta.length === 0 ? "Agrega al menos un material." : "",
      oferta: !/^\d{1,2}$/.test(f.oferta || "0") || Number(f.oferta) > 90 ? "La oferta debe ser un número entero entre 0 y 90 %." : "",
      oferta_hasta: f.oferta_hasta && f.oferta_hasta < hoyISO() ? "La oferta debe terminar hoy o después." : "",
      recargo_tallas: Object.values(recargos).some((v) => v !== "" && !/^\d{1,4}$/.test(v)) ? "Los recargos son bolivianos enteros (0 a 1000)." : "",
      ...Object.fromEntries((["precio_salida_1", "precio_salida_2", "precio_salida_3"] as const).filter((k) => f[k] && !/^\d+$/.test(f[k])).map((k) => [k, "Escribe bolivianos enteros, sin centavos."])),
      foto: foto && foto.size > 3 * 1024 * 1024 ? "La foto no debe pesar más de 3 MB." : "",
    })
    const usados = new Set<string>()
    receta.forEach((r, i) => {
      if (!r.material_id) errs[`receta.${i}.material_id`] = "Elige un material."
      else if (usados.has(r.material_id)) errs[`receta.${i}.material_id`] = "Material repetido."
      usados.add(r.material_id)
      if (!r.componente.trim()) errs[`receta.${i}.componente`] = "Indica el componente."
      if (!(Number(r.cantidad) >= 1) || !Number.isInteger(Number(r.cantidad))) errs[`receta.${i}.cantidad`] = "Número entero, 1 o más."
    })
    setErrores(errs)
    if (Object.keys(errs).length) return

    const datos = new FormData()
    Object.entries(f).forEach(([k, v]) => datos.append(k, typeof v === "boolean" ? (v ? "1" : "0") : String(v)))
    const tallasCat = f.tipo === "Niño" ? ["4", "6", "8", "10", "12", "14"] : ["S", "M", "L", "XL"]
    datos.append("recargo_tallas", JSON.stringify(Object.fromEntries(tallasCat.filter((t) => Number(recargos[t]) > 0).map((t) => [t, Number(recargos[t])]))))
    datos.append("receta", JSON.stringify(receta.map(({ tipo: _tipo, ...r }) => ({ ...r, material_id: Number(r.material_id), cantidad: Number(r.cantidad) }))))
    if (foto) datos.append("imagen", foto)
    if (quitarFoto) datos.append("quitar_imagen", "1")
    if (editando) datos.append("_method", "PUT")

    setGuardando(true)
    try {
      await api(editando ? `/admin/vestimentas/${id}` : "/admin/vestimentas", { method: "POST", body: datos })
      avisar(editando ? "Vestimenta actualizada." : "Vestimenta creada.")
      navegar("/admin/vestimentas")
    } catch (err) {
      setErrores(err instanceof ApiError ? { ...err.errores, general: err.message } : { general: mensajeDe(err) })
    } finally {
      setGuardando(false)
    }
  }

  const eliminar = async () => {
    try {
      await api(`/admin/vestimentas/${id}`, { method: "DELETE" })
      avisar("Vestimenta eliminada.")
      navegar("/admin/vestimentas")
    } catch (e) {
      setBorrar(false)
      avisar(mensajeDe(e), "error")
    }
  }

  return (
    <>
      <Encabezado
        titulo={editando ? f.nombre || "Editar vestimenta" : "Nueva vestimenta"}
        volver={{ to: "/admin/vestimentas", texto: "Catálogo" }}
        acciones={editando && <Boton variante="secundario" onClick={() => setBorrar(true)}>Eliminar</Boton>}
      />
      <form onSubmit={guardar} className="grid gap-6 lg:grid-cols-3" noValidate>
        <div className="space-y-6 lg:col-span-2">
          {errores.general && <Alerta>{errores.general}</Alerta>}
          <Tarjeta titulo="Datos generales">
            <div className="grid gap-4 sm:grid-cols-2">
              <Campo etiqueta="Nombre" error={errores.nombre} className="sm:col-span-2">
                <Entrada value={f.nombre} maxLength={150} onChange={(e) => setF({ ...f, nombre: e.target.value })} error={errores.nombre} />
              </Campo>
              <Campo etiqueta="Danza" error={errores.danza_id}>
                <Selector value={f.danza_id} onChange={(e) => setF({ ...f, danza_id: e.target.value })} error={errores.danza_id}>
                  <option value="">Elige una danza</option>
                  {danzas?.map((d) => <option key={d.id} value={d.id}>{d.nombre}</option>)}
                </Selector>
              </Campo>
              <Campo etiqueta="Categoría" error={errores.tipo} ayuda={f.tipo === "Niño" ? "Tallas infantiles 4 a 14" : "Tallas S, M, L y XL"}>
                <Selector value={f.tipo} onChange={(e) => setF({ ...f, tipo: e.target.value })} error={errores.tipo}>
                  <option value="Mujer">Mujer</option><option value="Hombre">Hombre</option><option value="Niño">Niño / niña</option><option value="Unisex">Ambos (unisex)</option>
                </Selector>
              </Campo>
              <Campo etiqueta="Descripción" error={errores.descripcion} className="sm:col-span-2">
                <AreaTexto value={f.descripcion} maxLength={2000} onChange={(e) => setF({ ...f, descripcion: e.target.value })} />
              </Campo>
              <div className="grid gap-4 sm:col-span-2 sm:grid-cols-3">
              <Campo etiqueta="Complejidad" ayuda="Recargo: baja 0 %, media 10 %, alta 25 %">
                <Selector value={f.complejidad} onChange={(e) => setF({ ...f, complejidad: e.target.value })}>
                  <option value="baja">Baja</option><option value="media">Media</option><option value="alta">Alta</option>
                </Selector>
              </Campo>
              <Campo etiqueta="Mano de obra (Bs)" error={errores.costo_mano_obra}>
                <Entrada type="number" min={0} step="0.01" value={f.costo_mano_obra} onChange={(e) => setF({ ...f, costo_mano_obra: e.target.value })} error={errores.costo_mano_obra} />
              </Campo>
              <Campo etiqueta="Días de confección" error={errores.dias_confeccion}>
                <Entrada type="number" min={1} max={180} value={f.dias_confeccion} onChange={(e) => setF({ ...f, dias_confeccion: e.target.value })} error={errores.dias_confeccion} />
              </Campo>
              </div>
            </div>
          </Tarjeta>

          <Tarjeta titulo="Precios de alquiler">
            <div className="grid gap-5 xl:grid-cols-5">
              <div className="rounded-xl border border-marca-100 bg-marca-50 p-4 xl:col-span-3">
                  <p className="text-sm font-semibold text-noche-900">Precio de alquiler por prenda y por evento</p>
                  <p className="text-xs text-gray-600">Al escribir la 1ra salida se sugieren la 2da (80 %) y la 3ra o más (60 %). Puedes cambiarlas.</p>
                  <div className="mt-3 grid gap-3 sm:grid-cols-3">
                    <Campo etiqueta="1ra salida (estreno), Bs" error={errores.precio_salida_1}>
                      <Entrada type="number" min={1} step="1" inputMode="numeric" onKeyDown={soloEnteros} value={f.precio_salida_1} error={errores.precio_salida_1}
                        onChange={(e) => {
                          const v = e.target.value
                          const n = Number(v)
                          setF({ ...f, precio_salida_1: v, ...(n > 0 ? { precio_salida_2: String(Math.round(n * 0.8)), precio_salida_3: String(Math.round(n * 0.6)) } : {}) })
                        }} />
                    </Campo>
                    <Campo etiqueta="2da salida, Bs" error={errores.precio_salida_2}>
                      <Entrada type="number" min={1} step="1" inputMode="numeric" onKeyDown={soloEnteros} value={f.precio_salida_2} onChange={(e) => setF({ ...f, precio_salida_2: e.target.value })} error={errores.precio_salida_2} />
                    </Campo>
                    <Campo etiqueta="3ra salida o más, Bs" error={errores.precio_salida_3}>
                      <Entrada type="number" min={1} step="1" inputMode="numeric" onKeyDown={soloEnteros} value={f.precio_salida_3} onChange={(e) => setF({ ...f, precio_salida_3: e.target.value })} error={errores.precio_salida_3} />
                    </Campo>
                  </div>
                  <p className="mt-4 text-sm font-semibold text-noche-900">Recargo por talla (Bs extra por prenda)</p>
                  <p className="text-xs text-gray-600">Las tallas grandes llevan más tela. Deja vacío o 0 si cuesta igual.</p>
                  <div className={`mt-2 grid gap-2 ${f.tipo === "Niño" ? "grid-cols-6" : "grid-cols-4"}`}>
                    {(f.tipo === "Niño" ? ["4", "6", "8", "10", "12", "14"] : ["S", "M", "L", "XL"]).map((t) => (
                      <label key={t} className="block text-center text-xs text-gray-600">Talla {t}
                        <Entrada inputMode="numeric" className="mt-1 text-center" placeholder="0" value={recargos[t] ?? ""} onKeyDown={soloEnteros}
                          onChange={(e) => setRecargos({ ...recargos, [t]: e.target.value.replace(/\D/g, "").slice(0, 4) })} />
                      </label>
                    ))}
                  </div>
                  {errores.recargo_tallas && <p className="mt-1 text-xs text-red-600">{errores.recargo_tallas}</p>}
              </div>
              <div className="grid content-start gap-3 rounded-xl border border-red-100 bg-red-50/50 p-4 sm:grid-cols-3 xl:col-span-2 xl:grid-cols-2">
                  <p className="text-sm font-semibold text-noche-900 sm:col-span-3 xl:col-span-2">Oferta (descuento en el alquiler)</p>
                  <Campo etiqueta="Descuento %" error={errores.oferta} ayuda="0 = sin oferta">
                    <Entrada inputMode="numeric" value={f.oferta} onKeyDown={soloEnteros} onChange={(e) => setF({ ...f, oferta: e.target.value.replace(/\D/g, "").slice(0, 2) })} error={errores.oferta} />
                  </Campo>
                  <Campo etiqueta="Hasta (opcional)" error={errores.oferta_hasta} ayuda="Sin fecha: hasta quitarla">
                    <Entrada type="date" min={hoyISO()} value={f.oferta_hasta} disabled={!Number(f.oferta)} onChange={(e) => setF({ ...f, oferta_hasta: e.target.value })} error={errores.oferta_hasta} />
                  </Campo>
                  <Campo etiqueta="Ejemplo 1ra salida">
                    <p className="py-2 text-sm text-gray-700">{f.precio_salida_1 ? `${bs(Number(f.precio_salida_1))} → ${bs(Math.round(Number(f.precio_salida_1) * (100 - Number(f.oferta || 0)) / 100))}` : "—"}</p>
                  </Campo>
              </div>
            </div>
          </Tarjeta>

          <Tarjeta titulo="Materiales para confeccionar una prenda (receta)" acciones={<Boton type="button" variante="secundario" className="py-1.5" onClick={() => setReceta([...receta, { ...FILA_VACIA }])}>+ Agregar material</Boton>}>
            {errores.receta && <div className="mb-3"><Alerta>{errores.receta}</Alerta></div>}
            <p className="mb-3 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600">Es la "receta" del traje: qué materiales lleva <strong>una</strong> prenda y cuánto de cada uno. Con esto el sistema calcula el <strong>costo de producción</strong> y el precio de las <strong>cotizaciones de confección</strong>, y descuenta el stock cuando se confecciona. "Personalizable" = el cliente puede cambiar ese material por otro de la misma categoría.</p>
            <datalist id="componentes-receta">{COMPONENTES.map((c) => <option key={c} value={c} />)}</datalist>
            <div className="mb-2 hidden grid-cols-12 gap-2 px-3 text-xs font-medium text-gray-500 sm:grid">
              <span className="col-span-3">Componente</span><span className="col-span-3">Tipo de material</span><span className="col-span-6">Material</span>
            </div>
            <div className="space-y-2">
              {receta.map((r, i) => {
                const m = porId.get(r.material_id)
                const accesorio = esAccesorio(r)
                const subtotal = m ? m.precio_unitario * (Number(r.cantidad) || 0) : 0
                return (
                  <div key={i} className="rounded-lg border border-gray-200 p-3">
                    <div className="grid gap-2 sm:grid-cols-12">
                      <div className="sm:col-span-3">
                        <Entrada list="componentes-receta" placeholder="Ej. Chaqueta" maxLength={60} value={r.componente} error={errores[`receta.${i}.componente`]} aria-label="Componente"
                          onChange={(e) => {
                            const componente = e.target.value
                            // Si pasa a ser un accesorio (Botas) y el material no le corresponde, se limpia
                            const propios = accesoriosDe(componente, lista)
                            const sigue = !propios.length || propios.some((x) => String(x.id) === r.material_id)
                            fila(i, { componente, ...(sigue ? {} : { material_id: "" }) })
                          }} />
                      </div>
                      <div className="sm:col-span-3">
                        {accesorio
                          ? <p className="flex h-[42px] items-center rounded-lg bg-gray-50 px-3 text-sm text-gray-600 ring-1 ring-inset ring-gray-200">Accesorio</p>
                          : <Selector value={tipoDe(r)} aria-label="Tipo de material"
                              onChange={(e) => fila(i, { tipo: e.target.value, ...(m && m.categoria !== e.target.value ? { material_id: "" } : {}) })}>
                              {TIPOS_PRENDA.map((t) => <option key={t} value={t}>{t}</option>)}
                            </Selector>}
                      </div>
                      <div className="sm:col-span-6">
                        <Selector value={r.material_id} onChange={(e) => fila(i, { material_id: e.target.value })} error={errores[`receta.${i}.material_id`]} aria-label="Material">
                          <option value="">{accesorio ? `Elige ${r.componente.toLowerCase()}...` : `Elige ${tipoDe(r).toLowerCase()}...`}</option>
                          {opcionesDe(r).map((x) => <option key={x.id} value={x.id} disabled={!x.activo}>{x.nombre}{x.activo ? "" : " (deshabilitado)"}</option>)}
                        </Selector>
                        {errores[`receta.${i}.material_id`] && <p className="mt-1 text-xs text-red-600">{errores[`receta.${i}.material_id`]}</p>}
                      </div>
                    </div>
                    <div className="mt-2 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-gray-100 pt-2 text-sm">
                      <span className="text-gray-500">Precio <strong className="tabular-nums text-noche-900">{m ? bs(m.precio_unitario) : "—"}</strong>{m && <span className="text-xs text-gray-500"> / {m.unidad}</span>}</span>
                      <label className="flex items-center gap-2 text-gray-500">Cantidad
                        <span className="w-20 shrink-0"><Entrada type="number" min={1} step={1} inputMode="numeric" placeholder={m ? m.unidad : "0"} value={r.cantidad} onKeyDown={soloEnteros} className="h-9 py-1"
                          onChange={(e) => fila(i, { cantidad: e.target.value.replace(/[^0-9]/g, "") })} error={errores[`receta.${i}.cantidad`]} aria-label="Cantidad" /></span>
                      </label>
                      <span className="text-gray-500">Subtotal <strong className="tabular-nums text-noche-900">{subtotal ? bs(subtotal) : "—"}</strong></span>
                      <label className="flex items-center gap-2 text-gray-600" title="El cliente puede elegir otro material del mismo tipo">
                        <input type="checkbox" checked={r.personalizable} onChange={(e) => fila(i, { personalizable: e.target.checked })} className="h-4 w-4 rounded border-gray-300" />
                        El cliente puede cambiarlo
                      </label>
                      <button type="button" onClick={() => setReceta(receta.filter((_, j) => j !== i))} className="ml-auto rounded px-2 py-1 text-xs text-gray-500 hover:bg-red-50 hover:text-red-600" aria-label="Quitar material" title="Quitar">✕ Quitar</button>
                    </div>
                    {errores[`receta.${i}.cantidad`] && <p className="mt-1 text-xs text-red-600">{errores[`receta.${i}.cantidad`]}</p>}
                  </div>
                )
              })}
            </div>
            <p className="mt-3 text-right text-sm text-gray-600">Materiales por prenda: <strong className="tabular-nums text-noche-900">{bs(costoMateriales)}</strong></p>
          </Tarjeta>
        </div>

        <div className="space-y-6">
          <Tarjeta titulo="Foto principal">
            <FotoVestimenta url={quitarFoto ? null : vistaPrevia ?? actual?.imagen_url} nombre={f.nombre || "Vestimenta"} className="aspect-[4/5] w-full rounded-lg" />
            <input type="file" accept="image/jpeg,image/png,image/webp" className="mt-3 block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-sm" onChange={(e) => { setFoto(e.target.files?.[0] ?? null); setQuitarFoto(false) }} />
            {(errores.foto || errores.imagen) && <p className="mt-1 text-xs text-red-600">{errores.foto || errores.imagen}</p>}
            <p className="mt-1 text-xs text-gray-500">JPG, PNG o WEBP, máximo 3 MB.</p>
            {editando && actual?.imagen_url && !foto && (
              <label className="mt-2 flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" checked={quitarFoto} onChange={(e) => setQuitarFoto(e.target.checked)} /> Quitar la foto actual</label>
            )}
          </Tarjeta>
          {editando && actual && <Galeria vestimentaId={actual.id} inicial={actual.fotos ?? []} />}
          <Tarjeta titulo="Costo de producción por prenda">
            <dl className="space-y-1.5 text-sm">
              <div className="flex justify-between"><dt className="text-gray-600">Materiales</dt><dd className="tabular-nums">{bs(costoMateriales)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Mano de obra</dt><dd className="tabular-nums">{bs(manoObra)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Complejidad (+{FACTOR[f.complejidad as keyof typeof FACTOR] * 100} %)</dt><dd className="tabular-nums">{bs(precio - costoMateriales - manoObra)}</dd></div>
              <div className="flex justify-between border-t border-gray-100 pt-1.5 font-semibold"><dt>Costo por prenda</dt><dd className="tabular-nums">{bs(precio)}</dd></div>
            </dl>
            <p className="mt-2 text-xs text-gray-500">La cotización al cliente suma la utilidad del taller y, si el grupo es pequeño, el recargo (ver Configuración).</p>
            <label className="mt-4 flex items-center gap-2 text-sm text-gray-700">
              <input type="checkbox" checked={f.activo} onChange={(e) => setF({ ...f, activo: e.target.checked })} className="rounded border-gray-300" />
              Visible en el catálogo
            </label>
            <label className="mt-2 flex items-center gap-2 text-sm text-gray-700">
              <input type="checkbox" checked={f.destacado} onChange={(e) => setF({ ...f, destacado: e.target.checked })} className="rounded border-gray-300" />
              Destacar en la página de inicio
            </label>
            <Boton type="submit" cargando={guardando} className="mt-4 w-full">{editando ? "Guardar cambios" : "Crear vestimenta"}</Boton>
          </Tarjeta>
        </div>
      </form>

      <Modal abierto={borrar} titulo="Eliminar vestimenta" alCerrar={() => setBorrar(false)} pie={<>
        <Boton variante="secundario" onClick={() => setBorrar(false)}>Volver</Boton>
        <Boton variante="peligro" onClick={eliminar}>Eliminar</Boton>
      </>}>
        <p className="text-sm text-gray-600">Si el traje ya tiene pedidos o prendas no se puede eliminar; en ese caso desmarca "Visible en el catálogo".</p>
      </Modal>
    </>
  )
}

/* Galería de fotos adicionales (hasta 6). Se sube y borra al momento, sin esperar a "Guardar". */
function Galeria({ vestimentaId, inicial }: { vestimentaId: number; inicial: { id: number; url: string }[] }) {
  const avisar = useAvisar()
  const [fotos, setFotos] = useState(inicial)
  const [subiendo, setSubiendo] = useState(false)
  const [error, setError] = useState("")

  const subir = async (lista: FileList | null) => {
    if (!lista?.length) return
    const archivos = Array.from(lista)
    if (fotos.length + archivos.length > 6) return setError(`Puedes tener hasta 6 fotos; quedan ${6 - fotos.length} espacios.`)
    if (archivos.some((a) => a.size > 3 * 1024 * 1024)) return setError("Cada foto debe pesar como máximo 3 MB.")
    if (archivos.some((a) => !["image/jpeg", "image/png", "image/webp"].includes(a.type))) return setError("Las fotos deben ser JPG, PNG o WEBP.")
    setError("")
    setSubiendo(true)
    const datos = new FormData()
    archivos.forEach((a) => datos.append("fotos[]", a))
    try {
      const r = await api<{ fotos: { id: number; url: string }[] }>(`/admin/vestimentas/${vestimentaId}/fotos`, { method: "POST", body: datos })
      setFotos(r.fotos)
      avisar("Fotos agregadas a la galería.")
    } catch (e) {
      setError(mensajeDe(e))
    } finally {
      setSubiendo(false)
    }
  }

  const quitar = async (id: number) => {
    try {
      await api(`/admin/vestimentas/${vestimentaId}/fotos/${id}`, { method: "DELETE" })
      setFotos(fotos.filter((x) => x.id !== id))
    } catch (e) {
      setError(mensajeDe(e))
    }
  }

  return (
    <Tarjeta titulo={`Galería (${fotos.length} de 6)`}>
      {fotos.length > 0 && (
        <ul className="mb-3 grid grid-cols-3 gap-2">
          {fotos.map((x) => (
            <li key={x.id} className="group relative">
              <img src={x.url} alt="" className="aspect-square w-full rounded-md object-cover" />
              <button type="button" onClick={() => quitar(x.id)} className="absolute right-1 top-1 rounded bg-black/60 px-1.5 text-xs text-white opacity-0 transition group-hover:opacity-100 focus:opacity-100" aria-label="Quitar foto">✕</button>
            </li>
          ))}
        </ul>
      )}
      {fotos.length < 6 && (
        <label className={`block cursor-pointer rounded-lg border border-dashed border-gray-300 px-3 py-4 text-center text-sm text-gray-600 hover:border-marca-500 ${subiendo ? "opacity-60" : ""}`}>
          {subiendo ? "Subiendo..." : "Agregar fotos (frente, espalda, detalles)"}
          <input type="file" multiple accept="image/jpeg,image/png,image/webp" className="sr-only" disabled={subiendo} onChange={(e) => { subir(e.target.files); e.target.value = "" }} />
        </label>
      )}
      {error && <p className="mt-2 text-xs text-red-600">{error}</p>}
    </Tarjeta>
  )
}
