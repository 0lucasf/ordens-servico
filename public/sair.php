<?php
require __DIR__ . '/../src/conexao.php';
iniciarSessao();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $_SESSION = [];
    session_destroy();
}
header('Location: login.php');
