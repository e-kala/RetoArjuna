# Registro de cambios — Academia Arjuna

Un renglón por cambio, del más reciente al más antiguo. Hora del centro de México.
Columnas: **Pruebas** = pruebas.arjuna.mx · **Producción** = arjuna.mx (✅ subido · — no subido).

## 2026-12-31

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 01:52 | Wizard W04 (4.ª actualización): «Volver a donde estabas» al abrir un Wizard desde Mis Wizards/evidencia o desde curso/evento (solo rutas propias; se recuerda al recargar). Aviso de la vista previa corregido (7870f56) | ✅ | — |
| 01:50 | Wizard W07: dictado editable que no envía ni avanza (cancelar, terminar, sin permiso de micrófono); la consulta de voz deja la respuesta en el campo para revisarla; la narración y el audio de un documento ya no suenan a la vez; la voz dice «Aryuna» (72e6de8) | ✅ | — |
| 01:49 | Wizard W05 y W06: el paso, «Aclarar» y el resumen comparten el mismo contexto, con las correcciones de la tarjeta (la última manda); «quiero terminar» pregunta qué quiere la persona en vez de cerrar; la tarjeta separa sensación, emoción, intención, conducta y apoyo, tiene un esquema opcional con su versión en texto y en el celular se compara por aspecto (7d52ea0) | ✅ | — |
| 01:42 | Wizard W03: una sola tarea activa (la confirmación sustituye al formulario bajo la respuesta), bienvenida permanente con formato, historial plegable en Bloques; recargar ya no acepta en silencio ni repite el turno; sin desborde a 360 px (c7b0ea0) | ✅ | — |
| 01:38 | Wizard W02: modalidad Chat/Bloques obligatoria en el editor y guardada en cada sesión (los recorridos iniciados conservan la suya; «Híbrida» solo en Wizards anteriores); elegir un cambio dentro de una pregunta sin vínculo es solo referencia (no mueve cadena ni pide altas); con vínculo, pasar a otro cambio pausa la práctica actual (56e5ac5) | ✅ | — |
| 01:32 | Wizard W08: la vista previa ya no escribe en Mi proceso; «Agregar cambio» y «Agregar acción» quedan como ensayo de la prueba (a088ebd) | ✅ | — |
| 01:26 | Wizard W01: «Continuar sin guardar» y confirmar acciones fallaban siempre (faltaba cargar quiz_dinamico.php); el error ahora da un código de correlación sin texto personal (e43f944) | ✅ | — |

## 2026-12-25

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 11:53 | Wizard: cada bloque elige «Intervención de Arjuna» (texto protegido, personalización controlada, conversación adaptativa, bifurcación autorizada) y «Tipo de etapa» (normal, informativa, opcional, obligatoria, terminal); un texto protegido se muestra íntegro y con formato (saltos de línea, **negritas**). La pregunta personalizada conserva narración, orientación y ayuda; ya no se repite la pregunta de cierre. Tarjeta comparativa por pregunta (citas comprobadas vs. interpretación de Arjuna, corregible, sin inventar). Vista previa con mensajes de prueba. Incluye el recorrido del 24-dic que estaba sin commitear (13bc469) | ✅ | — |

