<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Ordens.php';
iniciarSessao();
exigirLogin();

$ordens = new Ordens(conectar());
$status = texto($_GET['status'] ?? '');
$busca = trim(texto($_GET['busca'] ?? ''));
$soAtrasadas = texto($_GET['atrasadas'] ?? '') === '1';
$soParadas = texto($_GET['paradas'] ?? '') === '1';

$lista = $ordens->ordens($status ?: null, $busca, $soAtrasadas, $soParadas);
$hoje = date('Y-m-d');

$titulo = 'Ordens';
require __DIR__ . '/_topo.php';
?>
<h1>Ordens de serviço</h1>

<form class="filtros" method="get">
    <div class="campo">
        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">Todos</option>
            <?php foreach (Ordens::STATUS as $valor => $rotulo): ?>
            <option value="<?= e($valor) ?>" <?= $status === $valor ? 'selected' : '' ?>><?= e($rotulo) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo">
        <label for="busca">Buscar cliente, equipamento ou telefone</label>
        <input id="busca" name="busca" type="search" value="<?= e($busca) ?>">
    </div>
    <label class="campo-check">
        <input type="checkbox" name="atrasadas" value="1" <?= $soAtrasadas ? 'checked' : '' ?>>
        Só atrasadas
    </label>
    <label class="campo-check">
        <input type="checkbox" name="paradas" value="1" <?= $soParadas ? 'checked' : '' ?>>
        Só paradas (<?= Ordens::DIAS_PARADA_ALERTA ?>+ dias no mesmo status)
    </label>
    <button class="botao secundario" type="submit">Filtrar</button>
    <a class="botao" href="ordem_form.php">+ Nova ordem</a>
</form>

<?php if (!$lista): ?>
    <div class="vazio">Nenhuma ordem encontrada com esses filtros.</div>
<?php else: ?>
<table>
    <tr><th>#</th><th>Cliente</th><th>Equipamento</th><th>Status</th><th>Previsão</th><th>Parada há</th><th>Orçamento</th><th></th></tr>
    <?php foreach ($lista as $o): ?>
    <?php $atrasada = $o['previsao'] && $o['previsao'] < $hoje
        && !in_array($o['status'], ['entregue', 'cancelada'], true); ?>
    <tr>
        <td><?= (int) $o['id'] ?></td>
        <td><strong><?= e($o['cliente']) ?></strong><br><small><?= e($o['telefone'] ?? '') ?></small></td>
        <td><?= e($o['equipamento']) ?><br><small><?= e($o['defeito']) ?></small></td>
        <td><span class="selo <?= e($o['status']) ?>"><?= e(Ordens::STATUS[$o['status']]) ?></span></td>
        <td class="<?= $atrasada ? 'atrasada' : '' ?>"><?= e(dataBR($o['previsao'])) ?><?= $atrasada ? ' ⚠️' : '' ?></td>
        <td class="<?= Ordens::parada($o) ? 'atrasada' : '' ?>"><?= in_array($o['status'], ['entregue', 'cancelada'], true) ? '-' : (int) $o['dias_parada'] . ' dias' ?><?= Ordens::parada($o) ? ' ⏸️' : '' ?></td>
        <td><?= $o['orcamento'] !== null ? e(reais((float) $o['orcamento'])) : '-' ?></td>
        <td><a class="botao pequeno" href="ordem.php?id=<?= (int) $o['id'] ?>">Abrir</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</main>
</body>
</html>
