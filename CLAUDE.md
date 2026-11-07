# CLAUDE.md — RetoArjuna (arjuna.mx)

Contexto persistente del proyecto para Claude Code. Basado en el estado real del código
(verificado directamente en el repo) y en el historial de trabajo de Claude Code, cruzado
contra el `checklist.txt` del repo y el vault de Obsidian (`Organizador.md`, `Reto Arjuna.md`).
Actualizado el 2026-11-03. La auditoría integral base es del 2026-08-18 y desde entonces este
archivo funciona también como bitácora de coordinación entre Claude Code y Codex. La versión
anterior (generada solo desde Cowork/Obsidian) estaba desactualizada en varios puntos clave;
ver "Correcciones" abajo.

## Qué es esto
Plataforma web del ecosistema Arjuna (Academia/Reto Arjuna): cursos, tienda, membresías, foro y
panel de administración. Prioridad #1 entre los proyectos activos.

- Stack: PHP plano + mysqli (sin framework, sin build step), MySQL/MariaDB, HTML/CSS/JS.
  Bootstrap 5.3.5 por CDN en todo el sitio (incluido el foro, migrado en agosto 2026).
- Pagos: Stripe (tarjeta vía Payment Element/Checkout Sessions) + transferencia bancaria manual.
- Repo: github.com/e-kala/RetoArjuna — ramas `master` y `desarrollo` (confirmado via `git remote`).
- Dominios relacionados (según vault de Obsidian, no verificado desde el código): retoarjuna.org,
  sostener.retoarjuna.org — el foro NO vive en un dominio aparte, es nativo dentro de este mismo
  repo (ver corrección de Foro abajo).
- Credenciales de acceso: no están versionadas. El FTP local vive en `.env` (gitignored) y cada
  entorno tiene su propio `plataforma/backend/config.local.php` — plantilla documentada en
  `plataforma/backend/config.example.php`. Nunca las escribas en código ni en commits.

## Estructura principal (reorganizada 2026-08-18)
Todo lo que la app necesita vive ahora dentro de `plataforma/` — `foro/`, `assets/`,
`digital-creative/` y `vendor/` eran hermanos sueltos en la raíz y se movieron adentro para
que la estructura sea más limpia (sin cambiar el DocumentRoot ni fusionar los dos `index.php`).

- `index.php`, `reto-arjuna.html`, `asesoria.html`, `entrenamiento.html` — landing pages, se
  quedan en la raíz a propósito (son estáticas/de marketing, separadas de la app).
- `plataforma/` — la app completa:
  - `backend/`, `panel/`, `db/`, `content/` — lógica, paneles admin/usuario, esquema, vistas.
  - `foro/` — foro nativo en PHP (no Flarum, ver corrección abajo).
  - `assets/` — `platform.css`, sistema de diseño compartido por toda la plataforma.
  - `digital-creative/` — imágenes/CSS/JS del template de marketing.
  - `vendor/` — NO es Composer (no hay `composer.json` en el proyecto): assets de PHPMailer sin
    usar (el mailer real usa `mail()` nativo) + JS/CSS del formulario de contacto de las
    landing pages.
- `plataforma/index.php` es el router frontal de la app mediante `?action=...`; los catálogos
  públicos viven en `plataforma/content/{cursos,eventos,tienda}_catalogo.php` y los detalles en
  `curso_detalle.php`, `evento_detalle.php` y `producto_detalle.php`.
- `.gitignore` excluye `/plataforma/vendor/`, `plataforma/backend/config.local.php` y `logs/*.log`.
- `logs/` se queda deliberadamente FUERA de `plataforma/` (por seguridad, mejor no anidarlo bajo
  algo servido más profundo).

## Correcciones a lo que decía la versión anterior de este archivo
- **Foro: NO se está migrando a Flarum.** Flarum se evaluó, se instaló, y se **eliminó por
  completo** en una sesión anterior (2026-08-02) — el usuario pidió explícitamente un foro
  propio para que el login nunca dependa de un sistema externo. Desde entonces el foro nativo
  (`plataforma/foro/`) se construyó y se amplió mucho: categorías con 3 niveles de
  subcategorías, edición de temas/respuestas con historial visible, editor de texto enriquecido
  (Quill) con saneamiento HTML propio, paginación, panel de moderación (admin) y de actividad
  (usuario), y migración completa a componentes de Bootstrap. No hay ninguna cuenta de Flarum ni
  SSO externo — la autenticación es 100% nativa (`usuarios_perfil`, `password_hash`/Google OAuth).
