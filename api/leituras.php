<?php
// Recebe as leituras enviadas pela placa (ESP32) e pelo simulador.
//
//   POST leituras.php
//   {
//     "device_id": "T01", "token": "...",
//     "bateria": 78, "temperatura": 31.5, "umidade": 62,
//     "luminosidade": 75, "consumo_w": 9.8, "alimentacao": "solar"
//   }
//
// Todos os campos de medida são opcionais; um sensor com defeito pode enviar null.
// A resposta traz o comando remoto pendente da torre (ou null), para a placa
// precisar de uma única requisição por ciclo.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/regras_alertas.php';
require __DIR__ . '/lib/comandos.php';

if (metodo() !== 'POST') {
    erro('Método não permitido. Envie um POST com JSON.', 405);
}

$corpo = corpo_json(false);
$codigo = (string) ($corpo['device_id'] ?? '');
$token = (string) ($corpo['token'] ?? '');

$pdo = db();
$st = $pdo->prepare('SELECT id, token, ativa FROM luminarias WHERE codigo = ?');
$st->execute([$codigo]);
$luminaria = $st->fetch();

if (!$luminaria || !(int) $luminaria['ativa'] || !hash_equals((string) $luminaria['token'], $token)) {
    erro('Dispositivo ou token inválido.', 401);
}

$leitura = [];
foreach (['bateria', 'temperatura', 'umidade', 'luminosidade', 'consumo_w'] as $campo) {
    $leitura[$campo] = numero_ou_nulo($corpo[$campo] ?? null, $campo);
}
$alimentacao = $corpo['alimentacao'] ?? null;
if ($alimentacao !== null && !in_array($alimentacao, ['solar', 'bateria'], true)) {
    erro('O campo alimentacao deve ser "solar" ou "bateria".', 422);
}

$luminariaId = (int) $luminaria['id'];
$recebidoEm = agora();

$pdo->beginTransaction();
$ins = $pdo->prepare(
    'INSERT INTO leituras (luminaria_id, data_hora, bateria, temperatura, umidade, luminosidade, consumo_w, alimentacao)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$ins->execute([
    $luminariaId, $recebidoEm,
    $leitura['bateria'], $leitura['temperatura'], $leitura['umidade'],
    $leitura['luminosidade'], $leitura['consumo_w'], $alimentacao,
]);
$novos = sincronizar_alertas($pdo, $luminariaId, condicoes_da_leitura($leitura));
$comando = entregar_comando_pendente($pdo, $luminariaId);
$pdo->commit();

resposta(['ok' => true, 'recebido_em' => $recebidoEm, 'alertas_novos' => $novos, 'comando' => $comando], 201);
