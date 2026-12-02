<?php
require_once __DIR__ . '/../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.dashboard-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();

$mesesCurto = [
    1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
    5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
    9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
];
$formatarQtd = static function (float $num): string {
    if (abs($num - round($num)) < 0.0005) {
        return number_format($num, 0, ',', '.');
    }
    return rtrim(rtrim(number_format($num, 3, ',', '.'), '0'), ',');
};

$podeEntradas = appCanAccess('estoque.movimentacoes/entradas-estoque', $usuarioAtual);
$podeSaidas = appCanAccess('estoque.movimentacoes/saidas-estoque', $usuarioAtual);
$podeReposicao = appCanAccess('estoque.movimentacoes/lista-reposicao', $usuarioAtual);
$podeInventario = appCanAccess('estoque.movimentacoes/inventario-estoque', $usuarioAtual);
$podeItens = appCanAccess('estoque.cadastros/itens-estoque', $usuarioAtual);
$podeRelPosicao = appCanAccess('estoque.relatorios/itens-estoque', $usuarioAtual);
$podeRelKardex = appCanAccess('estoque.relatorios/movimentacoes-estoque', $usuarioAtual);
$podeRelValidades = appCanAccess('estoque.relatorios/validades-lotes', $usuarioAtual);

// 1. Panorama dos Itens Ativos + Cobertura por Categoria
$itensAtivos = $pdo->query(
    'SELECT i.idItemEstoque, i.nomeItem, i.dosagemConcentracao, i.unidadeMedida,
            i.unidadeEmbalagem, i.fatorConversao, i.quantidadeAtual, i.quantidadeMinima,
            i.itemControlado, c.idCategoriaEstoque, c.nomeCategoria, c.tipoCategoria,
            COALESCE(l.nomeLocal, \'Sem local\') AS nomeLocal
     FROM tbItemEstoque i
     INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
     LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = i.idLocalPadrao
     WHERE i.ativo = 1
     ORDER BY (i.quantidadeAtual <= 0) DESC,
              (i.quantidadeMinima > 0 AND i.quantidadeAtual <= i.quantidadeMinima) DESC,
              i.nomeItem ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$totalItensAtivos = count($itensAtivos);
$totalZerados = 0;
$totalAbaixo = 0;
$totalNormais = 0;
$totalMedicamentos = 0;
$itensCriticosLista = [];
$coberturaCategorias = [];

foreach ($itensAtivos as $it) {
    $atual = (float) $it['quantidadeAtual'];
    $min = (float) $it['quantidadeMinima'];
    $zerado = $atual <= 0.0001;
    $abaixo = !$zerado && $min > 0 && $atual <= $min;

    if ($zerado) {
        $totalZerados++;
    } elseif ($abaixo) {
        $totalAbaixo++;
    } else {
        $totalNormais++;
    }
    if ($it['tipoCategoria'] === 'Medicamento') {
        $totalMedicamentos++;
    }

    $cid = (int) $it['idCategoriaEstoque'];
    if (!isset($coberturaCategorias[$cid])) {
        $coberturaCategorias[$cid] = [
            'nome' => (string) $it['nomeCategoria'],
            'tipo' => (string) $it['tipoCategoria'],
            'total' => 0,
            'normais' => 0,
            'criticos' => 0,
        ];
    }
    $coberturaCategorias[$cid]['total']++;
    if ($zerado || $abaixo) {
        $coberturaCategorias[$cid]['criticos']++;
        if (count($itensCriticosLista) < 6) {
            $deficit = $min > 0 ? max(0.0, round($min - $atual, 3)) : 0.0;
            $emb = trim((string) ($it['unidadeEmbalagem'] ?? ''));
            $fator = (float) ($it['fatorConversao'] ?? 1);
            $sugTxt = '';
            if ($deficit > 0.0001 && $emb !== '' && $fator > 1.0001) {
                $sugTxt = (int) ceil($deficit / $fator) . ' ' . $emb;
            } elseif ($deficit > 0.0001) {
                $sugTxt = $formatarQtd($deficit) . ' ' . $it['unidadeMedida'];
            }
            $coberturaPct = $min > 0 ? min(100, (int) round(($atual / $min) * 100)) : 0;
            $itensCriticosLista[] = $it + [
                'zerado' => $zerado,
                'atualFloat' => $atual,
                'minFloat' => $min,
                'coberturaPct' => $coberturaPct,
                'sugTxt' => $sugTxt,
            ];
        }
    } else {
        $coberturaCategorias[$cid]['normais']++;
    }
}

$taxaSaude = $totalItensAtivos > 0 ? (int) round(($totalNormais / $totalItensAtivos) * 100) : 100;
$totalCriticos = $totalZerados + $totalAbaixo;
usort($coberturaCategorias, static fn (array $a, array $b): int => [$b['criticos'], $b['total']] <=> [$a['criticos'], $a['total']]);

// 2. Alertas de Validade e Lotes (FEFO)
$hoje = new DateTimeImmutable('today');
$lotesAtivos = $pdo->query(
    'SELECT lt.idLoteEstoque, lt.numeroLote, lt.dataValidade, lt.quantidadeAtual,
            i.nomeItem, i.dosagemConcentracao, i.unidadeMedida,
            COALESCE(loc.nomeLocal, \'Sem local\') AS nomeLocal
     FROM tbLoteEstoque lt
     INNER JOIN tbItemEstoque i ON i.idItemEstoque = lt.idItemEstoque
     LEFT JOIN tbLocalEstoque loc ON loc.idLocalEstoque = COALESCE(lt.idLocalEstoque, i.idLocalPadrao)
     WHERE lt.quantidadeAtual > 0 AND lt.dataValidade IS NOT NULL
     ORDER BY lt.dataValidade ASC, lt.idLoteEstoque ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$lotesVencidos = 0;
$lotesAte30 = 0;
$lotesAte60 = 0;
$alertasValidadeLista = [];
foreach ($lotesAtivos as $lt) {
    $dtVal = new DateTimeImmutable((string) $lt['dataValidade']);
    $dias = (int) $hoje->diff($dtVal)->format('%r%a');
    if ($dias < 0) {
        $lotesVencidos++;
    } elseif ($dias <= 30) {
        $lotesAte30++;
    } elseif ($dias <= 60) {
        $lotesAte60++;
    }
    if ($dias <= 60 && count($alertasValidadeLista) < 6) {
        $alertasValidadeLista[] = $lt + ['dias' => $dias];
    }
}

// 3. Movimentações no Mês e Histórico dos Últimos 6 Meses
$inicioMesAtual = new DateTimeImmutable('first day of this month');
$inicio6Meses = $inicioMesAtual->modify('-5 months');
$proximoMes = $inicioMesAtual->modify('+1 month');

$stHist = $pdo->prepare(
    'SELECT DATE_FORMAT(dataMovimentacao, \'%Y-%m\') AS comp,
            tipoMovimentacao,
            COUNT(*) AS total
     FROM tbMovimentacaoEstoque
     WHERE statusMovimentacao = \'Concluída\'
       AND dataMovimentacao >= :ini AND dataMovimentacao < :fim
     GROUP BY DATE_FORMAT(dataMovimentacao, \'%Y-%m\'), tipoMovimentacao'
);
$stHist->execute([
    'ini' => $inicio6Meses->format('Y-m-d 00:00:00'),
    'fim' => $proximoMes->format('Y-m-d 00:00:00'),
]);
$mapaHist = [];
foreach ($stHist->fetchAll(PDO::FETCH_ASSOC) as $hr) {
    $mapaHist[$hr['comp']][$hr['tipoMovimentacao']] = (int) $hr['total'];
}

$compAtual = $inicioMesAtual->format('Y-m');
$entradasMes = $mapaHist[$compAtual]['Entrada'] ?? 0;
$saidasMes = $mapaHist[$compAtual]['Saída'] ?? 0;
$ajustesMes = $mapaHist[$compAtual]['Ajuste'] ?? 0;

$serie6Meses = [];
$maxSerie = 1;
for ($m = $inicio6Meses; $m < $proximoMes; $m = $m->modify('+1 month')) {
    $k = $m->format('Y-m');
    $e = $mapaHist[$k]['Entrada'] ?? 0;
    $s = $mapaHist[$k]['Saída'] ?? 0;
    $maxSerie = max($maxSerie, $e, $s);
    $serie6Meses[] = [
        'label' => $mesesCurto[(int) $m->format('n')] . '/' . $m->format('y'),
        'entradas' => $e,
        'saidas' => $s,
    ];
}

// 4. Últimas Movimentações
$ultimasMovs = $pdo->query(
    'SELECT m.idMovimentacaoEstoque, m.tipoMovimentacao, m.subtipoMovimentacao,
            m.dataMovimentacao, m.origemDestino,
            d.nomeRazaoSocial AS nomeDoador,
            f.nomeRazaoSocial AS nomeFornecedor,
            ac.nomeCompleto AS nomeAcolhido,
            uc.nomeCompleto AS criadoPorNome,
            (SELECT COUNT(*) FROM tbMovimentacaoEstoqueItem mi WHERE mi.idMovimentacaoEstoque = m.idMovimentacaoEstoque) AS totalItens
     FROM tbMovimentacaoEstoque m
     LEFT JOIN tbDoadorContribuinte d ON d.idDoadorContribuinte = m.idDoadorContribuinte
     LEFT JOIN tbFornecedorPrestador f ON f.idFornecedorPrestador = m.idFornecedorPrestador
     LEFT JOIN tbAcolhido ac ON ac.idAcolhido = m.idAcolhido
     INNER JOIN tbUsuario uc ON uc.idUsuario = m.idUsuarioCriacao
     WHERE m.statusMovimentacao = \'Concluída\'
     ORDER BY m.dataMovimentacao DESC, m.idMovimentacaoEstoque DESC
     LIMIT 7'
)->fetchAll(PDO::FETCH_ASSOC);

// 5. Listas de Reposição em Aberto + Último Balanço
$listasAbertas = $pdo->query(
    'SELECT lr.idListaReposicao, lr.tituloLista, lr.modalidade, lr.statusLista, lr.dataSolicitacao,
            (SELECT COUNT(*) FROM tbListaReposicaoItem lri WHERE lri.idListaReposicao = lr.idListaReposicao) AS totalItens,
            (SELECT COUNT(*) FROM tbListaReposicaoItem lri WHERE lri.idListaReposicao = lr.idListaReposicao AND lri.prioridade = \'Urgente\') AS totalUrgentes
     FROM tbListaReposicao lr
     WHERE lr.statusLista IN (\'Aberta\', \'Em andamento\')
     ORDER BY lr.dataSolicitacao DESC, lr.idListaReposicao DESC
     LIMIT 4'
)->fetchAll(PDO::FETCH_ASSOC);
$totalListasAbertas = (int) $pdo->query(
    "SELECT COUNT(*) FROM tbListaReposicao WHERE statusLista IN ('Aberta', 'Em andamento')"
)->fetchColumn();

$ultimoBalanco = $pdo->query(
    'SELECT idInventarioEstoque, tituloInventario, dataInventario, totalItensContados, totalDivergencias
     FROM tbInventarioEstoque
     ORDER BY dataInventario DESC, idInventarioEstoque DESC
     LIMIT 1'
)->fetch(PDO::FETCH_ASSOC) ?: null;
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
    <?php include __DIR__ . '/../../components/estoque/navbar-estoque.php'; ?>
    <div class="flex min-h-0 flex-1 overflow-hidden">
        <?php include __DIR__ . '/../../components/estoque/sidebar-estoque.php'; ?>
        <main class="min-w-0 flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">
            <!-- Cabeçalho + Ações Rápidas -->
            <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-bold text-gray-800">Dashboard de Estoque</h1>
                <div class="flex flex-wrap items-center gap-2">
                    <?php if ($podeEntradas): ?>
                        <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/movimentacoes/entradas-estoque.php?aba=manutencao#manutencao')); ?>"
                           class="inline-flex items-center gap-1.5 rounded-lg bg-elo-teal px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-elo-green">
                            <i class="ph ph-arrow-down-left text-base"></i> Nova Entrada
                        </a>
                    <?php endif; ?>
                    <?php if ($podeSaidas): ?>
                        <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/movimentacoes/saidas-estoque.php?aba=manutencao#manutencao')); ?>"
                           class="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-900 hover:bg-amber-100">
                            <i class="ph ph-arrow-up-right text-base"></i> Nova Saída
                        </a>
                    <?php endif; ?>
                    <?php if ($podeReposicao): ?>
                        <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/movimentacoes/lista-reposicao.php?aba=manutencao#manutencao')); ?>"
                           class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-indigo-50 px-3.5 py-2 text-xs font-semibold text-indigo-800 hover:bg-indigo-100">
                            <i class="ph ph-shopping-cart text-base"></i> Lista de Reposição
                        </a>
                    <?php endif; ?>
                    <?php if ($podeRelPosicao): ?>
                        <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/relatorios/itens-estoque.php')); ?>"
                           class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                            <i class="ph ph-file-pdf text-base text-rose-600"></i> Posição PDF
                        </a>
                    <?php endif; ?>
                </div>
            </header>

            <!-- 5 KPIs Executivos -->
            <section class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
                <article class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 shadow-sm">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-wide text-emerald-800">Saúde do estoque</p>
                        <i class="ph ph-heartbeat text-lg text-emerald-700" aria-hidden="true"></i>
                    </div>
                    <p class="mt-1.5 text-2xl font-bold tabular-nums text-emerald-950"><?php echo $taxaSaude; ?>%</p>
                    <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-emerald-200">
                        <div class="h-full rounded-full <?php echo $taxaSaude >= 80 ? 'bg-emerald-600' : ($taxaSaude >= 50 ? 'bg-amber-500' : 'bg-rose-600'); ?>" style="width: <?php echo $taxaSaude; ?>%;"></div>
                    </div>
                    <p class="mt-1.5 text-[11px] text-emerald-800/80"><?php echo $totalNormais; ?> de <?php echo $totalItensAtivos; ?> ativos normais</p>
                </article>

                <article class="rounded-2xl border <?php echo $totalCriticos > 0 ? 'border-rose-300 bg-rose-50/70' : 'border-slate-200 bg-white'; ?> p-4 shadow-sm">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-wide <?php echo $totalCriticos > 0 ? 'text-rose-800' : 'text-slate-500'; ?>">Ruptura / Repor</p>
                        <i class="ph ph-warning-circle text-lg <?php echo $totalCriticos > 0 ? 'text-rose-600' : 'text-slate-400'; ?>" aria-hidden="true"></i>
                    </div>
                    <p class="mt-1.5 text-2xl font-bold tabular-nums <?php echo $totalCriticos > 0 ? 'text-rose-950' : 'text-slate-800'; ?>"><?php echo $totalCriticos; ?></p>
                    <p class="mt-1 text-[11px] <?php echo $totalCriticos > 0 ? 'text-rose-800' : 'text-slate-500'; ?>">
                        <strong><?php echo $totalZerados; ?></strong> zerado(s) · <strong><?php echo $totalAbaixo; ?></strong> abaixo mín.
                    </p>
                </article>

                <article class="rounded-2xl border <?php echo ($lotesVencidos + $lotesAte30) > 0 ? 'border-amber-300 bg-amber-50/70' : 'border-slate-200 bg-white'; ?> p-4 shadow-sm">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-wide <?php echo ($lotesVencidos + $lotesAte30) > 0 ? 'text-amber-800' : 'text-slate-500'; ?>">Validades (FEFO)</p>
                        <i class="ph ph-clock-countdown text-lg <?php echo ($lotesVencidos + $lotesAte30) > 0 ? 'text-amber-600' : 'text-slate-400'; ?>" aria-hidden="true"></i>
                    </div>
                    <p class="mt-1.5 text-2xl font-bold tabular-nums <?php echo ($lotesVencidos + $lotesAte30) > 0 ? 'text-amber-950' : 'text-slate-800'; ?>"><?php echo $lotesVencidos + $lotesAte30; ?></p>
                    <p class="mt-1 text-[11px] <?php echo ($lotesVencidos + $lotesAte30) > 0 ? 'text-amber-800' : 'text-slate-500'; ?>">
                        <strong><?php echo $lotesVencidos; ?></strong> vencido(s) · <strong><?php echo $lotesAte30; ?></strong> em 30d
                    </p>
                </article>

                <article class="rounded-2xl border border-teal-200 bg-teal-50/60 p-4 shadow-sm">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-wide text-teal-800">Movimentações (mês)</p>
                        <i class="ph ph-arrows-left-right text-lg text-teal-700" aria-hidden="true"></i>
                    </div>
                    <p class="mt-1.5 text-2xl font-bold tabular-nums text-teal-950"><?php echo $entradasMes + $saidasMes + $ajustesMes; ?></p>
                    <p class="mt-1 text-[11px] text-teal-800/80">
                        <strong><?php echo $entradasMes; ?></strong> ent. · <strong><?php echo $saidasMes; ?></strong> saídas
                    </p>
                </article>

                <article class="col-span-2 rounded-2xl border border-indigo-200 bg-indigo-50/60 p-4 shadow-sm lg:col-span-1">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-wide text-indigo-800">Listas em aberto</p>
                        <i class="ph ph-clipboard-text text-lg text-indigo-700" aria-hidden="true"></i>
                    </div>
                    <p class="mt-1.5 text-2xl font-bold tabular-nums text-indigo-950"><?php echo $totalListasAbertas; ?></p>
                    <p class="mt-1 text-[11px] text-indigo-800/80"><?php echo $totalMedicamentos; ?> medicamento(s) no catálogo</p>
                </article>
            </section>

            <!-- Grade Principal -->
            <div class="grid gap-6 xl:grid-cols-3">
                <!-- Coluna Esquerda (2/3) -->
                <div class="space-y-6 xl:col-span-2">
                    <!-- Gráfico 6 Meses: Entradas × Saídas -->
                    <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 text-base font-bold text-slate-900">
                                <i class="ph ph-chart-bar text-lg text-elo-teal" aria-hidden="true"></i>
                                Fluxo de Movimentações (Últimos 6 meses)
                            </h2>
                            <div class="flex items-center gap-3 text-xs text-slate-600">
                                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-elo-teal"></span> Entradas</span>
                                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-amber-400"></span> Saídas</span>
                            </div>
                        </div>
                        <div class="grid grid-cols-6 gap-2 sm:gap-4">
                            <?php foreach ($serie6Meses as $mesItem): ?>
                                <?php
                                $hEnt = $mesItem['entradas'] > 0 ? max(8, (int) round(($mesItem['entradas'] / $maxSerie) * 100)) : 2;
                                $hSai = $mesItem['saidas'] > 0 ? max(8, (int) round(($mesItem['saidas'] / $maxSerie) * 100)) : 2;
                                ?>
                                <div class="flex flex-col items-center">
                                    <div class="flex h-36 w-full items-end justify-center gap-1.5 rounded-lg bg-slate-50 px-1.5 pt-3 pb-1">
                                        <div class="flex w-5 flex-col items-center justify-end h-full">
                                            <span class="mb-1 text-[10px] font-bold text-teal-800"><?php echo $mesItem['entradas'] ?: ''; ?></span>
                                            <div class="w-full rounded-t bg-elo-teal transition-all" style="height: <?php echo $hEnt; ?>%;" title="Entradas: <?php echo $mesItem['entradas']; ?>"></div>
                                        </div>
                                        <div class="flex w-5 flex-col items-center justify-end h-full">
                                            <span class="mb-1 text-[10px] font-bold text-amber-800"><?php echo $mesItem['saidas'] ?: ''; ?></span>
                                            <div class="w-full rounded-t bg-amber-400 transition-all" style="height: <?php echo $hSai; ?>%;" title="Saídas: <?php echo $mesItem['saidas']; ?>"></div>
                                        </div>
                                    </div>
                                    <span class="mt-2 text-xs font-semibold text-slate-600"><?php echo appEscape($mesItem['label']); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </article>

                    <!-- Alertas de Validade FEFO -->
                    <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 text-base font-bold text-slate-900">
                                <i class="ph ph-calendar-x text-lg text-amber-600" aria-hidden="true"></i>
                                Alertas de Validade — Próximos Vencimentos (FEFO)
                            </h2>
                            <?php if ($podeRelValidades): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/relatorios/validades-lotes.php')); ?>"
                                   class="text-xs font-semibold text-elo-teal hover:underline">Ver todos os lotes</a>
                            <?php endif; ?>
                        </div>
                        <?php if (!$alertasValidadeLista): ?>
                            <div class="rounded-xl bg-emerald-50/70 px-4 py-7 text-center">
                                <i class="ph ph-seal-check text-3xl text-emerald-600" aria-hidden="true"></i>
                                <p class="mt-1.5 text-sm font-semibold text-emerald-900">Nenhum lote vencido ou vencendo nos próximos 60 dias.</p>
                            </div>
                        <?php else: ?>
                            <div class="space-y-2.5">
                                <?php foreach ($alertasValidadeLista as $al): ?>
                                    <?php
                                    $venc = $al['dias'] < 0;
                                    $urg = !$venc && $al['dias'] <= 30;
                                    $boxCls = $venc ? 'border-rose-200 bg-rose-50/60' : ($urg ? 'border-amber-200 bg-amber-50/60' : 'border-sky-200 bg-sky-50/40');
                                    $badgeCls = $venc ? 'bg-rose-100 text-rose-800' : ($urg ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800');
                                    $diasTxt = $venc ? ('Vencido há ' . abs($al['dias']) . 'd') : ($al['dias'] === 0 ? 'Vence hoje!' : ('Vence em ' . $al['dias'] . 'd'));
                                    ?>
                                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3 <?php echo $boxCls; ?>">
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-semibold text-slate-900" data-preserve-case>
                                                <?php echo appEscape((string) $al['nomeItem']); ?>
                                                <?php if (!empty($al['dosagemConcentracao'])): ?>
                                                    <span class="text-xs font-normal text-slate-600">(<?php echo appEscape((string) $al['dosagemConcentracao']); ?>)</span>
                                                <?php endif; ?>
                                            </p>
                                            <p class="text-xs text-slate-600">
                                                Lote <span class="font-mono font-semibold"><?php echo appEscape((string) $al['numeroLote']); ?></span>
                                                · <?php echo appEscape((string) $al['nomeLocal']); ?>
                                                · Saldo: <strong><?php echo appEscape($formatarQtd((float) $al['quantidadeAtual']) . ' ' . $al['unidadeMedida']); ?></strong>
                                            </p>
                                        </div>
                                        <div class="text-right">
                                            <span class="inline-block rounded-full px-2.5 py-0.5 text-[11px] font-bold <?php echo $badgeCls; ?>"><?php echo appEscape($diasTxt); ?></span>
                                            <span class="mt-0.5 block text-[11px] text-slate-500">Val.: <?php echo appEscape(date('d/m/Y', strtotime((string) $al['dataValidade']))); ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>

                    <!-- Últimas Movimentações -->
                    <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 text-base font-bold text-slate-900">
                                <i class="ph ph-clock-counter-clockwise text-lg text-elo-teal" aria-hidden="true"></i>
                                Últimas Movimentações
                            </h2>
                            <?php if ($podeRelKardex): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/relatorios/movimentacoes-estoque.php')); ?>"
                                   class="text-xs font-semibold text-elo-teal hover:underline">Abrir Extrato / Kardex</a>
                            <?php endif; ?>
                        </div>
                        <?php if (!$ultimasMovs): ?>
                            <p class="rounded-xl bg-slate-50 px-4 py-7 text-center text-sm text-slate-500">Nenhuma movimentação registrada ainda.</p>
                        <?php else: ?>
                            <div class="divide-y divide-slate-100">
                                <?php foreach ($ultimasMovs as $mv): ?>
                                    <?php
                                    $isEnt = $mv['tipoMovimentacao'] === 'Entrada';
                                    $isSai = $mv['tipoMovimentacao'] === 'Saída';
                                    $icCls = $isEnt ? 'bg-emerald-100 text-emerald-700 ph-arrow-down-left' : ($isSai ? 'bg-amber-100 text-amber-700 ph-arrow-up-right' : 'bg-sky-100 text-sky-700 ph-sliders-horizontal');
                                    $parte = trim((string) ($mv['nomeAcolhido'] ? ('Acolhido: ' . $mv['nomeAcolhido']) : ($mv['nomeDoador'] ?: ($mv['nomeFornecedor'] ?: ($mv['origemDestino'] ?: 'Movimentação interna')))));
                                    ?>
                                    <div class="flex items-center justify-between gap-3 py-2.5">
                                        <div class="flex min-w-0 items-center gap-3">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl <?php echo $icCls; ?>">
                                                <i class="ph <?php echo $isEnt ? 'ph-arrow-down-left' : ($isSai ? 'ph-arrow-up-right' : 'ph-sliders-horizontal'); ?> text-lg"></i>
                                            </span>
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-semibold text-slate-800">
                                                    #<?php echo (int) $mv['idMovimentacaoEstoque']; ?> · <?php echo appEscape((string) $mv['subtipoMovimentacao']); ?>
                                                    <span class="font-normal text-slate-500">(<?php echo (int) $mv['totalItens']; ?> item(ns))</span>
                                                </p>
                                                <p class="truncate text-xs text-slate-500"><?php echo appEscape($parte . ' · por ' . $mv['criadoPorNome']); ?></p>
                                            </div>
                                        </div>
                                        <span class="shrink-0 text-xs font-medium text-slate-500"><?php echo appEscape(date('d/m H:i', strtotime((string) $mv['dataMovimentacao']))); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                </div>

                <!-- Coluna Direita (1/3) -->
                <div class="space-y-6">
                    <!-- Itens Críticos para Repor -->
                    <article class="rounded-2xl border <?php echo $itensCriticosLista ? 'border-rose-200 bg-white' : 'border-slate-200/80 bg-white'; ?> p-5 shadow-sm">
                        <div class="mb-4 flex items-center justify-between gap-2">
                            <h2 class="flex items-center gap-1.5 text-base font-bold text-slate-900">
                                <i class="ph ph-warning text-lg text-rose-600" aria-hidden="true"></i>
                                Prioridades de Reposição
                            </h2>
                            <?php if ($podeReposicao): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/movimentacoes/lista-reposicao.php?aba=manutencao#manutencao')); ?>"
                                   class="text-xs font-semibold text-elo-teal hover:underline">Montar lista</a>
                            <?php endif; ?>
                        </div>
                        <?php if (!$itensCriticosLista): ?>
                            <div class="rounded-xl bg-emerald-50/70 px-4 py-6 text-center text-xs font-medium text-emerald-800">
                                <i class="ph ph-check-circle text-2xl text-emerald-600"></i>
                                <p class="mt-1">Todos os itens estão acima do estoque mínimo.</p>
                            </div>
                        <?php else: ?>
                            <div class="space-y-3">
                                <?php foreach ($itensCriticosLista as $cr): ?>
                                    <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <p class="truncate text-xs font-bold text-slate-800" data-preserve-case><?php echo appEscape((string) $cr['nomeItem']); ?></p>
                                                <p class="truncate text-[11px] text-slate-500"><?php echo appEscape($cr['nomeCategoria'] . ' · ' . $cr['nomeLocal']); ?></p>
                                            </div>
                                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold <?php echo $cr['zerado'] ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800'; ?>">
                                                <?php echo appEscape($formatarQtd($cr['atualFloat']) . ' / ' . $formatarQtd($cr['minFloat']) . ' ' . $cr['unidadeMedida']); ?>
                                            </span>
                                        </div>
                                        <div class="mt-2 flex items-center justify-between gap-2">
                                            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200">
                                                <div class="h-full rounded-full <?php echo $cr['zerado'] ? 'bg-rose-500' : 'bg-amber-500'; ?>" style="width: <?php echo $cr['coberturaPct']; ?>%;"></div>
                                            </div>
                                            <?php if ($cr['sugTxt'] !== ''): ?>
                                                <span class="text-[10px] font-bold text-indigo-700">Repor: <?php echo appEscape($cr['sugTxt']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>

                    <!-- Cobertura por Categoria -->
                    <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="mb-4 flex items-center justify-between gap-2">
                            <h2 class="text-base font-bold text-slate-900">Saúde por Categoria</h2>
                            <?php if ($podeItens): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/cadastros/itens-estoque.php')); ?>" class="text-xs font-semibold text-elo-teal hover:underline">Catálogo</a>
                            <?php endif; ?>
                        </div>
                        <?php if (!$coberturaCategorias): ?>
                            <p class="text-xs text-slate-500">Cadastre categorias e itens para acompanhar a cobertura.</p>
                        <?php else: ?>
                            <div class="space-y-3">
                                <?php foreach (array_slice($coberturaCategorias, 0, 6) as $cc): ?>
                                    <?php
                                    $pct = $cc['total'] > 0 ? (int) round(($cc['normais'] / $cc['total']) * 100) : 100;
                                    $bar = $pct >= 80 ? 'bg-emerald-500' : ($pct >= 50 ? 'bg-amber-500' : 'bg-rose-500');
                                    ?>
                                    <div>
                                        <div class="flex items-center justify-between text-xs">
                                            <span class="truncate font-semibold text-slate-800"><?php echo appEscape($cc['nome']); ?></span>
                                            <span class="shrink-0 font-bold tabular-nums text-slate-600"><?php echo $pct; ?>% <span class="font-normal text-slate-400">(<?php echo $cc['total']; ?>)</span></span>
                                        </div>
                                        <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full <?php echo $bar; ?>" style="width: <?php echo $pct; ?>%;"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>

                    <!-- Listas de Reposição em Aberto + Último Balanço -->
                    <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <h2 class="text-base font-bold text-slate-900">Listas de Reposição Abertas</h2>
                            <?php if ($podeReposicao): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/movimentacoes/lista-reposicao.php')); ?>" class="text-xs font-semibold text-elo-teal hover:underline">Ver todas</a>
                            <?php endif; ?>
                        </div>
                        <?php if (!$listasAbertas): ?>
                            <p class="rounded-xl bg-slate-50 p-3 text-center text-xs text-slate-500">Nenhuma lista de reposição em aberto.</p>
                        <?php else: ?>
                            <div class="space-y-2">
                                <?php foreach ($listasAbertas as $la): ?>
                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 bg-slate-50/70 px-3 py-2 text-xs">
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-slate-800">#<?php echo (int) $la['idListaReposicao']; ?> · <?php echo appEscape((string) $la['tituloLista']); ?></p>
                                            <p class="text-[11px] text-slate-500"><?php echo appEscape((string) $la['modalidade']); ?> · <?php echo (int) $la['totalItens']; ?> item(ns)</p>
                                        </div>
                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold <?php echo $la['statusLista'] === 'Em andamento' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800'; ?>">
                                            <?php echo appEscape((string) $la['statusLista']); ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="mt-4 border-t border-slate-100 pt-3">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-slate-600">Último balanço físico</span>
                                <?php if ($podeInventario): ?>
                                    <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/movimentacoes/inventario-estoque.php')); ?>" class="font-semibold text-elo-teal hover:underline">Inventário</a>
                                <?php endif; ?>
                            </div>
                            <?php if ($ultimoBalanco): ?>
                                <p class="mt-1 text-xs font-medium text-slate-800"><?php echo appEscape((string) $ultimoBalanco['tituloInventario']); ?></p>
                                <p class="text-[11px] text-slate-500">
                                    <?php echo appEscape(date('d/m/Y H:i', strtotime((string) $ultimoBalanco['dataInventario']))); ?>
                                    · <?php echo (int) $ultimoBalanco['totalItensContados']; ?> conferido(s) · <?php echo (int) $ultimoBalanco['totalDivergencias']; ?> divergência(s)
                                </p>
                            <?php else: ?>
                                <p class="mt-1 text-[11px] text-slate-500">Nenhum balanço físico realizado ainda.</p>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            </div>
        </main>
    </div>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
</body>
</html>
