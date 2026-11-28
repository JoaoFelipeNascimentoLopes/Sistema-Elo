<?php
require_once __DIR__ . '/../../auth/access.php';
$usuarioAtual = appRequirePage('gestao-acolhidos.dashboard-gestao-acolhidos');
$pdo = appPdo();
$baseUrl = appBaseUrl();

$meses = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
];
$hoje = new DateTimeImmutable('today');
$inicioMesAtual = new DateTimeImmutable('first day of this month');
$inicioProximoMes = $inicioMesAtual->modify('+1 month');
$inicioHistorico = $inicioMesAtual->modify('-5 months');
$inicioMesSql = $inicioMesAtual->format('Y-m-d');
$proximoMesSql = $inicioProximoMes->format('Y-m-d');

// 1. KPIs principais de acolhidos e permanência
$totalCadastrados = (int) $pdo->query('SELECT COUNT(*) FROM tbAcolhido')->fetchColumn();
$kpiAtivos = $pdo->query(
    'SELECT COUNT(*) AS ativos,
            COALESCE(ROUND(AVG(GREATEST(0, DATEDIFF(CURDATE(), dataEntrada)))), 0) AS mediaDias
     FROM tbAcolhimento
     WHERE dataSaida IS NULL'
)->fetch(PDO::FETCH_ASSOC) ?: ['ativos' => 0, 'mediaDias' => 0];
$acolhidosAtivos = (int) $kpiAtivos['ativos'];
$mediaDiasPermanencia = (int) $kpiAtivos['mediaDias'];

// 2. Ocupação geral de leitos e por bloco
$leitosRows = $pdo->query(
    'SELECT b.idBloco, b.nomeBloco, b.ativo AS blocoAtivo,
            q.ativo AS quartoAtivo, l.idLeito, l.statusLeito,
            CASE WHEN oc.idAcomodacao IS NOT NULL THEN 1 ELSE 0 END AS ocupado
     FROM tbBloco b
     LEFT JOIN tbQuarto q ON q.idBloco = b.idBloco
     LEFT JOIN tbLeito l ON l.idQuarto = q.idQuarto
     LEFT JOIN tbAcomodacaoAcolhido oc ON oc.idLeito = l.idLeito AND oc.fimEm IS NULL
     ORDER BY b.nomeBloco'
)->fetchAll(PDO::FETCH_ASSOC);

$leitosOperacionais = 0;
$leitosOcupados = 0;
$leitosLivres = 0;
$leitosManutencao = 0;
$leitosInativos = 0;
$ocupacaoBlocos = [];
foreach ($leitosRows as $lr) {
    $idB = (int) $lr['idBloco'];
    $bAtivo = (int) $lr['blocoAtivo'] === 1;
    if (!isset($ocupacaoBlocos[$idB])) {
        $ocupacaoBlocos[$idB] = [
            'nome' => (string) $lr['nomeBloco'],
            'ativo' => $bAtivo,
            'operacionais' => 0,
            'ocupados' => 0,
            'livres' => 0,
            'manutencao' => 0,
        ];
    }
    if ($lr['idLeito'] === null) {
        continue;
    }
    $qAtivo = (int) $lr['quartoAtivo'] === 1;
    $ocupado = (int) $lr['ocupado'] === 1;
    $statusL = (string) $lr['statusLeito'];
    if ($statusL === 'Ativo' && $bAtivo && $qAtivo) {
        $leitosOperacionais++;
        $ocupacaoBlocos[$idB]['operacionais']++;
        if ($ocupado) {
            $leitosOcupados++;
            $ocupacaoBlocos[$idB]['ocupados']++;
        } else {
            $leitosLivres++;
            $ocupacaoBlocos[$idB]['livres']++;
        }
    } elseif ($statusL === 'Manutenção') {
        $leitosManutencao++;
        $ocupacaoBlocos[$idB]['manutencao']++;
    } else {
        $leitosInativos++;
        if ($ocupado) {
            $leitosOcupados++;
            $ocupacaoBlocos[$idB]['ocupados']++;
        }
    }
}
$taxaOcupacao = $leitosOperacionais > 0 ? (int) round(($leitosOcupados / $leitosOperacionais) * 100) : 0;

// 3. Acolhidos ativos sem leito alocado
$semLeito = $pdo->query(
    'SELECT a.idAcolhimento, a.idAcolhido, a.dataEntrada, ac.nomeCompleto, ac.caminhoFoto
     FROM tbAcolhimento a
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
     LEFT JOIN tbAcomodacaoAcolhido oc ON oc.idAcolhimento = a.idAcolhimento AND oc.fimEm IS NULL
     WHERE a.dataSaida IS NULL AND oc.idAcomodacao IS NULL
     ORDER BY a.dataEntrada ASC, a.idAcolhimento ASC'
)->fetchAll(PDO::FETCH_ASSOC);

// 4. Movimento do mês e histórico 6 meses (admissões vs desligamentos)
$stmtEntMes = $pdo->prepare('SELECT COUNT(*) FROM tbAcolhimento WHERE dataEntrada >= :ini AND dataEntrada < :fim');
$stmtEntMes->execute(['ini' => $inicioMesSql, 'fim' => $proximoMesSql]);
$admissoesMes = (int) $stmtEntMes->fetchColumn();

$stmtSaiMes = $pdo->prepare('SELECT COUNT(*) FROM tbAcolhimento WHERE dataSaida >= :ini AND dataSaida < :fim');
$stmtSaiMes->execute(['ini' => $inicioMesSql, 'fim' => $proximoMesSql]);
$desligamentosMes = (int) $stmtSaiMes->fetchColumn();

