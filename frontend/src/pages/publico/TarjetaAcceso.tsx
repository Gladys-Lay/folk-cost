import type { ReactNode } from "react"
import { Link } from "react-router-dom"

/*
  Tarjeta dividida (como el ejemplo del video):
  - izquierda: panel animado con los colores del aguayo y una frase;
  - derecha: el formulario.
*/
export default function TarjetaAcceso({ titulo, descripcion, children, pie, pestana, frase = ["Tradición que se viste.", "Precio que se entiende."] }: {
  titulo: string
  descripcion: string
  children: ReactNode
  pie?: ReactNode
  pestana?: "login" | "registro"
  frase?: [string, string]
}) {
  return (
    <div className="grid w-full max-w-4xl overflow-hidden rounded-3xl bg-white/80 shadow-2xl shadow-black/40 ring-1 ring-white/20 backdrop-blur-2xl md:grid-cols-2">
      {/* Panel animado */}
      <div className="sobre-foto relative hidden min-h-[560px] overflow-hidden md:block" aria-hidden="true">
        <div className="aguayo absolute inset-0 animate-telar opacity-95" />
        <div className="absolute inset-0 bg-[repeating-linear-gradient(90deg,transparent_0_46px,rgba(11,22,38,.35)_46px_50px)]" />
        <svg className="absolute inset-0 h-full w-full opacity-40 mix-blend-overlay" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <pattern id="rombos" width="48" height="48" patternUnits="userSpaceOnUse">
              <path d="M24 4 44 24 24 44 4 24Z" fill="none" stroke="#fff" strokeWidth="2" />
              <path d="M24 16 32 24 24 32 16 24Z" fill="#fff" />
            </pattern>
          </defs>
          <rect width="100%" height="100%" fill="url(#rombos)" />
        </svg>
        <div className="absolute inset-0 bg-gradient-to-t from-noche-900 via-noche-900/75 via-35% to-transparent" />
        <div className="absolute left-6 top-6 rounded-full bg-noche-900/70 px-3 py-1 text-xs font-medium text-white backdrop-blur">Taller de vestimentas folclóricas</div>
        <div className="absolute inset-x-6 bottom-7 text-white">
          <p className="text-3xl font-bold leading-tight tracking-tight">{frase[0]}<br /><span className="text-marca-400">{frase[1]}</span></p>
          <p className="mt-2 text-sm text-noche-300">Alquila o cotiza la confección de tus trajes y sigue cada paso en línea.</p>
        </div>
      </div>

      {/* Formulario */}
      <div className="flex flex-col justify-center px-6 py-8 sm:px-10 sm:py-10">
        <h1 className="text-center text-2xl font-bold tracking-tight text-noche-900">{titulo}</h1>
        <p className="mt-1 text-center text-sm text-gray-500">{descripcion}</p>

        {pestana && (
          <nav className="mt-6 grid grid-cols-2 rounded-xl bg-noche-900/5 p-1 text-sm font-medium" aria-label="Acceso">
            {([["login", "/login", "Iniciar sesión"], ["registro", "/registro", "Registro"]] as const).map(([id, to, texto]) => (
              <Link
                key={id}
                to={to}
                replace
                aria-current={pestana === id ? "page" : undefined}
                className={`rounded-lg py-2 text-center transition ${pestana === id ? "bg-white text-noche-900 shadow-sm" : "text-gray-500 hover:text-noche-900"}`}
              >
                {texto}
              </Link>
            ))}
          </nav>
        )}

        <div className="mt-6">{children}</div>
        {pie && <div className="mt-6 text-center text-sm text-gray-600">{pie}</div>}
      </div>
    </div>
  )
}
