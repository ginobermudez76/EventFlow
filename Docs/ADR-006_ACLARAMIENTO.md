# Aclaración de alcance para ADR-006 — Modelo de datos y persistencia

**Proyecto:** EventFlow  
**Documento relacionado:** [ADR-006 — Modelo de datos y persistencia PostgreSQL](ADRs/ADR-006.md)
**Estado:** Alcance académico actualizado y aceptado
**Fecha:** 7 de diciembre de 2026

## 1. Propósito

ADR-006 documenta una visión amplia del modelo de datos al que EventFlow podría evolucionar. Esta aclaración conserva esa visión y ordena su aplicación en etapas para que la entrega académica pueda demostrar un flujo transaccional concreto sin exigir la implementación anticipada de todas las capacidades del producto.

La actividad académica se aborda como un sistema de reservas para eventos. Además del flujo de publicación, reserva, cancelación, capacidad y asistencia, se amplió explícitamente el alcance para incluir lista de espera con promoción manual, QR de check-in y notificaciones asíncronas. La SPA ofrece la interfaz conectada; las reglas, autorización, aislamiento e integridad se hacen cumplir en el backend y PostgreSQL.

Este documento delimita el alcance funcional y se complementa con los ADR de decisiones técnicas. El aislamiento RLS y Redis están detallados en ADR-007 y ADR-016, respectivamente; esta aclaración registra su estado actual.

## 2. Etapa académica: núcleo implementable

El diseño y la implementación de la entrega deben priorizar únicamente las entidades y restricciones necesarias para demostrar el flujo central.

### 2.1 Identidad y organizaciones

- Organizaciones que poseen sus eventos.
- Usuarios y membresías entre usuarios y organizaciones cuando sean necesarias para el caso de uso.
- Roles básicos para separar administración de organización, operación y participación.
- Contexto de organización aplicado y autorizado en el backend.
- Aislamiento lógico de los datos organizacionales mediante membresías y autorización de aplicación, reforzado por políticas PostgreSQL RLS conforme al ADR-007. RLS, roles separados y pruebas con PostgreSQL real están implementados y verificados.

### 2.2 Eventos

- Evento con propietario, título, estado, fechas, capacidad y ventana de reserva.
- Modalidad y ubicación solo con el detalle requerido para presentar el caso.
- Estados esenciales para distinguir un evento en preparación de uno publicado, cerrado o cancelado.

### 2.3 Reservas e inscripciones

- Reserva asociada a un participante y un evento.
- Estados mínimos para representar una reserva activa y una cancelada; se podrán añadir otros si el flujo implementado los necesita.
- Restricción contra reservas activas duplicadas para el mismo participante y evento.
- Control transaccional para que las reservas confirmadas no superen la capacidad.
- Cancelación consistente que libere el cupo según las reglas del sistema.

La lista de espera forma parte de la entrega ampliada. Si el evento está lleno y la lista está habilitada, la solicitud queda en cola FIFO con posición visible. Una persona autorizada confirma manualmente la promoción cuando haya capacidad; el sistema actualiza capacidad, posición, auditoría y aviso de forma consistente.

### 2.4 Asistencia

- Registro básico de asistencia vinculado a una reserva o participante y evento/sesión.
- Prevención de registros duplicados cuando corresponda.
- El participante confirmado puede obtener un token QR de un solo uso; el API valida hash, evento, vencimiento, revocación y consumo antes de registrar asistencia.

### 2.5 Notificaciones asíncronas

- Se despachan después de confirmar la transacción mediante Laravel Queue con driver PostgreSQL.
- La entrega contempla avisos dentro de EventFlow y correo; el fallo del proveedor no revierte la reserva.
- El worker y los reintentos acotados forman parte del entorno local. Outbox transaccional queda fuera de esta entrega.

### 2.6 Integridad y persistencia

