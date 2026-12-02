<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.relatorios/movimentacoes-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$pageUrl = $baseUrl . '/pages/estoque/relatorios/movimentacoes-estoque.php';

$formatarQtd = static function (float $num): string {
    if (abs($num - round($num)) < 0.0005) {
        return number_format($num, 0, ',', '.');
    }
    return rtrim(rtrim(number_format($num, 3, ',', '.'), '0'), ',');
};
$formatarCnpj = static function (?string $cnpj): string {
    $d = preg_replace('/\D+/', '', (string) ($cnpj ?? '')) ?? '';
    return strlen($d) === 14
        ? substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2)
        : trim((string) ($cnpj ?? ''));
};
$validarDataIso = static function (string $d, string $fallback): string {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    return ($dt !== false && $dt->format('Y-m-d') === $d) ? $d : $fallback;
};

$instituicao = $pdo->query(
    'SELECT nomeFantasia, razaoSocial, cnpj, cidade, uf
     FROM tbInformacoesInstituicao
     WHERE idInformacoes = 1
     LIMIT 1'
)->fetch(PDO::FETCH_ASSOC) ?: [];
$nomeInstituicao = trim((string) ($instituicao['nomeFantasia'] ?? ''))
    ?: trim((string) ($instituicao['razaoSocial'] ?? ''))
    ?: 'Sistema Elo';
$cnpjInstituicao = $formatarCnpj($instituicao['cnpj'] ?? null);
$localInstituicao = trim(implode('/', array_filter([
    trim((string) ($instituicao['cidade'] ?? '')),
    trim((string) ($instituicao['uf'] ?? '')),
])));

