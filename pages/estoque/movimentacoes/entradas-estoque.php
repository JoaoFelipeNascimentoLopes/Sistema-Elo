<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.movimentacoes/entradas-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/estoque/movimentacoes/entradas-estoque.php';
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
$validarDataSql = static function (string $d): ?string {
    if ($d === '') {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    if ($dt === false || $dt->format('Y-m-d') !== $d) {
        throw new InvalidArgumentException('Data de validade inválida.');
    }
    return $d;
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
        throw new InvalidArgumentException('Data e hora da entrada inválidas.');
    }
    return $v;
};

// Impressão limpa de Comprovante de Entrada ou Etiquetas Térmicas de Lote/Validade (GET ?comprovante=ID ou ?etiquetas=ID)
$idComprovante = is_scalar($_GET['comprovante'] ?? null) ? filter_var($_GET['comprovante'], FILTER_VALIDATE_INT) : false;
$idEtiquetas = is_scalar($_GET['etiquetas'] ?? null) ? filter_var($_GET['etiquetas'], FILTER_VALIDATE_INT) : false;
if (($idComprovante && $idComprovante > 0) || ($idEtiquetas && $idEtiquetas > 0)) {
    $idAlvo = $idComprovante ?: $idEtiquetas;
    $stDoc = $pdo->prepare(
        'SELECT m.*,
                l.nomeLocal,
                col.nomeCompleto AS nomeColaborador,
                uc.nomeCompleto AS criadoPorNome,
                d.nomeRazaoSocial AS nomeDoador,
                f.nomeRazaoSocial AS nomeFornecedor
         FROM tbMovimentacaoEstoque m
         LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = m.idLocalEstoque
         LEFT JOIN tbColaborador col ON col.idColaborador = m.idColaboradorResponsavel
         INNER JOIN tbUsuario uc ON uc.idUsuario = m.idUsuarioCriacao
         LEFT JOIN tbDoadorContribuinte d ON d.idDoadorContribuinte = m.idDoadorContribuinte
         LEFT JOIN tbFornecedorPrestador f ON f.idFornecedorPrestador = m.idFornecedorPrestador
         WHERE m.idMovimentacaoEstoque = :id AND m.tipoMovimentacao = \'Entrada\'
         LIMIT 1'
    );
    $stDoc->execute(['id' => $idAlvo]);
    $movDoc = $stDoc->fetch(PDO::FETCH_ASSOC);
    if (!$movDoc) {
        http_response_code(404);
        exit('Entrada de estoque não encontrada.');
    }
    $stItensDoc = $pdo->prepare(
        'SELECT mi.*, i.nomeItem, i.unidadeMedida, i.dosagemConcentracao, i.codigoBarras,
                c.nomeCategoria, lt.numeroLote, lt.dataValidade, loc.nomeLocal AS localItem
         FROM tbMovimentacaoEstoqueItem mi
         INNER JOIN tbItemEstoque i ON i.idItemEstoque = mi.idItemEstoque
         INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
         LEFT JOIN tbLoteEstoque lt ON lt.idLoteEstoque = mi.idLoteEstoque
         LEFT JOIN tbLocalEstoque loc ON loc.idLocalEstoque = COALESCE(lt.idLocalEstoque, i.idLocalPadrao)
         WHERE mi.idMovimentacaoEstoque = :id
         ORDER BY mi.idMovimentacaoItem ASC'
    );
    $stItensDoc->execute(['id' => $idAlvo]);
    $itensDoc = $stItensDoc->fetchAll(PDO::FETCH_ASSOC);
    $inst = $pdo->query('SELECT nomeFantasia, razaoSocial, cnpj FROM tbInformacoesInstituicao WHERE idInformacoes = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $nomeInst = trim((string) ($inst['nomeFantasia'] ?? '')) ?: trim((string) ($inst['razaoSocial'] ?? '')) ?: 'Sistema Elo';
    $origemTexto = trim((string) ($movDoc['nomeDoador'] ?: ($movDoc['nomeFornecedor'] ?: ($movDoc['origemDestino'] ?: 'Não informada'))));

    if ($idEtiquetas && $idEtiquetas > 0) {
        ?>
        <!DOCTYPE html>
        <html lang="pt-br">
        <head>
            <meta charset="UTF-8">
            <title>Etiquetas de Lote — Entrada #<?php echo (int) $movDoc['idMovimentacaoEstoque']; ?></title>
            <style>
                @page { size: 80mm 50mm; margin: 2mm; }
                * { box-sizing: border-box; }
                body { font-family: Arial, sans-serif; margin: 0; padding: 8px; background: #e2e8f0; color: #111827; }
                .no-print { margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 8px 12px; border-radius: 8px; font-size: 12px; }
                .btn { background: #007c89; color: #fff; border: 0; padding: 6px 14px; border-radius: 6px; font-weight: bold; cursor: pointer; }
                .etiqueta { width: 76mm; min-height: 46mm; background: #fff; border: 1.5px solid #111827; border-radius: 4px; padding: 3mm; margin: 0 auto 8px; page-break-after: always; display: flex; flex-direction: column; justify-content: space-between; }
                .etiqueta:last-child { page-break-after: auto; }
                .topo { font-size: 7pt; font-weight: bold; text-transform: uppercase; letter-spacing: .5pt; border-bottom: 1px solid #111827; padding-bottom: 1mm; display: flex; justify-content: space-between; }
                .nome { font-size: 10pt; font-weight: bold; margin: 1.5mm 0 1mm; line-height: 1.15; }
                .grid { display: flex; justify-content: space-between; gap: 2mm; font-size: 8pt; margin-top: 1mm; }
                .val-box { border: 1.5px solid #111827; padding: 1mm 2mm; text-align: center; font-weight: bold; font-size: 9.5pt; margin-top: 1.5mm; }
                .rodape { font-size: 6.5pt; color: #374151; border-top: 1px dashed #6b7280; padding-top: 1mm; margin-top: 1.5mm; display: flex; justify-content: space-between; }
                @media print {
                    body { background: #fff; padding: 0; }
                    .no-print { display: none !important; }
                    .etiqueta { margin: 0; border-radius: 0; }
                }
            </style>
        </head>
        <body>
            <div class="no-print">
                <span>Etiquetas 80 × 50 mm · Entrada #<?php echo (int) $movDoc['idMovimentacaoEstoque']; ?> (<?php echo count($itensDoc); ?> etiqueta(s))</span>
                <button class="btn" onclick="window.print()">Imprimir etiquetas</button>
            </div>
            <?php foreach ($itensDoc as $itd): ?>
                <div class="etiqueta">
                    <div class="topo">
                        <span><?php echo appEscape(mb_strimwidth($nomeInst, 0, 26, '')); ?></span>
                        <span>ENT #<?php echo (int) $movDoc['idMovimentacaoEstoque']; ?></span>
                    </div>
                    <div class="nome">
                        <?php echo appEscape((string) $itd['nomeItem']); ?>
                        <?php if (!empty($itd['dosagemConcentracao'])): ?> — <?php echo appEscape((string) $itd['dosagemConcentracao']); ?><?php endif; ?>
                    </div>
                    <div class="grid">
                        <span><strong>Lote:</strong> <?php echo appEscape((string) ($itd['numeroLote'] ?: 'Sem lote')); ?></span>
                        <span><strong>Qtd:</strong> <?php echo appEscape($formatarQtd($itd['quantidadeBase']) . ' ' . $itd['unidadeMedida']); ?></span>
                    </div>
                    <div class="val-box">
                        VAL.: <?php echo !empty($itd['dataValidade']) ? appEscape(date('d/m/Y', strtotime((string) $itd['dataValidade']))) : 'INDETERMINADA'; ?>
                    </div>
                    <div class="rodape">
                        <span>Local: <?php echo appEscape((string) ($itd['localItem'] ?: 'Geral')); ?></span>
                        <span>Ent.: <?php echo appEscape(date('d/m/Y', strtotime((string) $movDoc['dataMovimentacao']))); ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </body>
        </html>
        <?php
        exit;
    }

    // Comprovante A4 de Recebimento / Entrada
    ?>
    <!DOCTYPE html>
    <html lang="pt-br">
    <head>
        <meta charset="UTF-8">
        <title>Comprovante de Entrada #<?php echo (int) $movDoc['idMovimentacaoEstoque']; ?></title>
        <style>
            @page { size: A4 portrait; margin: 12mm; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { font-family: Arial, sans-serif; font-size: 10pt; color: #111827; margin: 0; padding: 16px; background: #f3f4f6; }
            .no-print { max-width: 780px; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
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
        <div class="no-print">
            <button class="btn" onclick="window.print()">Imprimir comprovante</button>
        </div>
        <div class="sheet">
            <div class="head">
                <div>
                    <p class="kicker">Sistema Elo · Módulo Estoque</p>
                    <h1>Comprovante de Entrada #<?php echo (int) $movDoc['idMovimentacaoEstoque']; ?></h1>
                    <p style="margin: 4px 0 0; font-size: 9pt; color: #374151;"><strong><?php echo appEscape($nomeInst); ?></strong></p>
                </div>
                <div class="meta">
                    <div><strong>Tipo:</strong> <?php echo appEscape((string) $movDoc['subtipoMovimentacao']); ?></div>
                    <div><strong>Data:</strong> <?php echo appEscape(date('d/m/Y H:i', strtotime((string) $movDoc['dataMovimentacao']))); ?></div>
                    <div><strong>Situação:</strong> <?php echo appEscape((string) $movDoc['statusMovimentacao']); ?></div>
                </div>
            </div>
            <div class="box">
                <div><strong>Origem / Doador / Fornecedor:</strong> <?php echo appEscape($origemTexto); ?></div>
                <div><strong>Nº Documento / NF:</strong> <?php echo appEscape((string) ($movDoc['numeroDocumento'] ?: '—')); ?></div>
                <div><strong>Local de Armazenagem:</strong> <?php echo appEscape((string) ($movDoc['nomeLocal'] ?: 'Local padrão de cada item')); ?></div>
                <div><strong>Recebido por:</strong> <?php echo appEscape((string) ($movDoc['nomeColaborador'] ?: $movDoc['criadoPorNome'])); ?></div>
                <?php if (!empty($movDoc['observacoes'])): ?>
                    <div style="grid-column: 1 / -1;"><strong>Observações:</strong> <?php echo appEscape((string) $movDoc['observacoes']); ?></div>
                <?php endif; ?>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Lote</th>
                        <th>Validade</th>
                        <th class="num">Lançado</th>
                        <th class="num">Total em Estoque</th>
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
                            <td class="num"><?php echo appEscape($formatarQtd($itd['quantidadeInformada']) . ' ' . $itd['unidadeInformada']); ?></td>
                            <td class="num"><strong>+<?php echo appEscape($formatarQtd($itd['quantidadeBase']) . ' ' . $itd['unidadeMedida']); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="signs">
                <div class="sign-line">Responsável pelo recebimento<br><?php echo appEscape((string) ($movDoc['nomeColaborador'] ?: $movDoc['criadoPorNome'])); ?></div>
                <div class="sign-line">Entregador / Doador / Conferência<br><?php echo appEscape($origemTexto); ?></div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$subtiposEntrada = ['Doação', 'Compra', 'Devolução', 'Transferência', 'Outro'];
$financeiroAtivo = appModuleEnabled('financeiro');
$podeAlterarResponsavel = appIsPrimaryAdmin($usuarioAtual) || (int) ($usuarioAtual['administradorGlobal'] ?? 0) === 1;
$meuColabStmt = $pdo->prepare(
    'SELECT idColaborador, nomeCompleto, cargoFuncao
     FROM tbColaborador
     WHERE idUsuario = :uid
     LIMIT 1'
);
$meuColabStmt->execute(['uid' => (int) $usuarioAtual['idUsuario']]);
$meuColaborador = $meuColabStmt->fetch(PDO::FETCH_ASSOC) ?: null;
$rotuloMeuResponsavel = $meuColaborador
    ? ((int) $meuColaborador['idColaborador'] . ' - ' . $meuColaborador['nomeCompleto'] . ' · ' . $meuColaborador['cargoFuncao'])
    : ((int) $usuarioAtual['idUsuario'] . ' - ' . $usuarioAtual['nomeCompleto'] . ' (Usuário logado)');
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
            $idLocalRaw = $textoPost('idLocalEstoque');
            $idLocal = $idLocalRaw !== '' ? filter_var($idLocalRaw, FILTER_VALIDATE_INT) : null;
            if ($podeAlterarResponsavel) {
                $idColabRaw = $textoPost('idColaboradorResponsavel');
                $idColab = $idColabRaw !== '' ? filter_var($idColabRaw, FILTER_VALIDATE_INT) : null;
            } else {
                $idColabRaw = '';
                $idColab = $meuColaborador ? (int) $meuColaborador['idColaborador'] : null;
            }
            $idDoadorRaw = $financeiroAtivo ? $textoPost('idDoadorContribuinte') : '';
            $idDoador = $idDoadorRaw !== '' ? filter_var($idDoadorRaw, FILTER_VALIDATE_INT) : null;
            $idFornRaw = $financeiroAtivo ? $textoPost('idFornecedorPrestador') : '';
            $idForn = $idFornRaw !== '' ? filter_var($idFornRaw, FILTER_VALIDATE_INT) : null;
            $observacoes = $textoPost('observacoes');

            if (!in_array($subtipo, $subtiposEntrada, true)) {
                throw new InvalidArgumentException('Selecione um tipo de entrada válido.');
            }
            if (($idLocalRaw !== '' && (!$idLocal || $idLocal < 1))
                || ($idColabRaw !== '' && (!$idColab || $idColab < 1))
                || ($idDoadorRaw !== '' && (!$idDoador || $idDoador < 1))
                || ($idFornRaw !== '' && (!$idForn || $idForn < 1))
                || mb_strlen($numeroDocumento, 'UTF-8') > 60
                || mb_strlen($origemDestino, 'UTF-8') > 160
                || mb_strlen($observacoes, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Confira os dados do cabeçalho da entrada.');
            }

            if ($subtipo !== 'Doação') {
                $idDoador = null;
            }
            if ($subtipo !== 'Compra') {
                $idForn = null;
            }

            $itemIds = $_POST['itemId'] ?? [];
            $modosUn = $_POST['modoUnidade'] ?? [];
            $qtds = $_POST['quantidade'] ?? [];
            $lotes = $_POST['numeroLote'] ?? [];
            $validades = $_POST['dataValidade'] ?? [];
            $valores = $_POST['valorUnitario'] ?? [];

            if (!is_array($itemIds) || !is_array($qtds) || count($itemIds) === 0) {
                throw new InvalidArgumentException('Adicione pelo menos um item para registrar a entrada.');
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
                $loteStr = is_scalar($lotes[$idx] ?? null) ? trim((string) $lotes[$idx]) : '';
                $valStr = is_scalar($validades[$idx] ?? null) ? trim((string) $validades[$idx]) : '';
                $valUnitRaw = is_scalar($valores[$idx] ?? null) ? trim((string) $valores[$idx]) : '';
                $valUnit = $valUnitRaw !== '' ? $parseDecimal($valUnitRaw) : null;
                if ($valUnitRaw !== '' && $valUnit === null) {
                    throw new InvalidArgumentException('Valor unitário inválido na linha ' . ($idx + 1) . '.');
                }
                if (mb_strlen($loteStr, 'UTF-8') > 60) {
                    throw new InvalidArgumentException('O número do lote na linha ' . ($idx + 1) . ' deve ter até 60 caracteres.');
                }
                $linhas[] = [
                    'linha' => $idx + 1,
                    'idItemEstoque' => (int) $idIt,
                    'modoUnidade' => $modo === 'embalagem' ? 'embalagem' : 'base',
                    'quantidadeInformada' => $qtdInf,
                    'numeroLote' => $loteStr,
                    'dataValidade' => $validarDataSql($valStr),
                    'valorUnitario' => $valUnit !== null ? round($valUnit, 2) : null,
                ];
            }

            if (!$linhas) {
                throw new InvalidArgumentException('Adicione pelo menos um item válido para registrar a entrada.');
            }

            $pdo->beginTransaction();

            $insMov = $pdo->prepare(
                'INSERT INTO tbMovimentacaoEstoque
                    (tipoMovimentacao, subtipoMovimentacao, dataMovimentacao, numeroDocumento,
                     origemDestino, idFornecedorPrestador, idDoadorContribuinte, idColaboradorResponsavel,
                     idLocalEstoque, observacoes, statusMovimentacao, idUsuarioCriacao)
                 VALUES
                    (\'Entrada\', :subtipo, :dataMov, :doc,
                     :origem, :idForn, :idDoador, :idColab,
                     :idLocal, :obs, \'Concluída\', :uid)'
            );
            $insMov->execute([
                'subtipo' => $subtipo,
                'dataMov' => $dataMov,
                'doc' => $numeroDocumento !== '' ? $numeroDocumento : null,
                'origem' => $origemDestino !== '' ? $origemDestino : null,
                'idForn' => $idForn ? (int) $idForn : null,
                'idDoador' => $idDoador ? (int) $idDoador : null,
                'idColab' => $idColab ? (int) $idColab : null,
                'idLocal' => $idLocal ? (int) $idLocal : null,
                'obs' => $observacoes !== '' ? $observacoes : null,
                'uid' => (int) $usuarioAtual['idUsuario'],
            ]);
            $idMov = (int) $pdo->lastInsertId();

            $stLockItem = $pdo->prepare(
                'SELECT idItemEstoque, nomeItem, idLocalPadrao, unidadeMedida, unidadeEmbalagem,
                        fatorConversao, quantidadeAtual, controlaValidade, ativo
                 FROM tbItemEstoque
                 WHERE idItemEstoque = :id
                 FOR UPDATE'
            );
            $stUpdItem = $pdo->prepare(
                'UPDATE tbItemEstoque
                 SET quantidadeAtual = :saldo, idUsuarioAlteracao = :uid
                 WHERE idItemEstoque = :id'
            );
            $stBuscaLote = $pdo->prepare(
                'SELECT idLoteEstoque, quantidadeAtual
                 FROM tbLoteEstoque
                 WHERE idItemEstoque = :item
                   AND numeroLote = :lote
                   AND (dataValidade <=> :val)
                   AND (idLocalEstoque <=> :loc)
                 LIMIT 1
                 FOR UPDATE'
            );
            $stInsLote = $pdo->prepare(
                'INSERT INTO tbLoteEstoque
                    (idItemEstoque, idLocalEstoque, numeroLote, dataValidade, quantidadeAtual, idUsuarioCriacao)
                 VALUES
                    (:item, :loc, :lote, :val, :qtd, :uid)'
            );
            $stUpdLote = $pdo->prepare(
                'UPDATE tbLoteEstoque
                 SET quantidadeAtual = :qtd, idUsuarioAlteracao = :uid
                 WHERE idLoteEstoque = :id'
            );
            $stInsMovItem = $pdo->prepare(
                'INSERT INTO tbMovimentacaoEstoqueItem
                    (idMovimentacaoEstoque, idItemEstoque, idLoteEstoque, unidadeInformada, fatorAplicado,
                     quantidadeInformada, quantidadeBase, direcaoAjuste, valorUnitario, saldoAnterior, saldoPosterior)
                 VALUES
                    (:mov, :item, :lote, :unInf, :fator,
                     :qtdInf, :qtdBase, \'Entrada\', :valUnit, :sAnt, :sPos)'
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

                $qtdBase = round($ln['quantidadeInformada'] * $fatorAplicado, 3);
                if ($qtdBase <= 0) {
                    throw new InvalidArgumentException('Quantidade convertida inválida na linha ' . $ln['linha'] . '.');
                }

                $controlaVal = (int) $itRow['controlaValidade'] === 1;
                if ($controlaVal && $ln['dataValidade'] === null) {
                    throw new InvalidArgumentException('O item "' . $itRow['nomeItem'] . '" exige data de validade (linha ' . $ln['linha'] . ').');
                }

                $idLoteUsado = null;
                if ($controlaVal || $ln['numeroLote'] !== '' || $ln['dataValidade'] !== null) {
                    $loteFinal = $ln['numeroLote'] !== '' ? $ln['numeroLote'] : ('ENT-' . date('Ymd', strtotime($dataMov)) . '-' . $idMov);
                    $locLote = $idLocal ? (int) $idLocal : (!empty($itRow['idLocalPadrao']) ? (int) $itRow['idLocalPadrao'] : null);

                    $stBuscaLote->execute([
                        'item' => (int) $itRow['idItemEstoque'],
                        'lote' => $loteFinal,
                        'val' => $ln['dataValidade'],
                        'loc' => $locLote,
                    ]);
                    $loteExist = $stBuscaLote->fetch(PDO::FETCH_ASSOC);
                    if ($loteExist) {
                        $idLoteUsado = (int) $loteExist['idLoteEstoque'];
                        $stUpdLote->execute([
                            'qtd' => round((float) $loteExist['quantidadeAtual'] + $qtdBase, 3),
                            'uid' => (int) $usuarioAtual['idUsuario'],
                            'id' => $idLoteUsado,
                        ]);
                    } else {
                        $stInsLote->execute([
                            'item' => (int) $itRow['idItemEstoque'],
                            'loc' => $locLote,
                            'lote' => $loteFinal,
                            'val' => $ln['dataValidade'],
                            'qtd' => $qtdBase,
                            'uid' => (int) $usuarioAtual['idUsuario'],
                        ]);
                        $idLoteUsado = (int) $pdo->lastInsertId();
                    }
                }

                $saldoAnt = (float) $itRow['quantidadeAtual'];
                $saldoPos = round($saldoAnt + $qtdBase, 3);
                $stUpdItem->execute([
                    'saldo' => $saldoPos,
                    'uid' => (int) $usuarioAtual['idUsuario'],
                    'id' => (int) $itRow['idItemEstoque'],
                ]);

                $stInsMovItem->execute([
                    'mov' => $idMov,
                    'item' => (int) $itRow['idItemEstoque'],
                    'lote' => $idLoteUsado,
                    'unInf' => $unInformada,
                    'fator' => $fatorAplicado,
                    'qtdInf' => $ln['quantidadeInformada'],
                    'qtdBase' => $qtdBase,
                    'valUnit' => $ln['valorUnitario'],
                    'sAnt' => $saldoAnt,
                    'sPos' => $saldoPos,
                ]);
            }

            $pdo->commit();

            appRegistrarAuditoria(
                'estoque',
                'criar',
                'Entrada de estoque #' . $idMov . ' (' . $subtipo . ') registrada com ' . count($linhas) . ' item(ns).',
                'tbMovimentacaoEstoque',
                $idMov,
                ['subtipo' => $subtipo, 'itens' => count($linhas)],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('entradas-estoque.php?resultado=criada&doc=' . $idMov . '#pesquisa'));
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
                'SELECT idMovimentacaoEstoque, statusMovimentacao, subtipoMovimentacao
                 FROM tbMovimentacaoEstoque
                 WHERE idMovimentacaoEstoque = :id AND tipoMovimentacao = \'Entrada\'
                 FOR UPDATE'
            );
            $stMov->execute(['id' => $idMov]);
            $mov = $stMov->fetch(PDO::FETCH_ASSOC);
            if (!$mov) {
                throw new InvalidArgumentException('Entrada não encontrada.');
            }
            if ($mov['statusMovimentacao'] !== 'Concluída') {
                throw new InvalidArgumentException('Esta entrada já foi estornada anteriormente.');
            }

            $stIts = $pdo->prepare(
                'SELECT idItemEstoque, idLoteEstoque, quantidadeBase
                 FROM tbMovimentacaoEstoqueItem
                 WHERE idMovimentacaoEstoque = :id'
            );
            $stIts->execute(['id' => $idMov]);
            $itsMov = $stIts->fetchAll(PDO::FETCH_ASSOC);

            $stLockItem = $pdo->prepare('SELECT idItemEstoque, nomeItem, quantidadeAtual FROM tbItemEstoque WHERE idItemEstoque = :id FOR UPDATE');
            $stUpdItem = $pdo->prepare('UPDATE tbItemEstoque SET quantidadeAtual = :saldo, idUsuarioAlteracao = :uid WHERE idItemEstoque = :id');
            $stLockLote = $pdo->prepare('SELECT idLoteEstoque, numeroLote, quantidadeAtual FROM tbLoteEstoque WHERE idLoteEstoque = :id FOR UPDATE');
            $stUpdLote = $pdo->prepare('UPDATE tbLoteEstoque SET quantidadeAtual = :qtd, idUsuarioAlteracao = :uid WHERE idLoteEstoque = :id');

            foreach ($itsMov as $im) {
                $qtdEstorno = (float) $im['quantidadeBase'];
                $stLockItem->execute(['id' => (int) $im['idItemEstoque']]);
                $itRow = $stLockItem->fetch(PDO::FETCH_ASSOC);
                if (!$itRow || (float) $itRow['quantidadeAtual'] + 0.0001 < $qtdEstorno) {
                    throw new InvalidArgumentException('Não é possível estornar: o item "' . ($itRow['nomeItem'] ?? '#' . $im['idItemEstoque']) . '" já teve parte desse saldo consumida em saídas.');
                }
                $stUpdItem->execute([
                    'saldo' => max(0.0, round((float) $itRow['quantidadeAtual'] - $qtdEstorno, 3)),
                    'uid' => (int) $usuarioAtual['idUsuario'],
                    'id' => (int) $im['idItemEstoque'],
                ]);

                if (!empty($im['idLoteEstoque'])) {
                    $stLockLote->execute(['id' => (int) $im['idLoteEstoque']]);
                    $loteRow = $stLockLote->fetch(PDO::FETCH_ASSOC);
                    if ($loteRow) {
                        if ((float) $loteRow['quantidadeAtual'] + 0.0001 < $qtdEstorno) {
                            throw new InvalidArgumentException('Não é possível estornar: o lote "' . $loteRow['numeroLote'] . '" já foi parcialmente baixado.');
                        }
                        $stUpdLote->execute([
                            'qtd' => max(0.0, round((float) $loteRow['quantidadeAtual'] - $qtdEstorno, 3)),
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
                'Entrada de estoque #' . $idMov . ' estornada. Motivo: ' . $motivo,
                'tbMovimentacaoEstoque',
                $idMov,
                ['motivo' => $motivo],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('entradas-estoque.php?resultado=estornada#pesquisa'));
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
        error_log('Falha em entradas de estoque: ' . $e->getMessage());
        $erro = 'Não foi possível concluir a entrada de estoque.';
    }
}

// Dados para o formulário
$itensAtivos = $pdo->query(
    'SELECT i.idItemEstoque, i.nomeItem, i.codigoBarras, i.dosagemConcentracao, i.unidadeMedida,
            i.unidadeEmbalagem, i.fatorConversao, i.quantidadeAtual, i.controlaValidade,
            c.nomeCategoria, c.tipoCategoria
     FROM tbItemEstoque i
     INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
     WHERE i.ativo = 1
     ORDER BY i.nomeItem ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$locaisAtivos = $pdo->query(
    'SELECT idLocalEstoque, nomeLocal, tipoLocal FROM tbLocalEstoque WHERE ativo = 1 ORDER BY nomeLocal ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$colaboradoresAtivos = $pdo->query(
    'SELECT idColaborador, nomeCompleto, cargoFuncao FROM tbColaborador WHERE ativo = 1 ORDER BY nomeCompleto ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$doadoresAtivos = $financeiroAtivo
    ? $pdo->query('SELECT idDoadorContribuinte, nomeRazaoSocial FROM tbDoadorContribuinte WHERE statusDoador = 1 ORDER BY nomeRazaoSocial ASC')->fetchAll(PDO::FETCH_ASSOC)
    : [];
$fornecedoresAtivos = $financeiroAtivo
    ? $pdo->query('SELECT idFornecedorPrestador, nomeRazaoSocial FROM tbFornecedorPrestador WHERE statusFornecedor = 1 ORDER BY nomeRazaoSocial ASC')->fetchAll(PDO::FETCH_ASSOC)
    : [];

// Histórico de entradas
$entradas = $pdo->query(
    'SELECT m.*,
            l.nomeLocal,
            col.nomeCompleto AS nomeColaborador,
            d.nomeRazaoSocial AS nomeDoador,
            f.nomeRazaoSocial AS nomeFornecedor,
            uc.nomeCompleto AS criadoPorNome,
            ua.nomeCompleto AS alteradoPorNome,
            ucanc.nomeCompleto AS canceladoPorNome,
            (SELECT COUNT(*) FROM tbMovimentacaoEstoqueItem mi WHERE mi.idMovimentacaoEstoque = m.idMovimentacaoEstoque) AS totalLinhas
     FROM tbMovimentacaoEstoque m
     LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = m.idLocalEstoque
     LEFT JOIN tbColaborador col ON col.idColaborador = m.idColaboradorResponsavel
     LEFT JOIN tbDoadorContribuinte d ON d.idDoadorContribuinte = m.idDoadorContribuinte
     LEFT JOIN tbFornecedorPrestador f ON f.idFornecedorPrestador = m.idFornecedorPrestador
     INNER JOIN tbUsuario uc ON uc.idUsuario = m.idUsuarioCriacao
     LEFT JOIN tbUsuario ua ON ua.idUsuario = m.idUsuarioAlteracao
     LEFT JOIN tbUsuario ucanc ON ucanc.idUsuario = m.canceladoPor
     WHERE m.tipoMovimentacao = \'Entrada\'
     ORDER BY m.dataMovimentacao DESC, m.idMovimentacaoEstoque DESC
     LIMIT 200'
)->fetchAll(PDO::FETCH_ASSOC);

// Carrega itens das entradas listadas para o modal de detalhes
$itensPorEntrada = [];
if ($entradas) {
    $idsMov = array_map(static fn (array $r): int => (int) $r['idMovimentacaoEstoque'], $entradas);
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
        $itensPorEntrada[(int) $di['idMovimentacaoEstoque']][] = [
            'nome' => (string) $di['nomeItem'] . (!empty($di['dosagemConcentracao']) ? ' (' . $di['dosagemConcentracao'] . ')' : ''),
            'lancado' => $formatarQtd($di['quantidadeInformada']) . ' ' . $di['unidadeInformada'],
            'base' => '+' . $formatarQtd($di['quantidadeBase']) . ' ' . $di['unidadeMedida'],
            'lote' => (string) ($di['numeroLote'] ?: '—'),
            'validade' => !empty($di['dataValidade']) ? date('d/m/Y', strtotime((string) $di['dataValidade'])) : '—',
            'saldo' => $formatarQtd($di['saldoAnterior']) . ' → ' . $formatarQtd($di['saldoPosterior']) . ' ' . $di['unidadeMedida'],
        ];
    }
}

$mesYm = date('Y-m');
$kpiEntradasMes = 0;
$kpiDoacoesMes = 0;
$kpiComprasMes = 0;
foreach ($entradas as $ent) {
    if ($ent['statusMovimentacao'] === 'Concluída' && str_starts_with((string) $ent['dataMovimentacao'], $mesYm)) {
        $kpiEntradasMes++;
        if ($ent['subtipoMovimentacao'] === 'Doação') {
            $kpiDoacoesMes++;
        } elseif ($ent['subtipoMovimentacao'] === 'Compra') {
            $kpiComprasMes++;
        }
    }
}
$kpiVencendo30 = (int) $pdo->query(
    'SELECT COUNT(*) FROM tbLoteEstoque
     WHERE quantidadeAtual > 0
       AND dataValidade IS NOT NULL
       AND dataValidade <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)'
)->fetchColumn();

$abaInicial = ($formEnviado || ($_GET['aba'] ?? '') === 'manutencao') ? 'manutencao' : 'pesquisa';
$mensagens = [
    'criada' => 'Entrada de materiais registrada e saldo atualizado com sucesso.',
    'estornada' => 'Entrada estornada e saldos revertidos com sucesso.',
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
    'controlaValidade' => (int) $it['controlaValidade'] === 1,
    'saldo' => (float) $it['quantidadeAtual'],
], $itensAtivos);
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
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Entradas de Materiais</h1>

            <!-- KPIs -->
            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-teal-200 bg-teal-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Entradas no mês</p>
                    <p class="mt-1 text-2xl font-bold text-teal-900"><?php echo $kpiEntradasMes; ?></p>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Doações no mês</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-900"><?php echo $kpiDoacoesMes; ?></p>
                </div>
                <div class="rounded-xl border border-sky-200 bg-sky-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-sky-700">Compras no mês</p>
                    <p class="mt-1 text-2xl font-bold text-sky-900"><?php echo $kpiComprasMes; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiVencendo30 > 0 ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiVencendo30 > 0 ? 'text-amber-700' : 'text-slate-500'; ?>">Lotes vencendo (30d)</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiVencendo30 > 0 ? 'text-amber-900' : 'text-slate-800'; ?>"><?php echo $kpiVencendo30; ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">Registrar nova entrada no estoque</h2>
                        <?php if (!$itensAtivos): ?>
                            <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/cadastros/itens-estoque.php?aba=manutencao#manutencao')); ?>" class="text-sm font-semibold text-elo-teal hover:underline">Cadastrar itens primeiro</a>
                        <?php endif; ?>
                    </div>

                    <form method="post" id="formEntradaEstoque" class="space-y-5">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="salvar">

                        <!-- Cabeçalho da Entrada -->
                        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            <label class="text-sm font-medium text-gray-700">Tipo de entrada *
                                <select name="subtipoMovimentacao" id="selectSubtipoEntrada" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                    <?php foreach ($subtiposEntrada as $st): ?>
                                        <option value="<?php echo appEscape($st); ?>"><?php echo appEscape($st); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <label class="text-sm font-medium text-gray-700">Data e hora da entrada *
                                <input type="datetime-local" name="dataMovimentacao" required value="<?php echo appEscape(date('Y-m-d\TH:i')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>

                            <label class="text-sm font-medium text-gray-700">Nº Documento / NF / Recibo
                                <input name="numeroDocumento" maxlength="60" placeholder="Ex.: NF 004521, Recibo Doação..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>

                            <?php if ($financeiroAtivo): ?>
                                <?php
                                $comboConfig = [
                                    'id' => 'pesquisaDoadorEntrada',
                                    'name' => 'idDoadorContribuinte',
                                    'wrapperId' => 'wrapDoadorEntrada',
                                    'label' => 'Doador cadastrado (opcional)',
                                    'placeholder' => 'Pesquise um doador ou deixe vazio...',
                                    'emptyOptionLabel' => 'Doador avulso / Anônimo',
                                    'options' => array_map(static fn (array $d): array => [
                                        'value' => (int) $d['idDoadorContribuinte'],
                                        'label' => (string) $d['nomeRazaoSocial'],
                                    ], $doadoresAtivos),
                                ];
                                include __DIR__ . '/../../../components/searchable-combobox.php';

                                $comboConfig = [
                                    'id' => 'pesquisaFornecedorEntrada',
                                    'name' => 'idFornecedorPrestador',
                                    'wrapperId' => 'wrapFornecedorEntrada',
                                    'wrapperClass' => 'hidden',
                                    'label' => 'Fornecedor cadastrado (opcional)',
                                    'placeholder' => 'Pesquise um fornecedor ou deixe vazio...',
                                    'emptyOptionLabel' => 'Outro fornecedor',
                                    'options' => array_map(static fn (array $f): array => [
                                        'value' => (int) $f['idFornecedorPrestador'],
                                        'label' => (string) $f['nomeRazaoSocial'],
                                    ], $fornecedoresAtivos),
                                ];
                                include __DIR__ . '/../../../components/searchable-combobox.php';
                                ?>
                            <?php endif; ?>

                            <label class="text-sm font-medium text-gray-700">Origem / Doador / Fornecedor (texto livre)
                                <input name="origemDestino" maxlength="160" placeholder="Ex.: Supermercado Central, Campanha de Inverno..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>

                            <?php
                            $comboConfig = [
                                'id' => 'pesquisaLocalEntrada',
                                'name' => 'idLocalEstoque',
                                'label' => 'Local de armazenagem (opcional)',
                                'placeholder' => 'Local padrão de cada item...',
                                'emptyOptionLabel' => 'Usar local padrão de cada item',
                                'options' => array_map(static fn (array $loc): array => [
                                    'value' => (int) $loc['idLocalEstoque'],
                                    'label' => $loc['nomeLocal'] . ' · ' . $loc['tipoLocal'],
                                ], $locaisAtivos),
                            ];
                            include __DIR__ . '/../../../components/searchable-combobox.php';
                            ?>

                            <?php if ($podeAlterarResponsavel): ?>
                                <?php
                                $comboConfig = [
                                    'id' => 'pesquisaColabEntrada',
                                    'name' => 'idColaboradorResponsavel',
                                    'label' => 'Colaborador responsável pelo recebimento',
                                    'placeholder' => 'Pesquise um colaborador (opcional)...',
                                    'emptyOptionLabel' => 'Usuário logado (' . (string) $usuarioAtual['nomeCompleto'] . ')',
                                    'value' => $meuColaborador ? (string) (int) $meuColaborador['idColaborador'] : '',
                                    'options' => array_map(static fn (array $col): array => [
                                        'value' => (int) $col['idColaborador'],
                                        'label' => $col['nomeCompleto'] . ' · ' . $col['cargoFuncao'],
                                    ], $colaboradoresAtivos),
                                ];
                                include __DIR__ . '/../../../components/searchable-combobox.php';
                                ?>
                            <?php else: ?>
                                <label class="text-sm font-medium text-gray-700">Colaborador responsável pelo recebimento
                                    <input type="text" value="<?php echo appEscape($rotuloMeuResponsavel); ?>" disabled
                                           class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-sm text-gray-600">
                                </label>
                            <?php endif; ?>
                        </div>

                        <!-- Leitor de Código de Barras + Grade Multi-itens -->
                        <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-2">
                                    <i class="ph ph-barcode text-xl text-elo-teal" aria-hidden="true"></i>
                                    <h3 class="text-sm font-bold text-gray-800">Itens da entrada</h3>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <input type="text" id="inputScanEntrada" autocomplete="off"
                                           placeholder="Bipar código de barras (EAN)..."
                                           class="w-60 rounded-lg border border-gray-300 bg-white px-3 py-1.5 font-mono text-xs focus:border-elo-teal focus:outline-none">
                                    <button type="button" id="btnAddLinhaEntrada" class="inline-flex items-center gap-1 rounded-lg bg-elo-teal px-3 py-1.5 text-xs font-semibold text-white hover:bg-elo-green">
                                        <i class="ph ph-plus text-sm" aria-hidden="true"></i> Adicionar item
                                    </button>
                                </div>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[920px] text-left text-xs">
                                    <thead class="border-b border-gray-200 bg-white text-gray-600">
                                        <tr>
                                            <th class="p-2 w-[30%]">Item / Suprimento *</th>
                                            <th class="p-2 w-[15%]">Unidade de entrada</th>
                                            <th class="p-2 w-[12%]">Quantidade *</th>
                                            <th class="p-2 w-[15%]">Nº Lote</th>
                                            <th class="p-2 w-[13%]">Validade</th>
                                            <th class="p-2 w-[10%]">Valor unit. (R$)</th>
                                            <th class="p-2 w-[5%]"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbodyItensEntrada" class="divide-y divide-gray-200 bg-white"></tbody>
                                </table>
                            </div>
                        </div>

                        <label class="block text-sm font-medium text-gray-700">Observações da entrada
                            <textarea name="observacoes" maxlength="500" rows="2" placeholder="Condições de recebimento, observações sobre a doação ou compra..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2"></textarea>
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
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green" <?php echo !$itensAtivos ? 'disabled' : ''; ?>>
                                <i class="ph ph-arrow-down-left text-lg" aria-hidden="true"></i> Registrar entrada
                            </button>
                        </div>
                    </form>
                </section>
            </section>

            <!-- ABA PESQUISA -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Histórico de entradas</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaEntradasEstoque" type="search" placeholder="Pesquisar origem, documento, tipo..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Nova entrada</button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1020px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="p-3"># / Data</th>
                                    <th class="p-3">Tipo / Documento</th>
                                    <th class="p-3">Origem / Responsável</th>
                                    <th class="p-3">Itens</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3">Ações</th>
                                </tr>
                            </thead>
                            <tbody id="listaEntradasEstoque">
                                <?php foreach ($entradas as $ent): ?>
                                    <?php
                                    $idM = (int) $ent['idMovimentacaoEstoque'];
                                    $origemResumo = trim((string) ($ent['nomeDoador'] ?: ($ent['nomeFornecedor'] ?: ($ent['origemDestino'] ?: 'Não informada'))));
                                    $cancelada = $ent['statusMovimentacao'] === 'Cancelada';
                                    $detJson = json_encode([
                                        'id' => $idM,
                                        'tipo' => (string) $ent['subtipoMovimentacao'],
                                        'data' => date('d/m/Y H:i', strtotime((string) $ent['dataMovimentacao'])),
                                        'documento' => (string) ($ent['numeroDocumento'] ?: '—'),
                                        'origem' => $origemResumo,
                                        'local' => (string) ($ent['nomeLocal'] ?: 'Local padrão de cada item'),
                                        'responsavel' => (string) ($ent['nomeColaborador'] ?: $ent['criadoPorNome']),
                                        'status' => (string) $ent['statusMovimentacao'],
                                        'motivoCancelamento' => (string) ($ent['motivoCancelamento'] ?? ''),
                                        'observacoes' => (string) ($ent['observacoes'] ?? ''),
                                        'criado' => $formatarAuditoria($ent['idUsuarioCriacao'], $ent['criadoPorNome'], $ent['criadoEm']),
                                        'alterado' => $formatarAuditoria($ent['idUsuarioAlteracao'], $ent['alteradoPorNome'], $ent['atualizadoEm']),
                                        'itens' => $itensPorEntrada[$idM] ?? [],
                                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                                    ?>
                                    <tr class="border-b hover:bg-gray-50 <?php echo $cancelada ? 'bg-rose-50/30 opacity-70' : ''; ?>">
                                        <td class="whitespace-nowrap p-3">
                                            <span class="font-bold text-gray-800">#<?php echo $idM; ?></span>
                                            <span class="block text-xs text-gray-500"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $ent['dataMovimentacao']))); ?></span>
                                        </td>
                                        <td class="p-3">
                                            <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-800"><?php echo appEscape((string) $ent['subtipoMovimentacao']); ?></span>
                                            <?php if (!empty($ent['numeroDocumento'])): ?>
                                                <span class="mt-1 block text-xs text-gray-500">Doc.: <?php echo appEscape((string) $ent['numeroDocumento']); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-3">
                                            <p class="font-medium text-gray-800"><?php echo appEscape($origemResumo); ?></p>
                                            <p class="text-xs text-gray-500">Rec.: <?php echo appEscape((string) ($ent['nomeColaborador'] ?: $ent['criadoPorNome'])); ?></p>
                                        </td>
                                        <td class="whitespace-nowrap p-3 font-semibold text-gray-700">
                                            <?php echo (int) $ent['totalLinhas']; ?> item(ns)
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?php echo $cancelada ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'; ?>">
                                                <?php echo appEscape((string) $ent['statusMovimentacao']); ?>
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-1.5">
                                                <button type="button" data-ver-entrada="<?php echo appEscape($detJson); ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                                    <i class="ph ph-eye text-base" aria-hidden="true"></i> Detalhes
                                                </button>
                                                <button type="button" data-abrir-doc="<?php echo appEscape(appTabUrl($urlAtual . '?comprovante=' . $idM)); ?>" data-titulo-doc="Comprovante de Entrada #<?php echo $idM; ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-teal-200 bg-teal-50 px-2.5 py-1.5 text-xs font-semibold text-teal-800 hover:bg-teal-100" title="Imprimir comprovante de recebimento">
                                                    <i class="ph ph-receipt text-base" aria-hidden="true"></i> Recibo
                                                </button>
                                                <button type="button" data-abrir-doc="<?php echo appEscape(appTabUrl($urlAtual . '?etiquetas=' . $idM)); ?>" data-titulo-doc="Etiquetas Térmicas — Entrada #<?php echo $idM; ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100" title="Imprimir etiquetas 80x50mm de lote e validade">
                                                    <i class="ph ph-tag text-base" aria-hidden="true"></i> Etiquetas
                                                </button>
                                                <?php if (!$cancelada): ?>
                                                    <button type="button" data-estornar-entrada="<?php echo $idM; ?>"
                                                            class="inline-flex h-8 w-8 items-center justify-center rounded border border-rose-200 text-rose-600 hover:bg-rose-50"
                                                            aria-label="Estornar entrada" title="Estornar entrada">
                                                        <i class="ph ph-arrow-counter-clockwise text-base" aria-hidden="true"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$entradas): ?>
                                    <tr><td colspan="6" class="p-8 text-center text-gray-500">Nenhuma entrada registrada até o momento.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        </main>
    </div>

    <!-- Modal Detalhes da Entrada -->
    <div id="modalDetalhesEntrada" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex max-h-[88vh] w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b px-5 py-3.5">
                <h2 id="tituloDetalhesEntrada" class="text-base font-bold text-gray-800">Detalhes da Entrada</h2>
                <button type="button" data-fechar-modal="modalDetalhesEntrada" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
            </div>
            <div id="corpoDetalhesEntrada" class="space-y-4 overflow-y-auto p-5 text-sm"></div>
        </div>
    </div>

    <!-- Modal Impressão (Comprovante ou Etiquetas) -->
    <div id="modalDocEntrada" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex h-[85vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b px-5 py-3">
                <h2 id="tituloDocEntrada" class="text-base font-bold text-gray-800">Documento</h2>
                <div class="flex items-center gap-2">
                    <button type="button" id="btnImprimirIframeEntrada" class="inline-flex items-center gap-1.5 rounded bg-elo-teal px-3 py-1.5 text-xs font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-printer text-base"></i> Imprimir
                    </button>
                    <button type="button" data-fechar-modal="modalDocEntrada" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
                </div>
            </div>
            <iframe id="iframeDocEntrada" class="min-h-0 flex-1 w-full border-0 bg-slate-200"></iframe>
        </div>
    </div>

    <!-- Modal Estorno -->
    <div id="modalEstornoEntrada" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <form method="post" class="w-full max-w-md overflow-hidden rounded-xl bg-white shadow-2xl">
            <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
            <input type="hidden" name="acao" value="cancelar">
            <input type="hidden" name="idMovimentacaoEstoque" id="estornoIdEntrada" value="0">
            <div class="flex items-center justify-between border-b px-5 py-3.5">
                <h2 class="text-base font-bold text-rose-800">Estornar Entrada de Estoque</h2>
                <button type="button" data-fechar-modal="modalEstornoEntrada" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
            </div>
            <div class="space-y-3 p-5 text-sm">
                <p class="text-gray-600">Esta ação reverterá o saldo adicionado por esta entrada nos itens e lotes correspondentes.</p>
                <label class="block font-medium text-gray-700">Motivo do estorno *
                    <input name="motivoCancelamento" required maxlength="255" placeholder="Ex.: Lançamento duplicado, quantidade incorreta..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t bg-gray-50 px-5 py-3">
                <button type="button" data-fechar-modal="modalEstornoEntrada" class="rounded border border-gray-300 px-4 py-2 text-xs font-medium text-gray-700 hover:bg-gray-100">Cancelar</button>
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
            const tbody = document.getElementById('tbodyItensEntrada');
            const btnAdd = document.getElementById('btnAddLinhaEntrada');
            const inpScan = document.getElementById('inputScanEntrada');
            const selSubtipo = document.getElementById('selectSubtipoEntrada');
            const wrapDoador = document.getElementById('wrapDoadorEntrada');
            const wrapFornecedor = document.getElementById('wrapFornecedorEntrada');

            const syncSubtipo = () => {
                const v = selSubtipo?.value || '';
                wrapDoador?.classList.toggle('hidden', v !== 'Doação');
                wrapFornecedor?.classList.toggle('hidden', v !== 'Compra');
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
                inpBusca.id = `entradaItemBusca_${seqLinha}`;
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
                    const lbl = `${it.id} - ${it.nome}${it.dosagem ? ' (' + it.dosagem + ')' : ''} · ${it.categoria}`;
                    optBtn.dataset.label = lbl;
                    optBtn.dataset.search = `${lbl} ${it.ean || ''}`;
                    optBtn.className = 'block w-full px-2.5 py-1.5 text-left text-xs text-gray-800 hover:bg-elo-teal/10';
                    optBtn.textContent = lbl;
                    results.append(optBtn);
                });

                combo.append(flexRow, selItem, results);
                const infoSpan = document.createElement('div');
                infoSpan.className = 'mt-1 text-[11px] text-gray-500';
                tdItem.append(combo, infoSpan);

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
                inpQtd.placeholder = 'Ex.: 5';
                inpQtd.className = 'w-full rounded border border-gray-300 px-2 py-1.5 text-xs';
                const convBadge = document.createElement('div');
                convBadge.className = 'mt-1 text-[11px] font-semibold text-indigo-700';
                tdQtd.append(inpQtd, convBadge);

                const tdLote = document.createElement('td');
                tdLote.className = 'p-2';
                const inpLote = document.createElement('input');
                inpLote.type = 'text';
                inpLote.name = 'numeroLote[]';
                inpLote.maxLength = 60;
                inpLote.placeholder = 'Ex.: L2026A';
                inpLote.className = 'w-full rounded border border-gray-300 px-2 py-1.5 text-xs';
                tdLote.append(inpLote);

                const tdVal = document.createElement('td');
                tdVal.className = 'p-2';
                const inpVal = document.createElement('input');
                inpVal.type = 'date';
                inpVal.name = 'dataValidade[]';
                inpVal.className = 'w-full rounded border border-gray-300 px-2 py-1.5 text-xs';
                const valHint = document.createElement('div');
                valHint.className = 'mt-1 text-[10px] font-semibold text-amber-700';
                tdVal.append(inpVal, valHint);

                const tdValor = document.createElement('td');
                tdValor.className = 'p-2';
                const inpValor = document.createElement('input');
                inpValor.type = 'text';
                inpValor.inputMode = 'decimal';
                inpValor.name = 'valorUnitario[]';
                inpValor.placeholder = '0,00';
                inpValor.className = 'w-full rounded border border-gray-300 px-2 py-1.5 text-xs';
                tdValor.append(inpValor);

                const tdRm = document.createElement('td');
                tdRm.className = 'p-2 text-center';
                const btnRm = document.createElement('button');
                btnRm.type = 'button';
                btnRm.className = 'inline-flex h-7 w-7 items-center justify-center rounded border border-rose-200 text-rose-600 hover:bg-rose-50';
                btnRm.innerHTML = '<i class="ph ph-trash text-sm"></i>';
                btnRm.addEventListener('click', () => {
                    if (tbody.children.length > 1) tr.remove();
                });
                tdRm.append(btnRm);

                const atualizarLinha = () => {
                    const it = itensMap.get(selItem.value);
                    const modoAnterior = selUn.value;
                    selUn.replaceChildren();
                    if (!it) {
                        const o = document.createElement('option');
                        o.value = 'base';
                        o.textContent = '—';
                        selUn.append(o);
                        infoSpan.textContent = '';
                        convBadge.textContent = '';
                        inpVal.required = false;
                        valHint.textContent = '';
                        return;
                    }
                    if (it.unEmb && it.fator > 0) {
                        const oEmb = document.createElement('option');
                        oEmb.value = 'embalagem';
                        oEmb.textContent = `${it.unEmb} (× ${formatNum(it.fator)} ${it.unBase})`;
                        selUn.append(oEmb);
                    }
                    const oBase = document.createElement('option');
                    oBase.value = 'base';
                    oBase.textContent = `${it.unBase} (un. base)`;
                    selUn.append(oBase);
                    if (modoAnterior === 'base' || modoAnterior === 'embalagem') {
                        if ([...selUn.options].some((o) => o.value === modoAnterior)) selUn.value = modoAnterior;
                    }

                    infoSpan.textContent = `Saldo atual: ${formatNum(it.saldo)} ${it.unBase}`;
                    inpVal.required = it.controlaValidade;
                    valHint.textContent = it.controlaValidade ? 'Obrigatória p/ este item' : '';
                    atualizarConversao();
                };

                const atualizarConversao = () => {
                    const it = itensMap.get(selItem.value);
                    if (!it) { convBadge.textContent = ''; return; }
                    const q = Number((inpQtd.value || '').trim().replace(/\./g, '').replace(',', '.'));
                    if (!(q > 0)) { convBadge.textContent = ''; return; }
                    if (selUn.value === 'embalagem' && it.unEmb && it.fator > 0) {
                        convBadge.textContent = `= +${formatNum(q * it.fator)} ${it.unBase}`;
                    } else {
                        convBadge.textContent = `+${formatNum(q)} ${it.unBase}`;
                    }
                };

                selItem.addEventListener('change', atualizarLinha);
                selUn.addEventListener('change', atualizarConversao);
                inpQtd.addEventListener('input', atualizarConversao);

                tr.append(tdItem, tdUn, tdQtd, tdLote, tdVal, tdValor, tdRm);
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

            // Leitor de código de barras USB
            inpScan?.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                const cod = inpScan.value.trim();
                if (!cod) return;
                const found = itensCatalogo.find((i) => i.ean && i.ean.toLowerCase() === cod.toLowerCase());
                if (!found) {
                    window.alert(`Nenhum item ativo encontrado com o código de barras "${cod}".`);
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

            // Modais (Detalhes, Comprovante/Etiquetas, Estorno)
            const abrirModal = (id) => {
                const el = document.getElementById(id);
                el?.classList.remove('hidden');
                el?.classList.add('flex');
            };
            const fecharModal = (id) => {
                const el = document.getElementById(id);
                el?.classList.add('hidden');
                el?.classList.remove('flex');
            };
            document.querySelectorAll('[data-fechar-modal]').forEach((b) => {
                b.addEventListener('click', () => fecharModal(b.dataset.fecharModal));
            });

            document.querySelectorAll('[data-ver-entrada]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const d = JSON.parse(btn.dataset.verEntrada || '{}');
                    document.getElementById('tituloDetalhesEntrada').textContent = `Entrada #${d.id} · ${d.tipo}`;
                    const box = document.getElementById('corpoDetalhesEntrada');
                    box.replaceChildren();

                    const meta = document.createElement('div');
                    meta.className = 'grid gap-2 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs sm:grid-cols-2';
                    [
                        ['Data / Hora', d.data],
                        ['Status', d.status],
                        ['Origem / Doador / Fornecedor', d.origem],
                        ['Nº Documento', d.documento],
                        ['Local', d.local],
                        ['Recebido por', d.responsavel],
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
                    tbl.innerHTML = '<thead class="bg-gray-100 text-gray-600"><tr><th class="border p-2 text-left">Item</th><th class="border p-2">Lote / Validade</th><th class="border p-2 text-right">Lançado</th><th class="border p-2 text-right">Estoque</th><th class="border p-2 text-right">Saldo</th></tr></thead><tbody></tbody>';
                    const tb = tbl.querySelector('tbody');
                    (d.itens || []).forEach((it) => {
                        const tr = document.createElement('tr');
                        [it.nome, `${it.lote} · ${it.validade}`, it.lancado, it.base, it.saldo].forEach((txt, i) => {
                            const td = document.createElement('td');
                            td.className = `border p-2 ${i >= 2 ? 'text-right tabular-nums' : ''} ${i === 3 ? 'font-bold text-emerald-700' : ''}`;
                            td.textContent = txt;
                            tr.append(td);
                        });
                        tb.append(tr);
                    });
                    box.append(tbl);
                    abrirModal('modalDetalhesEntrada');
                });
            });

            const iframeDoc = document.getElementById('iframeDocEntrada');
            document.querySelectorAll('[data-abrir-doc]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    document.getElementById('tituloDocEntrada').textContent = btn.dataset.tituloDoc || 'Documento';
                    if (iframeDoc) iframeDoc.src = btn.dataset.abrirDoc;
                    abrirModal('modalDocEntrada');
                });
            });
            document.getElementById('btnImprimirIframeEntrada')?.addEventListener('click', () => {
                iframeDoc?.contentWindow?.focus();
                iframeDoc?.contentWindow?.print();
            });

            document.querySelectorAll('[data-estornar-entrada]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    document.getElementById('estornoIdEntrada').value = btn.dataset.estornarEntrada;
                    abrirModal('modalEstornoEntrada');
                });
            });
        })();
    </script>
</body>
</html>
