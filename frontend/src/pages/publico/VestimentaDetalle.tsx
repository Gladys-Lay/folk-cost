import { useEffect, useState, type FormEvent } from "react"
import { Link, useLocation, useNavigate, useParams } from "react-router-dom"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { useAuth } from "../../lib/auth"
import { textosGarantia, useNegocio } from "../../lib/negocio"
import { bs, CATEGORIA, fecha, hoyISO, sumarDias } from "../../lib/formato"
import type { Pedido, Reglas, Salida, Vestimenta } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import CampoEvento, { cuerpoEvento, SIN_EVENTO, type EventoElegido } from "../../components/pedido/CampoEvento"
import { limpiar, type Errores } from "../../lib/validar"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Entrada, ErrorCarga, FotoVestimenta, Insignia, useAvisar } from "../../components/ui"

interface Detalle { vestimenta: Vestimenta; salidas: Salida[]; disponibles: number; reglas: Reglas }

/* Detalle del traje: fotos, características, precio por salida y solicitud de alquiler. */
export default function VestimentaDetalle() {
  const { id } = useParams()
  const { usuario } = useAuth()
  const { negocio: n } = useNegocio()
  const garantia = textosGarantia(n)
  const navegar = useNavigate()
  const ubicacion = useLocation()
  const avisar = useAvisar()

  const { datos, cargando, error, recargar } = useCarga(() => api<Detalle>(`/catalogo/vestimentas/${id}`), [id])
  const [foto, setFoto] = useState<string | null>(null)
  const [salida, setSalida] = useState(1)
  const [tallas, setTallas] = useState<Record<string, string>>({})
  const [form, setForm] = useState({ fecha_entrega: "", fecha_devolucion: "", notas_cliente: "" })
  const [evento, setEvento] = useState<EventoElegido>(SIN_EVENTO)
  const [errores, setErrores] = useState<Errores>({})
  const [enviando, setEnviando] = useState(false)

  useEffect(() => {
    if (!datos) return
    setSalida(datos.salidas.find((s) => s.disponibles > 0)?.salida ?? 1)
    setFoto(null)
  }, [datos])

  if (cargando) return <Cargando />
  if (error || !datos) return <div className="mx-auto max-w-3xl px-4"><ErrorCarga mensaje={error || "No encontramos este traje."} reintentar={recargar} /></div>

  const { vestimenta: v, reglas } = datos
  const elegida = datos.salidas.find((s) => s.salida === salida)
  const cantidad = Object.values(tallas).reduce((s, x) => s + (Number(x) || 0), 0)
  const grande = cantidad >= reglas.grupo_grande_desde
  const precio = elegida?.precio ?? 0
  // Precio por talla: precio de la salida + recargo de la talla, menos la oferta (en bolivianos enteros, igual que el servidor)
  const oferta = v.oferta_vigente ?? 0
  const lista = elegida?.precio_lista ?? precio
  const recargos = reglas.recargo_tallas ?? {}
  const precioTalla = (t: string) => Math.round((lista + (recargos[t] ?? 0)) * (100 - oferta) / 100)
  const total = reglas.tallas.reduce((s, t) => s + precioTalla(t) * (Number(tallas[t]) || 0), 0)
  const sinOferta = reglas.tallas.reduce((s, t) => s + (lista + (recargos[t] ?? 0)) * (Number(tallas[t]) || 0), 0)
  const adelanto = total > 0 ? Math.ceil(Math.round(total * reglas.porcentaje_reserva * 100) / 100) : 0
  const pct = Math.round(reglas.porcentaje_reserva * 100)
  const manana = sumarDias(hoyISO(), 1)
  const devolucionMax = form.fecha_entrega ? sumarDias(form.fecha_entrega, reglas.dias_max_flete) : ""
  const fotos = [v.imagen_url, ...(v.fotos ?? []).map((f) => f.url)].filter(Boolean) as string[]
  const principal = foto ?? fotos[0] ?? null
  const idx = principal ? fotos.indexOf(principal) : 0

  const validar = () => {
    const excede = reglas.tallas.find((t) => (Number(tallas[t]) || 0) > (elegida?.tallas[t] ?? 0))
    const errs = limpiar({
      tallas: cantidad < 1 ? "Indica cuántas prendas necesitas en cada talla." : excede ? `En talla ${excede} solo hay ${elegida?.tallas[excede] ?? 0}.` : "",
      fecha_entrega: !form.fecha_entrega ? "Elige el día que recoges los trajes." : form.fecha_entrega < manana ? "El recojo debe ser desde mañana." : "",
      fecha_devolucion: !form.fecha_devolucion ? "Elige el día que devuelves los trajes."
        : form.fecha_devolucion < form.fecha_entrega || form.fecha_devolucion > devolucionMax ? `Entre el día de recojo y ${reglas.dias_max_flete} días después.` : "",
    })
    setErrores(errs)
    return Object.keys(errs).length === 0
  }

  const cuerpo = () => ({
    vestimenta_id: v.id, salida,
    tallas: Object.fromEntries(reglas.tallas.map((t) => [t, Number(tallas[t]) || 0]).filter(([, n]) => Number(n) > 0)),
    ...cuerpoEvento(evento),
    fecha_entrega: form.fecha_entrega, fecha_devolucion: form.fecha_devolucion, notas_cliente: form.notas_cliente.trim() || null,
  })

  const solicitar = async (e: FormEvent) => {
    e.preventDefault()
    if (!usuario) return navegar("/login", { state: { desde: ubicacion.pathname } })
    if (!validar()) return
    setEnviando(true)
    try {
      const r = await api<{ message: string; pedido: Pedido }>("/mis-pedidos", { method: "POST", body: cuerpo() })
      avisar(r.message)
      navegar(`/mis-pedidos/${r.pedido.id}`)
    } catch (err) {
      if (err instanceof ApiError) setErrores({ ...err.errores, general: Object.keys(err.errores).length ? "" : err.message })
      else setErrores({ general: mensajeDe(err) })
    } finally {
      setEnviando(false)
    }
  }

  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6">
      <Link to={v.tipo === "Niño" ? "/catalogo?tipo=Ni%C3%B1o" : "/catalogo"} className="text-sm text-gray-500 hover:text-gray-800">← Volver al catálogo</Link>

      <div className="mt-4 grid gap-10 lg:grid-cols-5">
        {/* Fotos */}
        <div className="lg:col-span-2">
          <div className="relative">
            <FotoVestimenta url={principal} nombre={v.nombre} danza={v.danza?.nombre} tipo={v.tipo} className="aspect-[4/5] w-full rounded-2xl border border-gray-200" />
            {oferta > 0 && <span className="absolute left-3 top-3 rounded-full bg-red-700 px-3 py-1 text-sm font-bold text-white">−{oferta} %{v.oferta_hasta ? ` hasta el ${fecha(v.oferta_hasta)}` : ""}</span>}
            {fotos.length > 1 && <>
              <button type="button" aria-label="Foto anterior" onClick={() => setFoto(fotos[(idx - 1 + fotos.length) % fotos.length])} className="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-black/50 px-3 py-2 text-white hover:bg-black/70">‹</button>
              <button type="button" aria-label="Foto siguiente" onClick={() => setFoto(fotos[(idx + 1) % fotos.length])} className="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-black/50 px-3 py-2 text-white hover:bg-black/70">›</button>
            </>}
          </div>
          {fotos.length > 1 && (
            <div className="mt-3 grid grid-cols-5 gap-2">
              {fotos.map((f, i) => (
                <button key={f} onClick={() => setFoto(f)} aria-label={`Ver foto ${i + 1}`}
                  className={`overflow-hidden rounded-lg ring-2 transition ${principal === f ? "ring-marca-500" : "ring-transparent hover:ring-marca-200"}`}>
                  <img src={f} alt="" className="aspect-square w-full object-cover" />
                </button>
              ))}
            </div>
          )}

          {/* Datos del traje, debajo de la foto */}
          <div className="mt-5 rounded-2xl border border-gray-200 bg-white p-5">
            <div className="flex flex-wrap gap-2">
              <Insignia tono="azul">{v.danza?.nombre}</Insignia>
              <Insignia>{CATEGORIA[v.tipo] ?? v.tipo}</Insignia>
              {datos.disponibles > 0 ? <Insignia tono="verde">{datos.disponibles} prendas disponibles</Insignia> : <Insignia tono="rojo">No disponible por ahora</Insignia>}
            </div>
            <h1 className="mt-3 text-3xl font-bold text-noche-900">{v.nombre}</h1>
            <p className="mt-2 text-gray-600">{v.descripcion}</p>
            <dl className="mt-4 grid grid-cols-2 gap-3 border-t border-gray-100 pt-4 text-sm">
              <div><dt className="text-xs uppercase tracking-wide text-gray-500">Alquiler desde</dt><dd className="font-semibold text-noche-900">{bs(Math.min(...datos.salidas.map((s) => s.precio)))} por prenda</dd></div>
              <div><dt className="text-xs uppercase tracking-wide text-gray-500">Tiempo máximo</dt><dd className="font-semibold text-noche-900">{reglas.dias_max_flete} días</dd></div>
              <div><dt className="text-xs uppercase tracking-wide text-gray-500">Reserva</dt><dd className="font-semibold text-noche-900">{pct} % con QR</dd></div>
              <div><dt className="text-xs uppercase tracking-wide text-gray-500">Atraso</dt><dd className="font-semibold text-noche-900">+{Math.round((n.porcentaje_atraso ?? 0.1) * 100)} % del total</dd></div>
            </dl>
            <div className="mt-4 grid gap-2 text-xs sm:grid-cols-2">
              <p className="rounded-lg bg-gray-50 px-3 py-2 text-gray-600"><strong className="block text-gray-900">Garantía · menos de {garantia.desde} prendas</strong>Dejas {garantia.pequeno}.</p>
              <p className="rounded-lg bg-gray-50 px-3 py-2 text-gray-600"><strong className="block text-gray-900">Garantía · grupos de {garantia.desde} o más</strong>El encargado deja {garantia.grande}.</p>
            </div>
          </div>
        </div>

        {/* Alquiler */}
        <div className="lg:col-span-3">

          {datos.disponibles === 0 ? (
            <div><Alerta tipo="info">Todas las prendas de este traje están reservadas o alquiladas. Vuelven al catálogo cuando las devuelvan. Mientras tanto, puedes pedir su confección.</Alerta></div>
          ) : (
            <>
              <h2 className="font-serif text-xl font-bold text-noche-900">1. Elige la salida</h2>
              <p className="text-sm text-gray-500">1ra salida = traje de estreno. Mientras más salidas tiene, más barato es el alquiler.</p>
              <div className="mt-3 grid gap-3 sm:grid-cols-3" role="radiogroup" aria-label="Salida">
                {datos.salidas.map((s) => (
                  <button key={s.salida} type="button" role="radio" aria-checked={salida === s.salida} disabled={!s.disponibles}
                    onClick={() => { setSalida(s.salida); setTallas({}) }}
                    className={`rounded-xl border p-3 text-left transition disabled:cursor-not-allowed disabled:opacity-40 ${salida === s.salida ? "border-marca-500 bg-marca-50 ring-1 ring-marca-500" : "border-gray-200 bg-white hover:border-marca-300"}`}>
                    <span className="block text-sm font-semibold text-noche-900">{s.nombre}</span>
                    <span className="mt-1 block text-lg font-bold text-noche-900">{s.precio_lista && s.precio_lista > s.precio && <s className="mr-1 text-sm font-normal text-gray-400">{bs(s.precio_lista)}</s>}{bs(s.precio)}</span>
                    <span className="text-xs text-gray-500">{s.disponibles ? `${s.disponibles} disponibles` : "No hay"}</span>
                  </button>
                ))}
              </div>

              {!usuario ? (
                <div className="mt-8 rounded-2xl border border-marca-200 bg-marca-50 p-6 text-center">
                  <p className="font-serif text-xl font-bold text-noche-900">Inicia sesión para solicitar este alquiler</p>
                  <p className="mt-1 text-sm text-gray-600">Con tu cuenta eliges tallas y fechas, confirmas la reserva y sigues tu pedido.</p>
                  <div className="mt-4 flex flex-wrap justify-center gap-3">
                    <Link to="/login" state={{ desde: ubicacion.pathname }} className="rounded-lg bg-noche-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-noche-700">Iniciar sesión</Link>
                    <Link to="/registro" state={{ desde: ubicacion.pathname }} className="rounded-lg px-5 py-2.5 text-sm font-semibold text-noche-900 ring-1 ring-inset ring-noche-900/20 hover:bg-white">Crear cuenta</Link>
                  </div>
                </div>
              ) : null}
              {!usuario && (
                <div className="mt-6 grid gap-4 md:grid-cols-2">
                  <div className="elevar rounded-2xl border border-gray-200 bg-white p-5">
                    <p className="font-serif text-lg font-bold text-noche-900">Tallas disponibles</p>
                    <p className="text-xs text-gray-500">{elegida?.nombre ?? "Salida elegida"} · prendas listas para alquilar</p>
                    <div className={`mt-3 grid gap-2 ${Object.keys(elegida?.tallas ?? {}).length > 4 ? "grid-cols-3" : "grid-cols-4"}`}>
                      {Object.entries(elegida?.tallas ?? {}).length === 0
                        ? <p className="col-span-full text-sm text-gray-500">Por ahora no hay prendas en esta salida.</p>
                        : Object.entries(elegida?.tallas ?? {}).map(([t, n]) => (
                          <span key={t} className="flex flex-col items-center rounded-xl bg-marca-50 px-1 py-2 ring-1 ring-marca-200">
                            <span className="text-base font-bold text-noche-900">{t}</span>
                            <span className="text-[11px] text-gray-600">{n} {n === 1 ? "prenda" : "prendas"}</span>
                          </span>
                        ))}
                    </div>
                  </div>
                  <div className="elevar rounded-2xl border border-gray-200 bg-white p-5">
                    <p className="font-serif text-lg font-bold text-noche-900">Así reservas</p>
                    <ol className="mt-3 space-y-3 text-sm">
                      {[["Solicita", "Elige tallas y fechas con tu cuenta."], ["Paga el " + pct + " %", "Con el QR y sube la foto del comprobante."], ["Recoge", `En tu cita, dejando la garantía (grupos de ${garantia.desde}+: el encargado y efectivo por prenda).`], ["Devuelve", `Hasta ${reglas.dias_max_flete ?? 3} días después, limpio y completo.`]].map(([t, d], i) => (
                        <li key={t} className="flex gap-3">
                          <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-marca-500 text-xs font-bold text-noche-900">{i + 1}</span>
                          <div><p className="font-semibold text-noche-900">{t}</p><p className="text-xs text-gray-600">{d}</p></div>
                        </li>
                      ))}
                    </ol>
                  </div>
                </div>
              )}
              {usuario && (
              <form onSubmit={solicitar} className="mt-8 grid gap-6 md:grid-cols-2" noValidate>
                <div className="space-y-4">
                  <h2 className="font-serif text-xl font-bold text-noche-900">2. Prendas por talla</h2>
                  <div className={`grid gap-2 ${reglas.tallas.length > 4 ? "grid-cols-3 sm:grid-cols-6 md:grid-cols-3" : "grid-cols-4"}`}>
                    {reglas.tallas.map((t) => {
                      const max = elegida?.tallas[t] ?? 0
                      return (
                        <label key={t} className="block text-center">
                          <span className="text-sm font-medium text-gray-700">{reglas.tallas.length > 4 ? `Talla ${t}` : t}</span>
                          <Entrada inputMode="numeric" aria-label={`Prendas talla ${t}`} className="mt-1 text-center" placeholder="0" value={tallas[t] ?? ""} disabled={max === 0}
                            onChange={(e) => setTallas({ ...tallas, [t]: e.target.value.replace(/\D/g, "").slice(0, 3) })} />
                          <span className="mt-0.5 block text-[11px] text-gray-500">hay {max} · {bs(precioTalla(t))}</span>
                        </label>
                      )
                    })}
                  </div>
                  {errores.tallas && <p className="text-xs text-red-600">{errores.tallas}</p>}
                  <p className="text-sm text-gray-600">Total: <strong className="text-noche-900">{cantidad} prenda(s)</strong>{cantidad > 0 && <> · <Insignia tono={grande ? "azul" : "gris"}>{grande ? "Grupo grande" : "Grupo pequeño"}</Insignia></>}</p>
                  <CampoEvento valor={evento} alCambiar={setEvento} />
                  <div className="grid grid-cols-2 gap-3">
                    <Campo etiqueta="Día de recojo" error={errores.fecha_entrega}>
                      <Entrada type="date" min={manana} value={form.fecha_entrega}
                        onChange={(e) => setForm({ ...form, fecha_entrega: e.target.value, fecha_devolucion: form.fecha_devolucion && form.fecha_devolucion >= e.target.value ? form.fecha_devolucion : e.target.value })} />
                    </Campo>
                    <Campo etiqueta="Día de devolución" error={errores.fecha_devolucion} ayuda={`Máximo ${reglas.dias_max_flete} días. Después se cobra ${Math.round((n.porcentaje_atraso ?? 0.1) * 100)} % extra por atraso.`}>
                      <Entrada type="date" min={form.fecha_entrega || manana} max={devolucionMax || undefined} disabled={!form.fecha_entrega} value={form.fecha_devolucion} onChange={(e) => setForm({ ...form, fecha_devolucion: e.target.value })} />
                    </Campo>
                  </div>
                  <Campo etiqueta="Comentarios (opcional)"><AreaTexto maxLength={1000} value={form.notas_cliente} onChange={(e) => setForm({ ...form, notas_cliente: e.target.value })} /></Campo>
                </div>

                <div className="space-y-4">
                <div className="h-fit rounded-2xl border border-gray-200 bg-white p-5">
                  <h2 className="font-serif text-xl font-bold text-noche-900">3. Tu alquiler</h2>
                  <dl className="mt-3 space-y-2 text-sm [&_dd]:tabular-nums">
                    <div className="flex justify-between"><dt className="text-gray-600">{elegida?.nombre}</dt><dd>desde {bs(precio)} c/u</dd></div>
                    {reglas.tallas.filter((t) => Number(tallas[t]) > 0).map((t) => (
                      <div key={t} className="flex justify-between text-gray-600"><dt>Talla {t} × {tallas[t]}</dt><dd>{bs(precioTalla(t) * Number(tallas[t]))}</dd></div>
                    ))}
                    {sinOferta > total && <div className="flex justify-between text-green-700"><dt>Ahorro por oferta ({oferta} %)</dt><dd>−{bs(sinOferta - total)}</dd></div>}
                    {form.fecha_entrega && <div className="flex justify-between text-gray-600"><dt>Recojo → devolución</dt><dd>{fecha(form.fecha_entrega)} → {form.fecha_devolucion ? fecha(form.fecha_devolucion) : "…"}</dd></div>}
                    <div className="flex justify-between border-t border-gray-100 pt-2 text-lg font-semibold text-noche-900"><dt>Total</dt><dd>{bs(total)}</dd></div>
                  </dl>
                  <p className="mt-3 rounded-lg bg-marca-50 px-3 py-2 text-xs text-marca-700">Para <strong>reservar</strong> pagas el <strong>{pct} %</strong>{total > 0 && <> = <strong>{bs(adelanto)}</strong></>} con QR, después de confirmar con el código que llega a tu correo. El saldo se paga al recoger.</p>
                  {errores.general && <div className="mt-3"><Alerta>{errores.general}</Alerta></div>}
                  <div className="mt-4">
                    {usuario?.rol === "admin" ? <Alerta tipo="info">Estás con la cuenta del taller. Los alquileres se solicitan con una cuenta de cliente.</Alerta> : (
                      <div className="space-y-2">
                        <Boton type="submit" variante="primario" className="w-full py-2.5" cargando={enviando} disabled={cantidad < 1}>Solicitar alquiler ahora</Boton>
                      </div>
                    )}
                  </div>
                </div>
                <div className="rounded-2xl border border-gray-200 bg-white p-5">
                  <p className="font-serif text-lg font-bold text-noche-900">Así reservas</p>
                  <ol className="mt-3 space-y-3 text-sm">
                    {[["Solicita", "Elige tallas y fechas y pulsa «Solicitar»."], ["Confirma", "Escribe el código que llega a tu correo."], ["Paga el " + pct + " %", "Con el QR y sube la foto del comprobante."], ["Recoge", "Ven a tu cita con carnet y una factura de luz, agua o gas."]].map(([t, d], i) => (
                      <li key={t} className="flex gap-3">
                        <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-marca-500 text-xs font-bold text-noche-900">{i + 1}</span>
                        <div><p className="font-semibold text-noche-900">{t}</p><p className="text-xs text-gray-600">{d}</p></div>
                      </li>
                    ))}
                  </ol>
                </div>
                </div>
              </form>
              )}
            </>
          )}
        </div>
      </div>
    </div>
  )
}