## 2026-12-24

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 14:43 | Wizard: cada recorrido puede seguir como formulario (igual que ahora), conversación o híbrido. En conversación se ve el historial, se puede pedir una aclaración sin avanzar y hay que confirmar lo que Arjuna entendió antes de seguir. La IA solo salta a un bloque que el admin marcó como cubrible y nunca por encima de uno protegido. Si la persona dice que está cansada, aparecen «Salir y guardar» y «Continuar explorando»; «guardar y salir» sale directo. Al volver, Arjuna recuerda la última respuesta y pregunta si se retoma, se actualiza o se cambia la referencia. La narración puede ser literal o con sus palabras, con silencios escritos como [Pausa de N segundos] que no se pronuncian, y botones Pausar, Repetir y Detener; el micrófono no vuelve a narrar si ya se escuchó. Un mensaje informativo se continúa sin pedir respuesta. | ✅ | — |
| 14:08 | Wizard: al cerrar se puede apagar el resumen, las preguntas para seguir avanzando y la lista de respuestas. Cada pregunta de texto puede permitir omitirla con «Pasar» o «Terminar sin añadir nada»; «paso» escrito o dicho no entra en el resumen. | ✅ | — |
| 12:25 | Analítica: las visitas de un admin o de una cuenta de prueba no se cuentan, tampoco las páginas que abrió antes de entrar; el panel de administración nunca se guarda (33cd645) | ✅ | ✅ |
| 03:40 | Estabilidad: metodología (`METODOLOGIA.md`), migraciones (`scripts/migrar.php`) y pruebas de Wizard, comisión y analítica (`scripts/probar.php`). El tráfico ya no carga Matomo: se mide en tablas propias. En pruebas y en producción se importó el histórico (1 554 visitas, sitios 1 y 2), se cerró el respaldo del API y se sacó `matomo/` de la web. Respaldo SQL fuera de `public_html` (8 568 725 bytes en cada entorno). | ✅ | ✅ |

## 2026-12-22

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 23:22 | Wizard: nuevo interruptor por pregunta «Mostrar al usuario la lista de sus acciones» — desplegable con las acciones de todos sus cambios (agrupadas por cambio) y «＋ Agregar una acción nueva» vinculada al cambio que elija; elegir una acción también fija su cambio («Trabajando en»); en una pregunta de opciones sin opciones, la acción es la respuesta. Columna nueva `mostrar_acciones` (se crea sola) (fe4d9ac) | ✅ | ✅ |
| 20:46 | Clonar evento: en la ventana se elige qué lecciones copiar y qué partes (materiales y videos, instrumentos, quizzes, Wizards, kit promotor, regalo, landing); los audios siempre van con su lección (ff73bd9) | ✅ | ✅ |
| 09:00 | Eventos: botón «📄 Clonar» en la lista de eventos — copia el evento con sus lecciones (audios con archivo propio, materiales, videos, instrumentos, quizzes, Wizards clonados), kit promotor, regalo y su landing; todo nace oculto; con «nueva fecha de inicio» se recorren todas las sesiones (4d0d1fc) | ✅ | ✅ |