- PostgreSQL como fuente de verdad.
- Migraciones Laravel versionadas.
- Claves primarias y foráneas, campos obligatorios y restricciones `UNIQUE` o `CHECK` relevantes al flujo.
- Tipos de datos adecuados para identificadores y fechas.
- Transacciones en las operaciones de reserva y cancelación.
- Índices básicos derivados de las relaciones y consultas implementadas.
- Pruebas enfocadas en las reglas de negocio, permisos, aislamiento y capacidad.
- PostgreSQL RLS aplicado a datos tenant-owned y validado con el rol runtime, conforme al ADR-007.
- Redis privado para limitación distribuida de endpoints y caché selectiva no autoritativa, conforme al ADR-016.

El modelo debe ser normalizado y explicable. No hace falta diseñar en la entrega todas las tablas de una plataforma comercial futura.

## 3. Evolución del portafolio: capacidades previstas

Las siguientes capacidades se conservan como dirección posible de producto y pueden modelarse o implementarse en etapas futuras. Su presencia en ADR-006 no las convierte en requisitos de la entrega académica.

### 3.1 Evolución funcional

- Promoción automática, reservas temporales de capacidad y selección competitiva.
- Eventos presenciales, virtuales e híbridos con gestión completa de ubicaciones, accesos y capacidades por modalidad.
- Sesiones avanzadas de asistencia y validación QR de riesgo adaptativo.
- Preferencias multicanal y proveedores externos productivos.
- Pagos simulados o manuales, intentos de pago, conciliación, reembolsos e integración con proveedores, sujeto a decisiones posteriores.
- Comprobantes, archivos y almacenamiento externo.
- Configuración de tenants, métricas de uso y cuotas.
- Auditoría ampliada, solicitudes de eliminación de cuentas y anonimización controlada.
- Procesamiento asíncrono y Transactional Outbox.

### 3.2 Evolución técnica y operativa

- Aprovisionamiento automatizado de tenants y herramientas de administración de plataforma.
- Caché distribuida extensa o de datos sensibles sin una decisión específica de invalidación y autorización.
- Estrategias avanzadas de concurrencia, idempotencia y retención de claves.
- Indexación detallada según patrones de consulta y volumen real.
- Backups, archivado WAL, recuperación PITR y objetivos RPO/RTO.
- Observabilidad ampliada, métricas y procedimientos de recuperación.
- Políticas de retención de datos y archivos, y validación regulatoria cuando aplique.
- Evolución avanzada del esquema y migraciones de transición.

Estas decisiones requieren contexto de uso, infraestructura y requisitos reales antes de fijar detalles o implementarlas.

## 4. Reglas de delimitación

1. El alcance académico se determina por el flujo de reservas y por la ampliación explícita de lista de espera, QR y notificaciones.
2. Cada tabla, estado, índice o componente incluido en la entrega debe respaldar una regla de negocio, una consulta o un requisito demostrable.
3. Las capacidades futuras no deben ser dependencias necesarias para ejecutar el MVP.
4. Los elementos pospuestos permanecen como opciones de evolución; no se consideran descartados.
5. Mencionar una tecnología o mecanismo en ADR-006 no significa que esté instalado, implementado, probado o aprobado para la entrega.
6. Las funciones fuera de este alcance requieren ADR y revisión antes de ampliar el modelo.
7. La implementación debe evitar acoplar el núcleo de reservas a pagos, notificaciones o proveedores externos.

## 5. Relación con ADR-006 y estado

ADR-006 conserva la visión amplia del modelo de datos de EventFlow y queda aceptado para el alcance académico actualizado en este documento. Esta aclaración incluye reservas/cancelaciones, capacidad, asistencia, lista de espera manual, QR de un solo uso, notificaciones asíncronas y aislamiento PostgreSQL RLS conforme al ADR-007. Pagos, superadministración y otras capacidades quedan como evolución.

La aceptación delimita el trabajo aprobado; el estado de implementación se verifica en el código, migraciones y pruebas del repositorio. RLS está implementado y probado conforme al ADR-007. Redis está integrado para rate limiting y caché selectiva, probado conforme al ADR-016. Las verificaciones manuales aún pendientes (renovación del JWT tras expiración en navegador, escaneo con cámara real y cobertura responsive exhaustiva) se registran como límites de validación, no como ausencia de esas funciones.
