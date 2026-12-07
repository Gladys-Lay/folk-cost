import { BrowserRouter, Navigate, Route, Routes } from "react-router-dom"
import { AuthProvider } from "./lib/auth"
import { TemaProvider } from "./lib/tema"
import { NegocioProvider } from "./lib/negocio"
import { AvisosProvider } from "./components/ui"
import LayoutPublico from "./layouts/LayoutPublico"
import LayoutAcceso from "./layouts/LayoutAcceso"
import LayoutAdmin from "./layouts/LayoutAdmin"
import RequiereRol from "./layouts/RequiereRol"

import Inicio from "./pages/publico/Inicio"
import Catalogo from "./pages/publico/Catalogo"
import VestimentaDetalle from "./pages/publico/VestimentaDetalle"
import Login from "./pages/publico/Login"
import Registro from "./pages/publico/Registro"
import RecuperarContrasena from "./pages/publico/RecuperarContrasena"
import NoEncontrado from "./pages/publico/NoEncontrado"
import Confeccion from "./pages/publico/Confeccion"
import Nosotros from "./pages/publico/Nosotros"
import Contacto from "./pages/publico/Contacto"
import MiPanel from "./pages/cliente/MiPanel"
import MiCotizacion from "./pages/cliente/MiCotizacion"

import MisPedidos from "./pages/cliente/MisPedidos"
import MiPedido from "./pages/cliente/MiPedido"
import MiCuenta from "./pages/cliente/MiCuenta"

import Dashboard from "./pages/admin/Dashboard"
import Pedidos from "./pages/admin/Pedidos"
import PedidoDetalle from "./pages/admin/PedidoDetalle"
import Clientes from "./pages/admin/Clientes"
import ClienteDetalle from "./pages/admin/ClienteDetalle"
import Vestimentas from "./pages/admin/Vestimentas"
import VestimentaForm from "./pages/admin/VestimentaForm"
import Materiales from "./pages/admin/Materiales"
import MaterialDetalle from "./pages/admin/MaterialDetalle"
import Reportes from "./pages/admin/Reportes"
import Accesos from "./pages/admin/Accesos"
import Prendas from "./pages/admin/Prendas"
import Cotizaciones from "./pages/admin/Cotizaciones"
import CotizacionDetalle from "./pages/admin/CotizacionDetalle"
import Configuracion from "./pages/admin/Configuracion"
import Consultas from "./pages/admin/Consultas"
import AdelantosQr from "./pages/admin/AdelantosQr"
import Recibo from "./pages/comun/Recibo"
import ReciboAdelanto from "./pages/comun/ReciboAdelanto"
import VerificarRecibo from "./pages/publico/VerificarRecibo"
import TiendasPublicas from "./pages/publico/Tiendas"
import TiendaDetalle from "./pages/publico/TiendaDetalle"
import Terminos from "./pages/publico/Terminos"

