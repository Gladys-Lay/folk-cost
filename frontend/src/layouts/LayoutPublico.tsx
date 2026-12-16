import { useEffect, useState } from "react"
import { Link, NavLink, Outlet, useLocation, useNavigate } from "react-router-dom"
import { useAuth } from "../lib/auth"
import { enlaceWhatsapp, useNegocio } from "../lib/negocio"
import { IconoFacebook, IconoInstagram, IconoTiktok, IconoWhatsapp } from "../components/ui/Iconos"
import BotonesFlotantes, { BotonTema } from "./BotonesFlotantes"
import Logo from "./Logo"

/* Encabezado: Inicio, Catálogo, Confección por cantidad, Niños, Nosotros, Contacto, Iniciar sesión y Registrarse. */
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
      {/* "Niños" solo lo ve el administrador */}
      {usuario?.rol === "admin" && <Link to="/catalogo?tipo=Ni%C3%B1o" className={enlace({ isActive: ninos })}>Niños</Link>}
      <NavLink to="/nosotros" className={enlace}>Nosotros</NavLink>
      <NavLink to="/contacto" className={enlace}>Contacto</NavLink>
    </>
  )

  return (
    <header className="seccion-oscura sticky top-0 z-40 border-b border-marca-500/20 bg-noche-900/90 backdrop-blur-xl">
      <div className="franja-aguayo" aria-hidden="true" />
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

/* Pie de página: quiénes somos (zona Los Andes), dónde atendemos, cómo contactarnos y cómo se paga. Sin repetir el menú. */
function PiePagina() {
  const { negocio: n } = useNegocio()
  const redes = [
    { url: n.facebook, nombre: "Facebook", Icono: IconoFacebook },
    { url: n.instagram, nombre: "Instagram", Icono: IconoInstagram },
    { url: n.tiktok, nombre: "TikTok", Icono: IconoTiktok },
    { url: enlaceWhatsapp(n.whatsapp), nombre: "WhatsApp", Icono: IconoWhatsapp },
  ].filter((r) => r.url && r.url !== "#")
  const titulo = "mb-3 text-xs font-semibold uppercase tracking-[0.16em] text-marca-400"

  return (
    <footer className="seccion-oscura relative bg-noche-900 text-noche-300">
      <div className="franja-aguayo" aria-hidden="true" />
      <div className="mx-auto grid max-w-7xl gap-8 px-4 py-10 text-sm sm:grid-cols-2 sm:px-6 lg:grid-cols-[1.4fr_1fr_1fr_1fr]">
        <div>
          <Logo oscuro nombre={n.nombre_negocio} />
          <p className="mt-3 max-w-xs leading-relaxed">Alquiler y confección de vestimentas folklóricas bolivianas, como trabajan los puestos de la <strong className="font-semibold text-white">zona Los Andes</strong> de La Paz.</p>
          <div className="mt-4 flex gap-2">
            {redes.map(({ url, nombre, Icono }) => (
              <a key={nombre} href={url} target="_blank" rel="noreferrer" aria-label={nombre} title={nombre}
                className="flex h-9 w-9 items-center justify-center rounded-full bg-white/5 text-marca-400 ring-1 ring-white/10 transition hover:-translate-y-0.5 hover:bg-marca-500 hover:text-noche-900">
                <Icono className="h-4 w-4" />
              </a>
            ))}
          </div>
        </div>
        <div>
          <p className={titulo}>Dónde atendemos</p>
          <p className="text-white">{n.direccion}</p>
          <p>{n.ciudad}</p>
          {n.horario && <p className="mt-2"><span className="block text-xs text-noche-300">Horario</span><span className="text-white">{n.horario}</span></p>}
        </div>
        <div>
          <p className={titulo}>Contacto</p>
          <ul className="space-y-1.5">
            {n.whatsapp && <li><a href={enlaceWhatsapp(n.whatsapp)} target="_blank" rel="noreferrer" className="text-white hover:text-marca-400">WhatsApp {n.whatsapp.replace(/^591/, "")}</a></li>}
            {n.telefono && <li>Teléfono <span className="text-white">{n.telefono}</span></li>}
            {n.correo && <li><a href={`mailto:${n.correo}`} className="text-white hover:text-marca-400">{n.correo}</a></li>}
          </ul>
        </div>
        <div>
          <p className={titulo}>Pagos y garantía</p>
          <ul className="space-y-1.5">
            <li>Alquiler: reserva con el <span className="text-white">{Math.round((n.porcentaje_reserva ?? 0.3) * 100)} % de adelanto por QR</span></li>
            <li>Confección: <span className="text-white">{Math.round((n.porcentaje_adelanto_confeccion ?? 0.1) * 100)} % de adelanto</span>, aceptado por el taller</li>
            <li>Garantía: documento del cliente; en grupos de <span className="text-white">{n.grupo_grande_desde || 24}+ prendas</span>, del encargado y efectivo</li>
            <li>Constancia de la garantía <span className="text-white">por correo</span></li>
            <li>Devolución hasta <span className="text-white">3 días</span> después del recojo</li>
          </ul>
        </div>
      </div>
      <div className="border-t border-white/10">
        <p className="mx-auto max-w-7xl px-4 py-3 text-center text-xs sm:px-6">
          © {new Date().getFullYear()} {n.nombre_negocio} · Zona Los Andes, La Paz, Bolivia · <Link to="/terminos" className="underline-offset-2 hover:text-marca-400 hover:underline">Términos y condiciones</Link>
        </p>
      </div>
    </footer>
  )
}

/* Botón flotante de WhatsApp */
function BotonWhatsapp() {
  const { negocio } = useNegocio()
  if (!negocio.whatsapp) return null
  return (
    <a href={enlaceWhatsapp(negocio.whatsapp)} target="_blank" rel="noreferrer" aria-label="Escríbenos por WhatsApp" title="Escríbenos por WhatsApp"
      className="no-imprimir fixed bottom-5 right-5 z-40 flex h-14 w-14 items-center justify-center rounded-full bg-[#1f7a4d] text-white shadow-xl shadow-black/30 transition hover:scale-105">
      <IconoWhatsapp className="h-6 w-6" />
    </a>
  )
}

export default function LayoutPublico() {
  return (
    <div className="flex min-h-screen flex-col">
      <EncabezadoPublico />
      <main className="flex-1">
        <div key={useLocation().pathname} className="entrada"><Outlet /></div>
      </main>
      <PiePagina />
      <BotonesFlotantes sobreWhatsapp />
      <BotonWhatsapp />
    </div>
  )
}
