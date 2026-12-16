import IlustracionDanza from "../danzas/IlustracionDanza"
/* Componentes básicos reutilizables de la interfaz. */
import { createContext, useCallback, useContext, useEffect, useLayoutEffect, useRef, useState, type ButtonHTMLAttributes, type Ref, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from "react"
import { Link } from "react-router-dom"
import { ESTADOS, type Estado } from "../../lib/formato"

const cx = (...c: (string | false | null | undefined)[]) => c.filter(Boolean).join(" ")

// ---------------------------------------------------------------- Botón
type Variante = "primario" | "secundario" | "peligro" | "fantasma" | "oscuro"
const VARIANTES: Record<Variante, string> = {
  primario: "bg-marca-500 text-noche-900 font-semibold hover:bg-marca-400 shadow-sm",
  secundario: "bg-white text-noche-800 ring-1 ring-inset ring-gray-300 hover:bg-gray-50",
  peligro: "bg-red-600 text-white hover:bg-red-700 shadow-sm",
  fantasma: "text-gray-700 hover:bg-gray-100",
  oscuro: "bg-noche-900 text-white font-semibold hover:bg-noche-700 shadow-sm",
}

export function Boton({ variante = "primario", cargando, className, children, ...p }: ButtonHTMLAttributes<HTMLButtonElement> & { variante?: Variante; cargando?: boolean }) {
  return (
    <button
      {...p}
      disabled={p.disabled || cargando}
      className={cx("inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-marca-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60", VARIANTES[variante], className)}
    >
      {cargando && <Spinner className="h-4 w-4" />}
      {children}
    </button>
  )
}

export function BotonLink({ to, variante = "primario", className, children }: { to: string; variante?: Variante; className?: string; children: ReactNode }) {
  return (
    <Link to={to} className={cx("inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition", VARIANTES[variante], className)}>
      {children}
    </Link>
  )
}

// ---------------------------------------------------------------- Formularios
export function Campo({ etiqueta, error, ayuda, children, className }: { etiqueta: string; error?: string; ayuda?: string; children: ReactNode; className?: string }) {
  return (
    <label className={cx("block", className)}>
      <span className="mb-1.5 block text-sm font-medium text-gray-700">{etiqueta}</span>
      {children}
      {error ? <span className="mt-1 block text-xs text-red-600">{error}</span> : ayuda ? <span className="mt-1 block text-xs text-gray-500">{ayuda}</span> : null}
    </label>
  )
}

const claseEntrada = (error?: string) =>
  cx("block w-full rounded-lg border bg-white px-3 py-2 text-sm text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-2 disabled:bg-gray-50",
    error ? "border-red-400 focus:ring-red-200" : "border-gray-300 focus:border-marca-500 focus:ring-marca-100")

const ICONOS = {
  correo: <path d="M3 6.5A1.5 1.5 0 0 1 4.5 5h15A1.5 1.5 0 0 1 21 6.5v11a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5v-11Zm1 .5 8 6 8-6" />,
  candado: <><rect x="5" y="10.5" width="14" height="9.5" rx="2" /><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5" /></>,
  usuario: <><circle cx="12" cy="8" r="4" /><path d="M4.5 20a7.5 7.5 0 0 1 15 0" /></>,
  telefono: <><rect x="7" y="3" width="10" height="18" rx="2" /><path d="M11 17.5h2" /></>,
}
export type Icono = keyof typeof ICONOS

function IconoCampo({ icono }: { icono: Icono }) {
  return (
    <svg viewBox="0 0 24 24" className="pointer-events-none absolute left-3 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      {ICONOS[icono]}
    </svg>
  )
}

export function Entrada({ error, className, icono, ...p }: InputHTMLAttributes<HTMLInputElement> & { error?: string; ref?: Ref<HTMLInputElement>; icono?: Icono }) {
  const campo = <input {...p} aria-invalid={Boolean(error)} className={cx(claseEntrada(error), icono && "pl-10", className)} />
  return icono ? <div className="relative"><IconoCampo icono={icono} />{campo}</div> : campo
}

/** Campo de contraseña con botón (ojito) para mostrar u ocultar lo escrito. */
export function EntradaContrasena({ error, className, conIcono, ...p }: Omit<InputHTMLAttributes<HTMLInputElement>, "type"> & { error?: string; conIcono?: boolean }) {
  const [visible, setVisible] = useState(false)
  return (
    <div className="relative">
      {conIcono && <IconoCampo icono="candado" />}
      <input {...p} type={visible ? "text" : "password"} aria-invalid={Boolean(error)} className={cx(claseEntrada(error), "pr-11", conIcono && "pl-10", className)} />
      <button
        type="button"
        onClick={() => setVisible(!visible)}
        className="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-lg text-gray-400 hover:text-gray-700 focus:outline-none focus-visible:text-marca-600"
        aria-label={visible ? "Ocultar contraseña" : "Mostrar contraseña"}
        title={visible ? "Ocultar contraseña" : "Mostrar contraseña"}
      >
        {visible ? (
          <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M3 3l18 18" /><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8" /><path d="M9.9 4.2A10.8 10.8 0 0 1 12 4c5 0 9 4.5 10 8a12.6 12.6 0 0 1-2.6 4.3M6.6 6.6C4.4 8 2.8 10.1 2 12c1 3.5 5 8 10 8a10.5 10.5 0 0 0 5.4-1.6" />
          </svg>
        ) : (
          <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M2 12c1-3.5 5-8 10-8s9 4.5 10 8c-1 3.5-5 8-10 8s-9-4.5-10-8Z" /><circle cx="12" cy="12" r="3" />
          </svg>
        )}
      </button>
    </div>
  )
}

/** Lista que se va marcando mientras se escribe la contraseña. */
export function RequisitosContrasena({ valor, requisitos }: { valor: string; requisitos: { texto: string; cumple: (v: string) => boolean }[] }) {
  return (
    <ul className="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-xs" aria-label="Requisitos de la contraseña">
      {requisitos.map((r) => {
        const ok = r.cumple(valor)
        return (
          <li key={r.texto} className={cx("flex items-center gap-1.5", ok ? "text-emerald-700" : "text-gray-500")}>
            <span aria-hidden="true" className={cx("flex h-3.5 w-3.5 items-center justify-center rounded-full text-[9px] font-bold", ok ? "bg-emerald-600 text-white" : "border border-gray-300")}>{ok ? "✓" : ""}</span>
            {r.texto}
          </li>
        )
      })}
    </ul>
  )
}

export function Selector({ error, className, children, ...p }: SelectHTMLAttributes<HTMLSelectElement> & { error?: string }) {
  return <select {...p} aria-invalid={Boolean(error)} className={cx(claseEntrada(error), "pr-8", className)}>{children}</select>
}

export function AreaTexto({ error, className, ...p }: TextareaHTMLAttributes<HTMLTextAreaElement> & { error?: string }) {
  return <textarea rows={3} {...p} aria-invalid={Boolean(error)} className={cx(claseEntrada(error), className)} />
}

// ---------------------------------------------------------------- Contenedores
export function Tarjeta({ titulo, acciones, children, className, sinPadding }: { titulo?: ReactNode; acciones?: ReactNode; children: ReactNode; className?: string; sinPadding?: boolean }) {
  return (
    <section className={cx("rounded-xl border border-gray-200 bg-white shadow-sm transition-shadow hover:shadow-md", className)}>
      {(titulo || acciones) && (
        <header className="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-3.5">
          {titulo && <h2 className="flex items-center gap-2 text-sm font-semibold text-gray-900"><span aria-hidden="true" className="h-1.5 w-1.5 shrink-0 rotate-45 bg-marca-500" />{titulo}</h2>}
          {acciones}
        </header>
      )}
      <div className={sinPadding ? "" : "p-5"}>{children}</div>
    </section>
  )
}

export function Encabezado({ titulo, descripcion, acciones, volver }: { titulo: string; descripcion?: string; acciones?: ReactNode; volver?: { to: string; texto: string } }) {
  return (
    <div className="mb-6">
      {volver && <Link to={volver.to} className="no-imprimir mb-2 inline-block text-sm text-gray-500 hover:text-gray-800">← {volver.texto}</Link>}
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight text-noche-900">{titulo}</h1>
          <span aria-hidden="true" className="mt-1.5 block h-1 w-14 rounded-full bg-gradient-to-r from-marca-500 via-marca-400 to-transparent" />
          {descripcion && <p className="mt-2 text-sm text-gray-500">{descripcion}</p>}
        </div>
        {acciones && <div className="no-imprimir flex flex-wrap gap-2">{acciones}</div>}
      </div>
    </div>
  )
}

// ---------------------------------------------------------------- Estado / avisos
export function EstadoPedido({ estado }: { estado: Estado }) {
  const e = ESTADOS[estado]
  return <span className={cx("inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset", e.clase)}>{e.nombre}</span>
}

export function Insignia({ children, tono = "gris" }: { children: ReactNode; tono?: "gris" | "verde" | "rojo" | "azul" | "ambar" }) {
  const t = { gris: "bg-gray-100 text-gray-700", verde: "bg-emerald-50 text-emerald-700", rojo: "bg-red-50 text-red-700", azul: "bg-marca-50 text-marca-700", ambar: "bg-amber-50 text-amber-800" }[tono]
  return <span className={cx("inline-flex items-center whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-medium", t)}>{children}</span>
}

export function Alerta({ tipo = "error", children }: { tipo?: "error" | "exito" | "info"; children: ReactNode }) {
  const t = { error: "border-red-200 bg-red-50 text-red-800", exito: "border-emerald-200 bg-emerald-50 text-emerald-800", info: "border-marca-100 bg-marca-50 text-marca-700" }[tipo]
  return <div role={tipo === "error" ? "alert" : "status"} className={cx("rounded-lg border px-4 py-3 text-sm", t)}>{children}</div>
}

export function Spinner({ className = "h-5 w-5" }: { className?: string }) {
  return <svg className={cx("animate-spin", className)} viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" strokeOpacity=".25" strokeWidth="4" /><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" strokeWidth="4" strokeLinecap="round" /></svg>
}

export function Cargando({ texto = "Cargando..." }: { texto?: string }) {
  return <div className="flex items-center justify-center gap-3 py-16 text-sm text-gray-500"><Spinner />{texto}</div>
}

export function Vacio({ titulo, descripcion, accion }: { titulo: string; descripcion?: string; accion?: ReactNode }) {
  return (
    <div className="flex flex-col items-center justify-center px-6 py-14 text-center">
      <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-xl text-gray-400">∅</div>
      <p className="font-medium text-gray-900">{titulo}</p>
      {descripcion && <p className="mt-1 max-w-sm text-sm text-gray-500">{descripcion}</p>}
      {accion && <div className="mt-4">{accion}</div>}
    </div>
  )
}

export function ErrorCarga({ mensaje, reintentar }: { mensaje: string; reintentar?: () => void }) {
  return (
    <div className="py-10">
      <Alerta>
        {mensaje} {reintentar && <button onClick={reintentar} className="ml-2 font-medium underline">Reintentar</button>}
      </Alerta>
    </div>
  )
}

// ---------------------------------------------------------------- Modal
export function Modal({ abierto, titulo, alCerrar, children, pie, ancho = "max-w-lg" }: { abierto: boolean; titulo: string; alCerrar: () => void; children: ReactNode; pie?: ReactNode; ancho?: string }) {
  useEffect(() => {
    if (!abierto) return
    const esc = (e: KeyboardEvent) => e.key === "Escape" && alCerrar()
    window.addEventListener("keydown", esc)
    return () => window.removeEventListener("keydown", esc)
  }, [abierto, alCerrar])

  if (!abierto) return null
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label={titulo}>
      <div className="absolute inset-0 bg-black/50" onClick={alCerrar} />
      <div className={cx("relative max-h-[90vh] w-full overflow-y-auto rounded-xl bg-white shadow-xl", ancho)}>
        <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
          <h2 className="font-semibold text-gray-900">{titulo}</h2>
          <button onClick={alCerrar} className="rounded-md p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600" aria-label="Cerrar">✕</button>
        </div>
        <div className="px-5 py-4">{children}</div>
        {pie && <div className="flex justify-end gap-2 border-t border-gray-100 bg-gray-50 px-5 py-3">{pie}</div>}
      </div>
    </div>
  )
}

