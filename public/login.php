<?php
require __DIR__ . '/../src/conexao.php';
iniciarSessao();

if (!empty($_SESSION['usuario'])) {
    header('Location: index.php');
    exit;
}

$erro = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $email = trim(texto($_POST['email'] ?? ''));
    $senha = texto($_POST['senha'] ?? '');

    $espera = loginBloqueadoSegundos($email);
    if ($espera > 0) {
        http_response_code(429);
        header('Retry-After: ' . $espera);
        $erro = 'Muitas tentativas de login. Aguarde ' . (int) ceil($espera / 60)
            . ' minuto(s) e tente de novo.';
    } elseif (credencialDemoBloqueada($email, $senha)) {
        $erro = 'Esta é a credencial de demonstração e ela só funciona '
            . 'em localhost. Troque a senha no banco para publicar.';
    } else {
        $stmt = conectar()->prepare('SELECT * FROM usuarios WHERE email = ?');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        $hash = $usuario ? $usuario['senha'] : HASH_DUMMY_LOGIN;
        $senhaConfere = password_verify($senha, $hash);
        if ($usuario && $senhaConfere) {
            registrarSucessoLogin($email);
            session_regenerate_id(true);
            $_SESSION['usuario'] = $usuario['nome'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            header('Location: index.php');
            exit;
        }
        registrarFalhaLogin($email);
        $erro = 'E-mail ou senha incorretos.';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Entrar — Ordens de serviço</title>
<link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<main class="conteudo login-caixa">
    <h1>Ordens de serviço</h1>
    <?php if ($erro): ?><div class="erros"><?= e($erro) ?></div><?php endif; ?>
    <form class="formulario" method="post">
        <?= campoCsrf() ?>
        <div class="campo">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" required autofocus>
        </div>
        <div class="campo" style="margin-top:14px">
            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" required>
        </div>
        <div class="acoes">
            <button class="botao" type="submit">Entrar</button>
        </div>
    </form>
</main>
</body>
</html>