/*
  MAPA DEL SITIO
  Público:   /  /catalogo  /catalogo/:id  /login  /registro  /recuperar-contrasena (correo → código → nueva contraseña)
  Cliente:   /mis-pedidos  /mis-pedidos/:id  /mi-cuenta
  Admin:     /admin  /admin/pedidos(/:id)  /admin/clientes(/:id)  /admin/vestimentas(/nueva|/:id)
             /admin/materiales(/:id)  /admin/danzas  /admin/reportes  /admin/accesos  /admin/cuenta
*/
export default function App() {
  return (
    <BrowserRouter>
      <TemaProvider>
      <NegocioProvider>
      <AuthProvider>
        <AvisosProvider>
          <Routes>
            <Route element={<LayoutAcceso />}>
              <Route path="/login" element={<Login />} />
              <Route path="/registro" element={<Registro />} />
              <Route path="/recuperar-contrasena" element={<RecuperarContrasena />} />
              <Route path="/restablecer-contrasena" element={<Navigate to="/recuperar-contrasena" replace />} />
            </Route>

            {/* Recibos imprimibles (sin encabezado ni menú) */}
            <Route path="/mis-pedidos/cotizaciones/:id/recibo-adelanto" element={<RequiereRol rol="cliente"><ReciboAdelanto /></RequiereRol>} />
            <Route path="/mis-pedidos/:id/recibo" element={<RequiereRol rol="cliente"><Recibo /></RequiereRol>} />
            <Route path="/admin/pedidos/:id/recibo" element={<RequiereRol rol="admin"><Recibo admin /></RequiereRol>} />

            <Route element={<LayoutPublico />}>
              <Route path="/tiendas" element={<TiendasPublicas />} />
              <Route path="/tiendas/:id" element={<TiendaDetalle />} />
              <Route path="/terminos" element={<Terminos />} />
              <Route path="/verificar/:codigo" element={<VerificarRecibo />} />
              <Route path="/" element={<Inicio />} />
              <Route path="/catalogo" element={<Catalogo />} />
              <Route path="/catalogo/:id" element={<VestimentaDetalle />} />
              <Route path="/confeccion" element={<RequiereRol rol="cliente"><Confeccion /></RequiereRol>} />
              <Route path="/nosotros" element={<Nosotros />} />
              <Route path="/contacto" element={<Contacto />} />
              <Route path="/mi-panel" element={<RequiereRol rol="cliente"><MiPanel /></RequiereRol>} />
              <Route path="/mis-pedidos/cotizaciones/:id" element={<RequiereRol rol="cliente"><MiCotizacion /></RequiereRol>} />

              <Route path="/mis-pedidos" element={<RequiereRol rol="cliente"><MisPedidos /></RequiereRol>} />
              <Route path="/mis-pedidos/:id" element={<RequiereRol rol="cliente"><MiPedido /></RequiereRol>} />
              <Route path="/mi-cuenta" element={<RequiereRol rol="cliente"><MiCuenta /></RequiereRol>} />

              <Route path="*" element={<NoEncontrado />} />
            </Route>

            <Route path="/admin" element={<RequiereRol rol="admin"><LayoutAdmin /></RequiereRol>}>
              <Route index element={<Dashboard />} />
              <Route path="pedidos" element={<Pedidos />} />
              <Route path="alquileres" element={<Pedidos tipo="alquiler" />} />
              <Route path="confeccion" element={<Pedidos tipo="confeccion" />} />
              <Route path="cotizaciones" element={<Cotizaciones />} />
              <Route path="cotizaciones/:id" element={<CotizacionDetalle />} />
              <Route path="configuracion" element={<Configuracion />} />
              <Route path="consultas" element={<Consultas />} />
              <Route path="adelantos-qr" element={<AdelantosQr />} />
              <Route path="categorias" element={<Navigate to="/admin/vestimentas?ver=categorias" replace />} />
              <Route path="pedidos/:id" element={<PedidoDetalle />} />
              <Route path="clientes" element={<Clientes />} />
              <Route path="clientes/:id" element={<ClienteDetalle />} />
              <Route path="vestimentas" element={<Vestimentas />} />
              <Route path="vestimentas/nueva" element={<VestimentaForm />} />
              <Route path="vestimentas/:id" element={<VestimentaForm />} />
              <Route path="materiales" element={<Materiales />} />
              <Route path="materiales/:id" element={<MaterialDetalle />} />
              <Route path="danzas" element={<Navigate to="/admin/vestimentas?ver=categorias" replace />} />
              <Route path="reportes" element={<Reportes />} />
              <Route path="accesos" element={<Accesos />} />
              <Route path="prendas" element={<Prendas />} />
              <Route path="cuenta" element={<div className="max-w-3xl"><MiCuenta /></div>} />
            </Route>
          </Routes>
        </AvisosProvider>
      </AuthProvider>
      </NegocioProvider>
      </TemaProvider>
    </BrowserRouter>
  )
}
