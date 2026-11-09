# Rastreo Carga Crítica · versión TypeScript (alfa)

Versión nueva escrita desde cero con **Node.js + TypeScript** (backend) y **Next.js / React** (frontend).
La versión PHP (`../servidor`, `../licencias`) **no se modifica** y sigue siendo la versión de producción.

| Carpeta | Qué es |
| --- | --- |
| `backend/` | API en Express. Misma base de datos, mismas tablas y misma API que PHP (`/api/<acción>` y `/api/index.php?r=<acción>`). |
| `frontend/` | Interfaz en Next.js (App Router). Llama a `/api/*`, que Next reenvía al backend. |
| `PLAN.md` | Qué está hecho y qué falta, por fases. |

## Probar en su computador (Node 22.5 o superior)
```bash
# 1) Backend
cd backend
cp .env.example .env          # RCC_DB=sqlite usa un archivo; para MySQL complete RCC_DB_*
npm install
npm run dev                   # http://localhost:8080/api/estado

# 2) Frontend (otra terminal)
cd frontend
npm install
API_URL=http://localhost:8080 npm run dev   # http://localhost:3000
```
Para usar los mismos datos de la versión PHP, apunte `RCC_DB_*` a la misma base MySQL (o copie el archivo SQLite).
El primer usuario administrador se crea hoy con el instalador PHP; el instalador propio llega en la fase 4.

## Producción (Google Cloud / AWS)
- Backend: `npm run build && npm start` (o un contenedor con Node 22). Variables `RCC_*` iguales a las de PHP.
- Frontend: `npm run build && npm start` con `API_URL` apuntando al backend, o desplegado en Vercel / Cloud Run.
