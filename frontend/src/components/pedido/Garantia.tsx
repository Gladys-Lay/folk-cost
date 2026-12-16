import { bs, fechaHora, soloEnteros } from "../../lib/formato"
import type { Garantia, ReglasGarantia } from "../../lib/tipos"
import { AreaTexto, Campo, Entrada, Selector } from "../ui"

/** Tipos de documento (igual que en el backend). Solo se guarda el tipo: nunca el número ni los datos del documento. */
export const DOCUMENTOS_GARANTIA: [string, string][] = [
  ["carnet_factura_luz", "Carnet de identidad + factura de luz"],
  ["carnet_factura_agua", "Carnet de identidad + factura de agua"],
  ["carnet_factura_gas", "Carnet de identidad + factura de gas"],
  ["carnet", "Carnet de identidad"],
  ["factura_luz", "Factura de luz"],
  ["factura_agua", "Factura de agua"],
  ["factura_gas", "Factura de gas"],
  ["ninguno", "Ningún documento"],
]

export type DatosGarantia = { tipo_documento: string; objetos_dejados: string; monto_efectivo: string; observaciones: string }
export const garantiaVacia = (): DatosGarantia => ({ tipo_documento: "carnet_factura_luz", objetos_dejados: "", monto_efectivo: "", observaciones: "" })
export const garantiaDesde = (g: Garantia): DatosGarantia => ({ tipo_documento: g.tipo_documento, objetos_dejados: g.objetos_dejados ?? "", monto_efectivo: g.monto_efectivo ? String(g.monto_efectivo) : "", observaciones: g.observaciones ?? "" })

/** Garantía inicial según el grupo: en grupos grandes ya viene el efectivo mínimo. */
export const garantiaPara = (r?: ReglasGarantia | null): DatosGarantia => ({ ...garantiaVacia(), monto_efectivo: r?.efectivo_minimo ? String(r.efectivo_minimo) : "" })

/** Error de la garantía en el navegador (el servidor vuelve a validar todo). */
export function errorGarantia(g: DatosGarantia, r?: ReglasGarantia | null): string {
  if (!g.tipo_documento) return "Elige qué documento deja el cliente."
  if (g.tipo_documento === "ninguno" && !Number(g.monto_efectivo) && !g.objetos_dejados.trim()) return "Sin documento, indica los objetos o el efectivo que deja el cliente."
  if (r?.exige_carnet && !g.tipo_documento.startsWith("carnet")) return `Es un grupo grande (${r.cantidad} prendas): el encargado debe dejar su carnet de identidad.`
  if (r && (Number(g.monto_efectivo) || 0) < r.efectivo_minimo) return `Es un grupo grande (${r.cantidad} prendas): la garantía en efectivo es de al menos Bs ${r.efectivo_minimo}.`
  return ""
}

/** Recuadro con la regla del grupo: qué debe dejar el cliente (pequeño) o el encargado (grande). */
export function ReglaGarantia({ reglas: r }: { reglas: ReglasGarantia }) {
  const grande = r.grupo === "grande"
  return (
    <div className={`mb-3 rounded-lg px-3 py-2 text-sm ${grande ? "bg-sky-100 text-sky-700" : "bg-marca-100 text-noche-900"}`}>
      <p className="font-semibold">{grande ? `Grupo grande · ${r.cantidad} prendas` : `Grupo pequeño · ${r.cantidad} ${r.cantidad === 1 ? "prenda" : "prendas"}`}</p>
      <p className="text-xs">{grande ? "Lo deja el encargado del grupo: " : "Lo deja el cliente: "}{r.requisitos.join(" · ")}</p>
    </div>
  )
}

export const cuerpoGarantia = (g: DatosGarantia) => ({
  tipo_documento: g.tipo_documento, objetos_dejados: g.objetos_dejados.trim() || null,
  monto_efectivo: g.monto_efectivo ? Number(g.monto_efectivo) : 0, observaciones: g.observaciones.trim() || null,
})

/** Campos para registrar o corregir la garantía (los usa el administrador). */
export function CamposGarantia({ valor, alCambiar }: { valor: DatosGarantia; alCambiar: (v: DatosGarantia) => void }) {
  const poner = (k: keyof DatosGarantia, v: string) => alCambiar({ ...valor, [k]: v })
  return (
    <div className="grid gap-3 sm:grid-cols-2">
      <Campo etiqueta="Documento que deja" ayuda="Solo se anota el tipo, no su número." className="sm:col-span-2">
        <Selector value={valor.tipo_documento} onChange={(e) => poner("tipo_documento", e.target.value)}>
          {DOCUMENTOS_GARANTIA.map(([k, t]) => <option key={k} value={k}>{t}</option>)}
        </Selector>
      </Campo>
      <Campo etiqueta="Efectivo (Bs)">
        <Entrada inputMode="numeric" value={valor.monto_efectivo} placeholder="0" onKeyDown={soloEnteros} onChange={(e) => poner("monto_efectivo", e.target.value.replace(/\D/g, "").slice(0, 6))} />
      </Campo>
      <Campo etiqueta="Objetos que deja">
        <Entrada value={valor.objetos_dejados} maxLength={255} placeholder="Ej. celular, reloj" onChange={(e) => poner("objetos_dejados", e.target.value)} />
      </Campo>
      <Campo etiqueta="Observaciones (opcional)" className="sm:col-span-2">
        <AreaTexto rows={2} value={valor.observaciones} maxLength={255} onChange={(e) => poner("observaciones", e.target.value)} />
      </Campo>
    </div>
  )
}

/** Detalle de la garantía: documento, efectivo, objetos y si ya se devolvió. */
export function DetalleGarantia({ garantia: g, admin = false }: { garantia: Garantia; admin?: boolean }) {
  return (
    <div className="space-y-3 text-sm">
      <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ${g.devuelta ? "bg-emerald-100 text-emerald-800" : "bg-amber-100 text-amber-800"}`}>
        <span className={`h-1.5 w-1.5 rounded-full ${g.devuelta ? "bg-emerald-500" : "bg-amber-500"}`} />
        {g.devuelta ? "Devuelta al cliente" : admin ? "En poder de la tienda" : "La tienda la tiene en custodia"}
      </span>
      <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
        <dt className="text-gray-500">Documento</dt><dd className="font-medium text-gray-900">{g.documento}</dd>
        <dt className="text-gray-500">Efectivo</dt><dd className="font-medium tabular-nums text-gray-900">{bs(g.monto_efectivo)}</dd>
        <dt className="text-gray-500">Objetos</dt><dd className="text-gray-900">{g.objetos_dejados || "Ninguno"}</dd>
        {g.observaciones && <><dt className="text-gray-500">Notas</dt><dd className="text-gray-900">{g.observaciones}</dd></>}
        <dt className="text-gray-500">Recibida</dt><dd className="text-gray-900">{fechaHora(g.registrada_en)}{admin && g.quien_registro && <span className="text-gray-500"> · {g.quien_registro.name}</span>}</dd>
        {g.devuelta_en && <><dt className="text-gray-500">Devuelta</dt><dd className="text-gray-900">{fechaHora(g.devuelta_en)}{admin && g.quien_devolvio && <span className="text-gray-500"> · {g.quien_devolvio.name}</span>}</dd></>}
      </dl>
      {!admin && !g.devuelta && <p className="text-xs text-gray-500">Te la devolvemos cuando entregues los trajes. También te la enviamos por correo como constancia.</p>}
    </div>
  )
}
