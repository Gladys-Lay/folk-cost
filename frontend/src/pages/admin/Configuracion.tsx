import { useEffect, useState, type FormEvent } from "react"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { useNegocio } from "../../lib/negocio"
import { useCarga } from "../../lib/useCarga"
import { limpiar, reglas, type Errores } from "../../lib/validar"
import TarjetaQr, { type QrPago } from "../../components/pedido/TarjetaQr"
import { Alerta, AreaTexto, Boton, Campo, Cargando, Encabezado, Entrada, ErrorCarga, Tarjeta, useAvisar } from "../../components/ui"

type Seguridad = { contrasena_minimo: number; intentos_login_por_minuto: number; codigo_otp_digitos: number; codigo_otp_minutos: number; codigo_otp_intentos: number; otp_para: string[]; sesion_inactiva_minutos: number }
type Datos = Record<string, unknown> & { seguridad?: Seguridad; qr_url?: string | null; qr_ejemplo?: QrPago }
const TEXTO = ["nombre_negocio", "giro", "titular_qr", "eslogan", "descripcion", "whatsapp", "telefono", "correo", "direccion", "ciudad", "horario", "mapa_url", "facebook", "instagram", "tiktok", "moneda", "politicas", "garantia_alquiler", "garantia_grupo_grande", "citas_desde", "citas_hasta", "banco_nombre", "cuenta_numero"]
const PORCENTAJES = ["porcentaje_reserva", "porcentaje_adelanto_confeccion", "porcentaje_atraso", "recargo_grupo_pequeno", "margen_confeccion"]
const NUMEROS = ["grupo_grande_desde", "dias_max_flete", "dias_validez_cotizacion", "garantia_efectivo_prenda", ...PORCENTAJES]
// Pestañas de la configuración y qué campos tiene cada una (para saltar a la que tiene un error)
const PESTANAS = [
  { id: "negocio", texto: "El negocio", campos: ["nombre_negocio", "giro", "eslogan", "descripcion", "moneda", "horario"] },
  { id: "contacto", texto: "Contacto y redes", campos: ["whatsapp", "telefono", "correo", "direccion", "ciudad", "mapa_url", "facebook", "instagram", "tiktok"] },
  { id: "alquiler", texto: "Alquiler", campos: ["porcentaje_reserva", "porcentaje_atraso", "dias_max_flete", "garantia_alquiler", "garantia_grupo_grande", "garantia_efectivo_prenda", "citas_desde", "citas_hasta", "banco_nombre", "cuenta_numero"] },
  { id: "confeccion", texto: "Confección", campos: ["porcentaje_adelanto_confeccion", "grupo_grande_desde", "recargo_grupo_pequeno", "margen_confeccion", "dias_validez_cotizacion"] },
  { id: "pagos", texto: "Pago con QR", campos: ["banco_nombre", "cuenta_numero", "titular_qr"] },
  { id: "politicas", texto: "Políticas", campos: ["politicas"] },
  { id: "seguridad", texto: "Seguridad", campos: [] },
] as const
const esUrl = (v: string) => /^https?:\/\/[^\s.]+\.[^\s]+$/i.test(v.trim())

