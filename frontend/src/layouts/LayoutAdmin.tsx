import { useState } from "react"
import { NavLink, Outlet, useLocation, useNavigate } from "react-router-dom"
import { useAuth } from "../lib/auth"
import { useTema } from "../lib/tema"
import Logo from "./Logo"

/* Íconos del menú (trazos simples) */
const ICONOS: Record<string, string> = {
  "/admin": "M3 12l9-8 9 8M5 10v10h5v-6h4v6h5V10",
  "/admin/clientes": "M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M21 19v-1a4 4 0 0 0-3-3.8M16 3.2a3.5 3.5 0 0 1 0 6.6",
  "/admin/vestimentas": "M8 3l4 3 4-3 4 4-3 3v11H7V10L4 7z",
  "/admin/cotizaciones": "M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6",
  "/admin/pedidos": "M5 4h14v16H5zM9 8h6M9 12h6M9 16h3",
  "/admin/pagos": "M3 6h18v12H3zM3 10h18M7 15h4",
  "/admin/reportes": "M4 20V10M10 20V4M16 20v-7M22 20H2",
  "/admin/accesos": "M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z",
  "/admin/prendas": "M9 3h6l1 4h4v4h-3v10H7V11H4V7h4z",
  "/admin/materiales": "M4 7l8-4 8 4-8 4zM4 12l8 4 8-4M4 17l8 4 8-4",
  "/admin/consultas": "M4 5h16v11H8l-4 4z",
  "/admin/configuracion": "M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M19 12l2-1-2-4-2 1-2-1V5h-4l-1 2-2 1-2-1-2 4 2 1v2l-2 1 2 4 2-1 2 1 1 2h4l1-2 2-1 2 1 2-4-2-1z",
}
const Icono = ({ to }: { to: string }) => (
  <svg aria-hidden="true" className="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d={ICONOS[to] ?? "M5 12h14"} /></svg>
)

const saludo = () => { const h = new Date().getHours(); return h < 12 ? "Buenos días" : h < 19 ? "Buenas tardes" : "Buenas noches" }

/* Menú administrativo */
const SECCIONES = [
  { titulo: "Principal", enlaces: [{ to: "/admin", texto: "Dashboard", end: true }] },
  // Lo que se atiende cada día: un solo lugar por tarea
  { titulo: "Atención al cliente", enlaces: [
    { to: "/admin/pedidos", texto: "Pedidos" },
    { to: "/admin/cotizaciones", texto: "Cotizaciones" },
    { to: "/admin/pagos", texto: "Pagos" },
    { to: "/admin/clientes", texto: "Clientes" },
    { to: "/admin/consultas", texto: "Consultas" },
  ] },
  { titulo: "Catálogo y taller", enlaces: [
    { to: "/admin/vestimentas", texto: "Catálogo de trajes" },
    { to: "/admin/prendas", texto: "Prendas para alquiler" },
    { to: "/admin/materiales", texto: "Materiales e inventario" },
  ] },
  { titulo: "Análisis", enlaces: [{ to: "/admin/reportes", texto: "Reportes" }, { to: "/admin/accesos", texto: "Accesos al sistema" }] },
  { titulo: "Sistema", enlaces: [{ to: "/admin/configuracion", texto: "Configuración" }] },
]

