# contextoIA.md — RetoArjuna (arjuna.mx)

Contexto persistente y compartido del proyecto para Claude Code y Codex. Ambos agentes deben leer
este archivo completo al comenzar cada instrucción relacionada con RetoArjuna y mantenerlo
actualizado cuando cambien decisiones, arquitectura, procedimientos o funcionalidades. Basado en
el estado real del código (verificado directamente en el repo) y en el historial de trabajo, cruzado
contra el `checklist.txt` del repo y el vault de Obsidian (`Organizador.md`, `Reto Arjuna.md`).
Actualizado el 2026-12-24. La auditoría integral base es del 2026-08-18 y desde entonces este
archivo funciona también como bitácora de coordinación entre Claude Code y Codex. La versión
anterior (generada solo desde Cowork/Obsidian) estaba desactualizada en varios puntos clave;
ver "Correcciones" abajo.

## En curso (2026-12-24) — leer antes de tocar código

El usuario pidió estabilidad, una metodología, pruebas de Wizard / cobro /
comisiones, migraciones en lugar de `ALTER` dentro de la petición, y sustituir
Matomo por analítica propia **sin perder los datos**. El corte ya se ejecutó
en pruebas y en producción: el histórico quedó en `analitica_archivo_*`,
`matomo/` salió de la web y `MATOMO_*` ya no está en los `config.local.php`
remotos. El detalle está en `CONTINUAR_PLAN_ESTABILIDAD.md`. Las notas de
noviembre sobre `MATOMO_TOKEN` describen el estado anterior. `CAMBIOS.md`
sigue siendo la bitácora de lo subido.

## Coordinación entre agentes y datos de prueba locales

- Este archivo reemplaza a `CLAUDE.md` como fuente compartida de contexto. Claude Code y Codex
  deben consultar `contextoIA.md` en cada instrucción del proyecto; no mantener bitácoras paralelas
  que puedan contradecirlo.
- En pruebas **locales** de base de datos no borrar ni revertir automáticamente todo lo creado. Si
  un registro puede servir para pruebas recurrentes, conservarlo como fixture estable, claramente
  identificable como dato de prueba, y reutilizarlo en ejecuciones posteriores en vez de crear
  duplicados cada vez.
- Ser críticos antes de persistir: guardar únicamente el conjunto mínimo que cubra un flujo
  recurrente real (por ejemplo, un usuario de prueba, un curso/evento representativo y las filas
  dependientes estrictamente necesarias). No conservar intentos fallidos, duplicados, combinaciones
  redundantes ni datos de diagnóstico que no aporten una prueba repetible.
- Antes de crear fixtures, buscar si ya existe uno adecuado. Documentar aquí o junto a la prueba su
  propósito, identificador estable y dependencias cuando no sean evidentes. Usar nombres reconocibles
  como `PRUEBA LOCAL`/`FIXTURE`; nunca reutilizar información personal real para completar datos.
- Las pruebas puntuales, destructivas o que necesiten aislamiento pueden seguir usando transacciones
  y `ROLLBACK` cuando sus datos no tengan valor recurrente. La regla no es acumular todo, sino evitar
  destruir fixtures útiles y evitar volver a construirlos en cada sesión.
- Esta política aplica solo a la base local. No copiar fixtures locales a producción. En la base
  remota de pruebas, crear datos únicamente cuando haga falta validar ese entorno y mantenerlos
  igualmente mínimos e identificables.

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
- **(2026-11-08) Verificación con Playwright de "grabaciones" en eventos recurrentes — BUG
  BLOQUEANTE encontrado y CORREGIDO, reverificado el mismo día.** Feature: reutilizar `lecciones`
  (con la columna nueva `fecha_sesion`) como "grabaciones" de un evento con `recurrencia_activa=1`,
  en `panel/admin/lecciones.php`, `panel/admin/leccion_form.php`, `content/evento_detalle.php` y
  `content/leccion.php`. Con 1 sola grabación todo funcionaba (admin ve "Grabaciones"/"+ Nueva
  grabación", campo "Fecha de la sesión" en vez de "Orden", público ve sección "Grabaciones" con
  fecha junto al título, eyebrow "Grabación del DD/MM/YYYY", progreso "X de Y grabaciones vistas",
  temario lateral con fecha — y el control negativo en un curso normal sigue intacto: "Lecciones",
  "Orden", "Lección N de M"). **Bug original: crear una SEGUNDA grabación para el mismo evento
  fallaba** porque `panel/admin/leccion_form.php` oculta el `<input name="orden">` cuando
  `$esGrabaciones`, pero el backend seguía haciendo `$orden = (int) ($_POST['orden'] ?? 0)` sin
  excepción — toda grabación nueva se insertaba con `orden=0`, chocando con
  `UNIQUE KEY uq_leccion_orden_evento (evento_id, orden)` (`Duplicate entry '50-0'...`).
  **Fix aplicado**: para `$esGrabaciones`, si es edición (`$id` presente) conserva el `orden`
  actual de la lección sin tocarlo; si es creación nueva, calcula server-side
  `SELECT COALESCE(MAX(orden),0)+1 ... WHERE evento_id/curso_id = $padreId` en vez de leer
  `$_POST['orden']`. **Reverificado 2026-11-08** con Playwright (Python/Chromium) contra local:
  grabación previa (`lecciones.id=77`, orden=0) intacta; se crearon 2 grabaciones nuevas
  (`lecciones.id=88` "Sesión de marzo" orden=1, `id=89` "Sesión de febrero" orden=2) sin ningún
  error — `logs/errores.log` solo muestra "guardado OK" para ambas, cero `Duplicate entry`;
  listado admin y vista pública del evento muestran las 3 ordenadas más-nueva-primero (marzo,
  febrero, enero) con sus fechas correctas; detalle de "Sesión de febrero" muestra eyebrow
  "Grabación del 20/02/2026" y temario lateral en el mismo orden; edición de "Sesión de marzo"
  (solo cambio de título, sin tocar fecha) guardó sin error y mantuvo su `orden=1` (primera
  posición) intacto, confirmando que la rama de edición no recalcula el orden. Bug cerrado.
  Fixtures que quedaron en local tras la prueba (reutilizables, no se borraron): evento
  `eventos.id=50` (slug `fixture-evento-recurrente-local`, vuelto a dejar `activo=0`), sus 3
  lecciones `lecciones.id=77` ("Sesión de enero", orden=0), `id=88` ("Sesión de marzo (editada)",
  orden=1), `id=89` ("Sesión de febrero", orden=2) — todas publicadas — y la inscripción
  `evento_inscripciones` de `usuarios_perfil.id=303` a ese evento (estado `inscrito`, método
  `propio`).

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
- Diseño público de certificados (2026-11-08): `plataforma/certificado.php` conserva el flujo y
  las validaciones existentes de `backend/certificados.php`; no emite ni modifica certificados,
  solo consulta públicamente por el código aleatorio ya guardado. La plantilla fuente entregada
  por el usuario se copió sin recodificar a
  `assets/img/certificado-base-original.png` (1448x1086, SHA-256
  `cbf407c32f88c76f2e62e19300cf8842efbe6750ced30baef44e42850d3e165b`, idéntico al archivo de
  Descargas). El navegador muestra ese PNG completo, sin filtros, deformación ni recortes: las tres
  firmas, logotipos, nombres y cargos permanecen en sus píxeles originales. Las capas HTML solo
  ocupan el espacio en blanco del participante y cubren la zona del texto/fecha de ejemplo antes
  de que empiece el área de firmas; imprimen `certificados.nombre_certificado` con fallback a
  `usuarios_perfil.username_cache`, el título real del curso/evento, la fecha real de emisión y el
  código de verificación. El botón `Descargar / guardar PDF` usa impresión del navegador y
  `@page size: A4 landscape` genera una sola página horizontal, centrando la proporción original
  sin estirarla. Un código inexistente responde HTTP 404. Fixtures locales reutilizados, sin emitir
  registros nuevos: certificado de curso ID 10/código `FIXTURE-CERT-LOCAL` y reconocimiento de
  evento ID 11/código `FIXTURE-RECOG-LOCAL`; el segundo mantiene vacío el nombre personalizado para
  probar el fallback. No copiar esos fixtures a entornos remotos. Validado con Chromium en pantalla,
  móvil sin overflow y PDF real de una página A4 horizontal; luego desplegado primero en pruebas y
  después en producción. FTP verificó ambos archivos y la descarga HTTPS del PNG en cada entorno
  conserva exactamente su SHA-256 original; las rutas con código inexistente responden 404 sin
  warnings PHP.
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
- Me gusta agregados en catálogos (2026-11-07): las tarjetas de Cursos y Eventos muestran el
  número de usuarios únicos que dieron corazón al producto directamente o a cualquiera de sus
  lecciones. La métrica no suma corazones: un usuario que marcó el curso/evento y varias lecciones
  relacionadas cuenta una sola vez dentro de ese producto. `backend/contenido_likes.php` resuelve
  todos los IDs de cada catálogo en una consulta agrupada para evitar una consulta por tarjeta;
  `cursos_catalogo.php` contempla tanto cursos como los eventos que se presentan como curso y
  `eventos_catalogo.php` reutiliza el mismo total en sus pestañas. Validado localmente con fixtures
  transaccionales separados para curso y evento (like directo + dos lecciones del mismo usuario =
  1; un segundo usuario = 2), rollback posterior, lint PHP y render HTTP 200 de ambos catálogos.
- Eventos recurrentes y aviso segmentado V1 (2026-11-07): el editor de eventos incluye un
  colapsable con switch de recurrencia y frecuencias diaria, semanal, quincenal, mensual,
  trimestral o anual. La fecha guardada es el ancla; `backend/eventos_recurrentes.php` calcula la
  siguiente ocurrencia para catálogo, detalle e inscripción sin clonar el evento, por lo que la
  misma página, contenido e inscripciones representan toda la serie. El catálogo y el detalle
  muestran badge de recurrencia. Un segundo switch controla el aviso inicial al publicar y permite
  elegir registrados, usuarios con app activa, miembros activos o inscritos al evento; la
  segmentación se aplica a bandeja y push, los autoguardados no envían y `enviada_at` impide
  duplicados. Un evento exclusivo fuerza audiencia de miembros en servidor. Los eventos previos
  se migran como ya notificados para no generar avisos tardíos al editarlos. Fixture local mínimo
  reutilizable: evento oculto ID 50, slug `fixture-evento-recurrente-local`; conservarlo para
  pruebas de fechas/frecuencias y no copiarlo a entornos remotos. Esta V1 anuncia la publicación;
  recordatorios automáticos por cada ocurrencia siguen perteneciendo a la fase de campañas/cron.
- Re-verificación de "Me gusta agregados en catálogos" contra el código en disco (2026-11-07):
  se re-probaron `contenido_likes_total_producto()`/`contenido_likes_totales_catalogo()` tal como
  existen ahora (sin cambios de lógica respecto a la entrada previa del 2026-11-07) usando
  fixtures persistentes en vez de transacciones, siguiendo la nueva política de este archivo.
  Fixtures nuevos, reutilizables, ocultos (`activo=0`, mismo patrón que el fixture de eventos
  recurrentes ID 50): curso `FIXTURE LIKES - Curso prueba local` ID 31
  (slug `fixture-likes-curso-local`, lecciones 72/73), evento `FIXTURE LIKES - Evento prueba
  local` ID 51 (slug `fixture-likes-evento-local`, lección 74), y un curso de control de
  aislamiento `FIXTURE LIKES - Curso NO relacionado` ID 32 (slug `fixture-likes-unrelated-local`,
  lección 75). Se reutilizaron usuarios `es_prueba=1` existentes (IDs 23, 24, 61) en vez de crear
  cuentas nuevas. Resultado: like directo al curso + like a una de sus lecciones por el mismo
  usuario = 1; segundo usuario con like a otra lección = 2; igual patrón para el evento; el like
  de un tercer usuario a la lección del curso de control NO alteró el total del curso/evento
  fixture (aislamiento correcto). Render real de `?action=cursos` y `?action=eventos` (activando
  temporalmente `activo=1` en los fixtures y revirtiendo después) confirmó HTTP 200, sin
  "Warning"/"Notice"/"Fatal error" en el HTML, y el corazón mostrando exactamente 2 en ambas
  tarjetas. Se confirmó también que `eventos_catalogo.php` sigue funcionando sin error junto con
  `eventos_recurrentes_asegurar_esquema($conn)` (feature paralela de eventos recurrentes). Los
  tres fixtures quedaron en la base local, ocultos, listos para reutilizarse en la próxima
  verificación de este feature sin tener que recrearlos.
- Audio anclado por scroll, por default e independiente del Wizard (2026-11-07): el anclaje del
  reproductor de audio al hacer scroll (`position:fixed` debajo del navbar) ya NO depende de que
  el panel del Wizard esté abierto — esa lógica vivía antes en `_quiz_dinamico_contexto.php` y se
  movió por completo a `leccion.php`, donde ahora aplica a toda lección con audio por default.
  Cada `.pf-audio-player` nace con `dataset.fijado='1'`; un botón nuevo `.pf-audio-fijar-toggle`
  (ícono pin, junto a velocidad/marcadores) deja apagarlo/encenderlo por reproductor.
  `_quiz_dinamico_contexto.php` quedó reducido a solo abrir/cerrar el panel del Wizard y cargar su
  fragmento — sin ningún efecto secundario sobre el anclaje. Verificado con Playwright: fijado por
  default, pausar NO suelta el anclaje, apagar el toggle lo suelta de inmediato (sin esperar
  scroll), subir por encima del umbral lo suelta, el Wizard abre/carga/cierra igual que antes y el
  anclaje no depende de si el panel está abierto o cerrado. Bug encontrado y corregido durante
  esta verificación: al volver a encender el toggle mientras el reproductor ya era el
  `audioCandidato` (caso normal: apagar y re-encender sin cambiar de audio), `marcarCandidato()`
  no hacía nada porque veía que el candidato no cambiaba, así que `actualizarAnclaje()` nunca se
  volvía a llamar y el anclaje no se reaplicaba hasta el siguiente scroll/play. El click del toggle
  ahora llama `actualizarAnclaje()` directo además de `marcarCandidato()`. Fixture local reutilizable
  (oculto, `activo=0`): curso `FIXTURE AUDIO STICKY - Curso prueba local` ID 33
  (slug `fixture-audio-sticky-local`), lección `FIXTURE AUDIO STICKY - Leccion prueba local` ID 76
  con un audio real embebido (`leccion_audios` ID 15, archivo de prueba de 30s generado con
  ffmpeg) y un Wizard fixture `FIXTURE AUDIO STICKY - Wizard prueba local` ID 32 vinculado a esa
  lección (para probar que abrir/cerrar el panel no afecta el anclaje). Se creó también un usuario
  de prueba nuevo `FIXTURE AUDIO STICKY` (`usuarios_perfil` ID 302, correo
  `fixture-audio-sticky-local@example.test`, rol admin, `es_prueba=1`) inscrito al curso fixture,
  en vez de reutilizar o modificar la contraseña de una cuenta real — los fixtures de likes/eventos
  recurrentes existentes (cursos/evento 31/32/51, evento 50) no tenían ninguna lección con audio
  embebido real en disco, así que no servían para este feature.
- Verificación end-to-end de "Grupos" con acceso a cursos/eventos por invitación (2026-11-08): se
  probó con Playwright contra el servidor local el flujo completo (admin crea grupo → marca curso →
  copia enlace de invitación → estudiante se une vía enlace → gana acceso real al curso/aparece en
  "Mis cursos" → admin quita al miembro → pierde el acceso → regenerar enlace invalida el token
  viejo → token inventado muestra error). El gate de acceso en `backend/auth.php`
  (`usuario_tiene_acceso_curso()`/`usuario_esta_inscrito_evento()` vía `usuario_tiene_acceso_por_grupo()`),
  `content/grupo_unirse.php` (unirse por token, mensajes de éxito/error, rotación de token) y la
  aparición en `panel/content/mis_cursos.php`/`mis_eventos.php` (solo accesibles vía
  `panel/dashboard.php?action=mis_cursos`/`mis_eventos`, no visitando el archivo directo) quedaron
  verificados y funcionan bien. Se encontraron 2 bugs bloqueantes en la UI de admin, reportados sin
  corregir (pendientes de que el usuario decida/aplique el fix):
  1. `backend/grupos.php` función `grupo_miembros()` (línea ~121) hace
     `SELECT up.id, up.username, up.email, ...` pero la tabla `usuarios_perfil` tiene las columnas
     `username_cache`/`email_cache`, no `username`/`email` — produce un error fatal
     `mysqli_sql_exception: Unknown column 'up.username'` (HTTP 500) cada vez que se abre
     `panel/admin/grupo_form.php?id=N` con un grupo ya existente (la llamada a `grupo_miembros()`
     corre siempre, incluso con 0 miembros), lo cual bloquea reabrir/editar cualquier grupo guardado.
  2. `panel/admin/grupo_form.php` no tiene un bloque que maneje `$_POST['accion'] === 'quitar_miembro'`
     (ese caso solo está manejado en `panel/admin/grupos.php`, líneas ~10-14) — el formulario de
     "Quitar" de la tabla de miembros en `grupo_form.php` (líneas ~128-134) no define `action=` en el
     `<form>`, así que el JS de `data-ajax-form` (`panel/admin/_footer.php` línea ~320) lo postea a
     `window.location.href` (la propia `grupo_form.php?id=N`), donde ningún `elseif` lo captura: no se
     llama `grupo_quitar_miembro()` y la respuesta no es JSON (rompe el `dataType:'json'` del AJAX).
     Sugerencia no aplicada: añadir un `elseif` para `quitar_miembro` en `grupo_form.php` (llamando
     `grupo_quitar_miembro()` y devolviendo el mismo JSON de redirect), o agregar `action="grupos.php"`
     explícito a ese `<form>` — pero esto último no bastaría solo, porque de todos modos el bug #1
     impide siquiera cargar la página con miembros para probarlo.
  El resto de la lógica (backend puro, gate de acceso, token, `grupo_unirse.php`) se verificó
  simulando en BD lo que el botón "Quitar"/"Regenerar enlace" habrían hecho, dado que el bug #1
  bloquea la UI antes de llegar a esos botones. Fixtures que quedaron en la BD local (reutilizables,
  no borrar): usuario `FIXTURE GRUPOS - Usuario estudiante` (`usuarios_perfil` ID 303, correo
  `fixture-grupos-local@example.test`, rol estudiante, password `FixtureGrupos2026!`) y el nuevo
  admin `FIXTURE GRUPOS - Admin` (`usuarios_perfil` ID 304, correo
  `fixture-grupos-admin-local@example.test`, rol admin, password `FixtureGruposAdmin2026!`, creado
  porque no se conocía la contraseña de ningún admin existente). El grupo de prueba creado durante
  la verificación (`FIXTURE GRUPOS - Grupo de prueba`, id 1) SÍ se borró al terminar, junto con sus
  filas de `grupo_usuarios`/`grupo_acceso_contenido`. El curso `fixture-likes-curso-local` (ID 31)
  se reactivó temporalmente (`activo=1`) para la prueba y se devolvió a `activo=0` al terminar.
