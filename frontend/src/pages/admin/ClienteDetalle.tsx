import { useState } from "react"
import { Link, useParams } from "react-router-dom"
import { api, mensajeDe } from "../../lib/api"
import { bs, ESTADO_COTIZACION, fecha, hoyISO, sumarDias } from "../../lib/formato"
import type { Cotizacion, Pedido, Usuario } from "../../lib/tipos"
import UsuarioModal from "./UsuarioModal"
import { useCarga } from "../../lib/useCarga"
import { Boton, BotonLink, Cargando, Dato, Encabezado, EstadoPedido, ErrorCarga, Insignia, Tabla, Tarjeta, td, th, useAvisar, Vacio } from "../../components/ui"
import { Indicador } from "../../components/charts"

export default function ClienteDetalle() {
  const { id } = useParams()
  const [editar, setEditar] = useState(false)
  const avisar = useAvisar()
  const { datos, cargando, error, recargar } = useCarga(() => api<{ cliente: Usuario; pedidos: Pedido[]; cotizaciones: Cotizacion[] }>(`/admin/clientes/${id}`), [id])

  if (cargando) return <Cargando />
  if (error || !datos) return <ErrorCarga mensaje={error} reintentar={recargar} />
  const { cliente: c, pedidos, cotizaciones = [] } = datos
  const validos = pedidos.filter((p) => p.estado !== "cancelado")

  const alternar = async () => {
    if (c.activo && !confirm(`¿Desactivar a ${c.name}? Ya no podrá ingresar al sistema.`)) return
    try {
      const r = await api<{ message: string }>(`/admin/clientes/${c.id}`, { method: "PATCH", body: { activo: !c.activo } })
      avisar(r.message)
      recargar()
    } catch (e) {
      avisar(mensajeDe(e), "error")
    }
  }

  return (
    <>
      <Encabezado titulo={c.name} volver={{ to: "/admin/clientes", texto: "Usuarios" }} acciones={<><Boton variante="secundario" onClick={() => setEditar(true)}>Editar datos</Boton><BotonLink variante="secundario" to={`/admin/accesos?user_id=${c.id}&desde=${sumarDias(hoyISO(), -29)}`}>Ver sus accesos</BotonLink><Boton variante={c.activo ? "secundario" : "primario"} onClick={alternar}>{c.activo ? "Desactivar cuenta" : "Activar cuenta"}</Boton></>} />
      <div className="grid gap-4 sm:grid-cols-3">
        <Indicador titulo="Pedidos" valor={String(validos.length)} detalle={`${pedidos.length - validos.length} cancelados`} />
        <Indicador titulo="Total contratado" valor={bs(validos.reduce((s, p) => s + p.monto_total, 0))} />
        <Indicador titulo="Saldo pendiente" valor={bs(validos.reduce((s, p) => s + p.saldo, 0))} />
      </div>
      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        <Tarjeta titulo="Datos de contacto">
          <dl className="space-y-4">
            <Dato etiqueta="Correo">{c.email}</Dato>
            <Dato etiqueta="Celular">{c.telefono}</Dato>
            <Dato etiqueta="Cliente desde">{fecha(c.created_at)}</Dato>
            <Dato etiqueta="Estado">{c.activo ? <Insignia tono="verde">Activo</Insignia> : <Insignia tono="rojo">Desactivado</Insignia>}</Dato>
          </dl>
        </Tarjeta>
        <Tarjeta titulo="Historial de pedidos" sinPadding className="lg:col-span-2">
          {!pedidos.length ? <Vacio titulo="Sin pedidos" /> : (
            <Tabla>
              <thead><tr><th className={th}>Fecha</th><th className={th}>Traje</th><th className={th}>Estado</th><th className={`${th} text-right`}>Total</th><th className={`${th} text-right`}>Saldo</th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {pedidos.map((p) => (
                  <tr key={p.id}>
                    <td className={td}><Link className="text-marca-600" to={`/admin/pedidos/${p.id}`}>{fecha(p.fecha_entrega)}</Link><p className="text-xs text-gray-400">{p.tipo === "alquiler" ? "Alquiler" : "Confección"} · {p.grupo === "grande" ? "grupo grande" : "grupo pequeño"}</p></td>
                    <td className={td}>{p.vestimenta?.nombre} × {p.cantidad}{p.evento && <p className="text-xs text-gray-400">{p.evento}</p>}</td>
                    <td className={td}><EstadoPedido estado={p.estado} /></td>
                    <td className={`${td} text-right tabular-nums`}>{bs(p.monto_total)}</td>
                    <td className={`${td} text-right tabular-nums`}>{p.estado === "cancelado" ? "—" : bs(p.saldo)}</td>
                  </tr>
                ))}
              </tbody>
            </Tabla>
          )}
        </Tarjeta>
      </div>
      {cotizaciones.length > 0 && (
        <Tarjeta titulo="Cotizaciones de confección" sinPadding className="mt-6">
          <Tabla>
            <thead><tr><th className={th}>Solicitud</th><th className={th}>Traje</th><th className={`${th} text-right`}>Prendas</th><th className={`${th} text-right`}>Total</th><th className={th}>Estado</th></tr></thead>
            <tbody className="divide-y divide-gray-100">
              {cotizaciones.map((q) => (
                <tr key={q.id}>
                  <td className={td}><Link className="text-marca-600" to={`/admin/cotizaciones/${q.id}`}>{q.nombre_grupo ?? q.codigo}</Link><p className="text-xs text-gray-400">{fecha(q.created_at)}</p></td>
                  <td className={td}>{q.vestimenta?.nombre}</td>
                  <td className={`${td} text-right tabular-nums`}>{q.cantidad}</td>
                  <td className={`${td} text-right tabular-nums`}>{bs(q.monto_total)}</td>
                  <td className={td}><Insignia tono={ESTADO_COTIZACION[q.estado].tono}>{ESTADO_COTIZACION[q.estado].nombre}</Insignia></td>
                </tr>
              ))}
            </tbody>
          </Tabla>
        </Tarjeta>
      )}
      <UsuarioModal abierto={editar} usuario={c} alCerrar={() => setEditar(false)} alGuardar={() => { setEditar(false); recargar() }} />
    </>
  )
}
