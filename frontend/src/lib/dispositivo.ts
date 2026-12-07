/* Identificador aleatorio de este navegador. Sirve para que el administrador marque "confiar en este equipo"
   y no tenga que escribir el código OTP cada vez que entra desde su computadora. No contiene datos personales. */
const CLAVE = "folkcost-dispositivo"

export function idDispositivo(): string {
  try {
    let id = localStorage.getItem(CLAVE)
    if (!id) {
      id = crypto.randomUUID?.() ?? Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, "0")).join("")
      localStorage.setItem(CLAVE, id)
    }
    return id
  } catch {
    return ""
  }
}