## 2026-12-20

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 10:36 | Wizard: si se elige «Otro» y después un cambio existente, el formulario de cambio nuevo se cierra (selector de inicio y selector dentro de la pregunta) (a3f82e7) | ✅ | ✅ |
| 10:32 | Wizard: si una pregunta de opciones no tiene opciones propias pero sí el menú de cambios (ej. la 1 del Wizard 15), ese menú es su respuesta: un solo selector dentro de la pregunta (antes salía el selector y además un campo de texto); el editor ya no la marca como error (acce1e4) | ✅ | ✅ |
| 10:22 | Wizard: una pregunta de opciones sin opciones (ej. la 1 del Wizard 13) ya no atora el recorrido: se responde con texto y, si muestra el menú de cambios, el cambio elegido llena la respuesta; el editor avisa y no deja guardar así (76c5fb9) | ✅ | ✅ |
| 10:13 | Wizard: la IA se puede activar aunque el Wizard tenga el «para qué» vinculado (con IA, al terminar se pide confirmar «¿Lo guardamos en Mi proceso?»; sin IA sigue igual); la tarjeta de cambios dentro de una pregunta ahora es el mismo desplegable «¿Con qué cambio quieres continuar?» con «Otro» (078b2eb) | ✅ | ✅ |
| 10:03 | Wizard: barra fija «Trabajando en: …» con el cambio elegido, visible durante todo el recorrido (al hacer scroll queda arriba; se actualiza si se cambia desde «Tus cambios»; también en el panel de la lección y en vista previa) (aff0e28) | ✅ | ✅ |
| 09:54 | Wizard: la vista previa del admin muestra el selector «¿Con qué cambio quieres continuar?» (con sus propios cambios y «Otro») igual que el recorrido real; la vista previa no escribe en Mi proceso (575a8ab) | ✅ | ✅ |
| 09:52 | Editor de Wizard con sesiones (protegido): «Preguntas y ramas» se abre sola y muestra la estructura completa en solo lectura (tipo, enunciado, ayuda, opciones y a dónde lleva cada una); antes solo se veían los interruptores de IA y parecía vacío (ce0877b) | ✅ | ✅ |
| 09:31 | Wizard: en la tarjeta «Tus cambios» de una pregunta cada cambio se puede tocar para elegirlo como el cambio con el que se trabaja ese Wizard (queda marcado «Trabajando en este»; también uno recién creado con «Agregar más cambios»); funciona también en la vista previa de Wizards sin publicar (298ebe3, f0f0eda) | ✅ | ✅ |
| 09:20 | «Experiencias y aprendizajes» → ficha de evidencia: el vínculo con Mi proceso ahora se elige en dos pasos (Sin vínculo / Un área de vida / Un cambio / Una acción → luego el elemento); cambios agrupados por área y acciones por cambio (4e15804) | ✅ | ✅ |
| 09:18 | Wizard: el selector «¿Con qué cambio quieres continuar?» trae al final «Otro: crear un cambio nuevo…» (abre el formulario en línea) y aparece aunque la persona no tenga cambios activos (df7436b) | ✅ | ✅ |
| 08:35 | Trayectoria de Facilitador(a) Arjuna (prototipo v0.5): pestaña «Mi trayectoria» (hitos, reconocimientos de participación y cumplimiento, solicitud con evidencias privadas elegidas, formación y práctica, asignación); Admin → Trayectoria de facilitación (expediente, orientar/aceptar, rúbrica y acreditación, asignación sin cierre automático, configuración); retos obligatorios por lección; reconocimiento automático por sesiones opcional por evento (apagado); «Líneas de meta por corroborar» en Facilitación (d64bfd9). En prod, dashboard.php parcheado a mano | ✅ | ✅ |
| 04:55 | Wizards 3a, resto: menús de área/cambio/acciones y operación que la estudiante confirma antes de tocar Mi proceso; cadenas por cambio dentro del curso/evento («¿Con qué cambio quieres continuar?», siguiente punto, Mis Wizards con filtros); «Experiencias y aprendizajes» con fichas, autoevaluación, vínculo opcional, perfil con «Ver respaldo» y diagnóstico del Asistente Arjuna a solicitud; permisos por evidencia y persona; «Proponer como evidencia» en el foro para facilitadores; instrumentos con versión, objetivo y criterio (d5dfbea) | ✅ | ✅ |
| 04:25 | Admin: la cabecera con el botón ← queda fija al hacer scroll (como la barra lateral) y nuevo botón «Ir arriba» abajo a la derecha (ef01708) | ✅ | ✅ |
| 04:18 | Admin: el botón ← de la cabecera regresa al nivel anterior (formulario → su listado, lecciones → curso/evento, quiz → lección, Funciones → Wizards); solo las herramientas principales regresan al panel (7aaf6fa) | ✅ | ✅ |
| 04:05 | Wizards 3a, entrega 1: un Wizard vigente por lección/sesión, clonar (ID nuevo, sin destino), vincular/sustituir con historial (quien empezó el anterior lo termina), versión y lección fijadas en cada sesión, catálogo versionado de Funciones (11) con principal + secundarias (8642d4d). Lista de conflictos en prod: ninguno | ✅ | ✅ |
| 03:50 | Lecciones: «¿Dónde se muestra la grabación?» (antes/después/[grabacion]), Espacio en el título del colapsable ya no lo abre/cierra, colapsable con check «Ya lo revisé» (612907b). En prod, head.php/dashboard.php/landing_form.php solo con ?v= (sin enlaces cortos) | ✅ | ✅ |

