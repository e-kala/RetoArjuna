# Despliegue por FTP

La selección del servidor se controla con **una sola variable** en `.env`:

```dotenv
DEPLOY_ENTORNO=pruebas
```

Valores permitidos:

- `pruebas`: sube a `/pruebas.arjuna.mx` y valida `https://pruebas.arjuna.mx/`.
- `produccion`: sube a `/public_html` y valida `https://arjuna.mx/`.

## Flujo habitual

Por instrucción del propietario, todo cambio terminado se despliega en ambos
entornos: primero `pruebas` y, después de verificarlo por HTTPS, `produccion`.
Solo se deja un cambio exclusivamente en local si se solicita expresamente.

Las variables `FTP_HOST`, `FTP_USER`, `FTP_PASS`, `FTP_PUERTO` y
`FTP_PROTOCOLO` permanecen iguales para ambos destinos. El servidor solo
ofrece FTP clásico; las credenciales viajan sin cifrado.

## Uso

Revisar qué subiría el último commit, sin modificar el servidor:

```bash
scripts/deploy_ftp.sh --dry-run
```

Subir los archivos cambiados por el último commit:

```bash
scripts/deploy_ftp.sh
```

Subir archivos concretos:

```bash
scripts/deploy_ftp.sh plataforma/assets/css/platform.css plataforma/index.php
```

Subir todo el código versionado permitido:

```bash
scripts/deploy_ftp.sh --all
```

Producción pide escribir `PRODUCCION` antes de comenzar. En automatizaciones
controladas se puede usar `--yes`.

## Protecciones

El script siempre excluye configuración y datos propios de cada entorno:

- `.env`, credenciales y notas locales;
- `plataforma/backend/config.local.php`;
- `plataforma/uploads/`, `logs/`, `matomo/` y `plataforma/vendor/`;
- dumps SQL y archivos de documentación/diseño.

Antes de reemplazar cada archivo descarga la versión remota a
`/tmp/retoarjuna-deploy-backups/`, verifica el archivo subido con SHA-256 y
restaura lo ya reemplazado si ocurre un error.

## Retirar Matomo

Hecho el 2026-12-24 en pruebas y en producción. Este orden queda como
referencia por si hay que repetirlo en otro entorno.

El código nuevo mide el tráfico en tablas propias. El histórico sigue en la
base de Matomo de cada servidor hasta que se importe. No borrar la carpeta
`matomo/` antes de este orden:

1. Subir el código y correr `php scripts/migrar.php` contra la base de ese
   entorno.
2. `php scripts/analitica_importar_matomo.php` (lee `matomo/config/config.ini.php`
   de ese servidor y no imprime la clave).
3. Revisar Admin → Métricas: las visitas anteriores siguen ahí.
4. `php scripts/analitica_importar_matomo.php --cerrar`
5. Respaldar la base de Matomo fuera de `public_html`.
6. Borrar la carpeta `matomo/` y quitar `MATOMO_URL`, `MATOMO_SITE_ID` y
   `MATOMO_TOKEN` del `config.local.php` de ese entorno.

Hasta el paso 4, el tablero completa con el API de Matomo los días que aún
no están importados. El navegador ya no carga `matomo.js`.

Las bases de datos **no se seleccionan desde este script**. Cada entorno debe
conservar su propio `config.local.php` remoto:

- producción: `retoarju_platform`;
- pruebas: `retoarju_pruebas`.
