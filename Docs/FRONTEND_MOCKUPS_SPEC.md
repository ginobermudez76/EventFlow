# Especificación de vistas frontend para mockups — EventFlow

**Versión:** 1.0  
**Estado:** Propuesta de experiencia visual para la entrega académica  
**Relacionado con:** ADR-004, ADR-005, ADR-006 y [su aclaración de alcance](ADR-006_ACLARAMIENTO.md)

## 1. Propósito y límites

Este documento describe la interfaz que debe representarse en los mockups de EventFlow. No define componentes de código ni amplía el alcance de los ADR. Su objetivo es que un servicio de generación de imágenes pueda producir pantallas coherentes entre sí para un sistema web de reservas de eventos.

El recorrido académico es: **publicar evento → consultar evento → reservar cupo → cancelar o conservar la reserva → registrar asistencia**. La interfaz es una SPA en español; la API sigue siendo responsable de validar disponibilidad, permisos y aislamiento.

El set inicial de mockups académicos se diseñó antes de ampliar el alcance; por eso sus pantallas no representaban lista de espera, QR ni avisos. La implementación vigente sí incluye esos tres flujos y se describen en la sección 11 como extensión visual compatible. Pagos, checkout, reembolsos, métricas SaaS, gestión global de tenants y superadministración siguen fuera de alcance.

## 2. Usuarios y navegación

### Visitante

Puede explorar eventos públicos y consultar su detalle. Para reservar, inicia sesión o crea una cuenta.

### Participante

Puede explorar eventos, reservar un cupo, consultar sus reservas y cancelar una reserva propia.

### Administrador de organización

Puede consultar el resumen de su organización, crear y editar eventos, publicarlos, revisar las reservas de esos eventos y registrar asistencia.

### Operador

Puede revisar las reservas y registrar asistencia. No ve controles para crear, editar, publicar o cancelar eventos.

El menú cambia según la sesión y el rol. No mostrar opciones inhabilitadas: ocultar las acciones que el perfil no puede ejecutar.

## 3. Sistema visual

### Dirección de arte

- Apariencia clara, contemporánea, confiable y amable; producto SaaS de eventos, no panel financiero.
- Fondo general gris muy pálido, superficies blancas, bordes finos y sombras discretas.
- Jerarquía tipográfica marcada, espacios generosos y textos breves.
- Usar fotografías de eventos reales como recurso editorial en portada y detalle; las pantallas administrativas priorizan información y no fondos fotográficos.
- Iconos lineales sencillos y consistentes. No usar emojis como iconos de navegación.
- Evitar gradientes llamativos, gráficos decorativos, tablas densas, glassmorphism y elementos que parezcan datos funcionales inexistentes.

### Paleta propuesta

| Uso | Color | Aplicación |
|---|---|---|
| Primario | `#0F766E` | CTA principal, enlaces activos, selección |
| Primario oscuro | `#115E59` | Hover y foco de acciones principales |
| Tinta | `#172B3A` | Títulos, navegación y texto de alto énfasis |
| Texto secundario | `#52616B` | Descripciones, metadatos y ayuda |
| Fondo | `#F5F7F8` | Fondo de páginas |
| Superficie | `#FFFFFF` | Tarjetas, formularios, tablas y menús |
| Borde | `#DCE3E6` | Divisores, contornos y campos |
| Éxito | `#16805D` | Confirmada, publicada, asistencia registrada |
| Aviso | `#A85D00` | Borrador, evento próximo a cerrar |
| Error | `#B42318` | Cancelación, error y acción destructiva |
| Informativo | `#2563A6` | Mensajes de contexto y ayuda |

Usar texto además del color para comunicar estados. Mantener contraste accesible y no colocar texto pequeño sobre fotografías sin una capa de contraste.

### Tipografía y forma

- Tipografía sans serif legible, por ejemplo Inter; títulos de página de 28–32 px en escritorio y 24–28 px en móvil.
- Texto normal de 15–16 px; metadatos no menores de 13 px.
- Escala de espaciado basada en múltiplos de 4 u 8 px.
- Tarjetas con radio de 12 px; campos y botones con radio de 8 px; pastillas de estado completamente redondeadas.
- Botones con altura mínima de 44 px en móvil. Foco de teclado claramente visible.

## 4. Navegación y estructura persistente

### Sitio público y participante

