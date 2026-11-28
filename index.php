<?php
require_once __DIR__ . '/auth/access.php';

$usuarioAtual = appCurrentUser();
if ($usuarioAtual !== null) {
    $destino = appFirstAllowedUrl($usuarioAtual);
    if ($destino !== null) {
        header('Location: ' . appTabUrl($destino));
        exit;
    }
}

header('Location: ' . appTabLoginUrl());
exit;
