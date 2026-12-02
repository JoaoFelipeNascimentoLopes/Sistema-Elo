<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('gestao-acolhidos.movimentacoes/saidas-temporarias');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/gestao-acolhidos/movimentacoes/saidas-temporarias.php';
$erro = '';
$resultado = is_scalar($_GET['resultado'] ?? null) ? (string) $_GET['resultado'] : '';
$idEtiquetaAuto = is_scalar($_GET['etiqueta'] ?? null) ? filter_var($_GET['etiqueta'], FILTER_VALIDATE_INT) : false;
$urlEtiquetaBase = $baseUrl . '/pages/gestao-acolhidos/movimentacoes/etiqueta-portaria.php';

$textoPost = static fn (string $k): string => is_scalar($_POST[$k] ?? null) ? trim((string) $_POST[$k]) : '';
$validarDateTimeLocal = static function (string $val): ?string {
    $val = trim($val);
    if ($val === '') {
        return null;
    }
    $norm = str_replace('T', ' ', $val);
    if (strlen($norm) === 16) {
        $norm .= ':00';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $norm);
    return $dt !== false && $dt->format('Y-m-d H:i:s') === $norm ? $norm : null;
};
$paraInputDateTime = static function (?string $sql): string {
    if ($sql === null || trim($sql) === '') {
        return '';
    }
    $ts = strtotime($sql);
    return $ts !== false ? date('Y-m-d\TH:i', $ts) : '';
};

$motivosValidos = [
    'Escola / Curso',
    'Trabalho',
    'Consulta / Exame Médico',
    'Audiência / Compromisso Legal',
    'Passeio / Visita Familiar',
    'Atividade Externa',
    'Evasão / Fuga',
    'Outro',
];
$statusValidos = ['Fora da casa', 'Retornou', 'Evasão', 'Cancelada'];

