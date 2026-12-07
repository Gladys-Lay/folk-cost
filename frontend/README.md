# Folk Cost — Frontend (React)

React 19 + TypeScript + Vite + Tailwind CSS 4 + React Router 7. Todos los datos vienen de la API (`.env` → `VITE_API_URL`).

```
npm install      # la primera vez
npm run dev      # http://localhost:5173
npm run build    # versión final en la carpeta dist/
```

## Rutas

| Ruta | Página | Quién |
|---|---|---|
| `/` | Inicio | Todos |
| `/catalogo`, `/catalogo/:id` | Catálogo y detalle con cotizador | Todos |
| `/login`, `/registro`, `/recuperar-contrasena`, `/restablecer-contrasena` | Acceso | Todos |
| `/mis-pedidos`, `/mis-pedidos/:id`, `/mi-cuenta` | Pedidos y cuenta del cliente | Cliente |
| `/admin` | Dashboard | Administrador |
| `/admin/pedidos(/:id)` | Pedidos, estados y pagos | Administrador |
| `/admin/clientes(/:id)` | Clientes e historial | Administrador |
| `/admin/vestimentas`, `/nueva`, `/:id` | Vestimentas con foto y materiales | Administrador |
| `/admin/materiales(/:id)` | Materiales, stock y kardex | Administrador |
| `/admin/danzas` | Danzas | Administrador |
| `/admin/reportes` | Reportes con gráficos, Excel (CSV) e impresión | Administrador |
| `/admin/cuenta` | Cuenta del administrador | Administrador |

## Carpetas

```
src/
├── App.tsx               todas las rutas
├── lib/                  api.ts (conexión), auth.tsx (sesión), validar.ts, formato.ts, tipos.ts
├── layouts/              plantilla pública, plantilla del panel, protección por rol
├── components/ui/        botones, campos, tablas, ventanas, avisos
├── components/charts/    gráficos en SVG
├── components/pedido/    seguimiento y desglose de pedidos
└── pages/                publico/ · cliente/ · admin/
```
