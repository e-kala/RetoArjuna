<?php
// «Promueve y gana» por pasos y pestañas (roles v3, decisión 2026-12-09).
// Las secciones de content/comisiones.php y sus parciales (_comisiones_v11.php,
// _comisiones_v3.php) se imprimen igual que siempre; con v3 encendido se
// capturan por nombre con pyg_corte() y _comisiones_v3_pagina.php las acomoda
// en el recorrido de 5 pasos y en pestañas. Sin pyg_iniciar(), pyg_corte() no
// hace nada: con v3 apagado la página sale idéntica a antes.

function pyg_estado(?string $accion = null, ?string $nombre = null): ?array
{
    static $activo = false, $actual = null, $bloques = [];
    if ($accion === 'iniciar') {
        $activo = true; $actual = null; $bloques = [];
        return null;
    }
    if (!$activo) return null;
    if ($actual !== null) {
        $bloques[$actual] = ($bloques[$actual] ?? '') . ob_get_clean();
        $actual = null;
    }
    if ($accion === 'fin') {
        $activo = false;
        return $bloques;
    }
    if ($nombre !== null) {
        $actual = $nombre;
        ob_start();
    }
    return null;
}

function pyg_iniciar(): void { pyg_estado('iniciar'); }
/** Cierra la sección en curso y abre la siguiente ($nombre) o ninguna (null). */
function pyg_corte(?string $nombre): void { pyg_estado('corte', $nombre); }
/** Termina la captura y devuelve [nombre => html]. */
function pyg_fin(): array { return pyg_estado('fin') ?? []; }