$saidaEdicao = null;
$formEnviado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acao = $textoPost('acao');

    try {
        if ($acao === 'salvar') {
            $formEnviado = true;
            $idSaida = filter_var($textoPost('idSaidaTemporaria') ?: '0', FILTER_VALIDATE_INT);
            $idAcolhimento = filter_var($textoPost('idAcolhimento'), FILTER_VALIDATE_INT);
            $motivo = $textoPost('motivoSaida');
            $destino = $textoPost('destino');
            $acompanhante = $textoPost('acompanhanteResponsavel');
            $telefone = $textoPost('telefoneContato');
            $saidaSql = $validarDateTimeLocal($textoPost('dataHoraSaida'));
            $prevRaw = $textoPost('previsaoRetorno');
            $prevSql = $prevRaw !== '' ? $validarDateTimeLocal($prevRaw) : null;
            $retRaw = $textoPost('dataHoraRetorno');
            $retSql = $retRaw !== '' ? $validarDateTimeLocal($retRaw) : null;
            $status = $textoPost('statusSaida');
            $obs = $textoPost('observacoes');

            $saidaEdicao = [
                'idSaidaTemporaria' => $idSaida ?: 0,
                'idAcolhimento' => $idAcolhimento ?: '',
                'motivoSaida' => $motivo,
                'destino' => $destino,
                'acompanhanteResponsavel' => $acompanhante,
                'telefoneContato' => $telefone,
                'dataHoraSaida' => $saidaSql ?? '',
                'previsaoRetorno' => $prevSql ?? '',
                'dataHoraRetorno' => $retSql ?? '',
                'statusSaida' => $status,
                'observacoes' => $obs,
            ];

            if ($idSaida === false || $idSaida < 0
                || !$idAcolhimento || $idAcolhimento < 1
                || !in_array($motivo, $motivosValidos, true)
                || $destino === '' || mb_strlen($destino, 'UTF-8') > 200
                || mb_strlen($acompanhante, 'UTF-8') > 150
                || mb_strlen($telefone, 'UTF-8') > 30
                || $saidaSql === null
                || ($prevRaw !== '' && $prevSql === null)
                || ($prevSql !== null && $prevSql < $saidaSql)
                || ($retRaw !== '' && $retSql === null)
                || ($retSql !== null && $retSql < $saidaSql)
                || !in_array($status, $statusValidos, true)
                || mb_strlen($obs, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Confira o acolhido, motivo, destino, horários e situação da saída.');
            }

            $stmtAdm = $pdo->prepare(
                'SELECT a.idAcolhimento, a.idAcolhido, a.dataSaida, ac.nomeCompleto
                 FROM tbAcolhimento a
                 INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
                 WHERE a.idAcolhimento = :id LIMIT 1'
            );
            $stmtAdm->execute(['id' => $idAcolhimento]);
            $adm = $stmtAdm->fetch(PDO::FETCH_ASSOC);
            if (!$adm || ($idSaida === 0 && $adm['dataSaida'] !== null)) {
                throw new InvalidArgumentException('Selecione um acolhido com acolhimento em andamento.');
            }
            $idAcolhido = (int) $adm['idAcolhido'];

            if ($motivo === 'Evasão / Fuga' && $status === 'Fora da casa') {
                $status = 'Evasão';
            }
            if ($status === 'Retornou' && $retSql === null) {
                $retSql = date('Y-m-d H:i:s');
            }
            if (in_array($status, ['Fora da casa', 'Evasão'], true)) {
                $retSql = null;
            }

            $params = [
                'idAcolhimento' => $idAcolhimento,
                'idAcolhido' => $idAcolhido,
                'motivoSaida' => $motivo,
                'destino' => $destino,
                'acompanhanteResponsavel' => $acompanhante !== '' ? $acompanhante : null,
                'telefoneContato' => $telefone !== '' ? $telefone : null,
                'dataHoraSaida' => $saidaSql,
                'previsaoRetorno' => $prevSql,
                'dataHoraRetorno' => $retSql,
                'statusSaida' => $status,
                'observacoes' => $obs !== '' ? $obs : null,
            ];

            if ($idSaida > 0) {
                $upd = $pdo->prepare(
                    'UPDATE tbSaidaTemporaria
                     SET idAcolhimento = :idAcolhimento, idAcolhido = :idAcolhido,
                         motivoSaida = :motivoSaida, destino = :destino,
                         acompanhanteResponsavel = :acompanhanteResponsavel, telefoneContato = :telefoneContato,
                         dataHoraSaida = :dataHoraSaida, previsaoRetorno = :previsaoRetorno,
                         dataHoraRetorno = :dataHoraRetorno, statusSaida = :statusSaida,
                         observacoes = :observacoes, idUsuarioAlteracao = :uid
                     WHERE idSaidaTemporaria = :id'
                );
                $upd->execute($params + ['uid' => (int) $usuarioAtual['idUsuario'], 'id' => $idSaida]);
                appRegistrarAuditoria('gestao-acolhidos', 'editar', 'Saída temporária atualizada: ' . (string) $adm['nomeCompleto'] . ' (' . $status . ').', 'tbSaidaTemporaria', $idSaida, ['status' => $status, 'motivo' => $motivo], $usuarioAtual);
                header('Location: ' . appTabUrl('saidas-temporarias.php?resultado=atualizada#pesquisa'));
                exit;
            }

            $ins = $pdo->prepare(
                'INSERT INTO tbSaidaTemporaria
                    (idAcolhimento, idAcolhido, motivoSaida, destino, acompanhanteResponsavel,
                     telefoneContato, dataHoraSaida, previsaoRetorno, dataHoraRetorno, statusSaida,
                     observacoes, idUsuarioCriacao)
                 VALUES
                    (:idAcolhimento, :idAcolhido, :motivoSaida, :destino, :acompanhanteResponsavel,
                     :telefoneContato, :dataHoraSaida, :previsaoRetorno, :dataHoraRetorno, :statusSaida,
                     :observacoes, :uid)'
            );
            $ins->execute($params + ['uid' => (int) $usuarioAtual['idUsuario']]);
            $novoId = (int) $pdo->lastInsertId();
            appRegistrarAuditoria('gestao-acolhidos', 'criar', 'Saída temporária registrada: ' . (string) $adm['nomeCompleto'] . ' → ' . $destino . ' (' . $status . ').', 'tbSaidaTemporaria', $novoId, ['status' => $status, 'motivo' => $motivo], $usuarioAtual);
            $qsEtiqueta = $status === 'Fora da casa' ? '&etiqueta=' . $novoId : '';
            header('Location: ' . appTabUrl('saidas-temporarias.php?resultado=criada' . $qsEtiqueta . '#pesquisa'));
            exit;
        }

        if ($acao === 'registrarRetorno') {
            $idSaida = filter_var($textoPost('idSaidaTemporaria'), FILTER_VALIDATE_INT);
            if (!$idSaida || $idSaida < 1) {
                throw new InvalidArgumentException('Saída temporária inválida.');
            }
            $upd = $pdo->prepare(
                "UPDATE tbSaidaTemporaria
                 SET dataHoraRetorno = CURRENT_TIMESTAMP, statusSaida = 'Retornou', idUsuarioAlteracao = :uid
                 WHERE idSaidaTemporaria = :id AND statusSaida IN ('Fora da casa', 'Evasão')"
            );
            $upd->execute(['uid' => (int) $usuarioAtual['idUsuario'], 'id' => $idSaida]);
            appRegistrarAuditoria('gestao-acolhidos', 'editar', 'Retorno de saída temporária registrado: #' . $idSaida . '.', 'tbSaidaTemporaria', $idSaida, null, $usuarioAtual);
            header('Location: ' . appTabUrl('saidas-temporarias.php?resultado=retorno#pesquisa'));
            exit;
        }

        if ($acao === 'excluir') {
            $idSaida = filter_var($textoPost('idSaidaTemporaria'), FILTER_VALIDATE_INT);
            if (!$idSaida || $idSaida < 1) {
                throw new InvalidArgumentException('Saída temporária inválida.');
            }
            $del = $pdo->prepare('DELETE FROM tbSaidaTemporaria WHERE idSaidaTemporaria = :id');
            $del->execute(['id' => $idSaida]);
            appRegistrarAuditoria('gestao-acolhidos', 'excluir', 'Saída temporária excluída: #' . $idSaida . '.', 'tbSaidaTemporaria', $idSaida, null, $usuarioAtual);
            header('Location: ' . appTabUrl('saidas-temporarias.php?resultado=excluida#pesquisa'));
            exit;
        }

        throw new InvalidArgumentException('Ação inválida.');
    } catch (InvalidArgumentException $e) {
        $erro = $e->getMessage();
    } catch (PDOException $e) {
        error_log('Falha em saídas temporárias: ' . $e->getMessage());
        $erro = 'Não foi possível salvar a saída temporária.';
    }
}

