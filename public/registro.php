<?php
// Tarjeta del registro: fragmento HTML para el modal (?modal=1) o página completa.
// También renderiza la tarjeta vacía de "Nuevo registro" (?nuevo=1&modal=1):
// el registro recién se crea al guardar (ver guardar_registro.php).
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();
$es_modal = !empty($_GET['modal']);
$id = (int)($_GET['id'] ?? 0);
$es_nuevo = $id <= 0 && !empty($_GET['nuevo']);
$volver = panel_query_sanitizar((string)($_GET['volver'] ?? ''));

$registro = $id > 0 ? registro_cargar($pdo, $id) : null;
if (!$es_nuevo && !$registro) {
    http_response_code(404);
    if ($es_modal) {
        echo '<div class="glass p-8 text-center text-sm text-rose-200">Registro no encontrado. <button type="button" class="mini-btn ml-2" onclick="cerrarTarjeta()">Cerrar</button></div>';
    } else {
        $titulo = 'Registro no encontrado';
        require __DIR__ . '/../views/header.php';
        echo '<section class="px-6 py-16 text-center"><p class="text-white/70">Registro no encontrado.</p><a href="/panel.php" class="cta-sec mt-5 inline-flex">Volver al panel</a></section>';
        require __DIR__ . '/../views/footer.php';
    }
    exit;
}

if ($es_nuevo) {
    $id = 0;
    $registro = [
        'id' => 0,
        'codigo' => '',
        'nombre_apellido' => '',
        'creado_en' => null,
        'actualizado_en' => null,
    ];
}

$campos = campos_panel_listar($pdo, true);
$duplicadas = campos_panel_etiquetas_duplicadas($campos);
$valores_nuevos = (!$es_nuevo && $id > 0) ? (registros_campos_cargar($pdo, [$id])[$id] ?? []) : [];

// Si el último guardado falló, se recuperan los valores que el usuario había cargado.
$borrador = registro_borrador_tomar($id);

$campos_adj = array_values(array_filter($campos, fn($c) => (string)$c['grupo'] === 'adjudicacion'));
$campos_con = array_values(array_filter($campos, fn($c) => (string)$c['grupo'] === 'contencion'));

$puede_adj = puede_editar_grupo($u, 'adjudicacion');
$puede_con = puede_editar_grupo($u, 'contencion');
$puede_algo = $puede_adj || $puede_con;
$es_admin = es_admin($u);

$historial = $es_nuevo ? [] : registro_historial($pdo, $id);
$comentarios = $es_nuevo ? [] : registro_comentarios($pdo, $id);
$nombre = trim((string)($registro['nombre_apellido'] ?? ''));
$codigo = $es_nuevo ? '' : (string)$registro['codigo'];

$titulo = $es_nuevo ? 'Nuevo registro' : ($codigo . ' · ' . ($nombre !== '' ? $nombre : 'Registro'));
$render_campos = function (array $lista, string $grupo) use ($registro, $valores_nuevos, $u, $duplicadas, $puede_adj, $puede_con, $borrador): void {
    $editable_grupo = $grupo === 'adjudicacion' ? $puede_adj : $puede_con;
    if (!$editable_grupo) {
        $motivo = !puede_editar_algo($u)
            ? 'Tu rol es de solo lectura: podés ver la información y comentar.'
            : 'Solo lectura: tu rol no permite editar los campos de ' . ($grupo === 'adjudicacion' ? 'Adjudicación' : 'Contención') . '.';
        echo '<p class="ayuda mb-4 text-xs">' . e($motivo) . '</p>';
    }
    echo '<div class="grid gap-4 md:grid-cols-2">';
    foreach ($lista as $campo) {
        $valor = campo_panel_valor_crudo($campo, $registro, $valores_nuevos);
        $editable = puede_editar_campo($u, $campo) && !campo_panel_bloqueado($campo);
        if ($editable && isset($borrador[(string)$campo['clave']])) $valor = $borrador[(string)$campo['clave']];
        echo campo_panel_input_html($campo, $valor, $editable, $duplicadas);
    }
    echo '</div>';
};

