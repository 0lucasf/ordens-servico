<?php $recado = pegarRecado(); ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo ?? 'Ordens de serviço') ?> — Assistência</title>
<link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="topo">
    <a class="marca" href="index.php">Ordens de serviço</a>
    <nav>
        <a href="index.php">Painel</a>
        <a href="ordens.php">Ordens</a>
        <a href="ordem_form.php">Nova ordem</a>
    </nav>
    <form method="post" action="sair.php" style="margin:0">
        <?= campoCsrf() ?>
        <button class="sair" type="submit">Sair (<?= e($_SESSION['usuario'] ?? '') ?>)</button>
    </form>
</header>
<main class="conteudo">
<?php if ($recado): ?><div class="recado"><?= e($recado) ?></div><?php endif; ?>