## 2026-12-16

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 19:13 | Usuarios: rol de cuenta Usuario Arjuna/Administrador (Instructor retirado del desplegable) + sección Roles y acompañamiento en Opciones (0e09bcf) | ✅ | ✅ |
| 22:55 | Wizard: «Agregar más cambios» al elegir cambio + opción por pregunta «Mostrar al usuario la lista de sus cambios» (5397b6b) | ✅ | ✅ |
| 20:25 | plataforma/salud.php: chequeo de salud (200 OK / 503) para monitores externos | ✅ | ✅ |
| 16:27 | Editor admin: el autoguardado espera a que cargue _autosave.js (error «reading iniciar» al editar evento) + aviso PHP de comisión programada; pf_editor.js?v=33 | ✅ | ✅ |
| 08:51 | Enlaces cortos, fase 1: arjuna.mx/cursos, /eventos, /membresia, /tienda, /noticias, /app, /proximo-evento, /curso/…, /evento/…, /producto/…, /noticia/…, /ruta/…, landings en la raíz (/no-mas-vueltas-2.4), /ingresar, /registro, /mi-espacio. Las direcciones viejas mandan 301 a las nuevas; canónica, sitemap, Compartir, menú, catálogos y portada ya usan las cortas; las landings no pueden llamarse como una sección (53e4a59, adc2854, ddae324) | ✅ | — |

## 2026-12-15

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 22:20 | Admin → Métricas → «Usuarios simultáneos»: cuántas personas con sesión tienen la plataforma abierta a la vez (foto cada 5 min, con visitantes totales de Matomo): ahora, pico del periodo, pico diario promedio, hora más cargada, por día y por hora; para elegir servidor (3e3ebc8) | ✅ | ✅ |
| 18:30 | Caídas del sitio: el robot de IA de Meta recorría sin fin ingreso↔registro (volver anidado, ~30 mil páginas/día desde el 10/12). Se corta el bucle, ingreso/registro con nofollow, robots.txt las excluye y .htaccess bloquea a meta-externalagent; además los .txt/.md de la raíz (credenciales.txt, notas) ya no se sirven por web (cddee18) | ✅ | ✅ |
| 12:45 | Mi proceso con el diseño del wireframe Dic26 v1: pestañas Mis cambios / Mis Wizards / Experiencias, tutorial en ventanita, buscador, menú de acciones dentro de cada tarjeta, detalle como ventana con bloques desplegables y tarjetas tipo evidencia; junto con trabajo de Codex del 14/12: historial del para qué, borrador del para qué en el instrumento, `/plataforma/` sin aviso de error, portada con botón de llamada (ee9f7c4) | ✅ | ✅ |

## 2026-12-13

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 22:40 | Editor del foro y de lecciones/contenidos: al tocar una imagen se puede recortar (alto: muy delgada/delgada/media/alta/otro), elegir qué parte se ve (arriba/centro/abajo) y su ancho; el foro conserva esos ajustes de forma segura (00a5c79) | ✅ | ✅ |
| 22:10 | Wizard: el contador ya no dice «Bloque 9 de 8»; las preguntas que agrega Arjuna se quedan en el bloque actual como «pregunta extra» (0709e0a) | ✅ | ✅ |
| 21:45 | Wizard: al enviar la última respuesta ya no se queda en «Guardando tu respuesta…» (el resumen con IA se arma después y «¡Terminaste!» avisa «Arjuna está preparando tu resumen…» hasta que aparece; si la conexión se corta, la pantalla continúa sola). «Salir y guardar» en página completa regresa a la lección, curso, evento o Mi proceso de donde se abrió; en el panel de la lección avisa «Tu avance quedó guardado» (91d18fc) | ✅ | ✅ |
| 10:35 | Sesión «Día 2 · Reto de la Voluntad Propia» (Reto Arjuna Online, lección 62): tarjeta «Recurso interactivo» que abre «Del discernimiento a la voluntad propia» v1.7, solo para quien tiene acceso a la sesión, con barra «Volver a la sesión»; acceso directo al HTML bloqueado (dc1fdbc, 7eaaf10) | ✅ | ✅ |
| 10:30 | Foro: editor con títulos, tamaño y tipo de letra, subrayado, tachado, color y alineación; el foro conserva esos estilos de forma segura (ddc6309) | ✅ | ✅ |
| 08:10 | Mi proceso «Pedir ideas a Arjuna»: si la IA falla de forma pasajera reintenta sola una vez y deja el motivo real en logs/errores.log (antes solo decía «Arjuna no pudo generar ideas») (a8be4c4) | ✅ | ✅ |
| 07:42 | Wizard: al terminar, los cambios y acciones sí llegan a Mi proceso (la IA ya no omite un cambio que ya existía) y «¡Terminaste!» muestra qué quedó guardado; nuevo «Editar mis respuestas» (precarga lo contestado) junto a «Hacerlo de nuevo (en blanco)»; trabajo de Codex: Wizard/instrumento con «para qué» ligado a un cambio, ligas «Wizard completado» y «Mis Wizards» (434c2f3) | ✅ | ✅ |
| 05:38 | Wizard: «Salir y guardar» ya no manda a una página inexistente con código de error (E-261212-98C5/WCBA/B0D9); ahora va a Mi proceso con aviso «Tu avance quedó guardado», y dentro de una lección solo cierra el panel (3fcb831) | ✅ | ✅ |

