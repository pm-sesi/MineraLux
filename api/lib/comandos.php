<?php
// Fila de comandos remotos para as placas.
declare(strict_types=1);

const ACOES_COMANDO = ['ligar', 'desligar', 'dimerizar'];

// Entrega o comando pendente mais antigo da luminária (se houver) e o marca como entregue.
// Devolve ['acao' => ..., 'valor' => ...] ou null.
function entregar_comando_pendente(PDO $pdo, int $luminariaId): ?array
{
    $st = $pdo->prepare(
        'SELECT id, acao, valor FROM comandos
          WHERE luminaria_id = ? AND entregue_em IS NULL
          ORDER BY id ASC LIMIT 1'
    );
    $st->execute([$luminariaId]);
    $comando = $st->fetch();
    if (!$comando) {
        return null;
    }
    // Só entrega se ninguém pegou o comando no meio tempo.
    $up = $pdo->prepare('UPDATE comandos SET entregue_em = ? WHERE id = ? AND entregue_em IS NULL');
    $up->execute([agora(), $comando['id']]);
    if ($up->rowCount() === 0) {
        return null;
    }
    return [
        'acao' => $comando['acao'],
        'valor' => $comando['valor'] === null ? null : (int) $comando['valor'],
    ];
}
