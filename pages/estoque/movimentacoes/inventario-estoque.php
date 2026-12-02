<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.movimentacoes/inventario-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/estoque/movimentacoes/inventario-estoque.php';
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
        throw new InvalidArgumentException('Data e hora do inventário inválidas.');
    }
    return $v;
};

// Impressão / Exportação PDF oficial de um Balanço Físico concluído (GET ?imprimir=ID ou ?pdf=ID)
$idImprimir = is_scalar($_GET['imprimir'] ?? null) ? filter_var($_GET['imprimir'], FILTER_VALIDATE_INT) : false;
$idPdf = is_scalar($_GET['pdf'] ?? null) ? filter_var($_GET['pdf'], FILTER_VALIDATE_INT) : false;
if (($idImprimir && $idImprimir > 0) || ($idPdf && $idPdf > 0)) {
    $idDocInv = $idPdf ?: $idImprimir;
    $modoPdf = (bool) ($idPdf && $idPdf > 0);

    $stInvDoc = $pdo->prepare(
        'SELECT inv.*,
                l.nomeLocal,
                c.nomeCategoria,
                uc.nomeCompleto AS criadoPorNome,
                ua.nomeCompleto AS alteradoPorNome
         FROM tbInventarioEstoque inv
         LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = inv.idLocalEstoque
         LEFT JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = inv.idCategoriaEstoque
         INNER JOIN tbUsuario uc ON uc.idUsuario = inv.idUsuarioCriacao
         LEFT JOIN tbUsuario ua ON ua.idUsuario = inv.idUsuarioAlteracao
         WHERE inv.idInventarioEstoque = :id
         LIMIT 1'
    );
    $stInvDoc->execute(['id' => $idDocInv]);
    $invDoc = $stInvDoc->fetch(PDO::FETCH_ASSOC);
    if (!$invDoc) {
        http_response_code(404);
        exit('Balanço físico não encontrado.');
    }

    $stItensInvDoc = $pdo->prepare(
        'SELECT ii.*, i.nomeItem, i.dosagemConcentracao, i.unidadeMedida, i.codigoBarras,
                cat.nomeCategoria, COALESCE(loc.nomeLocal, \'Sem local padrão\') AS nomeLocal
         FROM tbInventarioEstoqueItem ii
         INNER JOIN tbItemEstoque i ON i.idItemEstoque = ii.idItemEstoque
         INNER JOIN tbCategoriaEstoque cat ON cat.idCategoriaEstoque = i.idCategoriaEstoque
         LEFT JOIN tbLocalEstoque loc ON loc.idLocalEstoque = i.idLocalPadrao
         WHERE ii.idInventarioEstoque = :id
         ORDER BY (ABS(ii.diferenca) > 0) DESC, cat.nomeCategoria ASC, i.nomeItem ASC'
    );
    $stItensInvDoc->execute(['id' => $idDocInv]);
    $itensDoc = $stItensInvDoc->fetchAll(PDO::FETCH_ASSOC);

    $inst = $pdo->query(
        'SELECT nomeFantasia, razaoSocial, cnpj, cidade, uf
         FROM tbInformacoesInstituicao
         WHERE idInformacoes = 1
         LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC) ?: [];
    $nomeInst = trim((string) ($inst['nomeFantasia'] ?? '')) ?: trim((string) ($inst['razaoSocial'] ?? '')) ?: 'Sistema Elo';
    $cnpjDigits = preg_replace('/\D+/', '', (string) ($inst['cnpj'] ?? '')) ?? '';
    $cnpjFmt = strlen($cnpjDigits) === 14
        ? substr($cnpjDigits, 0, 2) . '.' . substr($cnpjDigits, 2, 3) . '.' . substr($cnpjDigits, 5, 3) . '/' . substr($cnpjDigits, 8, 4) . '-' . substr($cnpjDigits, 12, 2)
        : '';
    $cidadeUf = trim(implode('/', array_filter([trim((string) ($inst['cidade'] ?? '')), trim((string) ($inst['uf'] ?? ''))])));

    $totalConf = count($itensDoc);
    $qtdOk = 0;
    $qtdSobras = 0;
    $qtdFaltas = 0;
    $itensDivergentes = [];
    foreach ($itensDoc as $itd) {
        $d = (float) $itd['diferenca'];
        if (abs($d) < 0.0005) {
            $qtdOk++;
        } else {
            $itensDivergentes[] = $itd;
            if ($d > 0) {
                $qtdSobras++;
            } else {
                $qtdFaltas++;
            }
        }
    }
    $acuracidade = $totalConf > 0 ? (int) round(($qtdOk / $totalConf) * 100) : 100;
    $escopoDoc = implode(' · ', array_filter([
        $invDoc['nomeLocal'] ?: 'Todos os locais',
        $invDoc['nomeCategoria'] ?: 'Todas as categorias',
    ]));

    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="pt-br">
    <head>
        <meta charset="UTF-8">
        <title>Ata de Balanço Físico #<?php echo (int) $invDoc['idInventarioEstoque']; ?></title>
        <style>
            @page { size: A4 portrait; margin: 11mm; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 8.5pt; color: #1f2937; margin: 0; <?php echo !$modoPdf ? 'padding: 16px; background: #f3f4f6;' : ''; ?> }
            <?php if (!$modoPdf): ?>
            .sheet { max-width: 800px; margin: 0 auto; background: #fff; border: 1px solid #d1d5db; padding: 24px; }
            <?php endif; ?>
            .head { border-bottom: 2px solid #007c89; padding-bottom: 4mm; margin-bottom: 4mm; }
            .head-tbl { width: 100%; border-collapse: collapse; }
            .head-tbl td { vertical-align: top; }
            .kicker { font-size: 6.8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: #007c89; margin: 0 0 1mm; }
            h1 { font-size: 13.5pt; margin: 0 0 1mm; text-transform: uppercase; color: #111827; }
            .sub { font-size: 7.6pt; color: #4b5563; margin: 0; }
            .meta { text-align: right; font-size: 7.2pt; color: #4b5563; line-height: 1.5; }
            .kpi-tbl { width: 100%; border-collapse: separate; border-spacing: 2mm 0; margin: 0 -2mm 4mm; }
            .kpi-box { border: 1px solid #cbd5e1; border-radius: 3px; padding: 2.2mm 2.5mm; background: #f8fafc; width: 25%; }
            .kpi-ok { border-color: #6ee7b7; background: #ecfdf5; }
            .kpi-sky { border-color: #7dd3fc; background: #f0f9ff; }
            .kpi-rose { border-color: #fda4af; background: #fff1f2; }
            .kpi-lbl { font-size: 6.3pt; font-weight: bold; text-transform: uppercase; color: #64748b; }
            .kpi-val { font-size: 12pt; font-weight: bold; color: #0f172a; margin-top: 0.6mm; }
            .kpi-sub { font-size: 6.3pt; color: #64748b; margin-top: 0.4mm; }
            .info-box { border: 1px solid #e2e8f0; background: #f8fafc; padding: 2.5mm 3mm; margin-bottom: 4mm; font-size: 7.6pt; line-height: 1.5; }
            .sec-title { font-size: 8.5pt; font-weight: bold; text-transform: uppercase; color: #075b63; border-left: 3px solid #007c89; padding-left: 2mm; margin: 4mm 0 2mm; }
            .sec-title.warn { color: #9f1239; border-left-color: #e11d48; }
            table.data { width: 100%; border-collapse: collapse; margin-bottom: 3.5mm; font-size: 7.5pt; }
            table.data th { background: #1e293b; color: #fff; text-align: left; padding: 1.6mm 2mm; border: 1px solid #1e293b; }
            table.data td { padding: 1.5mm 2mm; border: 1px solid #cbd5e1; vertical-align: top; }
            table.data tr.zebra td { background: #f8fafc; }
            .num { text-align: right; white-space: nowrap; }
            .center { text-align: center; }
            .sub-txt { display: block; font-size: 6.5pt; color: #64748b; margin-top: 0.4mm; }
            .badge { display: inline-block; padding: 0.5mm 1.6mm; border-radius: 8px; font-size: 6.5pt; font-weight: bold; }
            .b-ok { background: #d1fae5; color: #065f46; }
            .b-sobra { background: #e0f2fe; color: #075985; }
            .b-falta { background: #ffe4e6; color: #9f1239; }
            .signs { width: 100%; border-collapse: collapse; margin-top: 12mm; page-break-inside: avoid; }
            .signs td { width: 50%; text-align: center; padding: 0 10mm; font-size: 7.4pt; color: #4b5563; }
            .sign-line { border-top: 1px solid #475569; padding-top: 1.5mm; }
            @media print { body { background: #fff; padding: 0; } .sheet { border: 0; padding: 0; max-width: none; } }
        </style>
    </head>
    <body>
        <div class="sheet">
            <div class="head">
                <table class="head-tbl">
                    <tr>
                        <td style="width: 65%;">
                            <p class="kicker">Sistema Elo · Módulo Estoque · Ata de Balanço Físico</p>
                            <h1>Balanço #<?php echo (int) $invDoc['idInventarioEstoque']; ?> — <?php echo appEscape((string) $invDoc['tituloInventario']); ?></h1>
                            <p class="sub">
                                <strong><?php echo appEscape($nomeInst); ?></strong>
                                <?php if ($cnpjFmt !== ''): ?> · CNPJ <?php echo appEscape($cnpjFmt); ?><?php endif; ?>
                                <?php if ($cidadeUf !== ''): ?> · <?php echo appEscape($cidadeUf); ?><?php endif; ?>
                            </p>
                        </td>
                        <td class="meta" style="width: 35%;">
                            <div><strong>Data do balanço:</strong> <?php echo appEscape(date('d/m/Y H:i', strtotime((string) $invDoc['dataInventario']))); ?></div>
                            <div><strong>Escopo:</strong> <?php echo appEscape($escopoDoc); ?></div>
                            <div><strong>Ajuste gerado:</strong> <?php echo $invDoc['idMovimentacaoAjuste'] ? ('Mov. #' . (int) $invDoc['idMovimentacaoAjuste']) : 'Sem ajuste'; ?></div>
                        </td>
                    </tr>
                </table>
            </div>

            <table class="kpi-tbl">
                <tr>
                    <td class="kpi-box">
                        <div class="kpi-lbl">Itens conferidos</div>
                        <div class="kpi-val"><?php echo $totalConf; ?></div>
                        <div class="kpi-sub">Total auditado</div>
                    </td>
                    <td class="kpi-box kpi-ok">
                        <div class="kpi-lbl">Acuracidade</div>
                        <div class="kpi-val"><?php echo $acuracidade; ?>%</div>
                        <div class="kpi-sub"><?php echo $qtdOk; ?> item(ns) sem divergência</div>
                    </td>
                    <td class="kpi-box <?php echo $qtdSobras > 0 ? 'kpi-sky' : ''; ?>">
                        <div class="kpi-lbl">Sobras (+)</div>
                        <div class="kpi-val"><?php echo $qtdSobras; ?></div>
                        <div class="kpi-sub">Físico maior que sistema</div>
                    </td>
                    <td class="kpi-box <?php echo $qtdFaltas > 0 ? 'kpi-rose' : ''; ?>">
                        <div class="kpi-lbl">Faltas (-)</div>
                        <div class="kpi-val"><?php echo $qtdFaltas; ?></div>
                        <div class="kpi-sub">Físico menor que sistema</div>
                    </td>
                </tr>
            </table>

            <div class="info-box">
                <div><strong>Registrado por:</strong> <?php echo appEscape($formatarAuditoria($invDoc['idUsuarioCriacao'], $invDoc['criadoPorNome'], $invDoc['criadoEm'])); ?></div>
                <?php if (!empty($invDoc['observacoes'])): ?>
                    <div><strong>Observações gerais:</strong> <?php echo appEscape((string) $invDoc['observacoes']); ?></div>
                <?php endif; ?>
            </div>

            <?php if ($itensDivergentes): ?>
                <div class="sec-title warn">1. Divergências Identificadas e Ajustadas (<?php echo count($itensDivergentes); ?> item(ns))</div>
                <table class="data">
                    <thead>
                        <tr>
                            <th style="width: 36%;">Item / Especificação</th>
                            <th class="num" style="width: 14%;">Sistema</th>
                            <th class="num" style="width: 14%;">Físico</th>
                            <th class="center" style="width: 16%;">Diferença</th>
                            <th style="width: 20%;">Observação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $idxD = 0; foreach ($itensDivergentes as $dv): ?>
                            <?php $diff = (float) $dv['diferenca']; ?>
                            <tr class="<?php echo $idxD++ % 2 === 1 ? 'zebra' : ''; ?>">
                                <td>
                                    <strong><?php echo appEscape((string) $dv['nomeItem']); ?></strong>
                                    <?php if (!empty($dv['dosagemConcentracao'])): ?> (<?php echo appEscape((string) $dv['dosagemConcentracao']); ?>)<?php endif; ?>
                                    <span class="sub-txt"><?php echo appEscape($dv['nomeCategoria'] . ' · ' . $dv['nomeLocal']); ?></span>
                                </td>
                                <td class="num"><?php echo appEscape($formatarQtd($dv['saldoSistema']) . ' ' . $dv['unidadeMedida']); ?></td>
                                <td class="num"><strong><?php echo appEscape($formatarQtd($dv['saldoContado']) . ' ' . $dv['unidadeMedida']); ?></strong></td>
                                <td class="center">
                                    <span class="badge <?php echo $diff > 0 ? 'b-sobra' : 'b-falta'; ?>">
                                        <?php echo ($diff > 0 ? '+' : '') . appEscape($formatarQtd($diff) . ' ' . $dv['unidadeMedida']); ?>
                                    </span>
                                </td>
                                <td><?php echo appEscape((string) ($dv['observacaoItem'] ?: '—')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <div class="sec-title"><?php echo $itensDivergentes ? '2' : '1'; ?>. Relação Completa de Itens Conferidos (<?php echo $totalConf; ?>)</div>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 36%;">Item / Categoria</th>
                        <th class="num" style="width: 14%;">Saldo Sistema</th>
                        <th class="num" style="width: 14%;">Contagem Física</th>
                        <th class="center" style="width: 16%;">Diferença</th>
                        <th style="width: 20%;">Observação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $idxT = 0; foreach ($itensDoc as $itd): ?>
                        <?php
                        $diff = (float) $itd['diferenca'];
                        $ok = abs($diff) < 0.0005;
                        $bCls = $ok ? 'b-ok' : ($diff > 0 ? 'b-sobra' : 'b-falta');
                        $diffTxt = $ok ? '0 (OK)' : (($diff > 0 ? '+' : '') . $formatarQtd($diff) . ' ' . $itd['unidadeMedida']);
                        ?>
                        <tr class="<?php echo $idxT++ % 2 === 1 ? 'zebra' : ''; ?>">
                            <td>
                                <strong><?php echo appEscape((string) $itd['nomeItem']); ?></strong>
                                <?php if (!empty($itd['dosagemConcentracao'])): ?> (<?php echo appEscape((string) $itd['dosagemConcentracao']); ?>)<?php endif; ?>
                                <span class="sub-txt"><?php echo appEscape($itd['nomeCategoria'] . ' · ' . $itd['nomeLocal']); ?></span>
                            </td>
                            <td class="num"><?php echo appEscape($formatarQtd($itd['saldoSistema']) . ' ' . $itd['unidadeMedida']); ?></td>
                            <td class="num"><strong><?php echo appEscape($formatarQtd($itd['saldoContado']) . ' ' . $itd['unidadeMedida']); ?></strong></td>
                            <td class="center"><span class="badge <?php echo $bCls; ?>"><?php echo appEscape($diffTxt); ?></span></td>
                            <td><?php echo appEscape((string) ($itd['observacaoItem'] ?: '—')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <table class="signs">
                <tr>
                    <td><div class="sign-line">Responsável pela contagem / Estoque<br><?php echo appEscape((string) $invDoc['criadoPorNome']); ?></div></td>
                    <td><div class="sign-line">Coordenação / Conferência<br>Data: ____/____/________</div></td>
                </tr>
            </table>
        </div>
    </body>
    </html>
    <?php
    $htmlBalanco = (string) ob_get_clean();

    if ($modoPdf) {
        $autoloadPath = __DIR__ . '/../../../vendor/autoload.php';
        if (!is_file($autoloadPath)) {
            http_response_code(500);
            exit('Biblioteca de geração de PDF indisponível.');
        }
        require_once $autoloadPath;

        $pdfOptions = new \Dompdf\Options();
        $pdfOptions->set('defaultFont', 'DejaVu Sans');
        $pdfOptions->set('isRemoteEnabled', false);
        $dompdf = new \Dompdf\Dompdf($pdfOptions);
        $dompdf->loadHtml($htmlBalanco, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream('balanco-fisico-' . $idDocInv . '-' . date('Ymd') . '.pdf', ['Attachment' => true]);
        exit;
    }

    echo $htmlBalanco;
    exit;
}

$filtroLocal = is_scalar($_GET['local'] ?? null) ? (int) $_GET['local'] : 0;
$filtroCategoria = is_scalar($_GET['categoria'] ?? null) ? (int) $_GET['categoria'] : 0;
$formEnviado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acao = $textoPost('acao');

    try {
        if ($acao === 'finalizar') {
            $formEnviado = true;
            $titulo = $textoPost('tituloInventario');
            $dataInv = $validarDataHoraSql($textoPost('dataInventario'));
            $idLocalRaw = $textoPost('idLocalEstoque');
            $idLocal = $idLocalRaw !== '' ? filter_var($idLocalRaw, FILTER_VALIDATE_INT) : null;
            $idCatRaw = $textoPost('idCategoriaEstoque');
            $idCat = $idCatRaw !== '' ? filter_var($idCatRaw, FILTER_VALIDATE_INT) : null;
            $observacoes = $textoPost('observacoes');

            if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 150) {
                throw new InvalidArgumentException('Informe o título do balanço (até 150 caracteres).');
            }
            if (($idLocalRaw !== '' && (!$idLocal || $idLocal < 1))
                || ($idCatRaw !== '' && (!$idCat || $idCat < 1))
                || mb_strlen($observacoes, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Confira os dados do cabeçalho do inventário.');
            }

            $contagensRaw = $_POST['contagem'] ?? [];
            $obsItensRaw = $_POST['obsItem'] ?? [];
            if (!is_array($contagensRaw)) {
                throw new InvalidArgumentException('Nenhuma contagem foi informada.');
            }

            $itensContados = [];
            foreach ($contagensRaw as $idKey => $valorStr) {
                $idItem = filter_var($idKey, FILTER_VALIDATE_INT);
                if (!$idItem || $idItem < 1 || !is_scalar($valorStr)) {
                    continue;
                }
                $txtVal = trim((string) $valorStr);
                if ($txtVal === '') {
                    continue;
                }
                $qtdContada = $parseDecimal($txtVal);
                if ($qtdContada === null) {
                    throw new InvalidArgumentException('Quantidade contada inválida para o item #' . $idItem . '.');
                }
                $obsIt = is_array($obsItensRaw) && is_scalar($obsItensRaw[$idKey] ?? null)
                    ? trim((string) $obsItensRaw[$idKey])
                    : '';
                if (mb_strlen($obsIt, 'UTF-8') > 255) {
                    throw new InvalidArgumentException('A observação do item #' . $idItem . ' deve ter até 255 caracteres.');
                }
                $itensContados[(int) $idItem] = [
                    'saldoContado' => $qtdContada,
                    'obs' => $obsIt,
                ];
            }

            if (!$itensContados) {
                throw new InvalidArgumentException('Preencha a contagem física de pelo menos um item para finalizar o balanço.');
            }

            $pdo->beginTransaction();

            $stLockItem = $pdo->prepare(
                'SELECT idItemEstoque, nomeItem, idLocalPadrao, unidadeMedida, quantidadeAtual, controlaValidade
                 FROM tbItemEstoque
                 WHERE idItemEstoque = :id AND ativo = 1
                 FOR UPDATE'
            );
            $stUpdItem = $pdo->prepare(
                'UPDATE tbItemEstoque SET quantidadeAtual = :saldo, idUsuarioAlteracao = :uid WHERE idItemEstoque = :id'
            );
            $stLotesFefo = $pdo->prepare(
                'SELECT idLoteEstoque, quantidadeAtual
                 FROM tbLoteEstoque
                 WHERE idItemEstoque = :item AND quantidadeAtual > 0
                 ORDER BY (dataValidade IS NULL) ASC, dataValidade ASC, idLoteEstoque ASC
                 FOR UPDATE'
            );
            $stUpdLote = $pdo->prepare(
                'UPDATE tbLoteEstoque SET quantidadeAtual = :qtd, idUsuarioAlteracao = :uid WHERE idLoteEstoque = :id'
            );
            $stInsLoteAjuste = $pdo->prepare(
                'INSERT INTO tbLoteEstoque
                    (idItemEstoque, idLocalEstoque, numeroLote, dataValidade, quantidadeAtual, observacoes, idUsuarioCriacao)
                 VALUES
                    (:item, :loc, :lote, NULL, :qtd, :obs, :uid)'
            );

            $resultadosItens = [];
            $divergentes = [];
            foreach ($itensContados as $idItem => $dadosCont) {
                $stLockItem->execute(['id' => $idItem]);
                $itRow = $stLockItem->fetch(PDO::FETCH_ASSOC);
                if (!$itRow) {
                    continue;
                }
                $saldoSis = (float) $itRow['quantidadeAtual'];
                $saldoCont = (float) $dadosCont['saldoContado'];
                $diff = round($saldoCont - $saldoSis, 3);

                $reg = [
                    'idItemEstoque' => $idItem,
                    'idLocalPadrao' => $itRow['idLocalPadrao'],
                    'unidadeMedida' => (string) $itRow['unidadeMedida'],
                    'controlaValidade' => (int) $itRow['controlaValidade'] === 1,
                    'saldoSistema' => $saldoSis,
                    'saldoContado' => $saldoCont,
                    'diferenca' => $diff,
                    'obs' => $dadosCont['obs'],
                ];
                $resultadosItens[] = $reg;
                if (abs($diff) > 0.0005) {
                    $divergentes[] = $reg;
                }
            }

            if (!$resultadosItens) {
                throw new InvalidArgumentException('Nenhum item ativo válido foi encontrado para o balanço.');
            }

            $idMovAjuste = null;
            if ($divergentes) {
                $insMov = $pdo->prepare(
                    'INSERT INTO tbMovimentacaoEstoque
                        (tipoMovimentacao, subtipoMovimentacao, dataMovimentacao, numeroDocumento,
                         origemDestino, idLocalEstoque, observacoes, statusMovimentacao, idUsuarioCriacao)
                     VALUES
                        (\'Ajuste\', \'Inventário / Balanço\', :dataMov, :doc,
                         :origem, :loc, :obs, \'Concluída\', :uid)'
                );
                $insMov->execute([
                    'dataMov' => $dataInv,
                    'doc' => 'INV-' . date('Ymd-Hi', strtotime($dataInv)),
                    'origem' => $titulo,
                    'loc' => $idLocal ? (int) $idLocal : null,
                    'obs' => $observacoes !== '' ? $observacoes : 'Ajuste automático gerado pelo Inventário / Balanço Físico.',
                    'uid' => (int) $usuarioAtual['idUsuario'],
                ]);
                $idMovAjuste = (int) $pdo->lastInsertId();

                $stInsMovItem = $pdo->prepare(
                    'INSERT INTO tbMovimentacaoEstoqueItem
                        (idMovimentacaoEstoque, idItemEstoque, idLoteEstoque, unidadeInformada, fatorAplicado,
                         quantidadeInformada, quantidadeBase, direcaoAjuste, saldoAnterior, saldoPosterior, observacaoItem)
                     VALUES
                        (:mov, :item, :lote, :un, 1.000,
                         :qtd, :qtdBase, :dir, :sAnt, :sPos, :obs)'
                );

                foreach ($divergentes as $dv) {
                    $absDiff = abs($dv['diferenca']);
                    $dir = $dv['diferenca'] > 0 ? 'Entrada' : 'Saída';
                    $idLoteAjuste = null;

                    if ($dir === 'Saída') {
                        // Se houve falta no físico, abate dos lotes existentes em ordem FEFO
                        $stLotesFefo->execute(['item' => $dv['idItemEstoque']]);
                        $rest = $absDiff;
                        foreach ($stLotesFefo->fetchAll(PDO::FETCH_ASSOC) as $lt) {
                            if ($rest <= 0.0001) {
                                break;
                            }
                            $disp = (float) $lt['quantidadeAtual'];
                            $abate = min($rest, $disp);
                            $stUpdLote->execute([
                                'qtd' => max(0.0, round($disp - $abate, 3)),
                                'uid' => (int) $usuarioAtual['idUsuario'],
                                'id' => (int) $lt['idLoteEstoque'],
                            ]);
                            if ($idLoteAjuste === null) {
                                $idLoteAjuste = (int) $lt['idLoteEstoque'];
                            }
                            $rest = round($rest - $abate, 3);
                        }
                    } elseif ($dv['controlaValidade']) {
                        // Se houve sobra em item com controle de lote, cria lote de ajuste rastreável
                        $stInsLoteAjuste->execute([
                            'item' => $dv['idItemEstoque'],
                            'loc' => $idLocal ? (int) $idLocal : ($dv['idLocalPadrao'] ? (int) $dv['idLocalPadrao'] : null),
                            'lote' => 'AJUSTE-' . date('Ymd', strtotime($dataInv)),
                            'qtd' => $absDiff,
                            'obs' => 'Sobra identificada no inventário: ' . $titulo,
                            'uid' => (int) $usuarioAtual['idUsuario'],
                        ]);
                        $idLoteAjuste = (int) $pdo->lastInsertId();
                    }

                    $stUpdItem->execute([
                        'saldo' => $dv['saldoContado'],
                        'uid' => (int) $usuarioAtual['idUsuario'],
                        'id' => $dv['idItemEstoque'],
                    ]);

                    $stInsMovItem->execute([
                        'mov' => $idMovAjuste,
                        'item' => $dv['idItemEstoque'],
                        'lote' => $idLoteAjuste,
                        'un' => $dv['unidadeMedida'],
                        'qtd' => $absDiff,
                        'qtdBase' => $absDiff,
                        'dir' => $dir,
                        'sAnt' => $dv['saldoSistema'],
                        'sPos' => $dv['saldoContado'],
                        'obs' => $dv['obs'] !== '' ? $dv['obs'] : null,
                    ]);
                }
            }

            $insInv = $pdo->prepare(
                'INSERT INTO tbInventarioEstoque
                    (tituloInventario, idLocalEstoque, idCategoriaEstoque, dataInventario,
                     totalItensContados, totalDivergencias, idMovimentacaoAjuste, observacoes, idUsuarioCriacao)
                 VALUES
                    (:titulo, :loc, :cat, :dataInv,
                     :totItens, :totDiv, :idMov, :obs, :uid)'
            );
            $insInv->execute([
                'titulo' => $titulo,
                'loc' => $idLocal ? (int) $idLocal : null,
                'cat' => $idCat ? (int) $idCat : null,
                'dataInv' => $dataInv,
                'totItens' => count($resultadosItens),
                'totDiv' => count($divergentes),
                'idMov' => $idMovAjuste,
                'obs' => $observacoes !== '' ? $observacoes : null,
                'uid' => (int) $usuarioAtual['idUsuario'],
            ]);
            $idInv = (int) $pdo->lastInsertId();

            $insInvItem = $pdo->prepare(
                'INSERT INTO tbInventarioEstoqueItem
                    (idInventarioEstoque, idItemEstoque, saldoSistema, saldoContado, diferenca, observacaoItem)
                 VALUES
                    (:inv, :item, :sis, :cont, :diff, :obs)'
            );
            foreach ($resultadosItens as $r) {
                $insInvItem->execute([
                    'inv' => $idInv,
                    'item' => $r['idItemEstoque'],
                    'sis' => $r['saldoSistema'],
                    'cont' => $r['saldoContado'],
                    'diff' => $r['diferenca'],
                    'obs' => $r['obs'] !== '' ? $r['obs'] : null,
                ]);
            }

            $pdo->commit();

            appRegistrarAuditoria(
                'estoque',
                'criar',
                'Inventário #' . $idInv . ' (' . $titulo . ') finalizado: ' . count($resultadosItens) . ' item(ns), ' . count($divergentes) . ' divergência(s).',
                'tbInventarioEstoque',
                $idInv,
                ['contados' => count($resultadosItens), 'divergencias' => count($divergentes), 'movAjuste' => $idMovAjuste],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('inventario-estoque.php?resultado=concluido#pesquisa'));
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
        error_log('Falha no inventário de estoque: ' . $e->getMessage());
        $erro = 'Não foi possível finalizar o balanço físico.';
    }
}

$locais = $pdo->query('SELECT idLocalEstoque, nomeLocal, tipoLocal FROM tbLocalEstoque WHERE ativo = 1 ORDER BY nomeLocal ASC')->fetchAll(PDO::FETCH_ASSOC);
$categorias = $pdo->query('SELECT idCategoriaEstoque, nomeCategoria, tipoCategoria FROM tbCategoriaEstoque WHERE ativo = 1 ORDER BY nomeCategoria ASC')->fetchAll(PDO::FETCH_ASSOC);

// Itens ativos no recorte selecionado para contagem
$whereIt = ['i.ativo = 1'];
$paramsIt = [];
if ($filtroLocal > 0) {
    $whereIt[] = 'i.idLocalPadrao = :loc';
    $paramsIt['loc'] = $filtroLocal;
}
if ($filtroCategoria > 0) {
    $whereIt[] = 'i.idCategoriaEstoque = :cat';
    $paramsIt['cat'] = $filtroCategoria;
}
$stItens = $pdo->prepare(
    'SELECT i.idItemEstoque, i.nomeItem, i.dosagemConcentracao, i.unidadeMedida,
            i.unidadeEmbalagem, i.fatorConversao, i.quantidadeAtual,
            c.nomeCategoria, COALESCE(l.nomeLocal, \'Sem local padrão\') AS nomeLocal
     FROM tbItemEstoque i
     INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
     LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = i.idLocalPadrao
     WHERE ' . implode(' AND ', $whereIt) . '
     ORDER BY c.nomeCategoria ASC, i.nomeItem ASC'
);
$stItens->execute($paramsIt);
$itensContagem = $stItens->fetchAll(PDO::FETCH_ASSOC);

// Histórico de balanços
$inventarios = $pdo->query(
    'SELECT inv.*,
            l.nomeLocal,
            c.nomeCategoria,
            uc.nomeCompleto AS criadoPorNome,
            ua.nomeCompleto AS alteradoPorNome
     FROM tbInventarioEstoque inv
     LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = inv.idLocalEstoque
     LEFT JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = inv.idCategoriaEstoque
     INNER JOIN tbUsuario uc ON uc.idUsuario = inv.idUsuarioCriacao
     LEFT JOIN tbUsuario ua ON ua.idUsuario = inv.idUsuarioAlteracao
     ORDER BY inv.dataInventario DESC, inv.idInventarioEstoque DESC
     LIMIT 100'
)->fetchAll(PDO::FETCH_ASSOC);

$itensPorInventario = [];
if ($inventarios) {
    $idsInv = array_map(static fn (array $r): int => (int) $r['idInventarioEstoque'], $inventarios);
    $ph = implode(',', array_fill(0, count($idsInv), '?'));
    $stInvDet = $pdo->prepare(
        "SELECT ii.*, i.nomeItem, i.unidadeMedida, i.dosagemConcentracao
         FROM tbInventarioEstoqueItem ii
         INNER JOIN tbItemEstoque i ON i.idItemEstoque = ii.idItemEstoque
         WHERE ii.idInventarioEstoque IN ($ph)
         ORDER BY (ABS(ii.diferenca) > 0) DESC, i.nomeItem ASC"
    );
    $stInvDet->execute($idsInv);
    foreach ($stInvDet->fetchAll(PDO::FETCH_ASSOC) as $di) {
        $diff = (float) $di['diferenca'];
        $sinal = $diff > 0 ? '+' : '';
        $itensPorInventario[(int) $di['idInventarioEstoque']][] = [
            'nome' => (string) $di['nomeItem'] . (!empty($di['dosagemConcentracao']) ? ' (' . $di['dosagemConcentracao'] . ')' : ''),
            'sistema' => $formatarQtd($di['saldoSistema']) . ' ' . $di['unidadeMedida'],
            'contado' => $formatarQtd($di['saldoContado']) . ' ' . $di['unidadeMedida'],
            'diferenca' => abs($diff) < 0.0005 ? '0 (OK)' : ($sinal . $formatarQtd($diff) . ' ' . $di['unidadeMedida']),
            'divergiu' => abs($diff) >= 0.0005,
            'sobra' => $diff > 0.0005,
            'obs' => (string) ($di['observacaoItem'] ?? ''),
        ];
    }
}

$kpiTotalBalancos = count($inventarios);
$kpiUltimoDiv = $inventarios ? (int) $inventarios[0]['totalDivergencias'] : 0;
$kpiUltimoData = $inventarios ? date('d/m/Y', strtotime((string) $inventarios[0]['dataInventario'])) : 'Nenhum';
$kpiItensAtivos = (int) $pdo->query('SELECT COUNT(*) FROM tbItemEstoque WHERE ativo = 1')->fetchColumn();

$abaInicial = ($formEnviado || $filtroLocal > 0 || $filtroCategoria > 0 || ($_GET['aba'] ?? '') === 'manutencao')
    ? 'manutencao'
    : 'pesquisa';
$toastSuccess = $resultado === 'concluido' ? 'Balanço físico finalizado e ajustes aplicados ao estoque!' : '';
$toastError = $erro;
$criadoPorPadrao = (int) $usuarioAtual['idUsuario'] . ' - ' . $usuarioAtual['nomeCompleto'] . ' - ' . date('d/m/Y H:i');

$urlFolhaConferencia = appTabUrl(
    $baseUrl . '/pages/estoque/relatorios/itens-estoque.php?' . http_build_query(array_filter([
        'conferencia' => '1',
        'local' => $filtroLocal > 0 ? (string) $filtroLocal : null,
        'categoria' => $filtroCategoria > 0 ? (string) $filtroCategoria : null,
    ]))
);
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
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Inventário e Balanço Físico</h1>

            <!-- KPIs -->
            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-teal-200 bg-teal-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Balanços realizados</p>
                    <p class="mt-1 text-2xl font-bold text-teal-900"><?php echo $kpiTotalBalancos; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiUltimoDiv > 0 ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiUltimoDiv > 0 ? 'text-amber-700' : 'text-slate-500'; ?>">Divergências (último)</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiUltimoDiv > 0 ? 'text-amber-900' : 'text-slate-800'; ?>"><?php echo $kpiUltimoDiv; ?></p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Itens ativos no catálogo</p>
                    <p class="mt-1 text-2xl font-bold text-slate-800"><?php echo $kpiItensAtivos; ?></p>
                </div>
                <div class="rounded-xl border border-indigo-200 bg-indigo-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Último balanço</p>
                    <p class="mt-1 text-2xl font-bold text-indigo-900"><?php echo appEscape($kpiUltimoData); ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <section class="space-y-5 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-lg font-semibold">Nova conferência / balanço físico</h2>
                        <?php if (appCanAccess('estoque.relatorios/itens-estoque', $usuarioAtual)): ?>
                            <a href="<?php echo appEscape($urlFolhaConferencia); ?>" class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-800 hover:bg-indigo-100">
                                <i class="ph ph-clipboard-text text-base"></i> Imprimir folha de conferência (prancheta)
                            </a>
                        <?php endif; ?>
                    </div>

                    <!-- Filtro de escopo da contagem -->
                    <form method="get" class="flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-gray-50 p-3.5">
                        <input type="hidden" name="tabToken" value="<?php echo appEscape((string) (appCurrentTabToken() ?? '')); ?>">
                        <input type="hidden" name="aba" value="manutencao">
                        <?php
                        $comboConfig = [
                            'id' => 'filtroLocalInv',
                            'name' => 'local',
                            'label' => 'Filtrar contagem por Local',
                            'labelClass' => 'block text-xs font-semibold text-gray-600',
                            'wrapperClass' => 'min-w-[220px] flex-1',
                            'placeholder' => 'Todos os locais (digite para filtrar)...',
                            'emptyOptionLabel' => 'Todos os locais',
                            'value' => $filtroLocal > 0 ? (string) $filtroLocal : '',
                            'options' => array_map(static fn (array $l): array => [
                                'value' => (int) $l['idLocalEstoque'],
                                'label' => $l['nomeLocal'] . ' · ' . $l['tipoLocal'],
                            ], $locais),
                        ];
                        include __DIR__ . '/../../../components/searchable-combobox.php';

                        $comboConfig = [
                            'id' => 'filtroCategoriaInv',
                            'name' => 'categoria',
                            'label' => 'Filtrar contagem por Categoria',
                            'labelClass' => 'block text-xs font-semibold text-gray-600',
                            'wrapperClass' => 'min-w-[220px] flex-1',
                            'placeholder' => 'Todas as categorias (digite para filtrar)...',
                            'emptyOptionLabel' => 'Todas as categorias',
                            'value' => $filtroCategoria > 0 ? (string) $filtroCategoria : '',
                            'options' => array_map(static fn (array $c): array => [
                                'value' => (int) $c['idCategoriaEstoque'],
                                'label' => $c['nomeCategoria'] . ' (' . $c['tipoCategoria'] . ')',
                            ], $categorias),
                        ];
                        include __DIR__ . '/../../../components/searchable-combobox.php';
                        ?>
                        <button type="submit" class="rounded-lg border border-elo-teal bg-white px-4 py-2 text-sm font-semibold text-elo-teal hover:bg-elo-teal/10">
                            Carregar itens
                        </button>
                    </form>

                    <!-- Formulário de Finalização do Balanço -->
                    <form method="post" data-confirm="Finalizar o balanço físico e aplicar automaticamente os ajustes de divergência no estoque?" class="space-y-5">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="finalizar">
                        <input type="hidden" name="idLocalEstoque" value="<?php echo $filtroLocal > 0 ? $filtroLocal : ''; ?>">
                        <input type="hidden" name="idCategoriaEstoque" value="<?php echo $filtroCategoria > 0 ? $filtroCategoria : ''; ?>">

                        <div class="grid gap-4 md:grid-cols-3">
                            <label class="text-sm font-medium text-gray-700 md:col-span-2">Título do balanço *
                                <input name="tituloInventario" required maxlength="150"
                                       value="<?php echo appEscape('Balanço Físico — ' . date('d/m/Y')); ?>"
                                       class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                            <label class="text-sm font-medium text-gray-700">Data e hora da contagem *
                                <input type="datetime-local" name="dataInventario" required value="<?php echo appEscape(date('Y-m-d\TH:i')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                        </div>

                        <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-bold text-gray-800">Conferência dos itens (<?php echo count($itensContagem); ?> no recorte)</h3>
                                    <p id="resumoDivergenciaLive" class="text-xs text-gray-500">Deixe em branco os itens não contados; itens divergentes serão ajustados automaticamente.</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" id="btnPreencherSistema" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100">
                                        Copiar saldo do sistema p/ todos
                                    </button>
                                    <button type="button" id="btnLimparContagem" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-100">
                                        Limpar campos
                                    </button>
                                </div>
                            </div>

                            <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                                <table class="w-full min-w-[880px] text-left text-xs">
                                    <thead class="border-b bg-gray-50 text-gray-600">
                                        <tr>
                                            <th class="p-2.5">Item / Local</th>
                                            <th class="p-2.5 text-right">Saldo no sistema</th>
                                            <th class="p-2.5 w-40">Contagem física</th>
                                            <th class="p-2.5 w-36 text-center">Divergência</th>
                                            <th class="p-2.5 w-56">Observação do item</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                        <?php foreach ($itensContagem as $ic): ?>
                                            <?php
                                            $idI = (int) $ic['idItemEstoque'];
                                            $saldoSis = (float) $ic['quantidadeAtual'];
                                            $un = (string) $ic['unidadeMedida'];
                                            ?>
                                            <tr class="hover:bg-gray-50" data-inv-row data-saldo-sistema="<?php echo $saldoSis; ?>" data-unidade="<?php echo appEscape($un); ?>">
                                                <td class="p-2.5">
                                                    <span class="font-semibold text-gray-800" data-preserve-case><?php echo appEscape((string) $ic['nomeItem']); ?></span>
                                                    <?php if (!empty($ic['dosagemConcentracao'])): ?>
                                                        <span class="ml-1 rounded bg-teal-100 px-1.5 py-0.5 text-[10px] font-semibold text-teal-800"><?php echo appEscape((string) $ic['dosagemConcentracao']); ?></span>
                                                    <?php endif; ?>
                                                    <span class="block text-[11px] text-gray-500"><?php echo appEscape($ic['nomeCategoria'] . ' · ' . $ic['nomeLocal']); ?></span>
                                                </td>
                                                <td class="whitespace-nowrap p-2.5 text-right font-bold tabular-nums text-gray-700">
                                                    <?php echo appEscape($formatarQtd($saldoSis) . ' ' . $un); ?>
                                                </td>
                                                <td class="p-2.5">
                                                    <div class="flex items-center gap-1">
                                                        <input type="text" inputmode="decimal"
                                                               name="contagem[<?php echo $idI; ?>]"
                                                               data-input-contagem
                                                               placeholder="Não contado"
                                                               class="w-full rounded border border-gray-300 px-2.5 py-1.5 text-xs focus:border-elo-teal focus:outline-none">
                                                        <span class="text-[11px] font-medium text-gray-500"><?php echo appEscape($un); ?></span>
                                                    </div>
                                                </td>
                                                <td class="p-2.5 text-center">
                                                    <span data-badge-diff class="inline-block rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-500">—</span>
                                                </td>
                                                <td class="p-2.5">
                                                    <input type="text" name="obsItem[<?php echo $idI; ?>]" maxlength="255" placeholder="Motivo da diferença (opcional)" class="w-full rounded border border-gray-200 px-2.5 py-1.5 text-xs">
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$itensContagem): ?>
                                            <tr><td colspan="5" class="p-6 text-center text-gray-500">Nenhum item ativo encontrado para este recorte.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <label class="block text-sm font-medium text-gray-700">Observações gerais do balanço
                            <textarea name="observacoes" maxlength="500" rows="2" placeholder="Equipe participante, intercorrências ou observações gerais..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2"></textarea>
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
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green" <?php echo !$itensContagem ? 'disabled' : ''; ?>>
                                <i class="ph ph-check-square-offset text-lg"></i> Finalizar balanço e ajustar saldos
                            </button>
                        </div>
                    </form>
                </section>
            </section>

            <!-- ABA PESQUISA -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Histórico de balanços físicos</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaInventarios" type="search" placeholder="Pesquisar título, local, responsável..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Novo balanço</button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[920px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="p-3"># / Data</th>
                                    <th class="p-3">Título / Escopo</th>
                                    <th class="p-3 text-center">Contados</th>
                                    <th class="p-3 text-center">Divergências</th>
                                    <th class="p-3">Responsável</th>
                                    <th class="p-3">Ações</th>
                                </tr>
                            </thead>
                            <tbody id="listaInventarios">
                                <?php foreach ($inventarios as $inv): ?>
                                    <?php
                                    $idIv = (int) $inv['idInventarioEstoque'];
                                    $escopo = implode(' · ', array_filter([
                                        $inv['nomeLocal'] ?: 'Todos os locais',
                                        $inv['nomeCategoria'] ?: 'Todas as categorias',
                                    ]));
                                    $detJson = json_encode([
                                        'id' => $idIv,
                                        'titulo' => (string) $inv['tituloInventario'],
                                        'data' => date('d/m/Y H:i', strtotime((string) $inv['dataInventario'])),
                                        'escopo' => $escopo,
                                        'movAjuste' => $inv['idMovimentacaoAjuste'] ? ('Ajuste #' . (int) $inv['idMovimentacaoAjuste']) : 'Sem ajuste necessário',
                                        'observacoes' => (string) ($inv['observacoes'] ?? ''),
                                        'criado' => $formatarAuditoria($inv['idUsuarioCriacao'], $inv['criadoPorNome'], $inv['criadoEm']),
                                        'alterado' => $formatarAuditoria($inv['idUsuarioAlteracao'], $inv['alteradoPorNome'], $inv['atualizadoEm']),
                                        'urlImprimir' => appTabUrl($urlAtual . '?imprimir=' . $idIv),
                                        'urlPdf' => appTabUrl($urlAtual . '?pdf=' . $idIv),
                                        'itens' => $itensPorInventario[$idIv] ?? [],
                                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                                    ?>
                                    <tr class="border-b hover:bg-gray-50">
                                        <td class="whitespace-nowrap p-3">
                                            <span class="font-bold text-gray-800">#<?php echo $idIv; ?></span>
                                            <span class="block text-xs text-gray-500"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $inv['dataInventario']))); ?></span>
                                        </td>
                                        <td class="p-3">
                                            <p class="font-semibold text-gray-800"><?php echo appEscape((string) $inv['tituloInventario']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo appEscape($escopo); ?></p>
                                        </td>
                                        <td class="p-3 text-center font-semibold text-gray-700"><?php echo (int) $inv['totalItensContados']; ?></td>
                                        <td class="p-3 text-center">
                                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?php echo (int) $inv['totalDivergencias'] > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'; ?>">
                                                <?php echo (int) $inv['totalDivergencias']; ?> divergência(s)
                                            </span>
                                        </td>
                                        <td class="p-3 text-xs text-gray-600"><?php echo appEscape((string) $inv['criadoPorNome']); ?></td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-1.5">
                                                <button type="button" data-ver-inventario="<?php echo appEscape($detJson); ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                                    <i class="ph ph-eye text-base"></i> Ver balanço
                                                </button>
                                                <button type="button"
                                                        data-imprimir-balanco="<?php echo appEscape(appTabUrl($urlAtual . '?imprimir=' . $idIv)); ?>"
                                                        data-pdf-balanco="<?php echo appEscape(appTabUrl($urlAtual . '?pdf=' . $idIv)); ?>"
                                                        data-titulo-balanco="<?php echo appEscape('Ata de Balanço #' . $idIv . ' — ' . $inv['tituloInventario']); ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-teal-200 bg-teal-50 px-2.5 py-1.5 text-xs font-semibold text-teal-800 hover:bg-teal-100"
                                                        title="Visualizar e imprimir ata do balanço">
                                                    <i class="ph ph-printer text-base"></i> Imprimir
                                                </button>
                                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?pdf=' . $idIv)); ?>"
                                                   class="inline-flex items-center gap-1 rounded border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                                   title="Baixar PDF oficial do balanço">
                                                    <i class="ph ph-file-pdf text-base"></i> PDF
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$inventarios): ?>
                                    <tr><td colspan="6" class="p-8 text-center text-gray-500">Nenhum balanço físico realizado até o momento.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        </main>
    </div>

    <!-- Modal Detalhes do Inventário -->
    <div id="modalDetalhesInv" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex max-h-[88vh] w-full max-w-3xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3.5">
                <h2 id="tituloDetalhesInv" class="text-base font-bold text-gray-800">Detalhes do Balanço</h2>
                <div class="flex items-center gap-2">
                    <button type="button" id="btnImprimirModalDetalhesInv" class="inline-flex items-center gap-1.5 rounded bg-elo-teal px-3 py-1.5 text-xs font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-printer text-base"></i> Imprimir
                    </button>
                    <a id="linkPdfModalDetalhesInv" href="#" class="inline-flex items-center gap-1.5 rounded border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                        <i class="ph ph-file-pdf text-base"></i> Baixar PDF
                    </a>
                    <button type="button" id="btnFecharInv" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
                </div>
            </div>
            <div id="corpoDetalhesInv" class="space-y-4 overflow-y-auto p-5 text-sm"></div>
        </div>
    </div>

    <!-- Modal Impressão / Ata do Balanço -->
    <div id="modalDocBalanco" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex h-[86vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3">
                <h2 id="tituloDocBalanco" class="text-base font-bold text-gray-800">Ata de Balanço Físico</h2>
                <div class="flex items-center gap-2">
                    <a id="linkPdfDocBalanco" href="#" class="inline-flex items-center gap-1.5 rounded border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                        <i class="ph ph-file-pdf text-base"></i> Baixar PDF
                    </a>
                    <button type="button" id="btnImprimirIframeBalanco" class="inline-flex items-center gap-1.5 rounded bg-elo-teal px-3 py-1.5 text-xs font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-printer text-base"></i> Imprimir
                    </button>
                    <button type="button" id="btnFecharDocBalanco" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
                </div>
            </div>
            <iframe id="iframeDocBalanco" class="min-h-0 flex-1 w-full border-0 bg-slate-200"></iframe>
        </div>
    </div>

    <?php include __DIR__ . '/../../../components/toast.php'; ?>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/searchable-combobox.js?v=' . filemtime(__DIR__ . '/../../../assets/js/searchable-combobox.js')); ?>"></script>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
    <script>
        (() => {
            const rows = [...document.querySelectorAll('[data-inv-row]')];
            const resumoEl = document.getElementById('resumoDivergenciaLive');
            const formatNum = (n) => Number.isInteger(n) ? String(n) : String(Number(n.toFixed(3))).replace('.', ',');

            const recalcularTudo = () => {
                let contados = 0;
                let divergencias = 0;
                rows.forEach((tr) => {
                    const sis = Number(tr.dataset.saldoSistema || 0);
                    const un = tr.dataset.unidade || '';
                    const inp = tr.querySelector('[data-input-contagem]');
                    const badge = tr.querySelector('[data-badge-diff]');
                    const raw = (inp?.value || '').trim();
                    if (raw === '') {
                        badge.className = 'inline-block rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-500';
                        badge.textContent = '—';
                        return;
                    }
                    const val = Number(raw.replace(/\./g, '').replace(',', '.'));
                    if (!Number.isFinite(val) || val < 0) {
                        badge.className = 'inline-block rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-bold text-rose-800';
                        badge.textContent = 'Inválido';
                        return;
                    }
                    contados++;
                    const diff = Number((val - sis).toFixed(3));
                    if (Math.abs(diff) < 0.0005) {
                        badge.className = 'inline-block rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800';
                        badge.textContent = 'OK (0)';
                    } else if (diff > 0) {
                        divergencias++;
                        badge.className = 'inline-block rounded-full bg-sky-100 px-2 py-0.5 text-[11px] font-bold text-sky-800';
                        badge.textContent = `+${formatNum(diff)} ${un} (Sobra)`;
                    } else {
                        divergencias++;
                        badge.className = 'inline-block rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-bold text-rose-800';
                        badge.textContent = `${formatNum(diff)} ${un} (Falta)`;
                    }
                });
                if (resumoEl) {
                    resumoEl.textContent = contados > 0
                        ? `${contados} item(ns) contado(s) · ${divergencias} divergência(s) a ajustar ao finalizar.`
                        : 'Deixe em branco os itens não contados; itens divergentes serão ajustados automaticamente.';
                }
            };

            rows.forEach((tr) => {
                tr.querySelector('[data-input-contagem]')?.addEventListener('input', recalcularTudo);
            });

            document.getElementById('btnPreencherSistema')?.addEventListener('click', () => {
                rows.forEach((tr) => {
                    const inp = tr.querySelector('[data-input-contagem]');
                    if (inp) inp.value = formatNum(Number(tr.dataset.saldoSistema || 0));
                });
                recalcularTudo();
            });
            document.getElementById('btnLimparContagem')?.addEventListener('click', () => {
                rows.forEach((tr) => {
                    const inp = tr.querySelector('[data-input-contagem]');
                    if (inp) inp.value = '';
                });
                recalcularTudo();
            });

            // Modal Detalhes e Modal Impressão / PDF do Balanço
            const modal = document.getElementById('modalDetalhesInv');
            const modalDoc = document.getElementById('modalDocBalanco');
            const iframeDoc = document.getElementById('iframeDocBalanco');
            const tituloDoc = document.getElementById('tituloDocBalanco');
            const linkPdfDoc = document.getElementById('linkPdfDocBalanco');
            const btnImpDet = document.getElementById('btnImprimirModalDetalhesInv');
            const linkPdfDet = document.getElementById('linkPdfModalDetalhesInv');
            let detalheAtual = null;

            const abrirDocBalanco = (urlImprimir, urlPdf, titulo) => {
                if (tituloDoc) tituloDoc.textContent = titulo || 'Ata de Balanço Físico';
                if (linkPdfDoc) linkPdfDoc.href = urlPdf || '#';
                if (iframeDoc) iframeDoc.src = urlImprimir || 'about:blank';
                modalDoc?.classList.remove('hidden');
                modalDoc?.classList.add('flex');
            };
            document.getElementById('btnFecharDocBalanco')?.addEventListener('click', () => {
                modalDoc?.classList.add('hidden');
                modalDoc?.classList.remove('flex');
                if (iframeDoc) iframeDoc.src = 'about:blank';
            });
            document.getElementById('btnImprimirIframeBalanco')?.addEventListener('click', () => {
                iframeDoc?.contentWindow?.focus();
                iframeDoc?.contentWindow?.print();
            });
            document.querySelectorAll('[data-imprimir-balanco]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    abrirDocBalanco(btn.dataset.imprimirBalanco, btn.dataset.pdfBalanco, btn.dataset.tituloBalanco);
                });
            });
            btnImpDet?.addEventListener('click', () => {
                if (!detalheAtual) return;
                modal?.classList.add('hidden');
                modal?.classList.remove('flex');
                abrirDocBalanco(detalheAtual.urlImprimir, detalheAtual.urlPdf, `Ata de Balanço #${detalheAtual.id} — ${detalheAtual.titulo}`);
            });

            document.getElementById('btnFecharInv')?.addEventListener('click', () => {
                modal?.classList.add('hidden');
                modal?.classList.remove('flex');
            });
            document.querySelectorAll('[data-ver-inventario]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const d = JSON.parse(btn.dataset.verInventario || '{}');
                    detalheAtual = d;
                    if (linkPdfDet) linkPdfDet.href = d.urlPdf || '#';
                    document.getElementById('tituloDetalhesInv').textContent = `Inventário #${d.id} · ${d.titulo}`;
                    const box = document.getElementById('corpoDetalhesInv');
                    box.replaceChildren();

                    const meta = document.createElement('div');
                    meta.className = 'grid gap-2 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs sm:grid-cols-2';
                    [
                        ['Data / Hora', d.data],
                        ['Escopo', d.escopo],
                        ['Movimentação de ajuste', d.movAjuste],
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

                    const tbl = document.createElement('table');
                    tbl.className = 'w-full border-collapse text-xs';
                    tbl.innerHTML = '<thead class="bg-gray-100 text-gray-600"><tr><th class="border p-2 text-left">Item</th><th class="border p-2 text-right">Sistema</th><th class="border p-2 text-right">Físico</th><th class="border p-2 text-center">Diferença</th><th class="border p-2 text-left">Obs.</th></tr></thead><tbody></tbody>';
                    const tb = tbl.querySelector('tbody');
                    (d.itens || []).forEach((it) => {
                        const tr = document.createElement('tr');
                        [it.nome, it.sistema, it.contado, it.diferenca, it.obs || '—'].forEach((txt, i) => {
                            const td = document.createElement('td');
                            td.className = `border p-2 ${i === 1 || i === 2 ? 'text-right tabular-nums' : ''} ${i === 3 ? 'text-center font-bold ' + (!it.divergiu ? 'text-emerald-700' : (it.sobra ? 'text-sky-700' : 'text-rose-700')) : ''}`;
                            td.textContent = txt;
                            tr.append(td);
                        });
                        tb.append(tr);
                    });
                    box.append(tbl);
                    modal?.classList.remove('hidden');
                    modal?.classList.add('flex');
                });
            });
        })();
    </script>
</body>
</html>