Encabezado blanco de 72 px en escritorio. A la izquierda, logotipo tipográfico **EventFlow** acompañado por un símbolo simple de calendario o punto de encuentro. En el centro, enlace **Eventos**. A la derecha, **Mis reservas** cuando hay sesión, y el menú de cuenta con nombre/avatar. Para visitantes, botones **Iniciar sesión** y **Crear cuenta**; el último es el CTA primario.

En móvil, encabezado compacto con logo y botón de menú. El menú se abre como panel lateral desde la derecha con enlaces y acciones de cuenta; se cierra al elegir una ruta, tocar fuera o pulsar Escape.

### Panel de organización

En escritorio, navegación lateral fija de 248 px sobre fondo blanco, separada del contenido por un borde. Arriba aparece logo y selector de organización; en el centro, navegación **Resumen**, **Eventos**, **Reservas** y **Asistencia**; abajo, perfil y **Cerrar sesión**. No mostrar facturación, integraciones, analítica avanzada ni ajustes que no se implementen.

El selector de organización solo aparece si el usuario pertenece a más de una. Al cambiar de organización se actualiza el contexto visible y el contenido; nunca debe parecer que mezcla eventos de tenants distintos.

En tablet, la barra se puede contraer a iconos con etiquetas accesibles. En móvil, se convierte en drawer sobrepuesto; la página usa todo el ancho y conserva una barra superior con título, menú y perfil.

### Marco de páginas administrativas

Fondo `#F5F7F8`, área de contenido centrada con ancho máximo aproximado de 1440 px. Encabezado de página con título, descripción corta y una acción principal alineada a la derecha. Migas de pan solo a partir de vistas de detalle o formularios. Las tablas se colocan en tarjetas blancas con controles encima.

## 5. Inventario de vistas

### V-01 — Explorar eventos

**Ruta sugerida:** `/events`  
**Acceso:** público y participante.

**Composición:**

1. Encabezado público.
2. Hero compacto con título “Encuentra tu próximo evento”, una línea de apoyo y foto editorial de público en un evento tecnológico. No debe ocupar más de un tercio de la pantalla inicial.
3. Campo de búsqueda por nombre o tema, botón **Buscar** y filtros simples por fecha y modalidad, si estos datos existen en el MVP.
4. Encabezado de resultados con cantidad y control de orden “Próximos primero”.
5. Cuadrícula de tarjetas: tres columnas en escritorio, dos en tablet y una en móvil.

**Tarjeta de evento:** foto o imagen de portada, fecha en bloque destacado, título, organización, ciudad/modalidad cuando corresponda, breve descripción y botón/enlace **Ver evento**. Mostrar etiqueta **Inscripciones abiertas** solo si el backend indica disponibilidad; si no hay cupo, mostrar **Sin cupos** y no insinuar que se puede reservar.

**Acciones y comportamiento:**

- Buscar aplica al pulsar Enter o **Buscar**.
- Cambiar filtro actualiza resultados y mantiene los filtros visibles.
- Seleccionar tarjeta o **Ver evento** abre V-02.
- La navegación desde una reserva requerida y sin sesión conduce a V-03/V-04 y luego regresa al evento.

**Estados que deben mockearse:** carga con esqueletos; resultados; búsqueda sin coincidencias con botón **Limpiar filtros**; error de carga con **Reintentar**; catálogo vacío con mensaje “Aún no hay eventos publicados”.

### V-02 — Detalle del evento

**Ruta sugerida:** `/events/:slug`  
**Acceso:** público y participante.

**Composición:**

- Encabezado público.
- En escritorio, columna principal de 7–8/12 para portada, título, descripción y datos; columna lateral de reserva de 4–5/12 en una tarjeta blanca. En móvil, información en una columna y tarjeta/CTA de reserva fija en el borde inferior sin tapar el contenido.
- Imagen de portada horizontal 16:9 con radio amplio.
- Debajo, nombre de la organización y etiquetas discretas de modalidad/estado.
- Título principal, fecha y hora local, duración, ubicación o modalidad, y descripción en secciones con subtítulos.
- Tarjeta de reserva con “Inscripciones abiertas”, cupos restantes si el producto expone ese dato, fecha de cierre y botón **Reservar mi cupo**.

**Acciones y modales:**