## 2026-12-12

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 13:55 | Mi proceso: la etiqueta amarilla «Por confirmar» se cambió por «✓ Con para qué», que solo aparece si el cambio ya tiene para qué; sin para qué no sale etiqueta (pedido de admin) (627e746) | ✅ | ✅ |
| 12:10 | arjuna.mx/foro/… (copia vieja del foro que daba error 500) ahora redirige al foro actual /plataforma/foro/…, conservando la ruta y los parámetros (bc5a6fd) | ✅ | ✅ |
| 11:59 | App Android 1.4: las ligas de arjuna.mx (index.php, foro, panel) tocadas en WhatsApp/correo abren la app si está instalada (App Links + .well-known/assetlinks.json); descarga y login con Google siguen en el navegador; WebView a pantalla completa. Aviso de actualización automático (e8ce5af, 0fa74ac) | ✅ | ✅ |
| 11:32 | Tutorial «Cómo usar el Wizard» (index.php?action=tutorial_wizard), con 12 capturas reales del celular; enlace «¿Cómo funciona?» en la tarjeta del Wizard y «Cómo usar el Wizard» en Mi proceso (319ffa1) | ✅ | ✅ |
| 11:08 | Lección: una liga directa sin sesión ya no rebota al curso/evento; pide iniciar sesión («Inicia sesión para ver la lección…») y al entrar regresa a esa misma lección, también los admins (c5340f0) | ✅ | ✅ |

## 2026-12-11

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 14:58 | Foro: botón «Compartir» en el tema y en cada respuesta; con menú nativo de compartir si el navegador lo tiene, si no (app) copia el enlace y dice «Enlace copiado» (ce7b67d) | ✅ | ✅ |

