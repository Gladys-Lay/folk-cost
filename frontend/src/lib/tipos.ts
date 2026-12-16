import type { Estado } from "./formato"

export interface Usuario {
  id: number
  name: string
  email: string
  telefono: string | null
  rol: "admin" | "cliente"
  activo: boolean
  created_at?: string
}

export interface Danza {
  id: number
  nombre: string
  region: string | null
  descripcion: string | null
  vestimentas_count?: number
}

export interface Material {
  id: number
  nombre: string
  categoria: string
  unidad: string
  precio_unitario: number
  stock: number
  stock_minimo: number
  stock_bajo: boolean
  activo: boolean
  colores?: string[] | null
  vestimentas_count?: number
}

export interface Vestimenta {
  id: number
  danza_id: number
  nombre: string
  tipo: string
  descripcion: string | null
  complejidad: "baja" | "media" | "alta"
  costo_mano_obra: number
  dias_confeccion: number
  precio_salida_1: number
  precio_salida_2: number
  precio_salida_3: number
  destacado?: boolean
  novedad?: boolean
  recargo_tallas?: Record<string, number> | null
  oferta?: number
  oferta_hasta?: string | null
  oferta_vigente?: number
  veces_alquilado?: number
  tallas?: string[]
  fotos?: { id: number; url: string }[]
  imagen_url: string | null
  activo: boolean
  danza?: { id: number; nombre: string }
  precio_base?: number | null
  salidas?: Salida[]
  disponibles?: number
  precio_desde?: number
  prendas_count?: number
  prendas_disponibles_count?: number
  pedidos_count?: number
  materiales_count?: number
}

export interface LineaCotizacion {
  receta_id: number
  componente: string
  personalizable: boolean
  material_id: number
  material: string
  categoria: string
  unidad: string
  cantidad: number
  precio_unitario: number
  subtotal: number
}

export interface Salida {
  salida: 1 | 2 | 3
  nombre: string
  precio: number
  precio_lista?: number
  tallas: Record<string, number>
  disponibles: number
}

/* Cálculo de un alquiler (POST /catalogo/cotizar) */
export interface CalculoAlquiler {
  vestimenta_id: number
  cantidad: number
  grupo: "grande" | "pequeno"
  salida: number
  precio_flete: number
  porcentaje_recargo_grupo: number
  recargo_grupo: number
  precio_unitario: number
  monto_total: number
  adelanto_minimo: number
}

export interface Reglas {
  grupo_grande_desde: number
  recargo_grupo_pequeno: number
  porcentaje_reserva: number
  recargo_tallas: Record<string, number>
  dias_max_flete: number
  tallas: string[]
}

export interface Prenda {
  id: number
  codigo: string
  talla: string
  salidas: number
  estado: "disponible" | "reservada" | "alquilada" | "mantenimiento" | "baja"
  nombre_salida: string
  proxima_salida: number
  notas?: string | null
  vestimenta?: { id: number; nombre: string; tipo?: string }
  pedidos?: { id: number; codigo: string; evento: string | null; grupo: string; fecha_devolucion: string }[]
  pivot?: { salida: number }
}

export interface Pago {
  id: number
  tipo: "adelanto" | "saldo" | "recargo" | "otro"
  monto: number
  metodo: string
  referencia: string | null
  fecha_pago: string
  registrado_por?: { id: number; name: string } | null
}

/** Garantía del alquiler: del documento solo se guarda el tipo (nunca su número ni sus datos). */
/** Regla de la garantía según el tamaño del grupo (la calcula el servidor). */
export interface ReglasGarantia { grupo: "grande" | "pequeno"; cantidad: number; efectivo_minimo: number; exige_carnet: boolean; requisitos: string[] }

export interface Garantia {
  id: number
  tipo_documento: string
  documento: string
  objetos_dejados: string | null
  monto_efectivo: number
  observaciones: string | null
  registrada_en: string
  devuelta_en: string | null
  devuelta: boolean
  quien_registro?: { id: number; name: string } | null
  quien_devolvio?: { id: number; name: string } | null
}

