# EventFlow Frontend

SPA de EventFlow construida con React, TypeScript, Vite y TanStack Router/Query. Consume exclusivamente la API REST de Laravel; no incluye un servidor mock ni datos de demostración embebidos.

## Configuración local

Copiar `.env.example` a `.env` y configurar la URL de la API:

```dotenv
VITE_API_URL=http://localhost:8000/api/v1
```

Instalar dependencias con npm (`npm install`) y ejecutar `npm run dev`. La SPA se sirve por defecto en `http://localhost:5173`.

## Sesión

El access token permanece en memoria y se envía como bearer token. Laravel guarda el refresh token rotativo en una cookie `HttpOnly`, `SameSite=Lax` y `Secure` en producción; la SPA no lo lee ni lo persiste en `localStorage`. CORS debe permitir credenciales y el origen del frontend.

## Funcionalidades conectadas

- Catálogo público, detalle, registro e inicio de sesión.
- Alta de organización inicial y panel por rol.
- Gestión de eventos, capacidad y activación de lista de espera.
- Reservas, cancelaciones y vista de posición de espera.
- Promoción manual de personas en espera.
- QR de un solo uso para check-in y escaneo con cámara (si el navegador lo soporta), con ingreso manual como alternativa.
- Avisos en la aplicación.

## Comandos

```bash
npm run typecheck
npm run build
npx vitest run
```