$idEditar = is_scalar($_GET['editar'] ?? null) ? filter_var($_GET['editar'], FILTER_VALIDATE_INT) : false;
if (!$formEnviado && $idEditar && $idEditar > 0) {
    $stmtEd = $pdo->prepare(
        'SELECT s.*, uc.nomeCompleto AS criadoPorNome, ua.nomeCompleto AS alteradoPorNome
         FROM tbSaidaTemporaria s
         INNER JOIN tbUsuario uc ON uc.idUsuario = s.idUsuarioCriacao
         LEFT JOIN tbUsuario ua ON ua.idUsuario = s.idUsuarioAlteracao
         WHERE s.idSaidaTemporaria = :id LIMIT 1'
    );
    $stmtEd->execute(['id' => $idEditar]);
    $saidaEdicao = $stmtEd->fetch(PDO::FETCH_ASSOC) ?: null;
}

$formatarAuditoria = static function ($id, $nome, $data): string {
    if ($id === null || $nome === null || $data === null) {
        return '—';
    }
    $ts = strtotime((string) $data);
    return $ts === false ? '—' : (int) $id . ' - ' . $nome . ' - ' . date('d/m/Y H:i', $ts);
};
$saidaCriadoPor = !empty($saidaEdicao['idUsuarioCriacao'])
    ? $formatarAuditoria($saidaEdicao['idUsuarioCriacao'], $saidaEdicao['criadoPorNome'] ?? null, $saidaEdicao['criadoEm'] ?? null)
    : (int) $usuarioAtual['idUsuario'] . ' - ' . $usuarioAtual['nomeCompleto'] . ' - ' . date('d/m/Y H:i');
