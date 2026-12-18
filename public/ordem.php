<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Ordens.php';
iniciarSessao();
exigirLogin();

$ordens = new Ordens(conectar());
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$ordem = $id ? $ordens->ordem($id) : null;
if (!$ordem) {
    http_response_code(404);
    exit('Ordem não encontrada.');
}

$erro = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $novo = texto($_POST['status'] ?? '');
    $motivo = trim(texto($_POST['motivo'] ?? ''));
    if (mb_strlen($motivo) > 255) {
        $erro = 'Motivo longo demais. Resuma em até 255 caracteres.';
    } elseif (!isset(Ordens::STATUS[$novo])) {
        $erro = 'Ação inválida.';
    } else {
        $erro = $ordens->mudarStatus($id, $novo, $motivo ?: null,
            $_SESSION['usuario'] ?? null);
        if ($erro === null) {
            recado('Ordem #' . $id . ': ' . Ordens::STATUS[$novo] . '.');
            header('Location: ordem.php?id=' . $id);
            exit;
        }
    }
    $ordem = $ordens->ordem($id);
}

$historico = $ordens->historico($id);
$garantiaAte = Ordens::garantiaAte($ordem);
$atrasada = $ordem['previsao'] && $ordem['previsao'] < date('Y-m-d')
    && !in_array($ordem['status'], ['entregue', 'cancelada'], true);

// Próximo passo do fluxo, com o texto do botão do jeito que se fala na loja.
$proximo = [
    'recebida' => ['em_analise', 'Começar análise'],
    'em_analise' => ['aguardando_aprovacao', 'Passar orçamento p/ aprovação'],
    'aguardando_aprovacao' => ['em_reparo', 'Cliente aprovou — começar reparo'],
    'em_reparo' => ['pronta', 'Reparo pronto'],
    'pronta' => ['entregue', 'Entregar ao cliente'],
][$ordem['status']] ?? null;

$titulo = 'Ordem #' . $id;
require __DIR__ . '/_topo.php';
?>
<h1>Ordem #<?= (int) $id ?>
    <span class="selo <?= e($ordem['status']) ?>"><?= e(Ordens::STATUS[$ordem['status']]) ?></span>
    <?php if ($atrasada): ?><span class="selo atrasada">atrasada</span><?php endif; ?>
</h1>

<?php if ($erro): ?><div class="erros"><?= e($erro) ?></div><?php endif; ?>

<div class="detalhe">
    <dl>
        <dt>Cliente</dt><dd><?= e($ordem['cliente']) ?><?= $ordem['telefone'] ? ' — ' . e($ordem['telefone']) : '' ?></dd>
        <dt>Equipamento</dt><dd><?= e($ordem['equipamento']) ?></dd>
        <dt>Defeito relatado</dt><dd><?= e($ordem['defeito']) ?></dd>
        <?php if ($ordem['diagnostico']): ?>
        <dt>Diagnóstico</dt><dd><?= e($ordem['diagnostico']) ?></dd>
        <?php endif; ?>
        <dt>Orçamento</dt><dd><?= $ordem['orcamento'] !== null ? e(reais((float) $ordem['orcamento'])) : 'ainda não passado' ?></dd>
        <?php if ($ordem['valor_final'] !== null): ?>
        <dt>Valor final</dt><dd><?= e(reais((float) $ordem['valor_final'])) ?></dd>
        <?php endif; ?>
        <dt>Previsão</dt><dd class="<?= $atrasada ? 'atrasada' : '' ?>"><?= e(dataBR($ordem['previsao'])) ?></dd>
        <dt>Recebido em</dt><dd><?= e(horaBR($ordem['criado_em'])) ?></dd>
        <?php if ($ordem['entregue_em']): ?>
        <dt>Entregue em</dt><dd><?= e(horaBR($ordem['entregue_em'])) ?>
            — garantia até <?= e(dataBR($garantiaAte)) ?>
            (<?= $garantiaAte >= date('Y-m-d') ? 'ainda na garantia' : 'garantia vencida' ?>)</dd>
        <?php endif; ?>
        <?php if ($ordem['observacao']): ?>
        <dt>Observação</dt><dd><?= e($ordem['observacao']) ?></dd>
        <?php endif; ?>
        <?php if ($ordem['motivo_cancelamento']): ?>
        <dt>Motivo do cancelamento</dt><dd><?= e($ordem['motivo_cancelamento']) ?></dd>
        <?php endif; ?>
    </dl>
</div>

<?php if (!in_array($ordem['status'], ['entregue', 'cancelada'], true)): ?>
<div class="acoes">
    <a class="botao secundario" href="ordem_form.php?id=<?= (int) $id ?>">
        <?= $ordem['status'] === 'pronta' ? 'Ajustar valor final' : 'Editar / diagnóstico / orçamento' ?>
    </a>
</div>
<?php endif; ?>

<?php if ($proximo): ?>
<form class="formulario" method="post" style="margin-top:16px">
    <?= campoCsrf() ?>
    <input type="hidden" name="status" value="<?= e($proximo[0]) ?>">
    <?php if ($proximo[0] === 'aguardando_aprovacao' && $ordem['orcamento'] === null): ?>
    <p style="margin:0">Antes de pedir a aprovação, informe o valor do orçamento
    em <a href="ordem_form.php?id=<?= (int) $id ?>">Editar / diagnóstico / orçamento</a>.</p>
    <?php endif; ?>
    <div class="acoes">
        <button class="botao" type="submit"><?= e($proximo[1]) ?></button>
    </div>
</form>
<?php endif; ?>

<?php if (!in_array($ordem['status'], ['entregue', 'cancelada'], true)): ?>
<form class="formulario" method="post" style="margin-top:16px">
    <?= campoCsrf() ?>
    <input type="hidden" name="status" value="cancelada">
    <div class="campo">
        <label for="motivo">Cancelar ordem — motivo</label>
        <input id="motivo" name="motivo" maxlength="255"
               placeholder="Ex.: cliente não aprovou o orçamento, sem conserto">
    </div>
    <div class="acoes">
        <button class="botao perigo" type="submit">Cancelar ordem</button>
    </div>
</form>
<?php endif; ?>

<h2>Histórico</h2>
<ul class="historico">
    <?php foreach ($historico as $h): ?>
    <li>
        <strong><?= e(Ordens::STATUS[$h['status_novo']] ?? $h['status_novo']) ?></strong>
        <?= $h['detalhe'] ? '— ' . e($h['detalhe']) : '' ?>
        <div class="quando"><?= e(horaBR($h['criado_em'])) ?><?=
            !empty($h['usuario']) ? ' — por ' . e($h['usuario']) : '' ?></div>
    </li>
    <?php endforeach; ?>
</ul>
</main>
</body>
</html>
