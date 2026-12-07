import { useState } from "react"
import { Link, useSearchParams } from "react-router-dom"
import { api, descargar, mensajeDe } from "../../lib/api"
import { hoyISO, num, sumarDias } from "../../lib/formato"
import type { Paginado } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import { Boton, Campo, Cargando, Encabezado, Entrada, ErrorCarga, Insignia, Paginacion, Selector, Tabla, Tarjeta, td, th, useAvisar, Vacio } from "../../components/ui"
import { GraficoColumnas, Indicador } from "../../components/charts"

interface FilaAcceso {
  id: number
  user_id: number | null
  usuario: string | null
  rol: string | null
  email: string
  resultado: "exitoso" | "fallido" | "bloqueado"
  metodo: string | null
  ip: string | null
  ingreso_en: string
  salida_en: string | null
  tipo_salida: string | null
  estado: string
  en_linea: boolean
  duracion_minutos: number | null
}

interface Resumen {
  ingresos: number
  usuarios_distintos: number
  fallidos: number
  en_linea: number
  duracion_promedio: number
  por_hora: { hora: number; ingresos: number }[]
  por_dia: { dia: string; exitosos: number; fallidos: number }[]
  tipos_salida: Record<string, number>
}

const ZONA = "America/La_Paz"
const hora = (iso: string | null) => (iso ? new Date(iso).toLocaleTimeString("es-BO", { timeZone: ZONA, hour: "2-digit", minute: "2-digit" }) : "—")
const dia = (iso: string) => new Date(iso).toLocaleDateString("es-BO", { timeZone: ZONA, day: "2-digit", month: "2-digit", year: "numeric" })
const mismoDia = (a: string, b: string) => dia(a) === dia(b)

function duracion(min: number | null) {
  if (min === null) return "—"
  if (min < 1) return "< 1 min"
  if (min < 60) return `${Math.round(min)} min`
  const h = Math.floor(min / 60)
  const m = Math.round(min % 60)
  return m ? `${h} h ${m} min` : `${h} h`
}

function tonoDe(f: FilaAcceso): "verde" | "rojo" | "ambar" | "gris" | "azul" {
  if (f.resultado !== "exitoso") return "rojo"
  if (f.en_linea) return "verde"
  if (f.tipo_salida === "inactividad" || f.estado === "Inactivo") return "ambar"
  if (f.tipo_salida === "cerrar_sesion") return "azul"
  return "gris"
}

const NOMBRES_SALIDA: Record<string, string> = {
  cerrar_sesion: "Cerró sesión",
  cierre_pagina: "Cerró la página",
  inactividad: "Por inactividad",
  contrasena_cambiada: "Cambio de contraseña",
  cuenta_desactivada: "Cuenta desactivada",
}

