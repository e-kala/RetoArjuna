# Continuar: plan de estabilidad y analítica propia

Handoff escrito el 2026-12-24. Actualizado al cerrar el trabajo local.

## Estado al 2026-12-24 (corte de Matomo cerrado en pruebas y producción)

Hecho en esta máquina:

- `METODOLOGIA.md`, migraciones (`scripts/migrar.php`,
  `plataforma/db/migraciones/20261224_0100_analitica.sql`, también añadidas
  al final de `exportar_produccion.sql`). La migración ya se aplicó en
  `retoarju_platform`.
- Analítica propia: `backend/analitica.php`, `backend/analitica_recibir.php`.
  `matomo_snippet()` ahora delega ahí. El API de Matomo sigue en
  `backend/matomo.php` solo como respaldo hasta `--cerrar`.
- Admin → Métricas y la foto de usuarios simultáneos leen las tablas nuevas.
- `scripts/probar.php`: Wizard (no duplica cambio ni acción), comisión
  (vincular dos veces deja las mismas filas) y analítica. Pasan y hacen
  rollback. Comprobado: 0 cursos «FIXTURE comision», 0 usuarios «FIXTURE
  prueba wizard», 0 visitas de sitio 9.
- Importadas 113 visitas del Matomo local (36 días, 291 páginas) **sin**
  `--cerrar`. Respaldo en `/home/eka/retoarjuna-respaldos/matomo-2026-12-24.sql`
  (fuera de la web). `config.local.php` local ya no tiene `MATOMO_*` y define
  `ANALITICA_SITIO` en 1, que es el idsite de ese Matomo.
- La carpeta local `matomo/` ya no existe (no estaba en git).

Hecho en los dos servidores el 2026-12-24:

- Migración aplicada, histórico importado (1 554 visitas: sitio 1 con 1 494
  en 85 días, sitio 2 con 60 en 15 días) y cierre marcado.
- Respaldo de la base de Matomo fuera de la web, 8 568 725 bytes.
- La carpeta `matomo/` de producción se movió fuera de `public_html`.
  `MATOMO_*` ya no está en el `config.local.php` de pruebas ni en el de
  producción. El script de un solo uso se borró de los dos sitios.
- Inicio, foro e ingreso responden 200. `matomo.js` no aparece.
  `https://arjuna.mx/matomo/` responde 404. El beacon responde 204.

Sigue pendiente, y no hacerlo sin pedirlo:

- No partir `leccion.php`.

El resto de este archivo es el razonamiento original, por si hay que
rehacer alguna pieza.

---

Handoff escrito el 2026-12-24 para retomar si se corta la sesión.
El usuario pidió **ejecutar** este plan (no solo diseñarlo) y dejar este
contexto. Responderle siempre en español. No desplegar a pruebas ni a
producción en este corte: el retiro de Matomo en el servidor es un paso
aparte, descrito abajo.

## Pedido del usuario

1. Atacar los cuatro puntos de la revisión anterior.
2. Eliminar Matomo y **conservar los datos** de analítica.
3. Analítica propia, más simple. No hace falta todo lo que ofrece Matomo.
4. A partir de ahora, priorizar estabilidad y escalabilidad segura.
5. Dejar una metodología. Está abierto a lo que haga crecer el proyecto con orden.

## Los cuatro puntos (qué hacer y qué no)

1. **Documentación viva.** `CAMBIOS.md` es la bitácora de lo subido (llega al
   2026-12-22). `contextoIA.md` es decisiones y arquitectura; estaba fechado
   2026-11-08 y se había quedado atrás. Al cerrar este trabajo hay que dejar
   arriba de `contextoIA.md` la decisión del 2026-12-24 y un enlace a
   `METODOLOGIA.md`. No reescribir las 1 500 líneas del archivo.
2. **Esquema solo por migraciones, para cambios nuevos.** Un runner
   (`scripts/migrar.php`) aplica SQL de `plataforma/db/migraciones/` una vez
   y lo anota en `schema_migraciones`. No correr `ALTER`/`CREATE` en cada
   petición nueva. **No** sacar de golpe los `*_asegurar_esquema` que ya
   existen (`red_v3.php`, `comisiones.php`, `metricas.php`,
   `metricas_servidor.php`, `kit_promotor.php`, `wizard_procesos.php`, etc.):
   eso es un corte grande y varios hacen commit implícito. La regla nueva es
   «de aquí en adelante, migración». El volcado
   `plataforma/db/exportar_produccion.sql` se actualiza **añadiendo** las
   tablas nuevas al final, no regenerándolo entero desde la base local
   (la local puede no ser igual a producción).