// ---------------------------------------------------------------- Paginación
export function Paginacion({ pagina, ultima, total, desde, hasta, alCambiar }: { pagina: number; ultima: number; total: number; desde: number | null; hasta: number | null; alCambiar: (p: number) => void }) {
  if (total === 0) return null
  return (
    <div className="flex items-center justify-between border-t border-gray-100 px-5 py-3 text-sm text-gray-600">
      <span>{desde}–{hasta} de {total}</span>
      <div className="flex gap-2">
        <Boton variante="secundario" className="px-3 py-1.5" disabled={pagina <= 1} onClick={() => alCambiar(pagina - 1)}>Anterior</Boton>
        <Boton variante="secundario" className="px-3 py-1.5" disabled={pagina >= ultima} onClick={() => alCambiar(pagina + 1)}>Siguiente</Boton>
      </div>
    </div>
  )
}

// ---------------------------------------------------------------- Tabla
/**
 * Tabla del sistema. En pantallas anchas es una tabla normal; en el celular (menos de 640 px) cada fila se
 * muestra como una tarjeta: la primera celda es el título y las demás van como «ETIQUETA ... valor».
 * Las etiquetas salen de los encabezados (th): se copian a cada celda como data-label.
 */
export function Tabla({ children }: { children: ReactNode }) {
  const ref = useRef<HTMLTableElement>(null)
  useLayoutEffect(() => {
    const tabla = ref.current
    if (!tabla) return
    const etiquetar = () => {
      const titulos = [...tabla.querySelectorAll("thead th")].map((th) => th.textContent?.trim() ?? "")
      tabla.querySelectorAll("tbody tr, tfoot tr").forEach((tr) => {
        let col = 0
        ;[...tr.children].forEach((celda) => {
          const etiqueta = titulos[col] ?? ""
          if (celda.getAttribute("data-label") !== etiqueta) celda.setAttribute("data-label", etiqueta)
          col += Number(celda.getAttribute("colspan")) || 1
        })
      })
    }
    etiquetar()
    const obs = new MutationObserver(etiquetar)
    obs.observe(tabla, { childList: true, subtree: true })
    return () => obs.disconnect()
  }, [])
  return <div className="tabla-tarjetas overflow-x-auto"><table ref={ref} className="min-w-full divide-y divide-gray-100 text-sm">{children}</table></div>
}
export const th = "px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 bg-gray-50 whitespace-nowrap"
export const td = "px-3 py-3 text-gray-700 align-middle"

