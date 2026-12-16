import { textosGarantia, useNegocio } from "../lib/negocio"

/* Términos y condiciones del servicio (los mismos en la página /terminos y en la ventana del ingreso). */
export default function TextoTerminos({ columnas = false }: { columnas?: boolean }) {
  const { negocio: n } = useNegocio()
  const g = textosGarantia(n)
  const reserva = Math.round(n.porcentaje_reserva * 100)
  const atraso = Math.round((n.porcentaje_atraso ?? 0.1) * 100)
  const secciones: [string, string[]][] = [
    ["1. Cuenta y acceso", [
      "Para alquilar o pedir una confección necesitas una cuenta con tus datos reales (nombre, correo y celular).",
      "Eres responsable de tu contraseña. Para acciones importantes (confirmar una reserva, cambiar la contraseña o el correo) te enviamos un código de un solo uso a tu correo: no lo compartas con nadie.",
    ]],
    ["2. Alquiler de trajes", [
      `La reserva se confirma pagando el ${reserva} % del total con el QR del negocio. Sin ese adelanto, los trajes pueden ser reservados por otra persona.`,
      "El saldo se paga al recoger los trajes, en la fecha y hora de tu cita.",
      `Garantía al recoger: con menos de ${g.desde} prendas dejas ${g.pequeno}. En grupos de ${g.desde} prendas o más, el encargado del grupo deja ${g.grande}. Todo se devuelve al devolver los trajes.`,
      `Los trajes se devuelven limpios y completos en la fecha acordada (máximo ${n.dias_max_flete ?? 3} días después del recojo).`,
      `Si la devolución es atrasada se cobra un recargo del ${atraso} % del total del alquiler.`,
      "Los daños, manchas o piezas faltantes se cobran según su costo de reparación o reposición.",
    ]],
    ["3. Confección por cantidad", [
      "El taller envía una cotización con el precio por prenda; tiene validez de 7 días.",
      `Para empezar se paga un adelanto del ${Math.round((n.porcentaje_adelanto_confeccion ?? 0.1) * 100)} % con el QR y se sube el comprobante. El taller revisa el pago y, al aceptarlo, tu pedido de confección queda confirmado.`,
      "Los grupos de menos de 24 prendas tienen un recargo del 30 %.",
    ]],
    ["4. Cancelaciones", [
      "Puedes cancelar una solicitud antes de pagar el adelanto sin costo.",
      "Una vez reservado o iniciada la confección, el adelanto no se devuelve, porque los trajes o materiales quedaron apartados para ti.",
    ]],
    ["5. Datos personales", [
      "Usamos tus datos solo para gestionar tus pedidos, enviarte códigos, citas y avisos por correo o WhatsApp.",
      "No vendemos ni compartimos tus datos con terceros. Las fotos de tus comprobantes de pago solo las ve el taller.",
    ]],
  ]
  return (
    <div className="space-y-5 text-sm leading-relaxed text-gray-700">
      <p>Al usar {n.nombre_negocio} ({n.giro.toLowerCase()}) aceptas estas condiciones.</p>
      <div className={columnas ? "mosaico" : "space-y-5"}>
      {secciones.map(([titulo, lineas]) => (
        <section key={titulo} className={columnas ? "elevar rounded-2xl border border-gray-200 bg-white p-5" : ""}>
          <h2 className="font-semibold text-noche-900">{titulo}</h2>
          <ul className="mt-1 list-disc space-y-1 pl-5">{lineas.map((l) => <li key={l}>{l}</li>)}</ul>
        </section>
      ))}
      </div>
      <p className="text-xs text-gray-500">Consultas: WhatsApp {n.whatsapp.replace(/^591/, "")} · {n.correo}</p>
    </div>
  )
}
