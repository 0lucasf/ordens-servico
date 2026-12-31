<?php

require_once __DIR__ . '/seguranca.php';

function conectar(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $arquivo = __DIR__ . '/../config.php';
    if (!is_file($arquivo)) {
        throw new RuntimeException(
            'config.php não encontrado. Copie config.example.php para config.php.'
        );
    }
    $cfg = require $arquivo;
    exigirSenhaBancoSegura((string) ($cfg['senha'] ?? ''));

    $pdo = new PDO(
        "mysql:host={$cfg['host']};dbname={$cfg['banco']};charset=utf8mb4",
        $cfg['usuario'],
        $cfg['senha'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    return $pdo;
}

function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

function reais(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

// Valor para preencher campo de formulário: 115.00 vira "115,00".
function valorCampo(?float $valor): string
{
    return $valor === null ? '' : number_format($valor, 2, ',', '.');
}

function dataBR(?string $data): string
{
    if (!$data) {
        return '-';
    }
    $d = DateTime::createFromFormat('Y-m-d', substr($data, 0, 10));
    return $d ? $d->format('d/m/Y') : $data;
}

function horaBR(?string $data): string
{
    if (!$data) {
        return '-';
    }
    $d = DateTime::createFromFormat('Y-m-d H:i:s', $data);
    return $d ? $d->format('d/m H:i') : $data;
}

function exigirLogin(): void
{
    if (empty($_SESSION['usuario'])) {
        header('Location: login.php');
        exit;
    }
}

function tokenCsrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function campoCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(tokenCsrf()) . '">';
}

function conferirCsrf(): void
{
    if (!hash_equals(tokenCsrf(), texto($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Sessão expirada. Volte e tente de novo.');
    }
}

function recado(string $mensagem): void
{
    $_SESSION['recado'] = $mensagem;
}

function pegarRecado(): ?string
{
    $mensagem = $_SESSION['recado'] ?? null;
    unset($_SESSION['recado']);
    return $mensagem;
}

function iniciarSessao(): void
{
    enviarHeadersSeguranca();
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure'   => requisicaoHttps(),
        ]);
    }
}

// Campo de formulário como texto; array ou outro tipo vira ''.
function texto(mixed $valor): string
{
    return is_string($valor) ? $valor : '';
}

/**
 * Lê valor em dinheiro digitado ("115,00", "115.00" ou "1.234,56").
 * Devolve null se não for válido ou tiver mais de duas casas.
 */
function lerValor(string $valor): ?float
{
    $valor = trim(str_replace(['R$', ' '], '', $valor));
    // Com vírgula decimal, ponto só vale como milhar em grupos de
    // três ("1.234,56" sim; "1.2.3,45" e "12.34,56" não — antes os
    // pontos eram só apagados e "1.2.3,45" virava 123,45). Sem
    // vírgula, o ponto é decimal com no máximo duas casas.
    if (!preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$|^\d+(,\d{1,2})?$|^\d+\.\d{1,2}$/', $valor)) {
        return null;
    }
    if (str_contains($valor, ',')) {
        $valor = str_replace(['.', ','], ['', '.'], $valor);
    }
    $numero = round((float) $valor, 2);
    // As colunas de dinheiro são DECIMAL(10,2): acima disso o banco recusa.
    return $numero > 99999999.99 ? null : $numero;
}

// Escapa % e _ para a busca tratar os curingas como texto comum.
function escaparLike(string $termo): string
{
    return addcslashes($termo, '%_\\');
}

// Data AAAA-MM-DD de verdade (30/02 não passa) e num ano razoável.
function dataValida(string $data): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $data);
    return $d !== false
        && $d->format('Y-m-d') === $data
        && (int) $d->format('Y') >= 2000
        && (int) $d->format('Y') <= 2100;
}

// Mês AAAA-MM de verdade (mês 13 não passa).
function mesValido(string $mes): bool
{
    return preg_match('/^(\d{4})-(\d{2})$/', $mes, $m) === 1
        && (int) $m[1] >= 2000 && (int) $m[1] <= 2100
        && (int) $m[2] >= 1 && (int) $m[2] <= 12;
}

/**
 * Token de uso único para formulário de cadastro: se a pessoa clicar
 * duas vezes em salvar (ou reenviar a página), o segundo envio é
 * reconhecido e não duplica o registro.
 */
function campoTokenFormulario(string $nome): string
{
    $token = bin2hex(random_bytes(16));
    $_SESSION['form_tokens'][$nome][] = $token;
    // Guarda só os últimos, para a sessão não crescer sem fim.
    $_SESSION['form_tokens'][$nome] = array_slice($_SESSION['form_tokens'][$nome], -10);
    return '<input type="hidden" name="form_token" value="' . e($token) . '">';
}

function consumirTokenFormulario(string $nome): bool
{
    $token = texto($_POST['form_token'] ?? '');
    $guardados = $_SESSION['form_tokens'][$nome] ?? [];
    $pos = array_search($token, $guardados, true);
    if ($token === '' || $pos === false) {
        return false;
    }
    unset($_SESSION['form_tokens'][$nome][$pos]);
    return true;
}