## 2026-12-10

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 19:52 | Foro: las imágenes de las publicaciones ya no llevan el botón «Descargar imagen» debajo; en su lugar, un triangulito discreto arriba a la derecha abre: Descargar imagen, Ver en tamaño completo y Copiar enlace (cursos/eventos/lecciones sin cambio) (81c4883) | ✅ | ✅ |
| 19:25 | App Android: el logo queda centrado exacto entre la orilla izquierda y la cámara (antes se corría hacia la derecha) | ✅ | ✅ |
| 19:15 | App Android: logo centrado en la mitad izquierda de la barra y mucho menos espacio en blanco arriba (con sesión iniciada) | ✅ | ✅ |
| 19:05 | App Android: tocar fuera del panel «Mi cuenta» o de notificaciones lo cierra (sin recargar; ese toque no activa lo de abajo) | ✅ | ✅ |
| 18:56 | App Android: en la portada, el menú de perfil (y la campana) se cerraba casi al instante; la portada nueva no tenía los estilos de la app. Ahora se abre como panel y se queda abierto, y la barra compacta también aplica ahí (4cf351e) | ✅ | ✅ |
| 18:50 | App Android: las tablas del admin (p. ej. Pagos → Usuarios) ya se ven en celulares donde quedaban invisibles (solo salía «23 en total»); barra superior de la app más compacta (~106 → ~80 px) y cabecera del admin más baja; la web no cambia (f96f97f) | ✅ | ✅ |
| 18:45 | App Android: «Descargar» la actualización desde la app ya no deja pantalla negra: abre en el navegador la página de descarga con los pasos (descargar de todos modos, abrir desde Descargas, permitir instalar, Play Protect, Actualizar) en vez del .apk directo (8102a55) | ✅ | ✅ |
| 18:40 | Pagos: varios comprobantes por compra (pagos en partes): en Admin → Pagos, botón «Agregar comprobante / N comprobantes» abre la lista con fotos, monto de cada parte, nota, quién lo subió, y la suma contra el total; la persona también puede subir más de uno sin que se borre el anterior (260ede7) | ✅ | ✅ |
| 18:20 | App Android: aviso automático de actualización: al subir un APK nuevo (cambiando APP_ANDROID_VERSION) cada celular con la app vieja recibe una notificación una sola vez, y dentro de la app aparece «Hay una versión nueva» con botón para descargarla en el navegador; ya se avisó de la 1.3 (6ca1f75) | ✅ | ✅ |
| 17:50 | App Android: el botón «Enviar por WhatsApp» del kit (y cualquier enlace de WhatsApp/tel/correo) ya no da «Página web no disponible»; en la app vieja copia el mensaje y explica cómo pegarlo, y la app 1.3 (nuevo APK de descarga) abre WhatsApp directo (06f9f44) | ✅ | ✅ |
| 17:15 | Promueve y gana → Herramientas y Admin → Promueve y gana: «Comprobar un enlace» (de quién es el código, si está activo, a qué página lleva, si deja comisión y el enlace correcto); el enlace personal (?ref= sin página) ya no muestra código de error (884de04) | ✅ | ✅ |
| 13:28 | Promueve y gana → Mi red: botón «Detalles» en cada persona del equipo (cómo llegó, compras con producto/monto/estado, ventas, lo que te generó, su equipo, WhatsApp si lo autorizó, nota privada) y «Ver árbol ampliado» (resumen, búsqueda, filtros, árbol o tabla, CSV) (5af4b2f) | ✅ | ✅ |
| 13:17 | Admin → Usuarios → Ver perfil: tarjeta «Promueve y gana» (si es promotor(a), a qué equipo está afiliado(a), de quién es cliente, cómo llegó, quién lo/la registró, tamaño de equipo y cartera) (76864a1) | ✅ | ✅ |
| 13:08 | Promueve y gana → Herramientas → Mis clientes: columna «Seguimiento» por persona (pagó, empezó a pagar y no terminó, transferencia en revisión, inscrita, membresía) y filtros (e59898f) | ✅ | ✅ |
| 12:58 | Promueve y gana → Mi formación: cada tutorial tiene «Copiar enlace» para mandárselo a quien tenga dudas; al abrirlo inicia sesión y arranca el recorrido (9aabef2) | ✅ | ✅ |
| 12:44 | App Android: la sesión permanente (9220cff) no estaba activa en producción porque faltaba sesion_app.php; ya subido y probado (entra sin contraseña al reabrir, se revoca al salir). auth.php ya no lleva escrito el correo del super-admin (051d083) | ✅ | ✅ |
| 01:46 | Promueve y gana: quien solicita unirse sin invitación entra al equipo de Srivas (antes: líder pionero); configurable en Admin → Comisiones → Roles v3 (161f2fb) | ✅ | ✅ |

