import { useMemo, useState } from "react"
import { useSearchParams } from "react-router-dom"
import { api, descargar, mensajeDe } from "../../lib/api"
import { bs, ESTADOS, fecha, hoyISO, METODOS, num, sumarDias, type Estado } from "../../lib/formato"
import { useCarga } from "../../lib/useCarga"
import { Boton, Cargando, Campo, Encabezado, Entrada, ErrorCarga, EstadoPedido, Insignia, Selector, Tabla, Tarjeta, td, th, useAvisar, Vacio } from "../../components/ui"
import { GraficoBarras, GraficoColumnas } from "../../components/charts"

type Formato = "texto" | "num" | "bs" | "fecha" | "fechahora" | "estado" | "dias" | "conexion" | "mes"
interface Columna { clave: string; titulo: string; formato: Formato }
type Fila = Record<string, string | number | null>
interface Reporte {
  tipo: string
  titulo: string
  descripcion: string
  filtros: { desde: string; hasta: string; agrupar: string }
  columnas: Columna[]
  filas: Fila[]
  totales?: Record<string, string | number>
  grafico?: { etiqueta: string; valor: string | null; titulo: string; agrupar: boolean; formato?: "bs" }
}

/* Grupos de reportes que pidió el taller */
const GRUPOS: { titulo: string; tipos: [string, string][] }[] = [
  { titulo: "Alquileres", tipos: [["alquileres-grandes", "Grupos grandes"], ["alquileres-pequenos", "Grupos pequeños"], ["prendas-alquiladas", "Prendas alquiladas"], ["mas-alquilados", "Trajes más alquilados"]] },
  { titulo: "Tiendas afiliadas", tipos: [["tiendas", "Alquileres y comisión por tienda"]] },
  { titulo: "Confección", tipos: [["confecciones", "Pedidos de confección"], ["cotizaciones", "Cotizaciones"], ["prendas-pendientes", "Prendas por confeccionar"]] },
  { titulo: "Pedidos y dinero", tipos: [["pedidos-periodo", "Por día, semana o mes"], ["reservas", "Reservas y adelantos"], ["cobros", "Cobros"]] },
  { titulo: "Clientes", tipos: [["clientes", "Clientes y en línea"], ["consultas", "Consultas recibidas"], ["contrasenas", "Cambios de contraseña"]] },
  { titulo: "Taller", tipos: [["materiales", "Materiales usados"], ["stock-bajo", "Stock bajo"]] },
]
const SIN_FECHAS = ["prendas-pendientes", "stock-bajo"]
const MESES = ["enero", "febrero", "marzo", "abril", "mayo", "junio", "julio", "agosto", "septiembre", "octubre", "noviembre", "diciembre"]

