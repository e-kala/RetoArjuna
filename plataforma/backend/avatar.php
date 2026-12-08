<?php
// Foto de perfil (usuarios_perfil.avatar_cache). La sube la persona en
// Mi perfil (panel/content/perfil.php → backend/perfil_avatar.php): el
// navegador la recorta cuadrada y la reduce a 512 px antes de enviarla, y se
// guarda en uploads/avatares/. Sin foto se muestra la inicial, como siempre.
// avatar_cache también acepta una URL absoluta (p. ej. una foto externa).

/** URL pública de la foto, o null si no tiene. */
function avatar_url(?string $ruta): ?string
{
    $ruta = trim((string) $ruta);
    if ($ruta === '') return null;
    if (preg_match('~^https?://~i', $ruta)) return $ruta;
    if (!str_starts_with($ruta, 'uploads/avatares/')) return null;
    return rtrim(BASE_URL, '/') . '/' . $ruta;
}

/**
 * Contenido de un .pf-user-avatar: la foto (cubre el círculo) o la inicial.
 * Se imprime DENTRO del <span class="pf-user-avatar"> que ya existe en cada vista.
 */
function avatar_contenido(?string $nombre, ?string $ruta): string
{
    $url = avatar_url($ruta);
    if ($url) {
        return '<img src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="pf-user-avatar-foto" alt="" loading="lazy">';
    }
    return htmlspecialchars(mb_strtoupper(mb_substr((string) $nombre, 0, 1)), ENT_QUOTES, 'UTF-8');
}

/** Borra del disco una foto anterior (solo si es de uploads/avatares/). */
function avatar_borrar_archivo(?string $ruta): void
{
    $ruta = (string) $ruta;
    if (!preg_match('~^uploads/avatares/[a-f0-9]{32}\.(jpg|png|webp|gif)$~', $ruta)) return;
    $archivo = __DIR__ . '/../' . $ruta;
    if (is_file($archivo)) @unlink($archivo);
}
