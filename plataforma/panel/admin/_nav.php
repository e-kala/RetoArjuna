<?php
require_once __DIR__ . '/_herramientas.php';
$ra_pagina_actual = basename($_SERVER['SCRIPT_NAME']);
?>
<div class="ra-admin-nav">
  <div class="ra-admin-nav-title"><i class="bi bi-grid-1x2-fill"></i> Herramientas</div>
  <a class="<?= $ra_pagina_actual === 'index.php' ? 'activo' : '' ?>" href="index.php">
    <i class="bi bi-speedometer2"></i><span>Dashboard</span>
  </a>
  <?php foreach (ra_admin_herramientas() as $ra_herramienta): ?>
    <?php $href = $ra_herramienta['href']; ?>
    <a class="<?= $ra_pagina_actual === $href ? 'activo' : '' ?>" href="<?= $href ?>">
      <i class="bi <?= htmlspecialchars($ra_herramienta['icono']) ?>"></i><span><?= htmlspecialchars($ra_herramienta['titulo']) ?></span>
    </a>
  <?php endforeach; ?>
</div>