// ---------------------------------------------------------------- Avisos flotantes (toast)
type Aviso = { id: number; texto: string; tipo: "exito" | "error" }
const AvisoCtx = createContext<(texto: string, tipo?: "exito" | "error") => void>(() => {})

export function AvisosProvider({ children }: { children: ReactNode }) {
  const [avisos, setAvisos] = useState<Aviso[]>([])
  const avisar = useCallback((texto: string, tipo: "exito" | "error" = "exito") => {
    const id = Date.now() + Math.random()
    setAvisos((a) => [...a, { id, texto, tipo }])
    setTimeout(() => setAvisos((a) => a.filter((x) => x.id !== id)), 4500)
  }, [])

  return (
    <AvisoCtx.Provider value={avisar}>
      {children}
      <div className="no-imprimir fixed bottom-4 right-4 z-[60] flex w-80 flex-col gap-2" aria-live="polite">
        {avisos.map((a) => (
          <div key={a.id} className={cx("rounded-lg px-4 py-3 text-sm text-white shadow-lg", a.tipo === "exito" ? "bg-noche-800 ring-1 ring-marca-500/50" : "bg-red-600")}>{a.texto}</div>
        ))}
      </div>
    </AvisoCtx.Provider>
  )
}

// eslint-disable-next-line react-refresh/only-export-components
export const useAvisar = () => useContext(AvisoCtx)

