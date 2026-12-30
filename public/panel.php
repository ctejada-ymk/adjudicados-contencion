<?php
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();
$titulo = 'Panel';
$es_panel = true;

$campos = campos_panel_listar($pdo, true);
$por_clave = [];
foreach ($campos as $c) $por_clave[(string)$c['clave']] = $c;

$vista = (($_GET['vista'] ?? '') === 'calendario') ? 'calendario' : 'tabla';
$filtros = panel_filtros_leer($_GET, $campos);
$filtros_qs = panel_filtros_query($filtros);

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

// ---------------------------------------------------------------------------
// POST: columnas visibles / fijas y filtros guardados
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        flash_set('Sesión inválida. Recargá la página.', 'error');
        header('Location: /panel.php');
        exit;
    }
    $accion = (string)($_POST['accion'] ?? '');
    $volver_qs = panel_query_sanitizar((string)($_POST['volver_qs'] ?? ''));
    parse_str($volver_qs, $volver_arr);
    $vista_post = (($volver_arr['vista'] ?? '') === 'calendario') ? 'calendario' : 'tabla';
    $query_redirect = $volver_qs;

    if ($accion === 'guardar_columnas') {
        $validas = array_map(fn($c) => (string)$c['clave'], $campos);
        $sel = array_values(array_intersect(array_map('strval', (array)($_POST['columnas'] ?? [])), $validas));
        // Las columnas fijadas se manejan desde el encabezado de la tabla:
        // acá solo se conservan las que siguen visibles.
        $fij_izq = array_values(array_intersect(panel_columnas_fijas($pdo, (int)$u['id']), $sel));
        $fij_der = array_values(array_intersect(panel_columnas_fijas_derecha($pdo, (int)$u['id']), $sel));
        set_pref($pdo, (int)$u['id'], 'columnas_panel', json_encode($sel, JSON_UNESCAPED_UNICODE));
        set_pref($pdo, (int)$u['id'], 'columnas_fijas', json_encode($fij_izq, JSON_UNESCAPED_UNICODE));
        set_pref($pdo, (int)$u['id'], 'columnas_fijas_derecha', json_encode($fij_der, JSON_UNESCAPED_UNICODE));
        flash_set('Columnas guardadas.');
    } elseif ($accion === 'fijar_columna') {
        $clave = (string)($_POST['clave'] ?? '');
        $lado = (string)($_POST['lado'] ?? '');
        $activas = panel_columnas_activas($pdo, (int)$u['id'], $campos);
        if (in_array($clave, $activas, true) && in_array($lado, ['izq', 'der', 'ninguno'], true)) {
            $izq = panel_columnas_fijas($pdo, (int)$u['id']);
            $der = panel_columnas_fijas_derecha($pdo, (int)$u['id']);
            if ($lado === 'izq') {
                $izq = array_values(array_diff($izq, [$clave]));
                $izq[] = $clave;
                $der = array_values(array_diff($der, [$clave]));
            } elseif ($lado === 'der') {
                $der = array_values(array_diff($der, [$clave]));
                $der[] = $clave;
                $izq = array_values(array_diff($izq, [$clave]));
            } else {
                $izq = array_values(array_diff($izq, [$clave]));
                $der = array_values(array_diff($der, [$clave]));
            }
            $izq = array_values(array_intersect($activas, $izq));
            $der = array_values(array_intersect($activas, $der));
            set_pref($pdo, (int)$u['id'], 'columnas_fijas', json_encode($izq, JSON_UNESCAPED_UNICODE));
            set_pref($pdo, (int)$u['id'], 'columnas_fijas_derecha', json_encode($der, JSON_UNESCAPED_UNICODE));
            if (in_array($clave, $izq, true)) flash_set('Columna fijada a la izquierda.');
            elseif (in_array($clave, $der, true)) flash_set('Columna fijada a la derecha.');
            else flash_set('Columna desfijada.');
        }
    } elseif ($accion === 'guardar_filtro') {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $qs = panel_query_sanitizar((string)($_POST['filtro_qs'] ?? ''));
        parse_str($qs, $arr);
        unset($arr['vista'], $arr['cal_campo'], $arr['mes']);
        $f = panel_filtros_leer($arr, $campos);
        if ($nombre === '' || mb_strlen($nombre) > 60) {
            flash_set('Poné un nombre al filtro (máximo 60 caracteres).', 'error');
        } elseif (!panel_filtros_activos($f)) {
            flash_set('Activá al menos un filtro antes de guardarlo.', 'error');
        } else {
            $guardados = json_decode((string)(get_pref($pdo, (int)$u['id'], 'filtros_guardados') ?? ''), true);
            if (!is_array($guardados)) $guardados = [];
            $query_nueva = http_build_query(panel_filtros_query($f));
            $encontrado = false;
            foreach ($guardados as &$g) {
                if (mb_strtolower((string)($g['nombre'] ?? '')) === mb_strtolower($nombre)) {
                    $g = ['nombre' => $nombre, 'query' => $query_nueva];
                    $encontrado = true;
                    break;
                }
            }
            unset($g);
            if (!$encontrado) $guardados[] = ['nombre' => $nombre, 'query' => $query_nueva];
            set_pref($pdo, (int)$u['id'], 'filtros_guardados', json_encode(array_values($guardados), JSON_UNESCAPED_UNICODE));
            flash_set('Filtro guardado.');
        }
    } elseif ($accion === 'eliminar_filtro') {
        $idx = (int)($_POST['indice'] ?? -1);
        $guardados = json_decode((string)(get_pref($pdo, (int)$u['id'], 'filtros_guardados') ?? ''), true);
        if (is_array($guardados) && isset($guardados[$idx])) {
            array_splice($guardados, $idx, 1);
            set_pref($pdo, (int)$u['id'], 'filtros_guardados', json_encode(array_values($guardados), JSON_UNESCAPED_UNICODE));
            flash_set('Filtro eliminado.');
        }
    }

    $destino = '/panel.php' . ($query_redirect !== '' ? '?' . $query_redirect : '');
    header('Location: ' . $destino);
    exit;
}