3. **Pruebas de los tres flujos que cuestan dinero o confianza**, con un
   runner propio, sin Composer ni PHPUnit:
   - Wizard: `wizard_procesos_importar_resultado()` dos veces con el mismo
     área/cambio/acción no duplica el proceso ni la acción.
   - Comisión: `comisiones_vincular_pago()` dos veces no aumenta filas.
   - Analítica: registrar una vista, clasificar canal/dispositivo, no guardar
     si la visita es de admin o de prueba.
   El cobro Stripe completo no se puede probar aquí sin pegarle a Stripe.
   La prueba de comisión cubre la parte que duplicaría dinero en el libro.
   Todas las pruebas de base van en transacción y hacen `ROLLBACK`.
   Llamar a `*_asegurar_esquema()` **antes** del `BEGIN`: un DDL adentro
   haría commit y dejaría basura.
4. **No partir `content/leccion.php` (2 196 líneas) ni el Wizard en este
   corte.** La regla queda escrita: se extrae un pedazo cuando el siguiente
   cambio ya tenga que tocar ese archivo. Reescribirlo «para ordenar» sale
   más caro que el desorden.

## Decisiones de analítica (ya tomadas, código aún no escrito)

Matomo solo mide tráfico. El negocio (registros, ventas, Mi proceso,
constancia) ya vive en `plataforma/backend/metricas.php` y no se toca,
salvo el bloque de visitas que hoy pide el API de Matomo.

Reemplazar el snippet. Conservar el nombre `matomo_snippet()` como
envoltura que llama a `analitica_snippet()`, porque ya se incluye en:

- `plataforma/content/scripts.php` (línea 47)
- `plataforma/foro/inc/footer.php`
- `plataforma/panel/index.php`
- `plataforma/panel/dashboard.php`

`plataforma/backend/matomo.php` queda delgado: el snippet delega; 
`matomo_api_lote()` deja de llamar a la red y responde error claro
«reemplazado», por si algo viejo lo invoca. `metricas.php` y
`metricas_servidor.php` pasan a leer nuestras tablas.

### Qué conserva el tablero (Admin → Métricas)

Hoy `panel/admin/metricas.php` arma esta forma a partir de Matomo y el HTML
la consume. Conviene devolver **la misma forma** para no rehacer la página:

- visitas del periodo y del periodo anterior (`nb_visits`)
- serie `por_dia[Y-m-d].nb_visits` (la gráfica la mezcla con registros)
- páginas vistas, páginas por visita, rebote; el tiempo promedio puede
  quedar «—» en datos nuevos (el archivo histórico sí trae segundos)
- canales, sitios de origen, dispositivos, países: `{label, nb_visits}`
- páginas: `{label, nb_visits, nb_hits}`
- landings: la página parsea la URL buscando `action=landing` y `slug`.
  Además hay que contar la ruta corta `/{slug}` (`url_slug_landing_valido`
  en `backend/urls_cortas.php`), porque el beacon guarda
  `pathname + search`.
- en vivo, últimos 30 min: deja de salir de `Live.getCounters`

`metricas_servidor.php` (usuarios simultáneos, foto cada 5 min) hoy rellena
`visitantes` y `acciones` con Matomo. Pasar a contar
`analitica_en_linea` / `analitica_visitas` de los últimos N minutos.
La parte de «con sesión» (`servidor_en_linea`) no se cambia.

### Tablas (migración `20261224_0100_analitica.sql`)

- `schema_migraciones (id VARCHAR(80) PK, aplicada_at TIMESTAMP)`
- `analitica_meta (clave PK, valor, actualizado_at)` — marca
  `matomo_reemplazado=1` cuando la importación de ese entorno terminó
- `analitica_visitas`: sitio, creado_at, dia, ruta(190), titulo(190),
  canal(40), origen(190), dispositivo(20), pais CHAR(2), visitante CHAR(64),
  usuario_id NULL. Índices `(sitio, dia)` y `(sitio, dia, visitante)`.
  Sin IP.
- `analitica_en_linea`: PK `(sitio, visitante)`, `ultimo DATETIME`
- `analitica_archivo_dia`: sitio, dia, visitas, visitantes, paginas,
  tiempo_seg, rebotes, fuente DEFAULT `'matomo'`. PK `(sitio, dia, fuente)`
