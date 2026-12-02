<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.movimentacoes/saidas-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/estoque/movimentacoes/saidas-estoque.php';
$erro = '';
$resultado = is_scalar($_GET['resultado'] ?? null) ? (string) $_GET['resultado'] : '';

$textoPost = static fn (string $k): string => is_scalar($_POST[$k] ?? null) ? trim((string) $_POST[$k]) : '';
$parseDecimal = static function (string $val): ?float {
    $v = trim($val);
    if ($v === '') {
        return null;
    }
    $norm = str_contains($v, ',') ? str_replace([' ', '.', ','], ['', '', '.'], $v) : str_replace(' ', '', $v);
    if (!is_numeric($norm)) {
        return null;
    }
    $num = (float) $norm;
    return $num < 0 ? null : round($num, 3);
};
$formatarQtd = static function ($num): string {
    $f = (float) $num;
    if (abs($f - round($f)) < 0.0005) {
        return number_format($f, 0, ',', '.');
    }
    return rtrim(rtrim(number_format($f, 3, ',', '.'), '0'), ',');
};
$formatarAuditoria = static function ($id, $nome, $data): string {
    if ($id === null || $nome === null || $data === null) {
        return '—';
    }
    $ts = strtotime((string) $data);
    return $ts === false ? '—' : (int) $id . ' - ' . $nome . ' - ' . date('d/m/Y H:i', $ts);
};
$validarDataHoraSql = static function (string $v): string {
    $v = trim(str_replace('T', ' ', $v));
    if ($v === '') {
        return date('Y-m-d H:i:s');
    }
    if (strlen($v) === 16) {
        $v .= ':00';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $v);
    if ($dt === false || $dt->format('Y-m-d H:i:s') !== $v) {
        throw new InvalidArgumentException('Data e hora da saída inválidas.');
    }
    return $v;
};

