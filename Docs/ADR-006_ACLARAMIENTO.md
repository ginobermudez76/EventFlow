# Aclaración de alcance para ADR-006 — Modelo de datos y persistencia

**Proyecto:** EventFlow  
**Documento relacionado:** [ADR-006 — Modelo de datos y persistencia PostgreSQL](ADRs/ADR-006.md)
**Estado:** Guía de delimitación para la entrega académica y la evolución del portafolio
**Fecha:** 7 de diciembre de 2026

## 1. Propósito

ADR-006 documenta una visión amplia del modelo de datos al que EventFlow podría evolucionar. Esta aclaración conserva esa visión y ordena su aplicación en etapas para que la entrega académica pueda demostrar un flujo transaccional concreto sin exigir la implementación anticipada de todas las capacidades del producto.

La actividad académica se abordará como un sistema de reservas para eventos. Su flujo principal consiste en publicar un evento, solicitar o cancelar una reserva, validar disponibilidad y registrar asistencia. La SPA ofrece la interfaz de demostración; las reglas, autorización, aislamiento e integridad se hacen cumplir en el backend y PostgreSQL.

Este documento es una guía de alcance, no sustituye ADR-006 ni aprueba automáticamente cada decisión contenida en él. Los ADR existentes se mantienen sin cambios.

## 2. Etapa académica: núcleo implementable

El diseño y la implementación de la entrega deben priorizar únicamente las entidades y restricciones necesarias para demostrar el flujo central.

### 2.1 Identidad y organizaciones

- Organizaciones que poseen sus eventos.
- Usuarios y membresías entre usuarios y organizaciones cuando sean necesarias para el caso de uso.
- Roles básicos para separar administración de organización, operación y participación.
- Contexto de organización aplicado y autorizado en el backend.
- Aislamiento lógico de los datos organizacionales. Las políticas PostgreSQL RLS no se presumen implementadas en esta etapa.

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

La lista de espera y su promoción manual solo se incluirán en la entrega si el tiempo y los requisitos explícitos de evaluación lo justifican. No son prerequisitos del flujo mínimo.

### 2.4 Asistencia

- Registro básico de asistencia vinculado a una reserva o participante y evento/sesión.
- Prevención de registros duplicados cuando corresponda.
- La captura mediante QR no es necesaria para demostrar el registro de asistencia.

### 2.5 Integridad y persistencia

- PostgreSQL como fuente de verdad.
- Migraciones Laravel versionadas.
- Claves primarias y foráneas, campos obligatorios y restricciones `UNIQUE` o `CHECK` relevantes al flujo.
- Tipos de datos adecuados para identificadores y fechas.
- Transacciones en las operaciones de reserva y cancelación.
- Índices básicos derivados de las relaciones y consultas implementadas.
- Pruebas enfocadas en las reglas de negocio, permisos, aislamiento y capacidad.

El modelo debe ser normalizado y explicable. No hace falta diseñar en la entrega todas las tablas de una plataforma comercial futura.

## 3. Evolución del portafolio: capacidades previstas

Las siguientes capacidades se conservan como dirección posible de producto y pueden modelarse o implementarse en etapas futuras. Su presencia en ADR-006 no las convierte en requisitos de la entrega académica.

### 3.1 Evolución funcional

- Lista de espera, promoción manual o automatizada y reservas temporales de capacidad.
- Eventos presenciales, virtuales e híbridos con gestión completa de ubicaciones, accesos y capacidades por modalidad.
- Sesiones de asistencia, QR seguros y validación avanzada.
- Notificaciones multicanal y preferencias de comunicación.
- Pagos simulados o manuales, intentos de pago, conciliación, reembolsos e integración con proveedores, sujeto a decisiones posteriores.
- Comprobantes, archivos y almacenamiento externo.
- Configuración de tenants, métricas de uso y cuotas.
- Auditoría ampliada, solicitudes de eliminación de cuentas y anonimización controlada.
- Procesamiento asíncrono y Transactional Outbox.

### 3.2 Evolución técnica y operativa

- PostgreSQL RLS y políticas por tabla, con pruebas de aislamiento.
- Estrategias avanzadas de concurrencia, idempotencia y retención de claves.
- Indexación detallada según patrones de consulta y volumen real.
- Backups, archivado WAL, recuperación PITR y objetivos RPO/RTO.
- Observabilidad ampliada, métricas y procedimientos de recuperación.
- Políticas de retención de datos y archivos, y validación regulatoria cuando aplique.
- Evolución avanzada del esquema y migraciones de transición.

Estas decisiones requieren contexto de uso, infraestructura y requisitos reales antes de fijar detalles o implementarlas.

## 4. Reglas de delimitación

1. El alcance académico se determina por el flujo de reservas y por los requisitos explícitos de la actividad.
2. Cada tabla, estado, índice o componente incluido en la entrega debe respaldar una regla de negocio, una consulta o un requisito demostrable.
3. Las capacidades futuras no deben ser dependencias necesarias para ejecutar el MVP.
4. Los elementos pospuestos permanecen como opciones de evolución; no se consideran descartados.
5. Mencionar una tecnología o mecanismo en ADR-006 no significa que esté instalado, implementado, probado o aprobado para la entrega.
6. Si una capacidad futura se incorpora al alcance académico, se debe justificar y ajustar el plan antes de ampliar el modelo.
7. La implementación debe evitar acoplar el núcleo de reservas a pagos, notificaciones o proveedores externos.

## 5. Relación con ADR-006 y estado

ADR-006 conserva la visión amplia del modelo de datos de EventFlow y queda aceptado para el alcance académico definido en este documento. Esta aclaración determina qué parte del diseño se implementará primero y mantiene el resto como evolución posible del portafolio.

La aceptación no convierte las capacidades futuras en requisitos de la entrega ni declara que estén implementadas. Su diseño se revisará cuando exista una etapa concreta para incorporarlas.