- **Reservar mi cupo** abre modal de confirmación con nombre del evento, fecha, organización y texto “La reserva está sujeta a disponibilidad”. Botones **Confirmar reserva** (primario) y **Volver** (secundario).
- Si el usuario no inició sesión, el CTA dirige a iniciar sesión y devuelve al detalle.
- Éxito: mostrar modal de confirmación con icono de éxito, resumen corto y botones **Ver mis reservas** y **Volver al evento**.
- Capacidad agotada: CTA deshabilitado y explicación **Ya no quedan cupos**; no mostrar lista de espera.
- Error de concurrencia/cupo agotado al confirmar: mantener contexto y mostrar mensaje claro dentro del modal o como alerta, con acción **Entendido**.
- Evento cancelado/cerrado: etiqueta visible, aviso y CTA retirado.

**Responsive:** tarjeta de reserva pasa debajo de los detalles; en móvil el CTA puede quedar fijo en la parte inferior, respetando el área segura del dispositivo.

### V-03 — Iniciar sesión

**Ruta sugerida:** `/login`  
**Acceso:** visitante.

Fondo pálido con panel de formulario blanco de ancho aproximado 440 px centrado. Logo y enlace **Volver a eventos**. Título **Inicia sesión en EventFlow**.

Campos: correo electrónico, contraseña con opción mostrar/ocultar. CTA **Iniciar sesión** a ancho completo. Enlace **¿No tienes cuenta? Crear cuenta**. No incluir acceso social ni enlace de recuperación si esos flujos no se implementan.

Al enviar: botón con estado de progreso y etiqueta “Ingresando…”. Error de credenciales se muestra junto al formulario en un aviso claro sin borrar el correo. Tras éxito, volver a la página solicitada o ir a **Mis reservas**. En móvil, usar márgenes de 20 px y panel a ancho completo.

### V-04 — Crear cuenta

**Ruta sugerida:** `/register`  
**Acceso:** visitante.

Mismo estilo y disposición que V-03 para consistencia. Campos: nombre, apellido, correo, contraseña y confirmar contraseña. Texto breve explicando que la cuenta permite reservar eventos y consultar las reservas propias. Casilla de aceptación de términos solo si existe el documento correspondiente.

CTA **Crear cuenta**; enlace **¿Ya tienes cuenta? Iniciar sesión**. Validación junto a cada campo; error general visible sin perder los datos no sensibles. Tras alta, mostrar confirmación y continuar al evento de origen o al catálogo.

### V-05 — Mis reservas

**Ruta sugerida:** `/my/reservations`  
**Acceso:** participante.

Encabezado público autenticado, título **Mis reservas**, subtítulo “Consulta tus próximos eventos y tu historial”. Filtros de estado **Próximas**, **Canceladas** y **Todas**. Lista de tarjetas (no tabla en escritorio): fecha, evento, organización, modalidad/ubicación, estado y enlace **Ver evento**.

Para una reserva confirmada, botón **Cancelar reserva** como acción secundaria o dentro del menú `…`. Las canceladas mantienen su historial con estilo atenuado y distintivo; no mostrar botón cancelar.

**Cancelar:** abrir modal con título “¿Cancelar esta reserva?”, nombre del evento y aviso de que el cupo quedará disponible. Acciones **Sí, cancelar reserva** (destructivo) y **Conservar reserva**. Durante el envío, bloquear doble envío. Al éxito, cerrar modal y actualizar la tarjeta con estado **Cancelada**, confirmar con toast accesible. Ante error, conservar la reserva visible y explicar el problema.

Estado vacío: “Todavía no tienes reservas” y CTA **Explorar eventos**. En móvil, tarjetas en una columna; filtros como selector desplegable, acciones a ancho completo.

### V-06 — Resumen de organización

**Ruta sugerida:** `/organization`  
**Acceso:** administrador y operador, con contenido/acciones según rol.

Panel administrativo con navegación lateral. Encabezado **Resumen** y nombre de organización activa. Mostrar solo información operativa sencilla:

- Tres tarjetas: **Eventos publicados**, **Próximos eventos**, **Reservas activas**.
- Sección **Próximos eventos** en lista compacta con fecha, título, estado y enlace **Ver evento**.
- Atajos para administrador: **Crear evento** y **Ver reservas**.
- Operador ve próximos eventos y atajo **Registrar asistencia**, pero no botón de creación.

No usar gráficos ni métricas de ingresos. Si no hay datos, sustituir tarjetas por ceros y presentar una acción contextual **Crear primer evento** al administrador.

