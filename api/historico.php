<?php
// Histórico de leituras de uma torre.
//   GET historico.php?luminaria_id=1&periodo=1h|6h|24h|7d
// Devolve no máximo ~200 pontos (média por faixa de tempo) em ordem cronológica.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

exigir_login();
session_write_close();
$pdo = db();

$id = (int) ($_GET['luminaria_id'] ?? 0);
$periodos = ['1h' => 3600, '6h' => 21600, '24h' => 86400, '7d' => 604800];
$periodo = $_GET['periodo'] ?? '1h';
if (!isset($periodos[$periodo])) {
    erro('Período inválido. Use 1h, 6h, 24h ou 7d.', 422);
}
$st = $pdo->prepare('SELECT id, codigo, nome FROM luminarias WHERE id = ?');
$st->execute([$id]);
$lum = $st->fetch();
if (!$lum) {
    erro('Luminária não encontrada.', 404);
}

$inicio = date('Y-m-d H:i:s', time() - $periodos[$periodo]);
$st = $pdo->prepare(
    'SELECT data_hora, bateria, temperatura, umidade, luminosidade, consumo_w, alimentacao
       FROM leituras WHERE luminaria_id = ? AND data_hora >= ? ORDER BY data_hora ASC'
);
$st->execute([$id, $inicio]);
$linhas = $st->fetchAll();

$passo = max(1, (int) ceil(count($linhas) / 200));
$pontos = [];
for ($i = 0; $i < count($linhas); $i += $passo) {
    $grupo = array_slice($linhas, $i, $passo);
    $media = function (string $campo) use ($grupo): ?float {
        $v = array_filter(array_column($grupo, $campo), fn($x) => $x !== null);
        return $v ? round(array_sum($v) / count($v), 2) : null;
    };
    $pontos[] = [
        'data_hora' => $grupo[0]['data_hora'],
        'bateria' => $media('bateria'),
        'temperatura' => $media('temperatura'),
        'umidade' => $media('umidade'),
        'luminosidade' => $media('luminosidade'),
        'consumo_w' => $media('consumo_w'),
    ];
}
$resumo = null;
if ($linhas) {
    $col = fn(string $c) => array_values(array_filter(array_column($linhas, $c), fn($x) => $x !== null));
    $t = $col('temperatura'); $l = $col('luminosidade'); $c = $col('consumo_w');
    $resumo = [
        'leituras' => count($linhas),
        'temperatura_max' => $t ? (float) max($t) : null,
        'temperatura_media' => $t ? round(array_sum($t) / count($t), 1) : null,
        'luminosidade_media' => $l ? round(array_sum($l) / count($l), 1) : null,
        'consumo_medio_w' => $c ? round(array_sum($c) / count($c), 1) : null,
    ];
}
resposta([
    'luminaria' => ['id' => (int) $lum['id'], 'codigo' => $lum['codigo'], 'nome' => $lum['nome']],
    'periodo' => $periodo, 'pontos' => $pontos, 'resumo' => $resumo,
]);