export default function Accesos() {
  const [params, setParams] = useSearchParams()
  const avisar = useAvisar()
  const f = {
    desde: params.get("desde") ?? sumarDias(hoyISO(), -6),
    hasta: params.get("hasta") ?? hoyISO(),
    resultado: params.get("resultado") ?? "",
    rol: params.get("rol") ?? "",
    q: params.get("q") ?? "",
    user_id: params.get("user_id") ?? "",
  }
  const pagina = Number(params.get("pagina") ?? 1)
  const consulta = new URLSearchParams(Object.entries(f).filter(([, v]) => v)).toString()
  const fechasInvalidas = f.desde > f.hasta

  const resumen = useCarga<Resumen | null>(() => (fechasInvalidas ? Promise.resolve(null) : api(`/admin/accesos/resumen?${consulta}`)), [consulta])
  const lista = useCarga<Paginado<FilaAcceso> | null>(
    () => (fechasInvalidas ? Promise.resolve(null) : api(`/admin/accesos?${consulta}&page=${pagina}`)),
    [consulta, pagina]
  )
  const [busqueda, setBusqueda] = useState(f.q)
  const [exportando, setExportando] = useState(false)

  const cambiar = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    if (valor) n.set(clave, valor)
    else n.delete(clave)
    if (clave !== "pagina") n.delete("pagina")
    setParams(n, { replace: true })
  }

  const exportar = async () => {
    setExportando(true)
    try {
      await descargar(`/admin/accesos/exportar?${consulta}`, `accesos-${f.desde}-a-${f.hasta}.csv`)
    } catch (e) {
      avisar(mensajeDe(e), "error")
    } finally {
      setExportando(false)
    }
  }

  const r = resumen.datos
  const usuarioFiltrado = f.user_id && lista.datos?.data[0]?.usuario

  return (
    <>
      <Encabezado
        titulo="Bitácora de accesos"
        descripcion="Quién ingresó al sistema, a qué hora salió y cuánto tiempo estuvo. Horas de Bolivia."
        acciones={<>
          <Boton variante="secundario" onClick={() => window.print()}>Imprimir / PDF</Boton>
          <Boton onClick={exportar} cargando={exportando} disabled={fechasInvalidas}>Descargar Excel (CSV)</Boton>
        </>}
      />

      <Tarjeta className="no-imprimir mb-6">
        <form
          className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
          onSubmit={(e) => { e.preventDefault(); cambiar("q", busqueda.trim()) }}
        >
          <Campo etiqueta="Desde"><Entrada type="date" value={f.desde} max={f.hasta} onChange={(e) => cambiar("desde", e.target.value)} /></Campo>
          <Campo etiqueta="Hasta" error={fechasInvalidas ? "Debe ser igual o posterior a «Desde»." : undefined}>
            <Entrada type="date" value={f.hasta} max={hoyISO()} onChange={(e) => cambiar("hasta", e.target.value)} />
          </Campo>
          <Campo etiqueta="Resultado">
            <Selector value={f.resultado} onChange={(e) => cambiar("resultado", e.target.value)}>
              <option value="">Todos</option>
              <option value="exitoso">Ingresos correctos</option>
              <option value="no_exitoso">Fallidos o bloqueados</option>
            </Selector>
          </Campo>
          <Campo etiqueta="Buscar">
            <Entrada icono="usuario" placeholder="Nombre o correo" value={busqueda} onChange={(e) => setBusqueda(e.target.value)} onBlur={() => busqueda.trim() !== f.q && cambiar("q", busqueda.trim())} />
          </Campo>
        </form>
        {f.user_id && (
          <p className="mt-4 flex items-center gap-2 text-sm text-gray-600">
            Mostrando solo a <strong className="text-noche-900">{usuarioFiltrado || `usuario #${f.user_id}`}</strong>
            <button className="font-semibold text-marca-600 hover:text-marca-700" onClick={() => cambiar("user_id", "")}>Quitar filtro ×</button>
          </p>
        )}
      </Tarjeta>

      {fechasInvalidas ? (
        <Vacio titulo="Revisa las fechas" descripcion="La fecha «Desde» no puede ser posterior a «Hasta»." />
      ) : (
        <>
          {resumen.error ? <ErrorCarga mensaje={resumen.error} reintentar={resumen.recargar} /> : !r ? <Cargando /> : (
            <>
              <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <Indicador titulo="Ingresos" valor={num(r.ingresos)} detalle="Sesiones iniciadas" />
                <Indicador titulo="Usuarios distintos" valor={num(r.usuarios_distintos)} />
                <Indicador titulo="Intentos fallidos" valor={num(r.fallidos)} detalle="Contraseña incorrecta o cuenta bloqueada" alerta={r.fallidos > 0} />
                <Indicador titulo="En línea ahora" valor={num(r.en_linea)} detalle="Activos en los últimos 5 min" />
                <Indicador titulo="Tiempo promedio" valor={duracion(r.duracion_promedio)} detalle="Por visita" />
              </div>

              <div className="mt-6 grid gap-6 lg:grid-cols-5">
                <Tarjeta className="lg:col-span-3" titulo="¿A qué hora ingresan?">
                  <GraficoColumnas
                    datos={r.por_hora.map((p) => ({ etiqueta: `${String(p.hora).padStart(2, "0")}h`, valor: p.ingresos, detalle: `${String(p.hora).padStart(2, "0")}:00 – ${String(p.hora).padStart(2, "0")}:59` }))}
                    formato={(n) => `${num(n)} ingresos`}
                  />
                </Tarjeta>
                <Tarjeta className="lg:col-span-2" titulo="¿Cómo salieron?">
                  <ul className="space-y-3">
                    {Object.entries(NOMBRES_SALIDA).map(([clave, nombre]) => {
                      const n = r.tipos_salida[clave] ?? 0
                      const total = Math.max(1, r.ingresos)
                      return (
                        <li key={clave}>
                          <div className="flex justify-between text-sm"><span className="text-gray-700">{nombre}</span><span className="tabular-nums text-gray-900">{num(n)}</span></div>
                          <div className="mt-1 h-2 rounded-full bg-gray-100"><div className="h-2 rounded-full bg-[#9a7414]" style={{ width: `${(n / total) * 100}%` }} /></div>
                        </li>
                      )
                    })}
                    {(r.tipos_salida[""] ?? r.tipos_salida["null"] ?? 0) > 0 && (
                      <li className="text-xs text-gray-500">Aún dentro: {num(r.tipos_salida[""] ?? r.tipos_salida["null"])}</li>
                    )}
                  </ul>
                </Tarjeta>
              </div>

              <Tarjeta className="mt-6" titulo="Ingresos por día">
                <GraficoColumnas
                  alto={200}
                  datos={r.por_dia.map((d) => ({ etiqueta: d.dia.slice(8, 10) + "/" + d.dia.slice(5, 7), valor: d.exitosos, detalle: d.fallidos ? `${d.fallidos} intento(s) fallido(s)` : undefined }))}
                  formato={(n) => `${num(n)} ingresos`}
                />
              </Tarjeta>
            </>
          )}

          <Tarjeta className="mt-6" titulo="Detalle de visitas" sinPadding>
            {lista.error ? <div className="p-5"><ErrorCarga mensaje={lista.error} reintentar={lista.recargar} /></div> : !lista.datos ? <Cargando /> : lista.datos.data.length === 0 ? (
              <div className="p-5"><Vacio titulo="Sin accesos en este periodo" descripcion="Prueba con otras fechas o quita los filtros." /></div>
            ) : (
              <>
                <Tabla>
                  <thead>
                    <tr>
                      <th className={th}>Usuario</th>
                      <th className={th}>Rol</th>
                      <th className={th}>Ingreso</th>
                      <th className={th}>Salida</th>
                      <th className={th}>Duración</th>
                      <th className={th}>Estado</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-gray-100">
                    {lista.datos.data.map((a) => (
                      <tr key={a.id} className={a.en_linea ? "bg-emerald-50/40" : undefined}>
                        <td className={td}>
                          {a.user_id ? (
                            <Link to={`/admin/accesos?user_id=${a.user_id}`} onClick={() => setBusqueda("")} className="font-medium text-noche-900 hover:text-marca-700">{a.usuario}</Link>
                          ) : <span className="font-medium text-gray-500">Desconocido</span>}
                          <p className="text-xs text-gray-500">{a.email}</p>
                        </td>
                        <td className={td}>{a.rol === "admin" ? "Admin" : a.rol === "cliente" ? "Cliente" : "—"}</td>
                        <td className={td}>
                          <span className="tabular-nums font-medium text-gray-900">{hora(a.ingreso_en)}</span>
                          <p className="text-xs text-gray-500">{dia(a.ingreso_en)}{a.metodo === "sesion_recordada" ? " · recordada" : ""}</p>
                        </td>
                        <td className={td}>
                          <span className="tabular-nums">{a.resultado === "exitoso" ? hora(a.salida_en) : "—"}</span>
                          {a.salida_en && !mismoDia(a.ingreso_en, a.salida_en) && <p className="text-xs text-gray-500">{dia(a.salida_en)}</p>}
                        </td>
                        <td className={`${td} tabular-nums`}>{duracion(a.duracion_minutos)}</td>
                        <td className={td}>
                          <Insignia tono={tonoDe(a)}>{a.en_linea && <span className="mr-1.5 h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500" aria-hidden="true" />}{a.estado}</Insignia>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </Tabla>
                <Paginacion pagina={lista.datos.current_page} ultima={lista.datos.last_page} total={lista.datos.total} desde={lista.datos.from} hasta={lista.datos.to} alCambiar={(p) => cambiar("pagina", String(p))} />
              </>
            )}
          </Tarjeta>
        </>
      )}
    </>
  )
}
