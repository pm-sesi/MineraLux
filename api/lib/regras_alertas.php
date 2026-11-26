<?php
// Regras de alerta e estado das luminárias.
//
// Os limites abaixo são uma proposta inicial e devem ser combinados com o orientador
// e, se possível, com o demandante.
declare(strict_types=1);

const LIMITES = [
    'bateria_atencao'          => 20,  // % abaixo do qual há alerta de atenção
    'bateria_critica'          => 10,  // % abaixo do qual o alerta é crítico
    'temperatura_atencao'      => 45,  // °C
    'temperatura_critica'      => 60,  // °C
    'umidade_neblina'          => 85,  // % de umidade a partir da qual há suspeita de neblina
    'luminosidade_neblina'     => 30,  // % de luminosidade (relativa) abaixo da qual há suspeita
    'segundos_sem_comunicacao' => 60,  // tempo sem leituras para considerar a torre sem comunicação
];

function formatar_numero(float $valor): string
{
    return number_format($valor, 1, ',', '.');
}

// Devolve as condições de alerta ativas para uma leitura:
// [tipo => [nivel, mensagem]]. O alerta "sem_comunicacao" não aparece aqui,
// pois é verificado pelo tempo sem leituras.
function condicoes_da_leitura(array $leitura): array
{
    $condicoes = [];
    $lux = $leitura['luminosidade'];
    $temp = $leitura['temperatura'];
    $umid = $leitura['umidade'];
    $bateria = $leitura['bateria'];

    $luxValido = $lux !== null && $lux >= 0 && $lux <= 100;
    $dhtValido = $temp !== null && $umid !== null && $temp >= -40 && $temp <= 80 && $umid >= 0 && $umid <= 100;

    if (!$luxValido) {
        $condicoes['falha_sensor_luz'] = ['critico', 'Falha no sensor de luz: leitura ausente ou fora da faixa.'];
    }
    if (!$dhtValido) {
        $condicoes['falha_sensor_temperatura'] = ['critico', 'Falha no sensor de temperatura e umidade (DHT22): leitura ausente ou fora da faixa.'];
    }
    if ($bateria !== null) {
        if ($bateria < LIMITES['bateria_critica']) {
            $condicoes['bateria_baixa'] = ['critico', 'Bateria crítica: ' . formatar_numero($bateria) . '%.'];
        } elseif ($bateria < LIMITES['bateria_atencao']) {
            $condicoes['bateria_baixa'] = ['atencao', 'Bateria baixa: ' . formatar_numero($bateria) . '%.'];
        }
    }
    if ($dhtValido) {
        if ($temp >= LIMITES['temperatura_critica']) {
            $condicoes['temperatura_alta'] = ['critico', 'Temperatura crítica: ' . formatar_numero($temp) . ' °C.'];
        } elseif ($temp >= LIMITES['temperatura_atencao']) {
            $condicoes['temperatura_alta'] = ['atencao', 'Temperatura alta: ' . formatar_numero($temp) . ' °C.'];
        }
    }
    if ($dhtValido && $luxValido && $umid >= LIMITES['umidade_neblina'] && $lux <= LIMITES['luminosidade_neblina']) {
        $condicoes['baixa_visibilidade'] = ['atencao', 'Possível baixa visibilidade (estimada por umidade alta e luminosidade baixa).'];
    }
    return $condicoes;
}

function alertas_ativos_da_luminaria(PDO $pdo, int $luminariaId): array
{
    $st = $pdo->prepare("SELECT * FROM alertas WHERE luminaria_id = ? AND status IN ('aberto', 'tratado')");
    $st->execute([$luminariaId]);
    $porTipo = [];
    foreach ($st->fetchAll() as $alerta) {
        $porTipo[$alerta['tipo']] = $alerta;
    }
    return $porTipo;
}

function abrir_alerta(PDO $pdo, int $luminariaId, string $tipo, string $nivel, string $mensagem): void
{
    $st = $pdo->prepare(
        "INSERT INTO alertas (luminaria_id, tipo, nivel, mensagem, criado_em, status) VALUES (?, ?, ?, ?, ?, 'aberto')"
    );
    $st->execute([$luminariaId, $tipo, $nivel, $mensagem, agora()]);
}

// Compara as condições da leitura com os alertas ativos: abre os que faltam,
// atualiza o nível dos que mudaram e marca como resolvidos os que deixaram de valer.
// Devolve quantos alertas novos foram abertos.
function sincronizar_alertas(PDO $pdo, int $luminariaId, array $condicoes): int
{
    $ativos = alertas_ativos_da_luminaria($pdo, $luminariaId);
    $novos = 0;

    foreach ($condicoes as $tipo => [$nivel, $mensagem]) {
        if (!isset($ativos[$tipo])) {
            abrir_alerta($pdo, $luminariaId, $tipo, $nivel, $mensagem);
            $novos++;
        } elseif ($ativos[$tipo]['nivel'] !== $nivel) {
            $st = $pdo->prepare('UPDATE alertas SET nivel = ?, mensagem = ? WHERE id = ?');
            $st->execute([$nivel, $mensagem, $ativos[$tipo]['id']]);
        }
    }
    foreach ($ativos as $tipo => $alerta) {
        if (!isset($condicoes[$tipo])) {
            $st = $pdo->prepare("UPDATE alertas SET status = 'resolvido', resolvido_em = ? WHERE id = ?");
            $st->execute([agora(), $alerta['id']]);
        }
    }
    return $novos;
}

// Abre o alerta "sem_comunicacao" para torres ativas que já enviaram leituras
// mas estão há muito tempo em silêncio. Ele é resolvido quando chega a próxima leitura.
function verificar_sem_comunicacao(PDO $pdo): void
{
    $limite = time() - LIMITES['segundos_sem_comunicacao'];
    $linhas = $pdo->query(
        'SELECT l.id, MAX(r.data_hora) AS ultima
           FROM luminarias l
           JOIN leituras r ON r.luminaria_id = l.id
          WHERE l.ativa = 1
          GROUP BY l.id'
    )->fetchAll();

    foreach ($linhas as $linha) {
        if (strtotime($linha['ultima']) >= $limite) {
            continue;
        }
        $id = (int) $linha['id'];
        $ativos = alertas_ativos_da_luminaria($pdo, $id);
        if (!isset($ativos['sem_comunicacao'])) {
            abrir_alerta(
                $pdo,
                $id,
                'sem_comunicacao',
                'critico',
                'Sem comunicação há mais de ' . LIMITES['segundos_sem_comunicacao'] . ' segundos.'
            );
        }
    }
}

// Estado exibido no painel e no mapa.
// Devolve [estado, segundos_sem_dados].
function estado_da_luminaria(?string $ultimaLeitura, array $alertasAtivos): array
{
    if ($ultimaLeitura === null) {
        return ['sem_dados', null];
    }
    $segundos = max(0, time() - strtotime($ultimaLeitura));
    if ($segundos > LIMITES['segundos_sem_comunicacao']) {
        return ['offline', $segundos];
    }
    $temCritico = false;
    $temVisibilidade = false;
    foreach ($alertasAtivos as $alerta) {
        if ($alerta['nivel'] === 'critico') {
            $temCritico = true;
        }
        if ($alerta['tipo'] === 'baixa_visibilidade') {
            $temVisibilidade = true;
        }
    }
    if ($temCritico) {
        return ['falha', $segundos];
    }
    if ($temVisibilidade) {
        return ['baixa_visibilidade', $segundos];
    }
    if ($alertasAtivos) {
        return ['atencao', $segundos];
    }
    return ['ok', $segundos];
}