- `analitica_archivo_pagina`: sitio, dia, ruta, visitas, vistas, fuente
- `analitica_archivo_canal`: sitio, dia, canal, origen, visitas, fuente
  (origen vacío = el canal; origen con nombre = «sitios y redes»)
- `analitica_archivo_dispositivo` y `analitica_archivo_pais` (pais CHAR(3),
  Matomo usa 3 letras; `xx` es desconocido)

Sitio: constante opcional `ANALITICA_SITIO`. Si no existe: host con
`pruebas` → 2, localhost / 127.0.0.1 → 0, si no → 1. Producción es el
sitio Matomo 1; pruebas es el sitio 2 (anotado en `contextoIA.md` el
2026-11-30). El panel muestra solo el sitio del entorno. La importación
guarda todos los `idsite`.

### Cómo no contar dos veces

Por día, en este orden:

1. Si `analitica_visitas` tiene filas de ese sitio y ese día, esas ganan.
2. Si no, el archivo importado.
3. Si aún no existe la marca `matomo_reemplazado` y el API de Matomo sigue
   configurado (`MATOMO_URL` + `MATOMO_TOKEN`), ese día se completa con el
   API. Así un despliegue no deja el histórico en blanco antes de importar.
4. Cuando el script de importación termina, escribe la marca y el panel
   deja de llamar a Matomo.

El snippet nuevo **no** carga `matomo.js`. Desde el despliegue, lo nuevo
solo entra a `analitica_visitas`.

### Beacon

`plataforma/backend/analitica_recibir.php`, `POST` con `sendBeacon`
(`ruta`, `titulo`, `ref`). Sin CSRF (el visitante aún no tiene por qué
tener token): exigir `Origin` o `Referer` del mismo `HTTP_HOST`.
Responder 204 siempre. No debe romper la página.

Reglas de `analitica_registrar()` (testeable, la usa el endpoint):

- Ignorar admin y `es_prueba` (misma idea que `matomo_excluir_visita`).
  El snippet no se envía si ya existe la cookie `arjuna_sin_analitica=1`;
  el servidor también filtra y, si toca, deja esa cookie.
- Ignorar bots: `bot`, `crawl`, `spider`, `slurp`, `meta-externalagent`,
  `facebookexternalhit`, `preview`.
- Quitar de la query: `token`, `password`, `pass`, `clave`, `csrf`,
  `csrf_token`, `email`.
- Visitante = `hash('sha256', session_id + '|' + sitio)`. No es una cookie
  nueva. Sirve para únicos del día y para rebote (un visitante con una
  sola vista ese día).
- Canal a partir del referer y de `utm_source` / `utm_medium` en la ruta:
  directo, buscador, red social, campaña, sitio.
- Dispositivo por User-Agent: celular, tableta, escritorio.
- Tope blando: no insertar la misma ruta del mismo visitante si la anterior
  tiene menos de 2 segundos (marca en sesión).
- Un fallo de analítica nunca debe lanzar hacia la página.

### Mapa de la base de Matomo (verificado en local el 2026-12-24)

Prefijo `matomo_`. Agregar en SQL, no en PHP.

- `log_visit`: `idsite`, `idvisitor` (binary 8), `visit_last_action_time`,
  `visit_total_actions`, `visit_total_time`, `referer_type`, `referer_name`,
  `config_device_type`, `location_country` CHAR(3).
- `referer_type`: 1 directo, 2 buscador, 3 sitio, 6 campaña, 7 red social.
- `config_device_type`: 0 escritorio, 1 celular, 2 tableta, 3 teléfono
  básico, 4 consola, 5 tv, 6 auto, 10 reloj. NULL → desconocido.
- `log_link_visit_action.server_time` + `idaction_url`.
- `log_action.type = 1` es la URL (`name`). El tipo 4 es el título; para
  el archivo basta la URL.
- Páginas: agrupar por `DATE(server_time)`, `idsite` y URL recortada a 190.
- Días: `COUNT(*)` visitas, `COUNT(DISTINCT idvisitor)` visitantes,
  `SUM(visit_total_actions)`, `SUM(visit_total_time)`,
  rebotes = visitas con `visit_total_actions <= 1`.

Script: `scripts/analitica_importar_matomo.php`. Lee el `config.ini.php`
de Matomo (usuario, clave, base, prefijo) sin imprimirlos. Escribe en la
base de la plataforma. Es reejecutable (`REPLACE` o borrar `fuente='matomo'`
de ese sitio y volver a insertar). Al terminar pone
`analitica_meta.matomo_reemplazado = 1` **solo si se le pasa `--cerrar`**.
La primera corrida local puede importar sin cerrar, para probar. En el
servidor: importar, revisar el tablero, luego `--cerrar`, y solo entonces
borrar la carpeta `matomo/`.

