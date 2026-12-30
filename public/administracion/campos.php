<?php
// Administración → Campos del panel: renombrar, reordenar, agregar y eliminar
// campos nuevos (los 59 del sistema solo permiten cambiar la etiqueta).
require_once __DIR__ . '/../../src/bootstrap.php';
require_auth();
require_role(['administrador']);

$u = current_user();
$titulo = 'Campos del panel';
$errores = [];

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

$editar_id = (int)($_GET['editar'] ?? 0);
$campo_edit = null;
if ($editar_id > 0) {
    $st = $pdo->prepare("SELECT * FROM campos_panel WHERE id = ?");
    $st->execute([$editar_id]);
    $campo_edit = $st->fetch() ?: null;
    if (!$campo_edit) {
        $editar_id = 0;
    } elseif (campo_panel_bloqueado($campo_edit)) {
        flash_set('Este campo es automático y no se puede editar.', 'error');
        header('Location: /administracion/campos.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        flash_set('Sesión inválida. Recargá la página.', 'error');
        header('Location: /administracion/campos.php');
        exit;
    }
    $accion = (string)($_POST['accion'] ?? '');

    if ($accion === 'guardar') {
        $id = (int)($_POST['campo_id'] ?? 0);
        $res = campo_panel_guardar($pdo, [
            'etiqueta' => (string)($_POST['etiqueta'] ?? ''),
            'tipo' => (string)($_POST['tipo'] ?? 'texto'),
            'grupo' => (string)($_POST['grupo'] ?? 'adjudicacion'),
            'opciones' => (string)($_POST['opciones'] ?? ''),
        ], $id);
        if ($res['ok']) {
            flash_set($res['msg']);
            header('Location: /administracion/campos.php');
            exit;
        }
        flash_set($res['msg'], 'error');
        header('Location: /administracion/campos.php' . ($id > 0 ? '?editar=' . $id : ''));
        exit;
    }

    if ($accion === 'mover') {
        $res = campo_panel_mover($pdo, (int)($_POST['campo_id'] ?? 0), (int)($_POST['dir'] ?? 0));
        if (!$res['ok']) flash_set($res['msg'], 'error');
        header('Location: /administracion/campos.php');
        exit;
    }

    if ($accion === 'reordenar') {
        $res = campo_panel_reordenar($pdo, (array)($_POST['ids'] ?? []), (string)($_POST['grupo'] ?? ''));
        if (!$res['ok']) flash_set($res['msg'], 'error');
        header('Location: /administracion/campos.php');
        exit;
    }

    if ($accion === 'eliminar') {
        $res = campo_panel_eliminar($pdo, (int)($_POST['campo_id'] ?? 0), (int)$u['id']);
        flash_set($res['msg'], $res['ok'] ? 'ok' : 'error');
        header('Location: /administracion/campos.php');
        exit;
    }

    header('Location: /administracion/campos.php');
    exit;
}

$campos_todos = campos_panel_listar($pdo, false);
$grupos = [
    'adjudicacion' => ['label' => 'Adjudicación', 'campos' => array_values(array_filter($campos_todos, fn($c) => $c['grupo'] === 'adjudicacion'))],
    'contencion' => ['label' => 'Contención', 'campos' => array_values(array_filter($campos_todos, fn($c) => $c['grupo'] === 'contencion'))],
];

$edit_protegido = $campo_edit && !empty($campo_edit['protegido']);
$form = [
    'etiqueta' => $campo_edit ? (string)$campo_edit['etiqueta'] : '',
    'tipo' => $campo_edit ? (string)$campo_edit['tipo'] : 'texto',
    'grupo' => $campo_edit ? (string)$campo_edit['grupo'] : 'adjudicacion',
    'opciones' => $campo_edit ? (string)($campo_edit['opciones'] ?? '') : '',
];

require __DIR__ . '/../../views/header.php';
?>
<section class="pantalla relative overflow-hidden bg-carbon px-4 py-8 md:px-6 md:py-10">
  <div class="orbe -right-24 top-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto w-full max-w-7xl">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-[11px] font-semibold uppercase tracking-[.22em] text-acentoClaro">Administración</p>
        <h1 class="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">Campos del panel</h1>
      </div>
      <a href="/panel.php" class="cta-sec">Volver al panel</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-[1fr_380px]">
      <!-- Listados -->
      <div class="space-y-6">
        <?php foreach ($grupos as $gclave => $g): ?>
        <div class="glass overflow-hidden">
          <div class="flex items-center justify-between border-b border-white/10 px-5 py-4">
            <h2 class="flex items-center gap-2 text-base font-semibold">
              <span class="h-2 w-2 rounded-full bg-acento"></span>
              <?= e($g['label']) ?>
            </h2>
            <span class="text-xs text-white/40"><?= count($g['campos']) ?> campos</span>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-[13px]">
              <thead class="bg-white/[0.03] text-[11px] uppercase tracking-wide text-white/45">
                <tr>
                  <th class="px-4 py-2.5 font-medium">Orden</th>
                  <th class="px-3 py-2.5 font-medium">N.º</th>
                  <th class="px-3 py-2.5 font-medium">Etiqueta</th>
                  <th class="px-3 py-2.5 font-medium">Tipo</th>
                  <th class="px-3 py-2.5 font-medium">Opciones</th>
                  <th class="px-4 py-2.5 text-right font-medium">Acciones</th>
                </tr>
              </thead>
              <tbody data-grupo-campos="<?= e($gclave) ?>">
                <?php if (!$g['campos']): ?>
                  <tr><td colspan="6" class="px-4 py-8 text-center text-sm text-white/40">Sin campos.</td></tr>
                <?php endif; ?>
                <?php foreach ($g['campos'] as $i => $c): $es_prot = !empty($c['protegido']); $es_bloq = campo_panel_bloqueado($c); ?>
                <tr class="border-t border-white/5 <?= $editar_id === (int)$c['id'] ? 'bg-acento/[0.08]' : '' ?>" data-campo-id="<?= (int)$c['id'] ?>">
                  <td class="whitespace-nowrap px-4 py-2.5">
                    <span class="inline-flex h-7 w-7 cursor-grab items-center justify-center rounded-md border border-white/10 bg-white/[0.04] text-white/35 transition hover:border-acento/50 hover:text-acento active:cursor-grabbing" draggable="true" data-campo-asa title="Arrastrá para reordenar" aria-label="Arrastrar para reordenar">
                      <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
                    </span>
                  </td>
                  <td class="px-3 py-2.5 text-white/40"><?= !empty($c['numero']) ? (int)$c['numero'] : '—' ?></td>
                  <td class="px-3 py-2.5">
                    <span class="font-medium text-white/90"><?= e((string)$c['etiqueta']) ?></span>
                    <?php if ($es_prot): ?>
                      <span class="ml-1.5 rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-white/45">Sistema</span>
                    <?php else: ?>
                      <span class="ml-1.5 rounded bg-acento/15 px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-acentoClaro">Nuevo</span>
                    <?php endif; ?>
                    <?php if ($es_bloq): ?>
                      <span class="ml-1.5 rounded bg-sky-500/15 px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-sky-300" title="Se completa automáticamente; no se puede editar">Automático</span>
                    <?php endif; ?>
                    <?php if (!$es_prot): ?><div class="mt-0.5 font-mono text-[10px] text-white/30"><?= e((string)$c['clave']) ?></div><?php endif; ?>
                  </td>
                  <td class="whitespace-nowrap px-3 py-2.5 text-white/60"><?= e(CAMPOS_PANEL_TIPOS_LABEL[(string)$c['tipo']] ?? (string)$c['tipo']) ?></td>
                  <td class="max-w-[220px] px-3 py-2.5 text-[12px] text-white/45">
                    <?php if (in_array((string)$c['tipo'], ['lista', 'checkbox'], true)): ?>
                      <span class="line-clamp-2" title="<?= e(str_replace("\n", ' · ', (string)$c['opciones'])) ?>"><?= e(str_replace("\n", ' · ', (string)$c['opciones'])) ?></span>
                    <?php else: ?>
                      <span class="text-white/20">—</span>
                    <?php endif; ?>
                  </td>
                  <td class="whitespace-nowrap px-4 py-2.5 text-right">
                    <?php if ($es_bloq): ?>
                      <span class="mini-btn inline-flex cursor-not-allowed opacity-40" title="Campo automático: no se puede editar">Bloqueado</span>
                    <?php else: ?>
                      <a href="/administracion/campos.php?editar=<?= (int)$c['id'] ?>" class="mini-btn inline-flex">Editar</a>
                    <?php endif; ?>
                    <?php if (!$es_prot && !$es_bloq): ?>
                    <form method="post" action="/administracion/campos.php" class="ml-1 inline-flex" onsubmit="return confirm('¿Eliminar el campo «<?= e((string)$c['etiqueta']) ?>» y todos sus valores? Se guarda un respaldo en la base.');">
                      <?= csrf_campo() ?>
                      <input type="hidden" name="accion" value="eliminar">
                      <input type="hidden" name="campo_id" value="<?= (int)$c['id'] ?>">
                      <button type="submit" class="mini-btn border-rose-500/30 text-rose-300 hover:border-rose-400 hover:text-rose-200">Eliminar</button>
                    </form>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- Formulario agregar / editar -->
      <div class="lg:sticky lg:top-24 lg:self-start">
        <div class="glass p-5 md:p-6">
          <h2 class="text-base font-semibold"><?= $campo_edit ? 'Editar campo' : 'Agregar campo' ?></h2>
          <?php if ($campo_edit): ?>
            <p class="mt-1 text-xs text-white/45">
              <?= $edit_protegido ? 'Campo del sistema (N.º ' . (int)$campo_edit['numero'] . '): solo podés cambiar la etiqueta.' : 'Campo nuevo · clave ' . e((string)$campo_edit['clave']) ?>
            </p>
          <?php endif; ?>

          <form method="post" action="/administracion/campos.php" class="mt-5 space-y-4">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="campo_id" value="<?= (int)$editar_id ?>">
            <div>
              <label class="etiqueta" for="cp-etiqueta">Nombre del campo</label>
              <input id="cp-etiqueta" name="etiqueta" type="text" maxlength="120" required class="campo" value="<?= e($form['etiqueta']) ?>" placeholder="Ej.: Número de factura">
            </div>
            <div>
              <label class="etiqueta" for="cp-grupo">Pestaña</label>
              <select id="cp-grupo" name="grupo" class="campo"<?= $edit_protegido ? ' disabled' : '' ?>>
                <option value="adjudicacion"<?= $form['grupo'] === 'adjudicacion' ? ' selected' : '' ?>>Adjudicación</option>
                <option value="contencion"<?= $form['grupo'] === 'contencion' ? ' selected' : '' ?>>Contención</option>
              </select>
              <?php if ($edit_protegido): ?><input type="hidden" name="grupo" value="<?= e($form['grupo']) ?>"><?php endif; ?>
            </div>
            <div>
              <label class="etiqueta" for="cp-tipo">Tipo de dato</label>
              <select id="cp-tipo" name="tipo" class="campo"<?= $edit_protegido ? ' disabled' : '' ?>>
                <?php foreach (CAMPOS_PANEL_TIPOS_NUEVOS as $t): ?>
                  <option value="<?= e($t) ?>"<?= $form['tipo'] === $t ? ' selected' : '' ?>><?= e(CAMPOS_PANEL_TIPOS_LABEL[$t] ?? $t) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($edit_protegido): ?><input type="hidden" name="tipo" value="<?= e($form['tipo']) ?>"><?php endif; ?>
            </div>
            <div id="cp-opciones-wrap">
              <label class="etiqueta" for="cp-opciones">Opciones (una por línea)</label>
              <textarea id="cp-opciones" name="opciones" rows="5" class="campo resize-y" placeholder="Opción 1&#10;Opción 2&#10;Opción 3"<?= $edit_protegido ? ' disabled' : '' ?>><?= e($form['opciones']) ?></textarea>
              <p class="mt-1 text-[11px] text-white/40">Solo para los tipos Lista y Casillas (selección múltiple).</p>
              <?php if ($edit_protegido): ?><input type="hidden" name="opciones" value="<?= e($form['opciones']) ?>"><?php endif; ?>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button type="submit" class="cta flex-1 justify-center py-2.5 text-[13px]"><?= $campo_edit ? 'Guardar cambios' : 'Agregar campo' ?></button>
              <?php if ($campo_edit): ?><a href="/administracion/campos.php" class="cta-sec py-2.5 text-[13px]">Cancelar</a><?php endif; ?>
            </div>
          </form>
        </div>

        <div class="ayuda mt-4 text-xs leading-relaxed">
          <strong class="text-white/80">Cómo funciona:</strong> los campos nuevos no modifican la estructura de la base: sus valores se guardan en <code>registros_campos</code>. Si eliminás un campo nuevo, sus valores se borran pero queda una copia de respaldo. Los cambios de un campo nuevo también quedan en el Historial de eventos del registro.
        </div>
      </div>
    </div>
  </div>
</section>
<script>
(function () {
  const tipo = document.getElementById('cp-tipo');
  const wrap = document.getElementById('cp-opciones-wrap');
  const upd = () => {
    if (!tipo || !wrap) return;
    wrap.style.display = (tipo.value === 'lista' || tipo.value === 'checkbox') ? '' : 'none';
  };
  if (tipo) { tipo.addEventListener('change', upd); upd(); }

  // Reordenar campos arrastrando y soltando (se guarda al soltar).
  const csrfCampos = <?= json_encode(csrf_token()) ?>;
  document.querySelectorAll('tbody[data-grupo-campos]').forEach(tbody => {
    let arrastrada = null;
    let movio = false;
    const guardarOrden = () => {
      const form = document.createElement('form');
      form.method = 'post';
      form.action = '/administracion/campos.php';
      const add = (name, value) => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = name; i.value = value;
        form.appendChild(i);
      };
      add('csrf', csrfCampos);
      add('accion', 'reordenar');
      add('grupo', tbody.dataset.grupoCampos);
      tbody.querySelectorAll('tr[data-campo-id]').forEach(tr => add('ids[]', tr.dataset.campoId));
      document.body.appendChild(form);
      form.submit();
    };
    tbody.addEventListener('dragstart', e => {
      const asa = e.target.closest('[data-campo-asa]');
      if (!asa) { e.preventDefault(); return; }
      arrastrada = asa.closest('tr[data-campo-id]');
      if (!arrastrada) return;
      movio = false;
      arrastrada.classList.add('opacity-50');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', arrastrada.dataset.campoId || '');
    });
    tbody.addEventListener('dragover', e => {
      if (!arrastrada) return;
      e.preventDefault();
      const fila = e.target.closest('tr[data-campo-id]');
      if (!fila || fila === arrastrada) return;
      const r = fila.getBoundingClientRect();
      const despues = e.clientY > r.top + r.height / 2;
      const ref = despues ? fila.nextSibling : fila;
      if (arrastrada.nextSibling !== ref && ref !== arrastrada) {
        tbody.insertBefore(arrastrada, ref);
        movio = true;
      }
    });
    tbody.addEventListener('drop', e => {
      if (arrastrada) e.preventDefault();
    });
    tbody.addEventListener('dragend', () => {
      if (!arrastrada) return;
      arrastrada.classList.remove('opacity-50');
      arrastrada = null;
      if (movio) guardarOrden();
    });
  });
})();
</script>
<?php require __DIR__ . '/../../views/footer.php'; ?>