// ---------------------------------------------------------------------------
// Datos para la vista
// ---------------------------------------------------------------------------
$columnas_activas = panel_columnas_activas($pdo, (int)$u['id'], $campos);
$columnas_fijas = panel_columnas_fijas($pdo, (int)$u['id']);
$columnas_fijas_der = panel_columnas_fijas_derecha($pdo, (int)$u['id']);
$cols_izq = [];
$cols_mid = [];
$cols_der = [];
foreach ($columnas_activas as $cl) {
    if (!isset($por_clave[$cl])) continue;
    if (in_array($cl, $columnas_fijas, true)) $cols_izq[] = $por_clave[$cl];
    elseif (in_array($cl, $columnas_fijas_der, true)) $cols_der[] = $por_clave[$cl];
    else $cols_mid[] = $por_clave[$cl];
}
$cols_tabla = array_merge($cols_izq, $cols_mid, $cols_der);

$filtros_guardados = json_decode((string)(get_pref($pdo, (int)$u['id'], 'filtros_guardados') ?? ''), true);
if (!is_array($filtros_guardados)) $filtros_guardados = [];

$registros = [];
$eventos_cal = [];
$cal_campo = 'fecha_registro';
$mes = date('Y-m');
$campos_fecha = panel_campos_fecha($campos);
$campos_lista = panel_campos_lista($campos);

