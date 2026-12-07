import { useState } from "react"
import { NavLink, Outlet, useNavigate } from "react-router-dom"
import { useAuth } from "../lib/auth"
import { useTema } from "../lib/tema"
import Logo from "./Logo"

/* Menú administrativo */
const SECCIONES = [
  { titulo: "Principal", enlaces: [{ to: "/admin", texto: "Dashboard", end: true }] },
  { titulo: "Gestión", enlaces: [
    { to: "/admin/clientes", texto: "Usuarios" },
    { to: "/admin/vestimentas", texto: "Catálogo y categorías" },
    { to: "/admin/alquileres", texto: "Alquileres" },
    { to: "/admin/confeccion", texto: "Confección en proceso" },
    { to: "/admin/cotizaciones", texto: "Cotizaciones" },
    { to: "/admin/pedidos", texto: "Pedidos" },
    { to: "/admin/adelantos-qr", texto: "Adelantos por QR" },
  ] },
  { titulo: "Análisis", enlaces: [{ to: "/admin/reportes", texto: "Reportes" }, { to: "/admin/accesos", texto: "Accesos al sistema" }] },
  { titulo: "Taller", enlaces: [{ to: "/admin/prendas", texto: "Prendas para alquiler" }, { to: "/admin/materiales", texto: "Materiales e inventario" }, { to: "/admin/consultas", texto: "Consultas" }] },
  { titulo: "Sistema", enlaces: [{ to: "/admin/configuracion", texto: "Configuración" }] },
]

export default function LayoutAdmin() {
  const { usuario, salir } = useAuth()
  const navegar = useNavigate()
  const [abierto, setAbierto] = useState(false)
  const { oscuro, alternar } = useTema()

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
              className={({ isActive }) => `block rounded-lg px-3 py-1.5 text-sm font-medium ${isActive ? "bg-marca-500 text-noche-900" : "text-noche-300 hover:bg-white/5 hover:text-white"}`}
            >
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
        <div className="flex h-16 items-center border-b border-white/10 px-5"><Logo to="/admin" oscuro /></div>
        {menu}
      </aside>

      {abierto && (
        <div className="no-imprimir fixed inset-0 z-50 lg:hidden">
          <div className="absolute inset-0 bg-noche-950/60" onClick={() => setAbierto(false)} />
          <aside className="seccion-oscura relative flex h-full w-72 flex-col bg-noche-900">
            <div className="flex h-16 items-center border-b border-white/10 px-5"><Logo to="/admin" oscuro /></div>
            {menu}
          </aside>
        </div>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="no-imprimir flex h-16 items-center justify-between border-b border-gray-200 bg-white px-4 sm:px-6">
          <button className="rounded-md p-2 text-gray-600 lg:hidden" onClick={() => setAbierto(true)} aria-label="Abrir menú">☰</button>
          <div className="ml-auto flex items-center gap-3">
            <div className="text-right">
              <p className="text-sm font-medium text-gray-900">{usuario?.name}</p>
              <p className="text-xs text-gray-500">Administrador</p>
            </div>
            <span className="flex h-9 w-9 items-center justify-center rounded-full bg-noche-900 text-sm font-semibold text-marca-400">{usuario?.name.charAt(0)}</span>
          </div>
        </header>
        <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:py-8">
          <Outlet />
        </main>
      </div>
    </div>
  )
}