if (!$es_modal) {
    require __DIR__ . '/../views/header.php';
    echo '<section class="pantalla relative overflow-hidden bg-carbon px-4 py-8 md:px-6"><div class="orbe -right-24 top-0 h-96 w-96 bg-acento/10"></div><div class="relative mx-auto w-full max-w-5xl">';
}
?><div class="glass flex max-h-[90vh] flex-col overflow-hidden rounded-lg bg-grafito shadow-[0_40px_120px_-20px_rgba(0,0,0,0.9)]" data-scroll-modal>
  <!-- Cabecera fija (hija normal, no scrollea con el cuerpo) -->
  <div class="z-20 flex shrink-0 flex-wrap items-start justify-between gap-4 border-b border-white/10 bg-grafito px-5 py-4 md:px-6">
    <div class="min-w-0">
      <p class="text-[11px] font-semibold uppercase tracking-[.22em] text-acentoClaro"><?= e($es_nuevo ? 'NUEVO REGISTRO' : $codigo) ?></p>
      <h2 class="mt-0.5 truncate text-xl font-semibold tracking-tight md:text-2xl"><?= e($es_nuevo ? 'Nuevo registro' : ($nombre !== '' ? $nombre : 'Registro sin nombre')) ?></h2>
      <p class="mt-1 text-[11px] text-white/40">
        <?php if ($es_nuevo): ?>
          Completá los campos y guardá para crear el registro.
        <?php else: ?>
          Creado el <?= e(fmt_datetime((string)$registro['creado_en'])) ?> · Última actualización <?= e(fmt_datetime((string)$registro['actualizado_en'])) ?>
        <?php endif; ?>
      </p>
    </div>
    <div class="flex shrink-0 flex-wrap items-center gap-2">
      <?php if ($puede_algo): ?>
      <button type="submit" form="form-registro" class="cta h-10 px-5 py-0 text-[13px]">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
        Guardar
      </button>
      <?php endif; ?>
      <?php if (!$es_nuevo && $es_admin): ?>
      <button type="button" class="cta-sec h-10 border-rose-500/30 px-4 py-0 text-[13px] text-rose-300 hover:border-rose-400/60 hover:bg-rose-500/10 hover:text-rose-200" onclick="eliminarRegistro(<?= $id ?>)">Eliminar</button>
      <?php endif; ?>
      <button type="button" class="icono-btn h-10 w-10" onclick="cerrarTarjeta()" aria-label="Cerrar tarjeta" title="Cerrar">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
    </div>
  </div>

  <!-- Cuerpo con scroll propio: formulario, historial y comentarios -->
  <div class="modal-cuerpo min-h-0 flex-1 overflow-y-auto">
  <!-- Formulario de campos -->
  <form id="form-registro" method="post" action="/guardar_registro.php"<?= $borrador ? ' data-borrador="1"' : '' ?>>
    <?= csrf_campo() ?>
    <input type="hidden" name="registro_id" value="<?= $id ?>">
    <?php if ($es_nuevo): ?><input type="hidden" name="nuevo" value="1"><?php endif; ?>
    <input type="hidden" name="volver" value="<?= e($volver) ?>">

    <div class="px-5 py-6 md:px-6">
      <!-- Pestañas horizontales centradas arriba -->
      <div class="mb-6 flex flex-wrap items-center justify-center gap-2">
        <button type="button" data-tab-btn="adjudicacion" class="tab-horiz activo" onclick="mostrarTab('adjudicacion')">
          <span class="h-1.5 w-1.5 rounded-full bg-acento"></span>
          Adjudicación
          <span class="text-[11px] text-white/40"><?= count($campos_adj) ?></span>
        </button>
        <button type="button" data-tab-btn="contencion" class="tab-horiz" onclick="mostrarTab('contencion')">
          <span class="h-1.5 w-1.5 rounded-full bg-acento"></span>
          Contención
          <span class="text-[11px] text-white/40"><?= count($campos_con) ?></span>
        </button>
      </div>

      <!-- Paneles de campos -->
      <div class="min-w-0">
        <div data-tab-panel="adjudicacion">
          <?php $render_campos($campos_adj, 'adjudicacion'); ?>
        </div>
        <div data-tab-panel="contencion" class="hidden">
          <?php $render_campos($campos_con, 'contencion'); ?>
        </div>
      </div>
    </div>
  </form>

  <?php if (!$es_nuevo): ?>
  <!-- Historial y comentarios -->
  <div class="grid grid-cols-1 gap-6 border-t border-white/10 bg-carbon/40 px-5 py-6 md:px-6">
    <section>
      <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-white/70">
        <svg viewBox="0 0 24 24" class="h-4 w-4 text-acento" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        Historial de eventos
        <span class="rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-medium text-white/50"><?= count($historial) ?></span>
      </h3>
      <?php if (!$historial): ?>
        <p class="text-sm text-white/40">Sin eventos registrados.</p>
      <?php else: ?>
      <ol class="max-h-[380px] space-y-2 overflow-auto pr-1">
        <?php foreach (array_reverse($historial) as $h): ?>
        <li class="break-words rounded-md border border-white/5 bg-white/[0.025] px-3 py-2.5 text-[13px] leading-relaxed text-white/75">
          <?= historial_frase_html($h) ?>
        </li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
    </section>

    <section>
      <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-white/70">
        <svg viewBox="0 0 24 24" class="h-4 w-4 text-acento" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/></svg>
        Comentarios
        <span class="rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-medium text-white/50"><?= count($comentarios) ?></span>
      </h3>
      <?php if ($comentarios): ?>
      <div class="mb-4 max-h-[300px] space-y-2 overflow-auto pr-1">
        <?php foreach ($comentarios as $c): ?>
        <article class="break-words rounded-md border border-white/10 bg-white/[0.03] px-3.5 py-2.5 text-[13px]">
          <span class="font-semibold text-acentoClaro"><?= e((string)$c['autor_nombre']) ?></span>
          <span class="mx-2 text-sky-300"><?= e(fmt_datetime((string)$c['creado_en'])) ?></span>
          <span class="text-white/75"><?= e((string)$c['texto']) ?></span>
        </article>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if (puede_comentar($u)): ?>
      <form method="post" action="/agregar_comentario.php" class="space-y-2.5">
        <?= csrf_campo() ?>
        <input type="hidden" name="registro_id" value="<?= $id ?>">
        <input type="hidden" name="volver" value="<?= e($volver) ?>">
        <label for="nuevo-comentario" class="etiqueta">Nuevo comentario</label>
        <textarea id="nuevo-comentario" name="texto" required maxlength="3000" rows="3" class="campo resize-y" placeholder="Escribí un comentario para el equipo…"></textarea>
        <div class="flex items-center justify-between gap-3">
          <p class="text-[11px] text-white/40">Se envía por email a todos los usuarios activos.</p>
          <button type="submit" class="cta-sec px-4 py-2 text-[13px]">Comentar</button>
        </div>
      </form>
      <?php else: ?>
        <p class="text-xs text-white/40">Tu rol no permite comentar.</p>
      <?php endif; ?>
    </section>
  </div>
  <?php endif; ?>
  </div><!-- /.modal-cuerpo -->
