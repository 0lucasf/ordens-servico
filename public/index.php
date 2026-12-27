<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Ordens.php';
iniciarSessao();
exigirLogin();

$ordens = new Ordens(conectar());
$resumo = $ordens->resumo();
$prontas = $ordens->ordens('pronta', '');
$atrasadas = $ordens->ordens(null, '', true);
$paradas = $ordens->ordens(null, '', false, true);

$titulo = 'Painel';
require __DIR__ . '/_topo.php';
?>
<h1>Assistência — painel</h1>

<div class="cartoes">
    <?php foreach (Ordens::STATUS as $status => $rotulo): ?>
    <a class="cartao <?= e($status) ?>" href="ordens.php?status=<?= e($status) ?>">
        <span class="numero"><?= $resumo[$status] ?></span>
        <span class="rotulo"><?= e($rotulo) ?></span>
    </a>
    <?php endforeach; ?>
</div>

<?php if ($atrasadas): ?>
<h2>⚠️ Atrasadas — previsão já passou (<?= count($atrasadas) ?>)</h2>
<table>
    <tr><th>#</th><th>Cliente</th><th>Equipamento</th><th>Status</th><th>Previsão</th><th></th></tr>
    <?php foreach ($atrasadas as $o): ?>
    <tr>
        <td><?= (int) $o['id'] ?></td>
        <td><strong><?= e($o['cliente']) ?></strong><br><small><?= e($o['telefone'] ?? '') ?></small></td>
        <td><?= e($o['equipamento']) ?></td>
        <td><span class="selo <?= e($o['status']) ?>"><?= e(Ordens::STATUS[$o['status']]) ?></span></td>
        <td class="atrasada"><?= e(dataBR($o['previsao'])) ?></td>
        <td><a class="botao pequeno" href="ordem.php?id=<?= (int) $o['id'] ?>">Abrir</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

<?php if ($paradas): ?>
<h2>⏸️ Paradas além do prazo da etapa (<?= count($paradas) ?>)</h2>
<table>
    <tr><th>#</th><th>Cliente</th><th>Equipamento</th><th>Status</th><th>Parada há</th><th></th></tr>
    <?php foreach ($paradas as $o): ?>
    <tr>
        <td><?= (int) $o['id'] ?></td>
        <td><strong><?= e($o['cliente']) ?></strong><br><small><?= e($o['telefone'] ?? '') ?></small></td>
        <td><?= e($o['equipamento']) ?></td>
        <td><span class="selo <?= e($o['status']) ?>"><?= e(Ordens::STATUS[$o['status']]) ?></span></td>
        <td class="atrasada"><?= (int) $o['dias_parada'] ?> dias (prazo: <?= Ordens::prazoParada($o['status']) ?>)</td>
        <td><a class="botao pequeno" href="ordem.php?id=<?= (int) $o['id'] ?>">Abrir</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

<h2>Prontas aguardando retirada (<?= count($prontas) ?>)</h2>
<?php if (!$prontas): ?>
    <div class="vazio">Nenhum equipamento pronto esperando o cliente.</div>
<?php else: ?>
<table>
    <tr><th>#</th><th>Cliente</th><th>Equipamento</th><th>Valor final</th><th></th></tr>
    <?php foreach ($prontas as $o): ?>
    <tr>
        <td><?= (int) $o['id'] ?></td>
        <td><strong><?= e($o['cliente']) ?></strong><br><small><?= e($o['telefone'] ?? '') ?></small></td>
        <td><?= e($o['equipamento']) ?></td>
        <td><?= $o['valor_final'] !== null ? e(reais((float) $o['valor_final'])) : '-' ?></td>
        <td><a class="botao pequeno" href="ordem.php?id=<?= (int) $o['id'] ?>">Abrir</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

<div class="acoes">
    <a class="botao" href="ordem_form.php">+ Nova ordem de serviço</a>
</div>
</main>
</body>
</html>
