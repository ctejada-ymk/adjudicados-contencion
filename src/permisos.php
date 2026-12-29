<?php
// Roles, permisos de edición por grupo de campos y visibilidad de registros.

const ROLES_SISTEMA = [
    'administrador',
    'editor_adjudicacion',
    'editor_contencion',
    'editor_global',
    'espectador',
];

const ROLES_LABEL = [
    'administrador'       => 'Administrador',
    'editor_adjudicacion' => 'Editor de Adjudicación',
    'editor_contencion'   => 'Editor de Contención',
    'editor_global'       => 'Editor Global',
    'espectador'          => 'Espectador',
];

const ROLES_DESCRIPCION = [
    'administrador'       => 'Acceso total: edita los registros de FADUA S.A., administra usuarios, campos, correo y exportaciones.',
    'editor_adjudicacion' => 'Puede editar únicamente los campos de la pestaña Adjudicación. Ve Contención en solo lectura.',
    'editor_contencion'   => 'Puede editar únicamente los campos de la pestaña Contención. Ve Adjudicación en solo lectura.',
    'editor_global'       => 'Puede editar todos los campos de Adjudicación y de Contención.',
    'espectador'          => 'Solo lectura de todos los registros. Puede agregar comentarios.',
];

const GRUPOS_CAMPOS = [
    'adjudicacion' => 'Adjudicación',
    'contencion'   => 'Contención',
];

function rol_label(?string $rol): string
{
    return ROLES_LABEL[$rol ?? ''] ?? ($rol ?? 'Sin rol');
}

function es_admin(?array $user): bool
{
    return ($user['rol'] ?? '') === 'administrador';
}

/**
 * true si el usuario puede editar los campos de un grupo ('adjudicacion' | 'contencion').
 */
function puede_editar_grupo(?array $user, string $grupo): bool
{
    if (!$user) return false;
    $rol = (string)($user['rol'] ?? '');
    if ($rol === 'administrador' || $rol === 'editor_global') {
        return array_key_exists($grupo, GRUPOS_CAMPOS);
    }
    if ($rol === 'editor_adjudicacion') return $grupo === 'adjudicacion';
    if ($rol === 'editor_contencion')   return $grupo === 'contencion';
    return false;
}

/**
 * Devuelve los grupos que el usuario puede editar: ['adjudicacion' => true, 'contencion' => false, ...].
 */
function grupos_editables(?array $user): array
{
    $out = [];
    foreach (array_keys(GRUPOS_CAMPOS) as $g) {
        $out[$g] = puede_editar_grupo($user, $g);
    }
    return $out;
}

function puede_editar_algo(?array $user): bool
{
    return in_array(true, grupos_editables($user), true);
}

/**
 * Permiso de edición para un campo concreto del catálogo (usa su grupo).
 */
function puede_editar_campo(?array $user, array $campo): bool
{
    return puede_editar_grupo($user, (string)($campo['grupo'] ?? ''));
}

/**
 * Condición SQL de visibilidad de registros. Todos los usuarios autenticados
 * ven todos los registros; sin sesión no ve ninguno.
 * Devuelve [whereSql, params].
 */
function registros_visibilidad(PDO $pdo, ?array $user): array
{
    if (!$user) return ['1=0', []];
    return ['1=1', []];
}

function puede_comentar(?array $user): bool
{
    return $user !== null;
}