En móvil las métricas forman cuadrícula de dos columnas o lista compacta; contenido a una columna.

### V-07 — Eventos de la organización

**Ruta sugerida:** `/organization/events`  
**Acceso:** administrador; operador puede consultar sin controles de edición.

Encabezado **Eventos** con botón primario **Crear evento** solo para administrador. Debajo, búsqueda por título y filtros de estado **Todos**, **Borrador**, **Publicado**, **Cerrado**, **Cancelado**.

Escritorio: tabla con columnas **Evento**, **Fecha**, **Reservas / capacidad**, **Estado**, **Acciones**. Orden por fecha próxima. Móvil: tarjetas con título/fecha/estado y menú de acciones; no forzar tabla con scroll horizontal.

Menú `…` por evento, visible solo con permisos:

- **Ver detalle**.
- **Editar** si está en borrador o publicado y la regla lo permite.
- **Publicar** para borradores completos.
- **Cerrar inscripciones** para eventos publicados.
- **Cancelar evento** como acción destructiva.
- Enlace **Ver reservas**.

Publicar abre modal de confirmación con evento y fecha; cancelar evento abre modal de mayor énfasis explicando que las reservas existentes se conservan y se mostrará que el evento fue cancelado. Cerrar inscripciones abre confirmación breve. No ofrecer borrar físicamente.

Estados: carga con filas esqueletales; lista vacía con CTA **Crear evento**; ningún resultado de filtro con **Limpiar filtros**; error con **Reintentar**.

### V-08 — Crear o editar evento

**Rutas sugeridas:** `/organization/events/new`, `/organization/events/:id/edit`  
**Acceso:** administrador.

Formulario en panel blanco de ancho máximo 840 px, con encabezado, descripción y estado borrador/publicado al editar. Agrupar campos para no crear una página larga desordenada:

1. **Información del evento:** título, descripción, imagen de portada opcional (zona de carga/preview), modalidad y ubicación si aplica.
2. **Fecha y hora:** fecha/hora de inicio y fin, zona horaria mostrada como America/Guayaquil; no permitir fin previo al inicio.
3. **Reservas y capacidad:** apertura y cierre de reservas, número máximo de cupos. Mostrar ayuda “El sistema no aceptará reservas por encima de este límite”.
4. **Visibilidad:** público o no listado/privado solo si el alcance implementado lo soporta; seleccionar uno con explicación corta.

Acciones al pie: **Guardar borrador** (secundario), **Vista previa** (secundario, abre vista de previsualización) y **Publicar evento** (primario) para un evento nuevo. En edición publicada, CTA **Guardar cambios**. En escritorio pueden alinearse a la derecha; en móvil permanecer en barra inferior apilada con botón principal primero.

No incluir configuración de precios, reglas de pago, admisión por selección, inventario por modalidad híbrida ni cupones.

**Validación:** errores debajo del campo; resumen de errores al enviar si hay varios; conservar los demás valores. Al salir con cambios no guardados, abrir modal “Descartar cambios” con **Seguir editando** y **Descartar**.

**Publicar:** si los datos son válidos, modal con resumen y confirmación **Publicar evento**. Éxito abre V-09 o vuelve al listado con toast y estado publicado.

### V-09 — Detalle administrativo del evento

**Ruta sugerida:** `/organization/events/:id`  
**Acceso:** administrador y operador con permisos diferenciados.

Encabezado con miga **Eventos**, título del evento, etiqueta de estado y menú contextual de administrador. Botones principales **Ver página pública**, **Ver reservas** y, si el usuario administra, **Editar**. Mostrar ficha resumen con fecha, ventana de reservas y capacidad.

Sección **Ocupación** con número “42 de 120 reservas confirmadas” y barra de progreso sobria. No simular ventas ni estadísticas.

Sección **Reservas recientes** con lista breve de participante, fecha de reserva y estado; enlace **Ver todas**.

Si el evento está cancelado, aviso superior en color de error con fecha/motivo solo si existe ese dato. En móvil, botones en menú o columna, detalles apilados.

### V-10 — Reservas del evento

**Ruta sugerida:** `/organization/events/:id/reservations`  
**Acceso:** administrador y operador.

Encabezado con miga de pan, título **Reservas**, nombre del evento, estado y enlace **Volver al evento**. Resumen numérico: **Confirmadas**, **Canceladas**, **Capacidad**. No mostrar datos de otros eventos ni tenants.

