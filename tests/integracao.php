<?php
/**
 * Testes funcionais, de concorrência e de precisão contra um
 * MariaDB/MySQL real e descartável, com database.sql importado.
 * (O alerta de parada por etapa tem o seu próprio arquivo:
 * tests/parada_por_etapa.php.)
 *
 * Uso:
 *   TEST_DSN='mysql:host=127.0.0.1;dbname=ordens_servico;charset=utf8mb4' \
 *   TEST_USER=root TEST_PASS=root php tests/integracao.php
 *
 * Dados fictícios com prefixo TESTE-; apaga tudo no fim.
 */
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Ordens.php';

function conectarTeste(): PDO
{
    $dsn = getenv('TEST_DSN') ?: '';
    if ($dsn === '') {
        fwrite(STDERR, "Defina TEST_DSN (banco descartável com database.sql importado).\n");
        exit(2);
    }
    return new PDO($dsn, getenv('TEST_USER') ?: 'root', getenv('TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

// Trabalhador: mudança de status disputada entre dois processos.
// worker <ordem_id> <novo_status> <motivo>
if (($argv[1] ?? '') === 'worker') {
    $erro = (new Ordens(conectarTeste()))->mudarStatus(
        (int) $argv[2], $argv[3], $argv[4] ?? null, 'TESTE simultâneo'
    );
    echo $erro === null ? "OK\n" : "ERRO: $erro\n";
    exit(0);
}

$falhas = 0;
$total = 0;
function caso(string $nome, bool $ok): void
{
    global $falhas, $total;
    $total++;
    if (!$ok) {
        $falhas++;
    }
    echo ($ok ? 'ok   ' : 'FALHA') . " - $nome\n";
}

// --- Precisão monetária na leitura do formulário ----------------------
caso('valor "1.234,56" lê 1234.56', lerValor('1.234,56') === 1234.56);
caso('valor malformado "1.2.3,45" é recusado (antes virava 123.45)',
    lerValor('1.2.3,45') === null);
caso('valor malformado "12.34,56" é recusado', lerValor('12.34,56') === null);
caso('acima do DECIMAL(10,2) é recusado', lerValor('100.000.000,00') === null);

$db = conectarTeste();
$ordens = new Ordens($db);

try {
    caso('usuário de exemplo entra com a senha documentada', (function () use ($db) {
        $hash = $db->query("SELECT senha FROM usuarios WHERE email = 'dono@exemplo.com'")->fetchColumn();
        return $hash && password_verify('os123456', $hash)
            && !password_verify('errada', $hash);
    })());

    $db->exec("DELETE FROM ordens WHERE cliente LIKE 'TESTE-%'");
    $dados = [
        'cliente' => 'TESTE-Cliente', 'telefone' => null,
        'equipamento' => 'Celular de teste', 'defeito' => 'Não liga',
        'diagnostico' => null, 'orcamento' => null, 'valor_final' => null,
        'previsao' => date('Y-m-d', strtotime('+3 days')),
        'garantia_dias' => 90, 'observacao' => null,
    ];
    $id = $ordens->criar($dados, 'TESTE Atendente');
    caso('ordem nasce recebida com histórico e usuário',
        $ordens->ordem($id)['status'] === 'recebida'
        && ($ordens->historico($id)[0]['usuario'] ?? '') === 'TESTE Atendente');

    caso('não pula etapa (recebida -> pronta é recusado, rollback)',
        $ordens->mudarStatus($id, 'pronta', null) !== null
        && $ordens->ordem($id)['status'] === 'recebida'
        && count($ordens->historico($id)) === 1);

    $ordens->mudarStatus($id, 'em_analise', null, 'TESTE Atendente');
    caso('aguardando aprovação sem orçamento é recusado',
        $ordens->mudarStatus($id, 'aguardando_aprovacao', null) !== null);

    $dados['diagnostico'] = 'Fonte queimada';
    $dados['orcamento'] = 280.00;
    caso('editar grava diagnóstico e orçamento',
        $ordens->editar($id, $dados) === null
        && (float) $ordens->ordem($id)['orcamento'] === 280.00);

    $ordens->mudarStatus($id, 'aguardando_aprovacao', null, 'TESTE Atendente');
    $ordens->mudarStatus($id, 'em_reparo', null, 'TESTE Atendente');
    $ordens->mudarStatus($id, 'pronta', null, 'TESTE Atendente');
    caso('ao ficar pronta, valor final assume o orçamento',
        (float) $ordens->ordem($id)['valor_final'] === 280.00);

    $dados['valor_final'] = 260.50;
    $dados['cliente'] = 'TESTE-Trocado';
    $ordens->editar($id, $dados);
    $pronta = $ordens->ordem($id);
    caso('depois de pronta, só o valor final muda (desconto na retirada)',
        (float) $pronta['valor_final'] === 260.50
        && $pronta['cliente'] === 'TESTE-Cliente');

    $ordens->mudarStatus($id, 'entregue', null, 'TESTE Atendente');
    $entregue = $ordens->ordem($id);
    caso('entregar marca entregue_em e a garantia conta a partir daí',
        $entregue['entregue_em'] !== null
        && Ordens::garantiaAte($entregue)
            === date('Y-m-d', strtotime($entregue['entregue_em'] . ' +90 days')));
    caso('entregue não edita nem muda de status',
        $ordens->editar($id, $dados) !== null
        && $ordens->mudarStatus($id, 'cancelada', 'motivo') !== null);

    $historico = $ordens->historico($id);
    caso('histórico registra cada etapa com quem fez',
        array_column($historico, 'status_novo')
            === ['recebida', 'em_analise', 'aguardando_aprovacao', 'em_reparo', 'pronta', 'entregue']
        && array_reduce($historico, fn ($c, $h) => $c && $h['usuario'] === 'TESTE Atendente', true));

    $id2 = $ordens->criar(array_merge($dados, [
        'cliente' => 'TESTE-Cancelar', 'orcamento' => null, 'valor_final' => null,
    ]), 'TESTE Atendente');
    caso('cancelar sem motivo é recusado; com motivo, cancela e registra',
        $ordens->mudarStatus($id2, 'cancelada', '  ') !== null
        && $ordens->mudarStatus($id2, 'cancelada', 'cliente não aprovou') === null
        && $ordens->ordem($id2)['motivo_cancelamento'] === 'cliente não aprovou');

    caso('CHECK do banco recusa orçamento negativo direto na tabela', (function () use ($db, $id) {
        try {
            $db->exec("UPDATE ordens SET orcamento = -1 WHERE id = $id");
            return false;
        } catch (PDOException) {
            return true;
        }
    })());

    // --- Concorrência: avançar x cancelar a mesma ordem ---------------
    $id3 = $ordens->criar(array_merge($dados, [
        'cliente' => 'TESTE-Disputa', 'orcamento' => null, 'valor_final' => null,
    ]), 'TESTE Atendente');
    $processos = [];
    foreach ([['em_analise', ''], ['cancelada', 'cliente desistiu']] as $args) {
        $proc = proc_open(
            array_merge([PHP_BINARY, __FILE__, 'worker', (string) $id3], $args),
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $processos[] = [$proc, $pipes];
    }
    $saidas = [];
    foreach ($processos as [$proc, $pipes]) {
        $saidas[] = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
    }
    $final = $ordens->ordem($id3)['status'];
    $mudancas = array_column($ordens->historico($id3), 'status_novo');
    caso('avançar x cancelar simultâneos: histórico coerente com o final',
        in_array($final, ['em_analise', 'cancelada'], true)
        && end($mudancas) === $final
        && count($mudancas) === 1 + count(array_filter($saidas, fn ($s) => $s === 'OK')));
} finally {
    $db->exec("DELETE FROM ordens WHERE cliente LIKE 'TESTE-%'");
}

echo "\n$total casos, $falhas falha(s)\n";
exit($falhas === 0 ? 0 : 1);
