<?php
// Preferencias por usuario (filtros guardados, columnas visibles/fijas).

function get_pref(PDO $pdo, int $user_id, string $clave): ?string
{
    $stmt = $pdo->prepare("SELECT valor FROM preferencias_usuario WHERE usuario_id = ? AND clave = ?");
    $stmt->execute([$user_id, $clave]);
    $v = $stmt->fetchColumn();
    return $v === false ? null : (string)$v;
}

function set_pref(PDO $pdo, int $user_id, string $clave, string $valor): void
{
    $stmt = $pdo->prepare("INSERT INTO preferencias_usuario (usuario_id, clave, valor) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE valor = ?, actualizado_en = NOW()");
    $stmt->execute([$user_id, $clave, $valor, $valor]);
}
