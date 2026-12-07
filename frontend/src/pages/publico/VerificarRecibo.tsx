import { useParams, useSearchParams } from "react-router-dom"
import { api } from "../../lib/api"
import { bs, fecha } from "../../lib/formato"
import { useCarga } from "../../lib/useCarga"
import { Alerta, Cargando } from "../../components/ui"

interface Verificacion { valido: boolean; codigo: string; tipo: string; estado: string; cliente: string; traje: string; cantidad: number; fecha_entrega: string; monto_total: number; total_pagado: number; saldo: number; reservado: boolean }

/* Página que se abre al escanear el QR de un recibo: dice si es auténtico. */
export default function VerificarRecibo() {
  const { codigo } = useParams()
  const [params] = useSearchParams()
  const { datos, cargando, error } = useCarga(() => api<Verificacion>(`/recibos/verificar/${encodeURIComponent(codigo ?? "")}?f=${encodeURIComponent(params.get("f") ?? "")}`), [codigo])

  return (
    <section className="mx-auto max-w-lg px-4 py-14">
      <h1 className="font-serif text-3xl text-noche-900">Verificación de recibo</h1>
      {cargando ? <Cargando /> : error || !datos?.valido ? (
        <div className="mt-6"><Alerta>Este recibo <strong>no es válido</strong> o fue alterado. Comunícate con el taller antes de aceptar cualquier pago o entrega.</Alerta></div>
      ) : (
        <div className="mt-6 rounded-2xl border border-green-200 bg-white p-6 shadow-sm">
          <p className="flex items-center gap-2 font-semibold text-green-700"><span aria-hidden="true">✓</span> Recibo auténtico</p>
          <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">
            <dt className="text-gray-500">Código</dt><dd className="font-mono">{datos.codigo}</dd>
            <dt className="text-gray-500">Cliente</dt><dd>{datos.cliente}</dd>
            <dt className="text-gray-500">Traje</dt><dd>{datos.traje} · {datos.cantidad} prendas</dd>
            <dt className="text-gray-500">{datos.tipo === "alquiler" ? "Recojo" : "Entrega"}</dt><dd>{fecha(datos.fecha_entrega)}</dd>
            <dt className="text-gray-500">Estado</dt><dd>{datos.estado}{datos.reservado ? " · reservado" : ""}</dd>
            <dt className="text-gray-500">Total</dt><dd className="tabular-nums">{bs(datos.monto_total)}</dd>
            <dt className="text-gray-500">Pagado</dt><dd className="tabular-nums">{bs(datos.total_pagado)}</dd>
            <dt className="text-gray-500">Saldo</dt><dd className="tabular-nums">{bs(datos.saldo)}</dd>
          </dl>
        </div>
      )}
    </section>
  )
}