export default function LayoutAdmin() {
  const { usuario, salir } = useAuth()
  const navegar = useNavigate()
  const [abierto, setAbierto] = useState(false)
  const { oscuro, alternar } = useTema()
  const ubicacion = useLocation()
  const fecha = new Date().toLocaleDateString("es-BO", { weekday: "long", day: "numeric", month: "long" })
  const hoy = fecha.charAt(0).toUpperCase() + fecha.slice(1)

  const menu = (
    <nav className="flex flex-1 flex-col gap-5 overflow-y-auto px-3 py-5">
      {SECCIONES.map((s) => (
        <div key={s.titulo}>
          <p className="px-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-noche-300/70">{s.titulo}</p>
          {s.enlaces.map((e) => (
            <NavLink
              key={e.to}
              to={e.to}
              end={"end" in e}
              onClick={() => setAbierto(false)}
              className={({ isActive }) => `group relative flex items-center gap-2.5 rounded-lg px-3 py-1.5 text-sm font-medium transition ${isActive ? "bg-marca-500 text-noche-900 shadow-sm" : "text-noche-300 hover:translate-x-0.5 hover:bg-white/5 hover:text-white"}`}
            >
              <Icono to={e.to} />
              {e.texto}
            </NavLink>
          ))}
        </div>
      ))}
      <div className="mt-auto border-t border-white/10 pt-4">
        <button onClick={alternar} className="block w-full rounded-lg px-3 py-2 text-left text-sm text-noche-300 hover:bg-white/5 hover:text-white">{oscuro ? "☀ Modo claro" : "☾ Modo oscuro"}</button>
        <NavLink to="/" className="block rounded-lg px-3 py-2 text-sm text-noche-300 hover:bg-white/5 hover:text-white">Ver sitio público ↗</NavLink>
        <NavLink to="/admin/cuenta" onClick={() => setAbierto(false)} className={({ isActive }) => `block rounded-lg px-3 py-2 text-sm ${isActive ? "bg-marca-500 text-noche-900" : "text-noche-300 hover:bg-white/5 hover:text-white"}`}>Mi cuenta</NavLink>
        <button onClick={async () => { await salir(); navegar("/login") }} className="block w-full rounded-lg px-3 py-2 text-left text-sm text-noche-300 hover:bg-white/5 hover:text-white">Cerrar sesión</button>
      </div>
    </nav>
  )

  return (
    <div className="min-h-screen lg:flex">
      <aside className="seccion-oscura no-imprimir sticky top-0 hidden h-screen w-64 shrink-0 flex-col bg-noche-900 lg:flex">
        <div className="franja-aguayo" aria-hidden="true" />
        <div className="flex h-16 flex-col justify-center border-b border-white/10 px-5"><Logo to="/admin" oscuro /><span className="text-[11px] uppercase tracking-[0.18em] text-noche-300">Panel del negocio</span></div>
        {menu}
      </aside>

      {abierto && (
        <div className="no-imprimir fixed inset-0 z-50 lg:hidden">
          <div className="absolute inset-0 bg-noche-950/60" onClick={() => setAbierto(false)} />
          <aside className="seccion-oscura relative flex h-full w-72 flex-col bg-noche-900">
            <div className="franja-aguayo" aria-hidden="true" />
        <div className="flex h-16 flex-col justify-center border-b border-white/10 px-5"><Logo to="/admin" oscuro /><span className="text-[11px] uppercase tracking-[0.18em] text-noche-300">Panel del negocio</span></div>
            {menu}
          </aside>
        </div>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="no-imprimir sticky top-0 z-30 flex h-16 items-center justify-between border-b border-gray-200 bg-white/90 px-4 backdrop-blur sm:px-6">
          <button className="rounded-md p-2 text-gray-600 lg:hidden" onClick={() => setAbierto(true)} aria-label="Abrir menú">☰</button>
          <div className="hidden sm:block">
            <p className="text-sm font-semibold text-noche-900">{saludo()}, {usuario?.name.split(" ")[0]}</p>
            <p className="text-xs text-gray-500">{hoy}</p>
          </div>
          <div className="ml-auto flex items-center gap-3">
            <button onClick={alternar} aria-label={oscuro ? "Cambiar a modo claro" : "Cambiar a modo oscuro"} title={oscuro ? "Modo claro" : "Modo oscuro"}
              className="flex h-9 w-9 items-center justify-center rounded-full text-gray-600 ring-1 ring-gray-200 transition hover:bg-gray-50 hover:text-noche-900">
              {oscuro
                ? <svg aria-hidden="true" className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /></svg>
                : <svg aria-hidden="true" className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z" /></svg>}
            </button>
            <div className="text-right">
              <p className="text-sm font-medium text-gray-900">{usuario?.name}</p>
              <p className="text-xs text-gray-500">Administrador</p>
            </div>
            <span className="flex h-9 w-9 items-center justify-center rounded-full bg-noche-900 text-sm font-semibold text-marca-400">{usuario?.name.charAt(0)}</span>
          </div>
        </header>
        <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:py-8">
          <div key={ubicacion.pathname} className="entrada"><Outlet /></div>
        </main>
      </div>
    </div>
  )
}
