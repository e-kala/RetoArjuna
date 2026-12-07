<?php
// Botón «Compartir» reutilizable (landings, detalle y tarjetas de cursos,
// eventos y productos). En celular abre el menú nativo del teléfono
// (navigator.share); en computadora, un menú de Bootstrap con WhatsApp,
// Facebook, X, Telegram, correo y «Copiar enlace» (assets/compartir.js).
//
// Cada enlace lleva utm_source=<red>&utm_medium=compartir&utm_campaign=<slug>:
// Matomo lo muestra como campaña y backend/metricas.php lo guarda en
// usuarios_perfil.registro_utm si la persona crea cuenta.
require_once __DIR__ . '/../backend/seo.php';
require_once __DIR__ . '/../backend/comisiones.php';

/**
 * Código de «Promueve y gana» de quien comparte (Mi espacio → Promueve y gana),
 * o '' si no hay sesión o el programa está apagado. Una consulta por página.
 */
function pf_compartir_codigo_promotor(): string
{
    static $codigo = null;
    if ($codigo !== null) return $codigo;
    $codigo = '';
    global $conn;
    if (empty($_SESSION['usuario_perfil_id']) || !($conn instanceof mysqli)) return $codigo;
    try {
        if ((int) (comisiones_config($conn)['activo'] ?? 0) !== 1) return $codigo;
        $promotor = comisiones_obtener_o_crear_promotor($conn, (int) $_SESSION['usuario_perfil_id']);
        if (($promotor['estado'] ?? 'activo') === 'activo') $codigo = (string) $promotor['codigo'];
    } catch (Throwable $e) {
        $codigo = '';
    }
    return $codigo;
}

function pf_compartir_url(string $url, string $fuente, string $campana): string
{
    $params = [];
    // Mismo formato que los enlaces de «Promueve y gana» (…&ref=CÓDIGO): la
    // venta se atribuye a quien compartió (backend/comisiones.php).
    $ref = pf_compartir_codigo_promotor();
    if ($ref !== '') $params['ref'] = $ref;
    $params += ['utm_source' => $fuente, 'utm_medium' => 'compartir'];
    if ($campana !== '') $params['utm_campaign'] = $campana;
    return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
}

/**
 * Ruta pública para compartir un curso/evento/producto: su landing de venta
 * si tiene una activa vinculada (a donde llegaría de todos modos quien no
 * tiene acceso), si no, su página de detalle.
 */
function pf_compartir_ruta(mysqli $conn, string $tipo, string $slug, int $id = 0): string
{
    // Mapa tipo:id → slug de su landing activa, cargado una vez por página.
    static $mapa = null;
    if ($mapa === null) {
        $mapa = [];
        foreach (['curso' => 'cursos', 'evento' => 'eventos'] as $t => $tabla) {
            $res = $conn->query("SELECT c.id, l.slug FROM $tabla c JOIN landing_pages l ON l.id = c.landing_page_id AND l.activo = 1");
            if ($res) foreach ($res->fetch_all(MYSQLI_ASSOC) as $f) $mapa[$t . ':' . (int) $f['id']] = $f['slug'];
        }
    }
    if ($id && isset($mapa[$tipo . ':' . $id])) return BASE_URL . '/index.php?action=landing&slug=' . urlencode($mapa[$tipo . ':' . $id]);
    return BASE_URL . '/index.php?action=' . urlencode($tipo) . '&slug=' . urlencode($slug);
}

/** Los utm_* de la petición actual, para no perderlos en una redirección. */
function pf_utm_actuales(): string
{
    $utm = array_filter($_GET, static fn($v, $k) => is_string($k) && str_starts_with($k, 'utm_') && is_string($v), ARRAY_FILTER_USE_BOTH);
    return $utm ? '&' . http_build_query($utm) : '';
}

/**
 * @param string $ruta     URL del contenido (relativa al sitio o absoluta)
 * @param string $titulo   Título que acompaña al enlace
 * @param string $campana  Identificador corto (normalmente el slug) para utm_campaign
 * @param string $variante 'boton' (con texto) o 'icono' (solo ícono, para tarjetas)
 */
