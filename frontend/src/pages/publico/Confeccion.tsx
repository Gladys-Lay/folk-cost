import { useEffect, useMemo, useState, type FormEvent } from "react"
import { Link, useLocation, useNavigate, useSearchParams } from "react-router-dom"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { useAuth } from "../../lib/auth"
import { bs, fecha, hoyISO, sumarDias } from "../../lib/formato"
import { enlaceWhatsapp, useNegocio } from "../../lib/negocio"
import type { CalculoConfeccion, Cotizacion, Reglas, Vestimenta } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { limpiar, type Errores } from "../../lib/validar"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Entrada, FotoVestimenta, Selector, useAvisar } from "../../components/ui"
import CampoEvento, { cuerpoEvento, SIN_EVENTO, type EventoElegido } from "../../components/pedido/CampoEvento"
import DisenaTraje, { armarPiezas, type ComponenteReceta, type Tono } from "../../components/confeccion/DisenaTraje"

interface Detalle { vestimenta: Vestimenta; componentes: ComponenteReceta[]; reglas: Reglas; tonos: Tono[] }

const CATEGORIAS: [string, string][] = [["Niño", "Niño / infantil"], ["Mujer", "Mujer"], ["Hombre", "Varón"], ["Unisex", "Ambos"]]

const PASOS = [
  ["Solicitas", "Eliges el traje, las tallas y los materiales. Ves un precio estimado al instante."],
  ["Revisamos", "El taller revisa el cálculo (materiales y mano de obra) y puede ajustarlo."],
  ["Te cotizamos", "Recibes la cotización por correo y en tu panel, con su fecha de validez."],
  ["Confeccionamos", "Pagas el adelanto por QR, el taller lo acepta y sigues la confección paso a paso."],
]

