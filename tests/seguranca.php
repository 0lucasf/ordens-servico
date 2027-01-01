<?php
/**
 * Testes do endurecimento de login (sem banco): limite por
 * conta + IP, credencial de demonstração e senha de banco padrão.
 * Uso: php tests/seguranca.php
 */
require __DIR__ . '/../src/seguranca.php';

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

$arquivo = tempnam(sys_get_temp_dir(), 'login-rate-teste-');
$agora = 1_700_000_000;
$email = 'dono@exemplo.com';
$ip = '203.0.113.10';

// Abaixo do limite pode tentar; na décima falha bloqueia.
for ($i = 0; $i < LOGIN_MAX_FALHAS - 1; $i++) {
    registrarFalhaLogin($email, $ip, $arquivo, $agora);
}
caso('9 falhas ainda permitem tentar',
    loginBloqueadoSegundos($email, $ip, $arquivo, $agora) === 0);
registrarFalhaLogin($email, $ip, $arquivo, $agora);
$espera = loginBloqueadoSegundos($email, $ip, $arquivo, $agora);
caso('10 falhas bloqueiam conta+IP', $espera > 0 && $espera <= LOGIN_JANELA_SEGUNDOS);

// Outro IP (dono em outra rede) e outra conta não são punidos.
caso('mesma conta em outro IP não é bloqueada',
    loginBloqueadoSegundos($email, '198.51.100.7', $arquivo, $agora) === 0);
caso('outra conta no mesmo IP não é bloqueada',
    loginBloqueadoSegundos('outra@exemplo.com', $ip, $arquivo, $agora) === 0);

// Falha durante o bloqueio não estende a espera.
registrarFalhaLogin($email, $ip, $arquivo, $agora + 600);
caso('bloqueio não se estende com novas falhas',
    loginBloqueadoSegundos($email, $ip, $arquivo, $agora + 600) === LOGIN_JANELA_SEGUNDOS - 600);

// Janela passada libera; sucesso limpa o contador.
caso('depois da janela libera',
    loginBloqueadoSegundos($email, $ip, $arquivo, $agora + LOGIN_JANELA_SEGUNDOS + 1) === 0);
registrarFalhaLogin($email, $ip, $arquivo, $agora);
registrarSucessoLogin($email, $ip, $arquivo, $agora);
caso('sucesso limpa as falhas',
    loginBloqueadoSegundos($email, $ip, $arquivo, $agora) === 0);
@unlink($arquivo);

// Credencial de demonstração: local entra, público não.
[$demoEmail, $demoSenha] = [array_key_first(CREDENCIAIS_DEMO), CREDENCIAIS_DEMO[array_key_first(CREDENCIAIS_DEMO)]];
caso('demo em localhost é permitida',
    !credencialDemoBloqueada($demoEmail, $demoSenha, 'localhost', false));
caso('demo em 127.0.0.1:8000 é permitida',
    !credencialDemoBloqueada($demoEmail, $demoSenha, '127.0.0.1', false));
caso('demo fora de localhost é recusada',
    credencialDemoBloqueada($demoEmail, $demoSenha, 'loja.exemplo.com.br', false));
caso('demo pública liberada no config entra',
    !credencialDemoBloqueada($demoEmail, $demoSenha, 'loja.exemplo.com.br', true));
caso('Host localhost forjado de IP público não libera a demo',
    credencialDemoBloqueada($demoEmail, $demoSenha, 'localhost', false, '203.0.113.10'));
caso('demo local com cliente em loopback entra',
    !credencialDemoBloqueada($demoEmail, $demoSenha, 'localhost', false, '127.0.0.1'));
caso('senha trocada (não-demo) não é barrada',
    !credencialDemoBloqueada($demoEmail, 'senha-propria-forte', 'loja.exemplo.com.br', false));
caso('hostLocal reconhece loopback e recusa domínio',
    hostLocal('localhost') && hostLocal('::1') && hostLocal('127.0.0.5')
    && !hostLocal('loja.exemplo.com.br') && !hostLocal('192.168.0.10'));

// Senha de banco padrão fora de localhost: fail-fast.
$recusou = false;
try {
    exigirSenhaBancoSegura('masterkey', 'loja.exemplo.com.br', false);
} catch (RuntimeException) {
    $recusou = true;
}
caso('senha de banco padrão fora de localhost é recusada', $recusou);
$recusou = false;
try {
    exigirSenhaBancoSegura('', 'localhost', false);
    exigirSenhaBancoSegura('senha-propria', 'loja.exemplo.com.br', false);
} catch (RuntimeException) {
    $recusou = true;
}
caso('banco local ou com senha própria sobe normalmente', !$recusou);

// Erro interno: página genérica, sem vazar detalhe da exceção.
caso('página de erro interno é genérica e em português',
    str_contains(paginaErroInterno(), 'Algo deu errado')
    && str_contains(paginaErroInterno(), 'lang="pt-BR"'));
ob_start();
tratarErroInterno(new RuntimeException('segredo-que-nao-pode-vazar'));
$saidaErro = (string) ob_get_clean();
caso('handler de erro não mostra a mensagem da exceção',
    str_contains($saidaErro, 'Algo deu errado')
    && !str_contains($saidaErro, 'segredo-que-nao-pode-vazar'));

echo "\n$total casos, $falhas falhas\n";
exit($falhas === 0 ? 0 : 1);
