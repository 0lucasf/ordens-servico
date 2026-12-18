<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Ordens.php';
iniciarSessao();
exigirLogin();

$ordens = new Ordens(conectar());
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$ordem = $id ? $ordens->ordem($id) : null;

if ($id && !$ordem) {
    http_response_code(404);
    exit('Ordem não encontrada.');
}
if ($ordem && in_array($ordem['status'], ['entregue', 'cancelada'], true)) {
    recado('Ordem encerrada não pode ser editada.');
    header('Location: ordem.php?id=' . $id);
    exit;
}
$soValorFinal = $ordem && $ordem['status'] === 'pronta';

$valores = [
    'cliente' => $ordem['cliente'] ?? '',
    'telefone' => $ordem['telefone'] ?? '',
    'equipamento' => $ordem['equipamento'] ?? '',
    'defeito' => $ordem['defeito'] ?? '',
    'diagnostico' => $ordem['diagnostico'] ?? '',
    'orcamento' => $ordem ? valorCampo($ordem['orcamento'] !== null ? (float) $ordem['orcamento'] : null) : '',
    'valor_final' => $ordem ? valorCampo($ordem['valor_final'] !== null ? (float) $ordem['valor_final'] : null) : '',
    'previsao' => $ordem['previsao'] ?? date('Y-m-d', strtotime('+3 days')),
    'garantia_dias' => (string) ($ordem['garantia_dias'] ?? 90),
    'observacao' => $ordem['observacao'] ?? '',
];
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    if (!$id && !consumirTokenFormulario('nova_ordem')) {
        recado('Essa ordem já foi enviada (clique duplo?). Confira na lista antes de criar de novo.');
        header('Location: ordens.php');
        exit;
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = trim(texto($_POST[$campo] ?? ''));
    }

    if ($valores['cliente'] === '') {
        $erros[] = 'Informe o nome do cliente.';
    }
    if ($valores['equipamento'] === '') {
        $erros[] = 'Informe o equipamento (ex.: celular Samsung A14).';
    }
    if ($valores['defeito'] === '') {
        $erros[] = 'Descreva o defeito que o cliente relatou.';
    }
    if (mb_strlen($valores['cliente']) > 80 || mb_strlen($valores['telefone']) > 20
        || mb_strlen($valores['equipamento']) > 120 || mb_strlen($valores['defeito']) > 255
        || mb_strlen($valores['diagnostico']) > 255 || mb_strlen($valores['observacao']) > 255) {
        $erros[] = 'Algum campo ficou longo demais. Encurte e tente de novo.';
    }

    $orcamento = null;
    if ($valores['orcamento'] !== '') {
        $orcamento = lerValor($valores['orcamento']);
        if ($orcamento === null || $orcamento <= 0) {
            $erros[] = 'Orçamento inválido. Informe um valor maior que zero (ex.: 280,00) ou deixe vazio.';
        }
    }
    $valorFinal = null;
    if ($valores['valor_final'] !== '') {
        $valorFinal = lerValor($valores['valor_final']);
        if ($valorFinal === null || $valorFinal < 0) {
            $erros[] = 'Valor final inválido (ex.: 270,00).';
        }
    }
    $previsao = null;
    if ($valores['previsao'] !== '') {
        if (!dataValida($valores['previsao'])) {
            $erros[] = 'Data de previsão inválida.';
        } else {
            $previsao = $valores['previsao'];
        }
    }
    $garantia = filter_var($valores['garantia_dias'], FILTER_VALIDATE_INT);
    if ($garantia === false || $garantia < 0 || $garantia > 3650) {
        $erros[] = 'Garantia em dias inválida (0 a 3650).';
    }

    if (!$erros) {
        $dados = [
            'cliente' => $valores['cliente'],
            'telefone' => $valores['telefone'],
            'equipamento' => $valores['equipamento'],
            'defeito' => $valores['defeito'],
            'diagnostico' => $valores['diagnostico'],
            'orcamento' => $orcamento,
            'valor_final' => $valorFinal,
            'previsao' => $previsao,
            'garantia_dias' => $garantia,
            'observacao' => $valores['observacao'],
        ];
        if ($id) {
            $erro = $ordens->editar($id, $dados);
            if ($erro !== null) {
                $erros[] = $erro;
            } else {
                recado('Ordem #' . $id . ' atualizada.');
                header('Location: ordem.php?id=' . $id);
                exit;
            }
        } else {
            $novoId = $ordens->criar($dados, $_SESSION['usuario'] ?? null);
            recado('Ordem #' . $novoId . ' criada. Equipamento recebido.');
            header('Location: ordem.php?id=' . $novoId);
            exit;
        }
    }
}