- Verificación end-to-end de "PDFs de lección con carga diferida + nombre público editable" y
  "Mi proceso sin notas, con vista de solo lectura" (2026-11-08): ambas se probaron con Playwright
  contra el servidor local y pasaron todos los puntos sin bugs encontrados.
  - **PDFs con carga diferida** (`content/leccion.php` función `pf_hidratar_pdfs_embebidos()`,
    `assets/pf_editor.js` doble clic para renombrar, `backend/leccion_adjunto.php` nombre público en
    `Content-Disposition`): se subieron 2 PDFs a la lección 76 (curso 33) desde el editor admin, se
    renombró uno a "Guía versión móvil" vía doble clic + `prompt()`, se confirmó que el HTML guardado
    en `lecciones.contenido_texto` tiene `data-pdf-name="Guía versión móvil"`. Como estudiante, se
    confirmó que cargar `?action=leccion&id=76` NO dispara ninguna petición a
    `backend/leccion_adjunto.php` (0 peticiones observadas con `page.on("request")`), que aparecen 2
    tarjetas con botón "Mostrar documento", que al hacer clic en una SOLO esa dispara la petición y
    renderiza el PDF real (canvas con contenido, ancho/alto correctos, sin error), que el otro PDF no
    clickeado sigue sin pedirse, y que el header `Content-Disposition` de la descarga directa incluye
    el nombre público (`filename="Guía versión móvil.pdf"`, no el hash). Nota menor no bloqueante: ese
    header manda el nombre como UTF-8 crudo dentro de comillas (`filename="Guía..."`) en vez de
    percent-encoding/RFC 5987 (`filename*=UTF-8''...`) — funciona en navegadores modernos pero no es
    el formato más estándar; no se corrigió por no ser bug funcional.
  - **"Mi proceso" sin notas, con vista de solo lectura** (`panel/content/quiz_dinamico_resumen.php`,
    pestaña `?action=mis_quizzes`): se creó un proceso de prueba ("Cambio de prueba QA Feature B") y
    una acción dentro de él como estudiante (usuario 303). Se confirmó que la acción recién creada se
    muestra como texto de solo lectura con badge de estado y botón "Editar" (no como formulario), que
    al hacer clic "Editar" aparece el formulario con Acción/Estado/¿Fue efectiva?/Cancelar/Guardar y
    sin ningún campo de notas, que cambiar el estado a "Realizada" y guardar regresa automáticamente a
    la vista de solo lectura con el badge actualizado, y que "Cancelar" (tras escribir un cambio no
    guardado) regresa a la vista de solo lectura sin enviar nada y sin alterar el texto original.
    El proceso/acción de prueba se dejó en la BD (fixture inofensivo del usuario 303, mismo criterio
    que otros fixtures de esta sección: reutilizable, no se borró).
  - Fixtures reutilizados sin crear nuevos: curso 33 (`FIXTURE AUDIO STICKY - Curso prueba local`,
    reactivado `activo=1` solo durante la prueba y devuelto a `activo=0` al terminar), lección 76
    (`FIXTURE AUDIO STICKY - Leccion prueba local`, se le agregaron los 2 PDFs sin tocar su audio
    existente, `estado_publicacion` quedó en `publicado` igual que antes — se restauró manualmente
    tras un "Guardar borrador" intermedio que lo había dejado como `borrador`), usuarios 303/304
    (`fixture-grupos-local@example.test` / `fixture-grupos-admin-local@example.test`, ver entrada de
    Grupos arriba).

### 2026-11-08 — Tarjetas "Mis cursos" clickeables, "tipo de cuenta" en inactividad, "otorgada por" en membresías

  - **"Mis cursos" clickeable** (`panel/content/mis_cursos.php`): la tarjeta de curso (arriba de la
    página) solo tenía clickeables sus dos botones internos (Certificado / Comenzar); el resto de la
    tarjeta no reaccionaba, a diferencia de las tarjetas de "Explora el contenido" (abajo, en la misma
    página) que son 100% clickeables. Se adoptó el mismo patrón `pf-card-clicable` + `data-href` que ya
    usan `cursos_catalogo.php`/`eventos_catalogo.php`/`tienda_catalogo.php` en el sitio público — como
    esta pantalla del panel no incluye `content/scripts.php` (donde vive ese listener para el público),
    se agregó un listener delegado equivalente directamente en `mis_cursos.php`, con guardia
    `window.pfCardClicableListo` por si el fragmento se recarga vía AJAX sin recargar la página. Los dos
    botones internos (`<a>`) siguen navegando a su propio destino sin que el delegado los intercepte
    (mismo criterio que el patrón original: excluye clics sobre `a, button`). Verificado directamente
    (sin subagente) con Playwright: clic en el título de la tarjeta (zona sin botón) navega
    correctamente al curso.
  - **"Tipo de cuenta" en inactividad** (`panel/admin/inactividad.php?tipo=reales`): se interpretó como
    "Google vs contraseña" (`usuarios_perfil.google_id IS NOT NULL` → badge "Google", si no → badge
    "Contraseña") porque el filtro `?tipo=reales/prueba` ya cubre `es_prueba`, y no existe ninguna
    columna `tipo_cuenta` explícita — esta era la única interpretación con sentido no cubierta ya por la
    pantalla. Se agregó `google_id` al SELECT y una columna nueva "Tipo de cuenta" en la tabla (colspan
    del "sin resultados" actualizado de 6 a 7). Verificado: la columna carga con status 200 y muestra
    los badges correctamente.
  - **"Otorgada por" en membresías** (`panel/admin/membresias.php`): la columna `activada_por` de
    `membresia_suscripciones` ya existía y ya se llenaba en cada alta/confirmación manual
    (`activar_suscripcion_membresia()` en `backend/auth.php`), pero no se mostraba en ningún lado — solo
    faltaba el `LEFT JOIN usuarios_perfil admin ON admin.id = s.activada_por` y la columna en la tabla
    de "Suscripciones" (no en "Pendientes de confirmar", donde `activada_por` todavía es NULL por
    definición). Verificado end-to-end: se otorgó una membresía de prueba al usuario 303 vía
    `activar_suscripcion_membresia($conn, $suscripcionId, ..., 304, 'manual')` (simulando el flujo real
    del modal de admin) y se confirmó que la fila mostró "FIXTURE GRUPOS - Admin" en la columna nueva;
    el registro de prueba se borró después de confirmar (no es un fixture reutilizable, era solo ruido
    de la verificación).
  - Sin bugs encontrados en ninguno de los tres. Sin fixtures nuevos creados (se reutilizaron curso 33
    y usuarios 303/304 ya documentados arriba).

### 2026-11-08 — Verificación E2E del formulario de notificaciones con audiencia/canales/programación

  - Se verificó con Playwright (Python, Chromium, solo LOCAL) el formulario nuevo de
    `panel/admin/notificacion_difusion_form.php` (antes solo título/mensaje/enlace, ahora con bloques
    Qué/A quiénes/Dónde/Cuándo) y el backend nuevo `backend/notificaciones_programadas.php`
    (`notificaciones_programadas`, `notificacion_programada_crear()`,
    `notificaciones_enviar_segmentada_con_canales()`, `notificaciones_programadas_procesar_pendientes()`).
  - Cubierto y en PASS: presencia de los 4 bloques del form; toggle del `<select evento_id>` al cambiar
    audiencia a "inscritos" y de vuelta; validación "Elige al menos un canal" al desmarcar los 3
    checkboxes; envío inmediato (redirige a `?enviada=1&total=N`, aparece en "Notificaciones enviadas");
    envío programado (redirige a `?programada=1`, aparece en "Notificaciones programadas" en `pendiente`);
    el respaldo de `_header.php` (`notificaciones_programadas_procesar_pendientes()` en cada carga del
    panel admin) procesó correctamente filas vencidas (`enviar_en` forzado al pasado vía SQL) — pasaron a
    `enviada` con `total_destinatarios` correcto y el usuario 303 recibió la notificación en su bandeja;
    audiencia segmentada `inscritos` (evento 50 reactivado solo durante la prueba, devuelto a `activo=0`
    al terminar) notificó únicamente al usuario 303 (1 destinatario de 51 usuarios totales en la
    plataforma), no a los demás; botón "Cancelar" de una programada pendiente la pasa a `cancelada` y el
    botón deja de aparecer para esa fila; el endpoint `backend/cron_notificaciones_programadas.php` sin
    `?secreto=` responde 403 con `{"success":false,...}` (correcto — `CRON_NOTIFICACIONES_SECRETO` sigue
    en su placeholder `reemplazar_cron_notificaciones_secreto` en este entorno local, a propósito, no se
    configuró un secreto real para esta prueba).
  - Sin bugs encontrados. El único detalle notado (no un bug, documentado para quien lea el código): el
    handler jQuery del botón "Cancelar" en `notificaciones_config.php` usa `data-ajax="eliminar"` (quita
    la fila con fade, no navega) — no confundirlo con `data-ajax-form` (que sí navega via `redirect`), son
    dos convenciones jQuery distintas en `panel/admin/_footer.php` y una prueba automatizada que espere
    navegación tras ese clic en particular se queda esperando sin motivo.
  - Fixtures de notificaciones de prueba dejados intencionalmente en la BD local (criterio de esta
    sección: inofensivos, reutilizables, no se limpian): "Prueba N4 envío inmediato" (difusiones id 7 y 8,
    51 destinatarios cada una — se creó por duplicado al reintentar el script de prueba, ambas válidas,
    no se borró ninguna), "Prueba N5 programada" (`notificaciones_programadas` id 1 y 2, igualmente
    duplicada por el mismo reintento, ambas en estado `enviada`), "Prueba N7 inscritos evento50"
    (difusión id 11, 1 destinatario = usuario 303), "Prueba N8 cancelar programada"
    (`notificaciones_programadas` id 3, estado `cancelada`). Ninguna quedó en estado `pendiente` colgado.
    Reutilizados sin crear nuevos: usuarios 303/304 y evento 50 (`PRUEBA LOCAL · Evento recurrente`, ya
    documentado arriba, devuelto a `activo=0`).

### 2026-11-12 — Instrumento interactivo de lección

  - **Qué es**: un recorrido por páginas dentro de una lección (basado en el PDF «Más Honestidad»): texto,
    preguntas (texto corto, texto largo, opción única, lista de respuestas), condiciones, variables
    `{{nombre}}` e imagen de fondo con panel de preguntas superpuesto en 9 anclas (en móvil se apila).
  - **Datos**: `leccion_instrumentos` (1 documento JSON por lección, `activo`), `leccion_instrumento_respuestas`
    (valor JSON por campo y usuario), `leccion_instrumento_estado` (página actual, `completado_at`,
    `mi_proceso_at`). Esquema en `backend/leccion_instrumento.php` (`leccion_instrumento_asegurar_esquema`) y en
    `db/exportar_produccion.sql`. El documento es solo datos: el servidor elimina HTML y valida todo.
  - **Reglas del documento** (`leccion_instrumento_normalizar`): claves estables (`[a-z][a-z0-9_]`), generadas
    una vez por el constructor; condiciones solo hacia preguntas ANTERIORES (no hay ciclos posibles); variables
    solo usables en páginas posteriores a la que las define; imágenes solo de `uploads/leccion_instrumento/`.
    Un documento inválido bloquea el guardado de la lección completa con el mensaje «Instrumento interactivo: …».
  - **Admin**: colapsable «🧩 Instrumento interactivo» en `panel/admin/leccion_form.php`; constructor en
    `assets/leccion_instrumento_admin.js` que vuelca el JSON en el input oculto `instrumento_json`. Vacío =
    desactivado (no borra respuestas). Imagen: `backend/leccion_instrumento_imagen.php` (solo admin).
  - **Estudiante**: `content/_leccion_instrumento.php` + `assets/leccion_instrumento.js`, API
    `backend/leccion_instrumento_api.php` (acciones `estado`, `guardar` con `direccion` guardar|avanzar|anterior,
    `editar`, `mi_proceso`). El servidor decide la página siguiente y valida cada respuesta; autoguardado con
    reanudación (también entre dispositivos). Acceso = mismas reglas que la lección.
  - **Mi proceso**: si el admin mapea variables área/cambio/acciones, al terminar se ofrece agregar el resultado
    y SOLO se escribe tras confirmación explícita (`confirmar=1`) en `usuario_wizard_procesos`/`_acciones`
    (reutiliza el proceso si coincide área+cambio; no duplica acciones).
  - **Fixture local** (no copiar a remotos): instrumento `FIXTURE INSTRUMENTO - Más Honestidad` en la lección 76
    (curso 33, ver fixture de audio), con imagen de fondo renderizada del PDF. Se prueba con el estudiante 303
    (`fixture-grupos-local@example.test`), ya inscrito al curso 33; el admin 304 para el constructor.
  - **Verificado (Playwright, local)**: recorrido completo, requeridos, condición «Otra», condición «Puedo
    hacerla ahora», variables resueltas, imagen + ancla, apilado en móvil, reanudación, Mi proceso con
    confirmación y persistencia tras recargar; constructor carga/guarda con claves estables y rechaza un
    documento inválido sin cambiar lo guardado. Pruebas de servidor: HTML eliminado, ruta de imagen ajena,
    referencia hacia adelante, clave duplicada, tipo inventado, opción manipulada, lista excedida → rechazados.
  - **Limitaciones V1**: condiciones de una sola regla (sin Y/O); si el área es «Otra», Mi proceso recibe la
    etiqueta «Otra» (no el texto escrito aparte); sin vista de respuestas del instrumento en el panel admin.

### 2026-11-12 — Instrumento: estilo «cuaderno» y ejemplo del PDF «Más Honestidad»

  - El documento admite `estilo` (`simple`|`cuaderno`), `encabezado` y `pie`; cada página, `variante`
    (`normal`|`portada`) y `bloques` (parrafo con `enfasis`, titulo, subtitulo, cita con `etiqueta`, nota con
    `titulo`/`color` amarillo|verde, lista `numerada` o con viñetas, llamado, y `preguntas` = dónde van las
    preguntas). Campos: `ocultar_etiqueta` (queda accesible) e `inicio` (numerar una lista desde 3, 4…).
    Todo validado en `leccion_instrumento_bloques_validos()`; las variables `{{x}}` también valen en bloques.
  - Mi proceso: `area_detalle` (si el estudiante escribió su área, manda sobre «Otra») y `acciones` es ahora
    una LISTA de variables (p. ej. la lista 1–2 y su continuación 3–5). Documentos viejos con `acciones`
    como texto siguen funcionando (backend y constructor los convierten).
  - El constructor del admin edita todo lo anterior; guardar sin cambios conserva el documento idéntico
    (verificado). Logo de la cabecera: `assets/img/instrumento_logo_arjuna.png` (recortado del PDF).
  - Ejemplo en pruebas (`retoarju_pruebas`): curso oculto «EJEMPLO · No más vueltas — Instrumento» (ID 38,
    slug `ejemplo-instrumento-mas-honestidad`, activo=0), lección 27 con vista previa, 15 páginas. Creado con
    script temporal (borrado). La portada se subió aparte a `uploads/leccion_instrumento/` (uploads no se
    despliega). Local: el mismo ejemplo está en la lección 76. NO copiar a producción como fixture.

### 2026-11-15 — Instrumento: modo presentación (páginas sincronizadas con audio o YouTube)

  - Pedido del cliente: que el instrumento avance solo con el tiempo del audio/video de la lección, para que
    el estudiante no tenga que pasar páginas ni buscar dónde escribir. Decisiones del usuario: fuente = audio
    protegido o YouTube (elegible por instrumento); pausa SOLO si hay obligatorias sin responder; reproductor
    fijo + instrumento (el audio ya se ancla bajo el navbar; YouTube flota en una esquina).
  - Documento: `sincronia` = `{fuente: audio|youtube, id}` (id de `leccion_audios` o id de video) y en cada
    página `inicio_seg` (int|null; estrictamente creciente; null = comparte el tramo de la página anterior).
    Con sincronía se exige al menos una página con momento. Sin cambios de esquema SQL.
  - API: `guardar` con `direccion=ir` + `destino_key` (solo si el instrumento tiene sincronía). Hacia adelante
    guarda lo escrito y exige las obligatorias de la página actual (422 `detenido`); si el salto deja atrás una
    página visible con obligatorias vacías, se detiene en ella (`detenido_en`). Hacia atrás siempre. Nunca marca
    completado (eso sigue siendo «Terminar»). Helper: `leccion_instrumento_destino_por_tiempo()`.
  - Cliente (`leccion_instrumento.js` v3): adaptadores de audio (`.pf-audio-player[data-audio-id]`, usa
    `data-salto-pendiente` si aún no cargó) y YouTube (añade `enablejsapi=1` al iframe y carga iframe_api).
    Pausa al FINAL del tramo (seek a inicio_siguiente−0.6 s) con «Continuar ▶»; Siguiente/Anterior mueven el
    medio al minuto de la página; si el estudiante está tecleando, el cambio espera ~2.5 s.
  - Constructor (v4): selector «Modo presentación» que lee audios/videos del editor en vivo
    (`#editorContenidoTexto`, ya no es Quill: `.pf-editor-superficie`) y campo «⏱ aparece en (mm:ss)» por página.
    Ojo: el formulario de lección tiene AUTOGUARDADO; cambiar el selector se guarda solo.
  - Verificado local: lección 76 (audio 15, 30 s, páginas cada 2 s) — 20 comprobaciones Playwright (avance,
    pausa por obligatoria, Continuar reanuda, salto hacia adelante regresa a la obligatoria, retroceso,
    Siguiente/Anterior alinean el audio, recarga); YouTube real con instrumento temporal en lección 4 (borrado);
    regresión del ejemplo sin sincronía (15 páginas) OK. La lección 76 local queda con la sincronía activada.

### 2026-11-15 — Instrumento: narrador con guion (voz de Asistente Arjuna)

  - Tercer modo de presentación (además de audio protegido y YouTube): `sincronia = {fuente: 'narrador', guion}`.
    El guion es texto libre con etiquetas `[página N]` (cambia a esa página; en orden creciente; acepta
    «pagina», mayúsculas y «[página: N]») y `[pausa N]` (1–600 s). Sin variables `{{…}}` (la voz se genera
    una vez para todos). Máx. 30 000 caracteres, 4000 por tramo, 120 tramos. Parser:
    `leccion_instrumento_guion_parsear()` (mismo criterio en el constructor, `leerGuion()`).
  - Voz: `asistente_arjuna_audio_cacheado()` con la config global de Asistente Arjuna (OpenAI
    gpt-4o-mini-tts, caché `uploads/asistente_arjuna_voz/<md5>.mp3`). El estudiante pide cada tramo con la
    acción `narracion` (n = índice) de `leccion_instrumento_api.php`; el admin escucha/pregenera con
    `backend/leccion_instrumento_narracion.php` (solo admin). Escuchar en el admin deja el audio en caché.
  - Cliente: `medioNarrador()` — su «tiempo» es la posición en la lista de pasos; la línea de páginas usa el
    índice del paso de cada `[página N]`, así reutiliza toda la lógica de sincronía (ir/detenido/alinear).
    En una etiqueta de página espera al servidor; si la página está oculta por condición, salta lo que el
    guion dice de ella. Respaldo cada 500 ms por si el estudiante llegó por su cuenta.
  - Constructor (v5): opción «Narrador con guion», botón «Armar guion con el texto de las páginas»
    (pausa 15 s en páginas con preguntas, 2 s en las demás), revisión en vivo con errores y ▶ por tramo.
  - Verificado local con voz real (lección 76): avance solo, pausa por obligatoria y «Continuar», página
    oculta saltada, Anterior + play lee esa sección; constructor (carga, escuchar, guardar idéntico, guion
    inválido rechazado, armar guion). Regresión del modo audio grabado OK.

