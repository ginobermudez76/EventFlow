# EventFlow Frontend

SPA en React + TypeScript + Vite conectada a la API REST `/api/v1` de EventFlow.

## Modos de ejecución

- **Modo API real (Laravel + PostgreSQL)**:
  Copiar `.env.example` a `.env` y definir `VITE_API_URL`:

  ```dotenv
  VITE_API_URL=http://localhost:8000/api/v1
  ```

  Con `VITE_API_URL` definida, `src/shared/api/client.ts` envía todas las solicitudes mediante `fetch` al backend real y no recurre a `mockFetch`.

- **Modo Mock (demostración local sin backend)**:
  Si `VITE_API_URL` no está definida, el cliente utiliza `src/shared/api/mock/server.ts`.

## Almacenamiento de credenciales (ADR-003)

El cliente envía el JWT en el encabezado `Authorization: Bearer <token>` hacia la API desacoplada y persiste la sesión en `localStorage` (`eventflow-auth`). Al iniciar o cerrar sesión (`signIn` / `signOut` en `src/app/providers/auth.tsx`), se limpia la caché de TanStack Query (`queryClient.clear()`) y `logout` revoca el `jti` en el backend. Nunca se envían tokens en URLs ni logs.

## Comandos

```bash
npm run typecheck
npm run build
npx vitest run
```
