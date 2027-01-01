<?php
/**
 * Endurecimento do login e das respostas HTTP.
 *
 * - Headers de segurança em toda página que abre sessão.
 * - Limite de tentativas de login por conta + IP: 10 falhas em
 *   15 minutos bloqueiam novas tentativas desse par até a janela
 *   passar. Acerto limpa o contador; tentativa já bloqueada não
 *   estende o bloqueio. O contador fica num arquivo JSON no
 *   diretório temporário do servidor (sem mudar o schema do
 *   banco); em hospedagem com vários servidores ele vale por
 *   servidor, o que ainda corta o ataque vindo de um IP só.
 * - Credencial de demonstração (a do database.sql/README) só
 *   entra em localhost. Fora dele o login é recusado até trocar
 *   a senha no banco — ou até o config.php declarar, de forma
 *   consciente, 'permitir_credencial_demo' => true (demonstração
 *   pública assumida). O mesmo vale para senha de banco padrão
 *   (vazia ou "masterkey" do Firebird).
 */

// Hash qualquer, só para o login de e-mail inexistente gastar o
// mesmo tempo do login com senha errada.
const HASH_DUMMY_LOGIN = '$2y$10$0fX1FVOOYa/sGKO/7xL.8uKa1Chc62Pp/QsMAF.wmTniZX8hPYaFK';

const LOGIN_MAX_FALHAS = 10;
const LOGIN_JANELA_SEGUNDOS = 900; // 15 minutos

// Contas de demonstração criadas pelo database.sql.
const CREDENCIAIS_DEMO = [
    'dono@exemplo.com' => 'os123456',
];

function requisicaoHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function enviarHeadersSeguranca(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    // script-src só do próprio site: nada de script inline (os
    // poucos que existiam viraram arquivo em assets/). O
    // style-src mantém 'unsafe-inline' pelos atributos style=
    // de espaçamento das telas; risco bem menor que script.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
        . "font-src 'self'; connect-src 'self'; object-src 'none'; "
        . "base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (requisicaoHttps()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function hostDaRequisicao(): string
{
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
    if (str_starts_with($host, '[')) { // IPv6 entre colchetes
        $fim = strpos($host, ']');
        return $fim === false ? $host : substr($host, 1, $fim - 1);
    }
    return explode(':', $host)[0];
}

function hostLocal(?string $host = null): bool
{
    $host = strtolower(trim($host ?? hostDaRequisicao()));
    if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
        return true; // CLI/testes e desenvolvimento local
    }
    if ($host === '::1') {
        return true;
    }
    // Faixa 127.0.0.0/8 é loopback.
    return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        && str_starts_with($host, '127.');
}

/**
 * Acesso local de verdade: host local E cliente em loopback.
 * Só o host não basta — o cabeçalho Host é forjável por quem
 * acessa pelo IP. Sem REMOTE_ADDR (CLI/testes) conta como local.
 * Atrás de proxy reverso no mesmo servidor, o host público
 * continua barrando a demo; o que não se deve fazer é publicar
 * atrás de proxy aceitando Host forjado como localhost.
 */