// ---------------------------------------------------------------- Imagen de vestimenta (con reemplazo si no hay foto)
export function FotoVestimenta({ url, nombre, className, danza, tipo = null }: { url: string | null | undefined; nombre: string; className?: string; danza?: string | null; tipo?: string | null }) {
  const [fallo, setFallo] = useState(false)
  if (url && !fallo) return <img src={url} alt={nombre} onError={() => setFallo(true)} className={cx("object-cover", className)} />
  return <IlustracionDanza danza={danza} nombre={nombre} tipo={tipo} className={className} />
}

export function Dato({ etiqueta, children }: { etiqueta: string; children: ReactNode }) {
  return (
    <div>
      <dt className="text-xs font-medium uppercase tracking-wide text-gray-500">{etiqueta}</dt>
      <dd className="mt-1 text-sm text-gray-900">{children}</dd>
    </div>
  )
}

/* Campo para el código OTP de 6 dígitos: solo números, teclado numérico en celulares y autocompletado del SMS/correo. */
export function EntradaCodigo({ valor, alCambiar, error, autoFocus = true }: { valor: string; alCambiar: (v: string) => void; error?: string; autoFocus?: boolean }) {
  return (
    <input
      value={valor}
      onChange={(e) => alCambiar(e.target.value.replace(/\D/g, "").slice(0, 6))}
      inputMode="numeric"
      autoComplete="one-time-code"
      autoFocus={autoFocus}
      maxLength={6}
      aria-label="Código de 6 dígitos"
      aria-invalid={Boolean(error)}
      placeholder="••••••"
      className={`w-full rounded-lg border bg-white px-4 py-3 text-center font-mono text-2xl tracking-[0.6em] text-gray-900 outline-none transition focus:ring-2 ${error ? "border-red-400 focus:ring-red-200" : "border-gray-300 focus:border-marca-500 focus:ring-marca-200"}`}
    />
  )
}
