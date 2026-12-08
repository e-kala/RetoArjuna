<?php
// Footer único para todo el sitio (raíz, plataforma/, panel/ y foro/) — mismo
// patrón que content/navbar.php: quien incluye este archivo define, ANTES
// del include, esta variable opcional:
//   $navPrefijo  ruta relativa hasta la raíz del sitio: '' en index.php (raíz),
//                '../' desde plataforma/ o foro/inc/, '../../' desde panel/.
$navPrefijo = $navPrefijo ?? '';
$usuarioFooter = current_user();
// Aviso de index.php (pf_salir_de_inicio_viejo): se llegó a una página que ya
// no existe; el código permite buscar el caso en logs/errores.log.
$errorRefFooter = preg_match('/^E-\d{6}-[A-Z0-9]{4}$/', (string) ($_GET['error_ref'] ?? '')) ? (string) $_GET['error_ref'] : '';
?>
<?php if ($errorRefFooter !== ''): ?>
<div id="pfAvisoErrorRef" class="alert alert-warning shadow d-flex align-items-start gap-2 mb-0" role="alert"
     style="position:fixed;top:90px;right:16px;left:16px;margin-left:auto;max-width:420px;z-index:2000;background:#fff3cd;color:#664d03;border:1px solid #ffe69c;">
  <i class="bi bi-exclamation-triangle-fill mt-1"></i>
  <div class="flex-grow-1">
    <strong>Ocurrió un error y te trajimos aquí.</strong>
    <div class="small mt-1">Si se repite, compártenos este código:</div>
    <div class="d-flex align-items-center gap-2 mt-2">
      <code id="pfAvisoErrorCodigo" class="px-2 py-1 rounded" style="background:#fff;color:#212529;border:1px solid #ffe69c;user-select:all;"><?= htmlspecialchars($errorRefFooter) ?></code>
      <button type="button" class="btn btn-sm btn-outline-dark" id="pfAvisoErrorCopiar"><i class="bi bi-clipboard"></i> Copiar</button>
    </div>
  </div>
  <button type="button" class="btn-close" aria-label="Cerrar" onclick="document.getElementById('pfAvisoErrorRef').remove()"></button>
</div>
<script>
(function () {
  // Sin el parámetro en la barra: recargar no vuelve a mostrar el aviso.
  try { var u = new URL(location.href); u.searchParams.delete('error_ref'); history.replaceState(null, '', u); } catch (e) {}
  var btn = document.getElementById('pfAvisoErrorCopiar'), codigo = document.getElementById('pfAvisoErrorCodigo');
  function seleccionar() { var r = document.createRange(); r.selectNodeContents(codigo); var s = getSelection(); s.removeAllRanges(); s.addRange(r); }
  btn.addEventListener('click', function () {
    var listo = function () { btn.innerHTML = '<i class="bi bi-check2"></i> Copiado'; };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(codigo.textContent).then(listo).catch(function () { seleccionar(); try { document.execCommand('copy'); listo(); } catch (e) {} });
    } else { seleccionar(); try { document.execCommand('copy'); listo(); } catch (e) {} }
  });
})();
</script>
<?php endif; ?>
<footer class="pf-footer">
  <div class="pf-container">
    <nav class="pf-footer-links">
      <?php foreach (obtener_navbar_links('footer') as $footerLink): ?>
        <a href="<?= htmlspecialchars(navbar_href($footerLink['url'], $navPrefijo)) ?>" <?= (int) $footerLink['abre_nueva_pestana'] === 1 ? 'target="_blank" rel="noopener"' : '' ?>><?= htmlspecialchars($footerLink['texto']) ?></a>
      <?php endforeach; ?>
      <?php if (!$usuarioFooter): ?>
        <a href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=ingreso">Iniciar sesión</a>
        <a href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=registro">Crear Mi Cuenta</a>
      <?php endif; ?>
    </nav>
    <div class="pf-footer-contacto">
      <span class="pf-footer-contacto-label">¿Dudas o quieres platicar?</span>
      <a href="https://wa.me/5213321868372?text=Hola%2C%20tengo%20dudas%20sobre%20Reto%20Arjuna" target="_blank" rel="noopener">
        <i class="bi bi-whatsapp"></i> Escríbenos por WhatsApp
      </a>
    </div>
    <div class="pf-footer-social">
      <a href="https://www.krishnawest.com/" target="_blank" rel="noopener" aria-label="Krishna West">
        <img src="<?= htmlspecialchars($navPrefijo) ?>plataforma/img/logoKWM/LOGO-KRISHNA-WESTNEGRO-96.webp" alt="Krishna West" width="30" height="30" loading="lazy">
      </a>
      <a href="https://www.facebook.com/KrsnaWestMexico/" target="_blank" rel="noopener" aria-label="Facebook">Facebook</a>
      <a href="https://www.tiktok.com/@krishnaenmexico/" target="_blank" rel="noopener" aria-label="TikTok">TikTok</a>
      <a href="https://www.youtube.com/@krishnawestmexico" target="_blank" rel="noopener" aria-label="YouTube">YouTube</a>
    </div>
    <p class="pf-footer-copy small mb-1" style="max-width:640px;margin-inline:auto;text-align:center;">Academia Arjuna, hogar del Reto Arjuna, es un espacio de Krishna West México para aplicar la sabiduría de la Bhagavad Gita y las enseñanzas de Sri Krishna a la vida diaria.</p>
    <p class="pf-footer-copy">&copy; <?= date('Y') ?> Academia Arjuna · arjuna.mx</p>
  </div>
</footer>
<?php if (is_file(__DIR__ . '/_tutoriales.php')) include __DIR__ . '/_tutoriales.php'; // tutoriales guiados (Admin → Tutoriales) ?>
