<?php
// Torres de iluminação.
//   GET  luminarias.php                  -> lista com última leitura, estado e alertas ativos
//   POST luminarias.php {acao:"mover", id, pos_x, pos_y}                 (operador)
//   POST luminarias.php {acao:"criar", codigo, nome, origem, pos_x, pos_y} (operador)
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/regras_alertas.php';

$usuario = exigir_login();
$pdo = db();

function coordenada(mixed $valor, int $max, string $campo): int
{
    if (!is_int($valor) && !(is_float($valor) && floor($valor) === $valor) && !(is_string($valor) && ctype_digit($valor))) {
        erro("O campo $campo deve ser um número inteiro.", 422);
    }
    $n = (int) $valor;
    if ($n < 0 || $n > $max) {
        erro("O campo $campo deve estar entre 0 e $max.", 422);
    }
    return $n;
}

if (metodo() === 'GET') {
    session_write_close();
    verificar_sem_comunicacao($pdo);

    $luminarias = $pdo->query(
        'SELECT l.id, l.codigo, l.nome, l.origem, l.pos_x, l.pos_y,
                r.data_hora, r.bateria, r.temperatura, r.umidade, r.luminosidade, r.consumo_w, r.alimentacao
           FROM luminarias l
           LEFT JOIN (SELECT luminaria_id, MAX(id) AS ultimo FROM leituras GROUP BY luminaria_id) u
                  ON u.luminaria_id = l.id
           LEFT JOIN leituras r ON r.id = u.ultimo
          WHERE l.ativa = 1
          ORDER BY l.codigo'
    )->fetchAll();

    $alertasPorTorre = [];
    $ativos = $pdo->query(
        "SELECT id, luminaria_id, tipo, nivel, mensagem, criado_em, status FROM alertas
          WHERE status IN ('aberto', 'tratado') ORDER BY id"
    )->fetchAll();
    foreach ($ativos as $a) {
        $alertasPorTorre[$a['luminaria_id']][] = $a;
    }

    $ultimosComandos = [];
    foreach ($pdo->query(
        'SELECT c.luminaria_id, c.acao, c.valor, c.criado_em, c.entregue_em
           FROM comandos c
           JOIN (SELECT luminaria_id, MAX(id) AS ultimo FROM comandos GROUP BY luminaria_id) m ON m.ultimo = c.id'
    )->fetchAll() as $c) {
        $ultimosComandos[$c['luminaria_id']] = [
            'acao' => $c['acao'],
            'valor' => $c['valor'] === null ? null : (int) $c['valor'],
            'criado_em' => $c['criado_em'],
            'entregue' => $c['entregue_em'] !== null,
        ];
    }

    $saida = [];
    foreach ($luminarias as $l) {
        $id = (int) $l['id'];
        $alertas = $alertasPorTorre[$id] ?? [];
        [$estado, $segundos] = estado_da_luminaria($l['data_hora'], $alertas);
        $saida[] = [
            'id' => $id,
            'codigo' => $l['codigo'],
            'nome' => $l['nome'],
            'origem' => $l['origem'],
            'pos_x' => (int) $l['pos_x'],
            'pos_y' => (int) $l['pos_y'],
            'estado' => $estado,
            'segundos_sem_dados' => $segundos,
            'leitura' => $l['data_hora'] === null ? null : [
                'data_hora' => $l['data_hora'],
                'bateria' => para_numero($l['bateria']),
                'temperatura' => para_numero($l['temperatura']),
                'umidade' => para_numero($l['umidade']),
                'luminosidade' => para_numero($l['luminosidade']),
                'consumo_w' => para_numero($l['consumo_w']),
                'alimentacao' => $l['alimentacao'],
            ],
            'alertas' => array_map(fn($a) => [
                'id' => (int) $a['id'], 'tipo' => $a['tipo'], 'nivel' => $a['nivel'],
                'mensagem' => $a['mensagem'], 'status' => $a['status'],
            ], $alertas),
            'ultimo_comando' => $ultimosComandos[$id] ?? null,
        ];
    }
    resposta(['luminarias' => $saida, 'servidor_hora' => agora(), 'limite_offline_s' => LIMITES['segundos_sem_comunicacao']]);
}

if (metodo() !== 'POST') {
    erro('Método não permitido.', 405);
}
exigir_login(['operador']);
$corpo = corpo_json();
$acao = $corpo['acao'] ?? '';

if ($acao === 'mover') {
    $id = (int) ($corpo['id'] ?? 0);
    $x = coordenada($corpo['pos_x'] ?? null, 1000, 'pos_x');
    $y = coordenada($corpo['pos_y'] ?? null, 600, 'pos_y');
    $st = $pdo->prepare('SELECT id FROM luminarias WHERE id = ? AND ativa = 1');
    $st->execute([$id]);
    if (!$st->fetch()) {
        erro('Luminária não encontrada.', 404);
    }
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE luminarias SET pos_x = ?, pos_y = ? WHERE id = ?')->execute([$x, $y, $id]);
    $pdo->prepare('INSERT INTO posicoes (luminaria_id, pos_x, pos_y, alterado_em, alterado_por) VALUES (?, ?, ?, ?, ?)')
        ->execute([$id, $x, $y, agora(), $usuario['id']]);
    $pdo->commit();
    resposta(['ok' => true]);
}

if ($acao === 'criar') {
    $codigo = strtoupper(trim((string) ($corpo['codigo'] ?? '')));
    $nome = trim((string) ($corpo['nome'] ?? ''));
    $origem = $corpo['origem'] ?? 'simulada';
    if (!preg_match('/^[A-Z0-9_-]{2,20}$/', $codigo)) {
        erro('O código deve ter de 2 a 20 letras, números, "-" ou "_".', 422);
    }
    if ($nome === '' || mb_strlen($nome) > 100) {
        erro('Informe um nome de até 100 caracteres.', 422);
    }
    if (!in_array($origem, ['real', 'simulada'], true)) {
        erro('A origem deve ser "real" ou "simulada".', 422);
    }
    $x = coordenada($corpo['pos_x'] ?? 500, 1000, 'pos_x');
    $y = coordenada($corpo['pos_y'] ?? 300, 600, 'pos_y');
    $st = $pdo->prepare('SELECT id FROM luminarias WHERE codigo = ?');
    $st->execute([$codigo]);
    if ($st->fetch()) {
        erro('Já existe uma luminária com esse código.', 409);
    }
    $token = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO luminarias (codigo, nome, origem, token, pos_x, pos_y, ativa, criado_em) VALUES (?, ?, ?, ?, ?, ?, 1, ?)')
        ->execute([$codigo, $nome, $origem, $token, $x, $y, agora()]);
    // O token só é mostrado agora; deve ser copiado para a placa ou o simulador.
    resposta(['ok' => true, 'codigo' => $codigo, 'token' => $token], 201);
}

erro('Ação inválida.', 400);
