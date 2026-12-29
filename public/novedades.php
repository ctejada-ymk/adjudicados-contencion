<?php
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$titulo = 'Novedades';
$u = current_user();
require __DIR__ . '/../views/header.php';

$md = novedades_contenido();
?>
<section class="pantalla relative overflow-hidden bg-carbon px-4 py-10 md:px-6 md:py-14">
  <div class="orbe -right-24 top-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto w-full max-w-3xl">
    <div class="glass p-6 md:p-10">
      <p class="mb-2 text-[11px] font-semibold uppercase tracking-[.22em] text-acentoClaro">Registro de cambios</p>
      <div class="novedades space-y-4">
        <?php if (trim($md) === ''): ?>
          <p class="text-sm text-white/55">Todavía no hay novedades cargadas.</p>
        <?php else: ?>
          <?= novedades_markdown($md) ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../views/footer.php'; ?>