Controles: búsqueda por nombre/correo del participante; filtro **Todas / Confirmadas / Canceladas**; orden por más reciente o nombre.

Escritorio: tabla **Participante**, **Correo**, **Fecha de reserva**, **Estado**, **Asistencia**. Móvil: tarjetas con nombre, evento, fecha y estado; datos secundarios bajo desplegable si hace falta.

El operador puede ir a **Registrar asistencia**. No mostrar acciones para borrar reservas. Cancelación se realiza por el participante en V-05; si se habilitara cancelación administrativa en el futuro, necesitaría decisión explícita.

Estados vacíos: no hay reservas; no hay coincidencias con filtros; error al cargar. En todos, mostrar texto y acción útil sin inventar datos.

### V-11 — Registrar asistencia

**Ruta sugerida:** `/organization/events/:id/attendance`  
**Acceso:** administrador y operador.

Encabezado con evento, fecha y resumen **Asistieron / Reservas confirmadas**. Campo de búsqueda/autocompletado por nombre o correo. Filtro **Todos / Pendientes / Presentes**.

Lista de participantes con nombre, correo parcialmente visible si no es necesario mostrarlo completo, estado de reserva y estado de asistencia. Para una reserva confirmada pendiente, botón **Registrar asistencia**. Para presente, insignia **Presente** y no repetir acción. Las reservas canceladas no pueden marcarse presentes.

Al pulsar **Registrar asistencia**, abrir modal de confirmación compacto: nombre del participante, evento y botones **Confirmar asistencia** y **Volver**. Al éxito, actualizar la fila a **Presente** y mostrar toast. Evitar doble envío. Error de duplicado se refleja como “La asistencia ya estaba registrada” y se actualiza la fila.

No incluir escáner QR en la entrega académica. En móvil, filas como tarjetas y botón con ancho suficiente para toque.

## 6. Componentes y patrones compartidos

- **Botón primario:** solo una acción principal por sección; verde azulado con texto blanco.
- **Secundario:** fondo blanco, borde gris y texto tinta.
- **Destructivo:** rojo, solo en confirmaciones o cancelación; nunca usar rojo para acciones comunes.
- **Estado:** etiqueta textual y color consistente: borrador (ámbar suave), publicado/confirmado (verde suave), cerrado (gris), cancelado (rojo suave), presente (verde).
- **Toast:** confirmación breve en esquina inferior derecha en escritorio y parte inferior en móvil; no usarlo para errores que requieran explicación prolongada.
- **Modal:** fondo atenuado, diálogo centrado en escritorio y hoja/panel casi completo en móvil; cerrar con Escape, botón de cerrar o cancelar. El click fuera no debe confirmar una acción.
- **Menú contextual:** botón `…` con etiqueta accesible; cerrar con Escape y al elegir opción.
- **Skeleton/loading:** conservar el layout y usar placeholders, no pantalla en blanco.
- **Errores:** lenguaje claro, acción de recuperación cercana y no revelar códigos internos.
- **Sin permisos:** no renderizar acción; si una URL directa no está autorizada, pantalla de acceso denegado con enlace a un lugar permitido.

## 7. Responsive y accesibilidad

Diseñar primero para escritorio administrativo de 1440 × 1000 px y móvil de 390 × 844 px; incluir tablet de 768 px como transición. La interfaz debe seguir funcionando desde 320 px de ancho.

- A 1024 px o menos, reducir la navegación lateral; en móvil usar drawer.
- Reducir cuadrículas 3→2→1 columnas según espacio.
- Convertir tablas administrativas a tarjetas en móvil; preservar filtros y acciones esenciales.
- Formularios a una columna en móvil; no exigir scroll horizontal.
- CTA principal táctil de al menos 44 × 44 px; respetar safe areas.
- Mantener estados de foco, etiquetas de campos y orden lógico de teclado.
- El contenido no depende solo del color o de hover.
- Los modales tienen foco inicial y devuelven el foco al control que los abrió.
- Mantener contraste de texto AA y admitir zoom del navegador al 200%.

## 8. Datos de muestra consistentes para los mockups

Usar el mismo evento y organización entre vistas para que las imágenes parezcan pantallas de una sola aplicación:

