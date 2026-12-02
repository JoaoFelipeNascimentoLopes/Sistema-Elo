<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.relatorios/validades-lotes');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$pageUrl = $baseUrl . '/pages/estoque/relatorios/validades-lotes.php';

$formatarQtd = static function (float $num): string {
    if (abs($num - round($num)) < 0.0005) {
        return number_format($num, 0, ',', '.');
    }
    return rtrim(rtrim(number_format($num, 3, ',', '.'), '0'), ',');
};
$formatarResumoEmbalagem = static function (float $qtd, string $unidadeBase, ?string $unidadeEmb, float $fator) use ($formatarQtd): string {
    $emb = trim((string) ($unidadeEmb ?? ''));
    if ($emb === '' || $fator <= 1.0001 || $qtd <= 0.0001) {
        return '';
    }
    $inteiras = (int) floor(($qtd + 0.00001) / $fator);
    $resto = round($qtd - ($inteiras * $fator), 3);
    if ($resto <= 0.0005) {
        return $inteiras . ' ' . $emb;
    }
    if ($inteiras > 0) {
        return $inteiras . ' ' . $emb . ' + ' . $formatarQtd($resto) . ' ' . $unidadeBase;
    }
    return '0 ' . $emb . ' (' . $formatarQtd($resto) . ' ' . $unidadeBase . ')';
};
$formatarCnpj = static function (?string $cnpj): string {
    $d = preg_replace('/\D+/', '', (string) ($cnpj ?? '')) ?? '';
    return strlen($d) === 14
        ? substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2)
        : trim((string) ($cnpj ?? ''));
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

$categorias = $pdo->query('SELECT idCategoriaEstoque, nomeCategoria, tipoCategoria FROM tbCategoriaEstoque ORDER BY nomeCategoria ASC')->fetchAll(PDO::FETCH_ASSOC);
$locais = $pdo->query('SELECT idLocalEstoque, nomeLocal, tipoLocal FROM tbLocalEstoque ORDER BY nomeLocal ASC')->fetchAll(PDO::FETCH_ASSOC);
$tiposCategoria = ['Insumo Geral', 'Medicamento', 'Alimento', 'Higiene / Limpeza', 'Vestuário / Enxoval', 'Material de Enfermagem'];
$faixasFiltro = [
    'todos' => 'Todos os lotes ativos',
    'criticos' => 'Apenas críticos (Vencidos + Até 30 dias)',
    'vencidos' => 'Somente vencidos',
    'ate30' => 'Vencendo em até 30 dias',
    'ate60' => 'Vencendo em 31 a 60 dias',
    'prazo' => 'Dentro do prazo (> 60 dias)',
    'sem_validade' => 'Sem data de validade',
];

$filtroBusca = is_scalar($_GET['busca'] ?? null) ? trim((string) $_GET['busca']) : '';
$filtroCategoria = is_scalar($_GET['categoria'] ?? null) ? (int) $_GET['categoria'] : 0;
$filtroLocal = is_scalar($_GET['local'] ?? null) ? (int) $_GET['local'] : 0;
$filtroTipo = is_scalar($_GET['tipo'] ?? null) ? trim((string) $_GET['tipo']) : '';
if ($filtroTipo !== '' && !in_array($filtroTipo, $tiposCategoria, true)) {
    $filtroTipo = '';
}
$filtroFaixa = is_scalar($_GET['faixa'] ?? null) ? trim((string) $_GET['faixa']) : 'todos';
if (!isset($faixasFiltro[$filtroFaixa])) {
    $filtroFaixa = 'todos';
}
$incluirZerados = isset($_GET['zerados']) && (string) $_GET['zerados'] === '1';
$orientacaoPdf = (is_scalar($_GET['orientacao'] ?? null) && (string) $_GET['orientacao'] === 'portrait') ? 'portrait' : 'landscape';
$baixarPdf = isset($_GET['pdf']) && (string) $_GET['pdf'] === '1';