function acessoLocal(?string $host = null, ?string $ipCliente = null): bool
{
    if (!hostLocal($host)) {
        return false;
    }
    $ipCliente ??= (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return $ipCliente === '' || $ipCliente === '::1'
        || str_starts_with($ipCliente, '127.');
}

function permitirCredencialDemo(): bool
{
    static $permitir = null;
    if ($permitir === null) {
        $permitir = false;
        $arquivo = __DIR__ . '/../config.php';
        if (is_file($arquivo)) {
            $cfg = require $arquivo;
            $permitir = is_array($cfg) && ($cfg['permitir_credencial_demo'] ?? false) === true;
        }
    }
    return $permitir;
}

/**
 * True quando a senha digitada é a de demonstração e o acesso
 * não é local nem foi liberado no config.php.
 */
function credencialDemoBloqueada(
    string $email,
    string $senha,
    ?string $host = null,
    ?bool $permitir = null,
    ?string $ipCliente = null
): bool {
    $demo = CREDENCIAIS_DEMO[strtolower(trim($email))] ?? null;
    if ($demo === null || !hash_equals($demo, $senha)) {
        return false;
    }
    return !($permitir ?? permitirCredencialDemo()) && !acessoLocal($host, $ipCliente);
}

/**
 * Recusa subir fora de localhost com senha de banco padrão
 * (vazia ou a "masterkey" de fábrica do Firebird).
 */
function exigirSenhaBancoSegura(
    string $senhaBanco,
    ?string $host = null,
    ?bool $permitir = null,
    ?string $ipCliente = null
): void {
    if (($senhaBanco === '' || $senhaBanco === 'masterkey')
        && !($permitir ?? permitirCredencialDemo())
        && !acessoLocal($host, $ipCliente)
    ) {
        throw new RuntimeException(
            'Senha do banco ainda é a padrão. Defina uma senha própria '
            . 'no banco e no config.php antes de publicar (ou declare '
            . "'permitir_credencial_demo' => true para demonstração)."
        );
    }
}

function arquivoTentativasLogin(): string
{
    // Um arquivo por instalação, fora da pasta pública.
    return sys_get_temp_dir() . '/login-rate-'
        . substr(hash('sha256', __DIR__), 0, 16) . '.json';
}

function chaveTentativasLogin(string $email, ?string $ip): string
{
    // Conta + IP, sem guardar e-mail nem IP em texto puro.
    $ip ??= (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    return hash('sha256', strtolower(trim($email)) . '|' . $ip);
}

/**
 * Lê, altera e grava o contador com trava exclusiva, para duas
 * tentativas simultâneas não apagarem a falha uma da outra.
 * Se o arquivo não puder ser gravado, registra no log e deixa o
 * login seguir (disponibilidade) — o limite volta assim que o
 * diretório temporário estiver gravável.
 */
function comContadorLogin(callable $operacao, ?string $arquivo = null): mixed
{
    $arquivo ??= arquivoTentativasLogin();
    $handle = @fopen($arquivo, 'c+');
    if ($handle === false) {
        error_log('login: sem acesso ao arquivo de tentativas ' . $arquivo);
        $resultado = $operacao([]);
        return is_array($resultado) && array_key_exists('retorno', $resultado)
            ? $resultado['retorno'] : $resultado;
    }
    try {
        flock($handle, LOCK_EX);
        $conteudo = stream_get_contents($handle);
        $dados = json_decode((string) $conteudo, true);
        if (!is_array($dados)) {
            $dados = [];
        }
        $resultado = $operacao($dados);
        // A operação devolve os dados novos e o retorno; aqui
        // persistimos os dados ainda sob a trava.
        if (is_array($resultado) && array_key_exists('dados', $resultado)) {
            $json = json_encode($resultado['dados']);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) $json);
            fflush($handle);
            @chmod($arquivo, 0600);
            return $resultado['retorno'];
        }
        return $resultado;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/** Mantém só falhas dentro da janela e limita o tamanho do arquivo. */
function podarTentativasLogin(array $dados, int $agora): array
{
    foreach ($dados as $chave => $falhas) {
        $falhas = array_values(array_filter(
            is_array($falhas) ? $falhas : [],
            fn ($t) => is_int($t) && $t > $agora - LOGIN_JANELA_SEGUNDOS
        ));
        if ($falhas === []) {
            unset($dados[$chave]);
        } else {
            $dados[$chave] = $falhas;
        }
    }
    if (count($dados) > 5000) {
        uasort($dados, fn ($a, $b) => max($a) <=> max($b));
        $dados = array_slice($dados, -5000, null, true);
    }
    return $dados;
}

/** Segundos que faltam para liberar, ou 0 se pode tentar. */
function loginBloqueadoSegundos(
    string $email,
    ?string $ip = null,
    ?string $arquivo = null,
    ?int $agora = null
): int {
    $agora ??= time();
    $chave = chaveTentativasLogin($email, $ip);
    return comContadorLogin(function (array $dados) use ($chave, $agora) {
        $dados = podarTentativasLogin($dados, $agora);
        $falhas = $dados[$chave] ?? [];
        $espera = count($falhas) >= LOGIN_MAX_FALHAS
            ? max(1, min($falhas) + LOGIN_JANELA_SEGUNDOS - $agora)
            : 0;
        return ['dados' => $dados, 'retorno' => $espera];
    }, $arquivo);
}

function registrarFalhaLogin(
    string $email,
    ?string $ip = null,
    ?string $arquivo = null,
    ?int $agora = null
): void {
    $agora ??= time();
    $chave = chaveTentativasLogin($email, $ip);
    comContadorLogin(function (array $dados) use ($chave, $agora) {
        $dados = podarTentativasLogin($dados, $agora);
        $falhas = $dados[$chave] ?? [];
        // Já bloqueado não acumula: o bloqueio não se estende
        // sozinho contra o dono legítimo da conta.
        if (count($falhas) < LOGIN_MAX_FALHAS) {
            $falhas[] = $agora;
            $dados[$chave] = $falhas;
        }
        return ['dados' => $dados, 'retorno' => null];
    }, $arquivo);
}

function registrarSucessoLogin(
    string $email,
    ?string $ip = null,
    ?string $arquivo = null,
    ?int $agora = null
): void {
    $agora ??= time();
    $chave = chaveTentativasLogin($email, $ip);
    comContadorLogin(function (array $dados) use ($chave, $agora) {
        unset($dados[$chave]);
        return ['dados' => podarTentativasLogin($dados, $agora), 'retorno' => null];
    }, $arquivo);
}

/**
 * Página genérica de erro interno. Banco fora do ar, config.php
 * ausente ou qualquer exceção não tratada viram esta página com
 * HTTP 500 — nunca stack trace na tela (que vaza caminho do
 * servidor e até argumentos, como a senha digitada no login,
 * quando display_errors está ligado). O detalhe vai só para o
 * log do servidor, sem trace.
 */
function paginaErroInterno(): string
{
    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Algo deu errado</title></head>'
        . '<body style="font-family:system-ui,Arial,sans-serif;margin:40px auto;'
        . 'max-width:520px;padding:0 16px;color:#1d2b29">'
        . '<h1>Algo deu errado</h1>'
        . '<p>Não foi possível concluir agora. Tente de novo em alguns '
        . 'instantes; se continuar, avise quem cuida do sistema.</p>'
        . '<p><a href="index.php">Voltar ao início</a></p>'
        . '</body></html>';
}

function tratarErroInterno(Throwable $e): void
{
    error_log('erro interno: ' . $e::class . ' em ' . $e->getFile()
        . ':' . $e->getLine() . ' - ' . $e->getMessage());
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);
        enviarHeadersSeguranca();
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo paginaErroInterno();
}

if (PHP_SAPI !== 'cli') {
    set_exception_handler('tratarErroInterno');
}
