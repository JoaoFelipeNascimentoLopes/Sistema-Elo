<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.movimentacoes/lista-reposicao');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/estoque/movimentacoes/lista-reposicao.php';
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
    return $num <= 0 ? null : round($num, 3);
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
$formatarCnpj = static function (?string $cnpj): string {
    $d = preg_replace('/\D+/', '', (string) ($cnpj ?? '')) ?? '';
    return strlen($d) === 14
        ? substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2)
        : trim((string) ($cnpj ?? ''));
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
        throw new InvalidArgumentException('Data e hora da solicitação inválidas.');
    }
    return $v;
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
$cidadeUf = trim(implode('/', array_filter([
    trim((string) ($instituicao['cidade'] ?? '')),
    trim((string) ($instituicao['uf'] ?? '')),
])));

$modalidadesValidas = ['Pedido de Compra', 'Campanha de Doação', 'Compra e Doação'];
$statusValidos = ['Aberta', 'Em andamento', 'Atendida', 'Cancelada'];

// Impressão / Exportação PDF oficial de uma Lista de Reposição salva no banco (GET ?imprimir=ID ou ?pdf=ID)
$idImprimir = is_scalar($_GET['imprimir'] ?? null) ? filter_var($_GET['imprimir'], FILTER_VALIDATE_INT) : false;
$idPdf = is_scalar($_GET['pdf'] ?? null) ? filter_var($_GET['pdf'], FILTER_VALIDATE_INT) : false;
if (($idImprimir && $idImprimir > 0) || ($idPdf && $idPdf > 0)) {
    $idDoc = $idPdf ?: $idImprimir;
    $modoPdf = (bool) ($idPdf && $idPdf > 0);

    $stDoc = $pdo->prepare(
        'SELECT lr.*, uc.nomeCompleto AS criadoPorNome, ua.nomeCompleto AS alteradoPorNome
         FROM tbListaReposicao lr
         INNER JOIN tbUsuario uc ON uc.idUsuario = lr.idUsuarioCriacao
         LEFT JOIN tbUsuario ua ON ua.idUsuario = lr.idUsuarioAlteracao
         WHERE lr.idListaReposicao = :id
         LIMIT 1'
    );
    $stDoc->execute(['id' => $idDoc]);
    $docLista = $stDoc->fetch(PDO::FETCH_ASSOC);
    if (!$docLista) {
        http_response_code(404);
        exit('Lista de reposição não encontrada.');
    }

    $stIts = $pdo->prepare(
        'SELECT lri.*, i.nomeItem, i.dosagemConcentracao, i.marcaLaboratorio, i.unidadeMedida,
                i.quantidadeAtual AS saldoHoje, c.nomeCategoria
         FROM tbListaReposicaoItem lri
         INNER JOIN tbItemEstoque i ON i.idItemEstoque = lri.idItemEstoque
         INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
         WHERE lri.idListaReposicao = :id
         ORDER BY FIELD(lri.prioridade, \'Urgente\', \'Normal\'), c.nomeCategoria ASC, i.nomeItem ASC'
    );
    $stIts->execute(['id' => $idDoc]);
    $itensDoc = $stIts->fetchAll(PDO::FETCH_ASSOC);

    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="pt-br">
    <head>
        <meta charset="UTF-8">
        <title>Lista de Reposição #<?php echo (int) $docLista['idListaReposicao']; ?></title>
        <style>
            @page { size: A4 portrait; margin: 12mm; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 8.5pt; color: #1f2937; margin: 0; <?php echo !$modoPdf ? 'padding: 16px; background: #f3f4f6;' : ''; ?> }
            <?php if (!$modoPdf): ?>
            .sheet { max-width: 780px; margin: 0 auto; background: #fff; border: 1px solid #d1d5db; padding: 24px; }
            <?php endif; ?>
            .head { border-bottom: 2px solid #007c89; padding-bottom: 4mm; margin-bottom: 4mm; }
            .head-tbl { width: 100%; border-collapse: collapse; }
            .head-tbl td { vertical-align: top; }
            .kicker { font-size: 6.8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: #007c89; margin: 0 0 1mm; }
            h1 { font-size: 13.5pt; margin: 0 0 1mm; text-transform: uppercase; color: #111827; }
            .sub { font-size: 7.5pt; color: #4b5563; margin: 0; }
            .meta { text-align: right; font-size: 7.2pt; color: #4b5563; line-height: 1.5; }
            .obs { border: 1px solid #cbd5e1; background: #f8fafc; padding: 2.5mm 3mm; margin-bottom: 4mm; font-size: 7.8pt; line-height: 1.45; }
            table.data { width: 100%; border-collapse: collapse; font-size: 7.6pt; }
            table.data th { background: #1e293b; color: #fff; text-align: left; padding: 1.8mm 2mm; border: 1px solid #1e293b; }
            table.data td { padding: 1.8mm 2mm; border: 1px solid #cbd5e1; vertical-align: top; }
            table.data tr.zebra td { background: #f8fafc; }
            .num { text-align: right; white-space: nowrap; }
            .center { text-align: center; }
            .badge { display: inline-block; padding: 0.5mm 1.8mm; border-radius: 8px; font-size: 6.5pt; font-weight: bold; }
            .b-urg { background: #ffe4e6; color: #9f1239; }
            .b-nor { background: #e0f2fe; color: #075985; }
            .chk { display: inline-block; width: 3.5mm; height: 3.5mm; border: 1px solid #475569; }
            .signs { width: 100%; border-collapse: collapse; margin-top: 12mm; page-break-inside: avoid; }
            .signs td { width: 50%; text-align: center; padding: 0 10mm; font-size: 7.5pt; color: #4b5563; }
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
                            <p class="kicker">Sistema Elo · Módulo Estoque · <?php echo appEscape((string) $docLista['modalidade']); ?></p>
                            <h1>Lista #<?php echo (int) $docLista['idListaReposicao']; ?> — <?php echo appEscape((string) $docLista['tituloLista']); ?></h1>
                            <p class="sub">
                                <strong><?php echo appEscape($nomeInstituicao); ?></strong>
                                <?php if ($cnpjInstituicao !== ''): ?> · CNPJ <?php echo appEscape($cnpjInstituicao); ?><?php endif; ?>
                                <?php if ($cidadeUf !== ''): ?> · <?php echo appEscape($cidadeUf); ?><?php endif; ?>
                            </p>
                        </td>
                        <td class="meta" style="width: 35%;">
                            <div><strong>Data do pedido:</strong> <?php echo appEscape(date('d/m/Y H:i', strtotime((string) $docLista['dataSolicitacao']))); ?></div>
                            <div><strong>Situação:</strong> <?php echo appEscape((string) $docLista['statusLista']); ?></div>
                            <div><strong>Total de itens:</strong> <?php echo count($itensDoc); ?></div>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="obs">
                <div><strong>Solicitado por:</strong> <?php echo appEscape($formatarAuditoria($docLista['idUsuarioCriacao'], $docLista['criadoPorNome'], $docLista['criadoEm'])); ?></div>
                <?php if (!empty($docLista['observacoes'])): ?>
                    <div><strong>Observações / Instruções:</strong> <?php echo appEscape((string) $docLista['observacoes']); ?></div>
                <?php endif; ?>
            </div>

            <table class="data">
                <thead>
                    <tr>
                        <th class="center" style="width: 5%;">Ok</th>
                        <th style="width: 36%;">Item / Especificação</th>
                        <th style="width: 17%;">Categoria</th>
                        <th class="num" style="width: 14%;">Saldo no pedido</th>
                        <th class="num" style="width: 16%;">Qtd. solicitada</th>
                        <th class="center" style="width: 12%;">Prioridade</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $idx = 0; foreach ($itensDoc as $ip): ?>
                        <tr class="<?php echo $idx++ % 2 === 1 ? 'zebra' : ''; ?>">
                            <td class="center"><span class="chk"></span></td>
                            <td>
                                <strong><?php echo appEscape((string) $ip['nomeItem']); ?></strong>
                                <?php if (!empty($ip['dosagemConcentracao'])): ?> (<?php echo appEscape((string) $ip['dosagemConcentracao']); ?>)<?php endif; ?>
                                <?php if (!empty($ip['marcaLaboratorio'])): ?>
                                    <div style="font-size: 6.7pt; color: #64748b;">Ref.: <?php echo appEscape((string) $ip['marcaLaboratorio']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo appEscape((string) $ip['nomeCategoria']); ?></td>
                            <td class="num"><?php echo appEscape($formatarQtd($ip['saldoNoMomento']) . ' ' . $ip['unidadeMedida']); ?></td>
                            <td class="num"><strong><?php echo appEscape($formatarQtd($ip['quantidadeSolicitada']) . ' ' . $ip['unidadeSolicitada']); ?></strong></td>
                            <td class="center">
                                <span class="badge <?php echo $ip['prioridade'] === 'Urgente' ? 'b-urg' : 'b-nor'; ?>">
                                    <?php echo appEscape((string) $ip['prioridade']); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <table class="signs">
                <tr>
                    <td><div class="sign-line">Solicitante / Estoque<br><?php echo appEscape((string) $docLista['criadoPorNome']); ?></div></td>
                    <td><div class="sign-line">Aprovação / Coordenação<br>Data: ____/____/________</div></td>
                </tr>
            </table>
        </div>
    </body>
    </html>
    <?php
    $htmlDoc = (string) ob_get_clean();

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
        $dompdf->loadHtml($htmlDoc, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream('lista-reposicao-' . $idDoc . '-' . date('Ymd') . '.pdf', ['Attachment' => true]);
        exit;
    }

    echo $htmlDoc;
    exit;
}

$formEnviado = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acao = $textoPost('acao');

    try {
        if ($acao === 'salvar') {
            $formEnviado = true;
            $tituloLista = $textoPost('tituloLista');
            $modalidade = $textoPost('finalidadeLista');
            $dataSolicitacao = $validarDataHoraSql($textoPost('dataSolicitacao'));
            $obsLista = $textoPost('obsLista');

            if ($tituloLista === '' || mb_strlen($tituloLista, 'UTF-8') > 150) {
                throw new InvalidArgumentException('Informe o título da lista de reposição (até 150 caracteres).');
            }
            if (!in_array($modalidade, $modalidadesValidas, true)) {
                throw new InvalidArgumentException('Modalidade inválida.');
            }
            if (mb_strlen($obsLista, 'UTF-8') > 500) {
                throw new InvalidArgumentException('As observações devem ter até 500 caracteres.');
            }

            $selecionados = is_array($_POST['selecionado'] ?? null) ? $_POST['selecionado'] : [];
            $qtdsSolic = is_array($_POST['qtdSolicitada'] ?? null) ? $_POST['qtdSolicitada'] : [];
            $unsSolic = is_array($_POST['unSolicitada'] ?? null) ? $_POST['unSolicitada'] : [];
            $prioridades = is_array($_POST['prioridade'] ?? null) ? $_POST['prioridade'] : [];

            $idsSel = [];
            foreach ($selecionados as $rawId) {
                $parsed = is_scalar($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT) : false;
                if ($parsed && $parsed > 0 && !in_array((int) $parsed, $idsSel, true)) {
                    $idsSel[] = (int) $parsed;
                }
            }
            if (!$idsSel) {
                throw new InvalidArgumentException('Selecione pelo menos um item para salvar a lista de reposição.');
            }

            $ph = implode(',', array_fill(0, count($idsSel), '?'));
            $stCheck = $pdo->prepare(
                "SELECT idItemEstoque, nomeItem, unidadeMedida, quantidadeAtual, quantidadeMinima
                 FROM tbItemEstoque
                 WHERE idItemEstoque IN ($ph)"
            );
            $stCheck->execute($idsSel);
            $itensDb = [];
            foreach ($stCheck->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $itensDb[(int) $r['idItemEstoque']] = $r;
            }

            $linhasSalvar = [];
            foreach ($idsSel as $idIt) {
                if (!isset($itensDb[$idIt])) {
                    continue;
                }
                $key = (string) $idIt;
                $qtdVal = $parseDecimal(is_scalar($qtdsSolic[$key] ?? null) ? (string) $qtdsSolic[$key] : '');
                if ($qtdVal === null) {
                    throw new InvalidArgumentException('Informe uma quantidade válida (maior que zero) para "' . $itensDb[$idIt]['nomeItem'] . '".');
                }
                $unVal = is_scalar($unsSolic[$key] ?? null) ? trim((string) $unsSolic[$key]) : '';
                if ($unVal === '') {
                    $unVal = (string) $itensDb[$idIt]['unidadeMedida'];
                }
                if (mb_strlen($unVal, 'UTF-8') > 30) {
                    throw new InvalidArgumentException('Unidade solicitada muito longa para "' . $itensDb[$idIt]['nomeItem'] . '".');
                }
                $prio = (is_scalar($prioridades[$key] ?? null) && (string) $prioridades[$key] === 'Urgente') ? 'Urgente' : 'Normal';
                $linhasSalvar[] = [
                    'idItemEstoque' => $idIt,
                    'saldoNoMomento' => (float) $itensDb[$idIt]['quantidadeAtual'],
                    'minimoNoMomento' => (float) $itensDb[$idIt]['quantidadeMinima'],
                    'quantidadeSolicitada' => $qtdVal,
                    'unidadeSolicitada' => $unVal,
                    'prioridade' => $prio,
                ];
            }
            if (!$linhasSalvar) {
                throw new InvalidArgumentException('Nenhum item válido foi encontrado para a lista.');
            }

            $pdo->beginTransaction();
            $insLista = $pdo->prepare(
                'INSERT INTO tbListaReposicao
                    (tituloLista, modalidade, statusLista, dataSolicitacao, observacoes, idUsuarioCriacao)
                 VALUES
                    (:titulo, :mod, \'Aberta\', :data, :obs, :uid)'
            );
            $insLista->execute([
                'titulo' => $tituloLista,
                'mod' => $modalidade,
                'data' => $dataSolicitacao,
                'obs' => $obsLista !== '' ? $obsLista : null,
                'uid' => (int) $usuarioAtual['idUsuario'],
            ]);
            $idLista = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare(
                'INSERT INTO tbListaReposicaoItem
                    (idListaReposicao, idItemEstoque, saldoNoMomento, minimoNoMomento,
                     quantidadeSolicitada, unidadeSolicitada, prioridade)
                 VALUES
                    (:lista, :item, :saldo, :min, :qtd, :un, :prio)'
            );
            foreach ($linhasSalvar as $ln) {
                $insItem->execute([
                    'lista' => $idLista,
                    'item' => $ln['idItemEstoque'],
                    'saldo' => $ln['saldoNoMomento'],
                    'min' => $ln['minimoNoMomento'],
                    'qtd' => $ln['quantidadeSolicitada'],
                    'un' => $ln['unidadeSolicitada'],
                    'prio' => $ln['prioridade'],
                ]);
            }
            $pdo->commit();

            appRegistrarAuditoria(
                'estoque',
                'criar',
                'Lista de reposição #' . $idLista . ' (' . $tituloLista . ') salva com ' . count($linhasSalvar) . ' item(ns).',
                'tbListaReposicao',
                $idLista,
                ['modalidade' => $modalidade, 'itens' => count($linhasSalvar)],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('lista-reposicao.php?resultado=criada#pesquisa'));
            exit;
        }

        if ($acao === 'alterarStatus') {
            $idLista = filter_var($textoPost('idListaReposicao'), FILTER_VALIDATE_INT);
            $novoStatus = $textoPost('statusLista');
            if (!$idLista || $idLista < 1 || !in_array($novoStatus, $statusValidos, true)) {
                throw new InvalidArgumentException('Dados inválidos para atualizar o status da lista.');
            }
            $upd = $pdo->prepare(
                'UPDATE tbListaReposicao
                 SET statusLista = :st, idUsuarioAlteracao = :uid
                 WHERE idListaReposicao = :id'
            );
            $upd->execute([
                'st' => $novoStatus,
                'uid' => (int) $usuarioAtual['idUsuario'],
                'id' => $idLista,
            ]);
            appRegistrarAuditoria(
                'estoque',
                'editar',
                'Status da lista de reposição #' . $idLista . ' alterado para "' . $novoStatus . '".',
                'tbListaReposicao',
                $idLista,
                ['status' => $novoStatus],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('lista-reposicao.php?resultado=status#pesquisa'));
            exit;
        }

        if ($acao === 'excluir') {
            $idLista = filter_var($textoPost('idListaReposicao'), FILTER_VALIDATE_INT);
            if (!$idLista || $idLista < 1) {
                throw new InvalidArgumentException('Lista inválida.');
            }
            $stT = $pdo->prepare('SELECT tituloLista FROM tbListaReposicao WHERE idListaReposicao = :id LIMIT 1');
            $stT->execute(['id' => $idLista]);
            $titEx = $stT->fetchColumn();
            if ($titEx === false) {
                throw new InvalidArgumentException('Lista não encontrada.');
            }
            $del = $pdo->prepare('DELETE FROM tbListaReposicao WHERE idListaReposicao = :id');
            $del->execute(['id' => $idLista]);
            appRegistrarAuditoria(
                'estoque',
                'excluir',
                'Lista de reposição #' . $idLista . ' (' . $titEx . ') excluída.',
                'tbListaReposicao',
                $idLista,
                null,
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('lista-reposicao.php?resultado=excluida#pesquisa'));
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
        error_log('Falha em lista de reposição: ' . $e->getMessage());
        $erro = 'Não foi possível concluir a operação na lista de reposição.';
    }
}

$categorias = $pdo->query('SELECT idCategoriaEstoque, nomeCategoria, tipoCategoria FROM tbCategoriaEstoque WHERE ativo = 1 ORDER BY nomeCategoria ASC')->fetchAll(PDO::FETCH_ASSOC);
$locais = $pdo->query('SELECT idLocalEstoque, nomeLocal, tipoLocal FROM tbLocalEstoque WHERE ativo = 1 ORDER BY nomeLocal ASC')->fetchAll(PDO::FETCH_ASSOC);
$tiposCategoria = ['Insumo Geral', 'Medicamento', 'Alimento', 'Higiene / Limpeza', 'Vestuário / Enxoval', 'Material de Enfermagem'];

$filtroCategoria = is_scalar($_GET['categoria'] ?? null) ? (int) $_GET['categoria'] : 0;
$filtroTipo = is_scalar($_GET['tipo'] ?? null) ? trim((string) $_GET['tipo']) : '';
if ($filtroTipo !== '' && !in_array($filtroTipo, $tiposCategoria, true)) {
    $filtroTipo = '';
}
$filtroLocal = is_scalar($_GET['local'] ?? null) ? (int) $_GET['local'] : 0;
$escopo = is_scalar($_GET['escopo'] ?? null) ? trim((string) $_GET['escopo']) : 'criticos_validade';
if (!in_array($escopo, ['criticos', 'criticos_validade', 'todos'], true)) {
    $escopo = 'criticos_validade';
}

$where = ['i.ativo = 1'];
$params = [];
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

$st = $pdo->prepare(
    'SELECT i.*,
            c.nomeCategoria, c.tipoCategoria,
            COALESCE(l.nomeLocal, \'Sem local padrão\') AS nomeLocal,
            (SELECT COALESCE(SUM(lt.quantidadeAtual), 0)
             FROM tbLoteEstoque lt
             WHERE lt.idItemEstoque = i.idItemEstoque
               AND lt.quantidadeAtual > 0
               AND lt.dataValidade IS NOT NULL
               AND lt.dataValidade <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS qtdVencendo30d,
            (SELECT MIN(lt2.dataValidade)
             FROM tbLoteEstoque lt2
             WHERE lt2.idItemEstoque = i.idItemEstoque
               AND lt2.quantidadeAtual > 0
               AND lt2.dataValidade IS NOT NULL) AS proximaValidade
     FROM tbItemEstoque i
     INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
     LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = i.idLocalPadrao
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY (i.quantidadeAtual <= 0) DESC,
              (i.quantidadeMinima > 0 AND i.quantidadeAtual <= i.quantidadeMinima) DESC,
              c.nomeCategoria ASC, i.nomeItem ASC'
);
$st->execute($params);
$todosItens = $st->fetchAll(PDO::FETCH_ASSOC);

$kpiZerados = 0;
$kpiAbaixo = 0;
$itensLista = [];
foreach ($todosItens as $it) {
    $atual = (float) $it['quantidadeAtual'];
    $min = (float) $it['quantidadeMinima'];
    $venc30 = (float) ($it['qtdVencendo30d'] ?? 0);
    $zerado = $atual <= 0.0001;
    $abaixo = !$zerado && $min > 0 && $atual <= $min;
    $temVencendo = $venc30 > 0.0001;

    if ($zerado) {
        $kpiZerados++;
    } elseif ($abaixo) {
        $kpiAbaixo++;
    }

    $incluir = match ($escopo) {
        'criticos' => $zerado || $abaixo,
        'criticos_validade' => $zerado || $abaixo || $temVencendo,
        default => true,
    };
    if (!$incluir) {
        continue;
    }

    $deficit = $min > 0 ? max(0.0, round($min - $atual, 3)) : ($zerado ? 1.0 : 0.0);
    if ($temVencendo && $deficit <= 0) {
        $deficit = $venc30;
    }

    $emb = trim((string) ($it['unidadeEmbalagem'] ?? ''));
    $fator = (float) ($it['fatorConversao'] ?? 1);
    $unBase = (string) $it['unidadeMedida'];
    if ($emb !== '' && $fator > 1.0001) {
        $qtdSugerida = $deficit > 0 ? (float) ceil($deficit / $fator) : 1.0;
        $unSugerida = $emb;
    } else {
        $qtdSugerida = $deficit > 0 ? $deficit : 1.0;
        $unSugerida = $unBase;
    }

    $itensLista[] = $it + [
        'atualFloat' => $atual,
        'minFloat' => $min,
        'zerado' => $zerado,
        'abaixo' => $abaixo,
        'temVencendo' => $temVencendo,
        'qtdSugerida' => $qtdSugerida,
        'unSugerida' => $unSugerida,
        'prioridadePadrao' => ($zerado || $temVencendo) ? 'Urgente' : 'Normal',
        'preSelecionado' => $zerado || $abaixo || $temVencendo,
    ];
}

// Histórico de listas salvas
$listasSalvas = $pdo->query(
    'SELECT lr.*,
            uc.nomeCompleto AS criadoPorNome,
            ua.nomeCompleto AS alteradoPorNome,
            (SELECT COUNT(*) FROM tbListaReposicaoItem lri WHERE lri.idListaReposicao = lr.idListaReposicao) AS totalItens,
            (SELECT COUNT(*) FROM tbListaReposicaoItem lri WHERE lri.idListaReposicao = lr.idListaReposicao AND lri.prioridade = \'Urgente\') AS totalUrgentes
     FROM tbListaReposicao lr
     INNER JOIN tbUsuario uc ON uc.idUsuario = lr.idUsuarioCriacao
     LEFT JOIN tbUsuario ua ON ua.idUsuario = lr.idUsuarioAlteracao
     ORDER BY FIELD(lr.statusLista, \'Aberta\', \'Em andamento\', \'Atendida\', \'Cancelada\'),
              lr.dataSolicitacao DESC, lr.idListaReposicao DESC
     LIMIT 150'
)->fetchAll(PDO::FETCH_ASSOC);

$itensPorListaSalva = [];
if ($listasSalvas) {
    $idsLr = array_map(static fn (array $r): int => (int) $r['idListaReposicao'], $listasSalvas);
    $ph = implode(',', array_fill(0, count($idsLr), '?'));
    $stDetLr = $pdo->prepare(
        "SELECT lri.*, i.nomeItem, i.dosagemConcentracao, i.unidadeMedida, i.quantidadeAtual AS saldoHoje
         FROM tbListaReposicaoItem lri
         INNER JOIN tbItemEstoque i ON i.idItemEstoque = lri.idItemEstoque
         WHERE lri.idListaReposicao IN ($ph)
         ORDER BY FIELD(lri.prioridade, 'Urgente', 'Normal'), i.nomeItem ASC"
    );
    $stDetLr->execute($idsLr);
    foreach ($stDetLr->fetchAll(PDO::FETCH_ASSOC) as $dl) {
        $itensPorListaSalva[(int) $dl['idListaReposicao']][] = [
            'nome' => (string) $dl['nomeItem'] . (!empty($dl['dosagemConcentracao']) ? ' (' . $dl['dosagemConcentracao'] . ')' : ''),
            'saldoPedido' => $formatarQtd($dl['saldoNoMomento']) . ' ' . $dl['unidadeMedida'],
            'saldoHoje' => $formatarQtd($dl['saldoHoje']) . ' ' . $dl['unidadeMedida'],
            'qtd' => $formatarQtd($dl['quantidadeSolicitada']),
            'un' => (string) $dl['unidadeSolicitada'],
            'prio' => (string) $dl['prioridade'],
        ];
    }
}

$kpiListasAbertas = 0;
$kpiListasAtendidasMes = 0;
$mesYm = date('Y-m');
foreach ($listasSalvas as $ls) {
    if (in_array($ls['statusLista'], ['Aberta', 'Em andamento'], true)) {
        $kpiListasAbertas++;
    } elseif ($ls['statusLista'] === 'Atendida' && str_starts_with((string) $ls['dataSolicitacao'], $mesYm)) {
        $kpiListasAtendidasMes++;
    }
}

$temFiltroNovo = $filtroCategoria > 0 || $filtroTipo !== '' || $filtroLocal > 0 || isset($_GET['escopo']);
$abaInicial = ($formEnviado || $temFiltroNovo || ($_GET['aba'] ?? '') === 'manutencao') ? 'manutencao' : 'pesquisa';

$mensagens = [
    'criada' => 'Lista de reposição salva no histórico com sucesso!',
    'status' => 'Status da lista de reposição atualizado.',
    'excluida' => 'Lista de reposição excluída do histórico.',
];
$toastSuccess = $mensagens[$resultado] ?? '';
$toastError = $erro;
$criadoPorPadrao = (int) $usuarioAtual['idUsuario'] . ' - ' . $usuarioAtual['nomeCompleto'] . ' - ' . date('d/m/Y H:i');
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
            <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-bold text-gray-800">Lista de Reposição</h1>
                <?php if (appCanAccess('estoque.movimentacoes/entradas-estoque', $usuarioAtual)): ?>
                    <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/movimentacoes/entradas-estoque.php?aba=manutencao#manutencao')); ?>"
                       class="inline-flex items-center gap-1.5 rounded-lg border border-elo-teal bg-white px-4 py-2 text-sm font-semibold text-elo-teal hover:bg-elo-teal/10">
                        <i class="ph ph-arrow-down-left text-base"></i> Lançar entrada recebida
                    </a>
                <?php endif; ?>
            </header>

            <!-- KPIs -->
            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border <?php echo $kpiZerados > 0 ? 'border-rose-300 bg-rose-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiZerados > 0 ? 'text-rose-700' : 'text-slate-500'; ?>">Zerados agora</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiZerados > 0 ? 'text-rose-900' : 'text-slate-800'; ?>"><?php echo $kpiZerados; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiAbaixo > 0 ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiAbaixo > 0 ? 'text-amber-700' : 'text-slate-500'; ?>">Abaixo do mínimo</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiAbaixo > 0 ? 'text-amber-900' : 'text-slate-800'; ?>"><?php echo $kpiAbaixo; ?></p>
                </div>
                <div class="rounded-xl border border-indigo-200 bg-indigo-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Listas em aberto</p>
                    <p class="mt-1 text-2xl font-bold text-indigo-900"><?php echo $kpiListasAbertas; ?></p>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Atendidas no mês</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-900"><?php echo $kpiListasAtendidasMes; ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO: Montar e Salvar Nova Lista -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <section class="space-y-5 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">Montar nova lista de reposição</h2>
                        <span class="rounded-full bg-teal-50 px-3 py-1 text-xs font-semibold text-teal-800 ring-1 ring-teal-200">
                            <span id="contadorSelecionadosRep"><?php echo count($itensLista); ?></span> item(ns) selecionado(s)
                        </span>
                    </div>

                    <!-- Filtros para montar a lista -->
                    <form method="get" class="grid gap-3 rounded-lg border border-gray-200 bg-gray-50 p-3.5 sm:grid-cols-2 lg:grid-cols-5">
                        <input type="hidden" name="tabToken" value="<?php echo appEscape((string) (appCurrentTabToken() ?? '')); ?>">
                        <input type="hidden" name="aba" value="manutencao">
                        <label class="text-xs font-semibold text-gray-600">Escopo da sugestão
                            <select name="escopo" class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                                <option value="criticos_validade" <?php echo $escopo === 'criticos_validade' ? 'selected' : ''; ?>>Críticos + Vencendo (30d)</option>
                                <option value="criticos" <?php echo $escopo === 'criticos' ? 'selected' : ''; ?>>Apenas Zerados / Abaixo mín.</option>
                                <option value="todos" <?php echo $escopo === 'todos' ? 'selected' : ''; ?>>Todos os itens ativos</option>
                            </select>
                        </label>
                        <?php
                        $comboConfig = [
                            'id' => 'filtroCategoriaRep',
                            'name' => 'categoria',
                            'label' => 'Categoria',
                            'labelClass' => 'block text-xs font-semibold text-gray-600',
                            'placeholder' => 'Todas...',
                            'emptyOptionLabel' => 'Todas as categorias',
                            'value' => $filtroCategoria > 0 ? (string) $filtroCategoria : '',
                            'options' => array_map(static fn (array $c): array => [
                                'value' => (int) $c['idCategoriaEstoque'],
                                'label' => (string) $c['nomeCategoria'],
                            ], $categorias),
                        ];
                        include __DIR__ . '/../../../components/searchable-combobox.php';
                        ?>
                        <label class="text-xs font-semibold text-gray-600">Perfil / Tipo
                            <select name="tipo" class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800">
                                <option value="">Todos</option>
                                <?php foreach ($tiposCategoria as $tp): ?>
                                    <option value="<?php echo appEscape($tp); ?>" <?php echo $filtroTipo === $tp ? 'selected' : ''; ?>><?php echo appEscape($tp); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php
                        $comboConfig = [
                            'id' => 'filtroLocalRep',
                            'name' => 'local',
                            'label' => 'Local',
                            'labelClass' => 'block text-xs font-semibold text-gray-600',
                            'placeholder' => 'Todos...',
                            'emptyOptionLabel' => 'Todos os locais',
                            'value' => $filtroLocal > 0 ? (string) $filtroLocal : '',
                            'options' => array_map(static fn (array $l): array => [
                                'value' => (int) $l['idLocalEstoque'],
                                'label' => (string) $l['nomeLocal'],
                            ], $locais),
                        ];
                        include __DIR__ . '/../../../components/searchable-combobox.php';
                        ?>
                        <div class="flex items-end gap-2">
                            <button type="submit" class="inline-flex flex-1 items-center justify-center gap-1 rounded border border-elo-teal bg-white px-3 py-2 text-sm font-semibold text-elo-teal hover:bg-elo-teal/10">
                                <i class="ph ph-funnel text-base"></i> Filtrar
                            </button>
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '?aba=manutencao#manutencao')); ?>" class="rounded border border-gray-300 bg-white px-3 py-2 text-sm text-gray-600 hover:bg-gray-50">Limpar</a>
                        </div>
                    </form>

                    <!-- Formulário de Salvamento da Lista -->
                    <form method="post" id="formListaReposicao" class="space-y-5">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="salvar">

                        <div class="grid gap-4 md:grid-cols-4">
                            <label class="text-sm font-medium text-gray-700 md:col-span-2">Título da lista / solicitação *
                                <input name="tituloLista" id="inputTituloLista" required maxlength="150"
                                       value="<?php echo appEscape('Lista de Reposição — ' . date('d/m/Y')); ?>"
                                       class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                            <label class="text-sm font-medium text-gray-700">Modalidade *
                                <select name="finalidadeLista" id="selectFinalidadeLista" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                    <?php foreach ($modalidadesValidas as $mod): ?>
                                        <option value="<?php echo appEscape($mod); ?>"><?php echo appEscape($mod); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="text-sm font-medium text-gray-700">Data e hora *
                                <input type="datetime-local" name="dataSolicitacao" required value="<?php echo appEscape(date('Y-m-d\TH:i')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-y border-gray-100 py-2.5 text-xs">
                            <div class="flex items-center gap-3">
                                <button type="button" id="btnMarcarTodosRep" class="font-semibold text-elo-teal hover:underline">Marcar todos</button>
                                <button type="button" id="btnDesmarcarTodosRep" class="font-medium text-gray-500 hover:underline">Desmarcar todos</button>
                            </div>
                            <button type="button" id="btnCopiarWhatsAppForm"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 font-semibold text-emerald-800 hover:bg-emerald-100">
                                <i class="ph ph-whatsapp-logo text-base"></i> Copiar prévia p/ WhatsApp
                            </button>
                        </div>

                        <div class="overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full min-w-[920px] text-left text-sm">
                                <thead class="border-b bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                                    <tr>
                                        <th class="p-3 w-10 text-center">Sel.</th>
                                        <th class="p-3">Item / Situação</th>
                                        <th class="p-3">Categoria / Local</th>
                                        <th class="p-3 text-right">Saldo / Mínimo</th>
                                        <th class="p-3 w-48">Qtd. p/ solicitar</th>
                                        <th class="p-3 w-36">Prioridade</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <?php foreach ($itensLista as $it): ?>
                                        <?php
                                        $idI = (int) $it['idItemEstoque'];
                                        $nomeComp = (string) $it['nomeItem'] . (!empty($it['dosagemConcentracao']) ? ' (' . $it['dosagemConcentracao'] . ')' : '');
                                        ?>
                                        <tr class="hover:bg-gray-50" data-rep-row data-nome="<?php echo appEscape($nomeComp); ?>">
                                            <td class="p-3 text-center">
                                                <input type="checkbox" name="selecionado[]" value="<?php echo $idI; ?>" data-rep-chk
                                                       <?php echo $it['preSelecionado'] ? 'checked' : ''; ?>
                                                       class="rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                                            </td>
                                            <td class="p-3">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="font-semibold text-gray-800" data-preserve-case><?php echo appEscape((string) $it['nomeItem']); ?></span>
                                                    <?php if (!empty($it['dosagemConcentracao'])): ?>
                                                        <span class="rounded bg-teal-100 px-1.5 py-0.5 text-[10px] font-semibold text-teal-800"><?php echo appEscape((string) $it['dosagemConcentracao']); ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($it['zerado']): ?>
                                                        <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">Zerado</span>
                                                    <?php elseif ($it['abaixo']): ?>
                                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Abaixo mín.</span>
                                                    <?php endif; ?>
                                                    <?php if ($it['temVencendo']): ?>
                                                        <span class="rounded-full bg-orange-100 px-2 py-0.5 text-[10px] font-bold text-orange-800">
                                                            Vence <?php echo !empty($it['proximaValidade']) ? appEscape(date('d/m/Y', strtotime((string) $it['proximaValidade']))) : 'em 30d'; ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if (!empty($it['marcaLaboratorio'])): ?>
                                                    <p class="mt-0.5 text-xs text-gray-500">Ref.: <?php echo appEscape((string) $it['marcaLaboratorio']); ?></p>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-3 text-xs">
                                                <p class="font-medium text-gray-800"><?php echo appEscape((string) $it['nomeCategoria']); ?></p>
                                                <p class="text-gray-500"><?php echo appEscape((string) $it['nomeLocal']); ?></p>
                                            </td>
                                            <td class="whitespace-nowrap p-3 text-right text-xs tabular-nums">
                                                <span class="block font-bold <?php echo $it['zerado'] ? 'text-rose-700' : ($it['abaixo'] ? 'text-amber-700' : 'text-gray-800'); ?>">
                                                    <?php echo appEscape($formatarQtd($it['atualFloat']) . ' ' . $it['unidadeMedida']); ?>
                                                </span>
                                                <span class="block text-gray-400">mín.: <?php echo appEscape($formatarQtd($it['minFloat']) . ' ' . $it['unidadeMedida']); ?></span>
                                            </td>
                                            <td class="p-3">
                                                <div class="flex items-center gap-1.5">
                                                    <input type="text" inputmode="decimal"
                                                           name="qtdSolicitada[<?php echo $idI; ?>]"
                                                           data-rep-qtd
                                                           value="<?php echo appEscape($formatarQtd($it['qtdSugerida'])); ?>"
                                                           class="w-20 rounded border border-gray-300 px-2 py-1 text-xs font-semibold text-gray-800">
                                                    <input type="text"
                                                           name="unSolicitada[<?php echo $idI; ?>]"
                                                           data-rep-un
                                                           value="<?php echo appEscape($it['unSugerida']); ?>"
                                                           class="w-20 rounded border border-gray-200 bg-gray-50 px-2 py-1 text-xs text-gray-700">
                                                </div>
                                            </td>
                                            <td class="p-3">
                                                <select name="prioridade[<?php echo $idI; ?>]" data-rep-prio class="w-full rounded border border-gray-300 bg-white px-2 py-1 text-xs font-medium">
                                                    <option value="Urgente" <?php echo $it['prioridadePadrao'] === 'Urgente' ? 'selected' : ''; ?>>Urgente</option>
                                                    <option value="Normal" <?php echo $it['prioridadePadrao'] === 'Normal' ? 'selected' : ''; ?>>Normal</option>
                                                </select>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$itensLista): ?>
                                        <tr><td colspan="6" class="p-8 text-center text-gray-500">Nenhum item crítico ou vencendo neste recorte. Use o filtro "Todos os itens ativos" se quiser montar uma lista manual.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <label class="block text-sm font-medium text-gray-700">Observações / Local e horário para entrega ou doação
                            <textarea name="obsLista" id="inputObsLista" maxlength="500" rows="2" placeholder="Ex.: Entregas de segunda a sexta das 08h às 17h na portaria principal..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2"></textarea>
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
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green" <?php echo !$itensLista ? 'disabled' : ''; ?>>
                                <i class="ph ph-floppy-disk text-lg"></i> Salvar lista de reposição
                            </button>
                        </div>
                    </form>
                </section>
            </section>

            <!-- ABA PESQUISA: Histórico de Listas Salvas -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Histórico de listas e pedidos de reposição</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaReposicoesSalvas" type="search" placeholder="Pesquisar título, modalidade, status..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Nova lista</button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1040px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="p-3"># / Data</th>
                                    <th class="p-3">Título / Modalidade</th>
                                    <th class="p-3 text-center">Itens</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3">Solicitado por</th>
                                    <th class="p-3">Ações</th>
                                </tr>
                            </thead>
                            <tbody id="listaReposicoesSalvas">
                                <?php foreach ($listasSalvas as $ls): ?>
                                    <?php
                                    $idL = (int) $ls['idListaReposicao'];
                                    $badgeSt = match ($ls['statusLista']) {
                                        'Atendida' => 'bg-emerald-100 text-emerald-800',
                                        'Em andamento' => 'bg-sky-100 text-sky-800',
                                        'Cancelada' => 'bg-rose-100 text-rose-800',
                                        default => 'bg-amber-100 text-amber-800',
                                    };
                                    $detJson = json_encode([
                                        'id' => $idL,
                                        'titulo' => (string) $ls['tituloLista'],
                                        'modalidade' => (string) $ls['modalidade'],
                                        'status' => (string) $ls['statusLista'],
                                        'data' => date('d/m/Y H:i', strtotime((string) $ls['dataSolicitacao'])),
                                        'observacoes' => (string) ($ls['observacoes'] ?? ''),
                                        'criado' => $formatarAuditoria($ls['idUsuarioCriacao'], $ls['criadoPorNome'], $ls['criadoEm']),
                                        'alterado' => $formatarAuditoria($ls['idUsuarioAlteracao'], $ls['alteradoPorNome'], $ls['atualizadoEm']),
                                        'urlImprimir' => appTabUrl($urlAtual . '?imprimir=' . $idL),
                                        'urlPdf' => appTabUrl($urlAtual . '?pdf=' . $idL),
                                        'itens' => $itensPorListaSalva[$idL] ?? [],
                                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                                    ?>
                                    <tr class="border-b hover:bg-gray-50 <?php echo $ls['statusLista'] === 'Cancelada' ? 'opacity-65' : ''; ?>">
                                        <td class="whitespace-nowrap p-3">
                                            <span class="font-bold text-gray-800">#<?php echo $idL; ?></span>
                                            <span class="block text-xs text-gray-500"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $ls['dataSolicitacao']))); ?></span>
                                        </td>
                                        <td class="p-3">
                                            <p class="font-semibold text-gray-800"><?php echo appEscape((string) $ls['tituloLista']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo appEscape((string) $ls['modalidade']); ?></p>
                                        </td>
                                        <td class="whitespace-nowrap p-3 text-center">
                                            <span class="font-semibold text-gray-800"><?php echo (int) $ls['totalItens']; ?> item(ns)</span>
                                            <?php if ((int) $ls['totalUrgentes'] > 0): ?>
                                                <span class="block text-[11px] font-semibold text-rose-700"><?php echo (int) $ls['totalUrgentes']; ?> urgente(s)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <form method="post" class="inline-flex items-center gap-1">
                                                <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                <input type="hidden" name="acao" value="alterarStatus">
                                                <input type="hidden" name="idListaReposicao" value="<?php echo $idL; ?>">
                                                <select name="statusLista" onchange="this.form.submit()" aria-label="Alterar status da lista #<?php echo $idL; ?>"
                                                        class="rounded-full border-0 px-2.5 py-1 text-xs font-semibold cursor-pointer <?php echo $badgeSt; ?>">
                                                    <?php foreach ($statusValidos as $stv): ?>
                                                        <option value="<?php echo appEscape($stv); ?>" <?php echo $ls['statusLista'] === $stv ? 'selected' : ''; ?>><?php echo appEscape($stv); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </form>
                                        </td>
                                        <td class="p-3 text-xs text-gray-600"><?php echo appEscape((string) $ls['criadoPorNome']); ?></td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-1.5">
                                                <button type="button" data-ver-lista="<?php echo appEscape($detJson); ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                                    <i class="ph ph-eye text-base"></i> Ver itens
                                                </button>
                                                <button type="button" data-copiar-lista-salva="<?php echo appEscape($detJson); ?>"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                                                        aria-label="Copiar p/ WhatsApp" title="Copiar lista p/ WhatsApp">
                                                    <i class="ph ph-whatsapp-logo text-base"></i>
                                                </button>
                                                <button type="button"
                                                        data-imprimir-lista="<?php echo appEscape(appTabUrl($urlAtual . '?imprimir=' . $idL)); ?>"
                                                        data-pdf-lista="<?php echo appEscape(appTabUrl($urlAtual . '?pdf=' . $idL)); ?>"
                                                        data-titulo-lista="<?php echo appEscape('Lista #' . $idL . ' — ' . $ls['tituloLista']); ?>"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded border border-teal-200 bg-teal-50 text-teal-800 hover:bg-teal-100"
                                                        aria-label="Imprimir lista" title="Imprimir lista">
                                                    <i class="ph ph-printer text-base"></i>
                                                </button>
                                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?pdf=' . $idL)); ?>"
                                                   class="inline-flex items-center gap-1 rounded border border-rose-200 bg-rose-50 px-2 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                                   title="Baixar PDF oficial">
                                                    <i class="ph ph-file-pdf text-base"></i> PDF
                                                </a>
                                                <form method="post" data-confirm="Excluir esta lista de reposição do histórico?">
                                                    <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                    <input type="hidden" name="acao" value="excluir">
                                                    <input type="hidden" name="idListaReposicao" value="<?php echo $idL; ?>">
                                                    <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50" aria-label="Excluir lista" title="Excluir lista">
                                                        <i class="ph ph-trash text-base"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$listasSalvas): ?>
                                    <tr><td colspan="6" class="p-8 text-center text-gray-500">Nenhuma lista de reposição salva ainda. Clique em "+ Nova lista" para criar a primeira.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        </main>
    </div>

    <!-- Modal Detalhes da Lista Salva -->
    <div id="modalDetalhesLista" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex max-h-[88vh] w-full max-w-3xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3.5">
                <h2 id="tituloDetalhesLista" class="text-base font-bold text-gray-800">Lista de Reposição</h2>
                <div class="flex items-center gap-2">
                    <button type="button" id="btnCopiarModalLista" class="inline-flex items-center gap-1 rounded border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100">
                        <i class="ph ph-whatsapp-logo text-base"></i> WhatsApp
                    </button>
                    <a id="linkPdfModalLista" href="#" class="inline-flex items-center gap-1 rounded border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                        <i class="ph ph-file-pdf text-base"></i> PDF
                    </a>
                    <button type="button" id="btnFecharDetalhesLista" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
                </div>
            </div>
            <div id="corpoDetalhesLista" class="space-y-4 overflow-y-auto p-5 text-sm"></div>
        </div>
    </div>

    <!-- Modal Impressão -->
    <div id="modalDocLista" role="dialog" aria-modal="true" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex h-[86vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3">
                <h2 id="tituloDocLista" class="text-base font-bold text-gray-800">Lista de Reposição</h2>
                <div class="flex items-center gap-2">
                    <a id="linkPdfDocLista" href="#" class="inline-flex items-center gap-1 rounded border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                        <i class="ph ph-file-pdf text-base"></i> Baixar PDF
                    </a>
                    <button type="button" id="btnImprimirIframeLista" class="inline-flex items-center gap-1 rounded bg-elo-teal px-3 py-1.5 text-xs font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-printer text-base"></i> Imprimir
                    </button>
                    <button type="button" id="btnFecharDocLista" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100"><i class="ph ph-x text-lg"></i></button>
                </div>
            </div>
            <iframe id="iframeDocLista" class="min-h-0 flex-1 w-full border-0 bg-slate-200"></iframe>
        </div>
    </div>

    <div id="repToast" role="status" aria-live="polite" class="pointer-events-none fixed bottom-5 right-5 z-50 hidden rounded-xl bg-elo-teal px-4 py-3 text-xs font-semibold text-white shadow-lg"></div>
    <?php include __DIR__ . '/../../../components/toast.php'; ?>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/searchable-combobox.js?v=' . filemtime(__DIR__ . '/../../../assets/js/searchable-combobox.js')); ?>"></script>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
    <script>
        (() => {
            const nomeInst = <?php echo json_encode($nomeInstituicao, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); ?>;
            const rows = [...document.querySelectorAll('[data-rep-row]')];
            const contEl = document.getElementById('contadorSelecionadosRep');
            const toastEl = document.getElementById('repToast');
            let timer = null;

            const showToast = (msg) => {
                if (!toastEl) return;
                toastEl.textContent = msg;
                toastEl.classList.remove('hidden');
                window.clearTimeout(timer);
                timer = window.setTimeout(() => toastEl.classList.add('hidden'), 3200);
            };

            const copiarTextoWhatsApp = async ({ titulo, modalidade, obs, itens }) => {
                if (!itens || !itens.length) {
                    showToast('Nenhum item selecionado para copiar.');
                    return;
                }
                const urgentes = itens.filter((i) => i.prio === 'Urgente');
                const normais = itens.filter((i) => i.prio !== 'Urgente');
                const linhas = [
                    `*${titulo || 'Lista de Reposição'}*`,
                    `${nomeInst}${modalidade ? ' · ' + modalidade : ''}`,
                    '',
                ];
                if (urgentes.length) {
                    linhas.push('*PRIORIDADE URGENTE:*');
                    urgentes.forEach((i) => linhas.push(`• ${i.qtd} ${i.un} — ${i.nome}`));
                    linhas.push('');
                }
                if (normais.length) {
                    linhas.push('*REPOSIÇÃO NORMAL:*');
                    normais.forEach((i) => linhas.push(`• ${i.qtd} ${i.un} — ${i.nome}`));
                    linhas.push('');
                }
                if (obs) linhas.push(`_Obs.: ${obs}_`);
                const texto = linhas.join('\n').trim();
                try {
                    await navigator.clipboard.writeText(texto);
                    showToast(`Lista copiada (${itens.length} item(ns))! Pronto para colar no WhatsApp.`);
                } catch {
                    window.prompt('Copie a lista abaixo:', texto);
                }
            };

            const atualizarContador = () => {
                const n = rows.filter((r) => r.querySelector('[data-rep-chk]')?.checked).length;
                if (contEl) contEl.textContent = String(n);
            };
            rows.forEach((r) => r.querySelector('[data-rep-chk]')?.addEventListener('change', atualizarContador));
            atualizarContador();

            document.getElementById('btnMarcarTodosRep')?.addEventListener('click', () => {
                rows.forEach((r) => { const c = r.querySelector('[data-rep-chk]'); if (c) c.checked = true; });
                atualizarContador();
            });
            document.getElementById('btnDesmarcarTodosRep')?.addEventListener('click', () => {
                rows.forEach((r) => { const c = r.querySelector('[data-rep-chk]'); if (c) c.checked = false; });
                atualizarContador();
            });

            document.getElementById('btnCopiarWhatsAppForm')?.addEventListener('click', () => {
                const itens = rows
                    .filter((r) => r.querySelector('[data-rep-chk]')?.checked)
                    .map((r) => ({
                        nome: r.dataset.nome || '',
                        qtd: (r.querySelector('[data-rep-qtd]')?.value || '1').trim(),
                        un: (r.querySelector('[data-rep-un]')?.value || '').trim(),
                        prio: r.querySelector('[data-rep-prio]')?.value || 'Normal',
                    }));
                copiarTextoWhatsApp({
                    titulo: (document.getElementById('inputTituloLista')?.value || '').trim(),
                    modalidade: (document.getElementById('selectFinalidadeLista')?.value || '').trim(),
                    obs: (document.getElementById('inputObsLista')?.value || '').trim(),
                    itens,
                });
            });

            document.querySelectorAll('[data-copiar-lista-salva]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const d = JSON.parse(btn.dataset.copiarListaSalva || '{}');
                    copiarTextoWhatsApp({
                        titulo: `${d.titulo} (#${d.id})`,
                        modalidade: d.modalidade,
                        obs: d.observacoes,
                        itens: d.itens || [],
                    });
                });
            });

            // Modal Detalhes da Lista Salva
            const modalDet = document.getElementById('modalDetalhesLista');
            const linkPdfDet = document.getElementById('linkPdfModalLista');
            let listaAtualModal = null;
            document.getElementById('btnFecharDetalhesLista')?.addEventListener('click', () => {
                modalDet?.classList.add('hidden');
                modalDet?.classList.remove('flex');
            });
            document.getElementById('btnCopiarModalLista')?.addEventListener('click', () => {
                if (!listaAtualModal) return;
                copiarTextoWhatsApp({
                    titulo: `${listaAtualModal.titulo} (#${listaAtualModal.id})`,
                    modalidade: listaAtualModal.modalidade,
                    obs: listaAtualModal.observacoes,
                    itens: listaAtualModal.itens || [],
                });
            });
            document.querySelectorAll('[data-ver-lista]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const d = JSON.parse(btn.dataset.verLista || '{}');
                    listaAtualModal = d;
                    document.getElementById('tituloDetalhesLista').textContent = `Lista #${d.id} · ${d.titulo}`;
                    if (linkPdfDet) linkPdfDet.href = d.urlPdf || '#';
                    const box = document.getElementById('corpoDetalhesLista');
                    box.replaceChildren();

                    const meta = document.createElement('div');
                    meta.className = 'grid gap-2 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs sm:grid-cols-2';
                    [
                        ['Data da solicitação', d.data],
                        ['Modalidade / Status', `${d.modalidade} · ${d.status}`],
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
                    tbl.innerHTML = '<thead class="bg-gray-100 text-gray-600"><tr><th class="border p-2 text-left">Item</th><th class="border p-2 text-right">Saldo no pedido</th><th class="border p-2 text-right">Saldo hoje</th><th class="border p-2 text-right">Qtd. pedida</th><th class="border p-2 text-center">Prioridade</th></tr></thead><tbody></tbody>';
                    const tb = tbl.querySelector('tbody');
                    (d.itens || []).forEach((it) => {
                        const tr = document.createElement('tr');
                        [it.nome, it.saldoPedido, it.saldoHoje, `${it.qtd} ${it.un}`, it.prio].forEach((txt, i) => {
                            const td = document.createElement('td');
                            td.className = `border p-2 ${i >= 1 && i <= 3 ? 'text-right tabular-nums' : ''} ${i === 3 ? 'font-bold text-elo-teal' : ''} ${i === 4 ? 'text-center font-semibold ' + (it.prio === 'Urgente' ? 'text-rose-700' : 'text-sky-700') : ''}`;
                            td.textContent = txt;
                            tr.append(td);
                        });
                        tb.append(tr);
                    });
                    box.append(tbl);
                    modalDet?.classList.remove('hidden');
                    modalDet?.classList.add('flex');
                });
            });

            // Modal Impressão
            const modalDoc = document.getElementById('modalDocLista');
            const iframeDoc = document.getElementById('iframeDocLista');
            const tituloDoc = document.getElementById('tituloDocLista');
            const linkPdfDoc = document.getElementById('linkPdfDocLista');
            document.getElementById('btnFecharDocLista')?.addEventListener('click', () => {
                modalDoc?.classList.add('hidden');
                modalDoc?.classList.remove('flex');
                if (iframeDoc) iframeDoc.src = 'about:blank';
            });
            document.getElementById('btnImprimirIframeLista')?.addEventListener('click', () => {
                iframeDoc?.contentWindow?.focus();
                iframeDoc?.contentWindow?.print();
            });
            document.querySelectorAll('[data-imprimir-lista]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    if (tituloDoc) tituloDoc.textContent = btn.dataset.tituloLista || 'Lista de Reposição';
                    if (linkPdfDoc) linkPdfDoc.href = btn.dataset.pdfLista || '#';
                    if (iframeDoc) iframeDoc.src = btn.dataset.imprimirLista || 'about:blank';
                    modalDoc?.classList.remove('hidden');
                    modalDoc?.classList.add('flex');
                });
            });
        })();
    </script>
</body>
</html>
