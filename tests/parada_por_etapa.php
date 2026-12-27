<?php
/**
 * Testes do alerta de ordem parada com prazo por etapa.
 *
 * Uso:
 *   php tests/parada_por_etapa.php            (só unidade, sem banco)
 *   OS_TEST_DSN='mysql:host=127.0.0.1;dbname=ordens_teste' \
 *   OS_TEST_USER=root OS_TEST_PASS=... \
 *   php tests/parada_por_etapa.php            (unidade + integração)
 *
 * A integração espera um banco descartável com database.sql importado;
 * ela limpa as tabelas ordens e ordem_historico antes de semear.
 * Sai com código 1 se qualquer caso falhar.
 */
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Ordens.php';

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

// --- Unidade: prazo de cada etapa -------------------------------------
caso('recebida: prazo 1', Ordens::prazoParada('recebida') === 1);
caso('em_analise: prazo 2', Ordens::prazoParada('em_analise') === 2);
caso('aguardando_aprovacao: prazo 5', Ordens::prazoParada('aguardando_aprovacao') === 5);
caso('em_reparo: prazo 3', Ordens::prazoParada('em_reparo') === 3);
caso('pronta: prazo 7', Ordens::prazoParada('pronta') === 7);
caso('entregue: sem prazo', Ordens::prazoParada('entregue') === null);
caso('cancelada: sem prazo', Ordens::prazoParada('cancelada') === null);
caso('status desconhecido: sem prazo', Ordens::prazoParada('xpto') === null);
caso('aguardando aprovação espera mais que reparo',
    Ordens::prazoParada('aguardando_aprovacao') > Ordens::prazoParada('em_reparo'));

// --- Unidade: parada() na fronteira de cada etapa ----------------------
foreach (Ordens::DIAS_PARADA_POR_STATUS as $status => $prazo) {
    caso("$status com " . ($prazo - 1) . ' dia(s): não parada',
        !Ordens::parada(['status' => $status, 'dias_parada' => $prazo - 1]));
    caso("$status com $prazo dia(s): parada",
        Ordens::parada(['status' => $status, 'dias_parada' => $prazo]));
    caso("$status com " . ($prazo + 10) . ' dias: parada',
        Ordens::parada(['status' => $status, 'dias_parada' => $prazo + 10]));
}
caso('entregue há 999 dias: não parada',
    !Ordens::parada(['status' => 'entregue', 'dias_parada' => 999]));
caso('cancelada há 999 dias: não parada',
    !Ordens::parada(['status' => 'cancelada', 'dias_parada' => 999]));
caso('sem dias_parada: não parada',
    !Ordens::parada(['status' => 'em_reparo']));
caso('dias_parada como string do PDO: parada',
    Ordens::parada(['status' => 'em_reparo', 'dias_parada' => '3']));
// O caso da sugestão: 4 dias esperando o cliente não alerta,
// 4 dias em reparo alerta.
caso('4 dias aguardando aprovação: não parada',
    !Ordens::parada(['status' => 'aguardando_aprovacao', 'dias_parada' => 4]));
caso('4 dias em reparo: parada',
    Ordens::parada(['status' => 'em_reparo', 'dias_parada' => 4]));

// --- Integração com MariaDB/MySQL descartável --------------------------
$dsn = getenv('OS_TEST_DSN') ?: '';
if ($dsn === '') {
    echo "(integração pulada: defina OS_TEST_DSN)\n";
} else {
    $pdo = new PDO($dsn, getenv('OS_TEST_USER') ?: 'root',
        getenv('OS_TEST_PASS') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    $pdo->exec('DELETE FROM ordem_historico');
    $pdo->exec('DELETE FROM ordens');

    // [status, dias desde a última troca, deve alertar?]
    $cenarios = [
        ['recebida', 0, false], ['recebida', 1, true],
        ['em_analise', 1, false], ['em_analise', 2, true],
        ['aguardando_aprovacao', 4, false], ['aguardando_aprovacao', 5, true],
        ['em_reparo', 2, false], ['em_reparo', 3, true],
        ['pronta', 6, false], ['pronta', 7, true],
        ['entregue', 30, false], ['cancelada', 30, false],
    ];
    $insOrdem = $pdo->prepare(
        "INSERT INTO ordens (cliente, equipamento, defeito, status, criado_em)
         VALUES (?, 'Equipamento', 'Defeito', ?, DATE_SUB(NOW(), INTERVAL ? DAY))"
    );
    $insHist = $pdo->prepare(
        "INSERT INTO ordem_historico (ordem_id, status_anterior, status_novo, criado_em)
         VALUES (?, NULL, ?, DATE_SUB(NOW(), INTERVAL ? DAY))"
    );
    $esperadas = [];
    foreach ($cenarios as $i => [$status, $dias, $alerta]) {
        $insOrdem->execute(['Cliente ' . $i, $status, $dias]);
        $id = (int) $pdo->lastInsertId();
        $insHist->execute([$id, $status, $dias]);
        if ($alerta) {
            $esperadas[] = $id;
        }
    }
    // Ordem antiga sem histórico: cai para a data de criação.
    $insOrdem->execute(['Sem histórico', 'em_reparo', 10]);
    $esperadas[] = (int) $pdo->lastInsertId();
    sort($esperadas);

    $ordens = new Ordens($pdo);
    $paradas = array_map(fn ($o) => (int) $o['id'],
        $ordens->ordens(null, '', false, true));
    sort($paradas);
    caso('filtro só paradas devolve exatamente as ordens além do prazo da etapa',
        $paradas === $esperadas);
    caso('contador de paradas do resumo bate com o filtro',
        $ordens->resumo()['paradas'] === count($esperadas));

    // Lista completa: parada() concorda com o filtro SQL em cada linha.
    $idsFiltro = array_flip($paradas);
    $concorda = true;
    foreach ($ordens->ordens(null, '') as $o) {
        if (Ordens::parada($o) !== isset($idsFiltro[(int) $o['id']])) {
            $concorda = false;
        }
    }
    caso('parada() em PHP concorda com a condição SQL linha a linha', $concorda);

    // Filtro combinado: status + paradas.
    $soReparo = $ordens->ordens('em_reparo', '', false, true);
    caso('filtro status=em_reparo + paradas só traz reparo parado',
        count($soReparo) === 2
        && array_reduce($soReparo, fn ($c, $o) => $c && $o['status'] === 'em_reparo', true));
}

echo "\n$total casos, $falhas falha(s)\n";
exit($falhas === 0 ? 0 : 1);