/* Datos del negocio (se ven en la web), moneda y parámetros de las reglas del sistema. */
export default function Configuracion() {
  const avisar = useAvisar()
  const { recargar: recargarNegocio } = useNegocio()
  const { datos, cargando, error, recargar } = useCarga(() => api<Datos>("/admin/configuracion"))
  const [f, setF] = useState<Record<string, string>>({})
  const [errores, setErrores] = useState<Errores>({})
  const [guardando, setGuardando] = useState(false)
  const [pestana, setPestana] = useState<string>("negocio")

  useEffect(() => {
    if (!datos) return
    // Los porcentajes se guardan como fracción (0.30) y se editan como 30 %
    setF(Object.fromEntries([...TEXTO, ...NUMEROS].map((k) => [k, datos[k] == null ? "" : PORCENTAJES.includes(k) ? String(Math.round(Number(datos[k]) * 1000) / 10) : String(datos[k] as string | number)])))
  }, [datos])

  if (cargando) return <Cargando />
  if (error || !datos) return <ErrorCarga mensaje={error || "No se pudo cargar la configuración."} reintentar={recargar} />

  const v = (k: string) => f[k] ?? ""
  const cambiar = (k: string, valor: string) => setF({ ...f, [k]: valor })
  const entero = (k: string, campo: string, min: number, max: number) => {
    const n = Number(v(k))
    return !Number.isInteger(n) || n < min || n > max ? `El campo ${campo} debe ser un número entero entre ${min} y ${max}.` : ""
  }

  const guardar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      nombre_negocio: v("nombre_negocio").trim().length < 2 ? "Escribe el nombre del negocio." : "",
      whatsapp: /^591[67]\d{7}$/.test(v("whatsapp").trim()) ? "" : "Escribe 591 y el celular de 8 dígitos, sin espacios ni + (ej. 59171234567).",
      correo: reglas.correo(v("correo")),
      moneda: v("moneda").trim() ? "" : "Indica la moneda (ej. Bs).",
      mapa_url: v("mapa_url") && !esUrl(v("mapa_url")) ? "Debe ser un enlace que empiece con https://" : "",
      facebook: v("facebook") && !esUrl(v("facebook")) ? "Debe ser un enlace que empiece con https://" : "",
      instagram: v("instagram") && !esUrl(v("instagram")) ? "Debe ser un enlace que empiece con https://" : "",
      tiktok: v("tiktok") && !esUrl(v("tiktok")) ? "Debe ser un enlace que empiece con https://" : "",
      giro: v("giro").trim().length < 3 ? "Escribe el giro del negocio (su actividad principal)." : "",
      porcentaje_atraso: reglas.numero(v("porcentaje_atraso"), "recargo por atraso", { min: 0 }) || (Number(v("porcentaje_atraso")) > 100 ? "Máximo 100 %." : ""),
      porcentaje_reserva: reglas.numero(v("porcentaje_reserva"), "porcentaje de reserva", { min: 5 }) || (Number(v("porcentaje_reserva")) > 100 ? "Máximo 100 %." : ""),
      porcentaje_adelanto_confeccion: reglas.numero(v("porcentaje_adelanto_confeccion"), "adelanto de confección", { min: 5 }) || (Number(v("porcentaje_adelanto_confeccion")) > 100 ? "Máximo 100 %." : ""),
      grupo_grande_desde: entero("grupo_grande_desde", "grupo grande desde", 2, 500),
      dias_max_flete: entero("dias_max_flete", "días máximos de alquiler", 1, 60),
      dias_validez_cotizacion: entero("dias_validez_cotizacion", "validez de la cotización", 1, 90),
      recargo_grupo_pequeno: reglas.numero(v("recargo_grupo_pequeno"), "recargo", { min: 0 }) || (Number(v("recargo_grupo_pequeno")) > 200 ? "Máximo 200 %." : ""),
      margen_confeccion: reglas.numero(v("margen_confeccion"), "utilidad", { min: 0 }) || (Number(v("margen_confeccion")) > 200 ? "Máximo 200 %." : ""),
      garantia_alquiler: v("garantia_alquiler").trim() ? "" : "Escribe al menos un requisito de garantía.",
      garantia_grupo_grande: v("garantia_grupo_grande").trim() ? "" : "Escribe al menos un requisito para grupos grandes.",
      garantia_efectivo_prenda: entero("garantia_efectivo_prenda", "efectivo por prenda", 0, 1000),
      banco_nombre: v("banco_nombre").trim() ? "" : "Escribe el nombre del banco.",
      cuenta_numero: /^\d{6,20}$/.test(v("cuenta_numero").trim()) ? "" : "Solo dígitos, de 6 a 20.",
      titular_qr: v("titular_qr").trim() ? "" : "Escribe el beneficiario de la cuenta.",
      citas_desde: /^\d{2}:\d{2}$/.test(v("citas_desde")) ? "" : "Elige la primera hora.",
      citas_hasta: !/^\d{2}:\d{2}$/.test(v("citas_hasta")) ? "Elige la última hora." : v("citas_hasta") <= v("citas_desde") ? "Debe ser después de la primera hora." : "",
    })
    setErrores(errs)
    if (Object.keys(errs).length) {
      const con = PESTANAS.find((t) => t.campos.some((c) => (errs as Record<string, string>)[c]))
      if (con) setPestana(con.id)
      return
    }

    const cuerpo: Record<string, string | number | null> = {}
    TEXTO.forEach((k) => (cuerpo[k] = v(k).trim() || null))
    NUMEROS.forEach((k) => (cuerpo[k] = PORCENTAJES.includes(k) ? Number(v(k)) / 100 : Number(v(k))))
    setGuardando(true)
    try {
      const r = await api<{ message: string }>("/admin/configuracion", { method: "PUT", body: cuerpo })
      avisar(r.message)
      recargarNegocio()
      recargar()
    } catch (err) {
      const e2 = err instanceof ApiError ? { ...err.errores, general: err.message } : { general: mensajeDe(err) }
      setErrores(e2)
      const con = PESTANAS.find((t) => t.campos.some((c) => (e2 as Record<string, string>)[c]))
      if (con) setPestana(con.id)
    } finally {
      setGuardando(false)
    }
  }

  const texto = (k: string, etiqueta: string, extra: { ayuda?: string; placeholder?: string; max?: number; className?: string; tipo?: string } = {}) => (
    <Campo etiqueta={etiqueta} error={errores[k]} ayuda={extra.ayuda} className={extra.className}>
      <Entrada type={extra.tipo ?? "text"} value={v(k)} maxLength={extra.max ?? 200} placeholder={extra.placeholder} onChange={(e) => cambiar(k, e.target.value)} error={errores[k]} />
    </Campo>
  )
  const numero = (k: string, etiqueta: string, ayuda: string, sufijo?: string) => (
    <Campo etiqueta={etiqueta} error={errores[k]} ayuda={ayuda}>
      <div className="relative">
        <Entrada type="number" step="any" value={v(k)} onChange={(e) => cambiar(k, e.target.value)} error={errores[k]} className={sufijo ? "pr-10" : ""} />
        {sufijo && <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-sm text-gray-400">{sufijo}</span>}
      </div>
    </Campo>
  )

  const pct = (k: string) => Number(v(k)) || 0
  const ejemplo = 100

  return (
    <>
      <Encabezado titulo="Configuración" descripcion="Los datos de tu tienda que ven los clientes y las reglas con las que el sistema calcula alquileres, confecciones y pagos." />
      <form onSubmit={guardar} noValidate className="grid gap-6 lg:grid-cols-[220px_minmax(0,1fr)]">
        {/* Pestañas: columna en computadora, fila deslizable en celular */}
        <nav className="flex gap-2 overflow-x-auto pb-1 lg:flex-col lg:overflow-visible" aria-label="Secciones de la configuración">
          {PESTANAS.map((t) => {
            const conError = t.campos.some((c) => errores[c])
            return (
              <button key={t.id} type="button" onClick={() => setPestana(t.id)}
                className={`shrink-0 rounded-lg px-4 py-2.5 text-left text-sm font-semibold transition ${pestana === t.id ? "bg-noche-900 text-marca-400" : "bg-white text-gray-700 ring-1 ring-inset ring-gray-200 hover:ring-marca-400"}`}>
                {t.texto}{conError && <span className="ml-2 text-red-600">●</span>}
              </button>
            )
          })}
        </nav>

        <div className="space-y-6">
          {errores.general && <Alerta>{errores.general}</Alerta>}

          {pestana === "negocio" && (
            <Tarjeta titulo="El negocio">
              <p className="mb-4 text-sm text-gray-500">Así se presenta tu tienda en la página, en los correos y en los recibos.</p>
              <div className="grid gap-4 sm:grid-cols-2">
                {texto("nombre_negocio", "Nombre de la tienda", { max: 80 })}
                {texto("giro", "Giro del negocio", { max: 120, ayuda: "Actividad principal (sale en los recibos)." })}
                {texto("eslogan", "Eslogan", { max: 160, className: "sm:col-span-2" })}
                <Campo etiqueta="Descripción (página Nosotros)" error={errores.descripcion} className="sm:col-span-2">
                  <AreaTexto rows={3} maxLength={1000} value={v("descripcion")} onChange={(e) => cambiar("descripcion", e.target.value)} />
                </Campo>
                {texto("horario", "Horario de atención", { max: 120, placeholder: "Lunes a sábado, 9:00 a 19:00" })}
                {texto("moneda", "Moneda", { max: 5, ayuda: "Símbolo junto a los precios (Bs)." })}
              </div>
            </Tarjeta>
          )}

          {pestana === "contacto" && (
            <Tarjeta titulo="Contacto y redes">
              <p className="mb-4 text-sm text-gray-500">Los clientes te escriben por aquí. El WhatsApp se usa en el botón verde y en los avisos.</p>
              <div className="grid gap-4 sm:grid-cols-2">
                {texto("whatsapp", "WhatsApp", { max: 11, placeholder: "59171234567", ayuda: "Con 591, sin espacios." })}
                {texto("telefono", "Teléfono fijo", { max: 30 })}
                {texto("correo", "Correo", { max: 150, tipo: "email" })}
                {texto("ciudad", "Ciudad", { max: 80 })}
                {texto("direccion", "Dirección de la tienda", { max: 200, className: "sm:col-span-2" })}
                {texto("mapa_url", "Enlace de Google Maps", { max: 500, placeholder: "https://maps.google.com/...", className: "sm:col-span-2" })}
                {texto("facebook", "Facebook", { max: 300, placeholder: "https://facebook.com/tu-pagina" })}
                {texto("instagram", "Instagram", { max: 300, placeholder: "https://instagram.com/tu-cuenta" })}
                {texto("tiktok", "TikTok", { max: 300, placeholder: "https://tiktok.com/@tu-cuenta" })}
              </div>
            </Tarjeta>
          )}

          {pestana === "alquiler" && (
            <Tarjeta titulo="Reglas del alquiler">
              <div className="grid gap-4 sm:grid-cols-3">
                {numero("porcentaje_reserva", "Adelanto para reservar", "Se paga con QR.", "%")}
                {numero("dias_max_flete", "Días máximos de alquiler", "Entre recojo y devolución.", "días")}
                {numero("porcentaje_atraso", "Recargo por atraso", "Si devuelve después de la fecha.", "%")}
                <Campo etiqueta="Citas desde" error={errores.citas_desde} ayuda="Primera hora para recoger.">
                  <Entrada type="time" step={1800} value={v("citas_desde")} onChange={(e) => cambiar("citas_desde", e.target.value)} error={errores.citas_desde} />
                </Campo>
                <Campo etiqueta="Citas hasta" error={errores.citas_hasta} ayuda="Última hora (cada 30 min).">
                  <Entrada type="time" step={1800} value={v("citas_hasta")} onChange={(e) => cambiar("citas_hasta", e.target.value)} error={errores.citas_hasta} />
                </Campo>
                <div />
              </div>
              <div className="mt-5 grid gap-4 lg:grid-cols-2">
                <div className="rounded-xl border border-gray-200 p-4">
                  <p className="text-sm font-semibold text-noche-900">Garantía de grupos pequeños</p>
                  <p className="mb-2 text-xs text-gray-500">Menos de {v("grupo_grande_desde") || "24"} prendas: la deja cada cliente.</p>
                  <Campo etiqueta="Qué deja al recoger" error={errores.garantia_alquiler} ayuda="Una por línea. Sale en el recibo, el correo de la cita y la web.">
                    <AreaTexto rows={3} maxLength={500} value={v("garantia_alquiler")} onChange={(e) => cambiar("garantia_alquiler", e.target.value)} />
                  </Campo>
                </div>
                <div className="rounded-xl border border-gray-200 p-4">
                  <p className="text-sm font-semibold text-noche-900">Garantía de grupos grandes</p>
                  <p className="mb-2 text-xs text-gray-500">Desde {v("grupo_grande_desde") || "24"} prendas (fraternidades, bloques): la deja el encargado del grupo.</p>
                  <Campo etiqueta="Qué deja el encargado" error={errores.garantia_grupo_grande} ayuda="Una por línea. El carnet es obligatorio.">
                    <AreaTexto rows={3} maxLength={500} value={v("garantia_grupo_grande")} onChange={(e) => cambiar("garantia_grupo_grande", e.target.value)} />
                  </Campo>
                  <div className="mt-3">{numero("garantia_efectivo_prenda", "Más efectivo por prenda", "0 = sin efectivo. Se devuelve al recibir los trajes.", "Bs")}</div>
                </div>
              </div>
              <div className="mt-5 rounded-xl bg-marca-50 p-4 text-sm text-noche-900">
                <p className="font-semibold">Así queda con un alquiler de Bs {ejemplo}:</p>
                <p className="mt-1">Reserva pagando <strong>Bs {Math.ceil(ejemplo * pct("porcentaje_reserva") / 100)}</strong> con QR · devuelve como máximo <strong>{v("dias_max_flete") || "–"} días</strong> después · si se atrasa paga <strong>Bs {Math.round(ejemplo * pct("porcentaje_atraso") / 100)}</strong> extra · citas de <strong>{v("citas_desde")}</strong> a <strong>{v("citas_hasta")}</strong>. Un grupo grande de 30 prendas deja <strong>Bs {30 * (Number(v("garantia_efectivo_prenda")) || 0)}</strong> de garantía en efectivo.</p>
              </div>
            </Tarjeta>
          )}

          {pestana === "confeccion" && (
            <Tarjeta titulo="Reglas de la confección">
              <div className="grid gap-4 sm:grid-cols-2">
                {numero("porcentaje_adelanto_confeccion", "Adelanto para confeccionar", "Se paga con QR y tú lo aceptas.", "%")}
                {numero("grupo_grande_desde", "Grupo grande desde", "Desde estas prendas no hay recargo.", "prendas")}
                {numero("recargo_grupo_pequeno", "Recargo a grupos pequeños", "Se suma si piden menos prendas.", "%")}
                {numero("margen_confeccion", "Utilidad del taller", "Sobre materiales y mano de obra.", "%")}
                {numero("dias_validez_cotizacion", "Validez de una cotización", "Después vence si no responde.", "días")}
              </div>
              <div className="mt-5 rounded-xl bg-marca-50 p-4 text-sm text-noche-900">
                <p className="font-semibold">Así se calcula una prenda que cuesta Bs {ejemplo} en materiales y mano de obra:</p>
                <p className="mt-1">Grupo grande ({v("grupo_grande_desde") || "–"}+ prendas): <strong>Bs {Math.round(ejemplo * (1 + pct("margen_confeccion") / 100))}</strong> · grupo pequeño: <strong>Bs {Math.round(ejemplo * (1 + pct("margen_confeccion") / 100) * (1 + pct("recargo_grupo_pequeno") / 100))}</strong>.</p>
              </div>
            </Tarjeta>
          )}

          {pestana === "pagos" && (
            <Tarjeta titulo="Pago con QR">
              <div className="grid gap-6 md:grid-cols-[minmax(0,1fr)_17rem]">
                <div className="space-y-4">
                  <p className="text-sm text-gray-600">El sistema <strong>genera el QR</strong> de cada pago con estos datos de cuenta, el <strong>monto exacto</strong> y el código del pedido como motivo. El cliente lo ve al reservar un alquiler o al pagar el adelanto de una confección, y cada pago aparece en <strong>Adelantos por QR</strong>.</p>
                  {texto("banco_nombre", "Banco", { max: 60 })}
                  {texto("cuenta_numero", "Número de cuenta", { max: 20, ayuda: "Solo dígitos." })}
                  {texto("titular_qr", "Beneficiario (titular de la cuenta)", { max: 60 })}
                  <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Los datos actuales son <strong>ficticios, de demostración</strong>. Cuando la tienda use el sistema de verdad, aquí pone su cuenta real.</p>
                </div>
                <div>
                  <p className="mb-2 text-center text-xs font-semibold uppercase tracking-wide text-gray-500">Vista previa (al guardar se actualiza)</p>
                  {datos.qr_ejemplo && <TarjetaQr qr={datos.qr_ejemplo} compacta />}
                </div>
              </div>
            </Tarjeta>
          )}

          {pestana === "politicas" && (
            <Tarjeta titulo="Políticas de la tienda">
              <p className="mb-3 text-sm text-gray-500">Se muestran en los términos y condiciones. Escribe una política por línea.</p>
              <AreaTexto rows={8} maxLength={3000} value={v("politicas")} onChange={(e) => cambiar("politicas", e.target.value)} />
            </Tarjeta>
          )}

          {pestana === "seguridad" && datos.seguridad && (
            <Tarjeta titulo="Seguridad (solo lectura)">
              <p className="mb-4 text-sm text-gray-500">Están fijos en el servidor y no se pueden cambiar desde el panel, para que nadie pueda debilitar la seguridad.</p>
              <dl className="grid gap-4 text-sm sm:grid-cols-2">
                <div className="rounded-xl bg-gray-50 p-4"><dt className="text-xs uppercase text-gray-500">Contraseña mínima</dt><dd className="mt-1 font-medium">{datos.seguridad.contrasena_minimo} caracteres, con mayúscula, minúscula y número</dd></div>
                <div className="rounded-xl bg-gray-50 p-4"><dt className="text-xs uppercase text-gray-500">Intentos de ingreso</dt><dd className="mt-1 font-medium">{datos.seguridad.intentos_login_por_minuto} por minuto</dd></div>
                <div className="rounded-xl bg-gray-50 p-4"><dt className="text-xs uppercase text-gray-500">Código por correo (OTP)</dt><dd className="mt-1 font-medium">{datos.seguridad.codigo_otp_digitos} dígitos, vence en {datos.seguridad.codigo_otp_minutos} min, {datos.seguridad.codigo_otp_intentos} intentos</dd></div>
                <div className="rounded-xl bg-gray-50 p-4"><dt className="text-xs uppercase text-gray-500">Sesión inactiva</dt><dd className="mt-1 font-medium">se cierra a los {datos.seguridad.sesion_inactiva_minutos} min</dd></div>
                <div className="rounded-xl bg-gray-50 p-4 sm:col-span-2"><dt className="text-xs uppercase text-gray-500">Se pide código para</dt><dd className="mt-1 font-medium">{datos.seguridad.otp_para.join(" · ")}</dd></div>
              </dl>
            </Tarjeta>
          )}

          {pestana !== "seguridad" && (
            <div className="flex items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white p-4">
              <p className="text-xs text-gray-500">Los cambios de todas las pestañas se guardan juntos.</p>
              <Boton type="submit" cargando={guardando}>Guardar configuración</Boton>
            </div>
          )}
        </div>
      </form>
    </>
  )
}