function pf_compartir_boton(string $ruta, string $titulo, string $campana = '', string $variante = 'boton', string $clases = ''): void
{
    $url = seo_url_absoluta($ruta);
    $campana = mb_substr(preg_replace('/[^a-z0-9\-_]/i', '', $campana), 0, 60);
    $texto = $titulo . ' — Reto Arjuna';
    $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $redes = [
        ['whatsapp', 'WhatsApp', 'bi-whatsapp', static fn($u) => 'https://api.whatsapp.com/send?text=' . rawurlencode($texto . "\n" . $u)],
        ['facebook', 'Facebook', 'bi-facebook', static fn($u) => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($u)],
        ['x', 'X (Twitter)', 'bi-twitter-x', static fn($u) => 'https://x.com/intent/post?text=' . rawurlencode($texto) . '&url=' . rawurlencode($u)],
        ['telegram', 'Telegram', 'bi-telegram', static fn($u) => 'https://t.me/share/url?url=' . rawurlencode($u) . '&text=' . rawurlencode($texto)],
        ['correo', 'Correo', 'bi-envelope', static fn($u) => 'mailto:?subject=' . rawurlencode($texto) . '&body=' . rawurlencode($u)],
    ];
    $soloIcono = $variante === 'icono';
    ?>
    <div class="dropdown pf-compartir d-inline-block <?= $h($clases) ?>">
      <button type="button"
        class="btn btn-sm <?= $soloIcono ? 'btn-light border rounded-circle pf-compartir-icono' : 'btn-outline-secondary' ?> pf-compartir-boton"
        data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false"
        data-bs-popper-config='{"strategy":"fixed"}'
        data-titulo="<?= $h($texto) ?>"
        data-url-nativa="<?= $h(pf_compartir_url($url, 'compartir', $campana)) ?>"
        aria-label="Compartir <?= $h($titulo) ?>" title="Compartir">
        <i class="bi bi-share" aria-hidden="true"></i><?php if (!$soloIcono): ?> <span>Compartir</span><?php endif; ?>
      </button>
      <ul class="dropdown-menu dropdown-menu-end shadow-sm">
        <?php if (pf_compartir_codigo_promotor() !== ''): ?>
          <li><a class="dropdown-item-text small text-muted d-block text-decoration-none" style="max-width:240px" href="<?= $h(BASE_URL . '/panel/dashboard.php?action=comisiones') ?>"><i class="bi bi-gift me-1" aria-hidden="true"></i>Incluye tu código de <strong>Promueve y gana</strong></a></li>
          <li><hr class="dropdown-divider"></li>
        <?php endif; ?>
        <?php foreach ($redes as [$fuente, $nombre, $icono, $armar]): ?>
          <li><a class="dropdown-item" href="<?= $h($armar(pf_compartir_url($url, $fuente, $campana))) ?>" target="_blank" rel="noopener"><i class="bi <?= $icono ?> me-2" aria-hidden="true"></i><?= $nombre ?></a></li>
        <?php endforeach; ?>
        <li><hr class="dropdown-divider"></li>
        <li><button type="button" class="dropdown-item pf-compartir-copiar" data-url="<?= $h(pf_compartir_url($url, 'enlace', $campana)) ?>"><i class="bi bi-link-45deg me-2" aria-hidden="true"></i><span>Copiar enlace</span></button></li>
      </ul>
    </div>
    <?php
}

/** Bloque de compartir para el final de una landing (o donde el admin escriba [compartir]). */
function pf_compartir_bloque_landing(array $landing): string
{
    ob_start(); ?>
    <div class="pf-compartir-landing text-center py-4 px-3">
      <p class="mb-2 fw-semibold">¿Conoces a alguien a quien le sirva? Compártelo</p>
      <?php pf_compartir_boton(BASE_URL . '/index.php?action=landing&slug=' . urlencode((string) $landing['slug']), (string) ($landing['seo_titulo'] ?: $landing['titulo']), (string) $landing['slug']); ?>
    </div>
    <?php return (string) ob_get_clean();
}

/**
 * Landing activa de un curso/evento/producto: la vinculada por
 * landing_page_id (cursos/eventos) o la que apunta al contenido desde la
 * propia landing (landing_pages.item_tipo/item_id; así se vinculan los
 * productos). Devuelve ['slug' => …, 'titulo' => …] o null.
 */
function pf_landing_de_contenido(mysqli $conn, string $tipo, int $id, ?int $landingPageId = null): ?array
{
    static $cache = [];
    $clave = $tipo . ':' . $id . ':' . (int) $landingPageId;
    if (array_key_exists($clave, $cache)) return $cache[$clave];
    $fila = null;
    if ($landingPageId) {
        $s = $conn->prepare('SELECT slug, titulo FROM landing_pages WHERE id = ? AND activo = 1 LIMIT 1');
        $s->bind_param('i', $landingPageId); $s->execute(); $fila = $s->get_result()->fetch_assoc() ?: null; $s->close();
    }
    if (!$fila) {
        try {
            $s = $conn->prepare('SELECT slug, titulo FROM landing_pages WHERE item_tipo = ? AND item_id = ? AND activo = 1 ORDER BY updated_at DESC LIMIT 1');
            $s->bind_param('si', $tipo, $id); $s->execute(); $fila = $s->get_result()->fetch_assoc() ?: null; $s->close();
        } catch (Throwable $e) { $fila = null; } // instalación sin columnas item_tipo/item_id
    }
    return $cache[$clave] = $fila;
}

/** Botón «Ver landing» junto a Compartir/Editar (solo si el contenido tiene landing activa). */
function pf_ver_landing_boton(mysqli $conn, string $tipo, int $id, ?int $landingPageId = null): void
{
    $landing = pf_landing_de_contenido($conn, $tipo, $id, $landingPageId);
    if (!$landing || (string) $landing['slug'] === '') return;
    $url = BASE_URL . '/index.php?action=landing&slug=' . rawurlencode((string) $landing['slug']);
    echo '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener" title="Abre la página de venta en otra pestaña"><i class="bi bi-window"></i> Ver landing</a>';
}