- Organización: **Comunidad Tech Ecuador**.
- Evento: **Encuentro de Innovación Digital**.
- Fecha: **18 de junio de 2027**, 09:00–17:00.
- Zona horaria: **America/Guayaquil**.
- Modalidad: **Presencial**.
- Ubicación: **Centro de Convenciones, Quito**.
- Capacidad: **120**; reservas activas: **42**; cupos libres: **78**.
- Estado del evento: **Publicado / inscripciones abiertas**.
- Participante de ejemplo: **Valeria Gómez**.
- Reserva: **Confirmada**; asistencia pendiente o **Presente** según la pantalla.

Las fechas son datos de ejemplo para el mockup y pueden ajustarse antes de la entrega. Mantener moneda y pagos fuera de las pantallas académicas.

## 9. Paquete recomendado de imágenes

Para un primer set de mockups, generar estas pantallas en orden:

1. V-01 explorar eventos, escritorio.
2. V-02 detalle de evento, escritorio y variante móvil.
3. V-03 iniciar sesión y V-04 crear cuenta como un par consistente.
4. V-05 mis reservas, escritorio y móvil con modal de cancelación.
5. V-06 resumen de organización, escritorio.
6. V-07 eventos de organización, escritorio y móvil.
7. V-08 formulario de evento, escritorio y móvil.
8. V-10 reservas del evento, escritorio.
9. V-11 registrar asistencia, móvil y escritorio.

V-09 puede derivarse del sistema visual de V-07 y V-10.

## 10. Instrucción base para el generador de mockups

> Diseña una pantalla de la SPA EventFlow, plataforma en español para reservas de eventos de organizaciones. Sigue la especificación visual de `Docs/FRONTEND_MOCKUPS_SPEC.md`: estilo SaaS limpio, fondo gris muy claro, superficies blancas, tinta azul petróleo, acento verde azulado `#0F766E`, bordes sutiles, tipografía sans serif e iconos lineales. Mantén consistencia con el encabezado público o el panel administrativo según la vista. Usa datos de ejemplo de Comunidad Tech Ecuador y Encuentro de Innovación Digital. Diseña para el tamaño indicado, conserva jerarquía, estados y acciones descritos para la vista específica. No inventes pagos, métricas financieras, datos ni botones que no aparezcan en la especificación. El resultado debe parecer un mockup de producto real, con texto legible en español y controles alineados.

Para cada generación, añadir al prompt: **ID y nombre de vista**, **rol**, **viewport**, **estado exacto** (normal, modal, vacío, error) y cualquier cambio de contenido requerido. Generar una vista por imagen; no combinar varias pantallas en un collage salvo que se solicite una comparación.

## 11. Extensión implementada: espera, QR, avisos y miembros

Estas vistas amplían el set inicial y forman parte del alcance académico actualizado en ADR-006:

### V-12 Detalle de evento lleno con lista habilitada

Mostrar el estado **Lista de espera abierta**, explicar que la promoción es manual y presentar **Unirme a la lista de espera**. Confirmación por modal; después, indicar el número de posición FIFO y que llegará un aviso al cambiar el estado. Si la espera está desactivada, conservar el estado sin cupos y ocultar la acción.

### V-13 Mis reservas con una reserva en espera y una confirmada

La reserva en espera muestra posición, estado y acción para cancelar. La reserva confirmada ofrece **Mostrar QR**; el panel resultante muestra el código, su vencimiento y que es de un solo uso. No mostrar QR para reservas canceladas o en espera.

### V-14 Check-in del panel con lectura QR

En la vista de asistencia incluir **Abrir cámara**, un marco de escaneo y el campo alternativo **Pegar contenido del QR**. Un QR válido muestra participante/evento y confirma el check-in; los tokens vencidos, revocados, usados o de otro evento presentan un error recuperable. En móvil usar primero cámara trasera y mantener controles cómodos al tacto.

### V-15 Avisos del participante

Añadir control **Avisos** al encabezado autenticado con contador de no leídos. El menú se despliega bajo el control en escritorio y se integra al menú móvil; cada elemento muestra título, mensaje y estado leído/no leído.

### V-16 Miembros de organización

Vista restringida a propietario/administrador con listado adaptable, correo, rol y estado. Formulario superior para añadir una cuenta ya registrada; acciones para cambiar rol, suspender o reactivar. En móvil, cada miembro pasa a tarjeta y las acciones permanecen visibles sin scroll horizontal.