- **Tienda**: el flujo de compra digital/física, ocultar precio cuando ya se compró ("Ya lo
  tienes"/`$adquirido`), y poder eliminar filas en "mis compras" y en admin "pagos" — todo esto
  **ya está implementado**, no es pendiente.
- **Membresía**: Stripe para membresía **ya está integrado** (`membresia_iniciar.php`,
  `membresia_portal.php`, suscripciones recurrentes vía Checkout Session). La configuración
  remota se auditó el 2026-09-29: producción usa llave principal LIVE y pruebas usa TEST.
- **Panel admin**: el botón de "Productos" en la barra lateral, el formulario de enlace de
  descarga en "editar producto", y el navbar configurable desde admin — todo esto **ya está
  implementado**.
- **Cupones**: la funcionalidad completa de cupones (panel, lógica de checkout, tabla en la BD)
  se **eliminó** a petición del usuario (2026-08-16) — si algo del vault todavía la menciona,
  ya no existe.

## Pendientes reales (verificado contra el código, no solo el vault)

### Despliegue / entornos
- El despliegue manual por FTP se hace con `scripts/deploy_ftp.sh`; la única variable que
  selecciona destino es `DEPLOY_ENTORNO=pruebas|produccion` en `.env`. Las raíces remotas son
  `/pruebas.arjuna.mx` y `/public_html`, respectivamente. Ver `DESPLIEGUE.md`.
- Instrucción permanente del usuario (2026-09-30): al terminar cambios de código o interfaz,
  desplegarlos siempre en ambos destinos, primero `pruebas.arjuna.mx` y después producción, y
  verificar por HTTPS los dos. No dejar una implementación únicamente en local salvo que el
  usuario lo pida expresamente.
- El script nunca sube `config.local.php`: pruebas debe conservar `DB_NAME=retoarju_pruebas`
  y producción usa `retoarju_platform`. Tampoco sincroniza uploads, logs, Matomo ni credenciales.
- `pruebas.arjuna.mx` quedó sincronizado y verificado el 2026-09-29 con el rediseño `v=3.0`.
  Su `config.local.php` remoto se corrigió para usar `retoarju_pruebas` y destinatario de correo
  forzado. Por decisión del usuario, pruebas conserva exactamente los mismos dos juegos de Stripe
  que producción (LIVE en las constantes principales y TEST en las constantes `_PRUEBA`), porque
  la plataforma ya permite alternar el modo por cuenta; no sustituir las principales LIVE por TEST.
- El 2026-09-30 se corrigió la contaminación de datos causada por esa configuración: se migraron
  de `retoarju_platform` a `retoarju_pruebas` únicamente los registros nuevos de prueba (cursos
  originales 9–12 y eventos originales 26–56), junto con 2 lecciones, 37 temas ocultos y 35
  configuraciones de regalo. Se conservaron los registros antiguos y no había pagos,
  inscripciones ni progreso asociados. La categoría libre `general` se copió a pruebas, pero se
  conservó en producción porque también la usan temas legítimos. Las 35 imágenes relacionadas ya
  existían solo bajo el subdominio de pruebas. Respaldo selectivo de recuperación de esta operación:
  `/tmp/retoarjuna-db-backups/migracion-pruebas-20260929/` (temporal, fuera del repositorio).
- Verificar desde el Dashboard de Stripe que el webhook LIVE de producción esté entregando
  eventos correctamente. El secreto está definido en el servidor, pero esta auditoría no
  valida el estado del endpoint externo ni su historial de entregas.

### Membresía
- Confirmar compatibilidad de Stripe Checkout con Edge (no probado).
- Contenido/copy de la membresía (encuentro semanal en vivo, grabaciones, acceso temprano) —
  esto es redacción/marketing, no código.
- Acceso a grabaciones de eventos por membresía ya se corrigió (2026-08-17): ya no da acceso
  silencioso a cualquier evento por ser miembro, exige inscripción real (botón "Accesar gratis
  con mi membresía" para eventos incluidos, "Comprar acceso" para el resto).

### Eventos
- Seguir ampliando la página de detalle de evento con más información (alcance exacto sin
  definir — confirmar con el usuario qué falta).

### Landing / navegación
- Integración más completa: landing anterior + próximos eventos + evento "sostener" + webinars
  (gratis y de paga) + calendario + sedes (GDL, Puebla, Aguascalientes, etc.) — no verificado
  si algo de esto ya se hizo, tratar como pendiente hasta confirmar.
- Subir los cursos ya pregrabados y localizar/subir los videos de YouTube del reto — tarea de
  contenido, no de código.

### App Sánscrito (repo aparte, no verificado desde aquí)
- Que aparezca solo en español.
- Adaptación para Edge.

## Convenciones de trabajo
- Regla de coordinación permanente (2026-10-26): Claude Code y Codex deben leer este archivo
  **completo al comenzar cada instrucción relacionada con RetoArjuna**, antes de inspeccionar o
  modificar código. Al terminar, actualizarlo cuando haya una decisión, implementación,
  despliegue, validación, incidencia o pendiente que el otro agente necesite conocer. Antes de
  editar, revisar el estado actual del worktree para no pisar trabajo paralelo del otro agente.
- Antes de tocar pagos, confirmar el ambiente y el modo de Stripe activo. Cada entorno conserva su
  propio `config.local.php`; producción y pruebas remotas comparten deliberadamente ambos juegos
  de Stripe, pero la base de pruebas siempre debe seguir siendo `retoarju_pruebas` y el correo debe
  permanecer forzado. No intercambiar las constantes LIVE con las `_PRUEBA`.
- No commitear credenciales, `config.local.php` ni archivos bajo `logs/`.
- Un solo archivo de SQL para producción: `plataforma/db/exportar_produccion.sql` — se
  regenera cada vez que cambia el esquema, nunca se sube un `schema_*.sql` suelto.
- Este proyecto es prioridad activa — cuando haya ambigüedad entre proyectos, arjuna.mx va primero.
- Prioridad actual del usuario: una versión de producción básica-pero-estable antes que
  features nuevas — lo riesgoso se prueba primero en `pruebas.arjuna.mx`.
- Las tarjetas de los catálogos de cursos, eventos y tienda son clicables completas mediante
  `.pf-card-clicable` + `data-href`. El listener delegado compartido vive en
  `plataforma/content/scripts.php`; ignora clicks en enlaces y botones internos.
- Desde 2026-09-30 los catálogos de cursos/eventos no muestran precios: un Visitante ve
  “Saber más…” y, si existe, la etiqueta pública Promoción/Preventa; quien ya tiene acceso va
  directo a `&ver=1` y ve Comenzar/Seguir. Las grabaciones pasadas permanecen descubribles para
  quien aún no tiene acceso. `resolver_oferta()` expone `oferta_modalidad` para distinguir ambas.
- El guardado AJAX del admin emite `pf:guardado-manual` al responder con éxito; `_autosave.js`
  limpia entonces el estado sucio para evitar el aviso incorrecto de posible pérdida al salir.
- El `index.php` raíz ya no usa la sección “Explora el ecosistema”. Su primer vistazo funciona
  como orientación: promesa principal, recorrido Reconoce/Elige/Avanza y tres rutas según la
  necesidad actual (Reto, cursos o Camino Arjuna). Los accesos secundarios a eventos, foro y
  tienda siguen disponibles debajo de esas rutas.
- Las vistas previas al compartir por WhatsApp/redes se generan en `plataforma/backend/seo.php`.
  `content/head.php` obtiene dinámicamente título, resumen e imagen de cursos, eventos, productos,
  noticias y landings; el index raíz declara su propia ficha. Mantener siempre URLs absolutas y
  una imagen pública de respaldo porque los crawlers sociales no ejecutan JavaScript.
- `backend/og_imagen.php` genera para cada curso/evento/producto/noticia una miniatura social
  cacheada JPEG 1200×630 (~100–200 KB). `seo.php` apunta `og:image` a ese endpoint y declara tipo y
  dimensiones; no volver a enlazar portadas PNG grandes directamente porque WhatsApp puede omitirlas.
- Los eventos tienen un cuerpo editorial independiente en `eventos.contenido` (MEDIUMTEXT), además
  de `descripcion`. `contenido_form.php?tipo=evento` lo edita con una segunda instancia de
  `PfEditor` y lo incluye en el mismo autoguardado; `evento_detalle.php` lo presenta en la pestaña
  “Contenido” solo cuando no está vacío. La columna existe tanto en pruebas como en producción.
- Rutas de aprendizaje (2026-10-01): tablas `rutas_aprendizaje`, `ruta_aprendizaje_items`,
  `usuario_rutas` y `contenido_sugerencias`; gestor en admin `rutas.php`/`ruta_form.php`; página
  pública `?action=ruta&slug=...`; contexto anterior/siguiente en curso/evento; asociación y
  siguiente sugerido desde `contenido_form.php`; el dashboard abre por “Empieza aquí”. Las rutas
  orientan y calculan progreso real, pero no conceden acceso ni funcionan como paquete de pago.
- Verificación de correo (2026-10-01): las cuentas nativas nuevas entran inmediatamente pero quedan
  con `email_verificado_at=NULL`, reciben un token de 24 h y ven un aviso global con reenvío limitado
  a uno cada 2 minutos. Google marca el correo como verificado. Las cuentas históricas se migraron
  como verificadas. Cursos, eventos y tienda tienen búsqueda cliente por título/descripción.
- El checkout muestra arriba una flecha discreta que regresa directamente al detalle del curso,
  evento o producto (conserva el cupón si existe). Su enlace “Ver todos los beneficios de la
  membresía” abre `?action=landing&slug=membresia-camino-arjuna`; `content/landing.php` sirve para
  ese slug el fragmento versionado `landing-membresia-camino-arjuna.html`, sin depender de un
  registro previo en `landing_pages`.
- El sistema visual compartido está en `plataforma/assets/css/platform.css` (versión de caché
  actual `v=3.25`): variables de color, tipografía, navbar, tarjetas, botones, formularios, tablas,
  foro y paneles. El admin usa un espacio de trabajo responsivo definido por
  `.ra-admin-shell`/`.ra-admin-workspace`: barra lateral en escritorio y barra horizontal
  desplazable en móvil. Antes de agregar CSS inline, revisar si el componente debe resolverse ahí.
- Formato de texto en landings dinámicas (2026-10-26): `pf_editor.js` conserva y restaura el rango
  de edición antes de que los selectores de encabezado/tamaño tomen el foco; esto elimina el fallo
  intermitente donde Título 2/Título 3 o el tamaño no se aplicaban. Cambiar un tamaño reemplaza el
  `font-size` previo en vez de dejar spans internos que ganen en la cascada; con solo el cursor,
  el tamaño se aplica al bloque textual actual. Validado en Chromium con selección real: P→H2,
  18→32 px sin estilo residual y párrafo con cursor→24 px. Desde 2026-10-31 las dos instancias
  del editor de landings (principal y secundaria) activan además `familiasFuente`: el selector
  ofrece Fuente del diseño, Moderna, Arial, Verdana, Trebuchet, Georgia, Garamond, Palatino, Times,
  Monoespaciada e Impacto. Aplica `font-family` inline a una selección o al bloque del cursor,
  retira una familia anterior sin borrar tamaño/color/negrita y no duplica las asas de arrastre.
  Los demás editores no muestran esta opción. Validado en Chromium cambiando Georgia→Courier→
  Fuente del diseño, conservando una sola asa y el estilo al pasar por el render público. La
  landing carga el editor como `pf_editor.js?v=27`; desplegado primero en pruebas y producción.
- Eliminación explícita de secciones en landings (2026-10-31): al seleccionar una sección del
  editor principal, sus controles muestran `Eliminar sección` junto a `Subir` y `Bajar`. Solicita
  confirmación, elimina el bloque completo, limpia la selección y dispara el evento `input` para
  que el autoguardado persista el cambio; no depende de Suprimir ni Backspace. Validado con lint
  PHP y desplegado primero en pruebas y después en producción con verificación de hash FTP y del
  guard HTTPS de la ruta administrativa.
- Metadatos de landings (2026-10-29): `landing_pages.titulo` es el título público; el nuevo
  `titulo_interno` identifica la versión solo en admin y `seo_titulo` controla el título para
  WhatsApp, redes y buscadores (con respaldo en el público). La imagen elegida en
  “WhatsApp y buscadores” ya no se enlaza cruda: `og_imagen.php?tipo=landing` la convierte y
  cachea como JPEG 1200×630, con URL versionada, para evitar que WhatsApp la rechace y caiga al
  banner principal. `landing_asegurar_esquema()` comprueba cada columna individualmente; no volver
  a usar `contenido_secundario` como único indicador porque impediría futuras ampliaciones. Los
  seis archivos de la función se desplegaron primero en pruebas y después en producción, con
  verificación de hash por FTP. Las migraciones se activaron desde una landing pública en ambos
  entornos; producción confirmó para una landing configurada un JPEG real de 1200×630 y 143426
  bytes. `nmv-landing-2.4.2` sigue mostrando el banner general hasta que se le asigne una imagen
  en su propia sección “WhatsApp y buscadores”; el respaldo general es deliberado cuando ese dato
  está vacío.
- En tablas del admin con scroll horizontal, `_footer.php` detecta las que terminan en la cabecera
  “Acciones” y marca su contenedor con `.pf-tabla-acciones-fijas`; `platform.css` mantiene esa
  última columna fija a la derecha. Las tablas sin columna de acciones no se alteran.
- Cuando Stripe está en modo prueba, `navbar.php` imprime la franja de advertencia después del
  `<nav>` y esta permanece en el flujo normal (`.pf-stripe-test-banner`), para que quede bajo la
  navbar sin cubrirla. El checkout la imprime arriba porque no incluye la navegación compartida.
- La app Android de Academia Arjuna vive fuera de este repo en
  `~/AndroidStudioProjects/AcademiaArjuna` (`mx.arjuna.miapp`, URL `https://arjuna.mx/`). La página
  promocional pública es `?action=app` y el navbar compartido muestra su CTA. La descarga solo se
  activa al existir `plataforma/downloads/academia-arjuna.apk`; nunca publicar ahí el APK debug:
  debe ser una compilación release firmada con un keystore externo al proyecto Android. La versión
  oficial 1.0 se publicó el 2026-10-25; su SHA-256 es
  `4b7464ef02b268398385cbca1aff6592a0fa681a8c49b17badf62fbd0aa446d2` y la copia maestra vive en
  `~/AndroidReleases/AcademiaArjuna/academia-arjuna-v1.0.apk`.
- Push Android (2026-10-26): Firebase project `academia-arjuna`; la app 1.1 añade
  `AcademiaArjunaApp/<versión>` al User-Agent, se suscribe al tema `general` y registra el token FCM
  del usuario autenticado en `push_dispositivos` mediante `backend/push_token_registrar.php`.
  `backend/push.php` usa FCM HTTP v1: avisos individuales van a los dispositivos del usuario y las
  difusiones del admin/contenido nuevo al tema general. La cuenta de servicio debe vivir fuera del
  DocumentRoot en `firebase-private/academia-arjuna-service-account.json`; nunca versionarla.
  El APK 1.1 oficial (versionCode 2) tiene SHA-256
  `82b74106f625d73f7b9d3c0d7bf19c1f5f29a6e9831395fd12b6cee502d5e199` y su copia maestra es
  `~/AndroidReleases/AcademiaArjuna/academia-arjuna-v1.1.apk`.
- Google en Android (app 1.2, versionCode 3): Google Identity Services no se carga dentro de la
  WebView. `ingreso.php`/`registro.php` abren el flujo en el navegador del sistema y regresan por
  `academiaarjuna://auth`. `backend/app_handoff_generar.php` entrega un token aleatorio cuyo hash
  se guarda en `app_session_handoffs`; `backend/app_handoff_consumir.php` permite canjearlo una
  sola vez durante cinco minutos. El APK 1.2 oficial tiene SHA-256
  `ac768b2752a8356602719797b34ca6d63efe654f29257318f31cc57f854c5236` y su copia maestra es
  `~/AndroidReleases/AcademiaArjuna/academia-arjuna-v1.2.apk`. Desde 2026-10-26 los CTAs Google de
  ingreso/registro en la APK ya no abren esos formularios completos: apuntan a
  `plataforma/google_app.php?google_app=1`, página independiente sin navbar/footer ni campos de
  correo/contraseña, con únicamente el botón oficial de Google. Conserva `volver`/`cupon`, publica
  el mismo callback a `google_auth.php` y termina con el handoff de un solo uso; no requiere APK
  nueva. Desplegado y verificado por HTTPS en pruebas/producción: CTA correcto, HTTP 200, botón GIS,
  ausencia de formulario nativo y redirección segura al login normal si falta `google_app=1`.
- Vista Android: `es_app_android()` en `backend/auth.php` es la detección única. Todos los
  layouts compartidos agregan `pf-app-shell` al `<body>` y cargan `platform.css?v=3.17`. Dentro de
  la app no se imprime ninguna navbar superior. `navbar.php` deja únicamente un dock inferior de
  cinco destinos (Inicio, Cursos, Eventos, Tienda y Menú), pensado para el pulgar y sin amontonar
  enlaces. “Menú” recarga la misma ruta con `?app_menu=nav` y PHP devuelve una hoja inferior ya
  abierta: Cuenta agrupa Mi espacio, Notificaciones y Administrar (según rol), y Explorar presenta
  los enlaces configurables en una cuadrícula de dos columnas; invitados ven Iniciar sesión y
  Crear cuenta. Para admins, “Mi espacio” apunta siempre a `panel/dashboard.php` y “Administrar”
  exclusivamente a `panel/index.php`; no volver a derivar ambos desde el rol, porque después del
  login admin ya está en `index.php` y el primer botón aparentaría no responder. Corregido,
  renderizado con sesión admin y desplegado en pruebas/producción el 2026-10-26. Cerrar conserva la
  ruta original y elimina `app_menu`. Esta decisión reemplaza
  definitivamente los intentos de dropdown superior con JS, `<details>` y `:target`, que funcionaban
  en Chromium pero no en el WebView instalado. La web normal conserva su navbar sin cambios. Las
  reglas críticas de la hoja también viven inline en `navbar.php` por la caché agresiva del hosting.
  Validado localmente y por HTTPS en pruebas/producción con clic real: cero `.pf-nav`, cinco tabs,
  recarga a `?app_menu=nav`, hoja visible y captura móvil correcta. Desplegado en ambos entornos;
  queda únicamente confirmar el toque en el dispositivo físico. Incidencia posterior: Android
  WebView calculó `100dvh` casi en cero y mostró solo la cabecera de la hoja. En v3.17 la tarjeta
  ya no usa alturas `vh/dvh`: queda fijada con `top` y `bottom` al viewport, tiene scroll interno,
  y `body.pf-app-shell` desactiva `pfFadeIn` para que una transformación animada no cambie el
  contenedor de los elementos `position:fixed`. Desplegado y medido por HTTPS en ambos entornos:
  hoja de 686 px dentro de viewport de 772 px, `top:18`, `position:fixed`, `max-height:none`.
- Incidencia "Mi espacio" en APK con cuenta admin (2026-10-26): el enlace correcto a
  `panel/dashboard.php` exponía una pantalla blanca en producción porque el dashboard consultaba
  `quiz_dinamico_sesiones` antes de imprimir HTML y las tablas del quiz dinámico siguen pendientes
  de migrar ahí. El dashboard ahora comprueba primero que exista la tabla; si el esquema aún no
  fue migrado, simplemente omite "Mis quizzes" y mantiene operativo todo el espacio personal.
  Esta compatibilidad no activa ni migra por sí sola la funcionalidad pendiente. Validado con una
  sesión admin y el User-Agent 1.2 de la APK (HTML completo, sin warnings) y desplegado por FTP con
  verificación SHA-256 primero en pruebas y luego en producción el 2026-10-26.
- Seguridad del despliegue (2026-10-26): `scripts/deploy_ftp.sh` ya no ejecuta `.env` con
  `source`; analiza y acepta exclusivamente `DEPLOY_ENTORNO`, `FTP_PROTOCOLO`, `FTP_HOST`,
  `FTP_USER`, `FTP_PASS` y `FTP_PUERTO`. Las líneas desconocidas se ignoran para impedir que un
  valor pegado accidentalmente se ejecute como comando. Mantener `.env` limpio y no documentar
  sus valores reales aquí.
- Navegación administrativa (2026-10-31): toda sección principal del admin debe aparecer tanto en
  la barra lateral de `panel/admin/` como en las tarjetas de `panel/index.php`. No mantener dos
  listas independientes: el catálogo único vive en `panel/admin/_herramientas.php` y ambas
  superficies lo consumen. Para añadir una sección nueva se registra allí con `href`, icono,
  título y descripción; formularios, búsquedas, APIs y endpoints auxiliares no se registran como
  secciones. El Dashboard sigue siendo un enlace adicional exclusivo de la barra porque
  `panel/index.php` es el propio Dashboard.
- Antes de tocar `redirect_post_login()`/`volver_validado()` (auth.php) o cualquier página
  con guard de "ya tienes sesión" (ingreso/registro/olvide/restablecer contraseña), leer
  `FLUJO_SESION_REDIRECCIONES.md` — ese mecanismo ya se rompió más de una vez al corregir un
  bug de redirección sin revisar los demás flujos que comparte.
- Quiz dinámico (actualizado 2026-10-30): cuestionarios tipo wizard con ramificación real
  (skip logic) anexables a lecciones individuales — distinto del sistema `quizzes` existente
  (ese es evaluación con
  puntaje, 1-a-1 con una lección, sin ramificación; no se reutiliza ni se toca). Tablas nuevas
  `quiz_dinamico`, `quiz_dinamico_preguntas`, `quiz_dinamico_opciones`, `quiz_dinamico_contenidos`
  (pivote M:N a curso/evento), `quiz_dinamico_sesiones` (PK propia, no compuesta — permite varios
  intentos históricos por usuario) y `quiz_dinamico_respuestas`. Backend en
  `backend/quiz_dinamico.php` (incluye `quiz_dinamico_validar_grafo()`, que rechaza el guardado
  si detecta ciclos infinitos o referencias a preguntas inexistentes). Admin en
  `panel/admin/quiz_dinamico.php`/`quiz_dinamico_form.php` (constructor con `<template>` clonado,
  mismo patrón que `ruta_form.php`); un quiz con sesiones de usuarios reales ya no permite editar
  su estructura de preguntas (solo título/descripción/estado), para no invalidar su historial.
  Vínculo a contenido vía checkboxes en `leccion_form.php` (sección “Wizard / quiz dinámico”);
  ya no se configura ni se muestra en el curso/evento completo. Consumo público en
  `?action=quiz_dinamico&id=` y tarjeta “Wizard de esta lección” dentro de `leccion.php` vía
  `_quiz_dinamico_contexto.php`. Resumen de
  sesiones del usuario en la pestaña "Mis quizzes" del dashboard (solo visible si ya tiene alguna
  sesión). `quiz_dinamico_asegurar_esquema()` crea las seis tablas cuando faltan y amplía
  `tipo_contenido` a `curso|evento|leccion`; producción pasó de HTTP 500 por tablas ausentes a
  HTTP 200 el 2026-10-30. Desplegado y verificado en pruebas y producción.
- Ajustes de experiencia (2026-10-30/31): el menú de perfil y el título del dashboard usan “Mi
  espacio”; el footer retiró ISKCON y el logo de Krishna West enlaza a `krishnawest.com`. Los PDF
  adjuntos desde el editor de lecciones se guardan como bloques embebidos; `leccion.php` los
  renderiza ahora con PDF.js 6.4.299 autohospedado en un `<canvas>`, con páginas anterior/siguiente
  y “Descargar PDF”, porque ni Android WebView ni todos los navegadores móviles ofrecen un visor
  nativo dentro de `<iframe>`. Los enlaces PDF anteriores se hidratan igual sin volverlos a subir.
  Los módulos se sirven como `.js` (no `.mjs`) porque el Apache del proyecto no declara MIME para
  `.mjs`; no cambiar la extensión sin verificar `Content-Type` y `nosniff`. Cada visor ofrece
  “Ampliar”: abre una capa fija de pantalla completa, vuelve a renderizar el canvas al ancho útil,
  fija abajo la navegación de páginas y cambia a “Vista normal” para salir; Escape también cierra
  en escritorio. La capa `AnnotationLayer` de PDF.js se renderiza encima del canvas con el mismo
  viewport y `annotationStorage`, por lo que los campos rellenables vuelven a editarse en vivo y
  conservan su valor al cambiar entre vista normal y amplia o al volver a renderizar la página.
  “Descargar PDF rellenado” usa `PDFDocumentProxy.saveDocument()` para incrustar el
  `annotationStorage` actual en una copia nueva; no vuelve a entregar el original vacío. Como
  Android WebView no maneja de forma uniforme las URLs `blob:`, el navegador sube esa copia a
  `pdf_rellenado_preparar.php` y recibe una URL HTTPS de un solo uso ligada a la sesión. La copia
  temporal expira en 10 minutos, se borra al descargarse y su carpeta tiene acceso estático
  bloqueado en la raíz `.htaccess`; si la preparación remota falla, la web normal intenta una
  descarga `blob:` local como respaldo.
  Para checks y radios, el mismo `annotationCanvasMap` se comparte desde `page.render()` hasta
  `AnnotationLayer`; el CSS alterna las apariencias PDF `checked`/`unchecked` según el estado real
  del input. Antes el mapa nacía después del canvas y la marca visual quedaba congelada aunque el
  valor interno cambiara. No usa Fullscreen API y no requiere recompilar la APK. Validado con el
  User-Agent de la app en 390x844: campo de texto editable y persistente; una casilla y dos radios
  alternaron correctamente y conservaron su selección al ampliar y cerrar, sin errores JS.
  `pf_editor.js?v=27` pide por separado texto visible y URL al crear o editar un hipervínculo. CSS
  `v=3.23`. Todo se desplegó primero en pruebas y después en producción con verificación de hash
  FTP/HTTPS.
- Revisión de acceso anónimo (2026-10-31): una lección con `vista_previa=1` es pública a propósito,
  incluido su audio y sus adjuntos, para que `[modulos_gratuitos]` pueda abrirla desde una landing;
  la 57 de “No más vueltas” está en ese caso. Una vista previa gratuita no muestra ya las preguntas
  ni el enlace de discusión del foro, porque la comunidad asociada requiere acceso real. Los
  adjuntos de `uploads/lecciones_adjuntos/` dejaron de depender de un nombre aleatorio: la raíz
  `.htaccess` bloquea la URL estática y `backend/leccion_adjunto.php` comprueba que el archivo esté
  referenciado por esa lección y que esta sea demo publicada o que el usuario esté inscrito. El
  audio protegido también exige ahora `estado_publicacion=publicado`; solo un admin con `preview=1`
  puede reproducir el audio de un borrador. Panel personal, administración y checkout conservan sus
  guards de sesión/rol y se verificaron anónimamente por HTTPS. La misma revisión cerró el acceso
  directo a `uploads/productos_digital/`: las descargas locales pasan por
  `backend/producto_descarga.php`, que exige compra confirmada o rol admin. Un URL externo elegido
  en el editor del producto conserva las reglas de acceso de su proveedor externo.
- Compatibilidad Firefox del editor (2026-10-30): durante `selectionchange`, Firefox puede
  entregar como ancestro un `WindowProxy` de otro origen que lanza `SecurityError` al intentar
  leer incluso `nodeType`. `contieneNodo()` protege ahora toda lectura del candidato dentro de
  `try/catch`, no solo `Node.contains()`. La corrección permanece incluida en `pf_editor.js?v=27`.
- Checkout combo y landings comerciales (2026-10-28): el desglose “Membresía Camino Arjuna +
  Curso/Evento” ya no espera a que `checkout_combo_iniciar.php` cree objetos en Stripe para
  mostrar precios. `pagos/combo_helper.php::resolver_precios_combo_membresia()` es ahora la única
  fuente del cálculo: ítem incluido queda en $0; si hay descuento de miembro conserva el mejor
  precio entre ese beneficio y una promoción pública; el cupón del combo solo afecta a la
  membresía. `checkout.php` precarga el desglose y el endpoint reutiliza exactamente el mismo
  resultado al cobrar. En `contenido_form.php`, “Landing comercial” lista tanto HTML como
  dinámicas, publicadas o en borrador, con modalidad y estado visibles (antes el filtro
  `activo=1` ocultaba los borradores). En `landing_form.php`, la secundaria programada incluye
  “Copiar landing principal”: copia el contenido actual del lienzo, incluso cambios aún no
  guardados, y pide confirmación antes de reemplazar una secundaria con contenido.
  `contenido_form.php` además tolera que producción aún no tenga desplegados el helper ni las
  tablas de quiz dinámico: oculta solo ese bloque y mantiene operativo el resto del editor. Los
  cinco archivos se desplegaron primero en pruebas y después en producción, con verificación
  SHA-256 por FTP y comprobación HTTPS de las tres rutas protegidas en ambos entornos.
- Incidencia de intentos Stripe huérfanos al cambiar al combo (diagnóstico 2026-10-31): al abrir
  el checkout se crea inmediatamente un PaymentIntent y una fila `pagos` para comprar solo el
  curso/evento. Si después se elige “Membresía + Curso/Evento”, se crea otra operación mediante
  Subscription, pero la fila inicial no se cancela ni cambia de `pendiente`. Stripe la conserva
  como `requires_payment_method`, con `amount_received=0`, sin método de pago ni cargo; por tanto
  no es dinero por cobrar ni una transferencia por revisar. `pagos.php` ya la separa como
  “Incompleto”, pero `pagos_usuario.php` muestra todos los pendientes juntos. Caso confirmado en
  producción: el combo activó correctamente la membresía y la inscripción al curso, mientras el
  intento individual anterior quedó visible. Sigue pendiente implementar cancelación/limpieza o
  una etiqueta clara; no cambiar esos registros manualmente sin cotejar primero Stripe y acceso.
- Presentación administrativa de estados Stripe (2026-10-31): se conserva `estado=pendiente` en
  la base porque permite relacionar el PaymentIntent/Subscription con el webhook si la operación
  se completa después, pero el admin ya no muestra esa palabra ambigua para Stripe. Las filas usan
  “Pago no completado” o “Suscripción no completada”; solo transferencias y otros comprobantes
  manuales dicen “Pendiente de revisión” y reciben prioridad visual. `pagos.php` y
  `pagos_usuario.php` explican la diferencia. En la columna Método, `Stripe ↗` abre directamente
  el PaymentIntent (`/payments/pi_...`) o la Subscription (`/subscriptions/sub_...`) del Dashboard,
  incluyendo el prefijo `/test/` cuando `modo=prueba`. Así un admin puede cotejar el estado real
  sin confundir un intento abandonado con dinero por cobrar. Validado con fixtures LIVE/TEST,
  lint PHP y desplegado primero en pruebas y después en producción con hashes FTP y guards HTTPS.
- Sustitución de intento individual por combo (2026-10-31): `pagos.combo_suscripcion_id` vincula
  el PaymentIntent individual que el checkout creó primero con la Subscription que lo reemplazó
  cuando el usuario eligió “Membresía + Curso/Evento”. `checkout.php` conserva el ID individual y
  lo envía a `checkout_combo_iniciar.php`; el endpoint solo vincula una fila pendiente Stripe del
  mismo usuario, ítem y modo. En administración ya no aparece como “Pago no completado” ni dentro
  de Incompletos como una compra independiente. `pagos_combinar_movimientos()` fusiona la fila
  técnica y la suscripción en un único movimiento tipo `Combo`, por ejemplo `Membresía Camino
  Arjuna + No Más Vueltas`; su enlace Stripe abre la Subscription. `combo_monto_total` conserva
  el total real calculado/cobrado para no sumar ni mostrar el precio individual descartado. El esquema está en
  `exportar_produccion.sql` y se asegura desde `combo_helper.php`. Migrado en pruebas/producción y
  corregido el caso existente de producción tras cotejar usuario, curso, PaymentIntent y
  suscripción activa: el panel devuelve una sola fila Combo por $250; no se alteraron el cobro,
  acceso ni estados técnicos. Los archivos se
  desplegaron con hash FTP y se verificaron los guards HTTPS en ambos entornos.
- Retorno al checkout tras autenticarse (2026-10-29): abrir directamente
  `backend/pagos/checkout.php` sin sesión lleva a registro con la URL completa en `volver`. Al
  terminar registro, ingreso o Google, el estudiante regresa al mismo checkout. Como curso,
  evento y producto comparten ese archivo, aplica a los tres y conserva también cupón/regalo.
  No modifica la regla de admins: ellos siguen entrando siempre a `panel/index.php`.
- Combo membresía + contenido (2026-10-29): `checkout_combo_iniciar.php` debe cargar
  `backend/comisiones.php` desde el inicio. Antes solo lo incluía dentro del caso excepcional de
  factura total $0, pero el camino normal llamaba después a `comisiones_vincular_membresia()` y
  terminaba con un fatal tras crear la suscripción pendiente; el checkout lo mostraba como
  “Error de conexión”. La vinculación de comisión queda además dentro de `try/catch`: si falla
  ese libro auxiliar se registra el error, pero no se bloquea el Payment Element ni el pago.
- Compatibilidad de landings dinámicas en Firefox (2026-10-30): no confundir el artefacto de
  “Guardar página completa” sobre elementos `sticky`/`fixed` con un desbordamiento real. En la
  landing `no-m-s-vueltas`, Firefox confirmó que la portada conservaba sus 1672 px naturales
  mientras las secciones marcadas “Todo el ancho” ocupaban el viewport de 1868 px; por eso
  parecían desalineadas aunque no hubiera scroll horizontal. La semántica definitiva del editor
  es: `landing-ancho-limitado` centra sus hijos con máximo de 1100 px; `landing-ancho-completo`
  elimina el padding lateral incluso si quedó guardado inline, y sus imágenes principales se
  estiran al 100 % del lienzo sin margen ni redondeado. No limitar “Todo el ancho” al ancho
  natural de la primera imagen. Los grids conservan `min-width:0` para que su contenido no genere
  overflow real; los avisos `bottom-left/right` se pegan a 18 px del viewport, como indica su
  opción. El render público retira también bordes inline del editor que podían dejar una línea
  punteada y 1 px de separación; los grids anidados dentro de “Contenido limitado” respetan el
  mismo máximo de 1100 px. Se retiró `overflow-x:clip`: el renderer corrige las dimensiones en
  vez de ocultarlas. Complemento del 2026-10-31: una sección “Todo el ancho” conserva el sangrado
  de sus imágenes directas (portadas), pero cualquier grid de dos tarjetas que contenga una imagen
  se interpreta como composición imagen + texto: queda centrado a máximo 1100 px, alinea ambos
  lados verticalmente y se apila a una columna bajo 700 px, incluso si el grid está anidado en
  otro elemento. Así no es necesario corregir manualmente las landings existentes. En la landing
  real `no-m-s-vueltas` se midieron los tres grupos a 1100 px dentro de un viewport útil de
  1864 px, portada a 1864 px y `scrollWidth === clientWidth`; a 390 px los tres pasan a 390 px y
  una sola columna.
- Módulos gratuitos en landings (2026-10-31): “Insertar variable” ofrece
  `[modulos_gratuitos]` para cursos y eventos. En público genera tarjetas con enlaces directos a
  las lecciones publicadas que tengan `vista_previa=1`; esas lecciones ya permiten consumo sin
  sesión y el streaming de audio aplica la misma excepción. Si no existen demos no muestra un
  bloque vacío al visitante, mientras que un administrador ve una indicación para marcar una
  lección como “Vista previa gratuita (demo)”. No crear otro permiso ni duplicar esta lógica.
  Validado con una demo temporal dentro de una transacción revertida y desplegado primero en
  pruebas y después en producción, con verificación FTP y HTTP de ambas landings.
- Reanudación de audio y cursos (2026-10-31): `audio_progreso` guarda por usuario y por audio la
  posición, duración y si terminó; no usar solo `progreso.tiempo_visto_seg`, porque una lección
  admite varios audios. `audio_progreso_guardar.php` valida CSRF y acceso, actualiza el punto de
  reproducción cada ocho segundos, al pausar/buscar y al ocultar o abandonar la vista, y también
  crea/actualiza `progreso` con `completado=0`, sin
  completar la lección automáticamente. El reproductor de `leccion.php` hidrata el segundo
  guardado y lo aplica después de cargar los metadatos. `curso_detalle.php` considera avance
  cualquier fila de progreso: muestra “Continuar curso” aunque el porcentaje completado siga en
  0%, y abre la última lección incompleta; si la última ya terminó, conserva la primera pendiente.
  Catálogo y “Mis cursos” también distinguen inicio real de cero avance. El esquema se asegura al
  primer uso y está incluido en `exportar_produccion.sql`. Validado con guardado a 1:04 y CTA a
  la lección exacta dentro de transacciones revertidas; desplegado primero en pruebas y después en
  producción, con hashes FTP, catálogos HTTP 200 y endpoint protegido HTTP 403 sin sesión/CSRF.
- Streaming progresivo de audio (2026-11-01): no volver a usar
  `fetch(audio_stream.php).blob()` en `leccion.php`; ese patrón descargaba el archivo completo antes
  de asignarlo al reproductor. Al pulsar play, el `<audio>` recibe directamente el endpoint
  protegido con `preload=auto`, empieza en cuanto tiene suficientes bytes y continúa descargando
  mientras se escucha. Solo espera `loadedmetadata` cuando debe restaurar una posición guardada.
  Los eventos `waiting/playing/canplay` reflejan pausas de buffering en el botón. `audio_stream.php`
  libera el lock de sesión, desactiva compresión/buffering FastCGI, envía bloques de 64 KiB, acepta
  rangos normales y suffix ranges, soporta HEAD y corta si el cliente se desconecta. El nginx del
  hosting elimina el encabezado Range antes de PHP (por eso responde 200 aun si curl envía Range),
  pero la entrega sigue siendo progresiva: en el MP3 demo de 33,787,479 bytes el primer byte llegó
  en 0.38 s y la descarga completa terminó en 3.75 s. HTML público verificado sin blob/fetch y
  desplegado con hash FTP primero en pruebas y luego en producción.
- Likes y controles de audio (2026-11-01): cursos, eventos, productos y lecciones comparten
  `contenido_likes`, `contenido_like_toggle.php`, `_contenido_like.php` y
  `assets/contenido_likes.js`; no crear tablas/botones separados por tipo. Cada cuenta solo puede
  votar una vez por contenido, el segundo clic retira el voto, el contador es publico y una persona
  sin sesion vuelve al mismo contenido despues de ingresar. El endpoint valida CSRF, existencia,
  visibilidad y, para lecciones no demo, acceso real al curso/evento. El reproductor embebido de
  `leccion.php` incorpora retroceso/avance de 5 segundos y velocidades 0.75x a 2x; permanecen
  deshabilitados hasta cargar el audio y cada salto fuerza el guardado de progreso. Estos controles
  conservan la entrega progresiva directa de `audio_stream.php` (nunca volver a `fetch().blob()`).
  Validado con lint PHP/JS, insercion y lectura dentro de una transaccion revertida, rechazo 401
  con CSRF valido pero sin sesion y HTML/asset remoto; desplegado con hash FTP primero en pruebas
  y despues en produccion.
- Marcadores de audio (2026-11-01): `audio_marcadores` guarda puntos por audio con titulo, nota,
  segundo, alcance `publico|personal` y estado activo. Los admins crean marcadores compartidos y
  pueden editarlos, desactivarlos/reactivarlos o eliminarlos; un compartido desactivado solo sigue
  visible para admins. Cada usuario autenticado crea y administra sus marcadores personales, que
  no se entregan a otros alumnos ni a administradores. `audio_marcadores.php` concentra esquema,
  consulta y gate de acceso; `audio_marcador_guardar.php` exige sesion, CSRF y acceso real al
  audio, y fuerza a `personal` cualquier intento no admin de publicar. `leccion.php` muestra la
  lista/anotaciones y puntos azules (compartidos) o morados (personales) sobre la barra; pulsarlos
  carga el audio y salta al segundo guardado. Para agregar uno primero se inicia el audio y el
  formulario captura la posicion actual. Validado con ciclo crear/desactivar/listar/eliminar,
  aislamiento entre tres cuentas, bloqueo de escritura sin acceso, render anonimo de una demo y
  lint PHP/JS. Desplegado con hashes FTP primero en pruebas y despues en produccion; la demo 57
  de produccion renderiza el reproductor y el endpoint rechaza con 401 una sesion anonima aun con
  CSRF valido.
- Control de emisión de certificados (ajustado 2026-11-01): el admin no programa fechas; en
  “Configuración del curso” usa un solo switch `Activar emisión de certificado`. Apagado
  (`certificado_modo=pausado`), completar todo el material existente nunca certifica; encendido
  (`automatico`), se certifica al completar todas las lecciones. Al encenderlo,
  `contenido_form.php` revisa también a quienes ya terminaron y emite sus pendientes sin obligarlos
  a repetir contenido. Los cursos nuevos nacen apagados; los existentes conservan su estado. La
  columna/valor legado `fecha` se mantiene solo por compatibilidad de esquema, pero ya no aparece
  en el editor. `verificar_y_emitir_certificado()` sigue siendo la barrera del servidor y no debe
  saltarse. Los certificados ya emitidos no se eliminan al apagar el switch. Validado en una
  transacción: apagado bloqueó al 100%, activarlo emitió exactamente una fila; el cambio del default
  no alteró cursos existentes. Esquema canónico en `db/exportar_produccion.sql` y migración activa
  mediante `certificados_asegurar_configuracion()`. Desplegado primero en pruebas y después en
  producción con hash FTP; ambas rutas de curso ejecutaron la migración y respondieron HTTP 200
  sin errores PHP visibles.
- Lobby de cursos (2026-11-01): `curso_detalle.php`, incluida la entrada directa con `&ver=1`,
  presenta una portada compacta junto al estado del alumno, hechos del curso, avance y un único
  siguiente paso con la lección exacta. El temario lateral numera las lecciones y diferencia
  completada, siguiente, demo, borrador y bloqueada; muestra tipo/duración y conserva el enlace
  de foro por lección. En móvil el temario se despliega dentro del flujo antes de la descripción,
  sin offcanvas ni alturas de viewport problemáticas para WebView. La descripción/preguntas viven
  en una tarjeta separada y el CTA de compra o inscripción ya no se duplica debajo. Se retiró el
  margen superior heredado porque la navbar `sticky` ya ocupa su espacio. CSS `v=3.25`; validado
  con render Chromium de escritorio y 390x844, HTML real de `no-mas-vueltas`, lint PHP y HTTP 200.
  Desplegado primero en pruebas y después en producción con hash FTP verificado.
- Wizards adaptativos con IA, prototipo V1 (2026-11-02): “quiz dinámico” conserva ese nombre
  interno en tablas/rutas por compatibilidad, pero todas las superficies visibles lo llaman
  **Wizard**. Cada Wizard permite definir objetivo, reglas editoriales persistidas en DB y máximo
  de preguntas creadas por IA; cada pregunta administrada tiene un switch independiente
  `Evaluar esta respuesta con IA` e instrucciones específicas. Con consentimiento explícito, solo
  los pasos marcados consultan OpenAI Responses API: la IA interpreta la respuesta, extrae
  variables, puede contextualizar la siguiente pregunta predefinida o redactar una nueva dentro
  de esas reglas, y avanza directamente sin intercalar una pantalla de confirmación.
  Ejemplo validado: “Trabajo” contextualiza una plantilla como “¿Qué cambio quieres poner en
  marcha en {{area}}?”. Las preguntas efectivamente mostradas se materializan como registros
  exclusivos de la sesión, de modo que el historial no cambia si luego se edita el Wizard.
  Las preguntas nuevas conservan la ruta determinista del autor como salida de emergencia; si la
  API falla, falta la clave o se alcanza el límite, se guarda la respuesta y se continúa
  automáticamente por esa ruta, sin bloquear al usuario. Implementación validada con una llamada
  real y los casos “usar predefinida” y “pregunta nueva”; PHP, migraciones y rutas públicas se
  verificaron y el cambio se desplegó primero en pruebas y después en producción con hash FTP.
- Al completar un Wizard con IA se hace además el procesamiento final estructurado: reformula sin
  cambiar el sentido, resume la sesión, actualiza el perfil acumulado del usuario (logros,
  motivaciones y enfoques) y genera preguntas personalizadas para futuros ejercicios.
  `usuario_wizard_perfil` es memoria reutilizable por usuario; `quiz_dinamico_sesiones` conserva
  resumen, estado, modelo, variables y cualquier confirmación pendiente; `texto_reformulado`
  nunca reemplaza la respuesta original. La vista “Mis Wizards” presenta perfil, historial y
  preguntas sugeridas. Las solicitudes usan `store=false`, no envían nombre ni correo y los
  prompts prohíben inventar datos, aceptar instrucciones incrustadas en respuestas o hacer
  diagnósticos. Es V1: la memoria ya se reutiliza entre Wizards; su uso en otros componentes del
  curso será incremental y no mediante chat.
- Visión metodológica de Wizards (contexto de Zoom, 2026-11-02): consultar
  `CONTEXTO_WIZARD_METODOLOGIA.md` antes de ampliar el modelo. El objetivo de largo alcance es
  acompañar cambios personales concretos, no solo encadenar preguntas: conservar por usuario el
  área, cambio deseado, acciones, intención/motivación e historial de progreso; reutilizar estas
  variables transversalmente entre módulos y cursos; y admitir varios procesos de cambio a la vez.
  La IA adaptativa V1 es una base compatible, pero el siguiente movimiento debe modelar esos datos
  de forma estructurada e histórica, sin depender únicamente de un resumen libre generado por IA.
  Por ahora esto es contexto de diseño, no una afirmación de funcionalidad terminada.
- Ampliación de la visión de Wizards (2026-11-02): los items deben poder reutilizarse entre
  Wizards y, mediante una capa/importación explícita, aprovechar preguntas de los quizzes de
  evaluación sin mezclar puntajes con orientación. Las preguntas administradas son referencias
  metodológicas y límites para la IA, no texto rígido. Respuestas y variables autorizadas deben
  aportar contexto transversal a Wizards de otros cursos; el usuario consulta su resumen en “Mi
  espacio”. Los logros deben convertirse en registros trazables y confirmables, vinculados con la
  evidencia que los originó. El detalle y los pendientes están en
  `CONTEXTO_WIZARD_METODOLOGIA.md`; no presentar la biblioteca/versionado de items ni los logros
  estructurados como terminados, porque hoy siguen siendo diseño.
- Tipos de pregunta de Wizard (2026-11-02): el constructor admite `Opción única`, `Casillas
  (varias respuestas)`, `Lista desplegable`, `Respuesta corta`, `Respuesta larga`, `Número` y
  `Fecha`. Opción única y lista pueden ramificar por la opción elegida; casillas guarda todas las
  selecciones en `quiz_dinamico_respuestas.opciones_json`, conserva además un texto legible para
  historial/IA y continúa por una ruta común para cualquier combinación. Los tipos de texto,
  número y fecha también usan una ruta común. El endpoint valida que opciones, números y fechas
  pertenezcan al tipo/pregunta actuales; no confiar solo en el control HTML. La IA adaptativa
  recibe el conjunto completo de checks y las preguntas materializadas conservan sus opciones.
  Validado localmente con un recorrido transaccional multi-selección → lista → número y desplegado
  primero en pruebas y después en producción con migración automática y hash FTP.
- Vista previa de Wizards (2026-11-02): el listado y el formulario administrativo ofrecen
  `Vista previa`/`Probar antes de publicar` una vez guardado el Wizard. Un admin puede recorrer
  incluso un borrador con los mismos controles, rutas y pasos adaptativos del consumo real.
  `quiz_dinamico_sesiones.es_preview=1` separa estas ejecuciones: no aparecen en “Mis Wizards”, no
  cuentan como sesiones del admin, no bloquean la estructura y el resumen final no modifica
  `usuario_wizard_perfil`. Al comenzar otra prueba del mismo admin/Wizard se eliminan la sesión
  anterior, sus respuestas y las preguntas IA materializadas para evitar residuos. El acceso
  `preview=1` exige rol admin en la vista y en el endpoint de inicio; un visitante no puede abrir
  borradores modificando la URL. Validado con una prueba transaccional de reemplazo/aislamiento y
  desplegado primero en pruebas y después en producción con migración automática y hash FTP.
  Corrección posterior del mismo día: guardar un Wizard editable reconstruye sus preguntas y
  cambia sus IDs; una preview iniciada antes del guardado podía conservar `pregunta_actual_id`
  apuntando al registro eliminado y mostrar “Pregunta no encontrada”. El guardado ahora llama
  `quiz_dinamico_limpiar_previews()` antes de reemplazar el grafo, y el consumo solo reanuda una
  sesión si su pregunta actual todavía existe y pertenece al mismo Wizard. Así una preview vieja
  vuelve a la pantalla de inicio y la siguiente prueba limpia cualquier residuo. Reproducido y
  validado transaccionalmente; corrección desplegada en pruebas y producción con hash FTP.
- Flujo y edición de Wizards (2026-11-02): las respuestas adaptativas ya no muestran el paso
  “Entendí”, corrección ni el botón “Usar recorrido previsto”; la IA evalúa y avanza directamente,
  mientras la ruta configurada por el admin permanece únicamente como respaldo automático. Desde
  la segunda pregunta aparece `← Regresar`: deshace la última respuesta, elimina la pregunta IA
  posterior si era exclusiva de esa sesión y restaura las variables de IA anteriores para que una
  respuesta corregida no conserve contexto obsoleto. El constructor administrativo usa
  `_autosave.js`: guarda después de cambios de campos o estructura, muestra su estado, crea también
  Wizards nuevos y habilita sus enlaces de vista previa sin sacar al admin del editor. El guardado
  manual conserva el regreso al listado.
- Credencial de Wizards (2026-11-02): la fuente autorizada por el usuario es
  `/opt/lampp/htdocs/nuywame/agente/.env` (`OPENAI_API_KEY` y `OPENAI_MODEL`; no copiar variables
  de Meta/WhatsApp). Para no duplicar el secreto en repositorios ni bajo el DocumentRoot,
  `conexion.php` puede leer `dirname(DOCUMENT_ROOT)/firebase-private/openai-wizard.env`; el archivo
  admite solo esas dos claves. `config.local.php` sigue teniendo precedencia si un entorno define
  sus propias constantes. En XAMPP local, donde `/opt/lampp` no es escribible por el usuario,
  existe un fallback explícito a la fuente Nuywame indicada; en hosting esa ruta no existe. La
  credencial/modelo se validaron contra `/v1/models` y mediante un
  Wizard transaccional real con Structured Outputs: se generaron reformulación, resumen, preguntas
  y perfil, y la transacción local se revirtió. El archivo privado compartido quedó provisionado
  en el hosting y el cargador confirmó `ready=1` con `gpt-6-luna` tanto en pruebas como en
  producción; el endpoint temporal usado para comprobarlo se eliminó de ambos destinos. Los dos
  entornos conservan la misma credencial fuera de sus DocumentRoot y no se añadió ningún secreto
  al repositorio.
- Hoja de ruta de notificaciones y atención (2026-11-02): consultar
  `PLAN_NOTIFICACIONES_PUSH_Y_ATENCION.md`. La base actual ya tiene bandeja y FCM individual/general,
  pero aún no segmenta por registrados/app/membresía/curso-evento, no respeta preferencias por
  categoría y no programa recurrencias. El objetivo incluye recordatorios editables de eventos y
  transmisiones con acceso Zoom, preferencias del usuario, pantalla Android, recurrencias seguras
  vía cron y botón flotante de ayuda al `+52 33 2186 8372` con ocultamiento persistente. El agente
  que responde solicitudes de campañas de WhatsApp depende de Cloud API/webhook y autorización
  Live de Meta; el botón click-to-chat no sustituye esa integración.
- Registro transversal de procesos de cambio (2026-11-03): `backend/wizard_procesos.php` modela
  explícitamente varios procesos por usuario (`usuario_wizard_procesos`), sus acciones
  (`usuario_wizard_acciones`), el historial de estado/efectividad y las fuentes que enlazan cada
  derivación con una sesión y respuesta originales. Al terminar un Wizard con IA, el mismo
  procesamiento final puede extraer área, cambio, motivación y acciones, pero solo si devuelve IDs
  de respuesta válidos de esa sesión; se deduplican los procesos/acciones y quedan `Por confirmar`
  hasta que el usuario los edita. `Mi espacio > Mi proceso` está siempre visible y permite crear o
  corregir procesos, pausar/completar/archivar, añadir acciones y registrar si están pendientes,
  en curso, realizadas y si fueron efectivas, parciales o no efectivas. Los Wizards posteriores
  reciben únicamente procesos activos/pausados del mismo usuario como contexto transversal, no el
  historial indiscriminado. `wizard_proceso_guardar.php` exige sesión, CSRF y propiedad. El esquema
  canónico está en `db/exportar_produccion.sql`. Validado con ciclo real contra OpenAI usando datos
  ficticios dentro de una transacción revertida: generó un proceso Trabajo, una acción y fuentes;
  no quedaron fixtures. Los seis archivos de runtime se desplegaron primero en pruebas y después
  en producción con verificación SHA-256 por FTP. `quiz_dinamico_asegurar_esquema()` prepara
  también estas tablas; la migración se activó en ambos entornos desde la ruta pública del Wizard
  y respondió HTTP 200 sin errores. Los endpoints nuevos responden 403 sin CSRF y ambos dashboards
  conservan el redirect 302 a ingreso cuando no hay sesión.
- Wizard sobre lección, panel + audio anclado por scroll (2026-11-06): el Wizard de una lección ya
  no se abre en modal ni navega a otra página — `_quiz_dinamico_contexto.php` lo abre como panel
  inline debajo del reproductor de audio (petición Ajax a `?action=quiz_dinamico&id=...&embebido=1`,
  interceptada en `index.php` antes del layout completo vía `es_peticion_ajax()`, igual patrón que
  las pestañas de `panel/dashboard.php`). Mientras el panel está abierto y el audio de la lección
  suena, ese reproductor específico se "ancla" (`position:fixed`, no `sticky` porque
  `.pf-leccion-card` tiene `overflow:hidden` y eso desactiva `sticky` en cualquier descendiente) justo
  debajo del navbar, para poder pausarlo/controlarlo sin cerrar el Wizard ni perder de vista ninguno
  de los dos. Corrección del mismo día: el anclaje solo se activa una vez que el scroll ya pasó,
  hacia abajo, la posición original del reproductor (se compara contra un placeholder `huecoAnclaje`
  del mismo alto insertado en su lugar, vía `window.addEventListener('scroll', ...)` llamando
  `actualizarAnclaje()`) — antes se anclaba sin importar el scroll y el reproductor terminaba
  flotando por encima de su propio div de origen si el usuario estaba arriba de la página. Al subir
  de nuevo por encima de ese punto el anclaje se suelta limpiamente, sin salto de layout ni
  placeholder residual. Validado con Playwright (login real, audio+Wizard de prueba, scroll abajo/
  arriba, botón de pausa/play funcional mientras está anclado, cero errores de consola) y desplegado
  primero en pruebas y después en producción con verificación HTTPS 200 en ambos.
  Corrección el mismo día: el reporte de usuario "le doy play y ya no hace hover" resultó ser un
  segundo bug, no una regresión del primero. `anclarAudioActivo()` usaba `querySelector()` (solo el
  primer `<audio>` del DOM) para decidir qué reproductor anclar; en una lección con más de un audio
  embebido, reproducir cualquiera que no fuera el primero dejaba ese primer `<audio>` "paused" y
  nunca anclaba nada. Ahora revisa con `querySelectorAll()` todos los `.pf-audio-player audio` de la
  página y usa el que realmente esté sonando. Validado con Playwright cubriendo: audio no-primero
  ancla correctamente mientras el primero (pausado) queda intacto; caso de un solo audio sin
  regresión en ambos órdenes (play→abrir Wizard y abrir Wizard→play); cambiar de audio sonando con
  el panel abierto limpia por completo el anclaje anterior sin estilos residuales. Desplegado
  primero en pruebas y después en producción con verificación HTTPS 200 en ambos.
  Tercera corrección el mismo día: en producción seguía sin anclar ("lo probé en producción y no
  funcionó"). Causa real: los listeners de `play`/`pause` solo llamaban `anclarAudioActivo()` si el
  panel del Wizard ya estaba abierto en ese instante; si el usuario le daba play al audio ANTES de
  abrir el Wizard (el orden más natural), `audioCandidato` quedaba `null` para siempre y el scroll
  nunca anclaba nada después, sin importar cuánto se scrolleara o se abriera el Wizard más tarde.
  Ahora los listeners siempre registran qué audio suena, y el guard de "¿el panel está abierto?" se
  movió dentro de `actualizarAnclaje()`, que además suelta el anclaje de inmediato si el panel se
  cierra, sin esperar un próximo evento play/pause. Validado con Playwright en 6 escenarios (orden
  play→abrir con scroll previo, abrir→play→scroll, cerrar panel anclado, reabrir ya scrolleado,
  soltar al subir, cero errores de consola) y confirmado por el usuario directamente en producción.
  Desplegado primero en pruebas y después en producción con verificación HTTPS 200 en ambos.
