import { useEffect, useState } from "react"
import { Link, NavLink, Outlet, useLocation, useNavigate } from "react-router-dom"
import { useAuth } from "../lib/auth"
import { enlaceWhatsapp, useNegocio } from "../lib/negocio"
import { IconoFacebook, IconoInstagram, IconoTiktok, IconoWhatsapp } from "../components/ui/Iconos"
import BotonesFlotantes, { BotonTema } from "./BotonesFlotantes"
import Logo from "./Logo"

/* Encabezado: Inicio, Catálogo, Confección por cantidad, Niños, Tiendas, Nosotros, Contacto, Iniciar sesión y Registrarse. */
const enlace = ({ isActive }: { isActive: boolean }) =>
  `rounded-md px-3 py-2 text-sm font-medium transition ${isActive ? "text-marca-400" : "text-noche-300 hover:text-white"}`

const botonClaro = "inline-flex items-center whitespace-nowrap rounded-lg px-4 py-2 text-sm font-medium text-white ring-1 ring-inset ring-white/20 hover:bg-white/10 transition"
const botonDorado = "inline-flex items-center whitespace-nowrap rounded-lg px-4 py-2 text-sm font-semibold text-noche-900 bg-marca-500 hover:bg-marca-400 shadow-sm transition"

export function EncabezadoPublico() {
  const { usuario, salir } = useAuth()
  const { negocio } = useNegocio()
  const navegar = useNavigate()
  const ubicacion = useLocation()
  const [menu, setMenu] = useState(false)

  useEffect(() => { setMenu(false) }, [ubicacion.pathname, ubicacion.search])

  // Las secciones con # bajan sin recargar la página
  useEffect(() => {
    if (!ubicacion.hash) { window.scrollTo({ top: 0 }); return }
    let intentos = 0
    const buscar = () => {
      const el = document.getElementById(ubicacion.hash.slice(1))
      if (el) el.scrollIntoView({ behavior: "smooth", block: "start" })
      else if (intentos++ < 20) setTimeout(buscar, 50)
    }
    buscar()
  }, [ubicacion.pathname, ubicacion.hash])

  const cerrarSesion = async () => {
    await salir()
    navegar("/")
  }

  const ninos = ubicacion.pathname === "/catalogo" && ubicacion.search.includes("Ni%C3%B1o")
  const enlaces = (
    <>
      <NavLink to="/" end className={enlace}>Inicio</NavLink>
      <NavLink to="/catalogo" className={({ isActive }) => enlace({ isActive: isActive && !ninos })}>Catálogo</NavLink>
      <NavLink to="/confeccion" className={enlace}>Confección por cantidad</NavLink>
      {/* "Niños" y "Tiendas" solo los ve el administrador */}
      {usuario?.rol === "admin" && <>
        <Link to="/catalogo?tipo=Ni%C3%B1o" className={enlace({ isActive: ninos })}>Niños</Link>
        <NavLink to="/tiendas" className={enlace}>Tiendas</NavLink>
      </>}
      <NavLink to="/nosotros" className={enlace}>Nosotros</NavLink>
      <NavLink to="/contacto" className={enlace}>Contacto</NavLink>
    </>
  )

  return (
    <header className="seccion-oscura sticky top-0 z-40 border-b border-marca-500/20 bg-noche-900/90 backdrop-blur-xl">
      <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-3 px-4 sm:px-6">
        <div className="flex min-w-0 items-center gap-6">
          <Logo oscuro nombre={negocio.nombre_negocio} />
          <nav className="hidden items-center xl:flex">{enlaces}</nav>
        </div>
        <div className="flex items-center gap-2">
          <BotonTema />
          {usuario ? (
            <>
              <Link to={usuario.rol === "admin" ? "/admin" : "/mi-panel"} className="flex items-center gap-2 rounded-lg py-1 pl-1 pr-2 text-sm text-white transition hover:bg-white/10">
                <span className="flex h-8 w-8 items-center justify-center rounded-full bg-marca-500 font-semibold text-noche-900">{usuario.name.charAt(0)}</span>
                <span className="hidden sm:inline">{usuario.rol === "admin" ? "Panel administrativo" : "Mi panel"}</span>
              </Link>
              <span className="hidden md:flex"><button onClick={cerrarSesion} className={botonClaro}>Cerrar sesión</button></span>
            </>
          ) : (
            <span className="hidden gap-2 sm:flex">
              <Link to="/login" className={botonClaro}>Iniciar sesión</Link>
              <Link to="/registro" className={botonDorado}>Registrarse</Link>
            </span>
          )}
          <button className="rounded-lg p-2 text-white ring-1 ring-inset ring-white/15 xl:hidden" onClick={() => setMenu(!menu)} aria-label="Abrir menú" aria-expanded={menu}>☰</button>
        </div>
      </div>
      {menu && (
        <div className="border-t border-white/10 px-4 py-3 xl:hidden">
          <nav className="flex flex-col">{enlaces}</nav>
          <div className="mt-3 flex gap-2 border-t border-white/10 pt-3">
            {usuario ? <button onClick={cerrarSesion} className={botonClaro}>Cerrar sesión</button> : (
              <>
                <Link to="/login" className={botonClaro}>Iniciar sesión</Link>
                <Link to="/registro" className={botonDorado}>Registrarse</Link>
              </>
            )}
          </div>
        </div>
      )}
    </header>
  )
}