$itensFiltro = $pdo->query(
    'SELECT idItemEstoque, nomeItem, dosagemConcentracao, unidadeMedida
     FROM tbItemEstoque
     ORDER BY nomeItem ASC'
)->fetchAll(PDO::FETCH_ASSOC);
$categorias = $pdo->query(
    'SELECT idCategoriaEstoque, nomeCategoria, tipoCategoria
     FROM tbCategoriaEstoque
     ORDER BY nomeCategoria ASC'
)->fetchAll(PDO::FETCH_ASSOC);
$colaboradores = $pdo->query(
    'SELECT idColaborador, nomeCompleto
     FROM tbColaborador
     ORDER BY nomeCompleto ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$tiposPermitidos = ['Entrada', 'Saída', 'Ajuste'];
$subtiposPermitidos = [
    'Doação',
    'Compra',
    'Devolução',
    'Transferência',
    'Consumo Interno',
    'Dispensação / Acolhido',
    'Perda / Avaria',
    'Vencimento / Descarte',
    'Inventário / Balanço',
    'Outro',
];

$dataInicio = $validarDataIso(is_scalar($_GET['inicio'] ?? null) ? trim((string) $_GET['inicio']) : '', date('Y-m-01'));
$dataFim = $validarDataIso(is_scalar($_GET['fim'] ?? null) ? trim((string) $_GET['fim']) : '', date('Y-m-d'));
if ($dataFim < $dataInicio) {
    [$dataInicio, $dataFim] = [$dataFim, $dataInicio];
}
$filtroItem = is_scalar($_GET['item'] ?? null) ? (int) $_GET['item'] : 0;
$filtroCategoria = is_scalar($_GET['categoria'] ?? null) ? (int) $_GET['categoria'] : 0;
$filtroTipo = is_scalar($_GET['tipo'] ?? null) ? trim((string) $_GET['tipo']) : '';
if ($filtroTipo !== '' && !in_array($filtroTipo, $tiposPermitidos, true)) {
    $filtroTipo = '';
}
$filtroSubtipo = is_scalar($_GET['subtipo'] ?? null) ? trim((string) $_GET['subtipo']) : '';
if ($filtroSubtipo !== '' && !in_array($filtroSubtipo, $subtiposPermitidos, true)) {
    $filtroSubtipo = '';
}
$filtroColab = is_scalar($_GET['colaborador'] ?? null) ? (int) $_GET['colaborador'] : 0;
$incluirCanceladas = isset($_GET['canceladas']) && (string) $_GET['canceladas'] === '1';
$orientacaoPdf = (is_scalar($_GET['orientacao'] ?? null) && (string) $_GET['orientacao'] === 'portrait') ? 'portrait' : 'landscape';
$baixarPdf = isset($_GET['pdf']) && (string) $_GET['pdf'] === '1';

$where = ['m.dataMovimentacao >= :ini', 'm.dataMovimentacao < :fim'];
$params = [
    'ini' => $dataInicio . ' 00:00:00',
    'fim' => (new DateTimeImmutable($dataFim))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
];
if (!$incluirCanceladas) {
    $where[] = 'm.statusMovimentacao = \'Concluída\'';
}
if ($filtroItem > 0) {
    $where[] = 'mi.idItemEstoque = :item';
    $params['item'] = $filtroItem;
}
if ($filtroCategoria > 0) {
    $where[] = 'i.idCategoriaEstoque = :cat';
    $params['cat'] = $filtroCategoria;
}
if ($filtroTipo !== '') {
    $where[] = 'm.tipoMovimentacao = :tipo';
    $params['tipo'] = $filtroTipo;
}
if ($filtroSubtipo !== '') {
    $where[] = 'm.subtipoMovimentacao = :subtipo';
    $params['subtipo'] = $filtroSubtipo;
}
if ($filtroColab > 0) {
    $where[] = 'm.idColaboradorResponsavel = :colab';
    $params['colab'] = $filtroColab;
}

$sql = 'SELECT m.idMovimentacaoEstoque, m.tipoMovimentacao, m.subtipoMovimentacao,
               m.dataMovimentacao, m.numeroDocumento, m.origemDestino, m.statusMovimentacao,
               mi.idMovimentacaoItem, mi.idItemEstoque, mi.unidadeInformada, mi.fatorAplicado,
               mi.quantidadeInformada, mi.quantidadeBase, mi.direcaoAjuste,
               mi.saldoAnterior, mi.saldoPosterior, mi.observacaoItem,
               i.nomeItem, i.dosagemConcentracao, i.unidadeMedida,
               c.nomeCategoria,
               lt.numeroLote, lt.dataValidade,
               d.nomeRazaoSocial AS nomeDoador,
               f.nomeRazaoSocial AS nomeFornecedor,
               ac.nomeCompleto AS nomeAcolhido,
               col.nomeCompleto AS nomeColaborador,
               uc.nomeCompleto AS criadoPorNome
        FROM tbMovimentacaoEstoqueItem mi
        INNER JOIN tbMovimentacaoEstoque m ON m.idMovimentacaoEstoque = mi.idMovimentacaoEstoque
        INNER JOIN tbItemEstoque i ON i.idItemEstoque = mi.idItemEstoque
        INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
        LEFT JOIN tbLoteEstoque lt ON lt.idLoteEstoque = mi.idLoteEstoque
        LEFT JOIN tbDoadorContribuinte d ON d.idDoadorContribuinte = m.idDoadorContribuinte
        LEFT JOIN tbFornecedorPrestador f ON f.idFornecedorPrestador = m.idFornecedorPrestador
        LEFT JOIN tbAcolhido ac ON ac.idAcolhido = m.idAcolhido
        LEFT JOIN tbColaborador col ON col.idColaborador = m.idColaboradorResponsavel
        INNER JOIN tbUsuario uc ON uc.idUsuario = m.idUsuarioCriacao
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY m.dataMovimentacao DESC, m.idMovimentacaoEstoque DESC, mi.idMovimentacaoItem DESC
        LIMIT 1000';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$linhasMov = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Indicadores e resumo por finalidade
$kpiLinhas = count($linhasMov);
$docsUnicos = [];
$docsEntrada = [];
$docsSaida = [];
$docsAjuste = [];
$linhasEntrada = 0;
$linhasSaida = 0;
$linhasAjuste = 0;
$totalEntradasItem = 0.0;
$totalSaidasItem = 0.0;
$unidadeItemKardex = '';
$resumoSubtipos = [];

foreach ($linhasMov as $ln) {
    $idM = (int) $ln['idMovimentacaoEstoque'];
    $tipo = (string) $ln['tipoMovimentacao'];
    $sub = (string) $ln['subtipoMovimentacao'];
    $concluida = $ln['statusMovimentacao'] === 'Concluída';
    $docsUnicos[$idM] = true;

    if ($concluida) {
        if ($tipo === 'Entrada') {
            $docsEntrada[$idM] = true;
            $linhasEntrada++;
        } elseif ($tipo === 'Saída') {
            $docsSaida[$idM] = true;
            $linhasSaida++;
        } else {
            $docsAjuste[$idM] = true;
            $linhasAjuste++;
        }

        if ($filtroItem > 0) {
            $unidadeItemKardex = (string) $ln['unidadeMedida'];
            if ($ln['direcaoAjuste'] === 'Entrada') {
                $totalEntradasItem += (float) $ln['quantidadeBase'];
            } else {
                $totalSaidasItem += (float) $ln['quantidadeBase'];
            }
        }

        $chaveRes = $tipo . '|' . $sub;
        if (!isset($resumoSubtipos[$chaveRes])) {
            $resumoSubtipos[$chaveRes] = [
                'tipo' => $tipo,
                'subtipo' => $sub,
                'docs' => [],
                'linhas' => 0,
            ];
        }
        $resumoSubtipos[$chaveRes]['docs'][$idM] = true;
        $resumoSubtipos[$chaveRes]['linhas']++;
    }
}

$filtrosTxt = ['Período: ' . date('d/m/Y', strtotime($dataInicio)) . ' a ' . date('d/m/Y', strtotime($dataFim))];
$itemKardexNome = '';
if ($filtroItem > 0) {
    foreach ($itensFiltro as $itf) {
        if ((int) $itf['idItemEstoque'] === $filtroItem) {
            $itemKardexNome = (int) $itf['idItemEstoque'] . ' - ' . $itf['nomeItem'] . (!empty($itf['dosagemConcentracao']) ? ' (' . $itf['dosagemConcentracao'] . ')' : '');
            $filtrosTxt[] = 'Kardex do item: ' . $itemKardexNome;
            break;
        }
    }
}
if ($filtroCategoria > 0) {
    foreach ($categorias as $c) {
        if ((int) $c['idCategoriaEstoque'] === $filtroCategoria) {
            $filtrosTxt[] = 'Categoria: ' . $c['nomeCategoria'];
            break;
        }
    }
}
if ($filtroTipo !== '') {
    $filtrosTxt[] = 'Tipo: ' . $filtroTipo;
}
if ($filtroSubtipo !== '') {
    $filtrosTxt[] = 'Finalidade: ' . $filtroSubtipo;
}
if ($incluirCanceladas) {
    $filtrosTxt[] = 'Incluindo estornadas';
}
$resumoFiltros = implode(' · ', $filtrosTxt);
$emitidoEm = date('d/m/Y H:i');

$pdfQuery = array_filter([
    'inicio' => $dataInicio,
    'fim' => $dataFim,
    'item' => $filtroItem > 0 ? (string) $filtroItem : null,
    'categoria' => $filtroCategoria > 0 ? (string) $filtroCategoria : null,
    'tipo' => $filtroTipo !== '' ? $filtroTipo : null,
    'subtipo' => $filtroSubtipo !== '' ? $filtroSubtipo : null,
    'colaborador' => $filtroColab > 0 ? (string) $filtroColab : null,
    'canceladas' => $incluirCanceladas ? '1' : null,
    'orientacao' => $orientacaoPdf,
    'pdf' => '1',
], static fn ($v): bool => $v !== null);
$urlDownloadPdf = appTabUrl($pageUrl . '?' . http_build_query($pdfQuery));

$resolverParte = static function (array $ln): string {
    if (!empty($ln['nomeAcolhido'])) {
        return 'Acolhido: ' . $ln['nomeAcolhido'];
    }
    if (!empty($ln['nomeDoador'])) {
        return 'Doador: ' . $ln['nomeDoador'];
    }
    if (!empty($ln['nomeFornecedor'])) {
        return 'Forn.: ' . $ln['nomeFornecedor'];
    }
    if (!empty($ln['origemDestino'])) {
        return (string) $ln['origemDestino'];
    }
    return '—';
};

// Exportação PDF via Dompdf
if ($baixarPdf) {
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

    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="pt-br">
    <head>
        <meta charset="UTF-8">
        <style>
            @page { size: A4 <?php echo $orientacaoPdf; ?>; margin: 10mm; }
            body { font-family: "DejaVu Sans", sans-serif; font-size: 7.8pt; color: #1f2937; margin: 0; }
            .header { border-bottom: 2px solid #007c89; padding-bottom: 4mm; margin-bottom: 4mm; }
            .header-tbl { width: 100%; border-collapse: collapse; }
            .header-tbl td { vertical-align: top; }
            .kicker { font-size: 6.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: #007c89; margin: 0 0 1mm; }
            .title { font-size: 13pt; font-weight: bold; color: #111827; margin: 0 0 1mm; text-transform: uppercase; }
            .subtitle { font-size: 7.4pt; color: #4b5563; margin: 0; }
            .meta { text-align: right; font-size: 7pt; color: #4b5563; line-height: 1.45; }
            .kpi-tbl { width: 100%; border-collapse: separate; border-spacing: 2mm 0; margin: 0 -2mm 4mm; }
            .kpi-box { border: 1px solid #cbd5e1; border-radius: 3px; padding: 2mm 2.5mm; background: #f8fafc; width: 25%; }
            .kpi-ent { border-color: #6ee7b7; background: #ecfdf5; }
            .kpi-sai { border-color: #fcd34d; background: #fffbeb; }
            .kpi-aju { border-color: #93c5fd; background: #eff6ff; }
            .kpi-lbl { font-size: 6.2pt; font-weight: bold; text-transform: uppercase; color: #64748b; }
            .kpi-val { font-size: 11.5pt; font-weight: bold; color: #0f172a; margin-top: 0.5mm; }
            .kpi-sub { font-size: 6.2pt; color: #64748b; margin-top: 0.4mm; }
            .sec-title { font-size: 8.3pt; font-weight: bold; text-transform: uppercase; color: #075b63; border-left: 3px solid #007c89; padding-left: 2mm; margin: 4mm 0 2mm; }
            table.data { width: 100%; border-collapse: collapse; margin-bottom: 3.5mm; font-size: 7pt; }
            table.data th { background: #1e293b; color: #fff; text-align: left; padding: 1.5mm 1.8mm; border: 1px solid #1e293b; }
            table.data td { padding: 1.4mm 1.8mm; border: 1px solid #cbd5e1; vertical-align: top; }
            table.data tr.zebra td { background: #f8fafc; }
            table.data tr.canc td { background: #fff1f2; color: #6b7280; }
            .num { text-align: right; white-space: nowrap; }
            .center { text-align: center; }
            .sub { display: block; font-size: 6.2pt; color: #64748b; margin-top: 0.3mm; }
            .badge { display: inline-block; padding: 0.4mm 1.5mm; border-radius: 8px; font-size: 6.2pt; font-weight: bold; }
            .b-ent { background: #d1fae5; color: #065f46; }
            .b-sai { background: #fef3c7; color: #92400e; }
            .b-aju { background: #dbeafe; color: #1e40af; }
            .b-canc { background: #ffe4e6; color: #9f1239; }
            .in-txt { color: #047857; font-weight: bold; }
            .out-txt { color: #be123c; font-weight: bold; }
            .signs { width: 100%; border-collapse: collapse; margin-top: 9mm; page-break-inside: avoid; }
            .signs td { width: 50%; text-align: center; padding: 0 10mm; font-size: 7pt; color: #4b5563; }
            .sign-line { border-top: 1px solid #475569; padding-top: 1.5mm; }
        </style>
    </head>
    <body>
        <div class="header">
            <table class="header-tbl">
                <tr>
                    <td style="width: 65%;">
                        <p class="kicker">Sistema Elo · Módulo Estoque · Extrato / Kardex</p>
                        <h1 class="title"><?php echo $itemKardexNome !== '' ? 'Kardex de Item de Estoque' : 'Extrato de Movimentações de Estoque'; ?></h1>
                        <p class="subtitle">
                            <strong><?php echo appEscape($nomeInstituicao); ?></strong>
                            <?php if ($cnpjInstituicao !== ''): ?> · CNPJ <?php echo appEscape($cnpjInstituicao); ?><?php endif; ?>
                            <?php if ($localInstituicao !== ''): ?> · <?php echo appEscape($localInstituicao); ?><?php endif; ?>
                        </p>
                        <p class="subtitle" style="margin-top: 0.8mm;"><?php echo appEscape($resumoFiltros); ?></p>
                    </td>
                    <td class="meta" style="width: 35%;">
                        <div><strong>Emitido em:</strong> <?php echo appEscape($emitidoEm); ?></div>
                        <div><strong>Responsável:</strong> <?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></div>
                        <div><strong>Registros:</strong> <?php echo $kpiLinhas; ?> linha(s)</div>
                    </td>
                </tr>
            </table>
        </div>

        <table class="kpi-tbl">
            <tr>
                <td class="kpi-box">
                    <div class="kpi-lbl">Movimentações</div>
                    <div class="kpi-val"><?php echo count($docsUnicos); ?></div>
                    <div class="kpi-sub"><?php echo $kpiLinhas; ?> item(ns) movimentado(s)</div>
                </td>
                <td class="kpi-box kpi-ent">
                    <div class="kpi-lbl">Entradas</div>
                    <div class="kpi-val"><?php echo count($docsEntrada); ?></div>
                    <div class="kpi-sub"><?php echo $filtroItem > 0 ? ('+' . $formatarQtd($totalEntradasItem) . ' ' . $unidadeItemKardex) : ($linhasEntrada . ' linha(s)'); ?></div>
                </td>
                <td class="kpi-box kpi-sai">
                    <div class="kpi-lbl">Saídas</div>
                    <div class="kpi-val"><?php echo count($docsSaida); ?></div>
                    <div class="kpi-sub"><?php echo $filtroItem > 0 ? ('-' . $formatarQtd($totalSaidasItem) . ' ' . $unidadeItemKardex) : ($linhasSaida . ' linha(s)'); ?></div>
                </td>
                <td class="kpi-box kpi-aju">
                    <div class="kpi-lbl">Ajustes / Balanço</div>
                    <div class="kpi-val"><?php echo count($docsAjuste); ?></div>
                    <div class="kpi-sub"><?php echo $linhasAjuste; ?> item(ns) ajustado(s)</div>
                </td>
            </tr>
        </table>

        <?php if ($resumoSubtipos): ?>
            <div class="sec-title">1. Resumo por Tipo e Finalidade</div>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 22%;">Tipo</th>
                        <th style="width: 46%;">Finalidade / Subtipo</th>
                        <th class="center" style="width: 16%;">Movimentações</th>
                        <th class="center" style="width: 16%;">Itens lançados</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $ir = 0; foreach ($resumoSubtipos as $rs): ?>
                        <tr class="<?php echo $ir++ % 2 === 1 ? 'zebra' : ''; ?>">
                            <td><strong><?php echo appEscape($rs['tipo']); ?></strong></td>
                            <td><?php echo appEscape($rs['subtipo']); ?></td>
                            <td class="center"><?php echo count($rs['docs']); ?></td>
                            <td class="center"><?php echo $rs['linhas']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="sec-title"><?php echo $resumoSubtipos ? '2' : '1'; ?>. Extrato Cronológico Detalhado (<?php echo $kpiLinhas; ?>)</div>
        <?php if (!$linhasMov): ?>
            <p style="text-align: center; padding: 8mm; border: 1px solid #cbd5e1; color: #64748b;">Nenhuma movimentação encontrada para o período e filtros informados.</p>
        <?php else: ?>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 12%;">Data / Doc.</th>
                        <th style="width: 13%;">Tipo / Finalidade</th>
                        <th style="width: 25%;">Item / Lote</th>
                        <th style="width: 18%;">Origem / Destino</th>
                        <th class="num" style="width: 12%;">Qtd.</th>
                        <th class="num" style="width: 11%;">Saldo</th>
                        <th style="width: 9%;">Usuário</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $il = 0; foreach ($linhasMov as $ln): ?>
                        <?php
                        $canc = $ln['statusMovimentacao'] === 'Cancelada';
                        $isEntrada = $ln['direcaoAjuste'] === 'Entrada';
                        $bCls = $canc ? 'b-canc' : ($ln['tipoMovimentacao'] === 'Entrada' ? 'b-ent' : ($ln['tipoMovimentacao'] === 'Saída' ? 'b-sai' : 'b-aju'));
                        $sinal = $isEntrada ? '+' : '-';
                        ?>
                        <tr class="<?php echo $canc ? 'canc' : ($il % 2 === 1 ? 'zebra' : ''); ?>">
                            <?php $il++; ?>
                            <td>
                                <strong>#<?php echo (int) $ln['idMovimentacaoEstoque']; ?></strong>
                                <span class="sub"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $ln['dataMovimentacao']))); ?></span>
                            </td>
                            <td>
                                <span class="badge <?php echo $bCls; ?>"><?php echo appEscape((string) $ln['tipoMovimentacao']); ?></span>
                                <span class="sub"><?php echo appEscape((string) $ln['subtipoMovimentacao']); ?><?php echo $canc ? ' (Estorn.)' : ''; ?></span>
                            </td>
                            <td>
                                <strong><?php echo appEscape((string) $ln['nomeItem']); ?></strong>
                                <?php if (!empty($ln['dosagemConcentracao'])): ?> (<?php echo appEscape((string) $ln['dosagemConcentracao']); ?>)<?php endif; ?>
                                <span class="sub">
                                    <?php echo appEscape((string) $ln['nomeCategoria']); ?>
                                    <?php if (!empty($ln['numeroLote'])): ?> · Lote <?php echo appEscape((string) $ln['numeroLote']); ?><?php endif; ?>
                                    <?php if (!empty($ln['dataValidade'])): ?> (Val. <?php echo appEscape(date('d/m/Y', strtotime((string) $ln['dataValidade']))); ?>)<?php endif; ?>
                                </span>
                            </td>
                            <td>
                                <?php echo appEscape($resolverParte($ln)); ?>
                                <?php if (!empty($ln['nomeColaborador'])): ?><span class="sub">Resp.: <?php echo appEscape((string) $ln['nomeColaborador']); ?></span><?php endif; ?>
                            </td>
                            <td class="num">
                                <span class="<?php echo $isEntrada ? 'in-txt' : 'out-txt'; ?>">
                                    <?php echo $sinal . appEscape($formatarQtd((float) $ln['quantidadeBase']) . ' ' . $ln['unidadeMedida']); ?>
                                </span>
                                <?php if ((float) $ln['fatorAplicado'] > 1.0001): ?>
                                    <span class="sub">(<?php echo appEscape($formatarQtd((float) $ln['quantidadeInformada']) . ' ' . $ln['unidadeInformada']); ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="num">
                                <?php echo appEscape($formatarQtd((float) $ln['saldoAnterior']) . ' → ' . $formatarQtd((float) $ln['saldoPosterior'])); ?>
                            </td>
                            <td><?php echo appEscape(mb_strimwidth((string) $ln['criadoPorNome'], 0, 18, '.')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <table class="signs">
            <tr>
                <td><div class="sign-line">Responsável pela emissão<br><?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></div></td>
                <td><div class="sign-line">Coordenação / Auditoria<br>Data: ____/____/________</div></td>
            </tr>
        </table>
    </body>
    </html>
    <?php
    $pdfHtml = (string) ob_get_clean();
    $dompdf->loadHtml($pdfHtml, 'UTF-8');
    $dompdf->setPaper('A4', $orientacaoPdf);
    $dompdf->render();
    $dompdf->stream('extrato-movimentacoes-estoque-' . date('Ymd-Hi') . '.pdf', ['Attachment' => true]);
    exit;
}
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
    <style>
        @page { size: A4 <?php echo $orientacaoPdf; ?>; margin: 10mm; }
        @media print {
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            html, body { width: 100%; height: auto !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; background: #fff !important; color: #111827 !important; }
            body > nav, body > div > aside, .no-print, .fixed { display: none !important; }
            body > div { display: block !important; min-height: 0 !important; overflow: visible !important; }
            main { display: block !important; width: 100% !important; min-width: 0 !important; height: auto !important; overflow: visible !important; padding: 0 !important; background: #fff !important; }
            .print-sheet { width: 100% !important; max-width: none !important; margin: 0 !important; padding: 0 !important; border: 0 !important; box-shadow: none !important; }
            .overflow-x-auto { overflow: visible !important; }
            table { width: 100% !important; min-width: 0 !important; border-collapse: collapse; }
            thead { display: table-header-group; }
            tr, .avoid-break { break-inside: avoid; page-break-inside: avoid; }
            section h3 { break-after: avoid; }
        }
    </style>
</head>
<body class="flex h-screen flex-col overflow-hidden bg-gray-100 font-sans text-gray-800">
    <?php include __DIR__ . '/../../../components/estoque/navbar-estoque.php'; ?>
    <div class="flex min-h-0 flex-1 overflow-hidden">
        <?php include __DIR__ . '/../../../components/estoque/sidebar-estoque.php'; ?>
        <main class="min-h-0 min-w-0 flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">
            <header class="no-print mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-bold text-gray-800">Extrato de Movimentações / Kardex</h1>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="<?php echo appEscape($urlDownloadPdf); ?>"
                       class="inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100">
                        <i class="ph ph-file-pdf text-lg"></i> Baixar PDF
                    </a>
                    <button type="button" onclick="window.print()"
                            class="inline-flex items-center gap-2 rounded-lg bg-elo-teal px-4 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-printer text-lg"></i> Imprimir relatório
                    </button>
                </div>
            </header>

            <!-- Filtros -->
            <form method="get" class="no-print mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <input type="hidden" name="tabToken" value="<?php echo appEscape((string) (appCurrentTabToken() ?? '')); ?>">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="text-xs font-semibold text-gray-600">Data inicial
                        <input type="date" name="inicio" value="<?php echo appEscape($dataInicio); ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal text-gray-800">
                    </label>
                    <label class="text-xs font-semibold text-gray-600">Data final
                        <input type="date" name="fim" value="<?php echo appEscape($dataFim); ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal text-gray-800">
                    </label>
                    <?php
                    $comboConfig = [
                        'id' => 'filtroItemKardex',
                        'name' => 'item',
                        'label' => 'Item / Suprimento (Kardex)',
                        'labelClass' => 'block text-xs font-semibold text-gray-600',
                        'placeholder' => 'Todos os itens...',
                        'emptyOptionLabel' => 'Todos os itens',
                        'value' => $filtroItem > 0 ? (string) $filtroItem : '',
                        'options' => array_map(static fn (array $it): array => [
                            'value' => (int) $it['idItemEstoque'],
                            'label' => $it['nomeItem'] . (!empty($it['dosagemConcentracao']) ? ' (' . $it['dosagemConcentracao'] . ')' : ''),
                        ], $itensFiltro),
                    ];
                    include __DIR__ . '/../../../components/searchable-combobox.php';

                    $comboConfig = [
                        'id' => 'filtroCategoriaKardex',
                        'name' => 'categoria',
                        'label' => 'Categoria',
                        'labelClass' => 'block text-xs font-semibold text-gray-600',
                        'placeholder' => 'Todas as categorias...',
                        'emptyOptionLabel' => 'Todas as categorias',
                        'value' => $filtroCategoria > 0 ? (string) $filtroCategoria : '',
                        'options' => array_map(static fn (array $c): array => [
                            'value' => (int) $c['idCategoriaEstoque'],
                            'label' => $c['nomeCategoria'] . ' (' . $c['tipoCategoria'] . ')',
                        ], $categorias),
                    ];
                    include __DIR__ . '/../../../components/searchable-combobox.php';
                    ?>
                    <label class="text-xs font-semibold text-gray-600">Tipo de movimentação
                        <select name="tipo" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <option value="">Todos os tipos</option>
                            <?php foreach ($tiposPermitidos as $tp): ?>
                                <option value="<?php echo appEscape($tp); ?>" <?php echo $filtroTipo === $tp ? 'selected' : ''; ?>><?php echo appEscape($tp); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-gray-600">Finalidade / Subtipo
                        <select name="subtipo" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <option value="">Todas as finalidades</option>
                            <?php foreach ($subtiposPermitidos as $st): ?>
                                <option value="<?php echo appEscape($st); ?>" <?php echo $filtroSubtipo === $st ? 'selected' : ''; ?>><?php echo appEscape($st); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php
                    $comboConfig = [
                        'id' => 'filtroColabKardex',
                        'name' => 'colaborador',
                        'label' => 'Colaborador responsável / solicitante',
                        'labelClass' => 'block text-xs font-semibold text-gray-600',
                        'placeholder' => 'Todos...',
                        'emptyOptionLabel' => 'Todos os colaboradores',
                        'value' => $filtroColab > 0 ? (string) $filtroColab : '',
                        'options' => array_map(static fn (array $col): array => [
                            'value' => (int) $col['idColaborador'],
                            'label' => (string) $col['nomeCompleto'],
                        ], $colaboradores),
                    ];
                    include __DIR__ . '/../../../components/searchable-combobox.php';
                    ?>
                    <div class="flex items-end gap-2">
                        <button type="submit" class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg bg-elo-teal px-4 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                            <i class="ph ph-funnel text-base"></i> Filtrar
                        </button>
                        <a href="<?php echo appEscape(appTabUrl($pageUrl)); ?>" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-600 hover:bg-gray-50">Limpar</a>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-3 text-xs text-gray-700">
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium">
                        <input type="checkbox" name="canceladas" value="1" <?php echo $incluirCanceladas ? 'checked' : ''; ?> class="rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                        <span>Incluir movimentações estornadas / canceladas</span>
                    </label>
                    <label class="inline-flex items-center gap-2 font-medium">
                        Orientação PDF:
                        <select name="orientacao" class="rounded border border-gray-300 bg-white px-2 py-1 text-xs">
                            <option value="landscape" <?php echo $orientacaoPdf === 'landscape' ? 'selected' : ''; ?>>Paisagem (A4 Horizontal)</option>
                            <option value="portrait" <?php echo $orientacaoPdf === 'portrait' ? 'selected' : ''; ?>>Retrato (A4 Vertical)</option>
                        </select>
                    </label>
                </div>
            </form>

            <!-- Folha Executiva -->
            <article class="print-sheet mx-auto max-w-7xl rounded-2xl border border-gray-200 bg-white p-5 shadow-sm md:p-8">
                <header class="avoid-break border-b-2 border-elo-teal pb-4">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.16em] text-elo-teal">Sistema Elo · Módulo Estoque · Extrato / Kardex</p>
                            <h2 class="mt-1 text-2xl font-bold uppercase tracking-wide text-gray-900">
                                <?php echo $itemKardexNome !== '' ? 'Kardex de Item de Estoque' : 'Extrato de Movimentações'; ?>
                            </h2>
                            <p class="mt-1 text-sm text-gray-600">
                                <strong><?php echo appEscape($nomeInstituicao); ?></strong>
                                <?php if ($cnpjInstituicao !== ''): ?> · CNPJ <?php echo appEscape($cnpjInstituicao); ?><?php endif; ?>
                                <?php if ($localInstituicao !== ''): ?> · <?php echo appEscape($localInstituicao); ?><?php endif; ?>
                            </p>
                            <p class="mt-1 text-xs text-gray-500"><?php echo appEscape($resumoFiltros); ?></p>
                        </div>
                        <div class="rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-2.5 text-right text-xs text-gray-600">
                            <p><strong>Emitido em:</strong> <?php echo appEscape($emitidoEm); ?></p>
                            <p><strong>Responsável:</strong> <?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></p>
                            <p><strong>Registros:</strong> <?php echo $kpiLinhas; ?> linha(s)</p>
                        </div>
                    </div>
                </header>

                <!-- KPIs -->
                <div class="avoid-break my-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Movimentações</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900"><?php echo count($docsUnicos); ?></p>
                        <p class="mt-0.5 text-[11px] text-slate-500"><?php echo $kpiLinhas; ?> item(ns) no extrato</p>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">Entradas</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-900"><?php echo count($docsEntrada); ?></p>
                        <p class="mt-0.5 text-[11px] text-emerald-800/80">
                            <?php echo $filtroItem > 0 ? ('+' . appEscape($formatarQtd($totalEntradasItem) . ' ' . $unidadeItemKardex)) : ($linhasEntrada . ' item(ns)'); ?>
                        </p>
                    </div>
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-amber-700">Saídas</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-amber-900"><?php echo count($docsSaida); ?></p>
                        <p class="mt-0.5 text-[11px] text-amber-800/80">
                            <?php echo $filtroItem > 0 ? ('-' . appEscape($formatarQtd($totalSaidasItem) . ' ' . $unidadeItemKardex)) : ($linhasSaida . ' item(ns)'); ?>
                        </p>
                    </div>
                    <div class="rounded-xl border border-sky-200 bg-sky-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-sky-700">Ajustes / Balanço</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-sky-900"><?php echo count($docsAjuste); ?></p>
                        <p class="mt-0.5 text-[11px] text-sky-800/80"><?php echo $linhasAjuste; ?> item(ns) ajustado(s)</p>
                    </div>
                </div>

                <!-- 1. Resumo por Finalidade -->
                <?php if ($resumoSubtipos): ?>
                    <section class="mb-7">
                        <h3 class="mb-2.5 border-l-4 border-elo-teal pl-2.5 text-sm font-bold uppercase tracking-wide text-gray-800">
                            1. Resumo por Tipo e Finalidade
                        </h3>
                        <div class="overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full min-w-[540px] border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-800 text-xs uppercase tracking-wide text-white">
                                        <th class="px-3 py-2 text-left">Tipo</th>
                                        <th class="px-3 py-2 text-left">Finalidade / Subtipo</th>
                                        <th class="px-3 py-2 text-center">Movimentações</th>
                                        <th class="px-3 py-2 text-center">Itens lançados</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($resumoSubtipos as $rs): ?>
                                        <tr class="border-t border-gray-200 even:bg-gray-50/70">
                                            <td class="px-3 py-2 font-semibold text-gray-800"><?php echo appEscape($rs['tipo']); ?></td>
                                            <td class="px-3 py-2 text-gray-700"><?php echo appEscape($rs['subtipo']); ?></td>
                                            <td class="px-3 py-2 text-center font-semibold tabular-nums"><?php echo count($rs['docs']); ?></td>
                                            <td class="px-3 py-2 text-center tabular-nums text-gray-600"><?php echo $rs['linhas']; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- 2. Extrato Detalhado -->
                <section>
                    <h3 class="mb-2.5 border-l-4 border-elo-teal pl-2.5 text-sm font-bold uppercase tracking-wide text-gray-800">
                        <?php echo $resumoSubtipos ? '2' : '1'; ?>. Extrato Cronológico Detalhado (<?php echo $kpiLinhas; ?>)
                    </h3>
                    <?php if (!$linhasMov): ?>
                        <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-6 py-10 text-center text-sm text-gray-500">
                            Nenhuma movimentação encontrada para o período e filtros informados.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full min-w-[960px] border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-800 text-xs uppercase tracking-wide text-white">
                                        <th class="px-3 py-2.5 text-left">Mov. / Data</th>
                                        <th class="px-3 py-2.5 text-left">Tipo / Finalidade</th>
                                        <th class="px-3 py-2.5 text-left">Item / Lote</th>
                                        <th class="px-3 py-2.5 text-left">Origem / Destino</th>
                                        <th class="px-3 py-2.5 text-right">Qtd.</th>
                                        <th class="px-3 py-2.5 text-right">Saldo (Antes → Depois)</th>
                                        <th class="px-3 py-2.5 text-left">Usuário</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($linhasMov as $ln): ?>
                                        <?php
                                        $canc = $ln['statusMovimentacao'] === 'Cancelada';
                                        $isEntrada = $ln['direcaoAjuste'] === 'Entrada';
                                        $badgeCls = $canc
                                            ? 'bg-rose-100 text-rose-800'
                                            : ($ln['tipoMovimentacao'] === 'Entrada'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : ($ln['tipoMovimentacao'] === 'Saída' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800'));
                                        $sinal = $isEntrada ? '+' : '-';
                                        ?>
                                        <tr class="border-t border-gray-200 even:bg-gray-50/60 <?php echo $canc ? 'bg-rose-50/40 opacity-65' : ''; ?>">
                                            <td class="whitespace-nowrap px-3 py-2 text-xs">
                                                <span class="font-bold text-gray-900">#<?php echo (int) $ln['idMovimentacaoEstoque']; ?></span>
                                                <span class="block text-gray-500"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $ln['dataMovimentacao']))); ?></span>
                                            </td>
                                            <td class="px-3 py-2 text-xs">
                                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold <?php echo $badgeCls; ?>"><?php echo appEscape((string) $ln['tipoMovimentacao']); ?></span>
                                                <span class="mt-0.5 block text-gray-600"><?php echo appEscape((string) $ln['subtipoMovimentacao']); ?><?php echo $canc ? ' (Estornada)' : ''; ?></span>
                                            </td>
                                            <td class="px-3 py-2">
                                                <span class="font-semibold text-gray-900" data-preserve-case><?php echo appEscape((string) $ln['nomeItem']); ?></span>
                                                <?php if (!empty($ln['dosagemConcentracao'])): ?>
                                                    <span class="ml-1 rounded bg-teal-100 px-1.5 py-0.5 text-[10px] font-semibold text-teal-800"><?php echo appEscape((string) $ln['dosagemConcentracao']); ?></span>
                                                <?php endif; ?>
                                                <span class="block text-xs text-gray-500">
                                                    <?php echo appEscape((string) $ln['nomeCategoria']); ?>
                                                    <?php if (!empty($ln['numeroLote'])): ?> · Lote <?php echo appEscape((string) $ln['numeroLote']); ?><?php endif; ?>
                                                    <?php if (!empty($ln['dataValidade'])): ?> (Val. <?php echo appEscape(date('d/m/Y', strtotime((string) $ln['dataValidade']))); ?>)<?php endif; ?>
                                                </span>
                                            </td>
                                            <td class="px-3 py-2 text-xs">
                                                <p class="font-medium text-gray-800"><?php echo appEscape($resolverParte($ln)); ?></p>
                                                <?php if (!empty($ln['nomeColaborador'])): ?>
                                                    <p class="text-gray-500">Resp.: <?php echo appEscape((string) $ln['nomeColaborador']); ?></p>
                                                <?php endif; ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">
                                                <span class="font-bold <?php echo $isEntrada ? 'text-emerald-700' : 'text-rose-700'; ?>">
                                                    <?php echo $sinal . appEscape($formatarQtd((float) $ln['quantidadeBase']) . ' ' . $ln['unidadeMedida']); ?>
                                                </span>
                                                <?php if ((float) $ln['fatorAplicado'] > 1.0001): ?>
                                                    <span class="block text-[11px] text-indigo-700">(<?php echo appEscape($formatarQtd((float) $ln['quantidadeInformada']) . ' ' . $ln['unidadeInformada']); ?>)</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2 text-right text-xs tabular-nums text-gray-600">
                                                <?php echo appEscape($formatarQtd((float) $ln['saldoAnterior']) . ' → ' . $formatarQtd((float) $ln['saldoPosterior']) . ' ' . $ln['unidadeMedida']); ?>
                                            </td>
                                            <td class="px-3 py-2 text-xs text-gray-600"><?php echo appEscape((string) $ln['criadoPorNome']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <footer class="avoid-break mt-12 grid grid-cols-2 gap-10 text-center text-xs text-gray-600">
                    <div class="border-t border-gray-500 pt-2">
                        <p class="font-semibold text-gray-800">Responsável pela emissão</p>
                        <p><?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></p>
                    </div>
                    <div class="border-t border-gray-500 pt-2">
                        <p class="font-semibold text-gray-800">Coordenação / Auditoria</p>
                        <p>Data: ____/____/________</p>
                    </div>
                </footer>
            </article>
        </main>
    </div>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/searchable-combobox.js?v=' . filemtime(__DIR__ . '/../../../assets/js/searchable-combobox.js')); ?>"></script>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
</body>
</html>
