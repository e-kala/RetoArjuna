# Metodología de trabajo — Academia Arjuna

Prioridad: que la plataforma siga estable mientras crece. Una función nueva
espera si pone en riesgo un cobro, una comisión o el proceso de una persona.

## Antes de cambiar código

1. Leer `contextoIA.md` (decisiones) y `CAMBIOS.md` (lo último que se subió).
   Si hay un corte a medias, leer `CONTINUAR_PLAN_ESTABILIDAD.md`.
2. Tocar solo lo que pide el cambio. Un archivo grande (`leccion.php`, el
   Wizard, `checkout.php`, la red) se parte en el momento en que ya hay que
   editarlo, no en una reescritura aparte.
3. Pagos, comisiones y Wizard se prueban con `php scripts/probar.php` antes
   de dar el cambio por cerrado. PHP del entorno local: `/opt/lampp/bin/php`.

## Esquema de la base

Un cambio de tablas es un archivo nuevo en `plataforma/db/migraciones/`,
con nombre `AAAAMMDD_HHMM_descripcion.sql`. Se aplica con:

```bash
/opt/lampp/bin/php scripts/migrar.php
```

La segunda corrida no vuelve a aplicar nada. El mismo SQL se añade al final
de `plataforma/db/exportar_produccion.sql`. No se regenera ese volcado entero
desde la base local.

No añadir `CREATE` ni `ALTER` nuevos dentro de una página. Los
`*_asegurar_esquema()` que ya existen se quedan hasta migrarlos de uno en
uno, con su prueba.

## Analítica

La medición de tráfico es nuestra (`plataforma/backend/analitica.php`).
Matomo ya no se instala ni se carga en el navegador. El histórico se
importa con `scripts/analitica_importar_matomo.php` y queda en las tablas
`analitica_archivo_*`.

En el servidor, el orden es: subir código, `migrar.php`, importar, revisar
Admin → Métricas, importar con `--cerrar`, respaldar la base de Matomo
fuera de la web y solo entonces borrar la carpeta `matomo/`. El detalle
está en `DESPLIEGUE.md`.

## Qué se anota

- `CAMBIOS.md`: un renglón por cambio, con pruebas y producción en blanco
  hasta que de verdad se subió.
- `contextoIA.md`: solo cuando cambia una decisión, una arquitectura o un
  procedimiento. No es la bitácora diaria.
- Nunca entran a git: `config.local.php`, `.env`, `logs/` ni respaldos de
  bases.

## Qué no hacemos para «ordenar»

No cambiamos de framework, no metemos Composer y no reescribimos un flujo
que ya cobra o ya guarda el proceso de alguien, si el cambio pedido no lo
exige. La escalabilidad segura aquí es: migraciones, pruebas de esos tres
flujos y archivos más chicos cada vez que se tocan.
