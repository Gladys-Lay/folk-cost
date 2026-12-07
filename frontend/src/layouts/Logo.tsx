import { Link } from "react-router-dom"

/** Nombre del negocio en texto (por ahora sin logotipo). "oscuro" = para fondos café oscuro. */
export default function Logo({ to = "/", oscuro = false, nombre = "Folk Cost" }: { to?: string; oscuro?: boolean; nombre?: string }) {
  return (
    <Link to={to} className="flex items-baseline gap-1.5 whitespace-nowrap" aria-label={`${nombre}, inicio`}>
      <span className={`font-serif text-xl font-bold tracking-tight ${oscuro ? "text-white" : "text-noche-900"}`}>{nombre}</span>
    </Link>
  )
}
