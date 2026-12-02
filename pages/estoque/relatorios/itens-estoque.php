<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.relatorios/itens-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$pageUrl = $baseUrl . '/pages/estoque/relatorios/itens-estoque.php';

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
    if (strlen($d) === 14) {
        return substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2);
    }
    return trim((string) ($cnpj ?? ''));
};

$instituicao = $pdo->query(
    'SELECT nomeFantasia, razaoSocial, cnpj, cidade, uf, telefone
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

$categorias = $pdo->query(
    'SELECT idCategoriaEstoque, nomeCategoria, tipoCategoria
     FROM tbCategoriaEstoque
     ORDER BY nomeCategoria ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$locais = $pdo->query(
    'SELECT idLocalEstoque, nomeLocal, tipoLocal
     FROM tbLocalEstoque
     ORDER BY nomeLocal ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$tiposCategoria = [
    'Insumo Geral',
    'Medicamento',
    'Alimento',
    'Higiene / Limpeza',
    'Vestuário / Enxoval',
    'Material de Enfermagem',
];
$situacoesFiltro = [
    'todos' => 'Todas as situações',
    'criticos' => 'Apenas críticos (Zerados + Abaixo do mínimo)',
    'zerado' => 'Somente zerados',
    'abaixo' => 'Somente abaixo do mínimo',
    'normal' => 'Somente normais',
];
$agrupamentosPermitidos = [
    'categoria' => 'Categoria',
    'local' => 'Local de armazenagem',
    'tipo' => 'Perfil / Tipo do item',
    'situacao' => 'Situação do saldo',
    'nenhum' => 'Lista corrida (sem agrupamento)',
];

// Lê filtros (aceita GET para visualização/impressão e GET ?pdf=1 para download Dompdf)
$filtroCategoria = is_scalar($_GET['categoria'] ?? null) ? (int) $_GET['categoria'] : 0;
$filtroTipo = is_scalar($_GET['tipo'] ?? null) ? trim((string) $_GET['tipo']) : '';
if ($filtroTipo !== '' && !in_array($filtroTipo, $tiposCategoria, true)) {
    $filtroTipo = '';
}
$filtroLocal = is_scalar($_GET['local'] ?? null) ? (int) $_GET['local'] : 0;
$filtroSituacao = is_scalar($_GET['situacao'] ?? null) ? trim((string) $_GET['situacao']) : 'todos';
if (!isset($situacoesFiltro[$filtroSituacao])) {
    $filtroSituacao = 'todos';
}
$agruparPor = is_scalar($_GET['agrupar'] ?? null) ? trim((string) $_GET['agrupar']) : 'categoria';
if (!isset($agrupamentosPermitidos[$agruparPor])) {
    $agruparPor = 'categoria';
}
$filtroBusca = is_scalar($_GET['busca'] ?? null) ? trim((string) $_GET['busca']) : '';
$incluirInativos = isset($_GET['inativos']) && (string) $_GET['inativos'] === '1';
$apenasControlados = isset($_GET['controlados']) && (string) $_GET['controlados'] === '1';
$modoConferencia = isset($_GET['conferencia']) && (string) $_GET['conferencia'] === '1';
$orientacaoPdf = (is_scalar($_GET['orientacao'] ?? null) && (string) $_GET['orientacao'] === 'portrait') ? 'portrait' : 'landscape';
$baixarPdf = isset($_GET['pdf']) && (string) $_GET['pdf'] === '1';

// Monta consulta SQL com filtros seguros
$where = [];
$params = [];
if (!$incluirInativos) {
    $where[] = 'i.ativo = 1';
}
if ($filtroCategoria > 0) {
    $where[] = 'i.idCategoriaEstoque = :cat';
    $params['cat'] = $filtroCategoria;
}
if ($filtroTipo !== '') {
    $where[] = 'c.tipoCategoria = :tipo';
    $params['tipo'] = $filtroTipo;
}
if ($filtroLocal > 0) {
    $where[] = 'i.idLocalPadrao = :loc';
    $params['loc'] = $filtroLocal;
}
if ($apenasControlados) {
    $where[] = 'i.itemControlado = 1';
}
if ($filtroBusca !== '') {
    $where[] = '(i.nomeItem LIKE :q1 OR i.marcaLaboratorio LIKE :q2 OR i.descricaoPrincipioAtivo LIKE :q3 OR i.codigoBarras LIKE :q4)';
    $like = '%' . $filtroBusca . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
    $params['q3'] = $like;
    $params['q4'] = $like;
}
if ($filtroSituacao === 'zerado') {
    $where[] = 'i.quantidadeAtual <= 0';
} elseif ($filtroSituacao === 'abaixo') {
    $where[] = 'i.quantidadeAtual > 0 AND i.quantidadeMinima > 0 AND i.quantidadeAtual <= i.quantidadeMinima';
} elseif ($filtroSituacao === 'criticos') {
    $where[] = '(i.quantidadeAtual <= 0 OR (i.quantidadeMinima > 0 AND i.quantidadeAtual <= i.quantidadeMinima))';
} elseif ($filtroSituacao === 'normal') {
    $where[] = 'i.quantidadeAtual > 0 AND (i.quantidadeMinima <= 0 OR i.quantidadeAtual > i.quantidadeMinima)';
}

$sql = 'SELECT i.idItemEstoque, i.codigoBarras, i.nomeItem, i.marcaLaboratorio,
               i.descricaoPrincipioAtivo, i.unidadeMedida, i.unidadeEmbalagem, i.fatorConversao,
               i.quantidadeAtual, i.quantidadeMinima, i.controlaValidade, i.itemControlado,
               i.dosagemConcentracao, i.formaFarmaceutica, i.viaAdministracao, i.exigeReceita,
               i.conservacao, i.tamanhoEspecificacao, i.ativo,
               c.idCategoriaEstoque, c.nomeCategoria, c.tipoCategoria,
               l.idLocalEstoque, COALESCE(l.nomeLocal, \'Sem local padrão\') AS nomeLocal,
               l.tipoLocal
        FROM tbItemEstoque i
        INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
        LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = i.idLocalPadrao';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY c.nomeCategoria ASC, i.nomeItem ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$itensBrutos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Enriquece dados, calcula KPIs, síntese por categoria e fila de reposição
$kpiTotal = 0;
$kpiNormal = 0;
$kpiAbaixo = 0;
$kpiZerado = 0;
$kpiInativos = 0;
$kpiMedicamentos = 0;
$kpiControlados = 0;
$kpiValidade = 0;

$sinteseCategorias = [];
$prioridadesReposicao = [];
$itensProcessados = [];

foreach ($itensBrutos as $row) {
    $ativo = (int) $row['ativo'] === 1;
    $atual = (float) $row['quantidadeAtual'];
    $min = (float) $row['quantidadeMinima'];
    $fator = (float) ($row['fatorConversao'] ?? 1);
    $emb = trim((string) ($row['unidadeEmbalagem'] ?? ''));
    $un = (string) $row['unidadeMedida'];

    if (!$ativo) {
        $situacaoKey = 'inativo';
        $situacaoLabel = 'Inativo';
        $ordemSituacao = 4;
        $kpiInativos++;
    } elseif ($atual <= 0.0001) {
        $situacaoKey = 'zerado';
        $situacaoLabel = 'Zerado';
        $ordemSituacao = 1;
        $kpiZerado++;
    } elseif ($min > 0 && $atual <= $min) {
        $situacaoKey = 'abaixo';
        $situacaoLabel = 'Abaixo do mínimo';
        $ordemSituacao = 2;
        $kpiAbaixo++;
    } else {
        $situacaoKey = 'normal';
        $situacaoLabel = 'Normal';
        $ordemSituacao = 3;
        $kpiNormal++;
    }

    $kpiTotal++;
    if ($row['tipoCategoria'] === 'Medicamento') {
        $kpiMedicamentos++;
    }
    if ((int) $row['itemControlado'] === 1) {
        $kpiControlados++;
    }
    if ((int) $row['controlaValidade'] === 1) {
        $kpiValidade++;
    }

    $coberturaPct = $min > 0
        ? min(100, (int) round(($atual / $min) * 100))
        : ($atual > 0 ? 100 : 0);

    $deficit = $min > 0 ? max(0.0, round($min - $atual, 3)) : 0.0;
    $sugestaoEmb = '';
    if ($deficit > 0.0001 && $emb !== '' && $fator > 1.0001) {
        $qtdEmbsSug = (int) ceil($deficit / $fator);
        $sugestaoEmb = $qtdEmbsSug . ' ' . $emb . ' (' . $formatarQtd($qtdEmbsSug * $fator) . ' ' . $un . ')';
    }

    $conversaoTxt = ($emb !== '' && $fator > 0)
        ? ('1 ' . $emb . ' = ' . $formatarQtd($fator) . ' ' . $un)
        : '—';
    $resumoEmb = $formatarResumoEmbalagem($atual, $un, $emb, $fator);

    $item = $row + [
        'ativoBool' => $ativo,
        'atualFloat' => $atual,
        'minFloat' => $min,
        'fatorFloat' => $fator,
        'embLimpa' => $emb,
        'situacaoKey' => $situacaoKey,
        'situacaoLabel' => $situacaoLabel,
        'ordemSituacao' => $ordemSituacao,
        'coberturaPct' => $coberturaPct,
        'deficit' => $deficit,
        'sugestaoEmb' => $sugestaoEmb,
        'conversaoTxt' => $conversaoTxt,
        'resumoEmb' => $resumoEmb,
    ];
    $itensProcessados[] = $item;

    // Síntese por categoria
    $catId = (int) $row['idCategoriaEstoque'];
    if (!isset($sinteseCategorias[$catId])) {
        $sinteseCategorias[$catId] = [
            'nome' => (string) $row['nomeCategoria'],
            'tipo' => (string) $row['tipoCategoria'],
            'total' => 0,
            'normal' => 0,
            'abaixo' => 0,
            'zerado' => 0,
            'inativo' => 0,
        ];
    }
    $sinteseCategorias[$catId]['total']++;
    $sinteseCategorias[$catId][$situacaoKey]++;

    // Prioridades de reposição (itens ativos zerados ou abaixo do mínimo)
    if ($ativo && ($situacaoKey === 'zerado' || $situacaoKey === 'abaixo')) {
        $prioridadesReposicao[] = $item;
    }
}

usort($prioridadesReposicao, static function (array $a, array $b): int {
    return [$a['ordemSituacao'], $a['coberturaPct'], $a['nomeItem']]
        <=> [$b['ordemSituacao'], $b['coberturaPct'], $b['nomeItem']];
});

$ativosTotal = max(0, $kpiTotal - $kpiInativos);
$taxaSaude = $ativosTotal > 0 ? (int) round(($kpiNormal / $ativosTotal) * 100) : 100;
$totalCriticos = $kpiZerado + $kpiAbaixo;

// Agrupa itens conforme seleção do usuário
$grupos = [];
foreach ($itensProcessados as $it) {
    $chaveGrupo = match ($agruparPor) {
        'local' => (string) $it['nomeLocal'] . (!empty($it['tipoLocal']) ? ' · ' . $it['tipoLocal'] : ''),
        'tipo' => (string) $it['tipoCategoria'],
        'situacao' => match ($it['situacaoKey']) {
            'zerado' => '1. Estoque Zerado (Crítico)',
            'abaixo' => '2. Abaixo do Estoque Mínimo (Alerta)',
            'normal' => '3. Estoque Normal',
            default => '4. Itens Inativos',
        },
        'nenhum' => 'Catálogo Completo de Itens',
        default => (string) $it['nomeCategoria'] . ' (' . $it['tipoCategoria'] . ')',
    };
    $grupos[$chaveGrupo][] = $it;
}
if ($agruparPor === 'situacao' || $agruparPor === 'local' || $agruparPor === 'tipo') {
    ksort($grupos, SORT_NATURAL | SORT_FLAG_CASE);
}

// Monta resumo textual dos filtros ativos para o cabeçalho oficial
$filtrosAtivosTexto = [];
if ($filtroCategoria > 0) {
    foreach ($categorias as $c) {
        if ((int) $c['idCategoriaEstoque'] === $filtroCategoria) {
            $filtrosAtivosTexto[] = 'Categoria: ' . $c['nomeCategoria'];
            break;
        }
    }
}
if ($filtroTipo !== '') {
    $filtrosAtivosTexto[] = 'Perfil: ' . $filtroTipo;
}
if ($filtroLocal > 0) {
    foreach ($locais as $l) {
        if ((int) $l['idLocalEstoque'] === $filtroLocal) {
            $filtrosAtivosTexto[] = 'Local: ' . $l['nomeLocal'];
            break;
        }
    }
}
if ($filtroSituacao !== 'todos') {
    $filtrosAtivosTexto[] = 'Situação: ' . $situacoesFiltro[$filtroSituacao];
}
if ($apenasControlados) {
    $filtrosAtivosTexto[] = 'Somente controlados';
}
if ($incluirInativos) {
    $filtrosAtivosTexto[] = 'Incluindo inativos';
}
if ($filtroBusca !== '') {
    $filtrosAtivosTexto[] = 'Busca: "' . $filtroBusca . '"';
}
if ($modoConferencia) {
    $filtrosAtivosTexto[] = 'Folha de conferência física';
}
$resumoFiltros = $filtrosAtivosTexto ? implode(' · ', $filtrosAtivosTexto) : 'Todos os itens ativos do estoque';

$emitidoEm = date('d/m/Y H:i');

// Constrói URL para baixar PDF preservando filtros atuais + tabToken
$pdfQuery = array_filter([
    'categoria' => $filtroCategoria > 0 ? (string) $filtroCategoria : null,
    'tipo' => $filtroTipo !== '' ? $filtroTipo : null,
    'local' => $filtroLocal > 0 ? (string) $filtroLocal : null,
    'situacao' => $filtroSituacao !== 'todos' ? $filtroSituacao : null,
    'agrupar' => $agruparPor !== 'categoria' ? $agruparPor : null,
    'busca' => $filtroBusca !== '' ? $filtroBusca : null,
    'inativos' => $incluirInativos ? '1' : null,
    'controlados' => $apenasControlados ? '1' : null,
    'conferencia' => $modoConferencia ? '1' : null,
    'orientacao' => $orientacaoPdf,
    'pdf' => '1',
], static fn ($v): bool => $v !== null);
$urlDownloadPdf = appTabUrl($pageUrl . '?' . http_build_query($pdfQuery));

// Geração de PDF oficial via Dompdf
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
            body { font-family: "DejaVu Sans", sans-serif; font-size: 8pt; color: #1f2937; margin: 0; }
            .header { border-bottom: 2px solid #007c89; padding-bottom: 4mm; margin-bottom: 4mm; }
            .header-table { width: 100%; border-collapse: collapse; }
            .header-table td { vertical-align: top; }
            .kicker { font-size: 6.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: #007c89; margin: 0 0 1mm; }
            .title { font-size: 13.5pt; font-weight: bold; color: #111827; margin: 0 0 1mm; text-transform: uppercase; }
            .subtitle { font-size: 7.5pt; color: #4b5563; margin: 0; }
            .meta { text-align: right; font-size: 7pt; color: #4b5563; line-height: 1.45; }
            .kpi-table { width: 100%; border-collapse: separate; border-spacing: 2mm 0; margin: 0 -2mm 4mm; }
            .kpi-box { border: 1px solid #cbd5e1; border-radius: 3px; padding: 2mm 2.5mm; background: #f8fafc; }
            .kpi-ok { border-color: #6ee7b7; background: #ecfdf5; }
            .kpi-warn { border-color: #fcd34d; background: #fffbeb; }
            .kpi-danger { border-color: #fda4af; background: #fff1f2; }
            .kpi-label { font-size: 6.2pt; font-weight: bold; text-transform: uppercase; color: #64748b; }
            .kpi-val { font-size: 12pt; font-weight: bold; color: #0f172a; margin-top: 0.5mm; }
            .kpi-sub { font-size: 6.2pt; color: #64748b; margin-top: 0.5mm; }
            .sec-title { font-size: 8.5pt; font-weight: bold; text-transform: uppercase; color: #075b63; border-left: 3px solid #007c89; padding-left: 2mm; margin: 4mm 0 2mm; }
            table.data { width: 100%; border-collapse: collapse; margin-bottom: 3.5mm; font-size: 7.2pt; }
            table.data th { background: #1e293b; color: #ffffff; text-align: left; padding: 1.5mm 1.8mm; border: 1px solid #1e293b; font-weight: bold; }
            table.data td { padding: 1.4mm 1.8mm; border: 1px solid #cbd5e1; vertical-align: top; }
            table.data tr.zebra td { background: #f8fafc; }
            table.data tr.group-row td { background: #e6f4f5; color: #075b63; font-weight: bold; font-size: 7.8pt; border-color: #99d5db; }
            .num { text-align: right; white-space: nowrap; }
            .center { text-align: center; }
            .sub { display: block; font-size: 6.3pt; color: #64748b; margin-top: 0.4mm; }
            .emb { display: block; font-size: 6.3pt; color: #4338ca; font-weight: bold; margin-top: 0.3mm; }
            .badge { display: inline-block; padding: 0.5mm 1.6mm; border-radius: 8px; font-size: 6.3pt; font-weight: bold; }
            .b-ok { background: #d1fae5; color: #065f46; }
            .b-warn { background: #fef3c7; color: #92400e; }
            .b-danger { background: #ffe4e6; color: #9f1239; }
            .b-off { background: #e5e7eb; color: #374151; }
            .b-ctrl { background: #ffe4e6; color: #9f1239; margin-left: 1mm; }
            .bar-wrap { width: 100%; height: 2mm; background: #e2e8f0; border-radius: 2px; overflow: hidden; margin-top: 0.8mm; }
            .bar-fill { height: 2mm; }
            .fill-ok { background: #10b981; }
            .fill-warn { background: #f59e0b; }
            .fill-danger { background: #e11d48; }
            .blank-line { border-bottom: 1px solid #94a3b8; height: 4mm; }
            .sign-table { width: 100%; border-collapse: collapse; margin-top: 9mm; page-break-inside: avoid; }
            .sign-table td { width: 50%; text-align: center; padding: 0 10mm; font-size: 7.2pt; color: #4b5563; }
            .sign-line { border-top: 1px solid #475569; padding-top: 1.5mm; }
        </style>
    </head>
    <body>
        <div class="header">
            <table class="header-table">
                <tr>
                    <td style="width: 65%;">
                        <p class="kicker">Sistema Elo · Módulo Estoque · Relatório Gerencial</p>
                        <h1 class="title">Posição Atual de Estoque</h1>
                        <p class="subtitle">
                            <strong><?php echo appEscape($nomeInstituicao); ?></strong>
                            <?php if ($cnpjInstituicao !== ''): ?> · CNPJ <?php echo appEscape($cnpjInstituicao); ?><?php endif; ?>
                            <?php if ($localInstituicao !== ''): ?> · <?php echo appEscape($localInstituicao); ?><?php endif; ?>
                        </p>
                        <p class="subtitle" style="margin-top: 0.8mm;">Filtros: <?php echo appEscape($resumoFiltros); ?></p>
                    </td>
                    <td class="meta" style="width: 35%;">
                        <div><strong>Emitido em:</strong> <?php echo appEscape($emitidoEm); ?></div>
                        <div><strong>Responsável:</strong> <?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></div>
                        <div><strong>Agrupamento:</strong> <?php echo appEscape($agrupamentosPermitidos[$agruparPor]); ?></div>
                    </td>
                </tr>
            </table>
        </div>

        <table class="kpi-table">
            <tr>
                <td class="kpi-box" style="width: 20%;">
                    <div class="kpi-label">Itens listados</div>
                    <div class="kpi-val"><?php echo $kpiTotal; ?></div>
                    <div class="kpi-sub"><?php echo $kpiMedicamentos; ?> med. · <?php echo $kpiControlados; ?> controlados</div>
                </td>
                <td class="kpi-box kpi-ok" style="width: 20%;">
                    <div class="kpi-label">Saúde do estoque</div>
                    <div class="kpi-val"><?php echo $taxaSaude; ?>%</div>
                    <div class="kpi-sub"><?php echo $kpiNormal; ?> de <?php echo $ativosTotal; ?> ativos normais</div>
                </td>
                <td class="kpi-box <?php echo $kpiAbaixo > 0 ? 'kpi-warn' : ''; ?>" style="width: 20%;">
                    <div class="kpi-label">Abaixo do mínimo</div>
                    <div class="kpi-val"><?php echo $kpiAbaixo; ?></div>
                    <div class="kpi-sub">Necessitam atenção</div>
                </td>
                <td class="kpi-box <?php echo $kpiZerado > 0 ? 'kpi-danger' : ''; ?>" style="width: 20%;">
                    <div class="kpi-label">Estoque zerado</div>
                    <div class="kpi-val"><?php echo $kpiZerado; ?></div>
                    <div class="kpi-sub">Sem saldo disponível</div>
                </td>
                <td class="kpi-box" style="width: 20%;">
                    <div class="kpi-label">Controle de validade</div>
                    <div class="kpi-val"><?php echo $kpiValidade; ?></div>
                    <div class="kpi-sub">Itens com rastreio de lote</div>
                </td>
            </tr>
        </table>

        <?php if ($sinteseCategorias): ?>
            <div class="sec-title">1. Síntese por Categoria</div>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 34%;">Categoria</th>
                        <th style="width: 20%;">Perfil</th>
                        <th class="center" style="width: 9%;">Total</th>
                        <th class="center" style="width: 9%;">Normal</th>
                        <th class="center" style="width: 9%;">Alerta</th>
                        <th class="center" style="width: 9%;">Zerado</th>
                        <th class="center" style="width: 10%;">Cobertura</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $idxC = 0; foreach ($sinteseCategorias as $sc): ?>
                        <?php
                        $ativosCat = max(0, $sc['total'] - $sc['inativo']);
                        $pctCat = $ativosCat > 0 ? (int) round(($sc['normal'] / $ativosCat) * 100) : 100;
                        ?>
                        <tr class="<?php echo $idxC++ % 2 === 1 ? 'zebra' : ''; ?>">
                            <td><strong><?php echo appEscape($sc['nome']); ?></strong></td>
                            <td><?php echo appEscape($sc['tipo']); ?></td>
                            <td class="center"><?php echo $sc['total']; ?></td>
                            <td class="center" style="color: #065f46; font-weight: bold;"><?php echo $sc['normal']; ?></td>
                            <td class="center" style="color: #92400e; font-weight: bold;"><?php echo $sc['abaixo']; ?></td>
                            <td class="center" style="color: #9f1239; font-weight: bold;"><?php echo $sc['zerado']; ?></td>
                            <td class="center"><strong><?php echo $pctCat; ?>%</strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ($prioridadesReposicao): ?>
            <div class="sec-title">2. Prioridades de Reposição (<?php echo count($prioridadesReposicao); ?> item(ns) crítico(s))</div>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 34%;">Item / Especificação</th>
                        <th style="width: 18%;">Categoria / Local</th>
                        <th class="num" style="width: 11%;">Saldo atual</th>
                        <th class="num" style="width: 11%;">Mínimo</th>
                        <th class="num" style="width: 11%;">Déficit</th>
                        <th style="width: 15%;">Sugestão de reposição</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $idxP = 0; foreach ($prioridadesReposicao as $pr): ?>
                        <tr class="<?php echo $idxP++ % 2 === 1 ? 'zebra' : ''; ?>">
                            <td>
                                <strong><?php echo appEscape((string) $pr['nomeItem']); ?></strong>
                                <?php if (!empty($pr['dosagemConcentracao'])): ?> (<?php echo appEscape((string) $pr['dosagemConcentracao']); ?>)<?php endif; ?>
                                <span class="sub"><?php echo appEscape((string) ($pr['marcaLaboratorio'] ?: $pr['tipoCategoria'])); ?></span>
                            </td>
                            <td>
                                <?php echo appEscape((string) $pr['nomeCategoria']); ?>
                                <span class="sub"><?php echo appEscape((string) $pr['nomeLocal']); ?></span>
                            </td>
                            <td class="num" style="color: <?php echo $pr['situacaoKey'] === 'zerado' ? '#9f1239' : '#92400e'; ?>; font-weight: bold;">
                                <?php echo appEscape($formatarQtd($pr['atualFloat']) . ' ' . $pr['unidadeMedida']); ?>
                            </td>
                            <td class="num"><?php echo appEscape($formatarQtd($pr['minFloat']) . ' ' . $pr['unidadeMedida']); ?></td>
                            <td class="num" style="font-weight: bold;">
                                <?php echo $pr['deficit'] > 0 ? appEscape($formatarQtd($pr['deficit']) . ' ' . $pr['unidadeMedida']) : 'Definir mín.'; ?>
                            </td>
                            <td>
                                <?php if ($pr['sugestaoEmb'] !== ''): ?>
                                    <strong><?php echo appEscape($pr['sugestaoEmb']); ?></strong>
                                <?php elseif ($pr['deficit'] > 0): ?>
                                    <?php echo appEscape($formatarQtd($pr['deficit']) . ' ' . $pr['unidadeMedida']); ?>
                                <?php else: ?>
                                    Repor saldo
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="sec-title"><?php echo $prioridadesReposicao ? '3' : '2'; ?>. Posição Detalhada de Estoque (<?php echo $kpiTotal; ?> item(ns))</div>
        <?php if (!$itensProcessados): ?>
            <p style="text-align: center; padding: 8mm; color: #64748b; border: 1px solid #cbd5e1;">Nenhum item encontrado para os filtros informados.</p>
        <?php else: ?>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: <?php echo $modoConferencia ? '27%' : '33%'; ?>;">Item / Especificação</th>
                        <th style="width: <?php echo $modoConferencia ? '16%' : '19%'; ?>;">Local / Categoria</th>
                        <th style="width: 11%;">Conversão</th>
                        <th class="num" style="width: 13%;">Saldo atual</th>
                        <th class="num" style="width: 11%;">Mínimo</th>
                        <th class="center" style="width: 11%;">Situação</th>
                        <?php if ($modoConferencia): ?>
                            <th class="center" style="width: 11%;">Contagem física</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $colSpanPdf = $modoConferencia ? 7 : 6; ?>
                    <?php foreach ($grupos as $nomeGrupo => $listaGrupo): ?>
                        <?php if ($agruparPor !== 'nenhum'): ?>
                            <tr class="group-row">
                                <td colspan="<?php echo $colSpanPdf; ?>"><?php echo appEscape($nomeGrupo); ?> — <?php echo count($listaGrupo); ?> item(ns)</td>
                            </tr>
                        <?php endif; ?>
                        <?php $idxI = 0; foreach ($listaGrupo as $it): ?>
                            <?php
                            $bCls = match ($it['situacaoKey']) {
                                'zerado' => 'b-danger',
                                'abaixo' => 'b-warn',
                                'normal' => 'b-ok',
                                default => 'b-off',
                            };
                            $fillCls = match ($it['situacaoKey']) {
                                'zerado' => 'fill-danger',
                                'abaixo' => 'fill-warn',
                                default => 'fill-ok',
                            };
                            $metaSub = array_filter([
                                !empty($it['dosagemConcentracao']) ? (string) $it['dosagemConcentracao'] : '',
                                !empty($it['formaFarmaceutica']) ? (string) $it['formaFarmaceutica'] : '',
                                !empty($it['tamanhoEspecificacao']) ? 'Tam.: ' . $it['tamanhoEspecificacao'] : '',
                                !empty($it['marcaLaboratorio']) ? (string) $it['marcaLaboratorio'] : '',
                                !empty($it['codigoBarras']) ? 'EAN: ' . $it['codigoBarras'] : '',
                            ], static fn (string $v): bool => $v !== '');
                            ?>
                            <tr class="<?php echo $idxI++ % 2 === 1 ? 'zebra' : ''; ?>">
                                <td>
                                    <strong><?php echo appEscape((string) $it['nomeItem']); ?></strong>
                                    <?php if ((int) $it['itemControlado'] === 1): ?><span class="badge b-ctrl">Controlado</span><?php endif; ?>
                                    <?php if ($metaSub): ?><span class="sub"><?php echo appEscape(implode(' · ', $metaSub)); ?></span><?php endif; ?>
                                </td>
                                <td>
                                    <?php echo appEscape((string) $it['nomeLocal']); ?>
                                    <span class="sub"><?php echo appEscape((string) $it['nomeCategoria']); ?></span>
                                </td>
                                <td><?php echo appEscape($it['conversaoTxt']); ?></td>
                                <td class="num">
                                    <strong><?php echo appEscape($formatarQtd($it['atualFloat']) . ' ' . $it['unidadeMedida']); ?></strong>
                                    <?php if ($it['resumoEmb'] !== ''): ?><span class="emb"><?php echo appEscape($it['resumoEmb']); ?></span><?php endif; ?>
                                </td>
                                <td class="num">
                                    <?php echo appEscape($formatarQtd($it['minFloat']) . ' ' . $it['unidadeMedida']); ?>
                                    <?php if ($it['minFloat'] > 0): ?>
                                        <div class="bar-wrap"><div class="bar-fill <?php echo $fillCls; ?>" style="width: <?php echo $it['coberturaPct']; ?>%;"></div></div>
                                    <?php endif; ?>
                                </td>
                                <td class="center"><span class="badge <?php echo $bCls; ?>"><?php echo appEscape($it['situacaoLabel']); ?></span></td>
                                <?php if ($modoConferencia): ?>
                                    <td><div class="blank-line"></div></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <table class="sign-table">
            <tr>
                <td><div class="sign-line">Responsável pelo estoque / emissão<br><?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></div></td>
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
    $nomeArquivo = 'posicao-atual-estoque-' . date('Ymd-Hi') . '.pdf';
    $dompdf->stream($nomeArquivo, ['Attachment' => true]);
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
            html, body {
                width: 100%;
                height: auto !important;
                min-height: 0;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                background: #ffffff !important;
                color: #111827 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            body > nav, body > div > aside, .no-print, .fixed { display: none !important; }
            body > div { display: block !important; min-height: 0 !important; overflow: visible !important; }
            main { display: block !important; width: 100% !important; min-width: 0 !important; height: auto !important; overflow: visible !important; padding: 0 !important; background: #ffffff !important; }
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
                <h1 class="text-2xl font-bold text-gray-800">Posição Atual de Estoque</h1>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="<?php echo appEscape($urlDownloadPdf); ?>"
                       class="inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100">
                        <i class="ph ph-file-pdf text-lg" aria-hidden="true"></i> Baixar PDF
                    </a>
                    <button type="button" onclick="window.print()"
                            class="inline-flex items-center gap-2 rounded-lg bg-elo-teal px-4 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-printer text-lg" aria-hidden="true"></i> Imprimir relatório
                    </button>
                </div>
            </header>

            <!-- Barra de Filtros Gerenciais -->
            <form method="get" class="no-print mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <input type="hidden" name="tabToken" value="<?php echo appEscape((string) (appCurrentTabToken() ?? '')); ?>">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="text-xs font-semibold text-gray-600">Pesquisa rápida
                        <input type="search" name="busca" value="<?php echo appEscape($filtroBusca); ?>"
                               placeholder="Item, princípio ativo, marca ou EAN..."
                               class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal text-gray-800 focus:border-elo-teal focus:outline-none">
                    </label>
                    <?php
                    $comboConfig = [
                        'id' => 'filtroCategoriaRelPos',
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
                    <label class="text-xs font-semibold text-gray-600">Perfil / Tipo do item
                        <select name="tipo" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <option value="">Todos os perfis</option>
                            <?php foreach ($tiposCategoria as $tp): ?>
                                <option value="<?php echo appEscape($tp); ?>" <?php echo $filtroTipo === $tp ? 'selected' : ''; ?>><?php echo appEscape($tp); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php
                    $comboConfig = [
                        'id' => 'filtroLocalRelPos',
                        'name' => 'local',
                        'label' => 'Local de armazenagem',
                        'labelClass' => 'block text-xs font-semibold text-gray-600',
                        'placeholder' => 'Todos os locais...',
                        'emptyOptionLabel' => 'Todos os locais',
                        'value' => $filtroLocal > 0 ? (string) $filtroLocal : '',
                        'options' => array_map(static fn (array $l): array => [
                            'value' => (int) $l['idLocalEstoque'],
                            'label' => $l['nomeLocal'] . ' · ' . $l['tipoLocal'],
                        ], $locais),
                    ];
                    include __DIR__ . '/../../../components/searchable-combobox.php';
                    ?>
                    <label class="text-xs font-semibold text-gray-600">Situação do saldo
                        <select name="situacao" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <?php foreach ($situacoesFiltro as $kSit => $rotSit): ?>
                                <option value="<?php echo appEscape($kSit); ?>" <?php echo $filtroSituacao === $kSit ? 'selected' : ''; ?>><?php echo appEscape($rotSit); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-gray-600">Agrupar detalhamento por
                        <select name="agrupar" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <?php foreach ($agrupamentosPermitidos as $kAgr => $rotAgr): ?>
                                <option value="<?php echo appEscape($kAgr); ?>" <?php echo $agruparPor === $kAgr ? 'selected' : ''; ?>><?php echo appEscape($rotAgr); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-gray-600">Orientação do PDF / Impressão
                        <select name="orientacao" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                            <option value="landscape" <?php echo $orientacaoPdf === 'landscape' ? 'selected' : ''; ?>>Paisagem (A4 Horizontal)</option>
                            <option value="portrait" <?php echo $orientacaoPdf === 'portrait' ? 'selected' : ''; ?>>Retrato (A4 Vertical)</option>
                        </select>
                    </label>
                    <div class="flex items-end gap-2">
                        <button type="submit" class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg bg-elo-teal px-4 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                            <i class="ph ph-funnel text-base" aria-hidden="true"></i> Filtrar
                        </button>
                        <a href="<?php echo appEscape(appTabUrl($pageUrl)); ?>" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-600 hover:bg-gray-50" title="Limpar filtros">
                            Limpar
                        </a>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-gray-100 pt-3 text-xs text-gray-700">
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium">
                        <input type="checkbox" name="conferencia" value="1" <?php echo $modoConferencia ? 'checked' : ''; ?> class="rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                        <span>Modo folha de conferência física (prancheta)</span>
                    </label>
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium">
                        <input type="checkbox" name="controlados" value="1" <?php echo $apenasControlados ? 'checked' : ''; ?> class="rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                        <span>Somente itens controlados</span>
                    </label>
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium">
                        <input type="checkbox" name="inativos" value="1" <?php echo $incluirInativos ? 'checked' : ''; ?> class="rounded border-gray-300 text-gray-600 focus:ring-gray-500">
                        <span>Incluir itens inativos</span>
                    </label>
                </div>
            </form>

            <!-- Folha do Relatório Gerencial -->
            <article class="print-sheet mx-auto max-w-7xl rounded-2xl border border-gray-200 bg-white p-5 shadow-sm md:p-8">
                <!-- Cabeçalho Oficial -->
                <header class="avoid-break border-b-2 border-elo-teal pb-4">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.16em] text-elo-teal">Sistema Elo · Módulo Estoque · Relatório Gerencial</p>
                            <h2 class="mt-1 text-2xl font-bold uppercase tracking-wide text-gray-900">Posição Atual de Estoque</h2>
                            <p class="mt-1 text-sm text-gray-600">
                                <strong><?php echo appEscape($nomeInstituicao); ?></strong>
                                <?php if ($cnpjInstituicao !== ''): ?> · CNPJ <?php echo appEscape($cnpjInstituicao); ?><?php endif; ?>
                                <?php if ($localInstituicao !== ''): ?> · <?php echo appEscape($localInstituicao); ?><?php endif; ?>
                            </p>
                            <p class="mt-1 text-xs text-gray-500">Filtros aplicados: <?php echo appEscape($resumoFiltros); ?></p>
                        </div>
                        <div class="rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-2.5 text-right text-xs text-gray-600">
                            <p><strong>Emitido em:</strong> <?php echo appEscape($emitidoEm); ?></p>
                            <p><strong>Responsável:</strong> <?php echo appEscape((string) $usuarioAtual['nomeCompleto']); ?></p>
                            <p><strong>Agrupamento:</strong> <?php echo appEscape($agrupamentosPermitidos[$agruparPor]); ?></p>
                        </div>
                    </div>
                </header>

                <!-- 6 Indicadores Executivos -->
                <div class="avoid-break my-6 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Itens no recorte</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900"><?php echo $kpiTotal; ?></p>
                        <p class="mt-0.5 text-[11px] text-slate-500"><?php echo $ativosTotal; ?> ativo(s)<?php echo $kpiInativos > 0 ? ' · ' . $kpiInativos . ' inativo(s)' : ''; ?></p>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">Saúde do estoque</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-900"><?php echo $taxaSaude; ?>%</p>
                        <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-emerald-200">
                            <div class="h-full rounded-full bg-emerald-600" style="width: <?php echo $taxaSaude; ?>%;"></div>
                        </div>
                    </div>
                    <div class="rounded-xl border <?php echo $kpiAbaixo > 0 ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-white'; ?> p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide <?php echo $kpiAbaixo > 0 ? 'text-amber-700' : 'text-slate-500'; ?>">Abaixo do mínimo</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums <?php echo $kpiAbaixo > 0 ? 'text-amber-900' : 'text-slate-800'; ?>"><?php echo $kpiAbaixo; ?></p>
                        <p class="mt-0.5 text-[11px] text-slate-500">Em ponto de pedido</p>
                    </div>
                    <div class="rounded-xl border <?php echo $kpiZerado > 0 ? 'border-rose-300 bg-rose-50' : 'border-slate-200 bg-white'; ?> p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide <?php echo $kpiZerado > 0 ? 'text-rose-700' : 'text-slate-500'; ?>">Estoque zerado</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums <?php echo $kpiZerado > 0 ? 'text-rose-900' : 'text-slate-800'; ?>"><?php echo $kpiZerado; ?></p>
                        <p class="mt-0.5 text-[11px] text-slate-500">Ruptura imediata</p>
                    </div>
                    <div class="rounded-xl border border-teal-200 bg-teal-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-teal-700">Medicamentos</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-teal-900"><?php echo $kpiMedicamentos; ?></p>
                        <p class="mt-0.5 text-[11px] text-teal-800/80"><?php echo $kpiControlados; ?> controlado(s)</p>
                    </div>
                    <div class="rounded-xl border border-indigo-200 bg-indigo-50 p-3.5">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-indigo-700">Reposição urgente</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-indigo-900"><?php echo $totalCriticos; ?></p>
                        <p class="mt-0.5 text-[11px] text-indigo-800/80"><?php echo $kpiValidade; ?> c/ validade</p>
                    </div>
                </div>

                <!-- 1. Síntese por Categoria -->
                <?php if ($sinteseCategorias): ?>
                    <section class="mb-7">
                        <h3 class="mb-2.5 flex items-center gap-2 border-l-4 border-elo-teal pl-2.5 text-sm font-bold uppercase tracking-wide text-gray-800">
                            <span>1. Síntese por Categoria</span>
                        </h3>
                        <div class="overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full min-w-[680px] border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-800 text-xs uppercase tracking-wide text-white">
                                        <th class="px-3 py-2 text-left">Categoria</th>
                                        <th class="px-3 py-2 text-left">Perfil</th>
                                        <th class="px-3 py-2 text-center">Total</th>
                                        <th class="px-3 py-2 text-center">Normal</th>
                                        <th class="px-3 py-2 text-center">Abaixo mín.</th>
                                        <th class="px-3 py-2 text-center">Zerado</th>
                                        <th class="px-3 py-2 text-left">Cobertura</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sinteseCategorias as $sc): ?>
                                        <?php
                                        $ativosCat = max(0, $sc['total'] - $sc['inativo']);
                                        $pctCat = $ativosCat > 0 ? (int) round(($sc['normal'] / $ativosCat) * 100) : 100;
                                        $corBarraCat = $pctCat >= 80 ? 'bg-emerald-500' : ($pctCat >= 50 ? 'bg-amber-500' : 'bg-rose-500');
                                        ?>
                                        <tr class="border-t border-gray-200 even:bg-gray-50/70">
                                            <td class="px-3 py-2 font-semibold text-gray-800"><?php echo appEscape($sc['nome']); ?></td>
                                            <td class="px-3 py-2 text-xs text-gray-600"><?php echo appEscape($sc['tipo']); ?></td>
                                            <td class="px-3 py-2 text-center font-medium tabular-nums"><?php echo $sc['total']; ?></td>
                                            <td class="px-3 py-2 text-center font-semibold tabular-nums text-emerald-700"><?php echo $sc['normal']; ?></td>
                                            <td class="px-3 py-2 text-center font-semibold tabular-nums <?php echo $sc['abaixo'] > 0 ? 'text-amber-700' : 'text-gray-400'; ?>"><?php echo $sc['abaixo']; ?></td>
                                            <td class="px-3 py-2 text-center font-semibold tabular-nums <?php echo $sc['zerado'] > 0 ? 'text-rose-700' : 'text-gray-400'; ?>"><?php echo $sc['zerado']; ?></td>
                                            <td class="w-40 px-3 py-2">
                                                <div class="flex items-center gap-2">
                                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-200">
                                                        <div class="h-full rounded-full <?php echo $corBarraCat; ?>" style="width: <?php echo $pctCat; ?>%;"></div>
                                                    </div>
                                                    <span class="w-9 text-right text-xs font-bold tabular-nums text-gray-700"><?php echo $pctCat; ?>%</span>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- 2. Prioridades de Reposição -->
                <?php if ($prioridadesReposicao): ?>
                    <section class="mb-7">
                        <h3 class="mb-2.5 flex items-center gap-2 border-l-4 border-rose-500 pl-2.5 text-sm font-bold uppercase tracking-wide text-rose-900">
                            <span>2. Prioridades de Reposição (<?php echo count($prioridadesReposicao); ?> item(ns) crítico(s))</span>
                        </h3>
                        <div class="overflow-x-auto rounded-lg border border-rose-200">
                            <table class="w-full min-w-[780px] border-collapse text-sm">
                                <thead>
                                    <tr class="bg-rose-900 text-xs uppercase tracking-wide text-white">
                                        <th class="px-3 py-2 text-left">Item / Especificação</th>
                                        <th class="px-3 py-2 text-left">Categoria / Local</th>
                                        <th class="px-3 py-2 text-right">Saldo atual</th>
                                        <th class="px-3 py-2 text-right">Mínimo</th>
                                        <th class="px-3 py-2 text-right">Déficit</th>
                                        <th class="px-3 py-2 text-left">Sugestão de reposição</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($prioridadesReposicao as $pr): ?>
                                        <tr class="border-t border-rose-100 even:bg-rose-50/30">
                                            <td class="px-3 py-2">
                                                <span class="font-semibold text-gray-900" data-preserve-case><?php echo appEscape((string) $pr['nomeItem']); ?></span>
                                                <?php if (!empty($pr['dosagemConcentracao'])): ?>
                                                    <span class="ml-1 rounded bg-teal-100 px-1.5 py-0.5 text-[11px] font-semibold text-teal-800"><?php echo appEscape((string) $pr['dosagemConcentracao']); ?></span>
                                                <?php endif; ?>
                                                <span class="block text-xs text-gray-500"><?php echo appEscape((string) ($pr['marcaLaboratorio'] ?: $pr['tipoCategoria'])); ?></span>
                                            </td>
                                            <td class="px-3 py-2 text-xs">
                                                <p class="font-medium text-gray-800"><?php echo appEscape((string) $pr['nomeCategoria']); ?></p>
                                                <p class="text-gray-500"><?php echo appEscape((string) $pr['nomeLocal']); ?></p>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2 text-right font-bold tabular-nums <?php echo $pr['situacaoKey'] === 'zerado' ? 'text-rose-700' : 'text-amber-700'; ?>">
                                                <?php echo appEscape($formatarQtd($pr['atualFloat']) . ' ' . $pr['unidadeMedida']); ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-gray-600">
                                                <?php echo appEscape($formatarQtd($pr['minFloat']) . ' ' . $pr['unidadeMedida']); ?>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2 text-right font-bold tabular-nums text-gray-900">
                                                <?php echo $pr['deficit'] > 0 ? appEscape($formatarQtd($pr['deficit']) . ' ' . $pr['unidadeMedida']) : '—'; ?>
                                            </td>
                                            <td class="px-3 py-2 text-xs font-semibold text-indigo-800">
                                                <?php if ($pr['sugestaoEmb'] !== ''): ?>
                                                    <?php echo appEscape($pr['sugestaoEmb']); ?>
                                                <?php elseif ($pr['deficit'] > 0): ?>
                                                    <?php echo appEscape($formatarQtd($pr['deficit']) . ' ' . $pr['unidadeMedida']); ?>
                                                <?php else: ?>
                                                    <span class="font-normal text-gray-500">Definir estoque mínimo</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- 3. Posição Detalhada -->
                <section>
                    <h3 class="mb-2.5 flex items-center gap-2 border-l-4 border-elo-teal pl-2.5 text-sm font-bold uppercase tracking-wide text-gray-800">
                        <span><?php echo $prioridadesReposicao ? '3' : '2'; ?>. Posição Detalhada de Estoque (<?php echo $kpiTotal; ?> item(ns))</span>
                    </h3>

                    <?php if (!$itensProcessados): ?>
                        <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-6 py-10 text-center text-sm text-gray-500">
                            Nenhum item encontrado para os filtros selecionados.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full min-w-[920px] border-collapse text-sm">
                                <thead>
                                    <tr class="bg-slate-800 text-xs uppercase tracking-wide text-white">
                                        <th class="px-3 py-2.5 text-left">Item / Especificação</th>
                                        <th class="px-3 py-2.5 text-left">Local / Categoria</th>
                                        <th class="px-3 py-2.5 text-left">Conversão</th>
                                        <th class="px-3 py-2.5 text-right">Saldo atual</th>
                                        <th class="px-3 py-2.5 text-right">Mínimo &amp; Nível</th>
                                        <th class="px-3 py-2.5 text-center">Situação</th>
                                        <?php if ($modoConferencia): ?>
                                            <th class="w-32 px-3 py-2.5 text-center">Contagem física</th>
                                            <th class="w-36 px-3 py-2.5 text-left">Obs. / Divergência</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $colSpanHtml = $modoConferencia ? 8 : 6; ?>
                                    <?php foreach ($grupos as $nomeGrupo => $listaGrupo): ?>
                                        <?php if ($agruparPor !== 'nenhum'): ?>
                                            <tr class="border-t border-teal-200 bg-teal-50/90">
                                                <td colspan="<?php echo $colSpanHtml; ?>" class="px-3 py-2 text-xs font-bold uppercase tracking-wide text-teal-900">
                                                    <?php echo appEscape($nomeGrupo); ?>
                                                    <span class="ml-1.5 font-normal text-teal-700">(<?php echo count($listaGrupo); ?> item(ns))</span>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                        <?php foreach ($listaGrupo as $it): ?>
                                            <?php
                                            $badgeSit = match ($it['situacaoKey']) {
                                                'zerado' => 'bg-rose-100 text-rose-800',
                                                'abaixo' => 'bg-amber-100 text-amber-800',
                                                'normal' => 'bg-emerald-100 text-emerald-800',
                                                default => 'bg-gray-200 text-gray-700',
                                            };
                                            $corBarra = match ($it['situacaoKey']) {
                                                'zerado' => 'bg-rose-500',
                                                'abaixo' => 'bg-amber-500',
                                                default => 'bg-emerald-500',
                                            };
                                            $subDetalhes = array_filter([
                                                !empty($it['formaFarmaceutica']) ? (string) $it['formaFarmaceutica'] : '',
                                                !empty($it['marcaLaboratorio']) ? (string) $it['marcaLaboratorio'] : '',
                                                !empty($it['descricaoPrincipioAtivo']) ? mb_strimwidth((string) $it['descricaoPrincipioAtivo'], 0, 65, '...') : '',
                                                !empty($it['codigoBarras']) ? 'EAN: ' . $it['codigoBarras'] : '',
                                            ], static fn (string $v): bool => $v !== '');
                                            ?>
                                            <tr class="border-t border-gray-200 even:bg-gray-50/60 <?php echo !$it['ativoBool'] ? 'opacity-65' : ''; ?>">
                                                <td class="px-3 py-2.5">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <span class="font-semibold text-gray-900" data-preserve-case><?php echo appEscape((string) $it['nomeItem']); ?></span>
                                                        <?php if (!empty($it['dosagemConcentracao'])): ?>
                                                            <span class="rounded bg-teal-100 px-1.5 py-0.5 text-[10px] font-semibold text-teal-800"><?php echo appEscape((string) $it['dosagemConcentracao']); ?></span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($it['tamanhoEspecificacao'])): ?>
                                                            <span class="rounded bg-purple-100 px-1.5 py-0.5 text-[10px] font-semibold text-purple-800"><?php echo appEscape((string) $it['tamanhoEspecificacao']); ?></span>
                                                        <?php endif; ?>
                                                        <?php if ((int) $it['itemControlado'] === 1): ?>
                                                            <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">Controlado</span>
                                                        <?php endif; ?>
                                                        <?php if ((int) $it['controlaValidade'] === 1): ?>
                                                            <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-800">Validade</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if ($subDetalhes): ?>
                                                        <p class="mt-0.5 text-xs text-gray-500" data-preserve-case><?php echo appEscape(implode(' · ', $subDetalhes)); ?></p>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="px-3 py-2.5 text-xs">
                                                    <p class="font-medium text-gray-800"><?php echo appEscape((string) $it['nomeLocal']); ?></p>
                                                    <p class="text-gray-500"><?php echo appEscape((string) $it['nomeCategoria']); ?></p>
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-2.5 text-xs text-gray-600">
                                                    <?php echo appEscape($it['conversaoTxt']); ?>
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">
                                                    <span class="block font-bold <?php echo $it['situacaoKey'] === 'zerado' ? 'text-rose-700' : ($it['situacaoKey'] === 'abaixo' ? 'text-amber-700' : 'text-gray-900'); ?>">
                                                        <?php echo appEscape($formatarQtd($it['atualFloat']) . ' ' . $it['unidadeMedida']); ?>
                                                    </span>
                                                    <?php if ($it['resumoEmb'] !== ''): ?>
                                                        <span class="block text-[11px] font-medium text-indigo-700"><?php echo appEscape($it['resumoEmb']); ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">
                                                    <span class="text-xs text-gray-600"><?php echo appEscape($formatarQtd($it['minFloat']) . ' ' . $it['unidadeMedida']); ?></span>
                                                    <?php if ($it['minFloat'] > 0): ?>
                                                        <div class="mt-1 flex items-center justify-end gap-1.5">
                                                            <div class="h-1.5 w-16 overflow-hidden rounded-full bg-gray-200">
                                                                <div class="h-full rounded-full <?php echo $corBarra; ?>" style="width: <?php echo $it['coberturaPct']; ?>%;"></div>
                                                            </div>
                                                            <span class="text-[10px] font-semibold text-gray-500"><?php echo $it['coberturaPct']; ?>%</span>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-2.5 text-center">
                                                    <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold <?php echo $badgeSit; ?>">
                                                        <?php echo appEscape($it['situacaoLabel']); ?>
                                                    </span>
                                                </td>
                                                <?php if ($modoConferencia): ?>
                                                    <td class="px-3 py-2.5"><div class="h-5 border-b border-dashed border-gray-400"></div></td>
                                                    <td class="px-3 py-2.5"><div class="h-5 border-b border-dashed border-gray-400"></div></td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Rodapé de Assinaturas -->
                <footer class="avoid-break mt-12 grid grid-cols-2 gap-10 text-center text-xs text-gray-600">
                    <div class="border-t border-gray-500 pt-2">
                        <p class="font-semibold text-gray-800">Responsável pelo estoque / emissão</p>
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