$stmtHistEnt = $pdo->prepare(
    'SELECT DATE_FORMAT(dataEntrada, \'%Y-%m\') AS comp, COUNT(*) AS qtd
     FROM tbAcolhimento
     WHERE dataEntrada >= :ini AND dataEntrada < :fim
     GROUP BY comp'
);
$stmtHistEnt->execute(['ini' => $inicioHistorico->format('Y-m-d'), 'fim' => $proximoMesSql]);
$histEntMap = [];
foreach ($stmtHistEnt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $histEntMap[$r['comp']] = (int) $r['qtd'];
}

$stmtHistSai = $pdo->prepare(
    'SELECT DATE_FORMAT(dataSaida, \'%Y-%m\') AS comp, COUNT(*) AS qtd
     FROM tbAcolhimento
     WHERE dataSaida >= :ini AND dataSaida < :fim
     GROUP BY comp'
);
$stmtHistSai->execute(['ini' => $inicioHistorico->format('Y-m-d'), 'fim' => $proximoMesSql]);
$histSaiMap = [];
foreach ($stmtHistSai->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $histSaiMap[$r['comp']] = (int) $r['qtd'];
}

$historico6m = [];
$maxHist = 0;
$totalEnt6m = 0;
$totalSai6m = 0;
for ($m = $inicioHistorico; $m < $inicioProximoMes; $m = $m->modify('+1 month')) {
    $comp = $m->format('Y-m');
    $e = $histEntMap[$comp] ?? 0;
    $s = $histSaiMap[$comp] ?? 0;
    $totalEnt6m += $e;
    $totalSai6m += $s;
    $maxHist = max($maxHist, $e, $s);
    $historico6m[] = [
        'label' => substr($meses[(int) $m->format('n')], 0, 3) . '/' . $m->format('y'),
        'entradas' => $e,
        'saidas' => $s,
    ];
}

// 5. Acolhimentos recentes (últimos 7)
$acolhimentosRecentes = $pdo->query(
    'SELECT a.idAcolhimento, a.idAcolhido, a.dataEntrada, a.dataSaida, a.motivoEntrada,
            ac.nomeCompleto, ac.caminhoFoto,
            oc.blocoSnapshot, oc.quartoSnapshot, oc.leitoSnapshot
     FROM tbAcolhimento a
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
     LEFT JOIN tbAcomodacaoAcolhido oc ON oc.idAcolhimento = a.idAcolhimento AND oc.fimEm IS NULL
     ORDER BY a.dataEntrada DESC, a.idAcolhimento DESC
     LIMIT 7'
)->fetchAll(PDO::FETCH_ASSOC);

// 6. Alertas clínicos (última ficha médica de cada acolhido ativo)
$ativosDetalhes = $pdo->query(
    'SELECT a.idAcolhimento, ac.idAcolhido, ac.nomeCompleto, ac.dataNascimento, ac.sexo, ac.caminhoFoto,
            (SELECT f.idFichaMedica FROM tbFichaMedica f
             WHERE f.idAcolhido = ac.idAcolhido
             ORDER BY f.dataRegistro DESC, f.idFichaMedica DESC LIMIT 1) AS ultimaFichaId,
            (SELECT COUNT(*) FROM tbDocumentoAcolhido d WHERE d.idAcolhido = ac.idAcolhido) AS totalDocs
     FROM tbAcolhimento a
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
     WHERE a.dataSaida IS NULL
     ORDER BY ac.nomeCompleto'
)->fetchAll(PDO::FETCH_ASSOC);

$fichasUltimas = [];
$fichaIds = array_values(array_filter(array_map(static fn (array $r): int => (int) ($r['ultimaFichaId'] ?? 0), $ativosDetalhes)));
if ($fichaIds) {
    $inPlaceholders = implode(',', array_fill(0, count($fichaIds), '?'));
    $stmtF = $pdo->prepare(
        "SELECT idFichaMedica, idAcolhido, tipoSanguineo, alergias, dependencias, relevanciasClinicas
         FROM tbFichaMedica WHERE idFichaMedica IN ($inPlaceholders)"
    );
    $stmtF->execute($fichaIds);
    foreach ($stmtF->fetchAll(PDO::FETCH_ASSOC) as $fRow) {
        $fichasUltimas[(int) $fRow['idAcolhido']] = $fRow;
    }
}

$decodificarLista = static function (?string $json): array {
    if (!is_string($json) || trim($json) === '') {
        return [];
    }
    try {
        $arr = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        return is_array($arr) ? array_values(array_filter($arr, static fn ($v): bool => is_string($v) && trim($v) !== '')) : [];
    } catch (Throwable) {
        return [];
    }
};

$alertasClinicos = [];
$ativosSemFicha = 0;
$ativosComDoc = 0;
$aniversariantesMes = [];
$mesAtualNum = (int) $hoje->format('n');
$diaAtualNum = (int) $hoje->format('j');
$distribuicaoSexo = ['Feminino' => 0, 'Masculino' => 0, 'Outro' => 0, 'Não informado' => 0];

