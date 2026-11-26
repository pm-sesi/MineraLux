<?php
// Comandos remotos (apenas operador).
//   POST comandos.php {luminaria_id, acao:"ligar"|"desligar"|"dimerizar", valor?:0-100}
// O comando entra na fila e é entregue à placa na resposta da próxima leitura.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/comandos.php';

if (metodo() !== 'POST') {
    erro('Método não permitido.', 405);
}
$usuario = exigir_login(['operador']);
$corpo = corpo_json();
$pdo = db();

$id = (int) ($corpo['luminaria_id'] ?? 0);
$acao = $corpo['acao'] ?? '';
if (!in_array($acao, ACOES_COMANDO, true)) {
    erro('Ação inválida. Use ligar, desligar ou dimerizar.', 422);
}
$valor = null;
if ($acao === 'dimerizar') {
    $v = $corpo['valor'] ?? null;
    if (!is_int($v) && !(is_float($v) && floor($v) === $v) && !(is_string($v) && ctype_digit($v))) {
        erro('Informe o valor do brilho como inteiro de 0 a 100.', 422);
    }
    $valor = (int) $v;
    if ($valor < 0 || $valor > 100) {
        erro('O brilho deve estar entre 0 e 100.', 422);
    }
}
$st = $pdo->prepare('SELECT id FROM luminarias WHERE id = ? AND ativa = 1');
$st->execute([$id]);
if (!$st->fetch()) {
    erro('Luminária não encontrada.', 404);
}
// Comandos antigos ainda não entregues perdem o sentido: só vale o mais recente.
$pdo->prepare('DELETE FROM comandos WHERE luminaria_id = ? AND entregue_em IS NULL')->execute([$id]);
$pdo->prepare('INSERT INTO comandos (luminaria_id, acao, valor, criado_por, criado_em) VALUES (?, ?, ?, ?, ?)')
    ->execute([$id, $acao, $valor, $usuario['id'], agora()]);
resposta(['ok' => true], 201);