$saidaAlteradoPor = !empty($saidaEdicao['idUsuarioAlteracao'])
    ? $formatarAuditoria($saidaEdicao['idUsuarioAlteracao'], $saidaEdicao['alteradoPorNome'] ?? null, $saidaEdicao['atualizadoEm'] ?? null)
    : '—';

$acolhimentosAtivos = $pdo->query(
    'SELECT a.idAcolhimento, a.idAcolhido, ac.nomeCompleto
     FROM tbAcolhimento a
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
     WHERE a.dataSaida IS NULL
     ORDER BY ac.nomeCompleto ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$saidas = $pdo->query(
    'SELECT s.*, ac.nomeCompleto AS nomeAcolhido, u.nomeCompleto AS criadoPor
     FROM tbSaidaTemporaria s
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = s.idAcolhido
     INNER JOIN tbUsuario u ON u.idUsuario = s.idUsuarioCriacao
     ORDER BY FIELD(s.statusSaida, \'Evasão\', \'Fora da casa\', \'Retornou\', \'Cancelada\'),
              s.dataHoraSaida DESC, s.idSaidaTemporaria DESC
     LIMIT 300'
)->fetchAll(PDO::FETCH_ASSOC);

$agoraTs = time();
$kpiFora = 0;
$kpiAtrasados = 0;
$kpiEvasao = 0;
$kpiMes = 0;
$mesYm = date('Y-m');
foreach ($saidas as $s) {
    if ($s['statusSaida'] === 'Fora da casa') {
        $kpiFora++;
        if (!empty($s['previsaoRetorno']) && strtotime((string) $s['previsaoRetorno']) < $agoraTs) {
            $kpiAtrasados++;
        }
    } elseif ($s['statusSaida'] === 'Evasão') {
        $kpiEvasao++;
    }
    if (str_starts_with((string) $s['dataHoraSaida'], $mesYm)) {
        $kpiMes++;
    }
}

$abaInicial = ($formEnviado || $saidaEdicao || ($_GET['aba'] ?? '') === 'manutencao') ? 'manutencao' : 'pesquisa';
$mensagens = [
    'criada' => 'Saída temporária registrada.',
    'atualizada' => 'Saída temporária atualizada.',
    'retorno' => 'Retorno do acolhido registrado com sucesso.',
    'excluida' => 'Registro de saída temporária excluído.',
];
$toastSuccess = $mensagens[$resultado] ?? '';
$toastError = $erro;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema Elo</title>
    <link rel="icon" type="image/png" href="<?php echo appEscape($baseUrl . '/assets/imgs/logo-elo.png'); ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script><script src="<?php echo appEscape($baseUrl . '/assets/js/tailwind-config.js'); ?>"></script><script src="https://unpkg.com/@phosphor-icons/web"></script>
</head>
<body class="flex h-screen flex-col overflow-hidden bg-gray-100 font-sans text-gray-800">
    <?php include __DIR__ . '/../../../components/gestao-acolhidos/navbar-gestaoacolhidos.php'; ?>
    <div class="flex min-h-0 flex-1 overflow-hidden">
        <?php include __DIR__ . '/../../../components/gestao-acolhidos/sidebar-gestaoacolhidos.php'; ?>
        <main class="min-w-0 flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Saídas Temporárias</h1>

            <!-- KPIs -->
            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Fora da casa agora</p>
                    <p class="mt-1 text-2xl font-bold text-amber-900"><?php echo $kpiFora; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiAtrasados > 0 ? 'border-rose-300 bg-rose-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiAtrasados > 0 ? 'text-rose-700' : 'text-slate-500'; ?>">Retorno atrasado</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiAtrasados > 0 ? 'text-rose-900' : 'text-slate-800'; ?>"><?php echo $kpiAtrasados; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiEvasao > 0 ? 'border-rose-300 bg-rose-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiEvasao > 0 ? 'text-rose-700' : 'text-slate-500'; ?>">Evasões em aberto</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiEvasao > 0 ? 'text-rose-900' : 'text-slate-800'; ?>"><?php echo $kpiEvasao; ?></p>
                </div>
                <div class="rounded-xl border border-teal-200 bg-teal-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Saídas no mês</p>
                    <p class="mt-1 text-2xl font-bold text-teal-900"><?php echo $kpiMes; ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold"><?php echo !empty($saidaEdicao['idSaidaTemporaria']) ? 'Alterar saída temporária' : 'Registrar saída temporária'; ?></h2>
                        <?php if (!empty($saidaEdicao['idSaidaTemporaria'])): ?>
                            <div class="flex items-center gap-3">
                                <?php if (($saidaEdicao['statusSaida'] ?? '') !== 'Cancelada'): ?>
                                    <button type="button" data-etiqueta-abrir="<?php echo (int) $saidaEdicao['idSaidaTemporaria']; ?>" class="inline-flex items-center gap-1.5 rounded border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100">
                                        <i class="ph ph-printer text-base" aria-hidden="true"></i> Etiqueta de identificação
                                    </button>
                                <?php endif; ?>
                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?aba=manutencao#manutencao')); ?>" class="text-sm font-medium text-elo-teal hover:underline">Nova saída</a>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!$acolhimentosAtivos && empty($saidaEdicao['idSaidaTemporaria'])): ?>
                        <p class="mb-4 rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">Não há acolhidos ativos no momento.</p>
                    <?php endif; ?>
                    <form method="post" class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="salvar">
                        <input type="hidden" name="idSaidaTemporaria" value="<?php echo (int) ($saidaEdicao['idSaidaTemporaria'] ?? 0); ?>">

                        <?php
                        $comboConfig = [
                            'id' => 'pesquisaAcolhimentoSaidaTemp',
                            'name' => 'idAcolhimento',
                            'label' => 'Acolhido ativo *',
                            'placeholder' => 'Pesquise ou selecione o acolhido...',
                            'required' => true,
                            'disabled' => !$acolhimentosAtivos,
                            'value' => (string) ($saidaEdicao['idAcolhimento'] ?? ''),
                            'options' => array_map(static fn (array $ac): array => [
                                'value' => (int) $ac['idAcolhimento'],
                                'label' => (string) $ac['nomeCompleto'],
                            ], $acolhimentosAtivos),
                        ];
                        include __DIR__ . '/../../../components/searchable-combobox.php';
                        ?>
                        <label class="text-sm font-medium text-gray-700">Motivo da saída *
                            <select name="motivoSaida" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                <?php foreach ($motivosValidos as $m): ?>
                                    <option value="<?php echo appEscape($m); ?>" <?php echo ($saidaEdicao['motivoSaida'] ?? 'Atividade Externa') === $m ? 'selected' : ''; ?>><?php echo appEscape($m); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="text-sm font-medium text-gray-700">Situação *
                            <select name="statusSaida" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                <?php foreach ($statusValidos as $st): ?>
                                    <option value="<?php echo appEscape($st); ?>" <?php echo ($saidaEdicao['statusSaida'] ?? 'Fora da casa') === $st ? 'selected' : ''; ?>><?php echo appEscape($st); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label class="text-sm font-medium text-gray-700 md:col-span-2">Destino / local *
                            <input name="destino" required maxlength="200" placeholder="Ex.: UBS Central, Escola Estadual, Residência da avó materna..." value="<?php echo appEscape((string) ($saidaEdicao['destino'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Acompanhante / responsável
                            <input name="acompanhanteResponsavel" maxlength="150" placeholder="Quem acompanha ou se responsabiliza" value="<?php echo appEscape((string) ($saidaEdicao['acompanhanteResponsavel'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Telefone de contato
                            <input name="telefoneContato" maxlength="30" value="<?php echo appEscape((string) ($saidaEdicao['telefoneContato'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Data e hora de saída *
                            <input type="datetime-local" name="dataHoraSaida" required value="<?php echo appEscape($paraInputDateTime($saidaEdicao['dataHoraSaida'] ?? date('Y-m-d H:i:s'))); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Previsão de retorno
                            <input type="datetime-local" name="previsaoRetorno" value="<?php echo appEscape($paraInputDateTime($saidaEdicao['previsaoRetorno'] ?? null)); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Data e hora do retorno efetivo
                            <input type="datetime-local" name="dataHoraRetorno" value="<?php echo appEscape($paraInputDateTime($saidaEdicao['dataHoraRetorno'] ?? null)); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700 md:col-span-2 lg:col-span-3">Observações
                            <textarea name="observacoes" maxlength="500" rows="2" class="mt-1 w-full rounded border border-gray-300 px-3 py-2"><?php echo appEscape((string) ($saidaEdicao['observacoes'] ?? '')); ?></textarea>
                        </label>
                        <div class="grid gap-4 md:col-span-2 md:grid-cols-2 lg:col-span-3">
                            <label class="text-sm font-medium text-gray-700">Criado por
                                <input type="text" value="<?php echo appEscape($saidaCriadoPor); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                            </label>
                            <label class="text-sm font-medium text-gray-700">Alterado por
                                <input type="text" value="<?php echo appEscape($saidaAlteradoPor); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                            </label>
                        </div>
                        <div class="flex justify-end gap-2 md:col-span-2 lg:col-span-3">
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '#pesquisa')); ?>" class="rounded border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</a>
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                                <i class="ph ph-floppy-disk text-lg" aria-hidden="true"></i> Salvar saída
                            </button>
                        </div>
                    </form>
                </section>
            </section>

            <!-- ABA PESQUISA -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Controle de saídas temporárias</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaSaidas" type="search" placeholder="Pesquisar acolhido, destino, motivo..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Registrar saída</button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1120px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr><th class="p-3">Acolhido</th><th class="p-3">Motivo / Destino</th><th class="p-3">Acompanhante</th><th class="p-3">Saída</th><th class="p-3">Previsão / Retorno</th><th class="p-3">Situação</th><th class="p-3">Ações</th></tr>
                            </thead>
                            <tbody id="listaSaidas">
                                <?php foreach ($saidas as $s): ?>
                                    <?php
                                    $atrasado = $s['statusSaida'] === 'Fora da casa'
                                        && !empty($s['previsaoRetorno'])
                                        && strtotime((string) $s['previsaoRetorno']) < $agoraTs;
                                    $badgeCls = $s['statusSaida'] === 'Retornou'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : ($s['statusSaida'] === 'Evasão' || $atrasado
                                            ? 'bg-rose-100 text-rose-800'
                                            : ($s['statusSaida'] === 'Fora da casa' ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-700'));
                                    ?>
                                    <tr class="border-b hover:bg-gray-50">
                                        <td class="p-3 font-medium text-gray-800"><?php echo appEscape((string) $s['nomeAcolhido']); ?><span class="block text-xs font-normal text-gray-500">Acolhimento #<?php echo (int) $s['idAcolhimento']; ?></span></td>
                                        <td class="p-3">
                                            <p class="font-medium text-gray-800"><?php echo appEscape((string) $s['motivoSaida']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo appEscape((string) $s['destino']); ?></p>
                                        </td>
                                        <td class="p-3 text-xs text-gray-600">
                                            <p><?php echo appEscape((string) ($s['acompanhanteResponsavel'] ?: '—')); ?></p>
                                            <?php if (!empty($s['telefoneContato'])): ?><p class="text-gray-400"><?php echo appEscape((string) $s['telefoneContato']); ?></p><?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap p-3"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $s['dataHoraSaida']))); ?></td>
                                        <td class="whitespace-nowrap p-3 text-xs">
                                            <p class="text-gray-500">Prev.: <?php echo !empty($s['previsaoRetorno']) ? appEscape(date('d/m/Y H:i', strtotime((string) $s['previsaoRetorno']))) : '—'; ?></p>
                                            <?php if (!empty($s['dataHoraRetorno'])): ?>
                                                <p class="font-medium text-emerald-700">Ret.: <?php echo appEscape(date('d/m/Y H:i', strtotime((string) $s['dataHoraRetorno']))); ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?php echo $badgeCls; ?>">
                                                <?php echo $atrasado ? 'Atrasado (Fora)' : appEscape((string) $s['statusSaida']); ?>
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-2">
                                                <?php if (in_array($s['statusSaida'], ['Fora da casa', 'Evasão'], true)): ?>
                                                    <form method="post" data-confirm="Confirmar retorno deste acolhido à casa agora?">
                                                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                        <input type="hidden" name="acao" value="registrarRetorno">
                                                        <input type="hidden" name="idSaidaTemporaria" value="<?php echo (int) $s['idSaidaTemporaria']; ?>">
                                                        <button type="submit" class="inline-flex items-center gap-1 rounded border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100">
                                                            <i class="ph ph-check-circle text-base" aria-hidden="true"></i> Retornou
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($s['statusSaida'] !== 'Cancelada'): ?>
                                                    <button type="button" data-etiqueta-abrir="<?php echo (int) $s['idSaidaTemporaria']; ?>" class="inline-flex items-center gap-1 rounded border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100" title="Imprimir etiqueta de identificação de emergência">
                                                        <i class="ph ph-printer text-base" aria-hidden="true"></i> Etiqueta
                                                    </button>
                                                <?php endif; ?>
                                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . (int) $s['idSaidaTemporaria'] . '#manutencao')); ?>" class="inline-flex h-8 w-8 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/10" aria-label="Editar saída"><i class="ph ph-pencil-simple text-base" aria-hidden="true"></i></a>
                                                <form method="post" data-confirm="Excluir este registro de saída temporária?">
                                                    <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                    <input type="hidden" name="acao" value="excluir">
                                                    <input type="hidden" name="idSaidaTemporaria" value="<?php echo (int) $s['idSaidaTemporaria']; ?>">
                                                    <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50" aria-label="Excluir saída"><i class="ph ph-trash text-base" aria-hidden="true"></i></button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$saidas): ?>
                                    <tr><td colspan="7" class="p-8 text-center text-gray-500">Nenhuma saída temporária registrada até o momento.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        </main>
    </div>
    <!-- Modal de Etiqueta Térmica de Identificação (Saída Temporária) -->
    <div id="modalEtiquetaPortaria" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4" role="dialog" aria-modal="true" aria-labelledby="tituloModalEtiqueta">
        <div class="flex w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3.5">
                <div class="flex items-center gap-2">
                    <i class="ph ph-first-aid-kit text-xl text-elo-teal" aria-hidden="true"></i>
                    <h2 id="tituloModalEtiqueta" class="text-base font-bold text-gray-800">Etiqueta Térmica — Identificação de Saída</h2>
                </div>
                <div class="flex items-center gap-2">
                    <label class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-600">
                        Tamanho:
                        <select id="selectTamanhoEtiqueta" class="rounded border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-800">
                            <option value="80x50">80 × 50 mm (Adesivo padrão)</option>
                            <option value="100x60">100 × 60 mm (Etiqueta grande)</option>
                            <option value="58x40">58 × 40 mm (Compacta 58mm)</option>
                            <option value="80x80">80 × 80 mm (Bobina 80mm)</option>
                        </select>
                    </label>
                    <button type="button" id="btnFecharEtiqueta" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100" aria-label="Fechar">
                        <i class="ph ph-x text-lg" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <div class="bg-slate-200">
                <iframe id="iframeEtiquetaPortaria" title="Pré-visualização da etiqueta de identificação" class="h-[340px] w-full border-0"></iframe>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t bg-gray-50 px-5 py-3">
                <p class="text-xs text-gray-500">Na impressão térmica, mantenha <strong>Margens: Nenhuma</strong> e <strong>Escala: 100%</strong>.</p>
                <div class="flex items-center gap-2">
                    <a id="linkPdfEtiqueta" href="#" class="inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-100">
                        <i class="ph ph-file-pdf text-base text-rose-600" aria-hidden="true"></i> Baixar PDF
                    </a>
                    <button type="button" id="btnImprimirEtiqueta" class="inline-flex items-center gap-1.5 rounded bg-elo-teal px-4 py-2 text-xs font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-printer text-base" aria-hidden="true"></i> Imprimir etiqueta
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../../../components/toast.php'; ?>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/searchable-combobox.js?v=' . filemtime(__DIR__ . '/../../../assets/js/searchable-combobox.js')); ?>"></script>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
    <script>
        (() => {
            const modalEtq = document.getElementById('modalEtiquetaPortaria');
            const iframeEtq = document.getElementById('iframeEtiquetaPortaria');
            const selTam = document.getElementById('selectTamanhoEtiqueta');
            const linkPdf = document.getElementById('linkPdfEtiqueta');
            const btnImprimir = document.getElementById('btnImprimirEtiqueta');
            const btnFechar = document.getElementById('btnFecharEtiqueta');
            const urlEtqBase = <?php echo json_encode($urlEtiquetaBase, JSON_THROW_ON_ERROR); ?>;
            const tabTokenEtq = <?php echo json_encode((string) (appCurrentTabToken() ?? ''), JSON_THROW_ON_ERROR); ?>;
            const idAutoEtq = <?php echo (int) ($idEtiquetaAuto ?: 0); ?>;
            let etiquetaIdAtual = 0;

            const montarUrlEtiqueta = (id, tam, formatoPdf) => {
                const p = new URLSearchParams();
                p.set('tipo', 'saida');
                p.set('id', String(id));
                p.set('tam', tam);
                if (formatoPdf) {
                    p.set('formato', 'pdf');
                    p.set('download', '1');
                }
                if (tabTokenEtq) p.set('tabToken', tabTokenEtq);
                return urlEtqBase + '?' + p.toString();
            };

            const atualizarPreviewEtiqueta = () => {
                if (!etiquetaIdAtual || !iframeEtq || !selTam) return;
                const tam = selTam.value || '80x50';
                try { localStorage.setItem('elo_etiqueta_tamanho', tam); } catch {}
                iframeEtq.src = montarUrlEtiqueta(etiquetaIdAtual, tam, false);
                if (linkPdf) linkPdf.href = montarUrlEtiqueta(etiquetaIdAtual, tam, true);
            };

            const abrirModalEtiqueta = (id) => {
                if (!modalEtq || !id) return;
                etiquetaIdAtual = id;
                if (selTam) {
                    try {
                        const salvo = localStorage.getItem('elo_etiqueta_tamanho');
                        if (salvo && Array.from(selTam.options).some((o) => o.value === salvo)) {
                            selTam.value = salvo;
                        }
                    } catch {}
                }
                atualizarPreviewEtiqueta();
                modalEtq.classList.remove('hidden');
                modalEtq.classList.add('flex');
            };

            const fecharModalEtiqueta = () => {
                if (!modalEtq) return;
                modalEtq.classList.add('hidden');
                modalEtq.classList.remove('flex');
                if (iframeEtq) iframeEtq.src = 'about:blank';
            };

            document.querySelectorAll('[data-etiqueta-abrir]').forEach((btn) => {
                btn.addEventListener('click', () => abrirModalEtiqueta(Number(btn.dataset.etiquetaAbrir || 0)));
            });
            selTam?.addEventListener('change', atualizarPreviewEtiqueta);
            btnFechar?.addEventListener('click', fecharModalEtiqueta);
            modalEtq?.addEventListener('click', (e) => { if (e.target === modalEtq) fecharModalEtiqueta(); });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && modalEtq && !modalEtq.classList.contains('hidden')) fecharModalEtiqueta();
            });
            btnImprimir?.addEventListener('click', () => {
                if (iframeEtq?.contentWindow) {
                    iframeEtq.contentWindow.focus();
                    iframeEtq.contentWindow.print();
                }
            });

            if (idAutoEtq > 0) {
                abrirModalEtiqueta(idAutoEtq);
                try {
                    const u = new URL(window.location.href);
                    u.searchParams.delete('etiqueta');
                    window.history.replaceState({}, '', u.toString());
                } catch {}
            }
        })();
    </script>
</body>
</html>
