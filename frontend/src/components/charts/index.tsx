/*
  Gráficos simples en SVG (sin librerías).
  - Una sola serie por gráfico, un solo color: el título dice qué se mide.
  - Barras finas con la punta redondeada, cuadrícula suave y tooltip al pasar el mouse.
*/
import { useEffect, useRef, useState } from "react"

const SERIE = "#9a7414"
const SERIE_HOVER = "#5e470b"

function techo(max: number) {
  if (max <= 0) return 1
  const p = Math.pow(10, Math.floor(Math.log10(max)))
  for (const m of [1, 2, 2.5, 5, 10]) if (m * p >= max) return m * p
  return 10 * p
}

const compacto = new Intl.NumberFormat("es-BO", { notation: "compact", maximumFractionDigits: 1 })

export interface Punto {
  etiqueta: string
  valor: number
  detalle?: string
}

/** Columnas verticales (para series en el tiempo: semanas, meses...). */
export function GraficoColumnas({ datos, formato, alto = 240 }: { datos: Punto[]; formato: (n: number) => string; alto?: number }) {
  const [activo, setActivo] = useState<number | null>(null)
  const caja = useRef<HTMLDivElement>(null)
  const [ancho, setAncho] = useState(720)
  useEffect(() => {
    if (!caja.current) return
    const obs = new ResizeObserver(([e]) => setAncho(Math.max(280, Math.round(e.contentRect.width))))
    obs.observe(caja.current)
    return () => obs.disconnect()
  }, [])
  const m = { arriba: 12, derecha: 8, abajo: 28, izquierda: 52 }
  const w = ancho - m.izquierda - m.derecha
  const h = alto - m.arriba - m.abajo
  const max = techo(Math.max(...datos.map((d) => d.valor), 0))
  const paso = w / Math.max(datos.length, 1)
  const barra = Math.max(4, Math.min(36, paso * 0.6))
  const y = (v: number) => m.arriba + h - (v / max) * h
  const cadaCuanto = Math.ceil(datos.length / Math.max(1, Math.floor(w / 56)))

  return (
    <div className="relative" ref={caja}>
      <svg viewBox={`0 0 ${ancho} ${alto}`} width={ancho} height={alto} className="block max-w-full" role="img" aria-label="Gráfico de columnas">
        {[0, 0.25, 0.5, 0.75, 1].map((f) => (
          <g key={f}>
            <line x1={m.izquierda} x2={ancho - m.derecha} y1={y(max * f)} y2={y(max * f)} stroke="#e5e7eb" strokeDasharray={f === 0 ? undefined : "3 3"} />
            <text x={m.izquierda - 8} y={y(max * f)} dy="0.32em" textAnchor="end" className="fill-gray-400 text-[11px]">{compacto.format(max * f)}</text>
          </g>
        ))}
        {datos.map((d, i) => {
          const x = m.izquierda + paso * i + (paso - barra) / 2
          const alto_ = Math.max(0, m.arriba + h - y(d.valor))
          const r = Math.min(4, barra / 2, alto_)
          return (
            <g key={d.etiqueta + i} onMouseEnter={() => setActivo(i)} onMouseLeave={() => setActivo(null)}>
              <rect x={m.izquierda + paso * i} y={m.arriba} width={paso} height={h} fill="transparent" />
              {alto_ > 0 && (
                <path
                  d={`M${x},${m.arriba + h} V${y(d.valor) + r} Q${x},${y(d.valor)} ${x + r},${y(d.valor)} H${x + barra - r} Q${x + barra},${y(d.valor)} ${x + barra},${y(d.valor) + r} V${m.arriba + h} Z`}
                  fill={activo === i ? SERIE_HOVER : SERIE}
                />
              )}
              {i % cadaCuanto === 0 && (
                <text x={x + barra / 2} y={alto - 8} textAnchor="middle" className="fill-gray-500 text-[11px]">{d.etiqueta}</text>
              )}
            </g>
          )
        })}
      </svg>
      {activo !== null && datos[activo] && (
        <div
          className="pointer-events-none absolute -translate-x-1/2 -translate-y-full rounded-lg bg-noche-900 px-3 py-2 text-xs text-white shadow-lg"
          style={{ left: `${((m.izquierda + paso * activo + paso / 2) / ancho) * 100}%`, top: `${(y(datos[activo].valor) / alto) * 100}%` }}
        >
          <div className="font-medium">{datos[activo].etiqueta}</div>
          <div>{formato(datos[activo].valor)}</div>
          {datos[activo].detalle && <div className="text-gray-300">{datos[activo].detalle}</div>}
        </div>
      )}
    </div>
  )
}

/** Barras horizontales con su etiqueta y valor (para comparar categorías). */
export function GraficoBarras({ datos, formato }: { datos: Punto[]; formato: (n: number) => string }) {
  const max = Math.max(...datos.map((d) => d.valor), 0) || 1
  return (
    <ul className="space-y-3">
      {datos.map((d) => (
        <li key={d.etiqueta} title={d.detalle ? `${d.etiqueta}: ${formato(d.valor)} · ${d.detalle}` : `${d.etiqueta}: ${formato(d.valor)}`}>
          <div className="mb-1 flex items-baseline justify-between gap-3 text-sm">
            <span className="truncate text-gray-700">{d.etiqueta}</span>
            <span className="shrink-0 font-medium tabular-nums text-gray-900">{formato(d.valor)}</span>
          </div>
          <div className="h-2 rounded-full bg-gray-100">
            <div className="h-2 rounded-full transition-all" style={{ width: `${(d.valor / max) * 100}%`, background: SERIE }} />
          </div>
          {d.detalle && <div className="mt-0.5 text-xs text-gray-500">{d.detalle}</div>}
        </li>
      ))}
    </ul>
  )
}

/** Tarjeta con un número principal. */
export function Indicador({ titulo, valor, detalle, alerta }: { titulo: string; valor: string; detalle?: string; alerta?: boolean }) {
  return (
    <div className="elevar relative overflow-hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
      <span aria-hidden="true" className={`absolute inset-x-0 top-0 h-1 ${alerta ? "bg-red-500" : "bg-gradient-to-r from-marca-500 via-marca-400 to-transparent"}`} />
      <p className="text-sm text-gray-500">{titulo}</p>
      <p className={`mt-2 text-2xl font-semibold tabular-nums tracking-tight ${alerta ? "text-red-600" : "text-gray-900"}`}>{valor}</p>
      {detalle && <p className="mt-1 text-xs text-gray-500">{detalle}</p>}
    </div>
  )
}