if ($vista === 'tabla') {
    $registros = panel_registros_listar($pdo, $campos, $filtros);
} else {
    $claves_fecha = array_map(fn($c) => (string)$c['clave'], $campos_fecha);
    $cal_get = (string)($_GET['cal_campo'] ?? 'fecha_registro');
    if (in_array($cal_get, $claves_fecha, true)) $cal_campo = $cal_get;
    elseif ($claves_fecha) $cal_campo = $claves_fecha[0];
    $mes_get = (string)($_GET['mes'] ?? '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes_get)) $mes_get = date('Y-m');
    $mes = $mes_get;
    $ts_mes = strtotime($mes . '-01');
    $primer_dow = (int)date('N', $ts_mes);
    $fin_mes = date('Y-m-t', $ts_mes);
    $ultimo_dow = (int)date('N', strtotime($fin_mes));
    $cal_desde = date('Y-m-d', strtotime($mes . '-01 -' . ($primer_dow - 1) . ' days'));
    $cal_hasta = date('Y-m-d', strtotime($fin_mes . ' +' . (7 - $ultimo_dow) . ' days'));
    $eventos_cal = panel_calendario_eventos($pdo, $campos, $filtros, $cal_campo, $cal_desde, $cal_hasta);
}

$valores_nuevos = [];
if ($vista === 'tabla' && $registros) {
    $valores_nuevos = registros_campos_cargar($pdo, array_map(fn($r) => (int)$r['id'], $registros));
}

/** Query actual del panel (sin abrir). */
$query_base = array_merge(['vista' => $vista === 'calendario' ? 'calendario' : ''], $filtros_qs);
if ($vista === 'calendario') { $query_base['cal_campo'] = $cal_campo; $query_base['mes'] = $mes; }
$query_base = array_filter($query_base, fn($v) => $v !== '' && $v !== null);
$volver_qs = http_build_query($query_base);

$hoy = date('Y-m-d');
$meses_es = ['01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril', '05' => 'Mayo', '06' => 'Junio',
    '07' => 'Julio', '08' => 'Agosto', '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'];

require __DIR__ . '/../views/header.php';
?>
<div class="relative flex min-h-0 flex-1 flex-col">
  <!-- Barra superior del panel -->
  <div class="shrink-0 border-b border-white/5 bg-carbon/40 px-6 py-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2">
        <a href="/panel.php?<?= e(http_build_query(array_merge($filtros_qs, ['vista' => 'tabla']))) ?>" class="vista-btn<?= $vista === 'tabla' ? ' vista-activa' : '' ?>">Tabla</a>
        <a href="/panel.php?<?= e(http_build_query(array_merge($filtros_qs, ['vista' => 'calendario', 'cal_campo' => $cal_campo, 'mes' => $mes]))) ?>" class="vista-btn<?= $vista === 'calendario' ? ' vista-activa' : '' ?>">Calendario</a>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a href="/exportar.php?<?= e(http_build_query(array_merge(['tipo' => 'csv'], $filtros_qs))) ?>" class="cta-sec h-10 px-4 text-[13px]">Exportar CSV</a>
        <?php if (es_admin($u)): ?>
        <a href="/exportar.php?<?= e(http_build_query(array_merge(['tipo' => 'sql'], $filtros_qs))) ?>" class="cta-sec h-10 px-4 text-[13px]">Exportar MySQL</a>
        <?php endif; ?>
        <?php if ($vista === 'tabla'): ?>
        <button id="btn-columnas" type="button" class="cta-sec h-10 px-4 text-[13px]">Columnas</button>
        <?php endif; ?>
        <?php if (puede_editar_algo($u)): ?>
        <button type="button" id="btn-nuevo-registro" class="cta h-10 px-4 text-[13px]">
          <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
          Nuevo registro
        </button>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($filtros_guardados || panel_filtros_activos($filtros)): ?>
    <div class="mt-3 flex flex-wrap items-center gap-2">
      <?php if (panel_filtros_activos($filtros)): ?>
        <span class="rounded-full border border-acento/40 bg-acento/10 px-3 py-1 text-xs text-acentoClaro">Filtros activos</span>
        <a href="/panel.php?vista=<?= e($vista) ?>" class="text-xs text-white/55 underline-offset-2 hover:text-white hover:underline">Limpiar filtros</a>
      <?php endif; ?>
      <?php foreach ($filtros_guardados as $idx => $g): ?>
        <span class="inline-flex items-center overflow-hidden rounded-full border border-white/15 bg-white/[0.04] text-xs">
          <a href="/panel.php?<?= e((string)$g['query']) ?>" class="px-3 py-1 text-white/80 transition hover:bg-acento/10 hover:text-acento"><?= e((string)$g['nombre']) ?></a>
          <form method="post" action="/panel.php" class="inline-flex">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="eliminar_filtro">
            <input type="hidden" name="indice" value="<?= (int)$idx ?>">
            <input type="hidden" name="volver_qs" value="<?= e($volver_qs) ?>">
            <button type="submit" class="px-2 py-1 text-white/40 transition hover:bg-rose-500/20 hover:text-rose-300" title="Eliminar filtro guardado" aria-label="Eliminar filtro guardado">&times;</button>
          </form>
        </span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($vista === 'tabla'): ?>
  <!-- TABLA -->
  <div class="min-h-0 flex-1 overflow-auto px-4 pb-10 pt-4 md:px-6">
    <?php if (!$cols_tabla): ?>
      <div class="glass p-8 text-center text-sm text-white/60">No hay columnas visibles. Abrí <strong>Columnas</strong> y elegí al menos una.</div>
    <?php else: ?>
    <div class="glass overflow-hidden">
      <div class="overflow-auto">
        <table id="tabla-panel" class="w-full border-collapse text-left text-[13px]"
          data-pin-izq="<?= e(json_encode(array_values(array_intersect($columnas_activas, $columnas_fijas)))) ?>"
          data-pin-der="<?= e(json_encode(array_values(array_intersect($columnas_activas, $columnas_fijas_der)))) ?>">
          <thead class="sticky top-0 z-10 bg-grafito/95 backdrop-blur">
            <tr>
              <?php foreach ($cols_tabla as $c):
                $cl = (string)$c['clave'];
                $es_fija_izq = in_array($cl, $columnas_fijas, true);
                $es_fija_der = in_array($cl, $columnas_fijas_der, true);
                $es_fija = $es_fija_izq || $es_fija_der;
                $clase_pin = $es_fija ? 'sticky z-20 bg-grafito' : '';
                $clase_pin_btn = $es_fija ? 'opacity-100 text-acento' : 'opacity-0 group-hover:opacity-100 focus-visible:opacity-100';
                $lado_pin = $es_fija_izq ? 'izq' : ($es_fija_der ? 'der' : '');
              ?>
              <th data-col="<?= e($cl) ?>" data-tipo="<?= e((string)$c['tipo']) ?>" data-fijada="<?= $lado_pin ?>" aria-sort="none" class="group <?= $clase_pin ?> whitespace-nowrap border-b border-white/10 px-3 py-2 text-left text-[12px] font-semibold text-white/80">
                <div class="flex items-center justify-between gap-[6px] whitespace-nowrap">
                  <button type="button" class="flex min-w-0 flex-1 cursor-pointer items-center justify-between gap-[6px] text-left font-semibold text-white/80 transition hover:text-white" data-sort-col="<?= e($cl) ?>" title="Ordenar por <?= e((string)$c['etiqueta']) ?>" aria-label="Ordenar por <?= e((string)$c['etiqueta']) ?>">
                    <span class="truncate"><?= e((string)$c['etiqueta']) ?></span>
                    <span class="sort-icon shrink-0 text-[10px] leading-none tracking-[-.08em] text-white/25" data-sort-icon aria-hidden="true">▲▼</span>
                  </button>
                  <button type="button" class="pin-menu-btn inline-flex h-5 w-5 shrink-0 items-center justify-center rounded text-[14px] leading-none text-white/50 transition hover:bg-white/10 hover:text-white <?= $clase_pin_btn ?>" data-pin-menu="<?= e($cl) ?>" data-fijada="<?= $es_fija ? '1' : '0' ?>" aria-haspopup="true" aria-expanded="false" aria-controls="pin-menu" aria-label="Opciones de fijado para <?= e((string)$c['etiqueta']) ?>" title="Fijar columna">⋮</button>
                </div>
              </th>
              <?php endforeach; ?>
            </tr>
            <tr class="bg-white/[0.02]">
              <?php foreach ($cols_tabla as $c):
                $cl = (string)$c['clave'];
                $es_fija_izq = in_array($cl, $columnas_fijas, true);
                $es_fija_der = in_array($cl, $columnas_fijas_der, true);
                $clase_pin = ($es_fija_izq || $es_fija_der) ? 'sticky z-20 bg-grafito' : '';
              ?>
              <th data-col="<?= e($cl) ?>" class="<?= $clase_pin ?> border-b border-white/5 px-2 py-1">
                <input type="search" data-buscar-col="<?= e($cl) ?>" placeholder="Buscar…" size="1" class="block w-full min-w-0 rounded border border-white/10 bg-carbon/60 px-2 py-0.5 text-[11px] font-normal text-white outline-none placeholder:text-white/25 focus:border-acento/70" aria-label="Buscar en <?= e((string)$c['etiqueta']) ?>">
              </th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php if (!$registros): ?>
              <tr><td colspan="<?= count($cols_tabla) ?>" class="px-4 py-10 text-center text-sm text-white/50">No hay registros para mostrar.</td></tr>
            <?php endif; ?>
            <?php foreach ($registros as $r):
              $rid = (int)$r['id'];
              $vn = $valores_nuevos[$rid] ?? [];
            ?>
            <tr data-id="<?= $rid ?>" class="cursor-pointer border-b border-white/5 transition hover:bg-acento/[0.06]">
              <?php foreach ($cols_tabla as $c):
                $cl = (string)$c['clave'];
                $texto = campo_panel_valor($c, $r, $vn);
                $es_fija = in_array($cl, $columnas_fijas, true) || in_array($cl, $columnas_fijas_der, true);
                // Valor crudo para ordenar: las fechas visibles (dd/mm/aaaa) no se ordenan bien como texto.
                $orden = in_array((string)$c['tipo'], ['fecha', 'numero'], true) ? trim(campo_panel_valor_crudo($c, $r, $vn)) : null;
              ?>
              <td data-col="<?= e($cl) ?>"<?= $orden !== null ? ' data-orden="' . e($orden) . '"' : '' ?> class="<?= $es_fija ? 'sticky z-[5] bg-grafito ' : '' ?>max-w-[340px] truncate px-4 py-3 <?= $texto === '—' ? 'text-white/30' : 'text-white/85' ?>" title="<?= e($texto) ?>"><?= e($texto) ?></td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <p id="tabla-vacia" class="mt-3 hidden text-center text-xs text-white/40">Ningún registro coincide con la búsqueda por columna.</p>
    <?php endif; ?>
  </div>

  <?php else: ?>
  <!-- CALENDARIO -->
  <div class="min-h-0 flex-1 overflow-auto px-4 pb-10 pt-5 md:px-6">
    <?php
      $prev_mes = date('Y-m', strtotime($mes . '-01 -1 month'));
      $next_mes = date('Y-m', strtotime($mes . '-01 +1 month'));
      $qs_cal_base = array_merge($filtros_qs, ['vista' => 'calendario', 'cal_campo' => $cal_campo]);
    ?>
    <div class="glass p-4 md:p-6">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
          <a href="/panel.php?<?= e(http_build_query(array_merge($qs_cal_base, ['mes' => $prev_mes]))) ?>" class="icono-btn" aria-label="Mes anterior">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 6l-6 6 6 6"/></svg>
          </a>
          <h2 class="min-w-[170px] text-center text-base font-semibold tracking-tight"><?= e($meses_es[substr($mes, 5, 2)] . ' ' . substr($mes, 0, 4)) ?></h2>
          <a href="/panel.php?<?= e(http_build_query(array_merge($qs_cal_base, ['mes' => $next_mes]))) ?>" class="icono-btn" aria-label="Mes siguiente">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 6l6 6-6 6"/></svg>
          </a>
        </div>
        <form method="get" action="/panel.php" class="flex flex-wrap items-center gap-2">
          <input type="hidden" name="vista" value="calendario">
          <input type="hidden" name="mes" value="<?= e($mes) ?>">
          <?php foreach ($filtros_qs as $k => $v): ?><input type="hidden" name="<?= e((string)$k) ?>" value="<?= e((string)$v) ?>"><?php endforeach; ?>
          <label for="cal-campo" class="text-xs text-white/50">Ver fechas de</label>
          <select id="cal-campo" name="cal_campo" class="campo !mt-0 !w-auto !py-2 text-[13px]" onchange="this.form.submit()">
            <?php foreach ($campos_fecha as $cf): ?>
              <option value="<?= e((string)$cf['clave']) ?>"<?= (string)$cf['clave'] === $cal_campo ? ' selected' : '' ?>><?= e((string)$cf['etiqueta']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>

      <div class="grid grid-cols-7 gap-px overflow-hidden rounded-md border border-white/10 bg-white/10 text-xs">
        <?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $dw): ?>
          <div class="bg-grafito px-2 py-2 text-center text-[11px] font-semibold uppercase tracking-wide text-white/45"><?= e($dw) ?></div>
        <?php endforeach; ?>
        <?php
          $cursor = strtotime($cal_desde);
          $limite = strtotime($cal_hasta);
          while ($cursor <= $limite):
            $f = date('Y-m-d', $cursor);
            $en_mes = (substr($f, 0, 7) === $mes);
            $evs = $eventos_cal[$f] ?? [];
        ?>
          <div class="min-h-[104px] bg-carbon/80 p-1.5 <?= $en_mes ? '' : 'opacity-40' ?> <?= $f === $hoy ? 'ring-1 ring-inset ring-acento/70' : '' ?>">
            <div class="mb-1 flex items-center justify-between px-1">
              <span class="text-[11px] font-semibold <?= $f === $hoy ? 'text-acento' : 'text-white/50' ?>"><?= (int)date('j', $cursor) ?></span>
              <?php if ($evs): ?><span class="rounded-full bg-acento/15 px-1.5 text-[10px] font-semibold text-acentoClaro"><?= count($evs) ?></span><?php endif; ?>
            </div>
            <div class="space-y-1">
              <?php foreach (array_slice($evs, 0, 4) as $ev): ?>
                <button type="button" data-abrir="<?= (int)$ev['id'] ?>" class="block w-full truncate rounded border border-acento/25 bg-acento/10 px-1.5 py-1 text-left text-[11px] text-white/85 transition hover:border-acento/60 hover:bg-acento/20 hover:text-white" title="<?= e($ev['codigo'] . ' · ' . $ev['titulo']) ?>">
                  <?= e($ev['titulo']) ?>
                </button>
              <?php endforeach; ?>
              <?php if (count($evs) > 4): ?>
                <div class="px-1 text-[10px] text-white/40">+<?= count($evs) - 4 ?> más</div>
              <?php endif; ?>
            </div>
          </div>
        <?php $cursor = strtotime('+1 day', $cursor); endwhile; ?>
      </div>
      <p class="mt-3 text-xs text-white/40">Cada registro aparece en el día que corresponde al campo elegido. Clic en un registro para abrir la tarjeta.</p>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- ===================== DRAWER FILTROS ===================== -->
<div id="filtros-overlay" class="fixed inset-0 z-[60] hidden bg-black/60 backdrop-blur-[2px]"></div>
<aside id="drawer-filtros" class="drawer drawer-ancha cerrado" aria-label="Filtros">
  <div class="mb-4 flex items-center justify-between">
    <h3 class="text-lg font-semibold tracking-tight">Filtros</h3>
    <button type="button" class="icono-btn" data-cerrar-filtros aria-label="Cerrar filtros">
      <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
  </div>
  <form method="get" action="/panel.php" class="flex min-h-0 flex-1 flex-col">
    <input type="hidden" name="vista" value="<?= e($vista) ?>">
    <?php if ($vista === 'calendario'): ?>
      <input type="hidden" name="cal_campo" value="<?= e($cal_campo) ?>">
      <input type="hidden" name="mes" value="<?= e($mes) ?>">
    <?php endif; ?>
    <div class="min-h-0 flex-1 space-y-5 overflow-y-auto pr-1">
      <div>
        <label class="etiqueta" for="fl-q">Búsqueda general</label>
        <input id="fl-q" name="q" type="search" class="campo" placeholder="Nombre, ID, asesor, CUIT…" value="<?= e($filtros['q']) ?>">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="etiqueta" for="fl-desde">Fecha de registro desde</label>
          <input id="fl-desde" name="desde" type="date" class="campo" value="<?= e($filtros['desde']) ?>">
        </div>
        <div>
          <label class="etiqueta" for="fl-hasta">Fecha de registro hasta</label>
          <input id="fl-hasta" name="hasta" type="date" class="campo" value="<?= e($filtros['hasta']) ?>">
        </div>
      </div>
      <?php if ($campos_lista): ?>
      <div>
        <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-white/45">Filtros por campo</h4>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <?php foreach ($campos_lista as $c): $cl = (string)$c['clave']; $sel = (string)($filtros['campos'][$cl] ?? ''); ?>
          <div class="min-w-0">
            <label class="etiqueta" for="fl-<?= e($cl) ?>"><?= e((string)$c['etiqueta']) ?><?= $c['grupo'] === 'contencion' ? ' · Contención' : '' ?></label>
            <select id="fl-<?= e($cl) ?>" name="f_<?= e($cl) ?>" class="campo">
              <option value="">Todos</option>
              <?php foreach (campo_panel_opciones($c) as $op): ?>
                <option value="<?= e($op) ?>"<?= $op === $sel ? ' selected' : '' ?>><?= e($op) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
    <div class="mt-4 flex items-center gap-2 border-t border-white/10 pt-4">
      <a href="/panel.php?vista=<?= e($vista) ?>" class="cta-sec flex-1 justify-center py-2.5 text-[13px]">Limpiar</a>
      <button type="submit" class="cta flex-1 justify-center py-2.5 text-[13px]">Aplicar filtros</button>
    </div>
  </form>
  <form method="post" action="/panel.php" class="mt-4 border-t border-white/10 pt-4">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar_filtro">
    <input type="hidden" name="volver_qs" value="<?= e($volver_qs) ?>">
    <input type="hidden" name="filtro_qs" id="filtro-qs-guardar" value="<?= e($volver_qs) ?>">
    <label class="etiqueta" for="fl-guardar-nombre">Guardar filtros actuales como</label>
    <div class="mt-1.5 flex gap-2">
      <input id="fl-guardar-nombre" name="nombre" type="text" maxlength="60" class="campo !mt-0 flex-1" placeholder="Ej.: Contención · sin comunicar">
      <button type="submit" class="cta-sec px-4 py-2.5 text-[13px]">Guardar</button>
    </div>
    <p class="mt-2 text-[11px] text-white/40">Se guarda la combinación de filtros que está aplicada en el panel.</p>
  </form>
</aside>

<!-- ===================== DRAWER COLUMNAS ===================== -->
<div id="columnas-overlay" class="fixed inset-0 z-[60] hidden bg-black/60 backdrop-blur-[2px]"></div>
<aside id="drawer-columnas" class="drawer cerrado" aria-label="Columnas">
  <div class="mb-4 flex items-center justify-between">
    <h3 class="text-lg font-semibold tracking-tight">Columnas de la tabla</h3>
    <button type="button" class="icono-btn" data-cerrar-columnas aria-label="Cerrar columnas">
      <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
  </div>
  <form method="post" action="/panel.php" id="form-columnas" class="flex min-h-0 flex-1 flex-col">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar_columnas">
    <input type="hidden" name="volver_qs" value="<?= e($volver_qs) ?>">
    <div id="cols-lista" class="min-h-0 flex-1 space-y-1.5 overflow-y-auto pr-1">
      <?php foreach ($campos as $c): $cl = (string)$c['clave']; $marcada = in_array($cl, $columnas_activas, true); ?>
      <div class="col-row flex cursor-grab items-center gap-2 rounded-md border border-white/10 bg-white/[0.03] px-3 py-2 active:cursor-grabbing" draggable="true" data-clave="<?= e($cl) ?>">
        <span class="col-asa shrink-0 text-white/30" title="Arrastrá para reordenar" aria-hidden="true">
          <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
        </span>
        <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-2.5 text-sm">
          <input type="checkbox" data-col-check value="<?= e($cl) ?>" class="h-4 w-4 shrink-0 accent-acento"<?= $marcada ? ' checked' : '' ?>>
          <span class="truncate"><?= e((string)$c['etiqueta']) ?></span>
          <?php if (!empty($c['numero'])): ?><span class="ml-auto shrink-0 text-[10px] text-white/35">N.º <?= (int)$c['numero'] ?></span><?php endif; ?>
        </label>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="mt-4 flex items-center gap-2 border-t border-white/10 pt-4">
      <button type="button" id="cols-restablecer" class="cta-sec flex-1 justify-center py-2.5 text-[13px]">Por defecto</button>
      <button type="submit" class="cta flex-1 justify-center py-2.5 text-[13px]">Guardar columnas</button>
    </div>
  </form>
</aside>

<!-- ===================== MENÚ CONTEXTUAL DE FIJADO ===================== -->
<div id="pin-menu" class="fixed z-[95] hidden min-w-[200px] rounded-lg border border-white/10 bg-grafito/95 p-1.5 shadow-[0_20px_50px_-10px_rgba(0,0,0,0.75)] backdrop-blur-sm" role="menu" aria-label="Opciones de fijado de columna">
  <button type="button" role="menuitem" data-pin-op="izq" class="menu-item text-[13px]" title="Fijar esta columna a la izquierda">Fijar a la izquierda</button>
  <button type="button" role="menuitem" data-pin-op="der" class="menu-item text-[13px]" title="Fijar esta columna a la derecha">Fijar a la derecha</button>
  <button type="button" role="menuitem" data-pin-op="ninguno" class="menu-item text-[13px]" title="Quitar la fijación de esta columna">Desfijar</button>
</div>

<!-- ===================== MODAL TARJETA ===================== -->
<div id="modal" class="fixed inset-0 z-[80] hidden">
  <div id="modal-fondo" class="absolute inset-0 overflow-hidden bg-black/70 backdrop-blur-sm"></div>
  <div id="modal-scroll" class="pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden p-3 md:p-6">
    <div id="modal-body" class="pointer-events-auto relative w-full max-w-5xl"></div>
  </div>
</div>

<?php require __DIR__ . '/../views/tarjeta_guardia.php'; ?>
<script>
(function () {
  const csrf = <?= json_encode(csrf_token()) ?>;
  const panelBase = '/panel.php';
  const modal = document.getElementById('modal');
  const modalBody = document.getElementById('modal-body');

  // ---------- Drawers ----------
  function abrirDrawer(idDrawer, idOverlay) {
    document.getElementById(idDrawer).classList.remove('cerrado');
    document.getElementById(idOverlay).classList.remove('hidden');
  }
  function cerrarDrawer(idDrawer, idOverlay) {
    document.getElementById(idDrawer).classList.add('cerrado');
    document.getElementById(idOverlay).classList.add('hidden');
  }
  const btnFiltros = document.getElementById('btn-filtros');
  if (btnFiltros) btnFiltros.addEventListener('click', () => abrirDrawer('drawer-filtros', 'filtros-overlay'));
  document.getElementById('filtros-overlay').addEventListener('click', () => cerrarDrawer('drawer-filtros', 'filtros-overlay'));
  document.querySelectorAll('[data-cerrar-filtros]').forEach(b => b.addEventListener('click', () => cerrarDrawer('drawer-filtros', 'filtros-overlay')));
  const btnColumnas = document.getElementById('btn-columnas');
  if (btnColumnas) btnColumnas.addEventListener('click', () => abrirDrawer('drawer-columnas', 'columnas-overlay'));
  document.getElementById('columnas-overlay').addEventListener('click', () => cerrarDrawer('drawer-columnas', 'columnas-overlay'));
  document.querySelectorAll('[data-cerrar-columnas]').forEach(b => b.addEventListener('click', () => cerrarDrawer('drawer-columnas', 'columnas-overlay')));

  // ---------- Drawer filtros: guardar filtro usa la query aplicada ----------
  // (el hidden #filtro-qs-guardar ya viene con la query actual del panel)

  // ---------- Drawer columnas: mover y enviar ----------
  const colsLista = document.getElementById('cols-lista');
  if (colsLista) {
    // Reordenar arrastrando y soltando.
    let arrastrada = null;
    const filasCols = () => Array.from(colsLista.querySelectorAll('.col-row'));
    const marcarDestino = (y) => {
      colsLista.querySelectorAll('.col-row').forEach(r => r.classList.remove('border-acento', 'bg-acento/10'));
      const dest = filasCols().find(r => r !== arrastrada && y < r.getBoundingClientRect().top + r.offsetHeight / 2);
      if (dest) dest.classList.add('border-acento', 'bg-acento/10');
      else if (filasCols().length) filasCols()[filasCols().length - 1].classList.add('border-acento', 'bg-acento/10');
    };
    colsLista.addEventListener('dragstart', (e) => {
      const row = e.target.closest('.col-row');
      if (!row) return;
      arrastrada = row;
      row.classList.add('opacity-50');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', row.dataset.clave || '');
    });
    colsLista.addEventListener('dragover', (e) => {
      if (!arrastrada) return;
      e.preventDefault();
      marcarDestino(e.clientY);
    });
    colsLista.addEventListener('dragleave', (e) => {
      const row = e.target.closest('.col-row');
      if (row) row.classList.remove('border-acento', 'bg-acento/10');
    });
    colsLista.addEventListener('drop', (e) => {
      if (!arrastrada) return;
      e.preventDefault();
      const dest = filasCols().find(r => r !== arrastrada && e.clientY < r.getBoundingClientRect().top + r.offsetHeight / 2);
      if (dest) colsLista.insertBefore(arrastrada, dest);
      else if (colsLista.lastElementChild !== arrastrada) colsLista.appendChild(arrastrada);
    });
    colsLista.addEventListener('dragend', () => {
      if (arrastrada) arrastrada.classList.remove('opacity-50');
      arrastrada = null;
      colsLista.querySelectorAll('.col-row').forEach(r => r.classList.remove('border-acento', 'bg-acento/10'));
    });
    const formCols = document.getElementById('form-columnas');
    formCols.addEventListener('submit', (e) => {
      // Armar inputs ocultos según el orden actual del DOM (solo columnas marcadas).
      formCols.querySelectorAll('input[type="hidden"][data-dinamico]').forEach(el => el.remove());
      colsLista.querySelectorAll('.col-row').forEach(row => {
        const chk = row.querySelector('[data-col-check]');
        if (!chk || !chk.checked) return;
        const h1 = document.createElement('input');
        h1.type = 'hidden'; h1.name = 'columnas[]'; h1.value = chk.value; h1.dataset.dinamico = '1';
        formCols.appendChild(h1);
      });
    });
    const btnReset = document.getElementById('cols-restablecer');
    if (btnReset) btnReset.addEventListener('click', () => {
      const def = <?= json_encode(panel_columnas_por_defecto()) ?>;
      colsLista.querySelectorAll('.col-row').forEach(row => {
        const chk = row.querySelector('[data-col-check]');
        if (chk) chk.checked = def.includes(chk.value);
      });
    });
  }

  // ---------- Tabla: ordenar, fijar y buscar por columna ----------
  const tabla = document.getElementById('tabla-panel');
  if (tabla) {
    const tbody = tabla.querySelector('tbody');
    const ths = Array.from(tabla.querySelectorAll('thead tr:first-child th[data-col]'));
    const filasOriginales = Array.from(tbody.querySelectorAll('tr[data-id]'));
    let sortEstado = { key: null, asc: true };
    const pintarIconosOrden = () => {
      ths.forEach(th => {
        const icono = th.querySelector('[data-sort-icon]');
        const activo = th.dataset.col === sortEstado.key;
        if (icono) {
          icono.textContent = !activo ? '▲▼' : (sortEstado.asc ? '▲' : '▼');
          icono.classList.toggle('text-acento', activo);
          icono.classList.toggle('text-white/25', !activo);
        }
        th.setAttribute('aria-sort', activo ? (sortEstado.asc ? 'ascending' : 'descending') : 'none');
      });
    };
    // Ordena según el tipo de campo; los vacíos quedan siempre al final.
    const ordenar = (key, asc, tipo) => {
      const valor = (fila) => {
        const td = fila.querySelector('td[data-col="' + key + '"]');
        if (!td) return '';
        const v = (td.dataset.orden !== undefined ? td.dataset.orden : td.textContent).trim();
        return v === '—' ? '' : v;
      };
      const filas = Array.from(tbody.querySelectorAll('tr[data-id]'));
      filas.sort((a, b) => {
        const va = valor(a);
        const vb = valor(b);
        if (va === '' || vb === '') return (va === '' ? 1 : 0) - (vb === '' ? 1 : 0);
        let cmp;
        if (tipo === 'fecha') {
          cmp = va < vb ? -1 : (va > vb ? 1 : 0); // aaaa-mm-dd
        } else if (tipo === 'numero') {
          cmp = Number(va.replace(',', '.')) - Number(vb.replace(',', '.'));
        } else {
          cmp = va.localeCompare(vb, 'es', { numeric: true, sensitivity: 'base' });
        }
        return asc ? cmp : -cmp;
      });
      filas.forEach(f => tbody.appendChild(f));
    };
    ths.forEach(th => {
      const btn = th.querySelector('[data-sort-col]');
      if (!btn) return;
      btn.addEventListener('click', () => {
        const key = th.dataset.col;
        if (sortEstado.key !== key) {
          sortEstado = { key: key, asc: true };
        } else if (sortEstado.asc) {
          sortEstado.asc = false;
        } else {
          sortEstado = { key: null, asc: true };
        }
        pintarIconosOrden();
        if (sortEstado.key === null) {
          filasOriginales.forEach(f => tbody.appendChild(f));
        } else {
          ordenar(key, sortEstado.asc, th.dataset.tipo);
        }
      });
    });

    // Fijar / desfijar a izquierda o derecha (POST normal y recarga).
    const enviarPin = (clave, lado) => {
      const form = document.createElement('form');
      form.method = 'post';
      form.action = '/panel.php';
      const params = new URLSearchParams(window.location.search);
      params.delete('abrir');
      params.delete('nuevo');
      const campos = { csrf: csrf, accion: 'fijar_columna', clave: clave, lado: lado, volver_qs: params.toString() };
      Object.entries(campos).forEach(([name, value]) => {
        const inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = name; inp.value = value;
        form.appendChild(inp);
      });
      document.body.appendChild(form);
      form.submit();
    };
    // Menú contextual de fijado (⋮).
    const pinMenu = document.getElementById('pin-menu');
    let pinClave = null;
    let pinBtn = null;
    const cerrarPinMenu = () => {
      if (!pinMenu || pinMenu.classList.contains('hidden')) return;
      pinMenu.classList.add('hidden');
      if (pinBtn) {
        pinBtn.setAttribute('aria-expanded', 'false');
        if (pinBtn.dataset.fijada !== '1') pinBtn.style.opacity = '';
      }
      pinBtn = null;
      pinClave = null;
    };
    const abrirPinMenu = (btn, clave) => {
      if (!pinMenu) return;
      cerrarPinMenu();
      pinClave = clave;
      pinBtn = btn;
      btn.setAttribute('aria-expanded', 'true');
      btn.style.opacity = '1';
      pinMenu.classList.remove('hidden');
      const r = btn.getBoundingClientRect();
      const ancho = pinMenu.offsetWidth;
      const alto = pinMenu.offsetHeight;
      let left = Math.min(Math.max(8, r.right - ancho), window.innerWidth - ancho - 8);
      let top = r.bottom + 6;
      if (top + alto > window.innerHeight - 8) top = Math.max(8, r.top - alto - 6);
      pinMenu.style.left = left + 'px';
      pinMenu.style.top = top + 'px';
      const primero = pinMenu.querySelector('button');
      if (primero) primero.focus();
    };
    ths.forEach(th => {
      const btn = th.querySelector('[data-pin-menu]');
      if (!btn) return;
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        if (pinClave === th.dataset.col && pinMenu && !pinMenu.classList.contains('hidden')) cerrarPinMenu();
        else abrirPinMenu(btn, th.dataset.col);
      });
    });
    if (pinMenu) {
      pinMenu.querySelectorAll('[data-pin-op]').forEach(op => {
        op.addEventListener('click', () => {
          const clave = pinClave;
          cerrarPinMenu();
          if (clave) enviarPin(clave, op.dataset.pinOp);
        });
      });
      pinMenu.addEventListener('keydown', (e) => {
        const items = Array.from(pinMenu.querySelectorAll('[role="menuitem"]'));
        const i = items.indexOf(document.activeElement);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          const next = e.key === 'ArrowDown' ? (i + 1) % items.length : (i - 1 + items.length) % items.length;
          items[next].focus();
        } else if (e.key === 'Home') {
          e.preventDefault(); items[0].focus();
        } else if (e.key === 'End') {
          e.preventDefault(); items[items.length - 1].focus();
        }
      });
      document.addEventListener('click', (e) => {
        if (!pinMenu.classList.contains('hidden') && !pinMenu.contains(e.target)) cerrarPinMenu();
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') cerrarPinMenu();
      });
      window.addEventListener('resize', cerrarPinMenu);
      window.addEventListener('scroll', cerrarPinMenu, true);
    }

    // Posicionar columnas fijadas (sticky) con el desplazamiento correcto.
    const aplicarFijas = () => {
      let izq = [];
      let der = [];
      try { izq = JSON.parse(tabla.dataset.pinIzq || '[]'); } catch (e) {}
      try { der = JSON.parse(tabla.dataset.pinDer || '[]'); } catch (e) {}
      const primerTh = (cl) => tabla.querySelector('thead tr:first-child th[data-col="' + cl + '"]');
      const thAccion = tabla.querySelector('thead tr:first-child th[data-accion]');
      const anchoAccion = thAccion ? thAccion.getBoundingClientRect().width : 0;
      tabla.querySelectorAll('thead th[data-col], tbody td[data-col]').forEach(c => {
        c.style.left = '';
        c.style.right = '';
      });
      let offsetIzq = 0;
      izq.forEach(cl => {
        const th = primerTh(cl);
        if (!th) return;
        const ancho = th.getBoundingClientRect().width;
        tabla.querySelectorAll('thead th[data-col="' + cl + '"], tbody td[data-col="' + cl + '"]').forEach(c => {
          c.style.left = offsetIzq + 'px';
        });
        offsetIzq += ancho;
      });
      let offsetDer = anchoAccion;
      [...der].reverse().forEach(cl => {
        const th = primerTh(cl);
        if (!th) return;
        const ancho = th.getBoundingClientRect().width;
        tabla.querySelectorAll('thead th[data-col="' + cl + '"], tbody td[data-col="' + cl + '"]').forEach(c => {
          c.style.right = offsetDer + 'px';
        });
        offsetDer += ancho;
      });
    };
    aplicarFijas();
    window.addEventListener('resize', aplicarFijas);
    window.addEventListener('load', aplicarFijas);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(aplicarFijas);

    const aplicarBusquedaColumnas = () => {
      const busquedas = {};
      tabla.querySelectorAll('[data-buscar-col]').forEach(inp => {
        const v = inp.value.trim().toLowerCase();
        if (v !== '') busquedas[inp.dataset.buscarCol] = v;
      });
      let visibles = 0;
      tbody.querySelectorAll('tr[data-id]').forEach(tr => {
        let ok = true;
        for (const [col, q] of Object.entries(busquedas)) {
          const td = tr.querySelector('td[data-col="' + col + '"]');
          if (!td || !td.textContent.toLowerCase().includes(q)) { ok = false; break; }
        }
        tr.classList.toggle('hidden', !ok);
        if (ok) visibles++;
      });
      const aviso = document.getElementById('tabla-vacia');
      if (aviso) aviso.classList.toggle('hidden', visibles > 0 || tbody.querySelectorAll('tr[data-id]').length === 0);
    };
    tabla.querySelectorAll('[data-buscar-col]').forEach(inp => inp.addEventListener('input', aplicarBusquedaColumnas));
  }

  // ---------- Tarjeta (modal) ----------
  // Bloquea el scroll del fondo sin perder las clases base del body del panel.
  const bloquearScrollFondo = (bloquear) => {
    if (bloquear) {
      if (document.body.dataset.modalScrollLock !== '1') {
        document.body.dataset.modalScrollLock = '1';
        document.body.dataset.modalOverflowClass = document.body.classList.contains('overflow-hidden') ? '1' : '0';
      }
      document.body.classList.add('overflow-hidden');
      document.body.style.overflow = 'hidden';
    } else {
      const teniaClase = document.body.dataset.modalOverflowClass === '1';
      if (teniaClase) document.body.classList.add('overflow-hidden');
      else document.body.classList.remove('overflow-hidden');
      document.body.style.overflow = '';
      delete document.body.dataset.modalScrollLock;
      delete document.body.dataset.modalOverflowClass;
    }
  };
  const abrirModalDesdeUrl = async (url) => {
    const resp = await fetch(url, { headers: { 'X-Requested-With': 'fetch' } });
    if (!resp.ok) throw new Error('HTTP ' + resp.status);
    modalBody.innerHTML = await resp.text();
    window.guardiaTarjeta.iniciar(modalBody);
    modal.classList.remove('hidden');
    bloquearScrollFondo(true);
    const sc = modal.querySelector('.modal-cuerpo');
    if (sc) sc.scrollTop = 0;
  };
  window.abrirTarjeta = async function (id, actualizarUrl = true) {
    try {
      const actuales = new URLSearchParams(window.location.search);
      actuales.delete('abrir');
      actuales.delete('nuevo');
      const url = '/registro.php?id=' + encodeURIComponent(id) + '&modal=1&volver=' + encodeURIComponent(actuales.toString());
      await abrirModalDesdeUrl(url);
      if (actualizarUrl) {
        const p = new URLSearchParams(window.location.search);
        p.delete('nuevo');
        p.set('abrir', id);
        history.replaceState(null, '', panelBase + '?' + p.toString());
      }
    } catch (err) {
      alert('No se pudo abrir la tarjeta. ' + err.message);
    }
  };
  window.abrirTarjetaNuevo = async function (actualizarUrl = true) {
    try {
      const actuales = new URLSearchParams(window.location.search);
      actuales.delete('abrir');
      actuales.delete('nuevo');
      const url = '/registro.php?nuevo=1&modal=1&volver=' + encodeURIComponent(actuales.toString());
      await abrirModalDesdeUrl(url);
      if (actualizarUrl) {
        const p = new URLSearchParams(window.location.search);
        p.delete('abrir');
        p.set('nuevo', '1');
        history.replaceState(null, '', panelBase + '?' + p.toString());
      }
    } catch (err) {
      alert('No se pudo abrir el nuevo registro. ' + err.message);
    }
  };
  window.cerrarTarjeta = function () {
    if (!window.guardiaTarjeta.confirmarSalida()) return;
    modal.classList.add('hidden');
    modalBody.innerHTML = '';
    bloquearScrollFondo(false);
    const p = new URLSearchParams(window.location.search);
    const teniaAbierto = p.has('abrir') || p.has('nuevo');
    p.delete('abrir');
    p.delete('nuevo');
    if (teniaAbierto) {
      const qs = p.toString();
      // Refrescar para ver cambios guardados en la tabla.
      window.location.href = panelBase + (qs ? '?' + qs : '');
    }
  };
  window.mostrarTab = function (tab) {
    if (!modalBody) return;
    modalBody.querySelectorAll('[data-tab-panel]').forEach(el => {
      el.classList.toggle('hidden', el.dataset.tabPanel !== tab);
    });
    modalBody.querySelectorAll('[data-tab-btn]').forEach(b => {
      b.classList.toggle('activo', b.dataset.tabBtn === tab);
    });
  };
  window.eliminarRegistro = async function (id) {
    if (!confirm('¿Eliminar definitivamente este registro? Se borran su historial y sus comentarios.')) return;
    const p = new URLSearchParams(window.location.search);
    p.delete('abrir');
    const fd = new FormData();
    fd.append('registro_id', id);
    fd.append('csrf', csrf);
    fd.append('volver', p.toString());
    try {
      const resp = await fetch('/eliminar_registro.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } });
      const j = await resp.json();
      if (!j.ok) { alert(j.msg || 'No se pudo eliminar.'); return; }
      window.guardiaTarjeta.soltar();
      const qs = p.toString();
      window.location.href = panelBase + (qs ? '?' + qs : '');
    } catch (err) {
      alert('No se pudo eliminar. ' + err.message);
    }
  };

  const btnNuevo = document.getElementById('btn-nuevo-registro');
  if (btnNuevo) btnNuevo.addEventListener('click', () => window.abrirTarjetaNuevo());

  // El clic en el fondo negro no cierra la tarjeta: solo el botón Cerrar (X).
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !modal.classList.contains('hidden')) window.cerrarTarjeta();
  });

  // Delegación: cualquier [data-abrir] o click en fila de la tabla.
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-abrir]');
    if (btn) { e.preventDefault(); window.abrirTarjeta(btn.dataset.abrir); return; }
    const tr = e.target.closest('#tabla-panel tbody tr[data-id]');
    if (tr && !e.target.closest('button, a, input, select, textarea')) {
      window.abrirTarjeta(tr.dataset.id);
    }
  });

  // Auto-abrir si la URL trae ?abrir=ID (después de guardar o recargar)
  // o ?nuevo=1 (Nuevo registro / error al guardar un alta).
  const params = new URLSearchParams(window.location.search);
  const abrir = params.get('abrir');
  if (abrir && /^\d+$/.test(abrir)) {
    window.abrirTarjeta(abrir, false);
  } else if (params.get('nuevo') === '1') {
    window.abrirTarjetaNuevo(false);
  }
})();
</script>
<?php require __DIR__ . '/../views/footer.php'; ?>