### 2026-11-17 — Instrumento desplegado a PRODUCCIÓN

  - Con autorización del usuario se subieron a producción (public_html) los 10 archivos de los commits
    10e9553, 4ad3369, 15377a1 y 28c915f (instrumento, cuaderno, sincronía audio/YouTube, narrador). Antes se
    verificó que en producción `content/leccion.php` y `panel/admin/leccion_form.php` eran idénticos a eb02a7b
    (no se arrastraron otros cambios) y que existen sus dependencias (wizard_procesos, asistente_arjuna,
    wizard_ia, uploads, quiz_dinamico_narracion). Las tablas `leccion_instrumento*` se crean solas al primer
    uso (verificado: lecciones de producción cargan sin errores). Los ejemplos (curso 38, lecciones 27/28/30)
    existen solo en pruebas; NO se copiaron a producción.

### 2026-11-17 — Audio protegido: adelantar / retomar / reanudar (bug reportado por usuarios)

  - Causa: el nginx del hosting (delante de Apache) QUITA la cabecera Range antes de llegar a PHP y solo
    aplica rangos a respuestas que guarda en su caché (respuestas sin sesión/cookie/no-cache). El audio
    protegido nunca era «buscable»: clic en la barra no funcionaba, la posición guardada (audio_progreso, que
    ya existía) no se podía retomar y tras una pausa larga volvía al inicio. En local no se ve (Apache sí da 206).
  - Fix (`backend/audio_stream.php`): tras validar acceso, 302 a `uploads/audio_temporal/<128 bits>/<id>.<ext>`
    (enlace duro o copia; `link()` puede estar deshabilitada → try/catch), vida 12 h, reutilizado en la sesión,
    limpieza de vencidos en cada petición. `?directo=1` o cualquier fallo → envío por PHP como antes.
    Trade-off aceptado: quien tenga la URL temporal puede descargar el audio durante su vigencia.
  - `content/leccion.php`: aviso «Te quedaste en m:ss» + marca en la barra + «Empezar desde el inicio»;
    botones ±30 s; clic en la barra antes de play; si el enlace falla a media escucha, se pide otro y se
    retoma en el mismo segundo. Verificado con Playwright en local y en pruebas (nginx real); en producción
    206 confirmado con curl.

### 2026-11-17 — Recuperar lo escrito cuando la sesión se cierra (commit ee3137a, pruebas + producción)

  - `content/session_watch.js` (v2) guarda en localStorage (`pfBorradores:<usuario>`, por página) lo que se
    escribe en inputs de texto/textarea (excluye contraseñas, tokens, búsquedas, login y editores PfEditor —
    el foro ya tiene `conectarBorradorLocal` y el admin de lecciones autoguardado al servidor). Solo restaura
    si la sesión se cerró en medio: detectada por el sondeo (también al volver a la pestaña) o porque la huella
    de sesión (`data-sesion`, hash del session_id) cambió desde que se escribió/envió. Restaura solo si el campo
    está vacío o el borrador continúa lo que ya hay, y dispara input/change (Wizards e instrumento lo guardan).
    Salir normal / enviar con la misma sesión → se descarta; logout manual → se borra todo; vida 12 h.
  - Atributos `data-usuario`/`data-sesion` vienen de `backend/sesion_borradores.php` (NO en auth.php a propósito:
    no se pudo comparar la copia de producción de auth.php). Incluido en los 4 layouts que cargan session_watch.

### 2026-11-19 — Narrador: cada audio se genera una vez y queda guardado (commit 5e5ba97, pruebas + producción)

  - Motivo: en producción la clave del proveedor de voz está vencida y el narrador de M1 «Más Honestidad»
    no sonaba; además la caché anterior dependía de texto+voz y la generaba el primer estudiante que la pedía.
  - `backend/narracion_voz.php`: almacén permanente `uploads/narraciones_voz/<sha1(texto normalizado)>.mp3`,
    independiente de la voz configurada. `narracion_voz_estado()` solo lee (y migra sin IA lo que ya estaba en
    `uploads/asistente_arjuna_voz/` con la config actual); `narracion_voz_generar()` llama a la IA solo si falta
    o si se pide regenerar. El ESTUDIANTE nunca genera: la acción `narracion` devuelve 404 `pendiente` y el
    cliente salta ese tramo sin detenerse (avisa una vez).
  - Editor: estado por tramo (Guardado/Pendiente), «Generar N pendientes» (uno por uno, se detiene en el primer
    error, p. ej. clave vencida) y «Regenerar» con confirmación.
  - Pendiente en producción: cuando se renueve la clave, abrir la lección de M1 y pulsar «Generar 15 pendientes»
    una vez. Los Wizards siguen con la caché anterior (texto+voz, generación al vuelo).
  - 2026-11-19: con autorización del usuario se copiaron a producción los 15 audios de pruebas (lección 30) para
    M1 «Más Honestidad» (producción, lección 57): los 15 tramos tenían texto idéntico (mismo sha1). Voz de pruebas
    (alloy, 1.00, didáctico). Verificado: «listos 15 de 15» en producción. Scripts temporales de solo lectura,
    borrados. La clave OpenAI de producción sigue vencida (vive en el servidor: backend/config.local.php o
    firebase-private/openai-wizard.env fuera del DocumentRoot; nunca en git).
  - 2026-11-19 (resuelto): la causa del «clave vencida» en producción era que producción NO define
    OPENAI_API_KEY en su config.local.php y caía al archivo compartido `~/firebase-private/openai-wizard.env`,
    que tenía una clave de cuenta de servicio (sk-svcacct-…) VENCIDA. Pruebas usaba otra (sk-proj-…, la del .env
    local, activa) desde su config.local.php. Con autorización del usuario se reemplazó solo la línea
    OPENAI_API_KEY de ese .env por la activa (respaldo: `firebase-private/openai-wizard.env.respaldo-20261119`).
    Verificado en producción: /v1/models 200 y voz 200. Ojo: ese archivo está en la cuenta compartida; hoy solo
    lo usa producción porque pruebas lo sobrescribe con su config.local.php.

### 2026-11-20 — Bug de foco al escribir, editor con instrumento desactivado, narrador en producción (commit f417535)

  - Foco: el autoguardado (800 ms) llamaba a aplicarEstado → pintar() y reemplazaba el input; el estudiante
    perdía el foco tras la primera letra. Ahora `aplicarEstadoAutoguardado()` no redibuja si la página y las
    preguntas visibles (`estructuraDe()`) no cambian, conserva lo escrito durante el guardado, y `pintarPagina()`
    restaura foco y cursor cuando sí redibuja. Verificado con Playwright a 1000/300/50 ms entre letras.
  - Editor: un instrumento con activo=0 se mostraba vacío y reactivarlo lo reemplazaba por uno vacío. Ahora
    `instrumentoInicial` siempre trae el documento, `data-activo` fija el interruptor y el form envía
    `instrumento_activo`; `leccion_instrumento_guardar_admin(..., $activo)` guarda el doc desactivado.
  - Narrador: desbloqueo de audio (silencio de 0,15 s en el mismo toque) para iPhone/iPad; se ignora su `ended`.
  - Producción: «Más Honestidad» (lección 57) tenía guion reescrito hoy (0/15 audios) y el instrumento
    desactivado; también «Intención Más Clara» (58). Se generaron los 15 tramos de la 57 (voz alloy 1.00
    didáctico, la configurada en producción). Los instrumentos 57 y 58 siguen DESACTIVADOS (decisión del admin).

## 2026-11-20 — Editor del instrumento: páginas como acordeón (commit d9fffd3)
- `assets/leccion_instrumento_admin.js` (?v=8 en `leccion_form.php`): cada página del constructor es un `accordion-item` de Bootstrap. La cabecera muestra «Página N», el título y un resumen (preguntas, bloques, portada, condicional, minuto); ↑ ↓ Quitar quedan fuera del botón de abrir/cerrar.
- El estado abierto/cerrado vive en `paginasAbiertas` (referencias a los objetos de página), así sobrevive a `render()` y a mover páginas. Abrir/cerrar NO llama a `render()`. Una página nueva se abre sola. Hay botones «Abrir todas»/«Cerrar todas».
- El título y el minuto se editan dentro del cuerpo. Escribir el título actualiza la cabecera en vivo (`data-resumen-titulo`) sin redibujar.
- Probado con Playwright: el JSON queda intacto al abrir y cerrar o al subir y bajar páginas, y se ve bien a 1280 px y a 400 px.

## 2026-11-20 — Instrumento: editor enriquecido por página (commit f30ca7b)
- Cada página tiene `html`, editado con PfEditor (`assets/pf_editor.js`, contexto admin; capacidades: tamaño/alineación, color, deshacer; imágenes por `quill_imagen_subir.php`). Sin video, audio, adjuntos ni colapsables, por decisión del usuario: «Formato + imágenes» y «Un editor por página».
- Botones de estilo junto al editor: Normal, Título (`h3.pf-instr-titulo`), Subtítulo (`h4`), Destacado, Llamado, Etiqueta/píldora (`span.pf-instr-cita-etiqueta`), Cita (`blockquote`), Nota amarilla y verde (`p.pf-instr-nota[-verde]`). «Aquí van las preguntas» inserta `<p class="pf-instr-marca-preguntas">[preguntas]</p>`; sin la marca, las preguntas van al final.
- Servidor (`backend/leccion_instrumento.php`):
  - `leccion_instrumento_html_limpio()` es una lista blanca con DOMDocument: etiquetas de texto, listas, `a` (http/https/mailto), `img` (http/https o ruta absoluta; sin `data:`), estilos solo tipográficos y clases `pf-instr-*` o `ql-align-*`.
  - Si `html` trae contenido, se ignoran `bloques` y `texto`.
  - El estado del estudiante manda `html_antes` y `html_despues`, partidos en la marca. Las `{{variables}}` se resuelven con `htmlspecialchars` + `nl2br` (parámetro `$comoHtml` de `leccion_instrumento_resolver_texto`).
- Migración: el admin JS convierte al cargar las páginas con bloques a HTML con las mismas clases (`bloquesAHtml`). En la BD quedan convertidas solo cuando se guarda la lección; mientras tanto el estudiante las sigue viendo por la ruta antigua de bloques, que se conserva.
- Estilos compartidos entre la vista y el editor: `assets/leccion_instrumento_html.css`, clase `.pf-instr-html`.
- Los editores se crean al abrir cada página del acordeón y se reutilizan entre `render()` (WeakMap `editores`). No se guarda mientras haya una imagen subiéndose.
- «Armar guion» extrae el texto del HTML; cada `<br>` es una frase aparte, terminada en punto.
- Probado con Playwright:
  - Las 15 páginas se ven casi idénticas antes y después de convertirlas.
  - Una respuesta del estudiante con `<img onerror>` se muestra como texto.
  - Los estilos, las negritas y la variable se guardan y se ven bien.

## 2026-11-21 — Instrumento: variables de lista como lista, PDF descargable, «Ir a Mi proceso» y «Llenar uno nuevo»
- **Listas**: `leccion_instrumento_resolver_texto($texto, $doc, $valores, $modo)` ahora acepta modo `'texto'` (coma; etiquetas/títulos), `'lineas'` (renglones «• …», textos de bloques) y `'html'` (`<ul>` escapado; un `<p>{{var}}</p>` solo se reemplaza por la lista). `true` sigue valiendo `'html'`. Bloques del formato anterior: `leccion_instrumento_bloques_resueltos()` convierte un párrafo que solo tiene `{{lista}}` en bloque `lista`.
- **PDF**: `backend/leccion_instrumento_pdf.php?leccion_id=N` — vista imprimible (estilo cuaderno, todas las páginas visibles con las respuestas del estudiante); botón «Descargar PDF» = `window.print()` → Guardar como PDF. Sin librerías de servidor.
- **Pantalla de completado** (`assets/leccion_instrumento.js` v=8): botones Editar · Ir a Mi proceso (solo si ya se agregó; enlaza `panel/dashboard.php?action=mis_quizzes#proceso-ID`, ancla nueva en `quiz_dinamico_resumen.php`) · Descargar PDF · Llenar uno nuevo.
- **«Llenar uno nuevo»**: acción API `nuevo` (requiere completado + `confirmar=1`), `leccion_instrumento_reiniciar()` borra respuestas y resetea estado (incl. `mi_proceso_at`); lo ya agregado a Mi proceso se conserva. Confirmación en la página, no `confirm()`.

## 2026-11-24 — Mi Proceso nuevo (wireframe v4 de Srivas) + cambio activo y «para qué» en instrumentos (SOLO pruebas)
- **Datos** (`backend/wizard_procesos.php`, se auto-migran con `wizard_procesos_asegurar_esquema`): `usuario_wizard_procesos` + `avance`, `conveniencia`, `origen_foco`, `origen_foco_nota`, `contexto`, `origen`; estado + `soltado`. Acciones: estado + `en_consideracion`, efectividad + `negativa`. Tablas nuevas `usuario_wizard_areas` (satisfacción por área, clave = sha256 del área normalizada) y `usuario_wizard_procesos_historial`. Etiquetas en `wizard_procesos_opciones()/wizard_procesos_etiqueta()`. `motivacion` = «para qué».
- **Vista** `panel/content/_mi_proceso.php` (incluida desde `quiz_dinamico_resumen.php`): lista (`?action=mis_quizzes`, filtro por área, ⋮ acciones rápidas avance/conveniencia), área (`&area=`), detalle (`&cambio=ID`: métricas, para qué, contexto/origen, acciones con estado+efecto autoguardados, historial). «Mis Wizards» queda debajo de la lista. Guardado: `backend/wizard_proceso_guardar.php` (operaciones crear_proceso, actualizar_proceso, valor_rapido, actualizar_origen, valorar_area, renombrar_area, crear_accion, actualizar_accion parcial).
- **Instrumento**: página con `cambio_activo: {selector, fija}` muestra la tarjeta del cambio activo antes de las preguntas (desplegable para elegir otro o registrar uno nuevo; API `elegir_cambio` / `crear_cambio`). Cambio activo = `leccion_instrumento_estado.proceso_activo_id` o, si no hay, el último editado (`wizard_procesos_ultimo_editado`). Campo de texto con `mi_proceso_destino: 'para_que'` lee/escribe `motivacion` del cambio activo (cada cambio conserva el suyo). Variables reservadas `{{mp_cambio}} {{mp_area}} {{mp_para_que}} {{mp_acciones}} {{mp_avance}} {{mp_conveniencia}}` (prefijo `mp_` prohibido para variables propias); el editor tiene menú «Insertar variable». Ver `leccion_instrumento_mp_contexto()` / `leccion_instrumento_aplicar_mp()`.
- «Ir a Mi proceso» del instrumento ahora abre el detalle del cambio (`&cambio=ID`).

## 2026-11-27 — PageSpeed móvil daba NO_FCP (commits 60d038a, de3e99d; pruebas + producción)
- `body.pf-body` tenía `animation: pfFadeIn` desde `opacity:0`. Si el navegador no avanza la animación (pestaña en segundo plano / Lighthouse de PageSpeed), la página "no pinta nada" → NO_FCP y todas las categorías en Error. Se quitó la animación del body (platform.css).
- OJO: el nginx del hosting cachea los .css por URL completa; cambiar el archivo sin subir `?v=` no llega. Se subió solo la portada (`index.php`) a `platform.css?v=3.29`; las demás plantillas siguen en v=3.28 con la copia vieja en caché hasta que se suba su versión.
- Lighthouse 13.6 local (perfil móvil) contra arjuna.mx: 0.74, FCP 3.1 s, LCP 5.4 s. Pendientes de rendimiento: banner.jpg 277 KB, logo GIF de Krishna West 248 KB, CSS que bloquea el render (Bootstrap + bootstrap-icons + platform.css 100 KB).

## 2026-11-27 — Portada: rendimiento/accesibilidad/SEO (commit d30d039; pruebas + producción)
- Imágenes WebP: banner-720/1200.webp (srcset + preload + fetchpriority; banner.jpg se conserva solo para og:image), team-N-192.webp, logo Krishna West 96px webp en el footer (antes GIF 248 KB). 530 KB → ~70 KB.
- Bugs reales de contraste: títulos «Vivir el próximo Reto Arjuna» y «¿Buscas el próximo Reto Arjuna?» eran invisibles (`.pf-body h3` / `--pf-ink` gana a reglas de igual especificidad). Botones naranjas #f7931e con texto #1d1d1d. Números decorativos `.pf-path-number` ahora vía `::before{content:attr(data-n)}`.
- `<main>` en la portada, alt del logo del navbar, preconnect + bootstrap-icons sin bloquear render, platform.css?v=3.30 en la portada.
- `.htaccess`: mod_expires (imágenes 30 días, fuentes 1 año, CSS/JS 7 días).
- robots.txt nuevo (antes la ruta caía en index.php → 273 errores SEO). OJO: `scripts/deploy_ftp.sh` omite todos los *.txt a propósito; robots.txt se subió a mano por FTP. En pruebas hay un robots.txt distinto (`Disallow: /`) que NO está en el repo.
- Lighthouse móvil prod: 88-89 rendimiento, 100 accesibilidad/buenas prácticas/SEO, LCP 5.4 → 3.2 s. Pendiente mayor: CSS que bloquea render (Bootstrap + platform.css 100 KB, mucho sin usar en la portada).

## 2026-11-27 — Agentic Browsing 100 (commit 467bd9b; pruebas + producción)
- `llms.txt` en la raíz (Markdown con H1 y enlaces a las secciones públicas). Se sube a mano por FTP (deploy_ftp.sh omite *.txt). Si cambian secciones/URLs públicas, actualizarlo.
- `.htaccess`: todo lo que no exista bajo `/.well-known/` responde 404 (antes la regla heredada de WordPress devolvía la portada con 200 → «ARD manifest is invalid»). No hay manifiesto ARD porque Arjuna no publica agentes de IA; con 404 la auditoría queda «no aplica».

