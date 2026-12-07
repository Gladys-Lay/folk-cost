import { useState } from "react"
import { Link, useNavigate, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, fecha } from "../../lib/formato"
import type { Paginado, Usuario } from "../../lib/tipos"
import { useCarga } from "../../lib/useCarga"
import UsuarioModal from "./UsuarioModal"
import { Boton, Cargando, Encabezado, Entrada, ErrorCarga, Insignia, Paginacion, Tabla, Tarjeta, td, th, Vacio } from "../../components/ui"

type Cliente = Usuario & { pedidos_count: number; pedidos_sum_monto_total: number | null }

export default function Clientes() {
  const [params, setParams] = useSearchParams()
  const navegar = useNavigate()
  const [nuevo, setNuevo] = useState(false)
  const { datos, cargando, error, recargar } = useCarga(() => api<Paginado<Cliente>>(`/admin/clientes?${params}`), [params.toString()])

  const filtro = (clave: string, valor: string) => {
    const n = new URLSearchParams(params)
    if (valor) n.set(clave, valor)
    else n.delete(clave)
    if (clave !== "page") n.delete("page")
    setParams(n, { replace: true })
  }

  return (
    <>
      <Encabezado titulo="Usuarios" descripcion="Clientes registrados: personas, fraternidades, bloques y grupos." acciones={<Boton onClick={() => setNuevo(true)}>Registrar cliente</Boton>} />
      <Tarjeta sinPadding>
        <div className="border-b border-gray-100 p-4">
          <Entrada className="max-w-sm" placeholder="Buscar por nombre, correo o celular..." defaultValue={params.get("q") ?? ""} onChange={(e) => filtro("q", e.target.value)} aria-label="Buscar" />
        </div>
        {cargando ? <Cargando /> : error ? <div className="px-4"><ErrorCarga mensaje={error} reintentar={recargar} /></div> : !datos?.data.length ? <Vacio titulo="No se encontraron clientes" /> : (
          <>
            <Tabla>
              <thead><tr><th className={th}>Cliente</th><th className={th}>Celular</th><th className={th}>Registrado</th><th className={`${th} text-right`}>Pedidos</th><th className={`${th} text-right`}>Total</th><th className={th}>Estado</th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {datos.data.map((c) => (
                  <tr key={c.id} className="hover:bg-gray-50">
                    <td className={td}><Link to={`/admin/clientes/${c.id}`} className="font-medium text-marca-600 hover:text-marca-700">{c.name}</Link><p className="text-xs text-gray-400">{c.email}</p></td>
                    <td className={td}>{c.telefono}</td>
                    <td className={td}>{fecha(c.created_at)}</td>
                    <td className={`${td} text-right tabular-nums`}>{c.pedidos_count}</td>
                    <td className={`${td} text-right tabular-nums`}>{bs(c.pedidos_sum_monto_total)}</td>
                    <td className={td}>{c.activo ? <Insignia tono="verde">Activo</Insignia> : <Insignia tono="rojo">Desactivado</Insignia>}</td>
                  </tr>
                ))}
              </tbody>
            </Tabla>
            <Paginacion pagina={datos.current_page} ultima={datos.last_page} total={datos.total} desde={datos.from} hasta={datos.to} alCambiar={(p) => filtro("page", String(p))} />
          </>
        )}
      </Tarjeta>
      <UsuarioModal abierto={nuevo} alCerrar={() => setNuevo(false)} alGuardar={(u) => { setNuevo(false); navegar(`/admin/clientes/${u.id}`) }} />
    </>
  )
}
