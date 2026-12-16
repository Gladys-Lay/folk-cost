import { defineConfig, loadEnv, type Plugin } from "vite"
import react from "@vitejs/plugin-react"
import tailwindcss from "@tailwindcss/vite"

/*
  Seguridad del frontend al compilar (npm run build):
  - Política de seguridad de contenido (CSP): el navegador solo ejecuta los scripts del propio sitio
    y solo se conecta con la API de Folk Cost. Bloquea scripts inyectados (XSS) y conexiones a otros servidores.
  - Sin "source maps" ni console.log: el código publicado sale minificado.
  Nota: todo lo que llega al navegador se puede ver; por eso los precios, permisos y validaciones
  se vuelven a calcular y comprobar SIEMPRE en el backend (el cliente no puede cambiarlos).
*/
function politicaSeguridad(api: string): Plugin {
  const origenApi = new URL(api).origin
  const csp = [
    "default-src 'self'",
    "script-src 'self'",
    "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
    "font-src 'self' https://fonts.gstatic.com",
    `img-src 'self' data: blob: ${origenApi}`,
    `connect-src 'self' ${origenApi}`,
    "object-src 'none'",
    "base-uri 'self'",
    "form-action 'self'",
  ].join("; ")
  return {
    name: "folkcost-csp",
    apply: "build",
    transformIndexHtml: (html) => html.replace("<head>", `<head>\n    <meta http-equiv="Content-Security-Policy" content="${csp}" />\n    <meta name="referrer" content="strict-origin-when-cross-origin" />`),
  }
}

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), "")
  return {
    plugins: [react(), tailwindcss(), politicaSeguridad(env.VITE_API_URL || "http://localhost:8000/api")],
    // En Docker (Windows) los cambios de archivos se detectan revisando cada 0,3 s
    server: { port: 5173, watch: process.env.VITE_EN_DOCKER === "true" ? { usePolling: true, interval: 300 } : undefined },
    build: { sourcemap: false },
    esbuild: mode === "production" ? { drop: ["console", "debugger"], legalComments: "none" } : {},
  }
})