## 2026-11-27 — Mi Proceso v2.3 (wireframe de Srivas): menú de acciones con fecha/hora, calendario, componentes en el instrumento (SOLO pruebas)
- **Acciones**: `usuario_wizard_acciones` + `tipo` (tarea/evento), `fecha` DATE, `hora` TIME (auto-migra). Detalle del cambio (`panel/content/_mi_proceso.php`): «para qué» editable en línea (op `actualizar_para_que`), tabla «Menú de acciones para participar» (nombre → fila de edición completa con tipo/fecha/hora/efecto; celda de fecha → selector propio tipo Notion que se monta en `<body>` para no quedar recortado por `.table-responsive`; estado en línea), valoraciones (satisfacción del área, avance, conveniencia, estado del proceso — `valor_rapido` ahora acepta `estado`) y contexto/historial plegables; lateral «Agenda de acciones».
- **Calendario**: `?action=mis_quizzes&vista=calendario[&mes=AAAA-MM]`. `backend/mi_proceso_ics.php?accion_id=N|todas=1` (horas en UTC; sin hora = todo el día). Google Calendar = enlace de plantilla (`wizard_procesos_google_calendar_url`), sin sincronización.
- Historial: reprogramar la misma acción dentro de 2 min reemplaza la línea anterior (día + hora = una sola línea).
- **Instrumento**: `cambio_activo` ahora `{selector, fija, areas, acciones}`. Componente «Áreas» filtra la lista de cambios (solo cliente); «Acciones» guarda `leccion_instrumento_estado.accion_elegida_id` (API `elegir_accion`; se limpia al cambiar de cambio). Variables nuevas: `mp_estado`, `mp_satisfaccion_area`, `mp_proxima_accion`, `mp_fecha_proxima_accion`, `mp_accion_elegida`. Editor: menú «Insertar componente de Mi Proceso» además de «Insertar variable».
- Tarjeta fija: `.pf-cuaderno` y `.pf-leccion-card` tenían `overflow:hidden`, que anula `position:sticky` (nunca se quedaba fija). Ahora `overflow: clip`; solo la tarjeta es fija (desplegable y acciones van debajo), en celular se compacta al pegarse y se recoloca bajo el menú al terminar el scroll.

## 2026-11-29 — Landings: botón «Borde a borde» (widescreen) en las herramientas de imagen (pruebas + producción)
- La función ya existía pero a nivel de sección: sección con «Todo el ancho» (`landing-ancho-completo`) → en la landing publicada sus imágenes directas (o en p/figure/h1-3) van al 100 % sin márgenes (`backend/landing_dinamica.php`). No se encontraba porque estaba en la barra de Sección y el editor no lo mostraba.
- `panel/admin/landing_form.php`: botón «Borde a borde» en la barra de Imagen (activa «Todo el ancho» en su sección y limpia width/height/márgenes/radio en línea que lo impedían; avisa si la imagen no está en una sección o está dentro de columnas/tarjetas). La opción de sección ahora dice «Todo el ancho (imágenes de borde a borde)» y el editor previsualiza el resultado.
- (2026-11-29, mismo día) Botones de landing: selector «Forma» (Redondeado/Píldora/Cuadrado) en la barra de Botón (border-radius en línea). `landing_limpiar_html_editor()` ahora quita al guardar los restos de la extensión Dark Reader (`data-darkreader-*`, `--darkreader-*`) y la clase de selección del editor `pf-seleccionado`, que estaban quedando guardados en la landing «No más vueltas». La píldora del temporizador sí se dibujaba bien (verificado publicado y en editor, Chromium escritorio/móvil).

## 2026-11-30 — Landings: forma de avisos flotantes también en línea
- Reporte: en el navegador del cliente el círculo salía cuadrado y la píldora como rectángulo redondeado (no reproducible en Chromium/Firefox; el HTML guardado tenía restos de Dark Reader).
- Ahora la forma no depende solo de la regla CSS `[data-forma]`: el editor (`landing_form.php`, `RADIO_FORMA`/`formaTemporizadores()`, al cargar, al cambiar forma y al guardar) escribe `border-radius` en línea, y el render público (`landing_dinamica.php`) lo aplica por JS a lo ya publicado.
- `content/landing.php` (landings HTML) ahora también tiene las reglas de forma.

## 2026-11-30 — Métricas propias + tráfico de Matomo en el admin
- Nueva sección **Métricas** (`panel/admin/metricas.php`, en `_herramientas.php`): Resumen (visitas, registros, activos, ventas, ingresos vs periodo anterior + gráfica diaria), Ventas por landing, Avance en cursos (empezaron/terminaron/«se quedan en»), Constancia (activos 1/7/30 días + cohortes semanales), Mi Proceso e instrumentos, Tráfico web (Matomo).
- `backend/metricas.php`: consultas; excluye admins y `es_prueba`. Datos nuevos: `usuarios_perfil.registro_origen` ('landing:slug') y `registro_utm`, guardados al crear cuenta (`registro_back.php`, `google_auth.php`) desde `?volver=` o la última landing vista sin sesión (`content/landing.php` → `metricas_recordar_landing`). Tabla `usuario_actividad_diaria` (1 escritura/día/sesión desde `auth.php`). Esquema auto-migrado + `exportar_produccion.sql` actualizado.
- `backend/matomo.php`: `matomo_api_lote()` lee el API de Matomo servidor→servidor (API.getBulkRequest, token por POST, caché 10 min en tmp). Requiere `MATOMO_TOKEN` (solo lectura) en `config.local.php`; sin él, la sección de tráfico muestra un aviso y lo demás funciona.
- 2026-11-30: En producción ya está `MATOMO_TOKEN` en `config.local.php` (usuario Matomo `panel_metricas`, acceso «view» al sitio 1, token secure_only). Se creó con un script de un solo uso subido por FTP y borrado al terminar; el token nunca salió del servidor. Ojo: Matomo guarda los valores de `config.ini.php` con entidades HTML (`html_entity_decode` al leerlos). En pruebas no hay token (su MATOMO_URL apunta a localhost).
- 2026-11-30: Pruebas ya no apunta a localhost: usa el Matomo de producción con su PROPIO sitio (idsite 2, «Reto Arjuna (pruebas)»), con MATOMO_URL `//arjuna.mx/matomo/`, MATOMO_SITE_ID 2 y el mismo token de solo lectura (`panel_metricas` tiene «view» en sitios 1 y 2). Producción sigue en el sitio 1; los datos no se mezclan.
- 2026-11-30: Dos trampas del hosting con el API de Matomo: (1) llamar por https siempre (por http hay 301 y el POST pierde el token → 403); (2) el firewall devuelve 403 a cualquier petición con `filter_pattern` — filtrar en PHP en su lugar.

## 2026-11-30 — Botón «Compartir» (landings, tarjetas y detalle)
- Componente único `content/_compartir.php` (`pf_compartir_boton`, `pf_compartir_ruta`, `pf_compartir_bloque_landing`, `pf_utm_actuales`) + `assets/compartir.js` (cargado en `content/head.php`). En pantallas táctiles usa `navigator.share`; si no, dropdown Bootstrap con WhatsApp, Facebook, X, Telegram, correo y «Copiar enlace». Los listeners van en captura sobre `window` (Bootstrap delega en captura sobre document).
- Dónde: tarjetas de cursos/eventos/tienda (ícono sobre la portada, dropdown con `strategy:fixed` para no recortarse), detalle de curso/evento/producto (junto a «Me gusta») y landings (bloque al final, o donde el admin ponga `[compartir]`; botón «Compartir» en la barra del editor).
- Cursos/eventos con landing activa comparten la landing. La redirección curso/evento → landing ahora conserva `utm_*`.
- Cada enlace lleva `utm_source=<red>&utm_medium=compartir&utm_campaign=<slug>`; `metricas_recordar_utm()` (head.php) guarda el UTM de visitantes sin sesión en cualquier página → `registro_utm`. Nueva tabla en Métricas: «Registros por red o enlace compartido».

## 2026-11-30 — Horarios en la zona horaria de quien visita (eventos en línea)
- `backend/hora_local.php`: `pf_hora_local($fecha, 'fecha_hora'|'fecha'|'hora', $fin)` imprime `<time class="pf-hora-local" datetime="ISO con desfase CDMX">` con texto de respaldo en hora CDMX; `pf_hora_reemplazar_variables()` convierte `[hora:AAAA-MM-DD HH:MM]` o `[hora:AAAA-MM-DD HH:MM-HH:MM]`.
- `assets/hora_local.js` (head.php): con Intl reescribe a la zona del navegador: «…22:00 (tu hora · Buenos Aires) · 19:00 en Ciudad de México», avisa si en CDMX cae en otro día; sin cambio si la hora coincide con CDMX.
- Aplicado solo a eventos `online` (presenciales siguen en hora local del lugar): detalle de evento, catálogo de eventos, variables `[fecha_inicio]`/`[fecha_fin]` de landings dinámicas, y `[hora:...]` en cualquier landing (content/landing.php). Editor de landings: selector de fecha + «Insertar hora».
- 2026-11-30: Compartir + «Promueve y gana»: con sesión y programa de comisiones activo, todos los enlaces del botón Compartir llevan `ref=<código del promotor>` (mismo código que Mi espacio → Promueve y gana; `pf_compartir_codigo_promotor()` usa `comisiones_obtener_o_crear_promotor`). El menú muestra «Incluye tu código de Promueve y gana» con enlace a esa sección. El ref se captura en index.php antes de cualquier redirección (cookie firmada `arjuna_ref`).

## 2026-11-30 — Landings: «Borde a borde» ahora es solo de la imagen (pruebas + producción)
- Antes el botón activaba «Todo el ancho» en la sección: el texto también perdía sus márgenes y había que poner la imagen en una sección propia (con su relleno vertical grande).
- Ahora el botón de la barra de Imagen alterna la clase `landing-img-borde` en la `<img>`; la sección no se toca. Vuelve a pulsar («Quitar borde a borde») para devolverla a los márgenes.
- CSS (público en `backend/landing_dinamica.php`, editor en `panel/admin/landing_form.php`): `.pf-landing-dinamica` / `.pf-editor-superficie` son `container-type:inline-size`; la imagen marcada mide `100cqw` con margen `calc(50% - 50cqw)` (no usa `100vw`, así no suma la barra de desplazamiento). Requiere que el padre esté centrado: imagen directa en la sección o en p/figure/h/div directo (no columnas ni tarjetas, el botón avisa).
- Medido con el CSS real: a 1440 px imagen 1440 y texto 1100 centrado; a 390 px imagen 390; `scrollWidth === clientWidth`.
- La opción de sección «Todo el ancho» sigue existiendo (ahora «sin márgenes laterales») y lo ya publicado con ella se ve igual.

## 2026-11-30 — Landings: «Todo el ancho» de sección ya no quita márgenes al texto (pruebas + producción)
- Secciones con `landing-ancho-completo` (creadas con el comportamiento viejo): sus hijos ahora tienen `max-width:1100px` centrado (900 en el editor) y la sección conserva su relleno lateral; solo las imágenes directas (o dentro de p/figure/h1-h3 directos) salen a `100cqw` con margen `calc(50% - 50cqw)`, igual que `landing-img-borde`.
- Medido con Playwright: 1440 px → texto 1100 centrado, imagen 1440; 390 px → texto 358 (16 px de margen), imagen 390; sin scroll horizontal.
- Opción renombrada a «Todo el ancho (todas sus imágenes de borde a borde)».

## 2026-11-30 — Editor de landings: Shift+Enter para salir de bloques, recorte con borde a borde, texto sobre imagen (pruebas + producción)
- `panel/admin/landing_form.php`: keydown en captura sobre la superficie: Shift+Enter (o Ctrl/Cmd+Enter fuera de colapsables) dentro de `.landing-grid-tarjetas/.landing-columnas/.landing-tabla-wrap/.landing-sobre-imagen` sale del bloque más externo y deja el cursor en un `<p>` debajo (reutiliza uno vacío si ya existe).
- Recorte: `img.landing-img-borde` ya no fuerza `height:auto!important` (público y editor), así «Alto px» + «Recortar» funcionan en imágenes de borde a borde. Nuevo select `#imagenEnfoque` → `object-position` (arriba/centro/abajo/izq/der).
- Texto encima: botón «Texto encima» en la barra de Imagen envuelve la imagen en `<div class="landing-sobre-imagen" data-pos="top|center|bottom-start|center|end" style="--velo:.35;color:#fff"><img><div class="landing-sobre-imagen-texto">…</div></div>` (grid con ambos en la misma celda; velo = `filter:brightness`). Barra propia `#herramientasSobreImagen`: posición (9), oscurecer, color, «Escribir debajo», «Quitar texto encima» (el texto queda debajo como párrafos). Compatible con borde a borde. CSS público en `backend/landing_dinamica.php`.
- Pendiente de decisión: editor «tipo Wix» (arrastrar libre) — propuesto al usuario, no implementado.

## 2026-11-30 — Landings: variables [hora_inicio], [hora_fin], [horario] (solo hora, zona de quien visita) (pruebas + producción)
- `backend/landing_dinamica.php`: `landing_variable_hora($item,$campo,$campoFin)` → `pf_hora_local(...,'hora',$fin)` en eventos en línea; presencial = H:i fijo. `[horario]` = inicio – fin si es el mismo día. Opciones nuevas en «Insertar variable…» de `landing_form.php`.
- `assets/hora_local.js` (v=2 en head.php): en formato «hora», si en la zona del visitante cae en otro día que en CDMX, antepone el día local («sábado 3, 01:00 (tu hora · Madrid)»).

## 2026-11-30 — Editor de landings: arrastrar y soltar «tipo Wix» en flujo (pruebas + producción)
- Decisión con el usuario: NO arrastre libre por coordenadas (habría que diseñar cada landing para computadora y celular); se agrega arrastre al editor en flujo actual.
- `panel/admin/landing_form.php` (módulo IIFE tras los controles de «texto sobre imagen», no toca `assets/pf_editor.js`):
  - Asa flotante `.landing-asa-bloque` (position:fixed en body) para cualquier hijo directo de una `.landing-editor-seccion` (se puede soltar en otra sección) y para cada `.landing-tarjeta` (solo dentro de su grupo; en grupos con varias columnas la línea es vertical). Clic en el asa = seleccionar el bloque.
  - Botones `[data-insertar]` (menos temporizador) arrastrables: se crea un `<p>` temporal en el punto de soltado, se coloca el cursor y se reutiliza su onclick (Tarjetas: limpia el temporal al cerrar el modal). «Sección» se suelta entre secciones.
  - Imágenes de la biblioteca arrastrables: al empezar se cierra el modal; al soltar se inserta `<p><img class="landing-imagen"></p>` directo en el DOM (execCommand fallaba porque el focus trap del modal aún retenía el foco).
  - Pointer Events con umbral de 6 px (clic sigue funcionando), línea naranja `.landing-drop-linea`, etiqueta `.landing-drop-fantasma`, auto-scroll cerca de los bordes. Arrastre solo con mouse/lápiz en los botones (en táctil se dejan para desplazar la barra).

## 2026-11-30 — Temporizador flotante: diseños a elegir y versión compacta en celular (pruebas + producción)
- La cuenta ya no es texto plano: `pfTzUnidades()` (público) / `vistaPreviaTemporizador()` (editor) arman `<span class="tz-u"><b>11</b><i>días</i></span>` + `.tz-sep` (horas/min/seg con 2 dígitos; días se ocultan si son 0).
- Nuevos atributos: `data-estilo` (clasico|bloques|reloj|barra|minimal), `data-tamano` (chico|normal|grande), `data-segundos` ("0" oculta), `--tz-acento` (color de números). Controles en la barra «Aviso flotante». Temporizadores nuevos nacen en «bloques» con acento #f1c84b; los existentes sin `data-estilo` = clásico.
- CSS en `backend/landing_dinamica.php` y espejo en el editor. «Barra» = franja de lado a lado (!important para ganarle a los estilos en línea de `apilar()` en móvil). Escritorio: ancho al contenido (max 720). ≤700 px: fuente .8rem, padding y botón más chicos.

## 2026-11-30 — Texto sobre imagen: barra flotante de edición libre (pruebas + producción)
- `panel/admin/landing_form.php`: `.landing-sobre-barra` (position:fixed en body) aparece sobre `.landing-sobre-imagen-texto` cuando la selección está dentro (selectionchange). Controles: tipo de línea (h1/h2/h3/p, reemplaza el elemento), tamaño (12–120 o px libre), color (input + 7 muestras), B/I/U (execCommand sin styleWithCSS), alineación por bloque, «Caja» (clase `con-caja`).
- Tamaño y color se aplican envolviendo la selección en `<span style>` (sin selección = línea completa), quitando la misma propiedad de spans internos. Tamaño fluido: `clamp(min(px,16)px, px/11 vw, px)` → en celular escala proporcional (100px → ~35px a 390px).
- CSS `.con-caja` (fondo rgba(0,0,0,.5), radio 14px) y márgenes .2em en los bloques del texto, en editor y `backend/landing_dinamica.php`.

## 2026-11-30 — Temporizador: diseños también en línea (Dark Reader) y botones de posición (pruebas + producción)
- El usuario no veía cambiar los diseños: igual que con `[data-forma]`, en su navegador (Dark Reader) no aplican las reglas `[data-estilo]`. `pfTzDisenar(el)` (misma función en `backend/landing_dinamica.php` y `landing_form.php`) escribe en línea los estilos de cada diseño sobre el contenedor, texto, ícono, cuenta, `.tz-u`, `b`, `i`, `.tz-sep`; se llama en cada tick, al estar inactivo/finalizado y en `apilar()`. `pfTzBarra(el)` fija la barra de lado a lado en línea. Probado borrando todas las reglas `[data-estilo|forma|tamano]` de las hojas: se ve igual.
- Editor: el select de posición se oculta y se reemplaza por 4 botones (↑ ↙ ↓ ↘) + texto «En la página flota …»; la vista previa se alinea izq/centro/der (margin/width en línea; el render público quita los márgenes).

## 2026-11-30 — Editor de landings: pestañas de herramientas y varios cuadros de texto sobre imagen (pruebas + producción)
- Pestañas: `#herramientasPestanas` (IIFE en `landing_form.php`) observa con MutationObserver la clase `d-none` de los paneles (Temporizador, Sobre imagen, Botón, Imagen, Enlace, Tarjetas, Columnas, Tabla, Sección) y muestra solo uno (`landing-pestana-oculta`); prioridad = el más específico, o el que el usuario eligió. Clic en la activa o «Ocultar panel» lo pliega. `#landingControlesFijos` con `max-height:min(46vh,420px);overflow-y:auto`.
- Texto sobre imagen con varios cuadros: cada `.landing-sobre-imagen-texto` lleva su `data-pos` y la posición también en línea (`pfSobrePosicionar`: align-self/justify-self/text-align; max-width 60% si no está centrado). Botones «Agregar cuadro de texto» (elige la primera posición libre) y «Eliminar este cuadro». El render público aplica la posición en línea desde `data-pos` del cuadro o del contenedor (compatibilidad, y Dark Reader). «Quitar texto encima» baja el texto de todos los cuadros.
- Barra flotante de formato no sube más allá de la barra del editor.

