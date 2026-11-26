<?php
// Alertas.
//   GET  alertas.php?status=ativos|todos&limite=50
//   POST alertas.php {acao:"tratar", id}     (manutenção)
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/regras_alertas.php';

$usuario = exigir_login();
$pdo = db();

if (metodo() === 'GET') {
    session_write_close();
    verificar_sem_comunicacao($pdo);
    $limite = max(1, min(200, (int) ($_GET['limite'] ?? 50)));
    $filtro = ($_GET['status'] ?? 'ativos') === 'todos' ? '' : "WHERE a.status IN ('aberto', 'tratado')";
    $linhas = $pdo->query(
        "SELECT a.id, a.luminaria_id, l.codigo, l.nome AS luminaria, a.tipo, a.nivel, a.mensagem, a.criado_em,
                a.status, a.tratado_em, a.resolvido_em, u.nome AS tratado_por
           FROM alertas a
           JOIN luminarias l ON l.id = a.luminaria_id
           LEFT JOIN usuarios u ON u.id = a.tratado_por
           $filtro
          ORDER BY a.id DESC LIMIT $limite"
    )->fetchAll();
    foreach ($linhas as &$l) {
        $l['id'] = (int) $l['id'];
        $l['luminaria_id'] = (int) $l['luminaria_id'];
    }
    resposta(['alertas' => $linhas]);
}

if (metodo() !== 'POST') {
    erro('Método não permitido.', 405);
}
exigir_login(['manutencao']);
$corpo = corpo_json();
if (($corpo['acao'] ?? '') !== 'tratar') {
    erro('Ação inválida.', 400);
}
$id = (int) ($corpo['id'] ?? 0);
$up = $pdo->prepare("UPDATE alertas SET status = 'tratado', tratado_por = ?, tratado_em = ? WHERE id = ? AND status = 'aberto'");
$up->execute([$usuario['id'], agora(), $id]);
if ($up->rowCount() === 0) {
    erro('Alerta não encontrado ou já tratado.', 404);
}
resposta(['ok' => true]);