export interface Pedido {
  id: number
  codigo: string
  user_id: number
  vestimenta_id: number
  tipo: "alquiler" | "confeccion"
  cotizacion_id: number | null
  cotizacion?: { id: number; codigo: string } | null
  grupo: "grande" | "pequeno"
  salida: number | null
  nombre_grupo: string | null
  evento: string | null
  cantidad: number
  tallas: Record<string, number>
  precio_flete: number
  ajuste: number
  costo_materiales: number
  costo_mano_obra: number
  recargo_grupo: number
  precio_unitario: number
  precios_tallas?: Record<string, number> | null
  descuento?: number
  monto_total: number
  total_pagado: number
  saldo: number
  adelanto_requerido?: number
  reserva_confirmada_en?: string | null
  comprobante_url?: string | null
  comprobante_en?: string | null
  comprobante_estado?: "pendiente" | "aprobado" | "rechazado" | null
  comprobante_motivo?: string | null
  comprobante_revisado_en?: string | null
  recibido_por?: string | null
  garantia?: Garantia | null
  cita_en?: string | null
  recargo_atraso?: number
  recargo_atraso_estimado?: number
  pago?: DatosPago | null
  porcentaje_reserva?: number
  correccion?: Estado | null
  correcciones?: Estado[]
  reglas_garantia?: ReglasGarantia | null
  fecha_entrega: string
  fecha_devolucion: string | null
  estado: Estado
  atraso: "entrega" | "devolucion" | null
  reservado_en: string | null
  entregado_en: string | null
  devuelto_en: string | null
  notas_cliente: string | null
  notas_taller: string | null
  created_at: string
  vestimenta?: Vestimenta
  cliente?: Pick<Usuario, "id" | "name" | "email" | "telefono">
  detalles?: { id: number; componente: string; cantidad: number; precio_unitario: number; subtotal: number; material: { id: number; nombre: string; unidad: string; stock?: number } }[]
  historial?: { id: number; estado: Estado; comentario: string | null; created_at: string; usuario?: { name: string } | null }[]
  pagos?: Pago[]
  prendas?: Prenda[]
  transiciones?: Estado[]
  adelanto_minimo?: number
}

export interface DatosPago {
  porcentaje: number
  adelanto: number
  monto_a_pagar: number
  qr_url: string | null
  titular: string
  qr?: { imagen: string; banco: string; cuenta: string; beneficiario: string; monto: number; motivo: string; vigencia: string }
}

export interface Evento {
  id: number
  nombre: string
  fecha_inicio: string
  fecha_fin: string | null
  ciudad: string
  lugar: string | null
  descripcion: string | null
  imagen_url: string | null
  activo: boolean
  pedidos_count?: number
}

export interface Diapositiva {
  id: number
  imagen_url: string
  titulo: string
  subtitulo: string | null
  boton: string | null
  enlace: string | null
  orden: number
  activo: boolean
}

export interface Paginado<T> {
  data: T[]
  current_page: number
  last_page: number
  total: number
  from: number | null
  to: number | null
}

export interface CalculoConfeccion {
  tipo: "confeccion"
  cantidad: number
  grupo: "grande" | "pequeno"
  lineas: LineaCotizacion[]
  costo_materiales: number
  factor_complejidad: number
  costo_mano_obra: number
  porcentaje_utilidad: number
  utilidad: number
  porcentaje_recargo_grupo: number
  recargo_grupo: number
  precio_calculado: number
  ajuste: number
  precio_unitario: number
  monto_total: number
  dias_confeccion: number
  grupo_grande_desde: number
}

export type EstadoCotizacion = "solicitada" | "enviada" | "aceptada" | "rechazada" | "vencida"

/** Tono elegido para una pieza en el diseño de la confección. */
export interface ColorPieza { componente: string; material: string; tono: string; nombre: string; hex: string }

export interface Cotizacion {
  id: number
  codigo: string
  user_id: number
  vestimenta_id: number
  nombre_grupo: string | null
  evento: string | null
  grupo: "grande" | "pequeno"
  cantidad: number
  colores?: ColorPieza[] | null
  tallas: Record<string, number>
  elecciones: Record<string, number> | null
  calculo: CalculoConfeccion
  precio_calculado: number
  ajuste: number
  precio_unitario: number
  monto_total: number
  fecha_requerida: string
  notas_cliente: string | null
  mensaje_taller: string | null
  estado: EstadoCotizacion
  valida_hasta: string | null
  enviada_en: string | null
  respondida_en: string | null
  cita_en: string | null
  cita_estado: "pendiente" | "atendida" | "no_asistio" | null
  adelanto_requerido: number
  adelanto_monto: number | null
  adelanto_en: string | null
  adelanto_estado: "sin_pagar" | "revision" | "aceptado"
  adelanto_enviado_en: string | null
  adelanto_referencia: string | null
  adelanto_motivo_rechazo: string | null
  tiene_comprobante: boolean
  created_at: string
  vestimenta?: Vestimenta
  cliente?: { id: number; name: string; email: string; telefono: string | null }
  pedido?: { id: number; codigo: string; estado: Estado } | null
}