## 2026-11-30 — Aviso flotante: posición del botón dentro del aviso (pruebas + producción)
- Panel «Aviso flotante»: select `#temporizadorBotonPos` (arriba del texto / entre texto y cuenta / abajo de la cuenta) + «Agregar botón» / «Quitar botón». Reordena el bloque hijo directo que contiene `.landing-cta`.
- Si el aviso tiene `.landing-temporizador-enlace` (todo el aviso como enlace) y además un botón, se desenvuelve el enlace (el botón hereda su href si no tenía): un `<a>` dentro de otro lo reacomoda el parser del navegador al recargar (se vio en prueba: la cuenta quedaba fuera del enlace).
- CSS: `.landing-cta` del aviso con margen simétrico; `>p{margin:0}`; `>.landing-cta{display:table;margin:.45rem auto}` para que vaya en su propia línea centrada.

## 2026-11-30 — Arrastre libre: partes del aviso flotante y cuadros de texto sobre imagen (pruebas + producción)
- Aviso flotante: el asa de bloques (`.landing-asa-bloque`, tipo `interno`) también aparece sobre cada hijo directo del aviso (o de su `.landing-temporizador-enlace`): ícono, texto, cuenta, botón, imagen. Orientación de la línea según el layout del aviso (flex en fila = vertical, p. ej. «Barra»). Al soltar se dispara click en el aviso (sincroniza «Botón» y repara enlace anidado) y se rehace la vista previa.
- Cuadros sobre imagen: asa `.landing-asa-libre` (✥) a la izquierda del cuadro; arrastre libre → `pfSobreLibre(c,x,y)`: `data-libre="1" data-x data-y` (% del centro respecto al contenedor) + estilos en línea (absolute, left/top %, translate(-50%,-50%), width:max-content, max-width 60%). Elegir una de las 9 posiciones del select vuelve al modo fijo. Contenedor `position:relative`.
- Público: aplica lo mismo desde `data-*` y `pfSobreDentro()` (load/resize) recorre en px el cuadro si en pantallas chicas se saldría de la imagen.

## 2026-11-30 — Aviso flotante más compacto en celular (pruebas + producción)
- `pfTzDisenar` (público y editor) con `movil` (≤700px): padding .4rem .85rem !important, escala .74, botón `.82rem` (el `<p>` que lo envuelve hereda tamaño: los `p` de landing son 1.08rem), Clásico/Minimal con texto y cuenta en la misma línea, bloques/reloj más chicos, y el aviso centrado con `width:max-content` (salvo barra/círculo/compacto). Alturas a 390px con botón: Minimal 116→65, Clásico 116→64, Bloques 148→102, Reloj 136→98, Barra 80→69.

## 2026-11-30 — Editor de landings: «Vista celular» (vista previa sin guardar) (pruebas + producción)
- Botón «Vista celular» junto a «Compactar». Hace `sync()` y POST a `panel/admin/landing_borrador.php` (admin + CSRF JSON), que guarda en `$_SESSION['landing_borrador'][id]` el HTML/CSS/ítem limpios (sin BD). Modal con iframe de `index.php?action=landing&preview=ID&borrador=1`; `content/landing.php` sobreescribe contenido_html/css/ítem con el borrador de la sesión si es admin en modo preview.
- Tamaños: Celular 390, Celular chico 360, Tableta 768, Computadora 1280 (escalado con transform + márgenes negativos para que quepa). El iframe mide exactamente el ancho elegido, así se ven los tamaños fluidos (vw) y posiciones reales de celular.
- Requiere que la landing exista (id); landings nuevas: avisar que guarden una vez. Nota: el autoguardado del editor (PfAutosave) sí escribe en BD, independiente de esto.

## 2026-11-30 — Texto sobre imagen: adaptación automática en pantallas angostas (pruebas + producción)
- `pfSobreAdaptar()` en el script público de `backend/landing_dinamica.php` (load/resize/carga de imagen): si el contenedor `.landing-sobre-imagen` mide < 600px, pasa a modo `data-adaptado="1"`: contenedor flex en columna con `min-height` = alto proporcional de la imagen (o su alto fijo), imagen `position:absolute;inset:0;object-fit:cover`, cuadros en flujo ordenados por su altura de escritorio, cada uno alineado a su lado (izq/centro/der) y con `margin-top/bottom:auto` según su zona (arriba/centro/abajo). Sin encimarse ni salirse; la imagen crece si el texto no cabe. Con `landing-img-borde`, el contenedor sale de borde a borde (`calc(50% - 50cqw)`).
- Guarda el `style` original en `data-estilo-orig` y lo restaura al volver a ≥ 600px. `pfSobreDentro()` ignora contenedores adaptados.
- OJO: el script público se une en una línea → nada de comentarios `//` dentro de funciones insertadas (rompió todo el script en local antes de subir).
- FIX (mismo día): `apilar()` vive en otro IIFE que `pfTzDisenar/pfTzBarra` → "pfTzBarra is not defined" en producción (landings con temporizador, desde 717b037). Se exponen en `window`. Pruebas públicas ahora capturan `pageerror`.

## 2026-11-30 — Editores: la barra muestra el formato del texto seleccionado; tipografía del editor de landings = publicada (pruebas + producción)
- `assets/pf_editor.js` (v=28 en todos los includes): `elementoDeSeleccion()` (primer texto real de la selección, ignorando el asa ⠿ y controles contenteditable=false) y `valoresEnSeleccion(prop)`. Indicadores: bloque por DOM (Normal/Título 2/3, y opciones ocultas Título 1/4, Lista, Otro bloque solo para mostrar), Tamaño muestra «N px» o «Mixto» en la opción vacía, Fuente muestra la familia (nombre de la lista o la real, p. ej. Manrope) o «Mixta».
- `landing_form.php`: el lienzo usa las mismas reglas que `landing_dinamica.php` (h1 clamp(2.2rem,7vw,5rem), h2 clamp(2rem,4vw,3rem), p 1.08rem/1.75). Antes el editor mostraba h2 32px y p 14.5px (Bootstrap del panel) contra 48px/17.3px publicados.
- h2 público: mínimo en celular de 1.7rem → 2rem (27px → 32px).

## 2026-12-01 — Avisos de landing en borrador vinculada (pruebas + producción)
- Reporte: el evento `reto-arjuna-online-dic26` no redirigía a su landing. Diagnóstico externo: su botón Compartir apunta al evento (pf_compartir_ruta solo usa landings activas) → el evento no tiene landing ACTIVA vinculada (probablemente vinculada a una en borrador; el usuario mostró preview=12). La redirección sí funciona en el evento de marzo-abril (→ reto-arjuna-marzo-abril-2026).
- `contenido_form.php`: aviso amarillo bajo «Landing comercial» si la elegida está en borrador (data-borrador + JS).
- `landing_form.php`: bajo «Publicada», lista de cursos/eventos que redirigen a esa landing; si está en borrador, aviso de que la redirección aún no funciona.

## 2026-12-01 — Botón de inscribirme junto a la imagen (evento y producto)
- content/evento_detalle.php: la tarjeta #eventoCTA (Inscribirme/Comprar) se movió a la columna derecha del encabezado, debajo de fecha/cupo y antes de las pestañas. Antes estaba al final, después de la descripción. En celular queda visible sin hacer scroll. El JS que reemplaza #eventoCTA tras inscribirse la sigue encontrando por id.
- content/producto_detalle.php: precio y botón Comprar van antes de la descripción.
- curso_detalle.php ya tenía el CTA en el hero, junto a la portada; no se cambió.

## 2026-12-01 — Editar lección → Editar sesión (eventos en vivo)
- backend/sesiones_evento.php (nuevo): agrega a `lecciones` las columnas sesion_inicio y sesion_fin (DATETIME, en hora de CDMX), sesion_zona (la zona en que se capturó), zoom_url y grabacion_url (ALTER automático). Incluye la lista de zonas, la conversión zona↔CDMX y el embed de la grabación (YouTube, Vimeo, Drive o mp4).
- panel/admin/leccion_form.php: en eventos NO recurrentes, «lección» pasa a ser «sesión». Campos nuevos: fecha, hora inicio, hora fin, zona horaria, Zoom opcional y grabación (URL). La duración se calcula sola (JS y servidor; si el fin es menor, termina al día siguiente). fecha_sesion = fecha del inicio. Los eventos recurrentes (grabaciones) y los cursos no cambian.
- panel/admin/lecciones.php: «Sesiones de…», «+ Nueva sesión» y columna «Fecha y hora».
- content/leccion.php: tarjeta «Próximo encuentro» / «En vivo ahora» / «Encuentro realizado», con la hora local del visitante (pf_hora_local) y cuenta regresiva en días de calendario. «Ver acceso» (Zoom) solo para quien tiene acceso; si la sesión no tiene Zoom propio, usa la ubicación del evento cuando es un enlace. Bloque «Grabación de esta sesión»: «Aún no disponible» hasta que hay URL, luego el video embebido. Textos «Sesión N de M», «sesiones completadas», «Sesiones del reto».
- db/exportar_produccion.sql: columnas nuevas en lecciones.

## 2026-12-01 — Vista del participante de una sesión (mockup «Optimización: vista del participante»)
- content/leccion.php, en sesiones de eventos no recurrentes:
  - «Sesión x de N» y la barra lateral «Sesiones del reto» cuentan TODAS las sesiones. Las de borrador salen sin enlace como «Próximamente»; el admin ve un enlace «borrador» a su vista previa. Anterior/Siguiente solo saltan entre las publicadas (antes salía «Lección 1 de 2» porque solo se contaban las publicadas).
  - La banda muestra «12 de diciembre de 2026 · 6:00 h (tu hora local)», con el nuevo formato 'encuentro' de pf_hora_local / hora_local.js (v=3).
  - Cuenta regresiva en vivo con JS (días de calendario; menos de un día, hh:mm:ss). Al llegar la hora pasa a «En vivo ahora» y el botón a «Entrar a la sesión»; al terminar, a «Sesión realizada» y en la banda «Grabación disponible» o «Grabación en preparación».
  - Bloque de grabación: video a la izquierda; a la derecha, texto y botón «Reproducir grabación» (autoplay).
