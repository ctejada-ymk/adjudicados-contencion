<?php
require_once __DIR__ . '/../src/bootstrap.php';

if (is_logged_in()) {
    header('Location: /panel.php');
} else {
    header('Location: /ingresar.php');
}
exit;
