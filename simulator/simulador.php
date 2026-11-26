<?php
// Simulador das torres de iluminação (T02 a T06).
// Envia leituras para api/leituras.php como se fossem placas reais e obedece aos
// comandos remotos (ligar, desligar, dimerizar).
//
// Uso (no terminal, dentro da pasta do projeto):
//   php simulator/simulador.php                                  # envia a cada 5 s, sem parar
//   php simulator/simulador.php --url=http://localhost/mineralux/api/leituras.php
//   php simulator/simulador.php --intervalo=2 --ciclos=30        # 30 envios de 2 s
//   php simulator/simulador.php --cenario=neblina                # T03 entra em neblina
//   php simulator/simulador.php --cenario=bateria                # T04 com bateria quase no fim
//   php simulator/simulador.php --cenario=sensor                 # T05 com sensor DHT22 falhando
//   php simulator/simulador.php --cenario=queda                  # T06 para de enviar (sem comunicação)
//
// Parar: Ctrl+C. Para mostrar "sem comunicação" na banca, use --cenario=queda.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Execute este script pelo terminal: php simulator/simulador.php\n");
}

date_default_timezone_set('America/Sao_Paulo');
$opcoes = getopt('', ['url::', 'intervalo::', 'ciclos::', 'cenario::']);
$url = $opcoes['url'] ?? 'http://localhost/mineralux/api/leituras.php';
$intervalo = max(1, (int) ($opcoes['intervalo'] ?? 5));
$ciclos = (int) ($opcoes['ciclos'] ?? 0); // 0 = sem limite
$cenario = $opcoes['cenario'] ?? '';
$torres = require __DIR__ . '/torres.php';

function limitar(float $v, float $min, float $max): float
{
    return max($min, min($max, $v));
}

function aleatorio(float $min, float $max): float
{
    return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
}

// Estado inicial de cada torre.
$estado = [];
foreach ($torres as $codigo => $token) {
    $estado[$codigo] = [
        'token' => $token,
        'bateria' => aleatorio(55, 95),
        'temperatura' => aleatorio(24, 33),
        'umidade' => aleatorio(40, 65),
        'luminosidade' => aleatorio(55, 90),
        'ligada' => true,
        'brilho' => 100,
    ];
}
// Cenários de demonstração.
if ($cenario === 'neblina' && isset($estado['T03'])) {
    $estado['T03']['umidade'] = 93;
    $estado['T03']['luminosidade'] = 12;
}
if ($cenario === 'bateria' && isset($estado['T04'])) {
    $estado['T04']['bateria'] = 15;
}

function enviar(string $url, array $dados): ?array
{
    $contexto = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n",
        'content' => json_encode($dados),
        'timeout' => 5,
        'ignore_errors' => true,
    ]]);
    $resp = @file_get_contents($url, false, $contexto);
    if ($resp === false) {
        return null;
    }
    $json = json_decode($resp, true);
    return is_array($json) ? $json : null;
}

echo "Simulador MineraLux enviando para $url a cada {$intervalo}s (Ctrl+C para parar)\n";
$n = 0;
while ($ciclos === 0 || $n < $ciclos) {
    $n++;
    foreach ($estado as $codigo => &$t) {
        // T06 no cenário "queda" fica em silêncio depois de alguns ciclos.
        if ($cenario === 'queda' && $codigo === 'T06' && $n > 3) {
            continue;
        }
        $hora = (int) date('G');
        $sol = ($hora >= 6 && $hora < 18) ? 1 : 0;
        $consumo = $t['ligada'] ? 12.0 * $t['brilho'] / 100 : 0.5;
        $alimentacao = ($sol && $t['luminosidade'] > 40) ? 'solar' : 'bateria';

        // Evolução simples: caminhada aleatória e bateria carregando ao sol ou descarregando.
        $t['temperatura'] = limitar($t['temperatura'] + aleatorio(-0.4, 0.4), 15, 42);
        if (!($cenario === 'neblina' && $codigo === 'T03')) {
            $t['umidade'] = limitar($t['umidade'] + aleatorio(-1.5, 1.5), 30, 80);
            $t['luminosidade'] = limitar($t['luminosidade'] + aleatorio(-4, 4), 45, 95);
        }
        $t['bateria'] = limitar($t['bateria'] + ($alimentacao === 'solar' ? 0.15 : -0.1) - $consumo * 0.005, 3, 100);

        $dados = [
            'device_id' => $codigo,
            'token' => $t['token'],
            'bateria' => round($t['bateria'], 1),
            'temperatura' => round($t['temperatura'], 1),
            'umidade' => round($t['umidade'], 1),
            'luminosidade' => round($t['luminosidade'], 1),
            'consumo_w' => round($consumo, 1),
            'alimentacao' => $alimentacao,
        ];
        if ($cenario === 'sensor' && $codigo === 'T05') {
            $dados['temperatura'] = null;
            $dados['umidade'] = null;
        }

        $resp = enviar($url, $dados);
        if ($resp === null || isset($resp['erro'])) {
            echo "[$n] $codigo ERRO: " . ($resp['erro'] ?? 'sem resposta do servidor') . "\n";
            continue;
        }
        $comando = $resp['comando'] ?? null;
        if (is_array($comando)) {
            if ($comando['acao'] === 'ligar') {
                $t['ligada'] = true;
                $t['brilho'] = 100;
            } elseif ($comando['acao'] === 'desligar') {
                $t['ligada'] = false;
            } elseif ($comando['acao'] === 'dimerizar') {
                $t['ligada'] = ((int) $comando['valor']) > 0;
                $t['brilho'] = (int) $comando['valor'];
            }
            echo "[$n] $codigo recebeu comando: {$comando['acao']}" . ($comando['valor'] !== null ? " ({$comando['valor']})" : '') . "\n";
        }
        if (($resp['alertas_novos'] ?? 0) > 0) {
            echo "[$n] $codigo abriu {$resp['alertas_novos']} alerta(s)\n";
        }
    }
    unset($t);
    if ($n === 1 || $n % 12 === 0) {
        echo "[$n] ciclo enviado (" . date('H:i:s') . ")\n";
    }
    if ($ciclos === 0 || $n < $ciclos) {
        sleep($intervalo);
    }
}
echo "Simulação encerrada.\n";
