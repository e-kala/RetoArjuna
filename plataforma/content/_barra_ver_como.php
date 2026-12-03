<?php
// Barra fija «🧪 Estás viendo como…» (ver backend/ver_como.php). La incluye
// content/navbar.php, así aparece en sitio, Mi espacio, admin y foro. Solo
// pinta algo mientras un admin está dentro de una cuenta de prueba.
if (empty($_SESSION['ver_como']['admin_id'])) return;
require_once __DIR__ . '/../backend/ver_como.php';
$vcVolver = ver_como_caducar_si_toca($conn);
if ($vcVolver !== null): ?>
  <script>location.replace(<?= json_encode($vcVolver . (str_contains($vcVolver, '?') ? '&' : '?') . 'ver_como=caduco') ?>);</script>
<?php return; endif;
if (!ver_como_activo()) return;
$vcCuentas = ver_como_cuentas($conn);
$vcActual = (int) $_SESSION['usuario_perfil_id'];
$vcAccion = BASE_URL . '/backend/ver_como_accion.php';
$vcAqui = (string) ($_SERVER['REQUEST_URI'] ?? '');
$vcMin = max(0, (int) ceil((VER_COMO_HORAS * 3600 - (time() - (int) $_SESSION['ver_como']['desde'])) / 60));
$vcH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$vcPerfil = static function (array $c): string {
    $p = [(int) $c['con_membresia'] ? 'con membresía' : 'sin membresía'];
    if ((int) $c['cursos']) $p[] = $c['cursos'] . ' curso' . ((int) $c['cursos'] === 1 ? '' : 's');
    if ((int) $c['eventos']) $p[] = $c['eventos'] . ' evento' . ((int) $c['eventos'] === 1 ? '' : 's');
    return implode(', ', $p);
};
$vcNombre = '';
foreach ($vcCuentas as $c) if ((int) $c['id'] === $vcActual) $vcNombre = $c['username_cache'];
?>
<div id="pfBarraVerComo" role="status" style="position:fixed;left:0;right:0;bottom:0;z-index:2147483000;background:#1f1f1f;color:#fff;border-top:4px solid #f6c500;box-shadow:0 -4px 16px rgba(0,0,0,.25);font-size:14px;padding:8px 16px calc(8px + env(safe-area-inset-bottom, 0px));">
  <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;max-width:1200px;margin:0 auto;">
    <span style="flex:1 1 260px;">🧪 Estás viendo como <strong style="color:#f6c500;"><?= $vcH($vcNombre ?: ('#' . $vcActual)) ?></strong> <span style="opacity:.75;">(cuenta de prueba · vuelve sola a tu admin en <?= $vcMin >= 60 ? floor($vcMin / 60) . ' h ' . ($vcMin % 60) . ' min' : $vcMin . ' min' ?>)</span></span>
    <?php if (count($vcCuentas) > 1): ?>
    <form method="post" action="<?= $vcH($vcAccion) ?>" style="display:flex;gap:6px;align-items:center;margin:0;">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="entrar">
      <input type="hidden" name="destino" value="<?= $vcH($vcAqui) ?>">
      <label for="pfVerComoCambiar" style="opacity:.75;">Cambiar a</label>
      <select id="pfVerComoCambiar" name="usuario_id" style="max-width:240px;background:#fff;color:#111;border:0;border-radius:6px;padding:4px 6px;" onchange="this.form.submit()">
        <?php foreach ($vcCuentas as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $vcActual ? 'selected' : '' ?>><?= $vcH($c['username_cache']) ?> — <?= $vcH($vcPerfil($c)) ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button style="border:0;border-radius:6px;padding:4px 10px;">Cambiar</button></noscript>
    </form>
    <?php endif; ?>
    <form method="post" action="<?= $vcH($vcAccion) ?>" style="margin:0;">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="salir">
      <button style="background:#f6c500;color:#111;border:0;border-radius:999px;padding:6px 14px;font-weight:700;">↩ Volver a mi admin</button>
    </form>
  </div>
</div>
<style>body{padding-bottom:72px !important}</style>