/* Pie de página: información del negocio, redes, políticas y contacto. */
function PiePagina() {
  const { negocio: n } = useNegocio()
  const { usuario } = useAuth()
  const redes = [
    { url: n.facebook, nombre: "Facebook", Icono: IconoFacebook },
    { url: n.instagram, nombre: "Instagram", Icono: IconoInstagram },
    { url: n.tiktok, nombre: "TikTok", Icono: IconoTiktok },
    { url: enlaceWhatsapp(n.whatsapp), nombre: "WhatsApp", Icono: IconoWhatsapp },
  ].filter((r) => r.url && r.url !== "#")

  // Pie corto: nombre, enlaces principales y contacto en una sola franja
  return (
    <footer className="seccion-oscura bg-noche-900 text-noche-300">
      <div className="mx-auto flex max-w-7xl flex-col gap-5 px-4 py-8 text-sm sm:px-6 md:flex-row md:items-center md:justify-between">
        <div>
          <Logo oscuro nombre={n.nombre_negocio} />
          <p className="mt-1 text-xs">{n.direccion}, {n.ciudad} · {n.horario}</p>
        </div>
        <nav className="flex flex-wrap gap-x-5 gap-y-2" aria-label="Pie de página">
          <Link to="/catalogo" className="hover:text-marca-400">Catálogo</Link>
          <Link to="/confeccion" className="hover:text-marca-400">Confección</Link>
          <Link to="/nosotros" className="hover:text-marca-400">Nosotros</Link>
          <Link to="/contacto" className="hover:text-marca-400">Contacto</Link>
          <Link to="/terminos" className="hover:text-marca-400">Términos</Link>
          {usuario?.rol === "admin" && <Link to="/tiendas" className="hover:text-marca-400">Tiendas</Link>}
        </nav>
        <div className="flex gap-2">
          {redes.map(({ url, nombre, Icono }) => (
            <a key={nombre} href={url} target="_blank" rel="noreferrer" aria-label={nombre} title={nombre}
              className="flex h-9 w-9 items-center justify-center rounded-full bg-white/5 text-marca-400 ring-1 ring-white/10 transition hover:bg-marca-500 hover:text-noche-900">
              <Icono className="h-4 w-4" />
            </a>
          ))}
        </div>
      </div>
      <p className="border-t border-white/10 py-3 text-center text-xs">© {new Date().getFullYear()} {n.nombre_negocio} · {n.ciudad}</p>
    </footer>
  )
}

/* Botón flotante de WhatsApp */
function BotonWhatsapp() {
  const { negocio } = useNegocio()
  if (!negocio.whatsapp) return null
  return (
    <a href={enlaceWhatsapp(negocio.whatsapp)} target="_blank" rel="noreferrer" aria-label="Escríbenos por WhatsApp" title="Escríbenos por WhatsApp"
      className="no-imprimir fixed bottom-4 left-4 z-50 flex h-12 w-12 items-center justify-center rounded-full bg-[#1f7a4d] text-white shadow-xl shadow-black/30 transition hover:scale-105">
      <IconoWhatsapp className="h-6 w-6" />
    </a>
  )
}

export default function LayoutPublico() {
  return (
    <div className="flex min-h-screen flex-col">
      <EncabezadoPublico />
      <main className="flex-1">
        <Outlet />
      </main>
      <PiePagina />
      <BotonesFlotantes />
      <BotonWhatsapp />
    </div>
  )
}
