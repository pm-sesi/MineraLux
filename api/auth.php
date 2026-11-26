<?php
// Login, logout e consulta do usuário logado.
//   GET  auth.php                              -> dados do usuário logado (401 se não houver)
//   POST auth.php {acao:"login", usuario, senha}
//   POST auth.php {acao:"logout"}
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if (metodo() === 'GET') {
    resposta(['usuario' => exigir_login()]);
}
if (metodo() !== 'POST') {
    erro('Método não permitido.', 405);
}

$corpo = corpo_json();
$acao = $corpo['acao'] ?? '';

if ($acao === 'login') {
    $login = trim((string) ($corpo['usuario'] ?? ''));
    $senha = (string) ($corpo['senha'] ?? '');
    if ($login === '' || $senha === '') {
        erro('Informe usuário e senha.', 422);
    }
    $st = db()->prepare('SELECT id, nome, usuario, senha_hash, perfil FROM usuarios WHERE usuario = ?');
    $st->execute([$login]);
    $registro = $st->fetch();

    if (!$registro || !password_verify($senha, $registro['senha_hash'])) {
        usleep(400000); // atrasa tentativas erradas
        erro('Usuário ou senha incorretos.', 401);
    }
    iniciar_sessao();
    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id' => (int) $registro['id'],
        'nome' => $registro['nome'],
        'usuario' => $registro['usuario'],
        'perfil' => $registro['perfil'],
    ];
    resposta(['usuario' => $_SESSION['usuario']]);
}

if ($acao === 'logout') {
    iniciar_sessao();
    $_SESSION = [];
    session_destroy();
    resposta(['ok' => true]);
}

erro('Ação inválida.', 400);