foreach ($ativosDetalhes as $at) {
    $idAc = (int) $at['idAcolhido'];
    $sx = (string) ($at['sexo'] ?? 'Não informado');
    $distribuicaoSexo[$sx] = ($distribuicaoSexo[$sx] ?? 0) + 1;
    if ((int) ($at['totalDocs'] ?? 0) > 0) {
        $ativosComDoc++;
    }

    $nasc = new DateTimeImmutable((string) $at['dataNascimento']);
    if ((int) $nasc->format('n') === $mesAtualNum) {
        $diaAniv = (int) $nasc->format('j');
        $idadeCompleta = (int) $hoje->format('Y') - (int) $nasc->format('Y');
        $aniversariantesMes[] = [
            'idAcolhido' => $idAc,
            'nome' => (string) $at['nomeCompleto'],
            'foto' => $at['caminhoFoto'],
            'dia' => $diaAniv,
            'dataCurta' => $nasc->format('d/m'),
            'idade' => $idadeCompleta,
            'hoje' => $diaAniv === $diaAtualNum,
        ];
    }

    $f = $fichasUltimas[$idAc] ?? null;
    if (!$f) {
        $ativosSemFicha++;
    } else {
        $alergias = $decodificarLista($f['alergias'] ?? null);
        $deps = $decodificarLista($f['dependencias'] ?? null);
        $relev = $decodificarLista($f['relevanciasClinicas'] ?? null);
        if ($alergias || $deps || $relev) {
            $alertasClinicos[] = [
                'idAcolhido' => $idAc,
                'nome' => (string) $at['nomeCompleto'],
                'tipoSanguineo' => (string) $f['tipoSanguineo'],
                'alergias' => $alergias,
                'dependencias' => $deps,
                'relevancias' => $relev,
            ];
        }
    }
}
usort($aniversariantesMes, static fn (array $a, array $b): int => $a['dia'] <=> $b['dia']);