- backend/sesion_zoom.php (nuevo): «Ver acceso» pasa por aquí. La liga de Zoom nunca se imprime en el HTML: el endpoint verifica la inscripción (o que sea admin) y redirige al Zoom de la sesión o, si no tiene, al del evento cuando su ubicación es un enlace.
- 2026-12-01: evento_detalle.php — encabezado «Contenido» → «N Sesiones» (cuenta todas las lecciones del evento, incl. borradores; recurrentes siguen «Grabaciones»).
- 2026-12-01: backend/seo.php — landings modo «dinamica» (editor visual v2) ya toman og:image del curso/evento vinculado vía og_imagen.php y og:description de contenido_html (antes: banner.png + texto genérico).
- 2026-12-02: backend/pagos/checkout.php — gratuito/incluido_membresia/exclusivo_bloqueado ya no mandan a index.php (inicio viejo) sino a ?action=<tipo>&slug=..&ver=1 (ver=1 evita ciclo con la landing en gratuitos). Probado con miembro temporal (borrado).
- 2026-12-02: Portada vieja retirada. index.php sin action/action inexistente → pf_salir_de_inicio_viejo(): registra 'Inicio viejo E-AAMMDD-XXXX' en logs/errores.log (uri, origen, usuario) y redirige a panel/dashboard.php (con sesión) o raíz del sitio (sin sesión) con ?error_ref=; content/footer.php muestra aviso con código y botón Copiar. content/inicio.php borrado (git y FTP en ambos entornos). Difusión sin enlace ahora apunta a panel/dashboard.php.
- 2026-12-02: eventos_catalogo.php — «Todos» = próximos (más cercano primero) + pasados (más reciente primero). Filtros #filtrosEventos (modalidad, precio gratis/membresia/pago, Solo mis eventos con sesión) vía data-* en tarjetas + window.pfCatalogoFiltro/pfCatalogoRefrescar en _catalogo_buscador.php; estado en URL (?modalidad=&precio=&mios=1).
- 2026-12-02: Métricas → sección #me-gusta (panel/admin/_metricas_me_gusta.php): corazones agrupados por curso/evento/producto (lecciones suman a su padre, persona única), solo cuentas reales, acordeón con usuario/correo/qué marcó/fecha, filtro por tipo, búsqueda y copiar correos. Sin herramienta aparte (pedido: dentro de métricas).
- 2026-12-02: cupon_form.php — «Aplica a» con buscador (#alcanceBuscar), filtro tipo/seleccionados, contador, marcar visibles / quitar todo, lista con scroll. Solo JS en cliente; el POST no cambió.
- 2026-12-02: Cupón 100% en curso/evento con landing formaba ciclo (checkout acceso_gratis_automatico → detalle → landing por no tener acceso → CTA → checkout...). Fix: checkout añade &ver=1 y evento_detalle/curso_detalle no redirigen a landing si oferta.acceso_gratis_automatico. Reproducido y verificado con datos temporales (borrados).
- 2026-12-02: evento_detalle.php — tabs (Descripción/Contenido/Preguntas), calificación y #eventoContenido (sesiones) dentro de la col-md-6 derecha; #eventoMedia envuelto y sticky (top:110px) en ≥768px.
- 2026-12-02: evento_detalle.php — botón «Regalar este evento» movido a la fila del título (junto a Me gusta/Compartir/Editar); modal sin cambios.
- 2026-12-02: Badges comerciales (incluido/exclusivo membresía, precio, oferta/cupón, descuento miembro) quitados de evento_detalle.php. Nuevo backend/evento_acceso_origen.php deduce origen del acceso (regalo_id, metodo manual/membresia_regular, último pago confirmado con cupón/promoción/monto, membresía si incluido sin pago, gratis, grupo) → columna «Acceso» en evento_inscritos.php y badge en Mi Espacio → Mis eventos.
- 2026-12-02: Badges de origen generalizados: backend/acceso_origen.php (reemplaza evento_acceso_origen.php, borrado también por FTP). Quitados badges comerciales de curso_detalle (deja nivel) y badge de oferta en producto_detalle. Nuevo panel/admin/compradores.php?clase=curso|producto&id= (botones en filas de cursos/productos). Mis cursos y Mis compras muestran origen.
- 2026-12-02: INCIDENTE ~1 min: git add falló → deploy con lista vacía subió evento_inscritos/mis_eventos/evento_detalle (requerían acceso_origen.php aún no subido) y se había borrado evento_acceso_origen.php remoto. Corregido con commit 5d905c5 + deploy completo; archivos remotos verificados idénticos.

## 2026-12-02 — MVP: aviso «Puedes regalar…» + recorrido driver.js (SOLO PRUEBAS, commit dc63d63)
- backend/regalos.php: `regalo_avisar_elegibles($config, $enviar)` — recorre usuarios_perfil, filtra por acceso (usuario_tiene_acceso_curso / usuario_esta_inscrito_evento) y al menos una opción con puede_generar; notificación tipo 'aviso_admin' con enlace `index.php?action=curso|evento&slug=X&tour=regalo`; no repite a quien ya tiene ese mismo enlace.
- panel/admin/regalos.php: tarjeta «📣 Avisar a quienes pueden regalar» (por cada config de regalo pública: N pueden regalar · N ya avisados · botón Enviar aviso).
- content/_tour_regalo.php (nuevo): con &tour=regalo carga driver.js 1.3.1 (jsdelivr) y guía: botón/tarjeta #btnRegalar → (evento: abre modal, «Elige qué regalar») → «Generar enlace» → «Compártelo». Sin opciones → notify. Quita &tour de la URL.
- evento_detalle/curso_detalle: id="btnRegalar" + include condicional (is_file) del tour — si se suben a producción sin _tour_regalo.php no truena.
- Producción NO tiene estos cambios. Probado local con Playwright (evento 4 pasos, curso 3 pasos, sin errores JS); datos temporales borrados.

## 2026-12-03 — Kit de promotor (SOLO PRUEBAS, commit e0b1474)
- Decisiones del usuario: mensajes = base automática + editables por admin; incluye WhatsApp + Imágenes + Documentos; solo eventos; solo pruebas.
- backend/kit_promotor.php: tablas kit_promotor_mensajes / kit_promotor_archivos (asegurar_esquema; también añadidas a db/exportar_produccion.sql). kit_promotor_eventos() = activos, de pago, vigentes o recurrentes y con comisiones_porcentaje() > 0. Mensajes: si el admin no capturó, se usan kit_promotor_mensajes_automaticos(); variables {titulo} {fechas} {dias} {sesiones} {hora} {modalidad} {precio} {enlace}.
- panel/admin/kit_promotor.php?evento_id= (botón «📣 Kit promotor» en _eventos_filas.php): editar mensajes con vista previa, «Copiar automáticos para editarlos», subir/eliminar imágenes (5 MB) y documentos (PDF/ZIP/EPUB/MP3/MP4) a uploads/kit_promotor/.
- Promotor: Promueve y gana → sección «Kit de promotor» (_kit_promotor_catalogo.php, con buscador) → ficha dashboard.php?action=comisiones&kit=ID (panel/content/kit_promotor.php): enlace con &ref, copiar, pestañas WhatsApp (tipo de mensaje, saludo opcional, vista previa con *negritas*, wa.me, copiar), Imágenes (portada + subidas; descargar; compartir archivo+texto con Web Share en celular), Documentos (ver/descargar).
- Enganches con is_file() en comisiones.php y _eventos_filas.php: si se suben a producción sin los archivos nuevos, no truena.
- Local: uploads/kit_promotor creado con 777 (Apache=daemon). Probado con Playwright (admin + promotor, PC y celular, sin errores JS); evento temporal y archivos borrados.

## 2026-12-03 — Comisión específica por contenido (pruebas + producción, commit 395987d)
- backend/comisiones.php: comision_reglas + excluir, vigencia_desde, vigencia_hasta, updated_at; comision_config + general_activa. Migración única: al crear `excluir`, las reglas viejas activo=0 («no genera comisión») pasan a excluir=1. `activo` ahora = switch de la específica.
- comisiones_porcentaje(): programa apagado → null; excluir → null; específica activa y vigente → su % (NULL = % general); si no, general si general_activa; si no, null. Helpers: comisiones_regla(), comisiones_regla_estado() (apagada/programada/vigente/vencida/excluido), comisiones_regla_validar_post(), comisiones_regla_guardar_post() (campos com_*; com_presente marca que el bloque venía en el form).
- Campos compartidos: panel/admin/_comision_especifica_campos.php — dentro de «Promoción pública o preventa» (_promocion_embebida.php, así aplica a curso, evento y producto; se valida/guarda desde promocion_embebida_validar/guardar, sin tocar los 3 forms) y en Admin → Comisiones (_comisiones_reglas_seccion.php: selector de contenido con filtro, lista con estado, switch, Editar, Quitar; #reg abre la sección).
- Admin → Comisiones → Configuración: nuevo switch «Comisión general activa».
- Mi espacio → Promueve y gana: «Enlaces para compartir» muestra el % real y oculta lo que no genera comisión.
- Producción: panel/content/comisiones.php ahora lleva los enganches del Kit de promotor (is_file → inertes; el kit sigue solo en pruebas).

## 2026-12-03 — «Ver como cuenta de prueba» para admins (SOLO PRUEBAS, commit d3657a1)
- backend/ver_como.php: $_SESSION['ver_como'] = {admin_id, desde, volver_admin, log_id}. Entrar/cambiar/volver = ver_como_sesion_limpia() (solo sobreviven csrf_token y ver_como) + login_user() — auth.php NO se tocó. Solo cuentas es_prueba=1 y rol<>'admin' (validado en servidor); solo lo inicia un admin (o quien ya está «viendo como», para cambiar); al volver se re-verifica que el admin original siga siendo admin (si no, logout). Caduca a las 4 h (VER_COMO_HORAS): la barra lo detecta, vuelve al admin y redirige con JS (?ver_como=caduco → aviso en _header.php). Bitácora admin_ver_como_log (motivo_fin: volvio/cambio/caduco/salio).
- backend/ver_como_accion.php: POST + CSRF; destino nunca admin/backend ni otro host (acepta enlace completo del mismo host).
- content/_barra_ver_como.php (incluida en content/navbar.php con is_file): barra fija ABAJO con nombre, minutos restantes, «Cambiar a» (se queda en la misma página) y «Volver a mi admin».
- panel/admin/ver_como.php (registrado en _herramientas.php): lista de cuentas de prueba con membresía/cursos/eventos/compras/modo Stripe, «Abrir en» (Mi espacio, inicio, eventos, cursos, membresía u otro enlace) y bitácora. Botón «🧪 Ver como» en Usuarios (filas de prueba no-admin; vuelve a usuarios.php?tipo=prueba).
- «Reiniciar» cuenta de prueba ya existía en Usuarios.
- Probado local con Playwright (entrar, 403 en admin, cambiar, forzar cuenta real/admin → 400, sin CSRF → 403, destinos admin/externos → dashboard, volver, bitácora, celular). La caducidad NO se probó en vivo (el script que la simulaba requería cargar auth.php y se negó el permiso).

## 2026-12-03 — Kit de promotor: documentos automáticos desde la landing con QR (SOLO PRUEBAS, commit 65e3c73)
- backend/kit_promotor.php: kit_promotor_landing_fila() (eventos.landing_page_id o landing con item_tipo='evento') y kit_promotor_landing(): lee contenido_html (html/lienzo v2) o arma HTML desde contenido_json (bloques); con DOMDocument saca titular (h1), subtítulo (1er párrafo o seo_descripcion), puntos (li, máx 8) y secciones (h2/h3 + párrafo, máx 4); quita script/style/nav/button/form/temporizador; llena [titulo] [fecha_inicio] [hora_inicio] [horario] [precio…] y borra las demás variables. Sin landing → datos del evento.
- panel/kit_volante.php?evento=ID: volante carta imprimible (Guardar como PDF del navegador) con portada, titular, datos, puntos, secciones y QR SVG del enlace personal (&ref) + «Te invita: nombre». Solo promotor activo y evento del kit (si no, 404).
- assets/kit_promotor_piezas.js (qrcode-generator 1.4.4 de jsdelivr): en la pestaña Imágenes dibuja en canvas historia 1080×1920, post 1080×1080 y QR solo; Descargar (PNG) y Compartir (Web Share con el mensaje elegido). La portada solo se usa si es del mismo origen (si no, el canvas no se podría descargar).
- Documentos: «Volante con tu QR» siempre aparece primero.
- Verificado con jsQR en Playwright: los 4 QR (historia, post, QR, volante) decodifican al enlace personal exacto. Evento/landing temporales borrados.

## 2026-12-03 — Kit de promotor para cursos, eventos y productos + elegibilidad (commit 3848671)
- Decisiones del usuario: kit también para cursos y productos; excluir = «Sin comisión» (se oculta Y no paga).
- backend/kit_promotor.php reescrito genérico: contenido = kit_promotor_fila($tipo,$id) con '_tipo'; kit_promotor_todos() da estado por contenido (elegible/excluido/gratis/oculto/terminado/sin_comision); kit_promotor_items()/kit_promotor_item() = elegibles. Mensajes automáticos por tipo; variables extra {lecciones} {nivel} {duracion} (curso) y {formato} (producto); kit_promotor_piezas_textos() da chip/línea para piezas con QR. Tablas del kit migradas: + tipo, item_id (backfill desde evento_id; evento_id queda NULL-able con FK para cascada de eventos).
- backend/comisiones.php (también en PRODUCCIÓN): comisiones_item_gratuito() → comisiones_porcentaje() devuelve null para gratuitos o precio $0 (cursos/eventos/productos/membresías); comisiones_set_excluir().
- Admin → Comisiones → «Contenidos para promotores» (_kit_promotor_elegibles.php, include con is_file → inerte en producción): buscador, filtros tipo/estado/solo publicados (recordados en sessionStorage), switch por fila, «Excluir/Hacer elegibles los filtrados», botón Kit. Acción POST 'elegible' en comisiones.php (también en producción).
- Botón «📣 Kit promotor» en Cursos y Productos; admin kit: ?tipo=&id= (compatible con ?evento_id=). Ficha promotor: ?kit_tipo=&kit= (sin kit_tipo = evento). Volante: ?tipo=&id= (compatible con ?evento=).
- Catálogo del promotor: buscador + pills por tipo con conteos + orden (recomendado, mayor comisión, nombre).
- Nota: un curso con precio $0 y gratuito=0 (p. ej. solo incluido en membresía) cuenta como «Gratis / sin precio».
- Probado local con Playwright (filtros, lote, switch, catálogo, fichas y volante de los 3 tipos con QR verificado, migración de fila vieja). Datos temporales borrados; curso 1 regresado a precio 0.

## 2026-12-03 — SEO: marca Academia Arjuna, sitemap, canonical, 404 real (commit a87ae03; pruebas + producción)
- backend/seo.php: SEO_MARCA='Academia Arjuna' + alternateName (Reto Arjuna, Arjuna, arjuna.mx); seo_origen()/seo_raiz(); seo_url_canonica() (solo action+slug, siempre …/index.php — quita ref/utm/fbclid); seo_es_indexable() → noindex en ingreso/registro/olvide/restablecer/email_verificado/grupo_unirse/regalo/leccion/quiz_dinamico/actividades/perfil_publico; JSON-LD EducationalOrganization+WebSite (portada) y Course/Event (fichas). og:url = canónica.
- index.php (raíz): título «Academia Arjuna · Reto Arjuna | Bhagavad Gita y Sri Krishna»; rutas inexistentes (la regla WordPress del .htaccess) → 404 + noindex (antes 200 = soft 404).
- plataforma/sitemap.php ← /sitemap.xml (.htaccess). Curso/evento con landing activa se lista solo por la landing; sin eventos pasados ni solo_miembros.
- .htaccess: 301 www.arjuna.mx y *retoarjuna.(org|com|mx) → https://arjuna.mx (retoarjuna.org hoy NO resuelve DNS; la regla queda lista si se re-apunta).
- robots.txt: línea Sitemap; subido a mano por FTP a producción (pruebas conserva su Disallow: /).
- footer.php: párrafo visible con Academia Arjuna / Reto Arjuna / Bhagavad Gita / Sri Krishna; © Academia Arjuna · arjuna.mx.

## 2026-12-03 — Propuesta de portada + video (commit 7f28d9e; SOLO pruebas)
- propuesta-inicio.php (raíz, noindex): encabezado con selector de tono A («La Gita al frente») / B («Puerta suave»), qué es + video (fachada: carga al pulsar play), logros, cómo funciona, rutas, de dónde viene (Gita/Vedanta/Krishna West), equipo, bloque devotos → Promueve y gana, FAQ (+ JSON-LD FAQPage), cierre. index.php NO se tocó.
- plataforma/assets/video/arjuna-presentacion-{720,1080}.mp4 + poster.jpg: animación de 66 s, sin audio, generada con Playwright cuadro a cuadro + ffmpeg desde un HTML (fuente en el scratchpad de la sesión, no en el repo).
- 2026-12-03 (commit 0cb2c08): propuesta y video rehechos con las imágenes actuales (plataforma/assets/img/inicio/*.jpg, copiadas y optimizadas desde uploads/contenido de las landings de No más vueltas / Reto Arjuna; logo assets/img/instrumento_logo_arjuna.png). Borradas del repo, de pruebas y de producción (FTP) las imágenes viejas sin uso de plataforma/img: ArjunaPortada(2), portada3, mountains/sunset/landscape, kuruksetra, arco2.{jpg,png}, Logo+Text{,2,3,4}.png, logoIskon.png.
- 2026-12-03 (commit a11e6e7): el video ya tiene audio. Narración con asistente_arjuna_generar_audio() (gpt-4o-mini-tts, voz cedar, estilo sereno, una pista por escena, 1.125× en las largas; OJO: velocidad 1.12 falla por serialización de float → usar valores binarios exactos como 1.125; la API a veces omite la última oración → verificar con transcripción). Música ambiental sintetizada (numpy, sin samples, bordón en Re + acordes), ducking con sidechaincompress, loudnorm −16 LUFS. Scripts en el scratchpad de la sesión, no en el repo.

## 2026-12-03 — Programa de comisiones centralizado según wireframe-programa-comisiones.html (commit b5001ea; SOLO pruebas)
- backend/comisiones.php: comisiones_estado_item() = estado central (gratis/excluido/vigente/programada/vencida/general/sin_comision + pct ahora + pct_futuro), mismo cálculo que comisiones_porcentaje(). comisiones_regla_quitar(): borra % y vigencia pero conserva excluir=1 (antes «Quitar» re-incluía un excluido); si el contenido no existe borra la fila. comisiones_item_existe().
- _comisiones_reglas_seccion.php: tabla de TODOS los contenidos (incl. membresías) + reglas huérfanas («Contenido eliminado» → Limpiar); filtros (buscar/tipo/estado/solo publicados, sessionStorage pfCrFiltros); % «10% → 15%» en programadas; panel lateral «Editar regla» (?regla=tipo:id lo preselecciona). Única superficie de %/vigencia/«Sin comisión».
- _promocion_embebida.php: en curso/evento/producto solo queda el switch «Elegible para promotores» (com_elegible_presente/com_elegible → comisiones_set_excluir) + «Comisión aplicable ahora» + enlace a comisiones.php?regla=…; gratis = candado. Elegible y «Sin comisión» SIEMPRE fueron el mismo campo (comision_reglas.excluir).
- Producción conserva la versión anterior de estos 6 archivos: no subirlos a producción sin validar en pruebas (lo pide analisis-programa-comisiones-2026-12-03.md).
- Pendiente de decisión: membresía en el kit (hoy paga comisión pero no está en kit/elegibles) y eventos terminados con grabación (se venden y pagan comisión, pero el kit los oculta como «Terminado»).
- 2026-12-03 (commit c0913c8, SOLO pruebas) — ajustes según las «Instrucciones para Eka»: panel «Editar regla» sin «Sin comisión»; comisiones_regla_guardar_post() solo cambia excluir si el POST trae com_excluir (el panel ya no lo trae) → guardar una regla nunca re-incluye/excluye; columna «Activa»; formulario: solo switch «Elegible para promotores» con el texto pedido + «La comisión y sus fechas se administran en Programa de comisiones» (link con ?regla=); gratis = switch deshabilitado + candado + «Gratis / sin precio». «Enlaces para compartir» (panel/content/comisiones.php) = kit_promotor_items() + membresía.
- Editor del volante: tabla kit_promotor_volantes (tipo,item_id,datos JSON). kit_promotor_volante_auto()/volante()/volante_desde_post()/volante_imagenes(). panel/kit_volante.php usa kit_promotor_volante(); POST ?previa=1 (solo admin + CSRF) pinta sin guardar y sin exigir elegibilidad. Admin: sección #volante en panel/admin/kit_promotor.php (iframe a escala, auto-preview con debounce). Las piezas historia/post NO usan la edición (siguen con la landing).
- navbar.php: «Ver como cuenta de prueba» en el desplegable de perfil y en el menú de la app (solo admins, is_file(ver_como.php)).
- 2026-12-03 13:50 — PRODUCCIÓN: subido todo lo de comisiones + Kit de promotor (17 archivos, HEAD c0913c8): backend/comisiones.php, backend/kit_promotor.php, assets/kit_promotor_piezas.js, panel/kit_volante.php, panel/admin/{_comision_especifica_campos,_comisiones_reglas_seccion,_promocion_embebida,_promocion_embebida_helper,comisiones,kit_promotor,_kit_promotor_elegibles,_cursos_filas,_eventos_filas,_productos_filas}.php, panel/content/{comisiones,kit_promotor,_kit_promotor_catalogo}.php. Antes se verificó que cada archivo de producción coincidía con un commit conocido (sin cambios fuera de git). Tablas kit_promotor_* se crean solas al primer uso. SIGUEN SOLO EN PRUEBAS: navbar.php (Ver como en menú), Ver como, tour de regalos, propuesta-inicio.php.

## 2026-12-03 — Editores de volante y documento PDF del Kit de promotor (commit a050413; pruebas + producción)
- backend/kit_promotor.php: kit_promotor_fuentes() (descripción, contenido del evento, temario/sesiones de lecciones publicadas, titular/subtítulo/puntos/secciones de la landing, datos clave, precio; versión texto y HTML), kit_promotor_variables_pdf() (+{descripcion} {temario} {landing_titular} {landing_subtitulo} {promotor} {codigo} {enlace_corto}), kit_promotor_variables_catalogo(), kit_promotor_reemplazar_html() ({temario}→<ul>, {qr}→<span class="kit-qr"> que dibuja el JS con el enlace del promotor), kit_promotor_html_seguro(), docs CRUD (tabla kit_promotor_docs: varios por contenido, opciones JSON portada/imagen/subtitulo/pie_qr/invita), kit_promotor_doc_opciones(_post)(). Volante: listas reparten variables multilínea; opción qr_tam (chico/mediano/grande); {qr} dentro de textos → .qr-inline.
- panel/kit_documento.php: ?doc=ID (promotor activo + contenido elegible + doc activo) o POST ?previa=1 (admin+CSRF). Portada a sangre con @page :first{margin:0}; pie con QR repetido en cada página vía <tfoot> (position:fixed se encimaba arriba en Chromium).
- panel/admin/_kit_insertar.php: panel de chips (fuentes + variables) que inserta en el último campo con foco de su ámbito (data-kit-ambito) o, en el editor, con execCommand('insertHTML'). OJO: PfEditor.quill.root NO es un elemento DOM; el área editable es '#docEditor [contenteditable="true"]'.
- panel/admin/kit_promotor.php: sección #docspdf (lista, ?doc=nuevo con plantilla, editor PfEditor, vista previa iframe). panel/content/kit_promotor.php: «Documentos» = volante + docs activos + archivos subidos.

## 2026-12-03 — Tutoriales guiados editables (commit 0373ae1; pruebas + producción)
- backend/tutoriales.php: tablas tutoriales / tutorial_pasos (selector, titulo, descripcion, lado, abrir) / tutorial_vistos; tutoriales_sembrar() crea «regalo» y «promueve-y-gana» (auto=1, pagina panel/dashboard.php?action=comisiones) si no existen. Audiencias: todos/promotores (comision_promotores activos)/miembros (usuario_tiene_membresia_activa)/admins. tutorial_avisar() = notificación 'aviso_admin' con enlace pagina&tour=slug, sin repetir. tutorial_normalizar_pagina() acepta URL completa.
- content/_tutoriales.php (incluido al final de content/footer.php, o sea en TODO el sitio): ?tour=slug (inactivo solo admin+?tour_previa=1), auto la primera vez, botón flotante «Ver recorrido» si la página coincide, ?tour_elegir=1 (admin) = selector visual que hace postMessage a la pestaña del editor. Pasos: se omiten los que no están en el DOM; la visibilidad se revisa al llegar (moveTo); «abrir» = clic previo si el elemento está oculto (modal/pestaña); volver atrás desde un modal lo cierra. Visto/completado → backend/tutorial_visto.php (CSRF).
- panel/admin/tutoriales.php (lista, editor con pasos reordenables, Probar, Enviar aviso, Volver a mostrar a todos). _herramientas.php ahora filtra con is_file() (en producción no aparece «Ver como»).
- content/_tour_regalo.php (solo pruebas) ahora cede al tutorial «regalo» si existe y está activo. panel/content/comisiones.php: ids comisionesSaldos/EnlacePersonal/Enlaces/Spei/Retiro/Movimientos para los pasos.
- 2026-12-03 (commit 8e411e0, pruebas + producción): botón «Ver landing» (pf_ver_landing_boton() en content/_compartir.php) junto a Compartir/Editar en curso_detalle/evento_detalle/producto_detalle, solo si hay landing activa: pf_landing_de_contenido() busca por landing_page_id y si no por landing_pages.item_tipo/item_id (así se vinculan los productos). producto_detalle ganó «Editar» para admins. Producción recibió también los id="btnRegalar" + include protegido de _tour_regalo.php (archivo inexistente allí → inofensivo).
- 2026-12-03 (commit 27ef614, pruebas + producción) — rutas de tutoriales para promotores: «promueve-y-gana» v2 (7 pasos, pagina …action=comisiones&kit=! , auto, CTA «Abrir mi primer kit» → '#kitLista .pf-kit-item a'), «kit-promotor» v1 (pagina …&kit=* , auto al abrir un kit; usa window.PF_TUTORIAL_VARS {contenido} {comision} {tipo} {enlace} que publica panel/content/kit_promotor.php; ids kitComision/kitPiezaQr/kitVolante), «regalo» v2 (sin página: solo ?tour=regalo desde el aviso de Regalos; enlace «También puedes promover…» al terminar). tutoriales: columnas cta_texto/cta_destino/despues_texto/despues_url/semilla_version; tutoriales_sembrar() actualiza una semilla solo si updated_by IS NULL (nadie la editó en el admin). Patrones de página: «*» = parámetro presente, «!» = ausente. «Ver recorrido» ahora aparece aunque el tutorial haya arrancado solo.

- 2026-12-03: «Ver como cuenta de prueba» subido a producción (backend/ver_como.php, ver_como_accion.php, content/_barra_ver_como.php, navbar.php, admin/_header.php, admin/_usuarios_fila_render.php, admin/ver_como.php). La tabla admin_ver_como_log se crea sola al abrir Admin → Ver como. Ya no es solo de pruebas.

- 2026-12-03: Admin → Membresías: cuentas reales por defecto (pf_tipo_usuario_actual acepta $porDefecto; las demás páginas siguen en «todos»), buscador + filtros membresía/estado/método por GET (se conservan al editar vía volverQuery), thead sticky en contenedor con scroll, límite 500. Commit 23bf7f9, en pruebas y producción.

- 2026-12-03: Tablas del admin unificadas (commit 7db80fb): assets/pf_tablas_admin.js (cargado en admin/_footer.php) da buscador+filtros por columna en cliente (tablas ≥5 filas; opt-out data-sin-filtros / [data-filtros-servidor]) y filtros del servidor asíncronos en zonas [data-filtro-region] (fetch + replaceState, conserva foco; botón [data-filtro-limpiar]). Thead sticky vía platform.css v3.29 (.table-responsive max-height 78vh). Reales por defecto en pf_tipo_usuario_actual y en usuarios (_usuarios_query). regalos.php NO se subió a producción (allá va la versión sin aviso de regalos).

- 2026-12-03: BUG membresías Stripe: webhook invoice.paid leía $factura[subscription], que en API 2026-02-25.clover vive en parent.subscription_details → ninguna renovación actualizaba periodo_actual_fin y miembros al corriente perdían acceso (casos: usuarios 107 y 33 con el evento reto-arjuna-online-dic26). Fix: backend/pagos/stripe_suscripcion_sync.php (stripe_factura_subscription_id, sincronizar, reparar_usuario, sincronizar_todas), webhook corregido, red de seguridad en usuario_tiene_membresia_activa() (auth.php: consulta Stripe si una fila stripe activa/gracia tiene fecha pasada, máx. 1 vez/10 min), botón «Sincronizar con Stripe» y badge «sin acceso: venció» en Admin → Membresías. Producción ya sincronizada (7 filas: 5 con acceso, 35 vencida/paused, 37 cancelada). Commits 0bfbdda y siguiente.

- 2026-12-03: Revisión semanal membresías/Stripe (commit a5af30d): backend/revision_membresias.php + _ejecutar.php (CLI opcional), disparada por admin/_footer.php cada 7 días; tablas revisiones_periodicas y membresia_sincronizaciones; Stripe-Version fija (STRIPE_API_VERSION_VALIDADA=2026-02-25.clover) en stripe_api. Regla switches: renovacion_automatica ya no viene del form (manual/transferencia=0; stripe=lo que diga Stripe vía sync); manuales/transferencia con fecha pasada → estado vencida (membresias_marcar_vencidas). Caso Ramanujan (id 34, transferencia): admin desmarcó «Caduca» el 2/dic → hoy no vence nunca; su 🔁 se limpia.

- 2026-12-03: Pagos de membresías manuales/transferencia con comprobante (commit f33b5d6): tabla membresia_pagos (backend/membresia_pagos.php), sección «Pago de este periodo» en _membresia_modal.php (monto solo sugerido con pagoSugerido: otorgar/confirmar/Registrar pago; Editar no crea pago), panel/admin/membresia_pagos.php (fragmento historial + eliminar), botones «Registrar pago» (inicio = fin del periodo actual) y «Pagos (n)» en membresias.php.

## 2026-12-04 — Comisiones: lo que faltaba del wireframe (commit bf2bccc; pruebas + producción)
- El wireframe-programa-comisiones.html ya estaba casi completo (b5001ea, c0913c8). Huecos cerrados:
  - `_promocion_embebida.php`: «Comisión aplicable ahora» (de comisiones_estado_item(): General / Específica / programada «10% · General → 15% desde fecha» / excluido / gratis) + botón «Gestionar porcentaje en Comisiones».
  - `content/comisiones.php`: programa pausado o promotor bloqueado → «Enlaces para compartir» vacío (antes solo se ocultaba el kit), con mensaje; mensaje de vacío también en el kit (`_kit_promotor_catalogo.php`).
- Del wireframe se omitió a propósito el checkbox «Sin comisión» del editor de regla (c0913c8: la exclusión es solo «Elegible para promotores»), y la ficha del kit sigue en página propia en vez de panel lateral.

## 2026-12-04 — Comisiones igual al wireframe, segunda vuelta tras reporte de testers (commit 0081c19; pruebas + producción)
- Admin → Comisiones: orden Configuración → Contenidos para promotores → Comisiones específicas (ambas abiertas siempre) → Retiros (badge «N por pagar») → Promotores. Configuración con switches en tarjetas con ayuda y campos con sufijo %/días/$. Las tablas de esas dos secciones llevan data-sin-filtros (ya tienen filtros propios).
- Promueve y gana: catálogo en col-lg-7 con contador, filtros por tipo siempre visibles (aunque sean 0), tarjetas con % y precio; col-lg-5 = panel lateral oscuro con la ficha completa en iframe (panel/kit_ficha.php, que incluye content/kit_promotor.php con $kitEmbebido=true y avisa su alto por postMessage). En < 992px no hay panel: «Abrir kit» navega a la ficha como antes. #kitFiltros envuelve buscador+orden+tipos (lo usa el tutorial promueve-y-gana).
- Del wireframe sigue omitido a propósito el checkbox «Sin comisión» del editor de regla (c0913c8).

## 2026-12-04 — «Mi Proceso» en el menú principal (wireframe de comisiones) (commits 6e2a754, +v3.31; pruebas + producción)
- Los enlaces del menú viven en la tabla navbar_links (Admin → Enlaces del menú), no en código. Decisión de Eka: en producción el enlace «Mi Espacio» (id 27) pasó a «Mi Proceso» → https://arjuna.mx/plataforma/panel/dashboard.php?action=mis_quizzes, requiere_sesion=1; el resto del menú de producción NO se tocó (Tienda y Reto Arjuna siguen apagados, orden igual). Pruebas ya lo tenía. Seed en exportar_produccion.sql (id 9).
- CSS (platform.css, al final): nowrap en enlaces y chip de usuario (máx. 210px con «…», avatar sin aplastar), enlaces compactos 1101–1320px y en segunda fila 861–1100px. «Descarga la app» se quedó en su lugar (el wireframe lo pone junto al logo, pero Eka pidió no tocar el resto del menú).
- platform.css?v=3.31 (en pruebas nginx tenía cacheada una versión vieja bajo v=3.30); checkout.php venía en 3.18.

## 2026-12-04 — Mi Proceso según wireframe-mi-proceso-acciones.html (commit de9f5d4; SOLO pruebas)
- Producción no tiene el Mi Proceso nuevo (_mi_proceso.php no existe ahí; wizard_procesos.php/wizard_proceso_guardar.php son versiones viejas): no subir estos 3 archivos sueltos a producción.
- Estado de participación = usuario_wizard_procesos.estado con etiquetas nuevas (Sigo trabajando / Lo puse en pausa / Lo he soltado). Un solo campo: lista (chip + acciones rápidas), encabezado del detalle («Mi estado»). Se quitó de «Editar cambio» y de Valoraciones; actualizar_proceso conserva el estado si no llega.
- Historial con fecha y hora: wizard_procesos_historial_valores() lee usuario_wizard_procesos_historial («Estado del proceso: X.» / «Conveniencia percibida: X.», y las líneas viejas de actualizar_proceso). valor_rapido devuelve 'historial' para pintarlo sin recargar.
- Acciones: columna Realizada → modal «¿Qué efecto tuvo?» (Registrar después = sin_evaluar → «Efecto pendiente de registrar»); desmarcar = En curso y efecto a sin_evaluar. Menú por acción (dropdown, strategy fixed): En curso / Descartar (confirm) / Editar. Tipo Tarea/Evento en el popover de fecha. Automatización en actualizar_accion: fecha nueva + en_consideracion (sin estado explícito) → pendiente (responde 'automatica'); crear_accion sin fecha nace en_consideracion.
- «Pedir ideas a Arjuna»: operación ideas_acciones → wizard_procesos_sugerir_acciones() (OpenAI vía wizard_ia_solicitar_estructura + prompt del Asistente Arjuna), límite 12/hora por sesión; crear_acciones añade las elegidas como en_consideracion. Botón solo si wizard_ia_esta_lista().

## 2026-12-05 — Usuario DEMO en pruebas + diagnóstico para subir Mi Proceso a producción (commit 222866f)
- `scripts/seed_usuario_demo.php` (NO se despliega): crea `demo.pruebas@pruebas.arjuna.mx` (DemoPruebas) y `companero.demo@pruebas.arjuna.mx` (CompaneroDemo), ambas `es_prueba=1`, con datos en todas las pestañas de Mi espacio; el contenido se elige del entorno (omite e informa lo que no exista: rutas, grupos, audio). Regenerable: borra las dos cuentas (CASCADE + comisiones/retiros del promotor) y las vuelve a crear. Contraseña generada al vuelo (o `?p=` / argv[1]); nunca en el repo. Se niega en arjuna.mx. En pruebas se corrió con un wrapper temporal con token (`define SEED_DEMO_TOKEN` + require), borrado después (404 verificado). Pruebas: demo #154, compañero #155. Los admins pueden entrar sin contraseña con «Ver como cuenta de prueba».
- OJO del seed: el curso «a medias» nunca debe quedar al 100 % (la plataforma emite el certificado sola al abrir Mis cursos).
- `_mi_proceso.php`: selector de estado de la acción con `ps-1` + `min-width:10.5rem` (con `px-1` «En consideración» se encimaba con la flecha). Solo pruebas.
- Diagnóstico producción vs pruebas (comparando blobs remotos contra git): producción está EXACTAMENTE en el estado previo a Mi Proceso v2 (a80e34f/6ad0991/f30ca7b), sin hotfixes propios → no hay código que fusionar. Paquete a subir = b81df83 + 07a08ac + de9f5d4 + 222866f: wizard_procesos.php, wizard_proceso_guardar.php, mi_proceso_ics.php (nuevo), leccion_instrumento.php, leccion_instrumento_api.php, leccion_instrumento_pdf.php, panel/content/_mi_proceso.php (nuevo), quiz_dinamico_resumen.php, content/_leccion_instrumento.php, assets/leccion_instrumento.js, assets/leccion_instrumento_admin.js. TRAMPA: leccion_form.php de producción (165377e, subido con «Editar sesión») ya pide `leccion_instrumento_admin.js?v=11` pero el JS de producción es el viejo → nginx probablemente cacheó el viejo como v=11; al subir hay que pasar a v=12. Datos en producción (2026-12-05): 1 persona, 3 cambios, 11 acciones; migración aún no aplicada (se auto-aplica, solo agrega columnas/tablas/valores de ENUM); IA lista.

## 2026-12-05 — Mi Proceso completo en PRODUCCIÓN + usuario demo en producción (commits 7028a10, último de seed)
- Subidos a producción en una sola tanda los 12 archivos (b81df83 + 07a08ac + de9f5d4 + 222866f + 7028a10): wizard_procesos.php, wizard_proceso_guardar.php, mi_proceso_ics.php, leccion_instrumento.php/_api/_pdf, panel/content/_mi_proceso.php, quiz_dinamico_resumen.php, content/_leccion_instrumento.php, assets/leccion_instrumento.js + _admin.js (ambos ?v=12), panel/admin/leccion_form.php. Mi Proceso ya NO es «solo pruebas».
- Antes: respaldo JSON de las tablas usuario_wizard_* y leccion_instrumento* de producción (scratchpad, no en git) y ensayo de la migración sobre una copia en una base temporal local (borrada). Después: migración aplicada (8/8 columnas, 2/2 tablas), la persona real conserva 3 cambios / 11 acciones; prueba interactiva completa en producción con la cuenta demo (incluida «Pedir ideas a Arjuna» con IA real); instrumento activo (lección 57) carga con JS v=12 sin errores.
- quiz_dinamico.php sigue distinto en producción (columnas de narración/orientación de wizards, 652d6fc vs b77222b): es otra función de pruebas, Mi Proceso no la necesita.
- Usuario demo en PRODUCCIÓN (decisión de Eka, excepción explícita a «no copiar fixtures a producción»): `demo.pruebas@pruebas.arjuna.mx`, id 122, es_prueba=1, modo producción del seed (sin foro, pagos, comisiones, calificaciones, likes, grupos ni compañero; solo eventos sin cupo). Queda inscrito a un evento real próximo (sin cupo) y con membresía manual hasta 2026-12-25. Sin teléfono (también corregido en pruebas, id 154).

## 2026-12-05 — Admin centralizado, tanda de bajo riesgo (commit b5a7aac, en pruebas y producción)
- Borrar / Publicar-Ocultar de los listados (cursos, eventos, productos, noticias, actividades, cupones, promociones, navbar_links, landing_pages, membresias) ya no se copia: `admin_listado_acciones_basicas($conn, $tabla, [...textos])` en `panel/admin/_listado_acciones.php`. Listado nuevo con esas dos acciones → usar esa función.
- Buscador en vivo de cursos/eventos/productos/usuarios: ya no hay JS propio ni `*_buscar.php` (borrados también en el servidor). La tabla va dentro de `<div data-filtro-region>` y `assets/pf_tablas_admin.js` (sección 3) recarga la misma página con `?q=`. Nuevo listado con buscador del servidor → mismo patrón, no otro fetch.
- Slugs: `backend/slug.php` → `ra_slug()` (tabla fija de acentos; NO usar `preg_replace('/[^a-z0-9]+/i'…)` ni `iconv TRANSLIT`, que daban «introducci-n» / «introducci-on»), `ra_slug_unico()` y `ra_slug_de_formulario()` (slug escrito se respeta tal cual; vacío → se genera y se hace único con -2, -3). `foro_slugify()` ahora delega en `ra_slug()`.
- usuarios.php: contraseña temporal solo va a la sesión sin Ajax (antes se quedaba guardada y el aviso de respaldo nunca salía).

## 2026-12-05 — Notificaciones: audiencia por inactividad + contador (commit 03b1ef0, en pruebas y producción)
- Audiencias en `notificaciones_programadas_audiencias()`: nueva `inactivos` (días en condiciones_json como condición `inactivo_mas`, mismo motor que Personalizado) y `prueba` (solo cuentas es_prueba, para ensayar). Todas las demás excluyen cuentas desactivadas y de prueba (filtro en `notificaciones_resolver_audiencia()`, aplica también a las programadas).
- "A quiénes" del POST se lee SOLO con `notificaciones_audiencia_desde_post()`; el contador `panel/admin/notificacion_audiencia_contar.php` usa lo mismo → lo contado = lo enviado.
- Producción hoy: 54 reales, 36 sin entrar 30+ días (0 con app → el canal útil es correo). ultimo_login existe desde 2026-09-10; antes cuenta created_at.
- (commits 141401b y 50784e0) Mensaje corto de avisos hasta 1000 caracteres (`NOTIFICACION_MENSAJE_MAX`, columnas VARCHAR(1000) migradas en caliente). «También enviar a administradores»: `copia_admins` dentro de condiciones_json (con cualquier audiencia; `notificaciones_condiciones_para_guardar()`), unido en el resolvedor. Condiciones `es_admin` / `admin_especifico` (tipo 'admin'). Los admins cuentan como reales aunque tengan es_prueba=1 (en producción EKALA y Eka lo tienen).
- (commit 2ef5d71) Editor (pf_editor.js?v=29): capacidad `biblioteca` (activa por defecto en contexto admin; landing_form la apaga porque tiene su propio botón) → botón 🗂 «Elegir imagen ya subida», modal compartido que pide `accion=listar` a panel/admin/biblioteca_imagenes_api.php. `enviar_email()` pasa todo el HTML por `email_urls_absolutas()` (src/href relativos → https://dominio/…), porque el editor guarda /plataforma/uploads/… y en Gmail salía roto.

- 2026-12-06 — Correos: imágenes desbordadas (commit a821dfb). Las <img> del editor no traen tamaño y en Gmail salían a tamaño real fuera de la columna de 560px. `email_imagenes_responsivas()` en backend/mailer.php (llamada en enviar_email() tras email_urls_absolutas) añade style max-width:100%;height:auto en línea y width = ancho real del archivo (getimagesize, máx. EMAIL_IMG_ANCHO_MAX=496) para Outlook escritorio; imágenes externas sin ancho conocido no reciben width (no se estiran). Desplegado a pruebas y producción.

- 2026-12-06 — WhatsApp «�» en emojis (commit 1888fcc). La redirección de `wa.me/?text=` (302 → api.whatsapp.com/send/) cambia emojis de 3–4 bytes por U+FFFD (verificado con curl: 🙌 → %EF%BF%BD; «·» y acentos sí sobreviven). Kit de promotor (panel/content/kit_promotor.php) y botón Compartir (content/_compartir.php) usan ahora `https://api.whatsapp.com/send?text=` directo. Los wa.me con número fijo (footer, membresía, checkout) se dejaron: su texto no lleva emojis. NO volver a usar wa.me para textos con emojis.

- 2026-12-07 — Kit de promotor, PDF (commit 6b4bbca), pedido de testers por audio. panel/kit_volante.php y panel/kit_documento.php: dos botones «⬇ Descargar PDF» (assets/kit_pdf.js: html2canvas 1.4.1 + jsPDF 2.5.2 de jsdelivr, precargados) y «🖨 Imprimir» (window.print). Nombre automático con `kit_promotor_nombre_pdf()` (backend/kit_promotor.php), también en <title>. Documento: portada página completa, cuerpo paginado midiendo bloques en el clon (onclone) con títulos pegados a lo siguiente, pie .pie repetido por página. Gotcha html2canvas: un <svg> dentro de inline-block en medio de un renglón NO se pinta → en el clon cada .kit-qr/.qr/.qr-inline se reemplaza por <img> data:svg con width/height explícitos (sin ellos se recorta). Clase .pdf-captura solo en el clon. Probado con Playwright (escritorio y 390px) y QR decodificado con zbarimg.

- 2026-12-07 — RED DE MERCADEO (commit b381c6c) — SOLO EN PRUEBAS, producción NO tiene estos archivos. Unilevel 3 niveles en backend/red_mercadeo.php (requerido desde backend/comisiones.php). Tablas red_patrocinios (+_historial), comision_rangos; columnas comision_config.red_activa/nivel2_pct/nivel3_pct/cliente_permanente, comision_promotores.rango_minimo_id, comisiones.nivel/origen_promotor_id; índices únicos ahora (pago_id,nivel)/(membresia_suscripcion_id,nivel) — se quitó el ADD de uq_comisiones_membresia en comisiones_asegurar_esquema. Patrocinio: enlace (red_asignar_desde_cookie en index.php y panel/dashboard.php, cuenta creada ≤2 días con cookie arjuna_ref), correo EXACTO desde «Mi red» (acción red_sumar_por_correo en dashboard.php; solo sin patrocinador, máx 20/24h), admin (red_admin_accion). Rango = mejor entre mes actual y anterior, o rango mínimo. Niveles 2-3 en red_generar_niveles() tras cada vinculación; copian estado de la directa. Ventas reales = estado pendiente/disponible/solicitada/pagada + comprador es_prueba=0 (red_sql_venta_real). UI: panel/content/_comisiones_red.php, _comisiones_ayuda.php; admin panel/admin/_comisiones_red_seccion.php + retiros/promotores reescritos en admin/comisiones.php (rechazo ahora avisa). ⚠ Al desplegar a PRODUCCIÓN index.php, panel/dashboard.php, backend/comisiones.php o panel/*/comisiones.php hay que subir TODOS los archivos de la red juntos (si no: fatal por función inexistente). Doc del plan: https://claude.ai/artifact/Na5R6jutSpGquamnm4kHpL

- 2026-12-07 — Tutoriales: enlace para compartir (commit da25664, pruebas y producción). `tutorial_enlace_compartir($t, $paginaPegada='')` en backend/tutoriales.php (reusa tutorial_enlace + tutorial_normalizar_pagina): URL con SITE_URL; si la ruta es panel/* va como index.php?action=ingreso&volver=<BASE_URL/ruta?...&tour=slug> (probado: sin sesión entra y aterriza con el recorrido abierto; con sesión el guard lo manda directo); públicas van directo. Patrón con «*» o sin página → '' y en la edición se pega una URL concreta (GET enlace_pagina), con aviso si no cumple tutorial_coincide_pagina. Admin: botón «Copiar enlace» en la lista + tarjeta #enlace en la edición. Un admin que abra el enlace siempre cae en panel/index.php (regla de redirect_post_login): para probar, el botón «Probar».

- 2026-12-07 — Recorridos (driver.js) más claros (commit en content/_tutoriales.php, pruebas y producción): overlayColor #2b1d0e al 45% (antes negro 70%), stageRadius 12, popover blanco con box-shadow 0 0 0 3px #f7931e + sombra, tipografía heredada, «Paso N de M», botones 40px, Atrás oculto si está deshabilitado. Reporte de testers: «demasiado oscuro, el recuadro se confunde con la pantalla».

- 2026-12-07 — RED DE MERCADEO AHORA TAMBIÉN EN PRODUCCIÓN (b381c6c, a pedido del usuario). Migración verificada con PHP temporal: 49 comisiones intactas (mismos estados y montos, todas nivel 1), índices por nivel, 5 rangos sembrados, 0 patrocinios. Producción tiene retención 5 días (pruebas 15). Doc actualizado. La nota anterior «solo en pruebas» queda superada; sigue vigente: subir los 9 archivos de la red juntos.

- 2026-12-07 — Admin → Comisiones → Patrocinios: historial renombrado «Historial: quién entró a la red de quién», con explicación, encabezados claros, «El sistema, al registrarse» en vez de «automático», nombres enlazados al árbol y «Cuenta eliminada» (commit 663deef, pruebas y producción). Explicador publicado (artifact privado) «Regalos, referidos y cupones»: https://claude.ai/code/artifact/bb4b2179-4aeb-4b2b-a4bc-73ead2c1ae42. Corrección: entrar a la red por enlace = registrarse mientras la cookie arjuna_ref sigue vigente (30 días); los «2 días» son solo el chequeo interno de cuenta nueva (doc del plan corregido).

- 2026-12-07 — Admin → Comisiones en tarjetas (panel/admin/comisiones.php, script al final): convierte cada .accordion-item de #comisionesAdmin en tarjeta + un panel único; los paneles conservan «collapse show» (para que bootstrap.Collapse.show() de los partials por #reglas/#elegibles no rompa) y se ocultan con `hidden`. Inicial: hash > sección abierta por el servidor que no sea conf/ele/reg (esas tres vienen siempre abiertas) > conf. Estilo activo en línea porque el tema pisa border-warning. Pruebas y producción.

- 2026-12-07 — Dashboard del admin (panel/admin/index.php) rehecho con datos reales (commits 28708e7 + fix): REAL = usuarios es_prueba=0 AND rol<>'admin'; ventas = pagos confirmado + modo live; fecha de pago = COALESCE(fecha_pago, fecha_validacion, created_at). Periodo ?dias=7|30|90|365 vs periodo anterior; Chart.js 4.4.1 (jsdelivr). Membresías con tarjeta viven en Stripe → «ingreso mensual estimado» con precio de membresías activas. membresia_pagos NO existe en producción hasta el primer pago manual: el dashboard lo comprueba con SHOW TABLES. panel/index.php (inicio admin): sus 4 contadores también reales. Prod al desplegar: 58 cuentas reales, 21 activas en 30 días, 5 ventas reales ($1,710) en 30 días.
- 2026-12-07 — Dashboard: filtro ?quien=reales|admins|prueba|todos + desglose por tipo de cuenta y modo (live/prueba). Admin = rol admin aunque es_prueba=1.
- 2026-12-07 — Matomo: matomo_snippet() no rastrea admins ni cuentas es_prueba (matomo_excluir_visita) y les deja cookie arjuna_sin_analitica=1 (1 año); el snippet no carga si esa cookie existe. Visitas anteriores de admins siguen en Matomo (excluir IPs allá si se quiere limpiar).

## 2026-12-07 — Tutorial «mi-red» (ed43d05)
Semilla nueva en backend/tutoriales.php (slug mi-red, audiencia promotores, auto=0, se envía por enlace): 4 pasos sobre #comisionesRed, #redEquipo, #redInvitaGrupo y #redSumarCorreo (ids añadidos en panel/content/_comisiones_red.php). Desplegado a pruebas y producción. Enlace prod: https://arjuna.mx/plataforma/index.php?action=ingreso&volver=%2Fplataforma%2Fpanel%2Fdashboard.php%3Faction%3Dcomisiones%26tour%3Dmi-red

## 2026-12-07 — Tutoriales en el admin + «otorgar-acceso» (1850363)
El motor content/_tutoriales.php ahora también se incluye en panel/admin/_footer.php. Semilla otorgar-acceso (audiencia admins, pagina panel/admin/usuarios.php, 7 pasos; anclas #usuariosBuscar y [data-tour="dar-acceso"]). Productos de tienda NO tienen «Dar acceso»: la vía es cupón 100% de un solo uso con alcance al producto. tutorial_enlace_compartir: páginas panel/admin/ van directo (redirect_post_login manda admins a panel/index.php e ignora volver). Desplegado a pruebas y producción.

## 2026-12-07 — Usuarios: Ver perfil, revocar membresía real, grupos (1b3429d)
Nuevo panel/admin/usuario_ver.php (datos, membresía + historial, grupos agregar/quitar, cursos/eventos + Dar acceso; reutiliza _membresia_modal y _acceso_modal, volver=usuario_ver.php añadido a las listas blancas). backend/membresia_revocar.php: revocar cancela primero en Stripe (DELETE subscriptions/{id}; 404/ya cancelada = ok) y luego estado=cancelada, renovacion_automatica=0. Antes «Quitar» solo cambiaba la base y el webhook invoice.paid la reactivaba. Desplegado a pruebas y producción.

## 2026-12-07 — QR en blanco en PDF del kit (iPhone)
kit_volante/kit_documento generan window.KIT_QR_PNG (canvas) y kit_pdf.js (v=2) lo usa en el clon en vez del SVG como <img>, que Safari iOS pinta en blanco. Desplegado a pruebas y producción.

## 2026-12-07 — Foto de perfil (45ec287)
Mi perfil: subir/quitar foto (recorte cuadrado 512px en el navegador, JPEG). backend/perfil_avatar.php (csrf json, procesar_subida_imagen a uploads/avatares, getimagesize, borra la anterior, actualiza avatar_cache y $_SESSION[avatar]). backend/avatar.php: avatar_url/avatar_contenido/avatar_borrar_archivo; usado en content/navbar.php (3 sitios), perfil_publico, foro/tema.php (tema y respuestas), admin usuario_ver. CSS .pf-user-avatar-foto, platform.css v=3.32 (también index.php raíz). En prod los endpoints sin csrf dan 404 (página del hosting), igual que perfil_actualizar.

## 2026-12-07 — Usuarios: botón Opciones con modal + grupos desde el perfil
Tabla de usuarios solo informativa + «Opciones» (modal #usuarioOpcionesModal llenado desde <template class=pf-usuario-opciones> de la fila). _footer.php: pfFilaDe() usa [data-ajax-fila-id] si el form no está en una tr; dispara pf:fila-actualizada / pf:fila-eliminada. usuario_ver: Nuevo grupo / Configurar grupos / Editar grupo. Tutorial otorgar-acceso v2. Desplegado.

## 2026-12-07 — Propuesta de portada como portada en pruebas (3816e49)
index.php: si el host de SITE_URL contiene «pruebas.» (y no es 404 ni ?portada=actual) hace require de propuesta-inicio.php con $propuestaComoPortada=true. Desplegado SOLO a pruebas: index.php de producción queda en 45ec287 a propósito (el cambio es inocuo allí, pero el usuario pidió solo pruebas). Para aprobarla en producción: pasar sus secciones a index.php y borrar la barra/selector A-B.
- 2026-12-07 (commit 2e2c0b1, SOLO pruebas): propuesta-inicio.php y video alineados a la «Nomenclatura global» de checklist.txt: Cuenta Arjuna, sin Membresía para visitantes, sin «10 días», «Caminas en compañía», Promueve y gana sin lenguaje devocional (comisión por compras), facilitadores sin jerarquía. Video reconstruido desde el transcript (video.html/grabar.py en el scratchpad); narración regenerada completa (líneas 6 y 8 cambiaron) — la API volvió a omitir oraciones finales en 4 y 6: verificar SIEMPRE con whisper. Videos ?v=4. index.php (portada de producción) aún dice «Facilitador principal».
- 2026-12-07 (commit e134b37, pruebas+producción): foro — doble publicación de respuestas. Causa: el redirect tras responder es tema.php?id=X#respuesta-N; si solo cambia el #ancla el navegador NO recarga → «no hace nada» → la gente da más clics y cada clic insertaba. Arreglo: botón desactivado mientras envía (tema y nuevo tema), reload forzado si solo cambia el ancla + scrollIntoView al cargar, y responder.php deduplica (mismo usuario+tema+contenido en 2 min, sin eliminadas). Ojo: los .alert con .d-none no se muestran con style.display (d-none es !important) — usar classList.
- 2026-12-07 (commit 139356d, SOLO pruebas): propuesta-inicio.php con el copy «Base V3 · Copy Final» del admin (N4). Decisiones del admin que anulan reglas previas SOLO en esta portada: la ruta «Caminar en comunidad» → Membresía Camino Arjuna y su FAQ son visibles sin sesión; vuelve «No caminas solo»; se quitó el bloque Promueve y gana; equipo = cofundadores (Srivas, Krishna, Nimai, Eka). CTA según estado: $tieneExperiencia = inscripción a curso/evento, fila en progreso o membresía activa. El video aún dice «Caminas en compañía» y «Tu Cuenta Arjuna es gratis» (no se re-hizo con V3).
- 2026-12-08 (0f1aae8 pie centrado → pruebas+producción; d7f6df9 → SOLO pruebas): foto de Eka (team-4-192.webp, recortada de la selfie) y video regenerado con el copy V3. Narración: «Arjuna» se escribe «Aryuna» en el texto de la TTS (pedido del usuario: j sánscrita = y); «Bhagavad Gita» completo a veces sale «vaga badgita» → en el tramo 5 se dijo «la Gita». Videos ?v=5. Fuentes del video en el scratchpad (video.html con 4 cofundadores; respaldo video_v4.html.bak).

## 2026-12-08 — Portada nueva en producción
- index.php sirve propuesta-inicio.php en todos los hosts (commit 4c41515). ?portada=actual = anterior (noindex). propuesta-inicio.php directo → 301 a raíz.
- Hero: los dos titulares (A Gita / B suave) rotan cada 6 s en un único h1 (pedido del cliente por nota de voz). Barra morada y selector A/B eliminados.
- Subidos a producción el video ?v=5, póster, camino-luz/caos-a-claridad y team-2/3/4.

## 2026-12-08 — Foto con cámara en foro + Alaksya (commit 8847578)
- pf_editor.js v=30: botón 📷 (pointer:coarse, capture=environment); reducirImagen() 1920px JPEG 0.85 para botón y pegado; aviso «Subiendo imagen…» + pfSubidasPendientes.
- Portada: Alaksya team-5-192.webp, grid row-cols-xl-5, «Conoce al equipo». Video sigue con 4 cofundadores (no regenerado).

## 2026-12-08 — Plataforma asíncrona (pf_nav.js, commit b7f4615)
- plataforma/assets/pf_nav.js va como PRIMER script del head en los 8 layouts (content/head.php, foro/inc/header.php, panel/admin/_header.php, panel/index.php, panel/dashboard.php, panel/kit_ficha.php, index.php, propuesta-inicio.php).
- Enlaces y formularios cambian de página con fetch, sin recargar. Para JS nuevo: usar `pfNav.ir(url)` / `pfNav.recargar()` en vez de location.href / reload, y reinicializar en `document.addEventListener('pf:pagina', ...)` en vez de solo DOMContentLoaded.
- Salida de emergencia: `data-no-async` en un enlace/form, o `<meta name="pf-nav" content="recargar">` en la página destino.
- Los scripts en línea se ejecutan con eval indirecto (const/let de nivel superior → var). El botón de Google (g_id_onload) se re-pinta solo.
- quiz_dinamico.php NO se subió a producción (producción sigue en 6ad0991; 92fd68e «Wizard: reproductor de narración» solo está en pruebas).

## 2026-12-08 — Red Arjuna v1.1.1, fase 1 / P0 (commit 90b0345, pruebas y producción)
- backend/comisiones_planes.php (incluido desde comisiones.php). Bandera `comision_config.motor_planes` (0 por defecto = cálculo anterior intacto).
- Con motor=1: planes versionados (comision_planes/_items) → resolución producto → % específico → categoría → general; presencial/físico no heredan la general; base sin IVA; tope; retención por tipo; instantánea en comision_ventas; N2/N3 al CONFIRMAR el pago.
- Reembolsos/contracargos: comisiones_venta_reversion() → comisiones_reconciliar() con ajustes (comisiones.movimiento='ajuste', ajuste_de_id). Webhook: charge.refunded, charge.dispute.* (hay que suscribir esos eventos en Stripe).
- Planes de la v1.1 sembrados como BORRADOR. Auditoría en comision_auditoria.
- v1.1.1 solo corrigió el simulador 70/30: directa redondeada a centavos, origen redondeado, vendedor = resto (aplicar así al implementar ventas compartidas, P1).
- Pendiente P1/P2: separar origen comercial de patrocinio + 70/30, invitación con aceptación/expiración, estados de rol, roles Facilitador/Mentor/Creador, nombres y logos de rango (logos propuesta en assets/img/rangos, solo pruebas, pendientes de aprobación), rango mínimo con motivo/vencimiento, descuentos/becas de promotor.

## 2026-12-08 — Pagos: «Editar compra» (commit a963a8a, pruebas y producción)
- Botón en cada fila de pago (no membresía ni combo) → modal _pago_editar_modal.php → pago_editar.php → backend/pagos_edicion.php::pago_editar().
- Cambia curso/evento/producto, monto y cantidad; motivo obligatorio; bitácora pagos_ediciones. Acceso = pago confirmado, así que cambia al instante; evento anterior se cancela si no hay otra vía, el nuevo se inscribe.
- Comisiones: comisiones_recalcular_pago() las rehace con el mismo promotor (comisiones_vincular_pago acepta $promotorForzado), conserva disponible_at; si hay solicitadas/pagadas no toca nada y avisa.

## 2026-12-08 — Membresías solo con tarjeta (commit 347fd52, pruebas y producción)
- content/membresia.php: solo pestaña de tarjeta (débito/crédito) por el cobro automático. OXXO (membresia_oxxo_visible_para_usuario_actual()=false), transferencia y ventanilla ya no se ofrecen; membresia_transferencia.php solo completa una transferencia pendiente previa.
- Suscripciones Stripe (membresia_iniciar.php y checkout_combo_iniciar.php) con payment_settings.payment_method_types=['card']. checkout.php oculta Transferencia/Ventanilla en modo combo.
- Suscriptores OXXO existentes siguen con vouchers mensuales (cron); no se tocaron.

## 2026-12-08 — Red Arjuna v1.1.1 completa: P0 restante + P1 + P2 (commit 6d0775f; en pruebas, producción pendiente de deploy)
- Todo detrás de interruptores en comision_config, en 0: relaciones_v11, reparto_compartido y recurrencia_activa (estos dos exigen motor_planes), descuentos_promotor. Encender pide motivo (red11_admin_accion red11_config).
- backend/red_relaciones.php: origen del cliente (comision_origenes + _historial; red11_origen_registrar nunca sobrescribe; migración manual desde admin), términos/estados del promotor (invitado/activo/suspendido/retirado; existentes = terminos_version 'legado'), invitaciones (red_invitaciones; token solo hash; 20/24 h), comisiones_atribucion() por escenarios + reparto 70/30 (origen=round(c*pct), vendedor=c−origen), elección neutral del comprador en checkout (backend/pagos/reparto_eleccion.php), recurrencia de membresía por cobro (cobro_ref; webhook invoice.paid subscription_cycle → comisiones_renovacion_membresia), descuentos/becas de promotor (cupones.origen promotor|beca, comision_becas_cupo), rango mínimo con motivo/vencimiento, rangos v1.1 con logos (assets/img/rangos).
- Llaves únicas nuevas: comisiones uq_com_pago_v11 (pago_id,nivel,reparto_rol) y uq_com_memb_v11 (membresia_suscripcion_id,cobro_ref,nivel,reparto_rol); comision_ventas uq_ventas_memb_cobro. Las viejas se eliminan.
- backend/roles_arjuna.php (P2, sin interruptor: solo aparece con rol/asignación): usuario_roles, rol_facilitacion, rol_mentoria(+_notas, avance con consentimiento), rol_mentoria_comercial, rol_asistencia, rol_solicitudes, contenido_permisos, contenido_propuestas (separación de funciones; publicar crea contenido oculto). Admin → Roles y acompañamiento (panel/admin/roles.php). Pestañas del panel: acompanamiento, facilitacion, mentoria, mentoria_comercial, creador.
- Admin → Comisiones: sección «Relaciones v1.1» (_comisiones_relaciones_seccion.php); estado/rango mínimo de promotor ahora en modal.
- exportar_produccion.sql actualizado y validado (import doble en scratch).
- 2026-12-08 (ea2c1bc): red11_inv_avisar / red11_inv_avisar_aceptada → la invitación por correo manda notificación + correo (tipo red_invitacion) a la persona invitada; al aceptar, notificación + correo a quien invitó. Motor de planes encendido en pruebas (auditado). Stripe LIVE: la llave local no tiene webhook endpoints; TEST tiene uno deshabilitado solo con payment_intent.succeeded.

## 2026-12-09 · Roles Arjuna v3.0.1
- Wireframe v3.0.1 integrado (commit 187c524) tras comision_config.red_v3; desplegado y encendido SOLO en pruebas. No subir a producción sin pedirlo. Ver backend/red_v3.php.

## 2026-12-09 · Sesión permanente en la app Android
- backend/sesion_app.php + tabla sesiones_app (commit 9220cff). Cookie ra_app_sesion de 1 año solo con UA AcademiaArjunaApp/. Las notificaciones push no dependían de la sesión (push_dispositivos no se desactiva al cerrar sesión), pero el re-registro del token FCM sí.
- 2026-12-09 · Promueve y gana v3 (8b0510a): 5 pasos + pestañas; orientación la registra un certificado; seguir a cualquier promotor activo. Solo pruebas.
- 2026-12-09 · Registro «Solicitar unirme al programa» (6478f5f): tabla promotor_solicitudes, activación inmediata, WhatsApp obligatorio, banco opcional. Solo pruebas.
