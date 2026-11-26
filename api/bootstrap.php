<?php
// Código comum a todos os endpoints: configuração, banco, sessão e respostas JSON.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function resposta(array $dados, int $codigo = 200): never
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function erro(string $mensagem, int $codigo = 400): never
{
    resposta(['erro' => $mensagem], $codigo);
}

$arquivoConfig = __DIR__ . '/config.php';
if (!is_file($arquivoConfig)) {
    erro('Arquivo api/config.php não encontrado. Copie api/config.example.php para api/config.php e ajuste as credenciais.', 500);
}
$config = require $arquivoConfig;
date_default_timezone_set($config['timezone'] ?? 'America/Sao_Paulo');

set_exception_handler(function (Throwable $e): void {
    global $config;
    error_log('[mineralux] ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
    $dados = ['erro' => 'Erro interno no servidor.'];
    if (!empty($config['debug'])) {
        $dados['detalhe'] = $e->getMessage();
    }
    resposta($dados, 500);
});

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    global $config;
    if (($config['db_driver'] ?? 'mysql') === 'sqlite') {
        // Usado só em testes automatizados. O projeto roda em MySQL.
        $pdo = new PDO('sqlite:' . $config['db_path']);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['db_host'] ?? 'localhost',
            (int) ($config['db_port'] ?? 3306),
            $config['db_name'] ?? 'mineralux'
        );
        $pdo = new PDO($dsn, $config['db_user'] ?? 'root', $config['db_pass'] ?? '');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}

function metodo(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

function iniciar_sessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('mineralux');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

function usuario_atual(): ?array
{
    iniciar_sessao();
    return $_SESSION['usuario'] ?? null;
}

function exigir_login(array $perfis = []): array
{
    $usuario = usuario_atual();
    if ($usuario === null) {
        erro('Sessão expirada. Faça login novamente.', 401);
    }
    if ($perfis && !in_array($usuario['perfil'], $perfis, true)) {
        erro('Seu perfil não tem permissão para esta ação.', 403);
    }
    return $usuario;
}

// Lê o corpo da requisição como JSON. Para ações feitas pelo navegador (com sessão),
// exige Content-Type: application/json, o que também protege contra envios de formulários
// de outros sites. Placas (ESP32) usam $exigirTipo = false.
function corpo_json(bool $exigirTipo = true): array
{
    if ($exigirTipo) {
        $tipo = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($tipo, 'application/json') !== 0) {
            erro('Envie o corpo como JSON (Content-Type: application/json).', 415);
        }
    }
    $bruto = file_get_contents('php://input');
    $dados = json_decode($bruto === false || trim($bruto) === '' ? '{}' : $bruto, true);
    if (!is_array($dados)) {
        erro('JSON inválido.', 400);
    }
    return $dados;
}

// Converte um valor opcional em número. Aceita null e rejeita texto ou valores absurdos.
function numero_ou_nulo(mixed $valor, string $campo): ?float
{
    if ($valor === null || $valor === '') {
        return null;
    }
    if (!is_int($valor) && !is_float($valor) && !(is_string($valor) && is_numeric($valor))) {
        erro("O campo $campo deve ser um número.", 422);
    }
    $numero = (float) $valor;
    if (!is_finite($numero) || abs($numero) > 1000) {
        erro("O campo $campo está fora de uma faixa razoável.", 422);
    }
    return $numero;
}

function para_numero(mixed $valor): ?float
{
    return $valor === null ? null : (float) $valor;
}
