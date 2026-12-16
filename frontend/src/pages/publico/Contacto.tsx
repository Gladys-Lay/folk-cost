import { useState, type FormEvent } from "react"
import { api, ApiError, mensajeDe } from "../../lib/api"
import { useAuth } from "../../lib/auth"
import { enlaceWhatsapp, useNegocio } from "../../lib/negocio"
import { limpiar, reglas, type Errores } from "../../lib/validar"
import { Alerta, AreaTexto, Boton, Campo, Entrada, Selector } from "../../components/ui"
import { IconoCorreo, IconoFacebook, IconoInstagram, IconoReloj, IconoTelefono, IconoTiktok, IconoUbicacion, IconoWhatsapp } from "../../components/ui/Iconos"

/* Contacto: WhatsApp, redes sociales, ubicación y formulario de consultas. */
export default function Contacto() {
  const { negocio: n } = useNegocio()
  const { usuario } = useAuth()
  const [f, setF] = useState({ nombre: usuario?.name ?? "", email: usuario?.email ?? "", telefono: usuario?.telefono ?? "", asunto: "alquiler", mensaje: "" })
  const [errores, setErrores] = useState<Errores>({})
  const [enviando, setEnviando] = useState(false)
  const [enviado, setEnviado] = useState("")

  const enviar = async (e: FormEvent) => {
    e.preventDefault()
    const errs = limpiar({
      nombre: reglas.nombre(f.nombre),
      email: reglas.correo(f.email),
      telefono: f.telefono ? reglas.celular(f.telefono) : "",
      mensaje: f.mensaje.trim().length < 10 ? "Cuéntanos un poco más (al menos 10 caracteres)." : "",
    })
    setErrores(errs)
    if (Object.keys(errs).length) return
    setEnviando(true)
    try {
      const r = await api<{ message: string }>("/consultas", { method: "POST", body: { ...f, telefono: f.telefono || null } })
      setEnviado(r.message)
      setF({ ...f, mensaje: "" })
    } catch (err) {
      setErrores(err instanceof ApiError ? { ...err.errores, general: Object.keys(err.errores).length ? "" : err.message } : { general: mensajeDe(err) })
    } finally {
      setEnviando(false)
    }
  }

  const datos = [
    { Icono: IconoUbicacion, titulo: "Ubicación", texto: `${n.direccion}, ${n.ciudad}`, url: n.mapa_url },
    { Icono: IconoWhatsapp, titulo: "WhatsApp", texto: n.whatsapp ? `+${n.whatsapp.slice(0, 3)} ${n.whatsapp.slice(3)}` : "", url: enlaceWhatsapp(n.whatsapp) },
    { Icono: IconoTelefono, titulo: "Teléfono", texto: n.telefono, url: "" },
    { Icono: IconoCorreo, titulo: "Correo", texto: n.correo, url: n.correo ? `mailto:${n.correo}` : "" },
    { Icono: IconoReloj, titulo: "Horario", texto: n.horario, url: "" },
  ].filter((d) => d.texto)

  return (
    <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6">
      <p className="text-sm font-semibold uppercase tracking-[0.18em] text-marca-600">Contacto</p>
      <h1 className="mt-1 text-4xl font-bold text-noche-900">Hablemos de tu próxima entrada</h1>
      <p className="mt-2 max-w-2xl text-gray-600">Escríbenos por WhatsApp, visítanos en la zona Los Andes o envíanos tu consulta y te respondemos pronto.</p>

      <div className="mt-10 grid gap-8 lg:grid-cols-5">
        <div className="space-y-4 lg:col-span-2">
          {datos.map(({ Icono, titulo, texto, url }) => {
            const contenido = (
              <>
                <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-noche-900 text-marca-400"><Icono className="h-5 w-5" /></span>
                <span><span className="block text-xs font-semibold uppercase tracking-wider text-gray-500">{titulo}</span><span className="text-gray-900">{texto}</span></span>
              </>
            )
            return url ? (
              <a key={titulo} href={url} target="_blank" rel="noreferrer" className="flex items-center gap-4 rounded-2xl border border-gray-200 bg-white p-4 transition hover:border-marca-400">{contenido}</a>
            ) : <div key={titulo} className="flex items-center gap-4 rounded-2xl border border-gray-200 bg-white p-4">{contenido}</div>
          })}
          <div className="flex gap-2 pt-2">
            {[[n.facebook, "Facebook", IconoFacebook], [n.instagram, "Instagram", IconoInstagram], [n.tiktok, "TikTok", IconoTiktok]].filter(([u]) => u).map(([url, nombre, I]) => {
              const Icono = I as typeof IconoFacebook
              return <a key={nombre as string} href={url as string} target="_blank" rel="noreferrer" aria-label={nombre as string} className="flex h-11 w-11 items-center justify-center rounded-full bg-white text-noche-900 ring-1 ring-gray-200 hover:bg-marca-500"><Icono /></a>
            })}
          </div>
          <a href={enlaceWhatsapp(n.whatsapp)} target="_blank" rel="noreferrer" className="flex items-center justify-center gap-2 rounded-xl bg-[#1f7a4d] px-5 py-3.5 font-semibold text-white hover:opacity-90">
            <IconoWhatsapp /> Escribir por WhatsApp
          </a>
        </div>

        <form onSubmit={enviar} className="rounded-3xl border border-gray-200 bg-white p-6 sm:p-8 lg:col-span-3" noValidate>
          <h2 className="font-serif text-2xl font-bold text-noche-900">Envíanos tu consulta</h2>
          {enviado && <div className="mt-4"><Alerta tipo="exito">{enviado}</Alerta></div>}
          {errores.general && <div className="mt-4"><Alerta>{errores.general}</Alerta></div>}
          <div className="mt-5 grid gap-4 sm:grid-cols-2">
            <Campo etiqueta="Nombre completo" error={errores.nombre}><Entrada icono="usuario" value={f.nombre} error={errores.nombre} onChange={(e) => setF({ ...f, nombre: e.target.value.replace(/[^\p{L}\s.'-]/gu, "") })} /></Campo>
            <Campo etiqueta="Correo" error={errores.email}><Entrada icono="correo" type="email" value={f.email} error={errores.email} onChange={(e) => setF({ ...f, email: e.target.value })} /></Campo>
            <Campo etiqueta="Celular (opcional)" error={errores.telefono}><Entrada icono="telefono" inputMode="numeric" value={f.telefono} error={errores.telefono} onChange={(e) => setF({ ...f, telefono: e.target.value.replace(/\D/g, "").slice(0, 8) })} /></Campo>
            <Campo etiqueta="Asunto">
              <Selector value={f.asunto} onChange={(e) => setF({ ...f, asunto: e.target.value })}>
                <option value="alquiler">Alquiler de trajes</option>
                <option value="confeccion">Confección por cantidad</option>
                <option value="ninos">Trajes para niños</option>
                <option value="otro">Otra consulta</option>
              </Selector>
            </Campo>
            <Campo etiqueta="Mensaje" error={errores.mensaje} className="sm:col-span-2">
              <AreaTexto rows={5} maxLength={2000} value={f.mensaje} onChange={(e) => setF({ ...f, mensaje: e.target.value })} placeholder="¿Qué traje necesitas, cuántas prendas y para qué fecha?" />
            </Campo>
          </div>
          <Boton type="submit" className="mt-5 w-full py-3 sm:w-auto sm:px-8" cargando={enviando}>Enviar consulta</Boton>
        </form>
      </div>
    </div>
  )
}
