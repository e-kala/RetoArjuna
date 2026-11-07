<?php
require_once __DIR__ . '/../backend/contenido_likes.php';

function pf_contenido_like_boton(mysqli $conn, string $tipo, int $contenidoId, ?array $usuario): void
{
    $usuarioId = $usuario ? (int) $usuario['id'] : null;
    $resumen = contenido_like_resumen($conn, $tipo, $contenidoId, $usuarioId);
    $activo = $resumen['activo'];
    $volver = (string) ($_SERVER['REQUEST_URI'] ?? (BASE_URL . '/index.php'));
    $ingreso = BASE_URL . '/index.php?action=ingreso&volver=' . urlencode($volver);
    ?>
    <button type="button"
      class="btn btn-sm pf-like-boton <?= $activo ? 'btn-danger' : 'btn-outline-secondary' ?>"
      data-tipo="<?= htmlspecialchars($tipo, ENT_QUOTES) ?>"
      data-contenido-id="<?= $contenidoId ?>"
      data-endpoint="<?= htmlspecialchars(BASE_URL . '/backend/contenido_like_toggle.php', ENT_QUOTES) ?>"
      data-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>"
      data-autenticado="<?= $usuario ? '1' : '0' ?>"
      data-ingreso="<?= htmlspecialchars($ingreso, ENT_QUOTES) ?>"
      aria-pressed="<?= $activo ? 'true' : 'false' ?>"
      aria-label="<?= $activo ? 'Quitar Me gusta' : 'Dar Me gusta' ?>">
      <i class="bi <?= $activo ? 'bi-heart-fill' : 'bi-heart' ?>" aria-hidden="true"></i>
      <span class="pf-like-etiqueta">Me gusta</span>
      <span class="pf-like-total"><?= (int) $resumen['total'] ?></span>
    </button>
    <?php
}