// 7. Portaria em tempo real (saídas temporárias em aberto / evasões e visitas em andamento)
$agoraTs = time();
$saidasAbertas = $pdo->query(
    "SELECT s.idSaidaTemporaria, s.idAcolhido, s.motivoSaida, s.destino, s.acompanhanteResponsavel,
            s.dataHoraSaida, s.previsaoRetorno, s.statusSaida,
            ac.nomeCompleto, ac.caminhoFoto
     FROM tbSaidaTemporaria s
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = s.idAcolhido
     WHERE s.statusSaida IN ('Fora da casa', 'Evasão')
     ORDER BY (s.statusSaida = 'Evasão') DESC,
              (s.previsaoRetorno IS NOT NULL AND s.previsaoRetorno < NOW()) DESC,
              s.dataHoraSaida ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$saidasCriticas = 0;
foreach ($saidasAbertas as &$saItem) {
    $evasao = $saItem['statusSaida'] === 'Evasão';
    $atrasado = !$evasao && !empty($saItem['previsaoRetorno']) && strtotime((string) $saItem['previsaoRetorno']) < $agoraTs;
    $saItem['evasao'] = $evasao;
    $saItem['atrasado'] = $atrasado;
    if ($evasao || $atrasado) {
        $saidasCriticas++;
    }
}
unset($saItem);

$visitasEmAndamento = $pdo->query(
    "SELECT v.idVisita, v.idAcolhido, v.nomeVisitante, v.parentescoVinculo, v.dataHoraEntrada,
            ac.nomeCompleto, ac.caminhoFoto
     FROM tbVisitaAcolhido v
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = v.idAcolhido
     WHERE v.situacaoVisita = 'Em andamento'
     ORDER BY v.dataHoraEntrada ASC"
)->fetchAll(PDO::FETCH_ASSOC);

// URLs respeitando permissões e tabToken
$podeAcolhidos = appCanAccess('gestao-acolhidos.cadastros/acolhidos', $usuarioAtual);
$podeAcolhimento = appCanAccess('gestao-acolhidos.movimentacoes/acolhimento', $usuarioAtual);
$podeAcomodacoes = appCanAccess('gestao-acolhidos.movimentacoes/acomodacoes-acolhidos', $usuarioAtual);
$podeLeitos = appCanAccess('gestao-acolhidos.cadastros/leitos', $usuarioAtual);
$podeVisitas = appCanAccess('gestao-acolhidos.movimentacoes/controle-visitas', $usuarioAtual);
$podeSaidasTemp = appCanAccess('gestao-acolhidos.movimentacoes/saidas-temporarias', $usuarioAtual);

$urlAcolhidos = appTabUrl($baseUrl . '/pages/gestao-acolhidos/cadastros/acolhidos.php');
$urlNovoAcolhido = appTabUrl($baseUrl . '/pages/gestao-acolhidos/cadastros/acolhidos.php?subaba=acolhidos#manutencao');
$urlAcolhimentos = appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/acolhimento.php');
$urlNovoAcolhimento = appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/acolhimento.php?aba=manutencao#manutencao');
$urlAcomodacoes = appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/acomodacoes-acolhidos.php');
$urlVisitas = appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/controle-visitas.php');
$urlSaidasTemp = appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/saidas-temporarias.php');
$urlRelatorioAcolhidos = appTabUrl($baseUrl . '/pages/gestao-acolhidos/relatorios/acolhidos.php');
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
        .acolhimento-chart { height: 175px; }
        @media (max-width: 640px) { .acolhimento-chart { height: 145px; } }
    </style>
</head>
<body class="flex h-screen flex-col overflow-hidden bg-slate-50 font-sans text-slate-800">
    <?php include __DIR__ . '/../../components/gestao-acolhidos/navbar-gestaoacolhidos.php'; ?>
    <div class="flex min-h-0 flex-1 overflow-hidden">
        <?php include __DIR__ . '/../../components/gestao-acolhidos/sidebar-gestaoacolhidos.php'; ?>
        <main class="min-w-0 flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">
            <div class="space-y-6">
                <header class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-800">Dashboard Gestão de Acolhidos</h1>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="mr-1 text-sm text-slate-500"><?php echo appEscape($meses[$mesAtualNum] . ' de ' . $hoje->format('Y')); ?></span>
                        <?php if ($podeAcomodacoes): ?>
                            <a href="<?php echo appEscape($urlAcomodacoes); ?>" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                                <i class="ph ph-bed text-lg text-elo-teal" aria-hidden="true"></i> Mapa de leitos
                            </a>
                        <?php endif; ?>
                        <?php if ($podeAcolhimento): ?>
                            <a href="<?php echo appEscape($urlNovoAcolhimento); ?>" class="inline-flex items-center gap-2 rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-teal-800">
                                <i class="ph ph-plus-circle text-lg" aria-hidden="true"></i> Novo acolhimento
                            </a>
                        <?php endif; ?>
                    </div>
                </header>

                <!-- KPIs de topo -->
                <section aria-label="Indicadores de acolhimento" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-teal-800 to-teal-600 p-5 text-white shadow-sm">
                        <div class="absolute -right-7 -top-8 h-32 w-32 rounded-full bg-white/10"></div>
                        <div class="relative flex items-start justify-between">
                            <div>
                                <p class="text-sm font-medium text-teal-50">Acolhidos ativos</p>
                                <p class="mt-3 text-3xl font-bold tabular-nums"><?php echo $acolhidosAtivos; ?></p>
                                <p class="mt-2 text-xs text-teal-100"><?php echo $totalCadastrados; ?> cadastrado(s) · média de <?php echo $mediaDiasPermanencia; ?> dia(s)</p>
                            </div>
                            <span class="rounded-xl bg-white/15 p-3"><i class="ph ph-users-three text-2xl" aria-hidden="true"></i></span>
                        </div>
                    </article>

                    <article class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-sm font-medium text-slate-500">Ocupação de leitos</p>
                                <p class="mt-3 text-3xl font-bold tabular-nums <?php echo $taxaOcupacao >= 90 ? 'text-rose-700' : 'text-teal-700'; ?>"><?php echo $taxaOcupacao; ?>%</p>
                                <p class="mt-2 text-xs text-slate-500"><?php echo $leitosOcupados; ?>/<?php echo $leitosOperacionais; ?> ativos · <?php echo $leitosLivres; ?> livre(s)<?php echo $leitosManutencao > 0 ? ' · ' . $leitosManutencao . ' manut.' : ''; ?></p>
                            </div>
                            <span class="rounded-xl bg-teal-50 p-3 text-teal-700"><i class="ph ph-bed text-2xl" aria-hidden="true"></i></span>
                        </div>
                    </article>

                    <article class="rounded-2xl border <?php echo count($semLeito) > 0 ? 'border-amber-200 bg-amber-50/40' : 'border-slate-100 bg-white'; ?> p-5 shadow-sm">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-sm font-medium text-slate-500">Sem leito alocado</p>
                                <p class="mt-3 text-3xl font-bold tabular-nums <?php echo count($semLeito) > 0 ? 'text-amber-700' : 'text-emerald-700'; ?>"><?php echo count($semLeito); ?></p>
                                <p class="mt-2 text-xs text-slate-500"><?php echo count($semLeito) > 0 ? 'Acolhido(s) aguardando acomodação' : 'Todos os ativos estão acomodados'; ?></p>
                            </div>
                            <span class="rounded-xl <?php echo count($semLeito) > 0 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-50 text-emerald-700'; ?> p-3"><i class="ph <?php echo count($semLeito) > 0 ? 'ph-warning-circle' : 'ph-check-circle'; ?> text-2xl" aria-hidden="true"></i></span>
                        </div>
                    </article>

                    <article class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-sm font-medium text-slate-500">Movimento no mês</p>
                                <p class="mt-3 text-2xl font-bold tabular-nums text-slate-800">
                                    <span class="text-emerald-700">+<?php echo $admissoesMes; ?></span>
                                    <span class="mx-1 text-slate-300">/</span>
                                    <span class="text-indigo-700">−<?php echo $desligamentosMes; ?></span>
                                </p>
                                <p class="mt-2 text-xs text-slate-500"><?php echo $admissoesMes; ?> admissão(ões) · <?php echo $desligamentosMes; ?> saída(s)</p>
                            </div>
                            <span class="rounded-xl bg-indigo-50 p-3 text-indigo-700"><i class="ph ph-arrows-left-right text-2xl" aria-hidden="true"></i></span>
                        </div>
                    </article>
                </section>

                <!-- Grade dinâmica principal (2 colunas items-start sem espaços vazios) -->
                <section class="grid items-start gap-4 xl:grid-cols-3">
                    <!-- Coluna Esquerda (2/3) -->
                    <div class="space-y-4 xl:col-span-2">
                        <!-- Gráfico Admissões x Desligamentos (6 meses) -->
                        <article class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 class="font-bold text-slate-900">Admissões e desligamentos</h2>
                                    <p class="mt-1 text-xs text-slate-500">Movimentação dos últimos seis meses</p>
                                </div>
                                <div class="flex gap-4 text-xs text-slate-500">
                                    <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-full bg-teal-600"></i>Admissões (<?php echo $totalEnt6m; ?>)</span>
                                    <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-full bg-indigo-400"></i>Desligamentos (<?php echo $totalSai6m; ?>)</span>
                                </div>
                            </div>
                            <div class="acolhimento-chart mt-5 flex items-end justify-around gap-3 border-b border-slate-200 px-2">
                                <?php foreach ($historico6m as $item6): ?>
                                    <?php
                                    $hEnt = $maxHist > 0 ? max(3, (int) round(($item6['entradas'] / $maxHist) * 100)) : 3;
                                    $hSai = $maxHist > 0 ? max(3, (int) round(($item6['saidas'] / $maxHist) * 100)) : 3;
                                    ?>
                                    <div class="flex h-full min-w-0 flex-1 flex-col items-center justify-end">
                                        <div class="flex h-[calc(100%-26px)] w-full max-w-16 items-end justify-center gap-1.5">
                                            <div title="<?php echo $item6['entradas']; ?> admissão(ões)" class="min-h-[3px] w-1/3 rounded-t bg-teal-600 transition-all" style="height: <?php echo $hEnt; ?>%"></div>
                                            <div title="<?php echo $item6['saidas']; ?> desligamento(s)" class="min-h-[3px] w-1/3 rounded-t bg-indigo-400 transition-all" style="height: <?php echo $hSai; ?>%"></div>
                                        </div>
                                        <span class="pb-1 pt-2 text-xs text-slate-500"><?php echo appEscape($item6['label']); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </article>

                        <!-- Ocupação por Bloco -->
                        <article class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="font-bold text-slate-900">Ocupação por bloco</h2>
                                    <p class="mt-1 text-xs text-slate-500">Distribuição dos leitos operacionais na estrutura física</p>
                                </div>
                                <?php if ($podeAcomodacoes): ?>
                                    <a href="<?php echo appEscape($urlAcomodacoes); ?>" class="text-xs font-semibold text-teal-700 hover:text-teal-900">Abrir mapa completo</a>
                                <?php endif; ?>
                            </div>
                            <?php if ($ocupacaoBlocos): ?>
                                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                    <?php foreach ($ocupacaoBlocos as $bloco): ?>
                                        <?php
                                        $pctBloco = $bloco['operacionais'] > 0 ? min(100, (int) round(($bloco['ocupados'] / $bloco['operacionais']) * 100)) : 0;
                                        $corBarra = $pctBloco >= 90 ? 'bg-rose-500' : ($pctBloco >= 70 ? 'bg-amber-500' : 'bg-teal-600');
                                        ?>
                                        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5">
                                            <div class="flex items-center justify-between gap-2 text-sm">
                                                <span class="truncate font-semibold text-slate-800">
                                                    <?php echo appEscape($bloco['nome']); ?>
                                                    <?php if (!$bloco['ativo']): ?><span class="ml-1 rounded bg-gray-200 px-1.5 py-0.5 text-[10px] font-medium text-gray-600">Inativo</span><?php endif; ?>
                                                </span>
                                                <span class="shrink-0 text-xs font-bold tabular-nums text-slate-700"><?php echo $bloco['ocupados']; ?>/<?php echo $bloco['operacionais']; ?> (<?php echo $pctBloco; ?>%)</span>
                                            </div>
                                            <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-200">
                                                <div class="h-full rounded-full <?php echo $corBarra; ?>" style="width: <?php echo $pctBloco; ?>%"></div>
                                            </div>
                                            <p class="mt-1.5 text-[11px] text-slate-500">
                                                <?php echo $bloco['livres']; ?> livre(s)<?php echo $bloco['manutencao'] > 0 ? ' · ' . $bloco['manutencao'] . ' em manutenção' : ''; ?>
                                            </p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="mt-4 rounded-xl bg-slate-50 p-5 text-center text-sm text-slate-500">Nenhum bloco cadastrado na estrutura física ainda.</p>
                            <?php endif; ?>
                        </article>

                        <!-- Acolhimentos Recentes -->
                        <article class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="font-bold text-slate-900">Acolhimentos recentes</h2>
                                    <p class="mt-1 text-xs text-slate-500">Últimas admissões e desligamentos registrados</p>
                                </div>
                                <?php if ($podeAcolhimento): ?>
                                    <a href="<?php echo appEscape($urlAcolhimentos); ?>" class="text-xs font-semibold text-teal-700 hover:text-teal-900">Ver todos</a>
                                <?php endif; ?>
                            </div>
                            <?php if ($acolhimentosRecentes): ?>
                                <div class="mt-4 divide-y divide-slate-100">
                                    <?php foreach ($acolhimentosRecentes as $rec): ?>
                                        <?php
                                        $emAndamento = $rec['dataSaida'] === null;
                                        $dEnt = new DateTimeImmutable((string) $rec['dataEntrada']);
                                        $dFim = $emAndamento ? $hoje : new DateTimeImmutable((string) $rec['dataSaida']);
                                        $diasPerm = max(0, (int) $dEnt->diff($dFim)->days);
                                        $fotoRecUrl = !empty($rec['caminhoFoto']) ? appTabUrl($baseUrl . '/auth/acolhido-foto.php?id=' . (int) $rec['idAcolhido']) : null;
                                        $leitoRec = !empty($rec['leitoSnapshot'])
                                            ? $rec['blocoSnapshot'] . ' · Q' . $rec['quartoSnapshot'] . ' · L' . $rec['leitoSnapshot']
                                            : null;
                                        ?>
                                        <div class="flex items-center gap-3 py-3">
                                            <?php if ($fotoRecUrl !== null): ?>
                                                <img src="<?php echo appEscape($fotoRecUrl); ?>" alt="" class="h-10 w-10 shrink-0 rounded-full border border-slate-200 object-cover">
                                            <?php else: ?>
                                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-400"><i class="ph ph-user text-lg" aria-hidden="true"></i></span>
                                            <?php endif; ?>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-semibold text-slate-800"><?php echo appEscape((string) $rec['nomeCompleto']); ?></p>
                                                <p class="mt-0.5 truncate text-xs text-slate-500">
                                                    Entrada <?php echo appEscape($dEnt->format('d/m/Y')); ?> · <?php echo $diasPerm; ?> dia(s)
                                                    <?php if ($emAndamento && $leitoRec !== null): ?>
                                                        · <?php echo appEscape($leitoRec); ?>
                                                    <?php elseif ($emAndamento): ?>
                                                        · <span class="font-medium text-amber-700">Sem leito</span>
                                                    <?php else: ?>
                                                        · Saída <?php echo appEscape(date('d/m/Y', strtotime((string) $rec['dataSaida']))); ?>
                                                    <?php endif; ?>
                                                </p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-2">
                                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold <?php echo $emAndamento ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'; ?>">
                                                    <?php echo $emAndamento ? 'Ativo' : 'Encerrado'; ?>
                                                </span>
                                                <?php if ($podeAcolhimento): ?>
                                                    <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/acolhimento.php?editar=' . (int) $rec['idAcolhimento'] . '#manutencao')); ?>" class="inline-flex h-8 w-8 items-center justify-center rounded border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-elo-teal" title="Abrir acolhimento">
                                                        <i class="ph ph-arrow-right text-base" aria-hidden="true"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="mt-4 rounded-xl bg-slate-50 p-6 text-center">
                                    <p class="text-sm text-slate-500">Ainda não há acolhimentos registrados.</p>
                                </div>
                            <?php endif; ?>
                        </article>
                    </div>

                    <!-- Coluna Direita (1/3) -->
                    <div class="space-y-4">
                        <!-- Portaria em tempo real (Saídas temporárias + Visitas em andamento) -->
                        <?php if ($podeSaidasTemp || $podeVisitas): ?>
                            <article class="rounded-2xl border <?php echo $saidasCriticas > 0 ? 'border-rose-200 bg-rose-50/40' : 'border-slate-100 bg-white'; ?> p-5 shadow-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <h2 class="flex items-center gap-2 font-bold <?php echo $saidasCriticas > 0 ? 'text-rose-900' : 'text-slate-900'; ?>">
                                            <i class="ph ph-door-open text-xl <?php echo $saidasCriticas > 0 ? 'text-rose-600' : 'text-elo-teal'; ?>" aria-hidden="true"></i>
                                            Portaria em tempo real
                                        </h2>
                                        <p class="mt-0.5 text-xs text-slate-500">Saídas temporárias e visitas em andamento</p>
                                    </div>
                                    <?php if ($saidasCriticas > 0): ?>
                                        <span class="rounded-full bg-rose-600 px-2.5 py-0.5 text-[11px] font-bold text-white"><?php echo $saidasCriticas; ?> alerta(s)</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($podeSaidasTemp): ?>
                                    <div class="mt-4">
                                        <div class="flex items-center justify-between gap-2 text-xs">
                                            <span class="font-semibold text-slate-700">Acolhidos fora da casa (<?php echo count($saidasAbertas); ?>)</span>
                                            <a href="<?php echo appEscape($urlSaidasTemp); ?>" class="font-semibold text-teal-700 hover:underline">Abrir portaria</a>
                                        </div>
                                        <?php if ($saidasAbertas): ?>
                                            <div class="mt-2 space-y-2">
                                                <?php foreach (array_slice($saidasAbertas, 0, 5) as $sa): ?>
                                                    <?php
                                                    $critico = $sa['evasao'] || $sa['atrasado'];
                                                    $fotoSa = !empty($sa['caminhoFoto']) ? appTabUrl($baseUrl . '/auth/acolhido-foto.php?id=' . (int) $sa['idAcolhido']) : null;
                                                    ?>
                                                    <div class="flex items-center gap-2.5 rounded-lg border <?php echo $critico ? 'border-rose-300 bg-white' : 'border-slate-100 bg-slate-50/70'; ?> px-3 py-2">
                                                        <?php if ($fotoSa !== null): ?>
                                                            <img src="<?php echo appEscape($fotoSa); ?>" alt="" class="h-8 w-8 shrink-0 rounded-full object-cover">
                                                        <?php else: ?>
                                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full <?php echo $critico ? 'bg-rose-100 text-rose-700' : 'bg-indigo-100 text-indigo-700'; ?>"><i class="ph ph-sign-out text-sm" aria-hidden="true"></i></span>
                                                        <?php endif; ?>
                                                        <div class="min-w-0 flex-1">
                                                            <p class="truncate text-xs font-semibold text-slate-800"><?php echo appEscape((string) $sa['nomeCompleto']); ?></p>
                                                            <p class="truncate text-[11px] text-slate-500">
                                                                <?php echo appEscape((string) $sa['destino']); ?>
                                                                <?php if (!empty($sa['previsaoRetorno'])): ?>
                                                                    · prev. <?php echo appEscape(date('d/m H:i', strtotime((string) $sa['previsaoRetorno']))); ?>
                                                                <?php endif; ?>
                                                            </p>
                                                        </div>
                                                        <?php if ($sa['evasao']): ?>
                                                            <span class="shrink-0 rounded-full bg-rose-600 px-2 py-0.5 text-[10px] font-bold text-white">Evasão</span>
                                                        <?php elseif ($sa['atrasado']): ?>
                                                            <span class="shrink-0 rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">Atrasado</span>
                                                        <?php else: ?>
                                                            <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Fora</span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <p class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">Nenhum acolhido em saída temporária no momento.</p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($podeVisitas): ?>
                                    <div class="<?php echo $podeSaidasTemp ? 'mt-4 border-t border-slate-100 pt-3.5' : 'mt-4'; ?>">
                                        <div class="flex items-center justify-between gap-2 text-xs">
                                            <span class="font-semibold text-slate-700">Visitas em andamento (<?php echo count($visitasEmAndamento); ?>)</span>
                                            <a href="<?php echo appEscape($urlVisitas); ?>" class="font-semibold text-teal-700 hover:underline">Controle de visitas</a>
                                        </div>
                                        <?php if ($visitasEmAndamento): ?>
                                            <div class="mt-2 space-y-2">
                                                <?php foreach (array_slice($visitasEmAndamento, 0, 4) as $vis): ?>
                                                    <div class="flex items-center justify-between gap-2 rounded-lg border border-teal-100 bg-teal-50/40 px-3 py-2">
                                                        <div class="min-w-0">
                                                            <p class="truncate text-xs font-semibold text-slate-800">
                                                                <?php echo appEscape((string) $vis['nomeVisitante']); ?>
                                                                <span class="font-normal text-slate-500">(<?php echo appEscape((string) $vis['parentescoVinculo']); ?>)</span>
                                                            </p>
                                                            <p class="truncate text-[11px] text-slate-500">
                                                                Visitando <?php echo appEscape((string) $vis['nomeCompleto']); ?> · entrada <?php echo appEscape(date('H:i', strtotime((string) $vis['dataHoraEntrada']))); ?>
                                                            </p>
                                                        </div>
                                                        <span class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">Agora</span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <p class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">Nenhuma visita em andamento agora.</p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endif; ?>

                        <!-- Aguardando Leito (só aparece se houver pendência) -->
                        <?php if ($semLeito): ?>
                            <article class="rounded-2xl border border-amber-200 bg-amber-50/60 p-5 shadow-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <h2 class="flex items-center gap-2 font-bold text-amber-900">
                                        <i class="ph ph-warning-circle text-xl text-amber-600" aria-hidden="true"></i>
                                        Aguardando leito (<?php echo count($semLeito); ?>)
                                    </h2>
                                    <?php if ($podeAcomodacoes): ?>
                                        <a href="<?php echo appEscape($urlAcomodacoes); ?>" class="text-xs font-semibold text-amber-800 hover:underline">Alocar</a>
                                    <?php endif; ?>
                                </div>
                                <div class="mt-3 space-y-2">
                                    <?php foreach (array_slice($semLeito, 0, 6) as $sl): ?>
                                        <?php $fotoSl = !empty($sl['caminhoFoto']) ? appTabUrl($baseUrl . '/auth/acolhido-foto.php?id=' . (int) $sl['idAcolhido']) : null; ?>
                                        <div class="flex items-center gap-2.5 rounded-lg border border-amber-200/80 bg-white px-3 py-2">
                                            <?php if ($fotoSl !== null): ?>
                                                <img src="<?php echo appEscape($fotoSl); ?>" alt="" class="h-8 w-8 shrink-0 rounded-full object-cover">
                                            <?php else: ?>
                                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700"><i class="ph ph-user text-sm" aria-hidden="true"></i></span>
                                            <?php endif; ?>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-xs font-semibold text-slate-800"><?php echo appEscape((string) $sl['nomeCompleto']); ?></p>
                                                <p class="text-[11px] text-slate-500">Entrada <?php echo appEscape(date('d/m/Y', strtotime((string) $sl['dataEntrada']))); ?></p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endif; ?>

                        <!-- Alertas Clínicos dos Acolhidos Ativos -->
                        <article class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="font-bold text-slate-900">Alertas clínicos</h2>
                                    <p class="mt-0.5 text-xs text-slate-500">Acolhidos ativos com alergias ou relevâncias</p>
                                </div>
                                <span class="rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-semibold text-rose-700"><?php echo count($alertasClinicos); ?></span>
                            </div>
                            <?php if ($ativosSemFicha > 0): ?>
                                <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                    <strong><?php echo $ativosSemFicha; ?></strong> acolhido(s) ativo(s) ainda sem ficha médica cadastrada.
                                </p>
                            <?php endif; ?>
                            <?php if ($alertasClinicos): ?>
                                <div class="mt-3 space-y-2.5">
                                    <?php foreach (array_slice($alertasClinicos, 0, 5) as $al): ?>
                                        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="truncate text-xs font-semibold text-slate-800"><?php echo appEscape($al['nome']); ?></p>
                                                <?php if ($al['tipoSanguineo'] !== 'Não informado'): ?>
                                                    <span class="shrink-0 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-800"><?php echo appEscape($al['tipoSanguineo']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="mt-1.5 flex flex-wrap gap-1">
                                                <?php foreach (array_slice($al['alergias'], 0, 3) as $tg): ?>
                                                    <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-medium text-rose-800">Alergia: <?php echo appEscape($tg); ?></span>
                                                <?php endforeach; ?>
                                                <?php foreach (array_slice($al['dependencias'], 0, 2) as $tg): ?>
                                                    <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-900"><?php echo appEscape($tg); ?></span>
                                                <?php endforeach; ?>
                                                <?php foreach (array_slice($al['relevancias'], 0, 2) as $tg): ?>
                                                    <span class="rounded bg-sky-100 px-1.5 py-0.5 text-[10px] font-medium text-sky-900"><?php echo appEscape($tg); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="mt-3 rounded-xl bg-slate-50 p-4 text-center text-xs text-slate-500">Nenhum alerta clínico registrado entre os acolhidos ativos.</p>
                            <?php endif; ?>
                        </article>

                        <!-- Aniversariantes do Mês -->
                        <article class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h2 class="font-bold text-slate-900">Aniversariantes do mês</h2>
                                    <p class="mt-0.5 text-xs text-slate-500"><?php echo appEscape($meses[$mesAtualNum]); ?> · acolhidos ativos</p>
                                </div>
                                <i class="ph ph-cake text-xl text-elo-teal" aria-hidden="true"></i>
                            </div>
                            <?php if ($aniversariantesMes): ?>
                                <div class="mt-3 space-y-2">
                                    <?php foreach ($aniversariantesMes as $aniv): ?>
                                        <?php $fotoAniv = !empty($aniv['foto']) ? appTabUrl($baseUrl . '/auth/acolhido-foto.php?id=' . (int) $aniv['idAcolhido']) : null; ?>
                                        <div class="flex items-center gap-2.5 rounded-lg border <?php echo $aniv['hoje'] ? 'border-teal-300 bg-teal-50/70' : 'border-slate-100 bg-slate-50/60'; ?> px-3 py-2">
                                            <?php if ($fotoAniv !== null): ?>
                                                <img src="<?php echo appEscape($fotoAniv); ?>" alt="" class="h-8 w-8 shrink-0 rounded-full object-cover">
                                            <?php else: ?>
                                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-teal-100 text-teal-700"><i class="ph ph-user text-sm" aria-hidden="true"></i></span>
                                            <?php endif; ?>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-xs font-semibold text-slate-800"><?php echo appEscape($aniv['nome']); ?></p>
                                                <p class="text-[11px] text-slate-500"><?php echo appEscape($aniv['dataCurta']); ?> · faz <?php echo (int) $aniv['idade']; ?> anos</p>
                                            </div>
                                            <?php if ($aniv['hoje']): ?>
                                                <span class="rounded-full bg-elo-teal px-2 py-0.5 text-[10px] font-bold text-white">Hoje!</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="mt-3 rounded-xl bg-slate-50 p-4 text-center text-xs text-slate-500">Nenhum acolhido ativo faz aniversário este mês.</p>
                            <?php endif; ?>
                        </article>

                        <!-- Cobertura Documental & Acesso Rápido -->
                        <article class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                            <h2 class="font-bold text-slate-900">Documentação e acesso rápido</h2>
                            <div class="mt-3 grid grid-cols-2 gap-2 text-xs">
                                <div class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                                    <p class="text-slate-500">Com docs anexados</p>
                                    <p class="mt-1 text-lg font-bold text-slate-800"><?php echo $ativosComDoc; ?>/<?php echo $acolhidosAtivos; ?></p>
                                </div>
                                <div class="rounded-lg border border-slate-100 bg-slate-50 p-3">
                                    <p class="text-slate-500">Com ficha médica</p>
                                    <p class="mt-1 text-lg font-bold text-slate-800"><?php echo max(0, $acolhidosAtivos - $ativosSemFicha); ?>/<?php echo $acolhidosAtivos; ?></p>
                                </div>
                            </div>
                            <div class="mt-3 grid gap-2">
                                <?php if ($podeAcolhidos): ?>
                                    <a href="<?php echo appEscape($urlNovoAcolhido); ?>" class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:border-elo-teal hover:bg-teal-50/40 hover:text-elo-teal">
                                        <span class="inline-flex items-center gap-2"><i class="ph ph-user-plus text-base" aria-hidden="true"></i>Cadastrar novo acolhido</span>
                                        <i class="ph ph-caret-right" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($podeAcolhimento): ?>
                                    <a href="<?php echo appEscape($urlAcolhimentos); ?>" class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:border-elo-teal hover:bg-teal-50/40 hover:text-elo-teal">
                                        <span class="inline-flex items-center gap-2"><i class="ph ph-clipboard-text text-base" aria-hidden="true"></i>Gerenciar acolhimentos e saídas</span>
                                        <i class="ph ph-caret-right" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($podeVisitas): ?>
                                    <a href="<?php echo appEscape($urlVisitas); ?>" class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:border-elo-teal hover:bg-teal-50/40 hover:text-elo-teal">
                                        <span class="inline-flex items-center gap-2"><i class="ph ph-identification-badge text-base" aria-hidden="true"></i>Controle de visitas</span>
                                        <i class="ph ph-caret-right" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($podeSaidasTemp): ?>
                                    <a href="<?php echo appEscape($urlSaidasTemp); ?>" class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:border-elo-teal hover:bg-teal-50/40 hover:text-elo-teal">
                                        <span class="inline-flex items-center gap-2"><i class="ph ph-door-open text-base" aria-hidden="true"></i>Saídas temporárias (portaria)</span>
                                        <i class="ph ph-caret-right" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if (appCanAccess('gestao-acolhidos.relatorios/acolhidos', $usuarioAtual)): ?>
                                    <a href="<?php echo appEscape($urlRelatorioAcolhidos); ?>" class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:border-elo-teal hover:bg-teal-50/40 hover:text-elo-teal">
                                        <span class="inline-flex items-center gap-2"><i class="ph ph-file-pdf text-base" aria-hidden="true"></i>Relatórios de acolhidos</span>
                                        <i class="ph ph-caret-right" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </article>
                    </div>
                </section>
            </div>
        </main>
    </div>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
</body>
</html>
