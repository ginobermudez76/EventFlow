# ADR-006 — Delimitación de alcance académico y producto final

**Proyecto:** EventFlow  
**Documento relacionado:** ADR-006 — Modelo de datos y persistencia PostgreSQL  
**Estado:** Propuesta de delimitación de alcance

## 1. Objetivo

Separar las decisiones del ADR-006 según su necesidad para la presentación y entrega académica actual, diferenciándolas de las capacidades previstas para el producto funcional completo.

Esta separación busca controlar el crecimiento del alcance (feature creep), reducir complejidad innecesaria y permitir que el trabajo académico se concentre en demostrar correctamente el dominio y el modelo de datos.

Esta delimitación no elimina decisiones aprobadas ni modifica automáticamente su estado.

## 2. Alcance académico

La entrega académica se concentrará en el modelo de datos necesario para representar y demostrar las funcionalidades principales del MVP de EventFlow.

### 2.1. Persistencia e identidad

- PostgreSQL como fuente de verdad.
- UUIDv4 como identificador.
- Usuarios globales.
- Organizaciones (tenants).
- Membresías entre usuarios y organizaciones.
- Roles y permisos básicos.
- Separación de permisos de API y visibilidad del menú.
- Aislamiento de datos mediante `tenant_id` y autorización en el backend.

### 2.2. Gestión de eventos

- Eventos.
- Modalidades presencial, virtual e híbrida.
- Visibilidad de eventos.
- Tipos de admisión.
- Ubicaciones y acceso virtual cuando correspondan.
- Capacidades por modalidad.
- Fechas, horarios y zonas horarias.

### 2.3. Inscripciones

- Inscripciones.
- Estados de inscripción.
- Prevención de duplicados vigentes.
- Restricciones de capacidad.
- Lista de espera.
- Promoción manual de suplentes.
- Selección de participantes, cuando aplique al alcance funcional del MVP.

### 2.4. Asistencia

- Sesiones de asistencia.
- Registros de asistencia.
- Estados de asistencia.
- Prevención de registros duplicados.

El mecanismo QR avanzado podrá desarrollarse posteriormente si no es requisito de la entrega.

### 2.5. Integridad y trazabilidad

- Claves primarias y foráneas.
- Restricciones `NOT NULL`, `CHECK` y `UNIQUE`.
- Índices esenciales.
- Transacciones PostgreSQL.
- Validación de concurrencia en operaciones críticas.
- Registro básico de auditoría.
- Migraciones Laravel versionadas y administradas mediante Git.

### 2.6. Tipos de datos

- UUID nativo.
- TIMESTAMPTZ.
- NUMERIC para importes.
- Códigos ISO 4217 para monedas cuando correspondan.
- JSONB solo para información flexible que no requiera relaciones convencionales.

## 3. Alcance del producto funcional posterior

Se mantienen previstas, pero no serán requisitos obligatorios de la presentación académica actual:

- Simulador de pagos.
- Gestión de pagos manuales.
- Integración futura con proveedores de pagos.
- Intentos de pago y conciliación.
- Reembolsos.
- Gestión avanzada de comprobantes y archivos.
- Notificaciones multicanal.
- Códigos QR seguros y validación avanzada.
- Reservas temporales de capacidad.
- Configuración de tenants y plataforma.
- Cuotas y métricas de uso por organización.
- Solicitudes de eliminación de cuentas y anonimización controlada.
- Procesamiento asíncrono mediante Transactional Outbox.
- Reconciliación de archivos y operaciones externas.

Su implementación se evaluará según las necesidades reales del producto, sin comprometer anticipadamente el MVP académico.

## 4. Endurecimiento técnico y regulatorio pendiente

Se mantienen pendientes, sin descartarse:

- Implementación y pruebas de PostgreSQL RLS.
- Políticas RLS por tabla.
- Estrategias avanzadas de concurrencia y aislamiento.
- Definición detallada de índices.
- Backups, archivado WAL y recuperación PITR.
- Definición de RPO y RTO.
- Procedimientos avanzados de evolución del esquema.
- Observabilidad y métricas operativas.
- Políticas de retención documental según normativa ecuatoriana.
- Validación de obligaciones sectoriales aplicables a pagos.
- Políticas de conservación y eliminación de archivos.
- Retención de claves de idempotencia.
- Pruebas avanzadas de recuperación y reconciliación.

## 5. Reglas para controlar el alcance

1. La presentación académica no deberá incorporar infraestructura que no sea necesaria para demostrar los requisitos principales.
2. Las funcionalidades futuras no deberán introducir dependencias obligatorias en el MVP.
3. Las decisiones aprobadas para el producto se conservarán documentadas.
4. Los temas pendientes no se considerarán aprobados por el simple hecho de aparecer en este documento.
5. Cualquier incorporación al alcance académico deberá justificarse por un requisito de la tarea o una necesidad esencial del dominio.
6. Se priorizará un modelo de datos coherente, normalizado y defendible frente a un modelo excesivamente amplio.
7. La arquitectura deberá permitir incorporar las funcionalidades futuras sin obligar a rediseñar completamente el núcleo del sistema.

## 6. Estado

Esta delimitación clasifica el contenido del ADR-006 en tres niveles: alcance académico, producto funcional posterior y endurecimiento técnico o regulatorio pendiente.

No reemplaza las decisiones individuales del ADR-006 ni constituye una aprobación integral de dicho ADR.