## 2026-12-09

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 00:20 | Admin → Pagos de un usuario: cupones, descuentos y regalos (quién se lo regaló) (ac5d89b) | ✅ | ✅ |
| 00:50 | Iniciar sesión: Google arriba + inicio rápido One Tap (519507c) | ✅ | ✅ |
| 00:40 | Tutorial «Formas de referir y sumar a tu equipo» en Mi formación (cfb2a05) | ✅ | ✅ |
| 00:25 | Mi formación: orientación y tutoriales en una sola lista (✓, Repetir, validación por tema); paso 3 y aviso con el mismo avance (b37e878) | ✅ | ✅ |
| 00:05 | Promueve y gana: «Mi formación» = orientación (temas con «Iniciar tutorial») + tutoriales + formación continua; arranca el primer tutorial pendiente (242b578) | ✅ | ✅ |
| 23:50 | Promueve y gana: barra de pasos oculta en «Solicita unirte»; botón «Enviar y unirme al equipo de [nombre]» (97b86d0) | ✅ | ✅ |
| 23:40 | Promueve y gana: invitación pendiente + beneficios en una sola tarjeta, rediseñada; paso 2 «Acepta tu invitación» (75c9c3b) | ✅ | ✅ |
| 23:25 | Campana de notificaciones y menú de usuario se cierran al hacer clic fuera o con Esc (edc9b66) | ✅ | ✅ |
| 23:40 | Promueve y gana: con equipo aceptado solo el formulario; al registrarse lleva a «Tutoriales» (avance, ✓, Repetir) + tutoriales de Mi formación y Ganancias (116d56a) | ✅ | ✅ |
| 22:58 | Promueve y gana: con invitación a equipo pendiente ya no sale «Solicitar unirme al programa» (885896f) | ✅ | ✅ |
| 22:47 | Cuentas de prueba: «No es promotor(a)» y «Red y referidos» la dejan sin equipo ni invitaciones recibidas, para volver a invitarla (37239ac) | ✅ | ✅ |
| 22:36 | Invitar por correo: resultado claro bajo el campo (enviada, no existe la cuenta, ya tiene equipo…); la notificación dice quién invitó (f9fe500) | ✅ | ✅ |
| 22:26 | Barra superior: «Mi espacio» ya no sale repetido si el menú del admin ya lo trae (bb4c992) | ✅ | ✅ |
| 22:17 | Notificaciones con enlace completo (invitación a un equipo, red, comisiones, roles, pagos) llevaban a 404; tras aceptar una invitación, el formulario de promotor aparece directo sin «Solicitar» (b866add) | ✅ | ✅ |
| 22:00 | Google login: el token se verifica en el servidor con las llaves de Google (tokeninfo solo de respaldo) y los fallos quedan en errores.log (98b1ccf) | ✅ | ✅ |
| 20:44 | Cuentas creadas sin contraseña por un promotor: «Crear cuenta» reenvía el enlace para crear la contraseña en vez de «ya está registrado»; login lo explica; mensajes distintos para correo y usuario ocupados (2d53fac) | ✅ | ✅ |
| 20:25 | Propuesta v8 Foro/Cursos/Eventos: acción única en el foro («Entrar para responder»/«Responder», fija abajo en celular y app), hilos plegables, barra superior deslizable que se oculta al bajar, app Android sin barra inferior, fichas con «Entrar para inscribirme» (ea0a088 + 5f3915b) | ✅ | ✅ |
| 17:41 | Configurar cuentas de prueba con casillas: membresía, cursos, eventos, promotor, Stripe de prueba, correo verificado y reiniciar datos sueltos (ece3255) | ✅ | ✅ |
| 17:20 | Página 404 propia con estilos (antes: portada vieja sin CSS) y registro de enlaces rotos (d66bf3a) | ✅ | ✅ |
| 16:56 | Regalos: también los promotores deben tener el curso o estar inscritos al evento para ver «Regalar» (ad62ff1) | ✅ | ✅ |
| 14:18 | Campana de notificaciones en celular: el panel ya no se sale de la pantalla (efa49f8) | ✅ | ✅ |
| 14:13 | Promueve y gana: «¿Te compraron sin tu enlace?» — el promotor pide que se le asigne una compra hecha sin su enlace; el admin la revisa en Comisiones → Ventas sin enlace, aprueba (comisión + cliente como referido) o rechaza; bloqueado si la compra ya dio comisión (60c936a) | ✅ | ✅ |
| 13:37 | Admin → Pagos → «Editar compra»: se puede cambiar cómo se pagó (tarjeta o transferencia); no deja marcar como transferencia un pago que Stripe sí cobró (69aad01) | ✅ | ✅ |
| 13:26 | Admin → Pagos: las compras con tarjeta no completadas dicen por qué (según Stripe: abandonó, tarjeta rechazada y motivo, falta 3D Secure, OXXO sin pagar…); «Corresponde a» es un buscador; «Monto pagado» enlaza al cobro en Stripe o al comprobante. Checkout: cada opción explica qué se compra (evento solo o evento + membresía mensual) (3e2339c) | ✅ | ✅ |
| 13:06 | Admin → Pagos → «Editar compra»: muestra las ofertas vigentes del artículo (preventas, promociones, precio para miembros) con «usar este monto» (dcec331) | ✅ | ✅ |
| 12:11 | Promueve y gana: el promotor puede registrar a una persona desde «Mi red» como consumidor(a) (su cartera) o promotor(a) (su equipo); le llega un correo para crear su contraseña y su registro sale prellenado (b48e0b0) | ✅ | ✅ |
| 11:52 | Landing «Reto Arjuna, un encuentro con tu mejor versión»: 6 botones grandes «Quiero inscribirme» (portada, entre secciones y cierre) (contenido, no código) | — | ✅ |
| 11:27 | Producción: interruptor «Modelo de roles v3» encendido y migración aplicada: 23 promotores automáticos sin red retirados (todos con saldo $0); se mantienen 12 (Srivas + su red) | — | ✅ |
| 11:20 | Roles v3 completo subido a producción (20 archivos); interruptor «Modelo de roles v3» sigue apagado allá, nadie ve cambios aún | — | ✅ |
| 11:13 | Promueve y gana: quien se registra sin invitación (independiente) o es líder pionero queda marcado desde su alta y la migración nunca lo retira (ec0fb5d) | ✅ | ✅ código (interruptor apagado) |
| 11:06 | Promueve y gana: migración v3 en pruebas, 8 promotores automáticos sin red pasan a «sin activar» (ven Beneficios y «Solicitar unirme»); saldos intactos (datos, no código) | ✅ | — |
| 11:05 | Foro: un enlace a un tema privado abierto sin sesión pide iniciar sesión y luego regresa a ese tema (92110ae) | ✅ | ✅ |
| 10:54 | Foro: «Escribir mi respuesta» lleva al editor; iniciar sesión o crear cuenta desde un tema regresa al mismo tema (83fb711) | ✅ | ✅ |
| 10:36 | Promueve y gana: pantalla de Beneficios y registro «Solicitar unirme» (nombre, WhatsApp, motivo, compromiso, términos) (6478f5f) | ✅ | ✅ código (interruptor apagado) |
| 10:11 | Promueve y gana: recorrido de 5 pasos y pestañas; la orientación la registra un promotor certificado (8b0510a) | ✅ | ✅ código (interruptor apagado) |
| 09:51 | App Android: la sesión queda abierta de forma permanente para que siempre lleguen las notificaciones (9220cff) | ✅ | ✅ |
| 09:37 | Interruptor «Modelo de roles v3» encendido (configuración, no código) | ✅ | ✅ |
| 09:35 | Roles Arjuna v3.0.1: orientación, regalos de promotor, reserva/fondo, controversias, vinculación de redes, roles acreditados (187c524) | ✅ | ✅ código (interruptor apagado) |
| 02:01 | Se revirtió la navegación sin recargar (pf_nav.js) por errores (83b1af3) | ✅ | ✅ |

## 2026-12-08

| Hora | Cambio | Pruebas | Producción |
|---|---|---|---|
| 23:31 | Red: la invitación a un equipo llega también por correo y avisa a quien invitó cuando la aceptan (ea2c1bc) | ✅ | ✅ |
| 23:07 | Red Arjuna v1.1.1: descuentos, becas, relaciones, reparto y roles, detrás de interruptores (6d0775f) | ✅ | ✅ |
| — | Interruptor «Relaciones v1.1» encendido (configuración) | ✅ | ✅ |
| — | Interruptor «Motor de planes» encendido (configuración) | ✅ | — |

Historial anterior: `git log` en la rama `desarrollo`.