// Impressão de Comprovante de Saída / Requisição (GET ?comprovante=ID)
$idComprovante = is_scalar($_GET['comprovante'] ?? null) ? filter_var($_GET['comprovante'], FILTER_VALIDATE_INT) : false;
if ($idComprovante && $idComprovante > 0) {
    $stDoc = $pdo->prepare(
        'SELECT m.*,
                col.nomeCompleto AS nomeColaborador,
                ac.nomeCompleto AS nomeAcolhido,
                uc.nomeCompleto AS criadoPorNome
         FROM tbMovimentacaoEstoque m
         LEFT JOIN tbColaborador col ON col.idColaborador = m.idColaboradorResponsavel
         LEFT JOIN tbAcolhido ac ON ac.idAcolhido = m.idAcolhido
         INNER JOIN tbUsuario uc ON uc.idUsuario = m.idUsuarioCriacao
         WHERE m.idMovimentacaoEstoque = :id AND m.tipoMovimentacao = \'Saída\'
         LIMIT 1'
    );
    $stDoc->execute(['id' => $idComprovante]);
    $movDoc = $stDoc->fetch(PDO::FETCH_ASSOC);
    if (!$movDoc) {
        http_response_code(404);
        exit('Saída de estoque não encontrada.');
    }
    $stItensDoc = $pdo->prepare(
        'SELECT mi.*, i.nomeItem, i.unidadeMedida, i.dosagemConcentracao, c.nomeCategoria,
                lt.numeroLote, lt.dataValidade
         FROM tbMovimentacaoEstoqueItem mi
         INNER JOIN tbItemEstoque i ON i.idItemEstoque = mi.idItemEstoque
         INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
         LEFT JOIN tbLoteEstoque lt ON lt.idLoteEstoque = mi.idLoteEstoque
         WHERE mi.idMovimentacaoEstoque = :id
         ORDER BY mi.idMovimentacaoItem ASC'
    );
    $stItensDoc->execute(['id' => $idComprovante]);
    $itensDoc = $stItensDoc->fetchAll(PDO::FETCH_ASSOC);
    $inst = $pdo->query('SELECT nomeFantasia, razaoSocial FROM tbInformacoesInstituicao WHERE idInformacoes = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $nomeInst = trim((string) ($inst['nomeFantasia'] ?? '')) ?: trim((string) ($inst['razaoSocial'] ?? '')) ?: 'Sistema Elo';
    $destinoTexto = trim((string) ($movDoc['nomeAcolhido'] ? ('Acolhido: ' . $movDoc['nomeAcolhido']) : ($movDoc['origemDestino'] ?: 'Consumo interno')));
    ?>
    <!DOCTYPE html>
    <html lang="pt-br">
    <head>
        <meta charset="UTF-8">
        <title>Comprovante de Saída #<?php echo (int) $movDoc['idMovimentacaoEstoque']; ?></title>
        <style>
            @page { size: A4 portrait; margin: 12mm; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { font-family: Arial, sans-serif; font-size: 10pt; color: #111827; margin: 0; padding: 16px; background: #f3f4f6; }
            .no-print { max-width: 780px; margin: 0 auto 12px; display: flex; justify-content: flex-end; }
            .btn { background: #007c89; color: #fff; border: 0; padding: 8px 16px; border-radius: 6px; font-weight: bold; cursor: pointer; }
            .sheet { max-width: 780px; margin: 0 auto; background: #fff; border: 1px solid #d1d5db; padding: 24px; }
            .head { border-bottom: 2px solid #007c89; padding-bottom: 10px; margin-bottom: 14px; display: flex; justify-content: space-between; gap: 16px; }
            .kicker { font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: #007c89; margin: 0 0 4px; }
            h1 { font-size: 16pt; margin: 0; text-transform: uppercase; }
            .meta { font-size: 8.5pt; color: #4b5563; text-align: right; line-height: 1.5; }
            .box { background: #f9fafb; border: 1px solid #e5e7eb; padding: 10px 12px; margin-bottom: 14px; font-size: 9pt; display: grid; grid-template-columns: 1fr 1fr; gap: 6px 16px; }
            table { width: 100%; border-collapse: collapse; font-size: 9pt; }
            th { background: #1e293b; color: #fff; text-align: left; padding: 6px 8px; border: 1px solid #1e293b; }
            td { padding: 6px 8px; border: 1px solid #cbd5e1; }
            .num { text-align: right; }
            .signs { margin-top: 42px; display: grid; grid-template-columns: 1fr 1fr; gap: 40px; text-align: center; font-size: 8.5pt; color: #4b5563; }
            .sign-line { border-top: 1px solid #475569; padding-top: 6px; }
            @media print { body { background: #fff; padding: 0; } .no-print { display: none !important; } .sheet { border: 0; padding: 0; max-width: none; } }
        </style>
    </head>
    <body>
        <div class="no-print"><button class="btn" onclick="window.print()">Imprimir requisição</button></div>
        <div class="sheet">
            <div class="head">
                <div>
                    <p class="kicker">Sistema Elo · Módulo Estoque</p>
                    <h1>Requisição / Saída #<?php echo (int) $movDoc['idMovimentacaoEstoque']; ?></h1>
                    <p style="margin: 4px 0 0; font-size: 9pt; color: #374151;"><strong><?php echo appEscape($nomeInst); ?></strong></p>
                </div>
                <div class="meta">
                    <div><strong>Finalidade:</strong> <?php echo appEscape((string) $movDoc['subtipoMovimentacao']); ?></div>
                    <div><strong>Data:</strong> <?php echo appEscape(date('d/m/Y H:i', strtotime((string) $movDoc['dataMovimentacao']))); ?></div>
                    <div><strong>Situação:</strong> <?php echo appEscape((string) $movDoc['statusMovimentacao']); ?></div>
                </div>
            </div>
            <div class="box">
                <div><strong>Destino / Setor / Acolhido:</strong> <?php echo appEscape($destinoTexto); ?></div>
                <div><strong>Nº Requisição:</strong> <?php echo appEscape((string) ($movDoc['numeroDocumento'] ?: '—')); ?></div>
                <div><strong>Solicitante / Retirante:</strong> <?php echo appEscape((string) ($movDoc['nomeColaborador'] ?: 'Não especificado')); ?></div>
                <div><strong>Liberado por:</strong> <?php echo appEscape((string) $movDoc['criadoPorNome']); ?></div>
                <?php if (!empty($movDoc['observacoes'])): ?>
                    <div style="grid-column: 1 / -1;"><strong>Observações:</strong> <?php echo appEscape((string) $movDoc['observacoes']); ?></div>
                <?php endif; ?>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Lote (FEFO)</th>
                        <th>Validade</th>
                        <th class="num">Baixado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($itensDoc as $itd): ?>
                        <tr>
                            <td>
                                <strong><?php echo appEscape((string) $itd['nomeItem']); ?></strong>
                                <?php if (!empty($itd['dosagemConcentracao'])): ?> (<?php echo appEscape((string) $itd['dosagemConcentracao']); ?>)<?php endif; ?>
                                <div style="font-size: 7.5pt; color: #6b7280;"><?php echo appEscape((string) $itd['nomeCategoria']); ?></div>
                            </td>
                            <td><?php echo appEscape((string) ($itd['numeroLote'] ?: '—')); ?></td>
                            <td><?php echo !empty($itd['dataValidade']) ? appEscape(date('d/m/Y', strtotime((string) $itd['dataValidade']))) : '—'; ?></td>
                            <td class="num"><strong>-<?php echo appEscape($formatarQtd($itd['quantidadeBase']) . ' ' . $itd['unidadeMedida']); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="signs">
                <div class="sign-line">Responsável pela liberação (Estoque)<br><?php echo appEscape((string) $movDoc['criadoPorNome']); ?></div>
                <div class="sign-line">Solicitante / Recebedor<br><?php echo appEscape((string) ($movDoc['nomeColaborador'] ?: $destinoTexto)); ?></div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$subtiposSaida = [
    'Consumo Interno',
    'Dispensação / Acolhido',
    'Transferência',
    'Perda / Avaria',
    'Vencimento / Descarte',
    'Outro',
];
$acolhidosAtivoMod = appModuleEnabled('gestao-acolhidos');
$formEnviado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acao = $textoPost('acao');

    try {
        if ($acao === 'salvar') {
            $formEnviado = true;
            $subtipo = $textoPost('subtipoMovimentacao');
            $dataMov = $validarDataHoraSql($textoPost('dataMovimentacao'));
            $numeroDocumento = $textoPost('numeroDocumento');
            $origemDestino = $textoPost('origemDestino');
            $idAcolhidoRaw = $acolhidosAtivoMod ? $textoPost('idAcolhido') : '';
            $idAcolhido = $idAcolhidoRaw !== '' ? filter_var($idAcolhidoRaw, FILTER_VALIDATE_INT) : null;
            $idColabRaw = $textoPost('idColaboradorResponsavel');
            $idColab = $idColabRaw !== '' ? filter_var($idColabRaw, FILTER_VALIDATE_INT) : null;
            $observacoes = $textoPost('observacoes');

            if (!in_array($subtipo, $subtiposSaida, true)) {
                throw new InvalidArgumentException('Selecione uma finalidade de saída válida.');
            }
            if (($idAcolhidoRaw !== '' && (!$idAcolhido || $idAcolhido < 1))
                || ($idColabRaw !== '' && (!$idColab || $idColab < 1))
                || mb_strlen($numeroDocumento, 'UTF-8') > 60
                || mb_strlen($origemDestino, 'UTF-8') > 160
                || mb_strlen($observacoes, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Confira os dados do cabeçalho da saída.');
            }
            if ($subtipo !== 'Dispensação / Acolhido') {
                $idAcolhido = null;
            }

            $itemIds = $_POST['itemId'] ?? [];
            $modosUn = $_POST['modoUnidade'] ?? [];
            $qtds = $_POST['quantidade'] ?? [];
            $loteIds = $_POST['loteId'] ?? [];

            if (!is_array($itemIds) || !is_array($qtds) || count($itemIds) === 0) {
                throw new InvalidArgumentException('Adicione pelo menos um item para registrar a saída.');
            }

            $linhas = [];
            foreach ($itemIds as $idx => $rawItemId) {
                $idIt = is_scalar($rawItemId) ? filter_var($rawItemId, FILTER_VALIDATE_INT) : false;
                $qtdRaw = is_scalar($qtds[$idx] ?? null) ? trim((string) $qtds[$idx]) : '';
                if ((!$idIt || $idIt < 1) && $qtdRaw === '') {
                    continue;
                }
                if (!$idIt || $idIt < 1) {
                    throw new InvalidArgumentException('Selecione um item válido na linha ' . ($idx + 1) . '.');
                }
                $qtdInf = $parseDecimal($qtdRaw);
                if ($qtdInf === null || $qtdInf <= 0) {
                    throw new InvalidArgumentException('Informe uma quantidade maior que zero na linha ' . ($idx + 1) . '.');
                }
                $modo = is_scalar($modosUn[$idx] ?? null) ? trim((string) $modosUn[$idx]) : 'base';
                $loteRaw = is_scalar($loteIds[$idx] ?? null) ? trim((string) $loteIds[$idx]) : '';
                $idLote = $loteRaw !== '' ? filter_var($loteRaw, FILTER_VALIDATE_INT) : null;
                if ($loteRaw !== '' && (!$idLote || $idLote < 1)) {
                    throw new InvalidArgumentException('Lote inválido na linha ' . ($idx + 1) . '.');
                }
                $linhas[] = [
                    'linha' => $idx + 1,
                    'idItemEstoque' => (int) $idIt,
                    'modoUnidade' => $modo === 'embalagem' ? 'embalagem' : 'base',
                    'quantidadeInformada' => $qtdInf,
                    'idLoteEspecifico' => $idLote ? (int) $idLote : null,
                ];
            }

            if (!$linhas) {
                throw new InvalidArgumentException('Adicione pelo menos um item válido para registrar a saída.');
            }

            $pdo->beginTransaction();

            $insMov = $pdo->prepare(
                'INSERT INTO tbMovimentacaoEstoque
                    (tipoMovimentacao, subtipoMovimentacao, dataMovimentacao, numeroDocumento,
                     origemDestino, idAcolhido, idColaboradorResponsavel,
                     observacoes, statusMovimentacao, idUsuarioCriacao)
                 VALUES
                    (\'Saída\', :subtipo, :dataMov, :doc,
                     :destino, :idAcolhido, :idColab,
                     :obs, \'Concluída\', :uid)'
            );
            $insMov->execute([
                'subtipo' => $subtipo,
                'dataMov' => $dataMov,
                'doc' => $numeroDocumento !== '' ? $numeroDocumento : null,
                'destino' => $origemDestino !== '' ? $origemDestino : null,
                'idAcolhido' => $idAcolhido ? (int) $idAcolhido : null,
                'idColab' => $idColab ? (int) $idColab : null,
                'obs' => $observacoes !== '' ? $observacoes : null,
                'uid' => (int) $usuarioAtual['idUsuario'],
            ]);
            $idMov = (int) $pdo->lastInsertId();

            $stLockItem = $pdo->prepare(
                'SELECT idItemEstoque, nomeItem, unidadeMedida, unidadeEmbalagem, fatorConversao, quantidadeAtual, ativo
                 FROM tbItemEstoque
                 WHERE idItemEstoque = :id
                 FOR UPDATE'
            );
            $stUpdItem = $pdo->prepare(
                'UPDATE tbItemEstoque
                 SET quantidadeAtual = :saldo, idUsuarioAlteracao = :uid
                 WHERE idItemEstoque = :id'
            );
            $stLockLoteEsp = $pdo->prepare(
                'SELECT idLoteEstoque, idItemEstoque, numeroLote, quantidadeAtual
                 FROM tbLoteEstoque
                 WHERE idLoteEstoque = :id
                 FOR UPDATE'
            );
            $stLotesFefo = $pdo->prepare(
                'SELECT idLoteEstoque, numeroLote, dataValidade, quantidadeAtual
                 FROM tbLoteEstoque
                 WHERE idItemEstoque = :item AND quantidadeAtual > 0
                 ORDER BY (dataValidade IS NULL) ASC, dataValidade ASC, idLoteEstoque ASC
                 FOR UPDATE'
            );
            $stUpdLote = $pdo->prepare(
                'UPDATE tbLoteEstoque
                 SET quantidadeAtual = :qtd, idUsuarioAlteracao = :uid
                 WHERE idLoteEstoque = :id'
            );
            $stInsMovItem = $pdo->prepare(
                'INSERT INTO tbMovimentacaoEstoqueItem
                    (idMovimentacaoEstoque, idItemEstoque, idLoteEstoque, unidadeInformada, fatorAplicado,
                     quantidadeInformada, quantidadeBase, direcaoAjuste, saldoAnterior, saldoPosterior)
                 VALUES
                    (:mov, :item, :lote, :unInf, :fator,
                     :qtdInf, :qtdBase, \'Saída\', :sAnt, :sPos)'
            );

            foreach ($linhas as $ln) {
                $stLockItem->execute(['id' => $ln['idItemEstoque']]);
                $itRow = $stLockItem->fetch(PDO::FETCH_ASSOC);
                if (!$itRow || (int) $itRow['ativo'] !== 1) {
                    throw new InvalidArgumentException('O item da linha ' . $ln['linha'] . ' não existe ou está inativo.');
                }

                $unBase = (string) $itRow['unidadeMedida'];
                $unEmb = trim((string) ($itRow['unidadeEmbalagem'] ?? ''));
                $fatorDb = (float) ($itRow['fatorConversao'] ?? 1);

                if ($ln['modoUnidade'] === 'embalagem' && $unEmb !== '' && $fatorDb > 0) {
                    $unInformada = $unEmb;
                    $fatorAplicado = $fatorDb;
                } else {
                    $unInformada = $unBase;
                    $fatorAplicado = 1.0;
                }

                $qtdBaseTotal = round($ln['quantidadeInformada'] * $fatorAplicado, 3);
                $saldoAtualItem = (float) $itRow['quantidadeAtual'];
                if ($qtdBaseTotal > $saldoAtualItem + 0.0001) {
                    throw new InvalidArgumentException(
                        'Saldo insuficiente para "' . $itRow['nomeItem'] . '" (linha ' . $ln['linha']
                        . '). Disponível: ' . $formatarQtd($saldoAtualItem) . ' ' . $unBase . '.'
                    );
                }

                $saldoCursor = $saldoAtualItem;

                if ($ln['idLoteEspecifico'] !== null) {
                    // Baixa direta do lote escolhido manualmente
                    $stLockLoteEsp->execute(['id' => $ln['idLoteEspecifico']]);
                    $loteEsp = $stLockLoteEsp->fetch(PDO::FETCH_ASSOC);
                    if (!$loteEsp || (int) $loteEsp['idItemEstoque'] !== (int) $itRow['idItemEstoque']) {
                        throw new InvalidArgumentException('O lote selecionado na linha ' . $ln['linha'] . ' não pertence a este item.');
                    }
                    if ($qtdBaseTotal > (float) $loteEsp['quantidadeAtual'] + 0.0001) {
                        throw new InvalidArgumentException(
                            'Saldo insuficiente no lote "' . $loteEsp['numeroLote'] . '" (disponível: '
                            . $formatarQtd($loteEsp['quantidadeAtual']) . ' ' . $unBase . ').'
                        );
                    }
                    $stUpdLote->execute([
                        'qtd' => max(0.0, round((float) $loteEsp['quantidadeAtual'] - $qtdBaseTotal, 3)),
                        'uid' => (int) $usuarioAtual['idUsuario'],
                        'id' => (int) $loteEsp['idLoteEstoque'],
                    ]);
                    $saldoPos = max(0.0, round($saldoCursor - $qtdBaseTotal, 3));
                    $stInsMovItem->execute([
                        'mov' => $idMov,
                        'item' => (int) $itRow['idItemEstoque'],
                        'lote' => (int) $loteEsp['idLoteEstoque'],
                        'unInf' => $unInformada,
                        'fator' => $fatorAplicado,
                        'qtdInf' => $ln['quantidadeInformada'],
                        'qtdBase' => $qtdBaseTotal,
                        'sAnt' => $saldoCursor,
                        'sPos' => $saldoPos,
                    ]);
                    $saldoCursor = $saldoPos;
                } else {
                    // Baixa automática FEFO (vence primeiro)
                    $stLotesFefo->execute(['item' => (int) $itRow['idItemEstoque']]);
                    $lotesDisponiveis = $stLotesFefo->fetchAll(PDO::FETCH_ASSOC);
                    $restante = $qtdBaseTotal;

                    foreach ($lotesDisponiveis as $lt) {
                        if ($restante <= 0.0001) {
                            break;
                        }
                        $dispLote = (float) $lt['quantidadeAtual'];
                        $consumoLote = min($restante, $dispLote);
                        $stUpdLote->execute([
                            'qtd' => max(0.0, round($dispLote - $consumoLote, 3)),
                            'uid' => (int) $usuarioAtual['idUsuario'],
                            'id' => (int) $lt['idLoteEstoque'],
                        ]);
                        $saldoPos = max(0.0, round($saldoCursor - $consumoLote, 3));
                        $qtdInfProp = $fatorAplicado > 0 ? round($consumoLote / $fatorAplicado, 3) : $consumoLote;
                        $stInsMovItem->execute([
                            'mov' => $idMov,
                            'item' => (int) $itRow['idItemEstoque'],
                            'lote' => (int) $lt['idLoteEstoque'],
                            'unInf' => $unInformada,
                            'fator' => $fatorAplicado,
                            'qtdInf' => $qtdInfProp,
                            'qtdBase' => $consumoLote,
                            'sAnt' => $saldoCursor,
                            'sPos' => $saldoPos,
                        ]);
                        $saldoCursor = $saldoPos;
                        $restante = round($restante - $consumoLote, 3);
                    }

                    // Saldo sem lote vinculado (itens que não controlam lote/validade)
                    if ($restante > 0.0001) {
                        $saldoPos = max(0.0, round($saldoCursor - $restante, 3));
                        $qtdInfProp = $fatorAplicado > 0 ? round($restante / $fatorAplicado, 3) : $restante;
                        $stInsMovItem->execute([
                            'mov' => $idMov,
                            'item' => (int) $itRow['idItemEstoque'],
                            'lote' => null,
                            'unInf' => $unInformada,
                            'fator' => $fatorAplicado,
                            'qtdInf' => $qtdInfProp,
                            'qtdBase' => $restante,
                            'sAnt' => $saldoCursor,
                            'sPos' => $saldoPos,
                        ]);
                        $saldoCursor = $saldoPos;
                    }
                }

                $stUpdItem->execute([
                    'saldo' => $saldoCursor,
                    'uid' => (int) $usuarioAtual['idUsuario'],
                    'id' => (int) $itRow['idItemEstoque'],
                ]);
            }

            $pdo->commit();

            appRegistrarAuditoria(
                'estoque',
                'criar',
                'Saída de estoque #' . $idMov . ' (' . $subtipo . ') registrada com ' . count($linhas) . ' item(ns).',
                'tbMovimentacaoEstoque',
                $idMov,
                ['subtipo' => $subtipo, 'itens' => count($linhas)],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('saidas-estoque.php?resultado=criada#pesquisa'));
            exit;
        }

        if ($acao === 'cancelar') {
            $idMov = filter_var($textoPost('idMovimentacaoEstoque'), FILTER_VALIDATE_INT);
            $motivo = $textoPost('motivoCancelamento');
            if (!$idMov || $idMov < 1) {
                throw new InvalidArgumentException('Movimentação inválida.');
            }
            if ($motivo === '' || mb_strlen($motivo, 'UTF-8') > 255) {
                throw new InvalidArgumentException('Informe o motivo do estorno (até 255 caracteres).');
            }

            $pdo->beginTransaction();
            $stMov = $pdo->prepare(
                'SELECT idMovimentacaoEstoque, statusMovimentacao
                 FROM tbMovimentacaoEstoque
                 WHERE idMovimentacaoEstoque = :id AND tipoMovimentacao = \'Saída\'
                 FOR UPDATE'
            );
            $stMov->execute(['id' => $idMov]);
            $mov = $stMov->fetch(PDO::FETCH_ASSOC);
            if (!$mov) {
                throw new InvalidArgumentException('Saída não encontrada.');
            }
            if ($mov['statusMovimentacao'] !== 'Concluída') {
                throw new InvalidArgumentException('Esta saída já foi estornada anteriormente.');
            }

            $stIts = $pdo->prepare(
                'SELECT idItemEstoque, idLoteEstoque, quantidadeBase
                 FROM tbMovimentacaoEstoqueItem
                 WHERE idMovimentacaoEstoque = :id'
            );
            $stIts->execute(['id' => $idMov]);
            $itsMov = $stIts->fetchAll(PDO::FETCH_ASSOC);

            $stLockItem = $pdo->prepare('SELECT idItemEstoque, quantidadeAtual FROM tbItemEstoque WHERE idItemEstoque = :id FOR UPDATE');
            $stUpdItem = $pdo->prepare('UPDATE tbItemEstoque SET quantidadeAtual = :saldo, idUsuarioAlteracao = :uid WHERE idItemEstoque = :id');
            $stLockLote = $pdo->prepare('SELECT idLoteEstoque, quantidadeAtual FROM tbLoteEstoque WHERE idLoteEstoque = :id FOR UPDATE');
            $stUpdLote = $pdo->prepare('UPDATE tbLoteEstoque SET quantidadeAtual = :qtd, idUsuarioAlteracao = :uid WHERE idLoteEstoque = :id');

            foreach ($itsMov as $im) {
                $qtdDev = (float) $im['quantidadeBase'];
                $stLockItem->execute(['id' => (int) $im['idItemEstoque']]);
                if ($itRow = $stLockItem->fetch(PDO::FETCH_ASSOC)) {
                    $stUpdItem->execute([
                        'saldo' => round((float) $itRow['quantidadeAtual'] + $qtdDev, 3),
                        'uid' => (int) $usuarioAtual['idUsuario'],
                        'id' => (int) $im['idItemEstoque'],
                    ]);
                }
                if (!empty($im['idLoteEstoque'])) {
                    $stLockLote->execute(['id' => (int) $im['idLoteEstoque']]);
                    if ($ltRow = $stLockLote->fetch(PDO::FETCH_ASSOC)) {
                        $stUpdLote->execute([
                            'qtd' => round((float) $ltRow['quantidadeAtual'] + $qtdDev, 3),
                            'uid' => (int) $usuarioAtual['idUsuario'],
                            'id' => (int) $im['idLoteEstoque'],
                        ]);
                    }
                }
            }

            $updCancel = $pdo->prepare(
                'UPDATE tbMovimentacaoEstoque
                 SET statusMovimentacao = \'Cancelada\',
                     motivoCancelamento = :motivo,
                     canceladoPor = :uid,
                     canceladoEm = NOW(),
                     idUsuarioAlteracao = :uid2
                 WHERE idMovimentacaoEstoque = :id'
            );
            $updCancel->execute([
                'motivo' => $motivo,
                'uid' => (int) $usuarioAtual['idUsuario'],
                'uid2' => (int) $usuarioAtual['idUsuario'],
                'id' => $idMov,
            ]);
            $pdo->commit();

            appRegistrarAuditoria(
                'estoque',
                'editar',
                'Saída de estoque #' . $idMov . ' estornada (saldo devolvido). Motivo: ' . $motivo,
                'tbMovimentacaoEstoque',
                $idMov,
                ['motivo' => $motivo],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('saidas-estoque.php?resultado=estornada#pesquisa'));
            exit;
        }

        throw new InvalidArgumentException('Ação inválida.');
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $erro = $e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Falha em saídas de estoque: ' . $e->getMessage());
        $erro = 'Não foi possível concluir a saída de estoque.';
    }
}

// Itens com saldo positivo + lotes ativos para FEFO no front
$itensComSaldo = $pdo->query(
    'SELECT i.idItemEstoque, i.nomeItem, i.codigoBarras, i.dosagemConcentracao, i.unidadeMedida,
            i.unidadeEmbalagem, i.fatorConversao, i.quantidadeAtual,
            c.nomeCategoria
     FROM tbItemEstoque i
     INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
     WHERE i.ativo = 1 AND i.quantidadeAtual > 0
     ORDER BY i.nomeItem ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$lotesAtivosRows = $pdo->query(
    'SELECT idLoteEstoque, idItemEstoque, numeroLote, dataValidade, quantidadeAtual
     FROM tbLoteEstoque
     WHERE quantidadeAtual > 0
     ORDER BY (dataValidade IS NULL) ASC, dataValidade ASC, idLoteEstoque ASC'
)->fetchAll(PDO::FETCH_ASSOC);
$lotesPorItem = [];
$hojeIso = date('Y-m-d');
foreach ($lotesAtivosRows as $lr) {
    $val = $lr['dataValidade'] ? (string) $lr['dataValidade'] : null;
    $vencido = $val !== null && $val < $hojeIso;
    $lotesPorItem[(int) $lr['idItemEstoque']][] = [
        'id' => (int) $lr['idLoteEstoque'],
        'numero' => (string) $lr['numeroLote'],
        'validade' => $val !== null ? date('d/m/Y', strtotime($val)) : 'Sem validade',
        'vencido' => $vencido,
        'saldo' => (float) $lr['quantidadeAtual'],
    ];
}

$colaboradoresAtivos = $pdo->query(
    'SELECT idColaborador, nomeCompleto, cargoFuncao FROM tbColaborador WHERE ativo = 1 ORDER BY nomeCompleto ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$acolhidosAtivos = $acolhidosAtivoMod
    ? $pdo->query(
        'SELECT DISTINCT ac.idAcolhido, ac.nomeCompleto
         FROM tbAcolhimento a
         INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
         WHERE a.dataSaida IS NULL
         ORDER BY ac.nomeCompleto ASC'
    )->fetchAll(PDO::FETCH_ASSOC)
    : [];

$saidas = $pdo->query(
    'SELECT m.*,
            col.nomeCompleto AS nomeColaborador,
            ac.nomeCompleto AS nomeAcolhido,
            uc.nomeCompleto AS criadoPorNome,
            ua.nomeCompleto AS alteradoPorNome,
            (SELECT COUNT(*) FROM tbMovimentacaoEstoqueItem mi WHERE mi.idMovimentacaoEstoque = m.idMovimentacaoEstoque) AS totalLinhas
     FROM tbMovimentacaoEstoque m
     LEFT JOIN tbColaborador col ON col.idColaborador = m.idColaboradorResponsavel
     LEFT JOIN tbAcolhido ac ON ac.idAcolhido = m.idAcolhido
     INNER JOIN tbUsuario uc ON uc.idUsuario = m.idUsuarioCriacao
     LEFT JOIN tbUsuario ua ON ua.idUsuario = m.idUsuarioAlteracao
     WHERE m.tipoMovimentacao = \'Saída\'
     ORDER BY m.dataMovimentacao DESC, m.idMovimentacaoEstoque DESC
     LIMIT 200'
)->fetchAll(PDO::FETCH_ASSOC);

$itensPorSaida = [];
if ($saidas) {
    $idsMov = array_map(static fn (array $r): int => (int) $r['idMovimentacaoEstoque'], $saidas);
    $ph = implode(',', array_fill(0, count($idsMov), '?'));
    $stDet = $pdo->prepare(
        "SELECT mi.*, i.nomeItem, i.unidadeMedida, i.dosagemConcentracao, lt.numeroLote, lt.dataValidade
         FROM tbMovimentacaoEstoqueItem mi
         INNER JOIN tbItemEstoque i ON i.idItemEstoque = mi.idItemEstoque
         LEFT JOIN tbLoteEstoque lt ON lt.idLoteEstoque = mi.idLoteEstoque
         WHERE mi.idMovimentacaoEstoque IN ($ph)
         ORDER BY mi.idMovimentacaoItem ASC"
    );
    $stDet->execute($idsMov);
    foreach ($stDet->fetchAll(PDO::FETCH_ASSOC) as $di) {
        $itensPorSaida[(int) $di['idMovimentacaoEstoque']][] = [
            'nome' => (string) $di['nomeItem'] . (!empty($di['dosagemConcentracao']) ? ' (' . $di['dosagemConcentracao'] . ')' : ''),
            'base' => '-' . $formatarQtd($di['quantidadeBase']) . ' ' . $di['unidadeMedida'],
            'lote' => (string) ($di['numeroLote'] ?: '—'),
            'validade' => !empty($di['dataValidade']) ? date('d/m/Y', strtotime((string) $di['dataValidade'])) : '—',
            'saldo' => $formatarQtd($di['saldoAnterior']) . ' → ' . $formatarQtd($di['saldoPosterior']) . ' ' . $di['unidadeMedida'],
        ];
    }
}

$mesYm = date('Y-m');
$kpiSaidasMes = 0;
$kpiDispensacoesMes = 0;
$kpiConsumoMes = 0;
$kpiPerdasMes = 0;
foreach ($saidas as $sd) {
    if ($sd['statusMovimentacao'] === 'Concluída' && str_starts_with((string) $sd['dataMovimentacao'], $mesYm)) {
        $kpiSaidasMes++;
        if ($sd['subtipoMovimentacao'] === 'Dispensação / Acolhido') {
            $kpiDispensacoesMes++;
        } elseif ($sd['subtipoMovimentacao'] === 'Consumo Interno') {
            $kpiConsumoMes++;
        } elseif (in_array($sd['subtipoMovimentacao'], ['Perda / Avaria', 'Vencimento / Descarte'], true)) {
            $kpiPerdasMes++;
        }
    }
}

$abaInicial = ($formEnviado || ($_GET['aba'] ?? '') === 'manutencao') ? 'manutencao' : 'pesquisa';
$mensagens = [
    'criada' => 'Saída registrada e saldo baixado (FEFO) com sucesso.',
    'estornada' => 'Saída estornada e saldo devolvido ao estoque.',
];
$toastSuccess = $mensagens[$resultado] ?? '';
$toastError = $erro;
$criadoPorPadrao = (int) $usuarioAtual['idUsuario'] . ' - ' . $usuarioAtual['nomeCompleto'] . ' - ' . date('d/m/Y H:i');

$itensJsPayload = array_map(static fn (array $it): array => [
    'id' => (int) $it['idItemEstoque'],
    'nome' => (string) $it['nomeItem'],
    'dosagem' => (string) ($it['dosagemConcentracao'] ?? ''),
    'categoria' => (string) $it['nomeCategoria'],
    'ean' => (string) ($it['codigoBarras'] ?? ''),
    'unBase' => (string) $it['unidadeMedida'],
    'unEmb' => trim((string) ($it['unidadeEmbalagem'] ?? '')),
    'fator' => (float) ($it['fatorConversao'] ?? 1),
    'saldo' => (float) $it['quantidadeAtual'],
    'lotes' => $lotesPorItem[(int) $it['idItemEstoque']] ?? [],
], $itensComSaldo);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema Elo</title>
    <link rel="icon" type="image/png" href="<?php echo appEscape($baseUrl . '/assets/imgs/logo-elo.png'); ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/tailwind-config.js'); ?>"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
</head>
<body class="flex h-screen flex-col overflow-hidden bg-gray-100 font-sans text-gray-800">
    <?php include __DIR__ . '/../../../components/estoque/navbar-estoque.php'; ?>
    <div class="flex min-h-0 flex-1 overflow-hidden">
        <?php include __DIR__ . '/../../../components/estoque/sidebar-estoque.php'; ?>
        <main class="min-w-0 flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Saídas e Requisições de Materiais</h1>

            <!-- KPIs -->
            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-teal-200 bg-teal-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Saídas no mês</p>
                    <p class="mt-1 text-2xl font-bold text-teal-900"><?php echo $kpiSaidasMes; ?></p>
                </div>
                <div class="rounded-xl border border-indigo-200 bg-indigo-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Dispensações (Acolhidos)</p>
                    <p class="mt-1 text-2xl font-bold text-indigo-900"><?php echo $kpiDispensacoesMes; ?></p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Consumo interno</p>
                    <p class="mt-1 text-2xl font-bold text-slate-800"><?php echo $kpiConsumoMes; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiPerdasMes > 0 ? 'border-rose-300 bg-rose-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiPerdasMes > 0 ? 'text-rose-700' : 'text-slate-500'; ?>">Perdas / Descartes</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiPerdasMes > 0 ? 'text-rose-900' : 'text-slate-800'; ?>"><?php echo $kpiPerdasMes; ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">Registrar nova saída / requisição</h2>
                        <span class="rounded-full bg-teal-50 px-3 py-1 text-xs font-semibold text-teal-800 ring-1 ring-teal-200">
                            Baixa FEFO ativa (vence primeiro)
                        </span>
                    </div>

                    <?php if (!$itensComSaldo): ?>
                        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            Não há itens com saldo disponível em estoque no momento.
                            <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/movimentacoes/entradas-estoque.php?aba=manutencao#manutencao')); ?>" class="ml-1 font-semibold underline">Lançar uma entrada primeiro</a>.
                        </div>
                    <?php endif; ?>

                    <form method="post" class="space-y-5">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="salvar">

                        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            <label class="text-sm font-medium text-gray-700">Finalidade da saída *
                                <select name="subtipoMovimentacao" id="selectSubtipoSaida" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                    <?php foreach ($subtiposSaida as $st): ?>
                                        <option value="<?php echo appEscape($st); ?>"><?php echo appEscape($st); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <label class="text-sm font-medium text-gray-700">Data e hora da saída *
                                <input type="datetime-local" name="dataMovimentacao" required value="<?php echo appEscape(date('Y-m-d\TH:i')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>

                            <label class="text-sm font-medium text-gray-700">Nº Requisição / Protocolo (opcional)
                                <input name="numeroDocumento" maxlength="60" placeholder="Ex.: REQ-2026-014..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>

                            <?php if ($acolhidosAtivoMod): ?>
                                <?php
                                $comboConfig = [
                                    'id' => 'pesquisaAcolhidoSaida',
                                    'name' => 'idAcolhido',
                                    'wrapperId' => 'wrapAcolhidoSaida',
                                    'wrapperClass' => 'hidden',
                                    'label' => 'Acolhido beneficiado',
                                    'placeholder' => 'Pesquise o acolhido ativo...',
                                    'emptyOptionLabel' => 'Nenhum acolhido selecionado',
                                    'options' => array_map(static fn (array $ac): array => [
                                        'value' => (int) $ac['idAcolhido'],
                                        'label' => (string) $ac['nomeCompleto'],
                                    ], $acolhidosAtivos),
                                ];
                                include __DIR__ . '/../../../components/searchable-combobox.php';
                                ?>
                            <?php endif; ?>

                            <label class="text-sm font-medium text-gray-700">Setor / Destino
                                <input name="origemDestino" maxlength="160" placeholder="Ex.: Cozinha, Enfermaria, Lavanderia, Quarto 03..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>

                            <?php
                            $comboConfig = [
                                'id' => 'pesquisaColabSaida',
                                'name' => 'idColaboradorResponsavel',
                                'label' => 'Colaborador solicitante / retirante',
                                'placeholder' => 'Pesquise o colaborador (opcional)...',
                                'emptyOptionLabel' => 'Não especificado',
                                'options' => array_map(static fn (array $col): array => [
                                    'value' => (int) $col['idColaborador'],
                                    'label' => $col['nomeCompleto'] . ' · ' . $col['cargoFuncao'],
                                ], $colaboradoresAtivos),
                            ];
                            include __DIR__ . '/../../../components/searchable-combobox.php';
                            ?>
                        </div>

                        <!-- Grade Multi-itens -->
                        <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-2">
                                    <i class="ph ph-barcode text-xl text-elo-teal" aria-hidden="true"></i>
                                    <h3 class="text-sm font-bold text-gray-800">Itens a baixar do estoque</h3>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <input type="text" id="inputScanSaida" autocomplete="off"
                                           placeholder="Bipar código de barras (EAN)..."
                                           class="w-60 rounded-lg border border-gray-300 bg-white px-3 py-1.5 font-mono text-xs focus:border-elo-teal focus:outline-none">
                                    <button type="button" id="btnAddLinhaSaida" class="inline-flex items-center gap-1 rounded-lg bg-elo-teal px-3 py-1.5 text-xs font-semibold text-white hover:bg-elo-green" <?php echo !$itensComSaldo ? 'disabled' : ''; ?>>
                                        <i class="ph ph-plus text-sm" aria-hidden="true"></i> Adicionar item
                                    </button>
                                </div>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[880px] text-left text-xs">
                                    <thead class="border-b border-gray-200 bg-white text-gray-600">
                                        <tr>
                                            <th class="p-2 w-[32%]">Item (somente com saldo) *</th>
                                            <th class="p-2 w-[16%]">Unidade de baixa</th>
                                            <th class="p-2 w-[14%]">Quantidade *</th>
                                            <th class="p-2 w-[33%]">Lote (FEFO automático ou específico)</th>
                                            <th class="p-2 w-[5%]"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbodyItensSaida" class="divide-y divide-gray-200 bg-white"></tbody>
                                </table>
                            </div>
                        </div>

                        <label class="block text-sm font-medium text-gray-700">Observações / Justificativa
                            <textarea name="observacoes" maxlength="500" rows="2" placeholder="Motivo da requisição, detalhamento de avaria/descarte ou prescrição..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2"></textarea>
                        </label>

                        <!-- Campos de Auditoria somente leitura -->
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="text-sm font-medium text-gray-700">Criado por
                                <input type="text" value="<?php echo appEscape($criadoPorPadrao); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                            </label>
                            <label class="text-sm font-medium text-gray-700">Alterado por
                                <input type="text" value="—" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                            </label>
                        </div>

                        <div class="flex justify-end gap-2">
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '#pesquisa')); ?>" class="rounded border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</a>
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green" <?php echo !$itensComSaldo ? 'disabled' : ''; ?>>
                                <i class="ph ph-arrow-up-right text-lg" aria-hidden="true"></i> Registrar saída
                            </button>
                        </div>
                    </form>
                </section>
            </section>

            <!-- ABA PESQUISA -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Histórico de saídas e requisições</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaSaidasEstoque" type="search" placeholder="Pesquisar destino, acolhido, finalidade..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Nova saída</button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[980px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="p-3"># / Data</th>
                                    <th class="p-3">Finalidade</th>
                                    <th class="p-3">Destino / Solicitante</th>
                                    <th class="p-3">Itens</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3">Ações</th>
                                </tr>
                            </thead>
                            <tbody id="listaSaidasEstoque">
                                <?php foreach ($saidas as $sd): ?>
                                    <?php
                                    $idM = (int) $sd['idMovimentacaoEstoque'];
                                    $cancelada = $sd['statusMovimentacao'] === 'Cancelada';
                                    $destinoResumo = trim((string) ($sd['nomeAcolhido'] ? ('Acolhido: ' . $sd['nomeAcolhido']) : ($sd['origemDestino'] ?: 'Consumo interno')));
                                    $badgeSub = in_array($sd['subtipoMovimentacao'], ['Perda / Avaria', 'Vencimento / Descarte'], true)
                                        ? 'bg-rose-100 text-rose-800'
                                        : ($sd['subtipoMovimentacao'] === 'Dispensação / Acolhido' ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-800');
                                    $detJson = json_encode([
                                        'id' => $idM,
                                        'tipo' => (string) $sd['subtipoMovimentacao'],
                                        'data' => date('d/m/Y H:i', strtotime((string) $sd['dataMovimentacao'])),
                                        'documento' => (string) ($sd['numeroDocumento'] ?: '—'),
                                        'destino' => $destinoResumo,
                                        'solicitante' => (string) ($sd['nomeColaborador'] ?: 'Não especificado'),
                                        'status' => (string) $sd['statusMovimentacao'],
                                        'motivoCancelamento' => (string) ($sd['motivoCancelamento'] ?? ''),
                                        'observacoes' => (string) ($sd['observacoes'] ?? ''),
                                        'criado' => $formatarAuditoria($sd['idUsuarioCriacao'], $sd['criadoPorNome'], $sd['criadoEm']),
                                        'alterado' => $formatarAuditoria($sd['idUsuarioAlteracao'], $sd['alteradoPorNome'], $sd['atualizadoEm']),
                                        'itens' => $itensPorSaida[$idM] ?? [],
                                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                                    ?>
                                    <tr class="border-b hover:bg-gray-50 <?php echo $cancelada ? 'bg-rose-50/30 opacity-70' : ''; ?>">
                                        <td class="whitespace-nowrap p-3">
                                            <span class="font-bold text-gray-800">#<?php echo $idM; ?></span>
                                            <span class="block text-xs text-gray-500"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $sd['dataMovimentacao']))); ?></span>
                                        </td>
                                        <td class="p-3">
                                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?php echo $badgeSub; ?>"><?php echo appEscape((string) $sd['subtipoMovimentacao']); ?></span>
                                            <?php if (!empty($sd['numeroDocumento'])): ?>
                                                <span class="mt-1 block text-xs text-gray-500">Req.: <?php echo appEscape((string) $sd['numeroDocumento']); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-3">
                                            <p class="font-medium text-gray-800"><?php echo appEscape($destinoResumo); ?></p>
                                            <p class="text-xs text-gray-500">Solic.: <?php echo appEscape((string) ($sd['nomeColaborador'] ?: $sd['criadoPorNome'])); ?></p>
                                        </td>
                                        <td class="whitespace-nowrap p-3 font-semibold text-gray-700"><?php echo (int) $sd['totalLinhas']; ?> item(ns)</td>
                                        <td class="whitespace-nowrap p-3">
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?php echo $cancelada ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'; ?>">
                                                <?php echo appEscape((string) $sd['statusMovimentacao']); ?>
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-1.5">
                                                <button type="button" data-ver-saida="<?php echo appEscape($detJson); ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                                    <i class="ph ph-eye text-base"></i> Detalhes
                                                </button>
                                                <button type="button" data-abrir-doc="<?php echo appEscape(appTabUrl($urlAtual . '?comprovante=' . $idM)); ?>" data-titulo-doc="Requisição / Saída #<?php echo $idM; ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-teal-200 bg-teal-50 px-2.5 py-1.5 text-xs font-semibold text-teal-800 hover:bg-teal-100">
                                                    <i class="ph ph-receipt text-base"></i> Comprovante
                                                </button>
                                                <?php if (!$cancelada): ?>
                                                    <button type="button" data-estornar-saida="<?php echo $idM; ?>"
                                                            class="inline-flex h-8 w-8 items-center justify-center rounded border border-rose-200 text-rose-600 hover:bg-rose-50"
                                                            aria-label="Estornar saída" title="Estornar saída e devolver saldo">
                                                        <i class="ph ph-arrow-counter-clockwise text-base"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$saidas): ?>
                                    <tr><td colspan="6" class="p-8 text-center text-gray-500">Nenhuma saída registrada até o momento.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        </main>
    </div>

    <!-- Modal Detalhes da Saída -->
    <div id="modalDetalhesSaida" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex max-h-[88vh] w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b px-5 py-3.5">
                <h2 id="tituloDetalhesSaida" class="text-base font-bold text-gray-800">Detalhes da Saída</h2>
                <button type="button" data-fechar-modal="modalDetalhesSaida" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
            </div>
            <div id="corpoDetalhesSaida" class="space-y-4 overflow-y-auto p-5 text-sm"></div>
        </div>
    </div>

    <!-- Modal Impressão -->
    <div id="modalDocSaida" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex h-[85vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b px-5 py-3">
                <h2 id="tituloDocSaida" class="text-base font-bold text-gray-800">Comprovante de Saída</h2>
                <div class="flex items-center gap-2">
                    <button type="button" id="btnImprimirIframeSaida" class="inline-flex items-center gap-1.5 rounded bg-elo-teal px-3 py-1.5 text-xs font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-printer text-base"></i> Imprimir
                    </button>
                    <button type="button" data-fechar-modal="modalDocSaida" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
                </div>
            </div>
            <iframe id="iframeDocSaida" class="min-h-0 flex-1 w-full border-0 bg-slate-200"></iframe>
        </div>
    </div>

    <!-- Modal Estorno -->
    <div id="modalEstornoSaida" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <form method="post" class="w-full max-w-md overflow-hidden rounded-xl bg-white shadow-2xl">
            <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
            <input type="hidden" name="acao" value="cancelar">
            <input type="hidden" name="idMovimentacaoEstoque" id="estornoIdSaida" value="0">
            <div class="flex items-center justify-between border-b px-5 py-3.5">
                <h2 class="text-base font-bold text-rose-800">Estornar Saída de Estoque</h2>
                <button type="button" data-fechar-modal="modalEstornoSaida" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
            </div>
            <div class="space-y-3 p-5 text-sm">
                <p class="text-gray-600">Esta ação devolverá as quantidades baixadas ao saldo dos itens e aos respectivos lotes.</p>
                <label class="block font-medium text-gray-700">Motivo do estorno *
                    <input name="motivoCancelamento" required maxlength="255" placeholder="Ex.: Devolução integral, lançamento incorreto..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t bg-gray-50 px-5 py-3">
                <button type="button" data-fechar-modal="modalEstornoSaida" class="rounded border border-gray-300 px-4 py-2 text-xs font-medium text-gray-700 hover:bg-gray-100">Cancelar</button>
                <button type="submit" class="rounded bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700">Confirmar estorno</button>
            </div>
        </form>
    </div>

    <?php include __DIR__ . '/../../../components/toast.php'; ?>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/searchable-combobox.js?v=' . filemtime(__DIR__ . '/../../../assets/js/searchable-combobox.js')); ?>"></script>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
    <script>
        (() => {
            const itensCatalogo = <?php echo json_encode($itensJsPayload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); ?>;
            const itensMap = new Map(itensCatalogo.map((i) => [String(i.id), i]));
            const tbody = document.getElementById('tbodyItensSaida');
            const btnAdd = document.getElementById('btnAddLinhaSaida');
            const inpScan = document.getElementById('inputScanSaida');
            const selSubtipo = document.getElementById('selectSubtipoSaida');
            const wrapAcolhido = document.getElementById('wrapAcolhidoSaida');

            const syncSubtipo = () => {
                wrapAcolhido?.classList.toggle('hidden', (selSubtipo?.value || '') !== 'Dispensação / Acolhido');
            };
            selSubtipo?.addEventListener('change', syncSubtipo);
            syncSubtipo();

            const formatNum = (n) => Number.isInteger(n) ? String(n) : String(Number(n.toFixed(3))).replace('.', ',');

            let seqLinha = 0;
            const criarLinha = (presetItemId = '') => {
                seqLinha++;
                const tr = document.createElement('tr');
                tr.className = 'align-top';

                const tdItem = document.createElement('td');
                tdItem.className = 'p-2';
                const combo = document.createElement('div');
                combo.className = 'relative';
                combo.dataset.searchableCombobox = '';
                combo.dataset.searchableFixed = '1';

                const flexRow = document.createElement('span');
                flexRow.className = 'flex';
                const inpBusca = document.createElement('input');
                inpBusca.id = `saidaItemBusca_${seqLinha}`;
                inpBusca.type = 'search';
                inpBusca.required = true;
                inpBusca.autocomplete = 'off';
                inpBusca.placeholder = 'Pesquise ou selecione o item...';
                inpBusca.setAttribute('role', 'combobox');
                inpBusca.setAttribute('aria-autocomplete', 'list');
                inpBusca.setAttribute('aria-expanded', 'false');
                inpBusca.dataset.searchableInput = '';
                inpBusca.className = 'min-w-0 flex-1 rounded-l border border-r-0 border-gray-300 bg-white px-2 py-1.5 text-xs focus:border-elo-teal focus:outline-none';

                const btnToggle = document.createElement('button');
                btnToggle.type = 'button';
                btnToggle.dataset.searchableToggle = '';
                btnToggle.setAttribute('aria-label', 'Abrir lista de itens');
                btnToggle.className = 'inline-flex h-[30px] w-8 shrink-0 items-center justify-center rounded-r border border-gray-300 bg-gray-50 text-gray-600 hover:bg-gray-100';
                btnToggle.innerHTML = '<i class="ph ph-caret-down text-xs" aria-hidden="true"></i>';
                flexRow.append(inpBusca, btnToggle);

                const selItem = document.createElement('input');
                selItem.type = 'hidden';
                selItem.name = 'itemId[]';
                selItem.dataset.searchableValue = '';

                const results = document.createElement('div');
                results.dataset.searchableResults = '';
                results.setAttribute('role', 'listbox');
                results.className = 'hidden max-h-60 overflow-y-auto rounded border border-gray-200 bg-white shadow-lg';

                itensCatalogo.forEach((it) => {
                    const optBtn = document.createElement('button');
                    optBtn.type = 'button';
                    optBtn.setAttribute('role', 'option');
                    optBtn.dataset.searchableOption = '';
                    optBtn.dataset.value = String(it.id);
                    const lbl = `${it.id} - ${it.nome}${it.dosagem ? ' (' + it.dosagem + ')' : ''} — Disp.: ${formatNum(it.saldo)} ${it.unBase}`;
                    optBtn.dataset.label = lbl;
                    optBtn.dataset.search = `${lbl} ${it.categoria || ''} ${it.ean || ''}`;
                    optBtn.className = 'block w-full px-2.5 py-1.5 text-left text-xs text-gray-800 hover:bg-elo-teal/10';
                    optBtn.textContent = lbl;
                    results.append(optBtn);
                });

                combo.append(flexRow, selItem, results);
                const infoSaldo = document.createElement('div');
                infoSaldo.className = 'mt-1 text-[11px] font-medium text-teal-800';
                tdItem.append(combo, infoSaldo);

                const tdUn = document.createElement('td');
                tdUn.className = 'p-2';
                const selUn = document.createElement('select');
                selUn.name = 'modoUnidade[]';
                selUn.className = 'w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-xs';
                tdUn.append(selUn);

                const tdQtd = document.createElement('td');
                tdQtd.className = 'p-2';
                const inpQtd = document.createElement('input');
                inpQtd.type = 'text';
                inpQtd.inputMode = 'decimal';
                inpQtd.name = 'quantidade[]';
                inpQtd.required = true;
                inpQtd.placeholder = 'Ex.: 1';
                inpQtd.className = 'w-full rounded border border-gray-300 px-2 py-1.5 text-xs';
                const convInfo = document.createElement('div');
                convInfo.className = 'mt-1 text-[11px] font-semibold';
                tdQtd.append(inpQtd, convInfo);

                const tdLote = document.createElement('td');
                tdLote.className = 'p-2';
                const selLote = document.createElement('select');
                selLote.name = 'loteId[]';
                selLote.className = 'w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-xs';
                tdLote.append(selLote);

                const tdRm = document.createElement('td');
                tdRm.className = 'p-2 text-center';
                const btnRm = document.createElement('button');
                btnRm.type = 'button';
                btnRm.className = 'inline-flex h-7 w-7 items-center justify-center rounded border border-rose-200 text-rose-600 hover:bg-rose-50';
                btnRm.innerHTML = '<i class="ph ph-trash text-sm"></i>';
                btnRm.addEventListener('click', () => { if (tbody.children.length > 1) tr.remove(); });
                tdRm.append(btnRm);

                const atualizarLinha = () => {
                    const it = itensMap.get(selItem.value);
                    selUn.replaceChildren();
                    selLote.replaceChildren();
                    if (!it) {
                        selUn.append(new Option('—', 'base'));
                        selLote.append(new Option('Automático (FEFO)', ''));
                        infoSaldo.textContent = '';
                        convInfo.textContent = '';
                        return;
                    }
                    // Na saída o padrão é a menor unidade de consumo (ex.: comprimido!)
                    selUn.append(new Option(`${it.unBase} (consumo)`, 'base'));
                    if (it.unEmb && it.fator > 0) {
                        selUn.append(new Option(`${it.unEmb} (× ${formatNum(it.fator)} ${it.unBase})`, 'embalagem'));
                    }
                    infoSaldo.textContent = `Saldo disponível: ${formatNum(it.saldo)} ${it.unBase}`;

                    if (it.lotes && it.lotes.length > 0) {
                        const first = it.lotes[0];
                        selLote.append(new Option(`Automático FEFO (1º: ${first.numero} · Val. ${first.validade})`, ''));
                        it.lotes.forEach((lt) => {
                            const tag = lt.vencido ? '[VENCIDO] ' : '';
                            selLote.append(new Option(`${tag}Lote ${lt.numero} · Val.: ${lt.validade} · Disp.: ${formatNum(lt.saldo)} ${it.unBase}`, String(lt.id)));
                        });
                    } else {
                        selLote.append(new Option('Sem controle de lote (saldo geral)', ''));
                    }
                    atualizarConversao();
                };

                const atualizarConversao = () => {
                    const it = itensMap.get(selItem.value);
                    if (!it) { convInfo.textContent = ''; return; }
                    const q = Number((inpQtd.value || '').trim().replace(/\./g, '').replace(',', '.'));
                    if (!(q > 0)) { convInfo.textContent = ''; return; }
                    const totalBase = (selUn.value === 'embalagem' && it.unEmb && it.fator > 0) ? (q * it.fator) : q;
                    if (totalBase > it.saldo + 0.0001) {
                        convInfo.className = 'mt-1 text-[11px] font-bold text-rose-700';
                        convInfo.textContent = `Excede saldo (${formatNum(it.saldo)} ${it.unBase})`;
                    } else {
                        convInfo.className = 'mt-1 text-[11px] font-semibold text-amber-800';
                        convInfo.textContent = `Baixar -${formatNum(totalBase)} ${it.unBase}`;
                    }
                };

                selItem.addEventListener('change', atualizarLinha);
                selUn.addEventListener('change', atualizarConversao);
                inpQtd.addEventListener('input', atualizarConversao);

                tr.append(tdItem, tdUn, tdQtd, tdLote, tdRm);
                tbody.append(tr);
                window.initSearchableCombobox?.(combo);
                if (presetItemId) {
                    combo.setSearchableValue?.(String(presetItemId), true);
                }
                atualizarLinha();
                return { tr, selItem, combo, inpQtd };
            };

            if (tbody && itensCatalogo.length) criarLinha();
            btnAdd?.addEventListener('click', () => criarLinha());

            inpScan?.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                const cod = inpScan.value.trim();
                if (!cod) return;
                const found = itensCatalogo.find((i) => i.ean && i.ean.toLowerCase() === cod.toLowerCase());
                if (!found) {
                    window.alert(`Nenhum item com saldo encontrado para o código "${cod}".`);
                    inpScan.select();
                    return;
                }
                const firstEmpty = [...tbody.querySelectorAll('input[name="itemId[]"]')].find((s) => !s.value);
                if (firstEmpty) {
                    const cb = firstEmpty.closest('[data-searchable-combobox]');
                    cb?.setSearchableValue?.(String(found.id));
                    firstEmpty.closest('tr')?.querySelector('input[name="quantidade[]"]')?.focus();
                } else {
                    const nova = criarLinha(found.id);
                    nova.inpQtd.focus();
                }
                inpScan.value = '';
            });

            const abrirModal = (id) => { const el = document.getElementById(id); el?.classList.remove('hidden'); el?.classList.add('flex'); };
            const fecharModal = (id) => { const el = document.getElementById(id); el?.classList.add('hidden'); el?.classList.remove('flex'); };
            document.querySelectorAll('[data-fechar-modal]').forEach((b) => b.addEventListener('click', () => fecharModal(b.dataset.fecharModal)));

            document.querySelectorAll('[data-ver-saida]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const d = JSON.parse(btn.dataset.verSaida || '{}');
                    document.getElementById('tituloDetalhesSaida').textContent = `Saída #${d.id} · ${d.tipo}`;
                    const box = document.getElementById('corpoDetalhesSaida');
                    box.replaceChildren();

                    const meta = document.createElement('div');
                    meta.className = 'grid gap-2 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs sm:grid-cols-2';
                    [
                        ['Data / Hora', d.data],
                        ['Status', d.status],
                        ['Destino / Acolhido', d.destino],
                        ['Nº Requisição', d.documento],
                        ['Solicitante', d.solicitante],
                        ['Criado por', d.criado],
                        ['Alterado por', d.alterado],
                    ].forEach(([k, v]) => {
                        const div = document.createElement('div');
                        div.innerHTML = `<span class="font-semibold text-gray-500">${k}:</span> <span class="text-gray-800"></span>`;
                        div.querySelector('span:last-child').textContent = v || '—';
                        meta.append(div);
                    });
                    box.append(meta);

                    if (d.observacoes) {
                        const p = document.createElement('p');
                        p.className = 'rounded border border-gray-200 bg-white p-2.5 text-xs text-gray-700';
                        p.textContent = `Observações: ${d.observacoes}`;
                        box.append(p);
                    }
                    if (d.motivoCancelamento) {
                        const p = document.createElement('p');
                        p.className = 'rounded border border-rose-200 bg-rose-50 p-2.5 text-xs font-medium text-rose-800';
                        p.textContent = `Motivo do estorno: ${d.motivoCancelamento}`;
                        box.append(p);
                    }

                    const tbl = document.createElement('table');
                    tbl.className = 'w-full border-collapse text-xs';
                    tbl.innerHTML = '<thead class="bg-gray-100 text-gray-600"><tr><th class="border p-2 text-left">Item</th><th class="border p-2">Lote / Validade</th><th class="border p-2 text-right">Baixado</th><th class="border p-2 text-right">Saldo</th></tr></thead><tbody></tbody>';
                    const tb = tbl.querySelector('tbody');
                    (d.itens || []).forEach((it) => {
                        const tr = document.createElement('tr');
                        [it.nome, `${it.lote} · ${it.validade}`, it.base, it.saldo].forEach((txt, i) => {
                            const td = document.createElement('td');
                            td.className = `border p-2 ${i >= 2 ? 'text-right tabular-nums' : ''} ${i === 2 ? 'font-bold text-rose-700' : ''}`;
                            td.textContent = txt;
                            tr.append(td);
                        });
                        tb.append(tr);
                    });
                    box.append(tbl);
                    abrirModal('modalDetalhesSaida');
                });
            });

            const iframeDoc = document.getElementById('iframeDocSaida');
            document.querySelectorAll('[data-abrir-doc]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    document.getElementById('tituloDocSaida').textContent = btn.dataset.tituloDoc || 'Comprovante';
                    if (iframeDoc) iframeDoc.src = btn.dataset.abrirDoc;
                    abrirModal('modalDocSaida');
                });
            });
            document.getElementById('btnImprimirIframeSaida')?.addEventListener('click', () => {
                iframeDoc?.contentWindow?.focus();
                iframeDoc?.contentWindow?.print();
            });

            document.querySelectorAll('[data-estornar-saida]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    document.getElementById('estornoIdSaida').value = btn.dataset.estornarSaida;
                    abrirModal('modalEstornoSaida');
                });
            });
        })();
    </script>
</body>
</html>