$where = [];
$params = [];
if (!$incluirZerados) {
    $where[] = 'lt.quantidadeAtual > 0';
}
if ($filtroBusca !== '') {
    $where[] = '(i.nomeItem LIKE :q1 OR lt.numeroLote LIKE :q2 OR i.codigoBarras LIKE :q3)';
    $like = '%' . $filtroBusca . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
    $params['q3'] = $like;
}
if ($filtroCategoria > 0) {
    $where[] = 'i.idCategoriaEstoque = :cat';
    $params['cat'] = $filtroCategoria;
}
if ($filtroLocal > 0) {
    $where[] = 'COALESCE(lt.idLocalEstoque, i.idLocalPadrao) = :loc';
    $params['loc'] = $filtroLocal;
}
if ($filtroTipo !== '') {
    $where[] = 'c.tipoCategoria = :tipo';
    $params['tipo'] = $filtroTipo;
}

$sql = 'SELECT lt.idLoteEstoque, lt.numeroLote, lt.dataFabricacao, lt.dataValidade, lt.quantidadeAtual, lt.observacoes,
               i.idItemEstoque, i.nomeItem, i.dosagemConcentracao, i.marcaLaboratorio, i.unidadeMedida,
               i.unidadeEmbalagem, i.fatorConversao, i.itemControlado, i.codigoBarras,
               c.nomeCategoria, c.tipoCategoria,
               COALESCE(loc.nomeLocal, \'Sem local definido\') AS nomeLocal
        FROM tbLoteEstoque lt
        INNER JOIN tbItemEstoque i ON i.idItemEstoque = lt.idItemEstoque
        INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
        LEFT JOIN tbLocalEstoque loc ON loc.idLocalEstoque = COALESCE(lt.idLocalEstoque, i.idLocalPadrao)';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY (lt.dataValidade IS NULL) ASC, lt.dataValidade ASC, i.nomeItem ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$lotesBrutos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hoje = new DateTimeImmutable('today');
$kpiTotal = 0;
$kpiVencidos = 0;
$kpiAte30 = 0;
$kpiAte60 = 0;
$kpiPrazo = 0;
$kpiSemVal = 0;

$gruposMeta = [
    'vencidos' => '1. Lotes Vencidos (Retirar / Descartar)',
    'ate30' => '2. Vencendo em até 30 dias (Prioridade Máxima FEFO)',
    'ate60' => '3. Vencendo em 31 a 60 dias (Atenção)',
    'prazo' => '4. Dentro do Prazo (> 60 dias)',
    'sem_validade' => '5. Sem Data de Validade Definida',
];
$grupos = [];
$lotesFiltrados = [];

foreach ($lotesBrutos as $row) {
    $qtd = (float) $row['quantidadeAtual'];
    $valStr = $row['dataValidade'] ? (string) $row['dataValidade'] : null;
    $dias = null;

    if ($valStr === null) {
        $faixa = 'sem_validade';
        $prazoTxt = 'Indeterminada';
        $sitTxt = 'Sem validade';
        $kpiSemVal++;
    } else {
        $dtVal = new DateTimeImmutable($valStr);
        $dias = (int) $hoje->diff($dtVal)->format('%r%a');
        if ($dias < 0) {
            $faixa = 'vencidos';
            $prazoTxt = 'Vencido há ' . abs($dias) . ' dia(s)';
            $sitTxt = 'Vencido';
            $kpiVencidos++;
        } elseif ($dias === 0) {
            $faixa = 'ate30';
            $prazoTxt = 'Vence hoje!';
            $sitTxt = 'Vence hoje';
            $kpiAte30++;
        } elseif ($dias <= 30) {
            $faixa = 'ate30';
            $prazoTxt = 'Faltam ' . $dias . ' dia(s)';
            $sitTxt = 'Até 30 dias';
            $kpiAte30++;
        } elseif ($dias <= 60) {
            $faixa = 'ate60';
            $prazoTxt = 'Faltam ' . $dias . ' dia(s)';
            $sitTxt = '31 a 60 dias';
            $kpiAte60++;
        } else {
            $faixa = 'prazo';
            $prazoTxt = $dias . ' dias';
            $sitTxt = 'No prazo';
            $kpiPrazo++;
        }
    }
    $kpiTotal++;

    $passa = match ($filtroFaixa) {
        'criticos' => in_array($faixa, ['vencidos', 'ate30'], true),
        'todos' => true,
        default => $faixa === $filtroFaixa,
    };
    if (!$passa) {
        continue;
    }

    $resumoEmb = $formatarResumoEmbalagem($qtd, (string) $row['unidadeMedida'], $row['unidadeEmbalagem'], (float) ($row['fatorConversao'] ?? 1));
    $lote = $row + [
        'qtdFloat' => $qtd,
        'faixa' => $faixa,
        'dias' => $dias,
        'prazoTxt' => $prazoTxt,
        'sitTxt' => $sitTxt,
        'resumoEmb' => $resumoEmb,
    ];
    $lotesFiltrados[] = $lote;
    $grupos[$faixa][] = $lote;
}

$filtrosTxt = [];
if ($filtroFaixa !== 'todos') {
    $filtrosTxt[] = 'Faixa: ' . $faixasFiltro[$filtroFaixa];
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
    $filtrosTxt[] = 'Perfil: ' . $filtroTipo;
}
if ($filtroLocal > 0) {
    foreach ($locais as $l) {
        if ((int) $l['idLocalEstoque'] === $filtroLocal) {
            $filtrosTxt[] = 'Local: ' . $l['nomeLocal'];
            break;
        }
    }
}
if ($filtroBusca !== '') {
    $filtrosTxt[] = 'Busca: "' . $filtroBusca . '"';
}
if ($incluirZerados) {
    $filtrosTxt[] = 'Incluindo lotes zerados';
}
$resumoFiltros = $filtrosTxt ? implode(' · ', $filtrosTxt) : 'Todos os lotes com saldo ativo em ordem FEFO';
$emitidoEm = date('d/m/Y H:i');

$pdfQuery = array_filter([
    'busca' => $filtroBusca !== '' ? $filtroBusca : null,
    'categoria' => $filtroCategoria > 0 ? (string) $filtroCategoria : null,
    'local' => $filtroLocal > 0 ? (string) $filtroLocal : null,
    'tipo' => $filtroTipo !== '' ? $filtroTipo : null,
    'faixa' => $filtroFaixa !== 'todos' ? $filtroFaixa : null,
    'zerados' => $incluirZerados ? '1' : null,
    'orientacao' => $orientacaoPdf,
    'pdf' => '1',
], static fn ($v): bool => $v !== null);
$urlDownloadPdf = appTabUrl($pageUrl . '?' . http_build_query($pdfQuery));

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
            .kpi-box { border: 1px solid #cbd5e1; border-radius: 3px; padding: 2mm 2.5mm; background: #f8fafc; width: 20%; }
            .kpi-danger { border-color: #fda4af; background: #fff1f2; }
            .kpi-warn { border-color: #fcd34d; background: #fffbeb; }
            .kpi-sky { border-color: #93c5fd; background: #eff6ff; }
            .kpi-ok { border-color: #6ee7b7; background: #ecfdf5; }
            .kpi-lbl { font-size: 6pt; font-weight: bold; text-transform: uppercase; color: #64748b; }
            .kpi-val { font-size: 11.5pt; font-weight: bold; color: #0f172a; margin-top: 0.5mm; }
            table.data { width: 100%; border-collapse: collapse; margin-bottom: 3.5mm; font-size: 7.2pt; }
            table.data th { background: #1e293b; color: #fff; text-align: left; padding: 1.5mm 1.8mm; border: 1px solid #1e293b; }
            table.data td { padding: 1.4mm 1.8mm; border: 1px solid #cbd5e1; vertical-align: top; }
            table.data tr.zebra td { background: #f8fafc; }
            table.data tr.group-row td { background: #e6f4f5; color: #075b63; font-weight: bold; font-size: 7.8pt; border-color: #99d5db; }
            table.data tr.group-danger td { background: #ffe4e6; color: #9f1239; border-color: #fda4af; }
            table.data tr.group-warn td { background: #fef3c7; color: #92400e; border-color: #fcd34d; }
            .num { text-align: right; white-space: nowrap; }
            .center { text-align: center; }
            .sub { display: block; font-size: 6.3pt; color: #64748b; margin-top: 0.3mm; }
            .emb { display: block; font-size: 6.3pt; color: #4338ca; font-weight: bold; }
            .badge { display: inline-block; padding: 0.4mm 1.5mm; border-radius: 8px; font-size: 6.3pt; font-weight: bold; }
            .b-danger { background: #ffe4e6; color: #9f1239; }
            .b-warn { background: #fef3c7; color: #92400e; }
            .b-sky { background: #dbeafe; color: #1e40af; }
            .b-ok { background: #d1fae5; color: #065f46; }
            .b-gray { background: #e5e7eb; color: #374151; }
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
                        <p class="kicker">Sistema Elo · Módulo Estoque · Controle FEFO</p>
                        <h1 class="title">Relatório de Validades e Lotes</h1>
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
                        <div><strong>Lotes exibidos:</strong> <?php echo count($lotesFiltrados); ?></div>
                    </td>
                </tr>
            </table>
        </div>

        <table class="kpi-tbl">
            <tr>
                <td class="kpi-box"><div class="kpi-lbl">Lotes rastreados</div><div class="kpi-val"><?php echo $kpiTotal; ?></div></td>
                <td class="kpi-box <?php echo $kpiVencidos > 0 ? 'kpi-danger' : ''; ?>"><div class="kpi-lbl">Vencidos</div><div class="kpi-val"><?php echo $kpiVencidos; ?></div></td>
                <td class="kpi-box <?php echo $kpiAte30 > 0 ? 'kpi-warn' : ''; ?>"><div class="kpi-lbl">Até 30 dias</div><div class="kpi-val"><?php echo $kpiAte30; ?></div></td>
                <td class="kpi-box kpi-sky"><div class="kpi-lbl">31 a 60 dias</div><div class="kpi-val"><?php echo $kpiAte60; ?></div></td>
                <td class="kpi-box kpi-ok"><div class="kpi-lbl">No prazo (&gt; 60d)</div><div class="kpi-val"><?php echo $kpiPrazo; ?></div></td>
            </tr>
        </table>

        <?php if (!$lotesFiltrados): ?>
            <p style="text-align: center; padding: 8mm; border: 1px solid #cbd5e1; color: #64748b;">Nenhum lote encontrado para os filtros informados.</p>
        <?php else: ?>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 34%;">Item / Especificação</th>
                        <th style="width: 18%;">Nº Lote / Local</th>
                        <th class="center" style="width: 11%;">Validade</th>
                        <th class="center" style="width: 13%;">Prazo</th>
                        <th class="num" style="width: 13%;">Saldo do lote</th>
                        <th class="center" style="width: 11%;">Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($gruposMeta as $kG => $tituloG): ?>
                        <?php if (empty($grupos[$kG])) continue; ?>
                        <?php $gCls = $kG === 'vencidos' ? 'group-row group-danger' : ($kG === 'ate30' ? 'group-row group-warn' : 'group-row'); ?>
                        <tr class="<?php echo $gCls; ?>">
                            <td colspan="6"><?php echo appEscape($tituloG); ?> — <?php echo count($grupos[$kG]); ?> lote(s)</td>
                        </tr>
                        <?php $il = 0; foreach ($grupos[$kG] as $lt): ?>
                            <?php
                            $bCls = match ($lt['faixa']) {
                                'vencidos' => 'b-danger',
                                'ate30' => 'b-warn',
                                'ate60' => 'b-sky',
                                'prazo' => 'b-ok',
                                default => 'b-gray',
                            };
                            ?>
                            <tr class="<?php echo $il++ % 2 === 1 ? 'zebra' : ''; ?>">
                                <td>
                                    <strong><?php echo appEscape((string) $lt['nomeItem']); ?></strong>
                                    <?php if (!empty($lt['dosagemConcentracao'])): ?> (<?php echo appEscape((string) $lt['dosagemConcentracao']); ?>)<?php endif; ?>
                                    <span class="sub"><?php echo appEscape($lt['nomeCategoria'] . (!empty($lt['marcaLaboratorio']) ? ' · ' . $lt['marcaLaboratorio'] : '')); ?></span>
                                </td>
                                <td>
                                    <strong><?php echo appEscape((string) $lt['numeroLote']); ?></strong>
                                    <span class="sub"><?php echo appEscape((string) $lt['nomeLocal']); ?></span>
                                </td>
                                <td class="center"><strong><?php echo !empty($lt['dataValidade']) ? appEscape(date('d/m/Y', strtotime((string) $lt['dataValidade']))) : '—'; ?></strong></td>
                                <td class="center"><?php echo appEscape($lt['prazoTxt']); ?></td>
                                <td class="num">
                                    <strong><?php echo appEscape($formatarQtd($lt['qtdFloat']) . ' ' . $lt['unidadeMedida']); ?></strong>
                                    <?php if ($lt['resumoEmb'] !== ''): ?><span class="emb"><?php echo appEscape($lt['resumoEmb']); ?></span><?php endif; ?>
                                </td>
                                <td class="center"><span class="badge <?php echo $bCls; ?>"><?php echo appEscape($lt['sitTxt']); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <table class="signs">
            <tr>
                <td><div class="sign-line">Responsável pelo estoque / Farmácia<br><?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></div></td>
                <td><div class="sign-line">Conferência / Coordenação<br>Data: ____/____/________</div></td>
            </tr>
        </table>
    </body>
    </html>
    <?php
    $pdfHtml = (string) ob_get_clean();
    $dompdf->loadHtml($pdfHtml, 'UTF-8');
    $dompdf->setPaper('A4', $orientacaoPdf);
    $dompdf->render();
    $dompdf->stream('validades-e-lotes-fefo-' . date('Ymd-Hi') . '.pdf', ['Attachment' => true]);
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
        }
    </style>
</head>
<body class="flex h-screen flex-col overflow-hidden bg-gray-100 font-sans text-gray-800">
    <?php include __DIR__ . '/../../../components/estoque/navbar-estoque.php'; ?>
    <div class="flex min-h-0 flex-1 overflow-hidden">
        <?php include __DIR__ . '/../../../components/estoque/sidebar-estoque.php'; ?>
        <main class="min-h-0 min-w-0 flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">
            <header class="no-print mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-bold text-gray-800">Controle de Validades e Lotes (FEFO)</h1>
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
                    <label class="text-xs font-semibold text-gray-600">Pesquisa rápida
                        <input type="search" name="busca" value="<?php echo appEscape($filtroBusca); ?>" placeholder="Item, nº do lote ou EAN..." class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal text-gray-800">
                    </label>
                    <label class="text-xs font-semibold text-gray-600">Faixa de vencimento
                        <select name="faixa" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <?php foreach ($faixasFiltro as $kF => $rotF): ?>
                                <option value="<?php echo appEscape($kF); ?>" <?php echo $filtroFaixa === $kF ? 'selected' : ''; ?>><?php echo appEscape($rotF); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php
                    $comboConfig = [
                        'id' => 'filtroCatValidade',
                        'name' => 'categoria',
                        'label' => 'Categoria',
                        'labelClass' => 'block text-xs font-semibold text-gray-600',
                        'placeholder' => 'Todas...',
                        'emptyOptionLabel' => 'Todas as categorias',
                        'value' => $filtroCategoria > 0 ? (string) $filtroCategoria : '',
                        'options' => array_map(static fn (array $c): array => [
                            'value' => (int) $c['idCategoriaEstoque'],
                            'label' => $c['nomeCategoria'] . ' (' . $c['tipoCategoria'] . ')',
                        ], $categorias),
                    ];
                    include __DIR__ . '/../../../components/searchable-combobox.php';

                    $comboConfig = [
                        'id' => 'filtroLocValidade',
                        'name' => 'local',
                        'label' => 'Local de armazenagem',
                        'labelClass' => 'block text-xs font-semibold text-gray-600',
                        'placeholder' => 'Todos...',
                        'emptyOptionLabel' => 'Todos os locais',
                        'value' => $filtroLocal > 0 ? (string) $filtroLocal : '',
                        'options' => array_map(static fn (array $l): array => [
                            'value' => (int) $l['idLocalEstoque'],
                            'label' => $l['nomeLocal'] . ' · ' . $l['tipoLocal'],
                        ], $locais),
                    ];
                    include __DIR__ . '/../../../components/searchable-combobox.php';
                    ?>
                    <label class="text-xs font-semibold text-gray-600">Perfil / Tipo do item
                        <select name="tipo" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <option value="">Todos os perfis</option>
                            <?php foreach ($tiposCategoria as $tp): ?>
                                <option value="<?php echo appEscape($tp); ?>" <?php echo $filtroTipo === $tp ? 'selected' : ''; ?>><?php echo appEscape($tp); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-gray-600">Orientação PDF / Impressão
                        <select name="orientacao" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <option value="landscape" <?php echo $orientacaoPdf === 'landscape' ? 'selected' : ''; ?>>Paisagem (A4 Horizontal)</option>
                            <option value="portrait" <?php echo $orientacaoPdf === 'portrait' ? 'selected' : ''; ?>>Retrato (A4 Vertical)</option>
                        </select>
                    </label>
                    <div class="flex items-end gap-2 lg:col-span-2">
                        <button type="submit" class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg bg-elo-teal px-4 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                            <i class="ph ph-funnel text-base"></i> Filtrar
                        </button>
                        <a href="<?php echo appEscape(appTabUrl($pageUrl)); ?>" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-600 hover:bg-gray-50">Limpar</a>
                    </div>
                </div>
                <div class="mt-3 border-t border-gray-100 pt-3 text-xs text-gray-700">
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium">
                        <input type="checkbox" name="zerados" value="1" <?php echo $incluirZerados ? 'checked' : ''; ?> class="rounded border-gray-300 text-gray-600">
                        <span>Incluir lotes com saldo zerado (histórico)</span>
                    </label>
                </div>
            </form>

            <!-- Folha Executiva -->
            <article class="print-sheet mx-auto max-w-7xl rounded-2xl border border-gray-200 bg-white p-5 shadow-sm md:p-8">
                <header class="avoid-break border-b-2 border-elo-teal pb-4">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.16em] text-elo-teal">Sistema Elo · Módulo Estoque · Controle FEFO</p>
                            <h2 class="mt-1 text-2xl font-bold uppercase tracking-wide text-gray-900">Relatório de Validades e Lotes</h2>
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
                            <p><strong>Lotes exibidos:</strong> <?php echo count($lotesFiltrados); ?></p>
                        </div>
                    </div>
                </header>

                <!-- 5 KPIs -->
                <div class="avoid-break my-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Lotes rastreados</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900"><?php echo $kpiTotal; ?></p>
                    </div>
                    <div class="rounded-xl border <?php echo $kpiVencidos > 0 ? 'border-rose-300 bg-rose-50' : 'border-slate-200 bg-white'; ?> p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide <?php echo $kpiVencidos > 0 ? 'text-rose-700' : 'text-slate-500'; ?>">Vencidos</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums <?php echo $kpiVencidos > 0 ? 'text-rose-900' : 'text-slate-800'; ?>"><?php echo $kpiVencidos; ?></p>
                    </div>
                    <div class="rounded-xl border <?php echo $kpiAte30 > 0 ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-white'; ?> p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide <?php echo $kpiAte30 > 0 ? 'text-amber-700' : 'text-slate-500'; ?>">Até 30 dias</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums <?php echo $kpiAte30 > 0 ? 'text-amber-900' : 'text-slate-800'; ?>"><?php echo $kpiAte30; ?></p>
                    </div>
                    <div class="rounded-xl border border-sky-200 bg-sky-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-sky-700">31 a 60 dias</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-sky-900"><?php echo $kpiAte60; ?></p>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">No prazo (&gt; 60d)</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-900"><?php echo $kpiPrazo; ?></p>
                    </div>
                </div>

                <?php if (!$lotesFiltrados): ?>
                    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-6 py-10 text-center text-sm text-gray-500">
                        Nenhum lote encontrado para os filtros informados.
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full min-w-[900px] border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-800 text-xs uppercase tracking-wide text-white">
                                    <th class="px-3 py-2.5 text-left">Item / Especificação</th>
                                    <th class="px-3 py-2.5 text-left">Nº Lote / Local</th>
                                    <th class="px-3 py-2.5 text-center">Validade</th>
                                    <th class="px-3 py-2.5 text-center">Prazo restante</th>
                                    <th class="px-3 py-2.5 text-right">Saldo do lote</th>
                                    <th class="px-3 py-2.5 text-center">Situação FEFO</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($gruposMeta as $kG => $tituloG): ?>
                                    <?php if (empty($grupos[$kG])) continue; ?>
                                    <?php
                                    $rowHdrCls = match ($kG) {
                                        'vencidos' => 'border-t border-rose-300 bg-rose-100/90 text-rose-950',
                                        'ate30' => 'border-t border-amber-300 bg-amber-100/80 text-amber-950',
                                        'ate60' => 'border-t border-sky-200 bg-sky-50 text-sky-900',
                                        default => 'border-t border-teal-200 bg-teal-50/90 text-teal-900',
                                    };
                                    ?>
                                    <tr class="<?php echo $rowHdrCls; ?>">
                                        <td colspan="6" class="px-3 py-2 text-xs font-bold uppercase tracking-wide">
                                            <?php echo appEscape($tituloG); ?> (<?php echo count($grupos[$kG]); ?> lote(s))
                                        </td>
                                    </tr>
                                    <?php foreach ($grupos[$kG] as $lt): ?>
                                        <?php
                                        $badgeCls = match ($lt['faixa']) {
                                            'vencidos' => 'bg-rose-100 text-rose-800',
                                            'ate30' => 'bg-amber-100 text-amber-800',
                                            'ate60' => 'bg-sky-100 text-sky-800',
                                            'prazo' => 'bg-emerald-100 text-emerald-800',
                                            default => 'bg-gray-200 text-gray-700',
                                        };
                                        ?>
                                        <tr class="border-t border-gray-200 even:bg-gray-50/60">
                                            <td class="px-3 py-2.5">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="font-semibold text-gray-900" data-preserve-case><?php echo appEscape((string) $lt['nomeItem']); ?></span>
                                                    <?php if (!empty($lt['dosagemConcentracao'])): ?>
                                                        <span class="rounded bg-teal-100 px-1.5 py-0.5 text-[10px] font-semibold text-teal-800"><?php echo appEscape((string) $lt['dosagemConcentracao']); ?></span>
                                                    <?php endif; ?>
                                                    <?php if ((int) $lt['itemControlado'] === 1): ?>
                                                        <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">Controlado</span>
                                                    <?php endif; ?>
                                                </div>
                                                <p class="mt-0.5 text-xs text-gray-500"><?php echo appEscape($lt['nomeCategoria'] . (!empty($lt['marcaLaboratorio']) ? ' · ' . $lt['marcaLaboratorio'] : '')); ?></p>
                                            </td>
                                            <td class="px-3 py-2.5 text-xs">
                                                <p class="font-mono font-semibold text-gray-800"><?php echo appEscape((string) $lt['numeroLote']); ?></p>
                                                <p class="text-gray-500"><?php echo appEscape((string) $lt['nomeLocal']); ?></p>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-center font-bold tabular-nums <?php echo $lt['faixa'] === 'vencidos' ? 'text-rose-700' : ($lt['faixa'] === 'ate30' ? 'text-amber-700' : 'text-gray-800'); ?>">
                                                <?php echo !empty($lt['dataValidade']) ? appEscape(date('d/m/Y', strtotime((string) $lt['dataValidade']))) : '—'; ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-center text-xs font-medium text-gray-700">
                                                <?php echo appEscape($lt['prazoTxt']); ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">
                                                <span class="block font-bold text-gray-900"><?php echo appEscape($formatarQtd($lt['qtdFloat']) . ' ' . $lt['unidadeMedida']); ?></span>
                                                <?php if ($lt['resumoEmb'] !== ''): ?>
                                                    <span class="block text-[11px] font-medium text-indigo-700"><?php echo appEscape($lt['resumoEmb']); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-center">
                                                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold <?php echo $badgeCls; ?>"><?php echo appEscape($lt['sitTxt']); ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <footer class="avoid-break mt-12 grid grid-cols-2 gap-10 text-center text-xs text-gray-600">
                    <div class="border-t border-gray-500 pt-2">
                        <p class="font-semibold text-gray-800">Responsável pelo estoque / Farmácia</p>
                        <p><?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></p>
                    </div>
                    <div class="border-t border-gray-500 pt-2">
                        <p class="font-semibold text-gray-800">Conferência / Coordenação</p>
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