### Datos que SÍ hay en esta máquina

Con `/opt/lampp/bin/php` (el `php` del PATH no existe):

- Base Matomo local `matomo`: 113 visitas, 2 491 acciones, 189 acciones de
  catálogo, **un solo sitio (idsite 1)**, del 2026-09-26 al 2026-12-23.
  Eso es el Matomo de XAMPP, no el histórico de arjuna.mx.
- Base de la plataforma local: `retoarju_platform`, usuario
  `retoarju_platform`. `DB_PASS` está solo en
  `plataforma/backend/config.local.php` (gitignored). `DB_HOST`, `DB_USER`
  y `DB_NAME` salen de los defaults de `conexion.php`.
- `pagos` exige `usuario_id`, `monto`, `metodo_pago` ENUM
  `('stripe','transferencia')`. Hay que poner `curso_id` o `evento_id` o
  `producto_id`; si no, el `CASE` de `comisiones_vincular_pago` deja el
  ítem en NULL.
- Índice vigente de comisión por pago: `uq_com_pago_v11 (pago_id, nivel,
  reparto_rol)`. El `INSERT IGNORE` de `comisiones_vincular_pago` depende
  de eso. El motor v1.1 (`comisiones_motor_activo` →
  `comision_config.motor_planes`) puede no insertar nada si no hay plan;
  la prueba igual exige que la segunda llamada deje el mismo conteo.
  Usuario no admin de ejemplo: `usuarios_perfil.id = 25`.
- `usuarios_perfil.rol` es ENUM `estudiante|instructor|admin` (no
  `'usuario'`). Obligatorios sin default: `username_cache`, `email_cache`.
- `quiz_dinamico` obliga `titulo`. `quiz_dinamico_sesiones` obliga
  `usuario_id`, `quiz_id`, `iniciada_at`.
- `wizard_procesos_importar_resultado()` está en
  `backend/wizard_procesos.php` alrededor de la línea 380. Deduplica por
  `proceso_id_existente` o por área+cambio normalizados
  (`wizard_procesos_normalizar`) y la acción por descripción normalizada.

## Orden de implementación que faltaba

Nada de esta lista está escrito todavía (al momento de este handoff solo
existe este archivo y, si alcanza el mismo turno, el código que lo siga).

1. `METODOLOGIA.md` en la raíz. Corta, operativa, en español. Contenido
   mínimo: estabilidad antes que feature; cambio de esquema = archivo en
   `db/migraciones/` + `php scripts/migrar.php`; pruebas con
   `php scripts/probar.php` antes de tocar Wizard, pagos o comisiones;
   `CAMBIOS.md` se actualiza en el mismo cambio; `contextoIA.md` solo
   cuando cambia una decisión; no reescribir archivos grandes, extraer al
   tocarlos; analítica propia; no borrar Matomo del servidor sin importar
   y sin `--cerrar`; no commitear `config.local.php`, `.env` ni `logs/`.
2. `plataforma/backend/migraciones.php` y `scripts/migrar.php`
   (`--pendientes` solo lista). El runner crea `schema_migraciones` si no
   existe (único DDL fuera de los archivos) y parte cada `.sql` por `;`
   al final de línea. Sin procedures.
3. El SQL de analítica, aplicado en local, y el mismo SQL añadido al
   final de `exportar_produccion.sql`.
4. `plataforma/backend/analitica.php` + `analitica_recibir.php`.
5. Adaptar `metricas.php`, `metricas_servidor.php`, `matomo.php`.
6. `config.example.php`: quitar el bloque que manda a instalar Matomo y
   documentar `ANALITICA_SITIO` opcional. El fallback al API solo vive
   mientras alguien aún tenga `MATOMO_TOKEN` definido.
7. `scripts/analitica_importar_matomo.php`. Corrida local **sin**
   `--cerrar` (así, si más adelante se quiere, el API local seguiría
   siendo respaldo; en local el API morirá al borrar la carpeta, y eso
   está bien porque el archivo ya tendrá las 113 visitas).
8. Respaldo de la base Matomo **fuera** del DocumentRoot:
   `/home/eka/retoarjuna-respaldos/matomo-2026-12-24.sql`
   con `/opt/lampp/bin/mysqldump`. No meter el dump al repo.