$titulo = $id ? 'Editar ordem #' . $id : 'Nova ordem de serviço';
require __DIR__ . '/_topo.php';
?>
<h1><?= e($titulo) ?></h1>
<?php if ($soValorFinal): ?>
<p class="sub">O equipamento já está pronto: aqui só dá para ajustar o valor final
(desconto na retirada, por exemplo). O resto fica como está no histórico.</p>
<?php endif; ?>

<?php if ($erros): ?>
<ul class="erros">
    <?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<form class="formulario" method="post">
    <?= campoCsrf() ?>
    <?php if (!$id): ?><?= campoTokenFormulario('nova_ordem') ?><?php endif; ?>
    <div class="grade">
        <div class="campo">
            <label for="cliente">Cliente *</label>
            <input id="cliente" name="cliente" maxlength="80" required
                   value="<?= e($valores['cliente']) ?>" <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
        <div class="campo">
            <label for="telefone">Telefone / WhatsApp</label>
            <input id="telefone" name="telefone" maxlength="20"
                   value="<?= e($valores['telefone']) ?>" <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
        <div class="campo">
            <label for="equipamento">Equipamento *</label>
            <input id="equipamento" name="equipamento" maxlength="120" required
                   placeholder="Ex.: celular Samsung A14" value="<?= e($valores['equipamento']) ?>"
                   <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
        <div class="campo">
            <label for="previsao">Previsão de entrega</label>
            <input id="previsao" name="previsao" type="date"
                   value="<?= e($valores['previsao']) ?>" <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
        <div class="campo inteiro">
            <label for="defeito">Defeito relatado pelo cliente *</label>
            <input id="defeito" name="defeito" maxlength="255" required
                   placeholder="Ex.: tela quebrada, mas liga" value="<?= e($valores['defeito']) ?>"
                   <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
        <?php if ($id): ?>
        <div class="campo inteiro">
            <label for="diagnostico">Diagnóstico (o que você achou ao abrir)</label>
            <input id="diagnostico" name="diagnostico" maxlength="255"
                   value="<?= e($valores['diagnostico']) ?>" <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
        <div class="campo">
            <label for="orcamento">Orçamento (R$)</label>
            <input id="orcamento" name="orcamento" inputmode="decimal"
                   placeholder="280,00" value="<?= e($valores['orcamento']) ?>"
                   <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
        <div class="campo">
            <label for="valor_final">Valor final (R$)</label>
            <input id="valor_final" name="valor_final" inputmode="decimal"
                   placeholder="Igual ao orçamento se deixar vazio"
                   value="<?= e($valores['valor_final']) ?>">
        </div>
        <?php endif; ?>
        <div class="campo">
            <label for="garantia_dias">Garantia (dias)</label>
            <input id="garantia_dias" name="garantia_dias" type="number" min="0" max="3650"
                   value="<?= e($valores['garantia_dias']) ?>" <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
        <div class="campo">
            <label for="observacao">Observação</label>
            <input id="observacao" name="observacao" maxlength="255"
                   placeholder="Ex.: veio sem carregador" value="<?= e($valores['observacao']) ?>"
                   <?= $soValorFinal ? 'readonly' : '' ?>>
        </div>
    </div>
    <div class="acoes">
        <button class="botao" type="submit"><?= $id ? 'Salvar alterações' : 'Receber equipamento' ?></button>
        <a class="botao secundario" href="ordens.php">Voltar</a>
    </div>
</form>
</main>
</body>
</html>
