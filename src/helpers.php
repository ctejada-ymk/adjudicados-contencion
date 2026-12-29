<?php
// Helpers generales de formato, CSRF, flash y redirecciones.

function e($texto): string
{
    return htmlspecialchars((string)$texto, ENT_QUOTES, 'UTF-8');
}

function fmt_date(?string $d): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    if ($t === false) return $d;
    return date('d/m/Y', $t);
}

function fmt_date_corta(?string $d): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    if ($t === false) return $d;
    return date('d/m/Y', $t);
}

function fmt_datetime(?string $d): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    if ($t === false) return $d;
    return date('d/m/Y H:i', $t);
}

/**
 * "el 29/12/26 a hs 10:30 Hs." (formato usado en el historial de eventos).
 */
function evento_fecha_larga(?string $d): string
{
    if (!$d) return '';
    $t = strtotime($d);
    if ($t === false) return '';
    return 'el ' . date('d/m/y', $t) . ' a hs ' . date('H:i', $t) . ' Hs.';
}

// ---------------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------------

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valido(): bool
{
    $enviado = (string)($_POST['csrf'] ?? '');
    $sesion = (string)($_SESSION['csrf'] ?? '');
    return $sesion !== '' && $enviado !== '' && hash_equals($sesion, $enviado);
}

// ---------------------------------------------------------------------------
// Mensajes flash (sobreviven a una redirección)
// ---------------------------------------------------------------------------

function flash_set(string $mensaje, string $tipo = 'ok'): void
{
    $_SESSION['flash'] = ['msg' => $mensaje, 'tipo' => $tipo === 'error' ? 'error' : 'ok'];
}

function flash_get(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) return null;
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------------------
// Fechas / saneamiento
// ---------------------------------------------------------------------------

/**
 * Devuelve 'Y-m-d' si el texto es una fecha ISO válida; si no, null.
 */
function normalizar_fecha(string $v): ?string
{
    $v = trim($v);
    if ($v === '' || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return null;
    if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
    return $v;
}

function fecha_iso_valida(string $v): bool
{
    return normalizar_fecha($v) !== null;
}

/**
 * Sanea la query string que el panel envía como "volver" (para reabrir la
 * tarjeta después de guardar). Devuelve la query sin 'abrir' ni 'filtro'.
 */
function panel_query_sanitizar(string $qs): string
{
    $qs = ltrim(trim($qs), '?&');
    if ($qs === '' || strlen($qs) > 3000) return '';
    parse_str($qs, $arr);
    if (!is_array($arr)) return '';
    $limpio = [];
    foreach ($arr as $k => $v) {
        if (!is_string($v) && !is_int($v) && !is_float($v)) continue;
        $k = (string)$k;
        if ($k === 'abrir' || $k === 'filtro') continue;
        if (!preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $k)) continue;
        $limpio[$k] = (string)$v;
    }
    return http_build_query($limpio);
}

/**
 * URL del panel conservando filtros/vista y, opcionalmente, abriendo una tarjeta.
 */
function panel_url_volver(string $volver = '', ?int $abrir = null): string
{
    $qs = panel_query_sanitizar($volver);
    parse_str($qs, $arr);
    if (!is_array($arr)) $arr = [];
    if ($abrir !== null && $abrir > 0) $arr['abrir'] = $abrir;
    $out = http_build_query($arr);
    return '/panel.php' . ($out !== '' ? '?' . $out : '');
}