const fechaHoraBo = (v: string) => new Date(v).toLocaleString("es-BO", { timeZone: "America/La_Paz", day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" })

function Celda({ valor, formato }: { valor: Fila[string]; formato: Formato }) {
  if (valor === null || valor === undefined || valor === "") return <span className="text-gray-400">—</span>
  switch (formato) {
    case "bs": return <>{bs(Number(valor))}</>
    case "num": return <>{num(Number(valor))}</>
    case "fecha": return <>{fecha(String(valor))}</>
    case "mes": return <>{MESES[Number(String(valor).slice(5, 7)) - 1]} {String(valor).slice(0, 4)}</>
    case "fechahora": return <>{fechaHoraBo(String(valor))}</>
    case "estado": return <EstadoPedido estado={valor as Estado} />
    case "dias": {
      const n = Number(valor)
      return <span className={n < 0 ? "font-semibold text-red-600" : n <= 3 ? "font-semibold text-amber-700" : ""}>{n < 0 ? `${-n} día(s) de atraso` : n === 0 ? "Hoy" : `${n} día(s)`}</span>
    }
    case "conexion": {
      const tono = valor === "En línea" ? "verde" : valor === "Inactivo" ? "ambar" : valor === "Cuenta desactivada" ? "rojo" : "gris"
      return <Insignia tono={tono}>{valor === "En línea" && <span className="mr-1.5 h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500" aria-hidden="true" />}{String(valor)}</Insignia>
    }
    default: return <>{String(valor)}</>
  }
}

const haceMeses = (n: number) => {
  const d = new Date()
  d.setMonth(d.getMonth() - n)
  return d.toISOString().slice(0, 10)
}

export default function Reportes() {
  const [params, setParams] = useSearchParams()
  const avisar = useAvisar()
  const tipo = params.get("tipo") ?? "alquileres-grandes"
  const f = {
    desde: params.get("desde") ?? haceMeses(3),
    hasta: params.get("hasta") ?? sumarDias(hoyISO(), 30),
    agrupar: params.get("agrupar") ?? "semana",
    estado: params.get("estado") ?? "",
    metodo: params.get("metodo") ?? "",
    tipo_pago: params.get("tipo_pago") ?? "",
  }
  const consulta = new URLSearchParams(Object.entries(f).filter(([, v]) => v)).toString()
  const fechasInvalidas = f.desde > f.hasta

  const { datos: r, cargando, error, recargar } = useCarga<Reporte | null>(
    () => (fechasInvalidas ? Promise.resolve(null) : api(`/admin/reportes/${tipo}?${consulta}`)),
    [tipo, consulta]
  )
  const [exportando, setExportando] = useState(false)

  const cambiar = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    if (valor) n.set(clave, valor)
    else n.delete(clave)
    setParams(n, { replace: true })
  }
  const elegir = (t: string) => {
    const n = new URLSearchParams(params)
    n.set("tipo", t)
    ;["estado", "metodo", "tipo_pago"].forEach((k) => n.delete(k))
    setParams(n, { replace: true })
  }

  const exportar = async () => {
    setExportando(true)
    try {
      await descargar(`/admin/reportes/${tipo}/exportar?${consulta}`, `reporte-${tipo}.csv`)
    } catch (e) {
      avisar(mensajeDe(e), "error")
    } finally {
      setExportando(false)
    }
  }

  // Datos del gráfico: agrupados (suma o conteo por etiqueta) o fila por fila
  const grafico = useMemo(() => {
    if (!r?.grafico || !r.filas.length) return null
    const g = r.grafico
    const formato = g.formato === "bs" ? bs : (n: number) => num(n)
    if (g.agrupar) {
      const suma = new Map<string, number>()
      r.filas.forEach((fl) => suma.set(String(fl[g.etiqueta]), (suma.get(String(fl[g.etiqueta])) ?? 0) + (g.valor ? Number(fl[g.valor]) || 0 : 1)))
      return { tipo: "barras" as const, titulo: g.titulo, formato, datos: [...suma.entries()].sort((a, b) => b[1] - a[1]).slice(0, 8).map(([etiqueta, valor]) => ({ etiqueta, valor })) }
    }
    const col = r.columnas.find((c) => c.clave === g.etiqueta)
    return {
      tipo: "columnas" as const, titulo: g.titulo, formato,
      datos: r.filas.slice(0, 40).map((fl) => ({
        etiqueta: col?.formato === "mes" ? MESES[Number(String(fl[g.etiqueta]).slice(5, 7)) - 1].slice(0, 3) : col?.formato === "fecha" ? fecha(String(fl[g.etiqueta])).slice(0, 5) : String(fl[g.etiqueta]).slice(0, 14),
        valor: Number(fl[g.valor ?? ""]) || 0,
      })),
    }
  }, [r])

  return (
    <>
      <Encabezado titulo="Reportes" descripcion="Alquileres, confecciones, cotizaciones, cobros y clientes. Se pueden imprimir o descargar en Excel (CSV)."
        acciones={<>
          <Boton variante="secundario" onClick={() => window.print()} disabled={!r}>Imprimir / PDF</Boton>
          <Boton onClick={exportar} cargando={exportando} disabled={!r}>Descargar Excel (CSV)</Boton>
        </>} />

      <div className="no-imprimir mb-6 grid gap-4 md:grid-cols-5">
        {GRUPOS.map((g) => (
          <div key={g.titulo}>
            <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-gray-500">{g.titulo}</p>
            <div className="flex flex-col gap-1">
              {g.tipos.map(([t, nombre]) => (
                <button key={t} onClick={() => elegir(t)}
                  className={`rounded-lg px-3 py-2 text-left text-sm font-medium transition ${tipo === t ? "bg-noche-900 text-white" : "bg-white text-gray-700 ring-1 ring-inset ring-gray-200 hover:ring-marca-400"}`}>
                  {nombre}
                </button>
              ))}
            </div>
          </div>
        ))}
      </div>

      <Tarjeta className="no-imprimir mb-6">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {!SIN_FECHAS.includes(tipo) && <>
            <Campo etiqueta="Desde"><Entrada type="date" value={f.desde} onChange={(e) => cambiar("desde", e.target.value)} /></Campo>
            <Campo etiqueta="Hasta" error={fechasInvalidas ? "Debe ser igual o posterior a «Desde»." : undefined}><Entrada type="date" value={f.hasta} onChange={(e) => cambiar("hasta", e.target.value)} /></Campo>
          </>}
          {tipo === "pedidos-periodo" && (
            <Campo etiqueta="Agrupar por">
              <Selector value={f.agrupar} onChange={(e) => cambiar("agrupar", e.target.value)}>
                <option value="dia">Día</option><option value="semana">Semana</option><option value="mes">Mes</option>
              </Selector>
            </Campo>
          )}
          {["alquileres-grandes", "alquileres-pequenos", "confecciones"].includes(tipo) && (
            <Campo etiqueta="Estado">
              <Selector value={f.estado} onChange={(e) => cambiar("estado", e.target.value)}>
                <option value="">Todos</option>
                {Object.entries(ESTADOS).map(([k, v]) => <option key={k} value={k}>{v.nombre}</option>)}
              </Selector>
            </Campo>
          )}
          {tipo === "cobros" && <>
            <Campo etiqueta="Tipo de cobro">
              <Selector value={f.tipo_pago} onChange={(e) => cambiar("tipo_pago", e.target.value)}>
                <option value="">Adelantos y saldos</option><option value="adelanto">Solo adelantos</option><option value="saldo">Solo saldos</option>
              </Selector>
            </Campo>
            <Campo etiqueta="Método">
              <Selector value={f.metodo} onChange={(e) => cambiar("metodo", e.target.value)}>
                <option value="">Todos</option>
                {Object.entries(METODOS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </Selector>
            </Campo>
          </>}
          {SIN_FECHAS.includes(tipo) && <p className="text-sm text-gray-500 sm:col-span-2">Este reporte muestra el estado actual (no depende de fechas).</p>}
        </div>
      </Tarjeta>

      {fechasInvalidas ? <Vacio titulo="Revisa las fechas" descripcion="«Desde» no puede ser posterior a «Hasta»." />
        : error ? <ErrorCarga mensaje={error} reintentar={recargar} />
        : cargando || !r ? <Cargando /> : (
          <>
            <div className="mb-4">
              <h2 className="text-xl font-bold text-noche-900">{r.titulo}</h2>
              <p className="text-sm text-gray-600">{r.descripcion}{!SIN_FECHAS.includes(tipo) && ` Del ${fecha(r.filtros.desde)} al ${fecha(r.filtros.hasta)}.`}</p>
            </div>

            {grafico && grafico.datos.length > 0 && (
              <Tarjeta titulo={grafico.titulo} className="mb-6">
                {grafico.tipo === "barras" ? <GraficoBarras datos={grafico.datos} formato={grafico.formato} /> : <GraficoColumnas datos={grafico.datos} formato={grafico.formato} />}
              </Tarjeta>
            )}

            <Tarjeta sinPadding titulo={`${r.filas.length} registro(s)`}>
              {r.filas.length === 0 ? <div className="p-5"><Vacio titulo="Sin datos en este periodo" descripcion="Prueba con otras fechas." /></div> : (
                <Tabla>
                  <thead><tr>{r.columnas.map((c) => <th key={c.clave} className={`${th} ${["bs", "num"].includes(c.formato) ? "text-right" : ""}`}>{c.titulo}</th>)}</tr></thead>
                  <tbody className="divide-y divide-gray-100">
                    {r.filas.map((fl, i) => (
                      <tr key={i} className="hover:bg-gray-50">
                        {r.columnas.map((c) => <td key={c.clave} className={`${td} ${["bs", "num"].includes(c.formato) ? "text-right tabular-nums" : ""}`}><Celda valor={fl[c.clave]} formato={c.formato} /></td>)}
                      </tr>
                    ))}
                  </tbody>
                  {r.totales && (
                    <tfoot className="border-t-2 border-gray-200 bg-gray-50 font-semibold">
                      <tr>{r.columnas.map((c) => (
                        <td key={c.clave} className={`${td} ${["bs", "num"].includes(c.formato) ? "text-right tabular-nums" : ""}`}>
                          {r.totales?.[c.clave] !== undefined ? (c.formato === "bs" ? bs(Number(r.totales[c.clave])) : c.formato === "num" ? num(Number(r.totales[c.clave])) : String(r.totales[c.clave])) : ""}
                        </td>
                      ))}</tr>
                    </tfoot>
                  )}
                </Tabla>
              )}
            </Tarjeta>
          </>
        )}
    </>
  )
}