/* Confección por cantidad: fraternidades, bloques y grupos que necesitan trajes nuevos. */
export default function Confeccion() {
  const { usuario } = useAuth()
  const { negocio: n } = useNegocio()
  const [params] = useSearchParams()
  const navegar = useNavigate()
  const ubicacion = useLocation()
  const avisar = useAvisar()

  const { datos: trajes } = useCarga(() => api<Vestimenta[]>("/catalogo/vestimentas?todos=1"))
  const [vestimentaId, setVestimentaId] = useState(params.get("vestimenta") ?? "")
  // Paso 1: danza · Paso 2: categoría (solo las que existen para esa danza) · Paso 3 (si hay varios): el traje
  const [danzaSel, setDanzaSel] = useState("")
  const [tipoSel, setTipoSel] = useState("")
  useEffect(() => {
    const t = trajes?.find((x) => String(x.id) === vestimentaId)
    if (t && !danzaSel) { setDanzaSel(String(t.danza_id)); setTipoSel(t.tipo) }
  }, [trajes, vestimentaId, danzaSel])
  const danzasDisponibles = [...new Map((trajes ?? []).filter((t) => t.danza).map((t) => [t.danza_id, t.danza!.nombre])).entries()].sort((a, b) => a[1].localeCompare(b[1]))
  const deLaDanza = (trajes ?? []).filter((t) => String(t.danza_id) === danzaSel)
  const tiposDisponibles = CATEGORIAS.filter(([valor]) => deLaDanza.some((t) => t.tipo === valor))
  const trajesDelTipo = deLaDanza.filter((t) => t.tipo === tipoSel)
  const elegirDanza = (id: string) => { setDanzaSel(id); setTipoSel(""); setVestimentaId("") }
  const elegirTipo = (tipo: string) => {
    setTipoSel(tipo)
    const opciones = deLaDanza.filter((t) => t.tipo === tipo)
    setVestimentaId(opciones.length === 1 ? String(opciones[0].id) : "")
  }
  const [detalle, setDetalle] = useState<Detalle | null>(null)
  const [tallas, setTallas] = useState<Record<string, string>>({})
  const [elecciones, setElecciones] = useState<Record<number, number>>({})
  const [colores, setColores] = useState<Record<string, string>>({})
  const [form, setForm] = useState({ nombre_grupo: "", fecha_requerida: "", notas_cliente: "" })
  const [evento, setEvento] = useState<EventoElegido>(SIN_EVENTO)
  const [calculo, setCalculo] = useState<CalculoConfeccion | null>(null)
  const [errores, setErrores] = useState<Errores>({})
  const [enviando, setEnviando] = useState(false)

  useEffect(() => {
    setDetalle(null); setTallas({}); setElecciones({}); setColores({}); setCalculo(null)
    if (vestimentaId) api<Detalle>(`/catalogo/vestimentas/${vestimentaId}`).then(setDetalle).catch(() => setDetalle(null))
  }, [vestimentaId])

  // Piezas del traje con la tela elegida; si un tono ya no viene en la tela nueva, se pasa al primero disponible
  const piezas = useMemo(() => armarPiezas(detalle?.componentes ?? [], elecciones), [detalle, elecciones])
  useEffect(() => {
    setColores((antes) => {
      const ahora: Record<string, string> = {}
      for (const p of piezas) if (p.filaTela && p.coloresDisponibles.length) ahora[p.nombre] = p.coloresDisponibles.includes(antes[p.nombre]) ? antes[p.nombre] : p.coloresDisponibles[0]
      return JSON.stringify(ahora) === JSON.stringify(antes) ? antes : ahora
    })
  }, [piezas])

  const cantidad = Object.values(tallas).reduce((s, x) => s + (Number(x) || 0), 0)
  useEffect(() => {
    if (!vestimentaId || cantidad < 1) { setCalculo(null); return }
    const t = setTimeout(() => {
      api<CalculoConfeccion>("/catalogo/cotizar-confeccion", { method: "POST", body: { vestimenta_id: Number(vestimentaId), cantidad, elecciones } })
        .then(setCalculo).catch(() => setCalculo(null))
    }, 250)
    return () => clearTimeout(t)
  }, [vestimentaId, cantidad, elecciones])

  const v = detalle?.vestimenta
  const minima = v ? sumarDias(hoyISO(), v.dias_confeccion) : sumarDias(hoyISO(), 1)
  const grande = cantidad >= n.grupo_grande_desde

  const enviar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      vestimenta_id: vestimentaId ? "" : "Elige el traje que quieres confeccionar.",
      tallas: cantidad < 1 ? "Indica cuántas prendas necesitas en cada talla." : "",
      fecha_requerida: !form.fecha_requerida ? "Indica para qué fecha necesitas los trajes."
        : form.fecha_requerida < minima ? `La confección toma ${v?.dias_confeccion} días: la fecha más cercana es el ${fecha(minima)}.` : "",
    })
    setErrores(errs)
    if (Object.keys(errs).length) return
    if (!usuario) return navegar("/login", { state: { desde: ubicacion.pathname + ubicacion.search } })
    setEnviando(true)
    try {
      const r = await api<{ message: string; cotizacion: Cotizacion }>("/mis-pedidos/cotizaciones", {
        method: "POST",
        body: {
          vestimenta_id: Number(vestimentaId), elecciones, colores,
          tallas: Object.fromEntries(Object.entries(tallas).map(([t, x]) => [t, Number(x) || 0]).filter(([, x]) => Number(x) > 0)),
          nombre_grupo: form.nombre_grupo.trim() || null, ...cuerpoEvento(evento),
          fecha_requerida: form.fecha_requerida, notas_cliente: form.notas_cliente.trim() || null,
        },
      })
      avisar(r.message)
      navegar(`/mis-pedidos/cotizaciones/${r.cotizacion.id}`)
    } catch (err) {
      if (err instanceof ApiError) setErrores({ ...err.errores, general: Object.keys(err.errores).length ? "" : err.message })
      else setErrores({ general: mensajeDe(err) })
    } finally {
      setEnviando(false)
    }
  }

  return (
    <>
      <section className="seccion-oscura relative overflow-hidden bg-noche-900">
        <div className="puntos absolute inset-0 opacity-50" aria-hidden="true" />
        <div className="relative mx-auto max-w-7xl px-4 py-10 sm:px-6">
          <p className="text-sm font-semibold uppercase tracking-[0.18em] text-marca-400">Confección por cantidad</p>
          <h1 className="mt-2 max-w-3xl text-4xl font-bold text-white sm:text-5xl">Trajes nuevos para tu fraternidad, bloque o colegio</h1>
          <p className="mt-4 max-w-2xl text-noche-300">
            Desde {n.grupo_grande_desde} prendas tienes precio de grupo grande. Para menos se suma un {Math.round(n.recargo_grupo_pequeno * 100)} % porque confeccionar pocas prendas no es rentable.
          </p>
        </div>
      </section>

      <form onSubmit={enviar} className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3" noValidate>
        <div className="space-y-6 lg:col-span-2">
          <div className="rounded-2xl border border-gray-200 bg-white p-6">
            <h2 className="font-serif text-xl font-bold text-noche-900">1. Traje y grupo</h2>
            <div className="mt-4 grid gap-4 sm:grid-cols-2">
              <Campo etiqueta="Danza" error={!danzaSel ? errores.vestimenta_id : undefined} className="sm:col-span-2">
                <Selector value={danzaSel} onChange={(e) => elegirDanza(e.target.value)} error={!danzaSel ? errores.vestimenta_id : undefined}>
                  <option value="">Elige la danza...</option>
                  {danzasDisponibles.map(([id, nombre]) => <option key={id} value={id}>{nombre}</option>)}
                </Selector>
              </Campo>
              {danzaSel && (
                <div className="sm:col-span-2">
                  <p className="mb-1.5 text-sm font-medium text-gray-700">¿Para quién es el traje?</p>
                  <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Categoría del traje">
                    {tiposDisponibles.map(([valor, texto]) => (
                      <button key={valor} type="button" role="radio" aria-checked={tipoSel === valor} onClick={() => elegirTipo(valor)}
                        className={`rounded-full px-5 py-2 text-sm font-semibold transition ${tipoSel === valor ? "bg-noche-900 text-marca-400" : "bg-white text-gray-700 ring-1 ring-inset ring-gray-300 hover:ring-marca-400"}`}>
                        {texto}
                      </button>
                    ))}
                  </div>
                  {!tipoSel && errores.vestimenta_id && <p className="mt-1 text-xs text-red-600">Elige si es de niño, mujer o varón.</p>}
                </div>
              )}
              {tipoSel && trajesDelTipo.length > 1 && (
                <Campo etiqueta="Modelo" error={errores.vestimenta_id} className="sm:col-span-2">
                  <Selector value={vestimentaId} onChange={(e) => setVestimentaId(e.target.value)} error={errores.vestimenta_id}>
                    <option value="">Elige el modelo...</option>
                    {trajesDelTipo.map((t) => <option key={t.id} value={t.id}>{t.nombre}</option>)}
                  </Selector>
                </Campo>
              )}
              <Campo etiqueta="Fraternidad, bloque o grupo (opcional)"><Entrada maxLength={120} value={form.nombre_grupo} onChange={(e) => setForm({ ...form, nombre_grupo: e.target.value })} placeholder="Ej.: Fraternidad Morenada Central" /></Campo>
              <CampoEvento valor={evento} alCambiar={setEvento} className="sm:col-span-2" />
            </div>
            {v && (
              <div className="mt-4 flex items-center gap-4 rounded-xl bg-gray-50 p-3">
                <FotoVestimenta url={v.imagen_url} nombre={v.nombre} danza={v.danza?.nombre} tipo={v.tipo} className="h-20 w-16 shrink-0 rounded-lg" />
                <p className="text-sm text-gray-600"><strong className="block text-noche-900">{v.nombre}</strong>{v.descripcion} <span className="block text-xs text-gray-500">Confección: {v.dias_confeccion} días · complejidad {v.complejidad}</span></p>
              </div>
            )}
          </div>

          {!vestimentaId ? null : !detalle ? <Cargando /> : (
            <>
              <div className="rounded-2xl border border-gray-200 bg-white p-6">
                <h2 className="font-serif text-xl font-bold text-noche-900">2. Elige telas y colores</h2>
                <p className="mb-4 text-sm text-gray-500">Elige una pieza y cambia su <strong>tela</strong> y su <strong>tono</strong>. Los tonos con candado no vienen en esa tela.</p>
                <DisenaTraje traje={{ nombre: detalle.vestimenta.nombre, danza: detalle.vestimenta.danza?.nombre, tipo: detalle.vestimenta.tipo, fotos: [detalle.vestimenta.imagen_url, ...(detalle.vestimenta.fotos ?? []).map((f) => f.url)].filter(Boolean) as string[] }}
                  piezas={piezas} tonos={detalle.tonos ?? []} elecciones={elecciones}
                  alElegirTela={(fila, material) => setElecciones({ ...elecciones, [fila]: material })}
                  colores={colores} alElegirColor={(pieza, tono) => setColores({ ...colores, [pieza]: tono })} />
              </div>

              <div className="rounded-2xl border border-gray-200 bg-white p-6">
                <h2 className="font-serif text-xl font-bold text-noche-900">3. Prendas por talla</h2>
                <div className={`mt-4 grid gap-2 ${detalle.reglas.tallas.length > 4 ? "grid-cols-3 sm:grid-cols-6" : "grid-cols-4"}`}>
                  {detalle.reglas.tallas.map((t) => (
                    <label key={t} className="block text-center">
                      <span className="text-sm font-medium text-gray-700">{detalle.reglas.tallas.length > 4 ? `Talla ${t}` : t}</span>
                      <Entrada inputMode="numeric" aria-label={`Prendas talla ${t}`} className="mt-1 text-center" placeholder="0" value={tallas[t] ?? ""}
                        onChange={(e) => setTallas({ ...tallas, [t]: e.target.value.replace(/\D/g, "").slice(0, 3) })} />
                    </label>
                  ))}
                </div>
                {errores.tallas && <p className="mt-2 text-xs text-red-600">{errores.tallas}</p>}
                {cantidad > 0 && (
                  <p className={`mt-4 rounded-lg px-3 py-2 text-sm ${grande ? "bg-emerald-50 text-emerald-800" : "bg-amber-50 text-amber-800"}`}>
                    {grande ? `${cantidad} prendas: grupo grande, sin recargo.` : `${cantidad} prendas: grupo pequeño. Se suma un ${Math.round(n.recargo_grupo_pequeno * 100)} % (con ${n.grupo_grande_desde} o más no hay recargo).`}
                  </p>
                )}
              </div>

              <div className="rounded-2xl border border-gray-200 bg-white p-6">
                <h2 className="font-serif text-xl font-bold text-noche-900">4. Fecha y detalles</h2>
                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                  <Campo etiqueta="¿Para cuándo los necesitas?" error={errores.fecha_requerida} ayuda={`Lo más pronto: ${fecha(minima)}`}>
                    <Entrada type="date" min={minima} value={form.fecha_requerida} onChange={(e) => setForm({ ...form, fecha_requerida: e.target.value })} error={errores.fecha_requerida} />
                  </Campo>
                  <Campo etiqueta="Colores, bordados o detalles (opcional)" className="sm:col-span-2">
                    <AreaTexto maxLength={1500} value={form.notas_cliente} onChange={(e) => setForm({ ...form, notas_cliente: e.target.value })} placeholder="Colores de la fraternidad, logotipo bordado, medidas especiales..." />
                  </Campo>
                </div>
              </div>
            </>
          )}
        </div>

        <div className="space-y-6">
        {!usuario && (
          <div className="rounded-2xl border border-marca-200 bg-marca-50 p-5">
            <p className="font-semibold text-noche-900">Mira precios sin crear una cuenta</p>
            <p className="mt-1 text-sm text-gray-600">Para enviar la solicitud al taller necesitas ingresar: así te avisamos por correo cuando tu cotización esté lista.</p>
            <div className="mt-3 flex gap-2">
              <Link to="/login" state={{ desde: ubicacion.pathname + ubicacion.search }} className="rounded-lg bg-noche-900 px-4 py-2 text-sm font-semibold text-white hover:bg-noche-800">Iniciar sesión</Link>
              <Link to="/registro" className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-noche-900 hover:border-marca-400">Crear cuenta</Link>
            </div>
          </div>
        )}
        <aside className="h-fit rounded-2xl border border-marca-200 bg-white p-6">
          <h2 className="font-serif text-xl font-bold text-noche-900">Precio estimado</h2>
          {piezas.length > 0 && (
            <dl className="mt-3 space-y-1.5 border-b border-gray-100 pb-3 text-sm [&_dd]:tabular-nums">
              <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">Materiales por traje, pieza por pieza</p>
              {piezas.map((p) => (
                <div key={p.nombre} className="flex justify-between gap-3">
                  <dt className="text-gray-600">{p.nombre}{p.tela && colores[p.nombre] && <span className="block text-xs text-gray-400">{p.tela.nombre} · {detalle?.tonos.find((t) => t.id === colores[p.nombre])?.nombre}</span>}</dt>
                  <dd>{bs(p.subtotal)}</dd>
                </div>
              ))}
            </dl>
          )}
          {!calculo ? <p className="mt-3 text-sm text-gray-500">Elige el traje y las tallas para ver el cálculo.</p> : (
            <dl className="mt-3 space-y-2 text-sm [&_dd]:tabular-nums">
              <div className="flex justify-between"><dt className="text-gray-600">Materiales</dt><dd>{bs(calculo.costo_materiales)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Mano de obra{calculo.factor_complejidad ? ` (+${Math.round(calculo.factor_complejidad * 100)} %)` : ""}</dt><dd>{bs(calculo.costo_mano_obra)}</dd></div>
              <div className="flex justify-between"><dt className="text-gray-600">Utilidad del taller ({Math.round(calculo.porcentaje_utilidad * 100)} %)</dt><dd>{bs(calculo.utilidad)}</dd></div>
              {calculo.recargo_grupo > 0 && <div className="flex justify-between text-amber-800"><dt>Recargo grupo pequeño ({Math.round(calculo.porcentaje_recargo_grupo * 100)} %)</dt><dd>{bs(calculo.recargo_grupo)}</dd></div>}
              <div className="flex justify-between border-t border-gray-100 pt-2 font-medium"><dt>Por prenda</dt><dd>{bs(calculo.precio_unitario)}</dd></div>
              <div className="flex justify-between text-gray-600"><dt>× {calculo.cantidad} prendas</dt><dd /></div>
              <div className="flex justify-between border-t border-gray-100 pt-2 text-lg font-semibold text-noche-900"><dt>Total estimado</dt><dd>{bs(calculo.monto_total)}</dd></div>
            </dl>
          )}
          <p className="mt-4 text-xs text-gray-500">Es un estimado: el taller confirma el precio final en la cotización. No se cobra nada hasta que la aceptes.</p>
          {errores.general && <div className="mt-3"><Alerta>{errores.general}</Alerta></div>}
          {usuario?.rol === "admin" ? <div className="mt-4"><Alerta tipo="info">Estás con la cuenta del taller. Las solicitudes se envían con una cuenta de cliente.</Alerta></div> : (
            <Boton type="submit" className="mt-4 w-full py-3" cargando={enviando}>{usuario ? "Enviar solicitud de cotización" : "Ingresar para enviar la solicitud"}</Boton>
          )}
        </aside>

        {/* Cómo funciona */}
        <div className="rounded-2xl border border-gray-200 bg-white p-6">
          <h2 className="font-serif text-lg font-bold text-noche-900">¿Cómo funciona?</h2>
          <ol className="mt-4 space-y-4">
            {PASOS.map(([t, d], i) => (
              <li key={t} className="flex gap-3">
                <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-marca-500 text-xs font-bold text-noche-900">{i + 1}</span>
                <div><p className="text-sm font-semibold text-noche-900">{t}</p><p className="text-xs text-gray-600">{d}</p></div>
              </li>
            ))}
          </ol>
        </div>

        {/* Ayuda */}
        <div className="rounded-2xl bg-marca-50 p-6">
          <p className="font-semibold text-noche-900">¿Tienes dudas sobre tu confección?</p>
          <p className="mt-1 text-sm text-gray-600">Escríbenos y te ayudamos a elegir telas, bordados y tallas.</p>
          <a href={enlaceWhatsapp(n.whatsapp, "Hola, tengo una consulta sobre confección de trajes.")} target="_blank" rel="noreferrer"
            className="mt-3 inline-flex items-center gap-2 rounded-lg bg-[#1f7a4d] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#186640]">
            WhatsApp {n.whatsapp.replace(/^591/, "")}
          </a>
        </div>
        </div>
      </form>
    </>
  )
}