9. Borrar solo entonces la carpeta local `matomo/` (está en `.gitignore`,
   no está en git). Actualizar el comentario de `.gitignore`: la carpeta
   ya no debe volver; si alguien la reextrae, sigue ignorada.
   Quitar `MATOMO_URL`, `MATOMO_SITE_ID` y `MATOMO_TOKEN` de
   `config.local.php` **local** para que no apunte a una carpeta muerta.
   No abrir ese archivo en el chat ni copiar sus valores: tiene llaves
   reales. No tocar el `config.local.php` del servidor.
10. `plataforma/pruebas/bootstrap.php`, `analitica_test.php`,
    `wizard_proceso_test.php`, `comisiones_idempotencia_test.php`,
    `scripts/probar.php`. Correrlos y dejarlos en verde.
11. `DESPLIEGUE.md`: sección «Retirar Matomo». `CAMBIOS.md`: un renglón
    con Pruebas y Producción en «—» hasta el corte del servidor.
12. Párrafo nuevo al inicio de `contextoIA.md` apuntando a
    `METODOLOGIA.md` y a este handoff. Cuando el código esté cerrado y
    probado, este handoff puede quedar como historial; no borrarlo hasta
    que el corte del servidor esté hecho.
13. `checklist.txt` estaba vacío. Dejar ahí la lista corta de operación
    (migrar, probar, importar Matomo en el servidor, cerrar, borrar
    carpeta) apuntando a `METODOLOGIA.md`.

## Corte en el servidor (no hacerlo desde aquí)

El despliegue habitual (`scripts/deploy_ftp.sh`, primero pruebas, luego
producción) **no sube** `matomo/` ni `config.local.php`. Subir el código
nuevo es seguro **si** el fallback del API sigue activo, porque el
histórico sigue leyéndose de Matomo hasta `--cerrar`.

Orden en cada servidor, con PHP del hosting:

1. Subir el código (snippet nuevo + tablas vía `php scripts/migrar.php`
   contra la base de ese entorno: pruebas `retoarju_pruebas`, producción
   `retoarju_platform`).
2. `php scripts/analitica_importar_matomo.php` leyendo el `config.ini.php`
   del Matomo de ese servidor. Revisar Admin → Métricas: las visitas
   anteriores siguen, y una página nueva aparece en `analitica_visitas`.
3. `php scripts/analitica_importar_matomo.php --cerrar`
4. Dump de la base Matomo guardado fuera de `public_html`.
5. Borrar la carpeta `matomo/` del servidor y quitar `MATOMO_*` de su
   `config.local.php`.
6. Anotar en `CAMBIOS.md` pruebas y producción como subidos.

No ejecutar ese FTP en la sesión que retome, salvo que el usuario lo pida
en ese momento. Hay una instrucción vieja en `contextoIA.md` (2026-09-30)
de desplegar siempre los dos entornos; este corte la aplaza a propósito
porque borrar Matomo sin importar pierde el histórico del tablero.

## Verificación que se espera

- `php scripts/migrar.php` dos veces: la segunda dice que no hay pendientes.
- `php scripts/probar.php` sin fallos y sin filas nuevas permanentes
  (el usuario de prueba y el pago de prueba deben desaparecer con el
  rollback; comprobar un `COUNT` antes y después si hay duda).
- `php scripts/analitica_importar_matomo.php` deja 113 visitas de archivo
  en sitio 1 (dato local).
- Un `POST` a `analitica_recibir.php` con `Origin` del mismo host inserta
  una fila en sitio 0 (localhost) y un segundo POST inmediato de la misma
  ruta no duplica.
- El tablero de métricas no tiene que quedar perfecto pixel a pixel; sí
  tiene que mostrar visitas del archivo y no pedir Matomo si la carpeta
  ya no está.
- No hay herramientas de navegador garantizadas. Si no se puede abrir el
  admin, decirlo y dejar el curl/POST como evidencia.

## Fuera de alcance (decirlo, no hacerlo)

- Partir `leccion.php`, `quiz_dinamico.php`, `checkout.php` o `red_v3.php`.
- Mover a un framework, Composer o cola.
- GeoIP, embudos, mapas, grabación de sesión.
- Borrar el histórico de visitas crudas (más adelante, retención de 180
  días; hoy no).
- Cambiar el libro de comisiones o el flujo de Stripe.
- Commitear, salvo que el usuario lo pida.