<?php
echo '</div>';
if (!$es_modal) {
    echo '</div></section>';
    require __DIR__ . '/../views/footer.php';
}
?>
<?php if (!$es_modal): ?>
<?php require __DIR__ . '/../views/tarjeta_guardia.php'; ?>
<script>
(function () {
  window.guardiaTarjeta.iniciar(document.querySelector('[data-scroll-modal]'));
  window.mostrarTab = function (tab) {
    document.querySelectorAll('[data-tab-panel]').forEach(el => el.classList.toggle('hidden', el.dataset.tabPanel !== tab));
    document.querySelectorAll('[data-tab-btn]').forEach(b => b.classList.toggle('activo', b.dataset.tabBtn === tab));
  };
  window.cerrarTarjeta = function () {
    if (!window.guardiaTarjeta.confirmarSalida()) return;
    const volver = <?= json_encode($volver) ?>;
    window.location.href = '/panel.php' + (volver ? '?' + volver : '');
  };
  window.eliminarRegistro = async function (id) {
    if (!confirm('¿Eliminar definitivamente este registro? Se borran su historial y sus comentarios.')) return;
    const fd = new FormData();
    fd.append('registro_id', id);
    fd.append('csrf', <?= json_encode(csrf_token()) ?>);
    fd.append('volver', <?= json_encode($volver) ?>);
    try {
      const r = await fetch('/eliminar_registro.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } });
      const j = await r.json();
      if (!j.ok) { alert(j.msg || 'No se pudo eliminar.'); return; }
      window.guardiaTarjeta.soltar();
      const volver = <?= json_encode($volver) ?>;
      window.location.href = '/panel.php' + (volver ? '?' + volver : '');
    } catch (e) { alert('No se pudo eliminar. ' + e.message); }
  };
})();
</script>
<?php endif; ?>
