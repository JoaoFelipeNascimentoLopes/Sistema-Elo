<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('gestao-acolhidos.movimentacoes/controle-visitas');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/gestao-acolhidos/movimentacoes/controle-visitas.php';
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

$situacoesValidas = ['Em andamento', 'Encerrada', 'Bloqueada / Recusada'];
$tiposPermissaoValidos = ['Autorizado', 'Restrito / Proibido'];

$visitaEdicao = null;
$autorizacaoEdicao = null;
$formVisitaEnviado = false;
$formAutEnviado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acao = $textoPost('acao');

    // AJAX: busca autorizados e restrições de um acolhido ao selecionar no formulário de visita
    if ($acao === 'buscarAutorizacoesAcolhido') {
        header('Content-Type: application/json; charset=UTF-8');
        $idAcolhimentoAjax = filter_var($textoPost('idAcolhimento'), FILTER_VALIDATE_INT);
        if (!$idAcolhimentoAjax || $idAcolhimentoAjax < 1) {
            echo json_encode(['ok' => true, 'autorizados' => [], 'restritos' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stmtId = $pdo->prepare('SELECT idAcolhido FROM tbAcolhimento WHERE idAcolhimento = :id LIMIT 1');
        $stmtId->execute(['id' => $idAcolhimentoAjax]);
        $idAc = $stmtId->fetchColumn();
        if ($idAc === false) {
            echo json_encode(['ok' => true, 'autorizados' => [], 'restritos' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stmtAut = $pdo->prepare(
            'SELECT idAutorizacao, nomeVisitante, documento, parentescoVinculo, telefone, tipoPermissao, motivoObservacao
             FROM tbVisitanteAutorizacao
             WHERE idAcolhido = :id AND ativo = 1
             ORDER BY tipoPermissao DESC, nomeVisitante ASC'
        );
        $stmtAut->execute(['id' => (int) $idAc]);
        $autorizados = [];
        $restritos = [];
        foreach ($stmtAut->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ($r['tipoPermissao'] === 'Restrito / Proibido') {
                $restritos[] = $r;
            } else {
                $autorizados[] = $r;
            }
        }
        echo json_encode(['ok' => true, 'autorizados' => $autorizados, 'restritos' => $restritos], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        if ($acao === 'salvarVisita') {
            $formVisitaEnviado = true;
            $idVisita = filter_var($textoPost('idVisita') ?: '0', FILTER_VALIDATE_INT);
            $idAcolhimento = filter_var($textoPost('idAcolhimento'), FILTER_VALIDATE_INT);
            $nomeVisitante = $textoPost('nomeVisitante');
            $docVisitante = $textoPost('documentoVisitante');
            $parentesco = $textoPost('parentescoVinculo');
            $telVisitante = $textoPost('telefoneVisitante');
            $entradaSql = $validarDateTimeLocal($textoPost('dataHoraEntrada'));
            $saidaRaw = $textoPost('dataHoraSaida');
            $saidaSql = $saidaRaw !== '' ? $validarDateTimeLocal($saidaRaw) : null;
            $situacao = $textoPost('situacaoVisita');
            $obs = $textoPost('observacoes');

            $visitaEdicao = [
                'idVisita' => $idVisita ?: 0,
                'idAcolhimento' => $idAcolhimento ?: '',
                'nomeVisitante' => $nomeVisitante,
                'documentoVisitante' => $docVisitante,
                'parentescoVinculo' => $parentesco,
                'telefoneVisitante' => $telVisitante,
                'dataHoraEntrada' => $entradaSql ?? '',
                'dataHoraSaida' => $saidaSql ?? '',
                'situacaoVisita' => $situacao,
                'observacoes' => $obs,
            ];

            if ($idVisita === false || $idVisita < 0
                || !$idAcolhimento || $idAcolhimento < 1
                || $nomeVisitante === '' || mb_strlen($nomeVisitante, 'UTF-8') > 150
                || mb_strlen($docVisitante, 'UTF-8') > 30
                || $parentesco === '' || mb_strlen($parentesco, 'UTF-8') > 80
                || mb_strlen($telVisitante, 'UTF-8') > 30
                || $entradaSql === null
                || ($saidaRaw !== '' && $saidaSql === null)
                || ($saidaSql !== null && $saidaSql < $entradaSql)
                || !in_array($situacao, $situacoesValidas, true)
                || mb_strlen($obs, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Confira o acolhido, visitante, vínculo, horários e situação da visita.');
            }

            $stmtAdm = $pdo->prepare(
                'SELECT a.idAcolhimento, a.idAcolhido, a.dataSaida, ac.nomeCompleto
                 FROM tbAcolhimento a
                 INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
                 WHERE a.idAcolhimento = :id LIMIT 1'
            );
            $stmtAdm->execute(['id' => $idAcolhimento]);
            $adm = $stmtAdm->fetch(PDO::FETCH_ASSOC);
            if (!$adm || ($idVisita === 0 && $adm['dataSaida'] !== null)) {
                throw new InvalidArgumentException('Selecione um acolhimento ativo para registrar a visita.');
            }
            $idAcolhido = (int) $adm['idAcolhido'];

            // Verifica restrição judicial ativa se não estiver marcando como Bloqueada / Recusada
            if ($situacao !== 'Bloqueada / Recusada') {
                $docLimpo = preg_replace('/[^A-Za-z0-9]/', '', $docVisitante) ?? '';
                $stmtRestr = $pdo->prepare(
                    "SELECT nomeVisitante, documento, motivoObservacao
                     FROM tbVisitanteAutorizacao
                     WHERE idAcolhido = :idAcolhido AND tipoPermissao = 'Restrito / Proibido' AND ativo = 1"
                );
                $stmtRestr->execute(['idAcolhido' => $idAcolhido]);
                $nomeNorm = mb_strtolower($nomeVisitante, 'UTF-8');
                foreach ($stmtRestr->fetchAll(PDO::FETCH_ASSOC) as $restr) {
                    $rNomeNorm = mb_strtolower(trim((string) $restr['nomeVisitante']), 'UTF-8');
                    $rDocLimpo = preg_replace('/[^A-Za-z0-9]/', '', (string) ($restr['documento'] ?? '')) ?? '';
                    $bateNome = $rNomeNorm !== '' && $nomeNorm === $rNomeNorm;
                    $bateDoc = $docLimpo !== '' && $rDocLimpo !== '' && strcasecmp($docLimpo, $rDocLimpo) === 0;
                    if ($bateNome || $bateDoc) {
                        $motivoTxt = !empty($restr['motivoObservacao']) ? ' Motivo: ' . $restr['motivoObservacao'] : '';
                        throw new InvalidArgumentException(
                            'ALERTA DE RESTRIÇÃO: "' . $restr['nomeVisitante'] . '" está marcado(a) como RESTRITO / PROIBIDO para este acolhido.' . $motivoTxt . ' Para registrar a tentativa de visita, selecione a situação "Bloqueada / Recusada".'
                        );
                    }
                }
            }

            if ($situacao === 'Encerrada' && $saidaSql === null) {
                $saidaSql = date('Y-m-d H:i:s');
            }
            if ($situacao === 'Em andamento') {
                $saidaSql = null;
            }

            $params = [
                'idAcolhimento' => $idAcolhimento,
                'idAcolhido' => $idAcolhido,
                'nomeVisitante' => $nomeVisitante,
                'documentoVisitante' => $docVisitante !== '' ? $docVisitante : null,
                'parentescoVinculo' => $parentesco,
                'telefoneVisitante' => $telVisitante !== '' ? $telVisitante : null,
                'dataHoraEntrada' => $entradaSql,
                'dataHoraSaida' => $saidaSql,
                'situacaoVisita' => $situacao,
                'observacoes' => $obs !== '' ? $obs : null,
            ];

            if ($idVisita > 0) {
                $upd = $pdo->prepare(
                    'UPDATE tbVisitaAcolhido
                     SET idAcolhimento = :idAcolhimento, idAcolhido = :idAcolhido,
                         nomeVisitante = :nomeVisitante, documentoVisitante = :documentoVisitante,
                         parentescoVinculo = :parentescoVinculo, telefoneVisitante = :telefoneVisitante,
                         dataHoraEntrada = :dataHoraEntrada, dataHoraSaida = :dataHoraSaida,
                         situacaoVisita = :situacaoVisita, observacoes = :observacoes,
                         idUsuarioAlteracao = :uid
                     WHERE idVisita = :id'
                );
                $upd->execute($params + ['uid' => (int) $usuarioAtual['idUsuario'], 'id' => $idVisita]);
                appRegistrarAuditoria('gestao-acolhidos', 'editar', 'Visita atualizada: ' . $nomeVisitante . ' → ' . (string) $adm['nomeCompleto'] . ' (' . $situacao . ').', 'tbVisitaAcolhido', $idVisita, ['situacao' => $situacao], $usuarioAtual);
                header('Location: ' . appTabUrl('controle-visitas.php?resultado=visita-atualizada#pesquisa'));
                exit;
            }

            $ins = $pdo->prepare(
                'INSERT INTO tbVisitaAcolhido
                    (idAcolhimento, idAcolhido, nomeVisitante, documentoVisitante, parentescoVinculo,
                     telefoneVisitante, dataHoraEntrada, dataHoraSaida, situacaoVisita, observacoes, idUsuarioCriacao)
                 VALUES
                    (:idAcolhimento, :idAcolhido, :nomeVisitante, :documentoVisitante, :parentescoVinculo,
                     :telefoneVisitante, :dataHoraEntrada, :dataHoraSaida, :situacaoVisita, :observacoes, :uid)'
            );
            $ins->execute($params + ['uid' => (int) $usuarioAtual['idUsuario']]);
            $novoId = (int) $pdo->lastInsertId();
            appRegistrarAuditoria('gestao-acolhidos', 'criar', 'Visita registrada: ' . $nomeVisitante . ' → ' . (string) $adm['nomeCompleto'] . ' (' . $situacao . ').', 'tbVisitaAcolhido', $novoId, ['situacao' => $situacao], $usuarioAtual);
            $qsEtiqueta = $situacao !== 'Bloqueada / Recusada' ? '&etiqueta=' . $novoId : '';
            header('Location: ' . appTabUrl('controle-visitas.php?resultado=visita-criada' . $qsEtiqueta . '#pesquisa'));
            exit;
        }

        if ($acao === 'encerrarVisita') {
            $idVisita = filter_var($textoPost('idVisita'), FILTER_VALIDATE_INT);
            if (!$idVisita || $idVisita < 1) {
                throw new InvalidArgumentException('Visita inválida.');
            }
            $upd = $pdo->prepare(
                "UPDATE tbVisitaAcolhido
                 SET dataHoraSaida = CURRENT_TIMESTAMP, situacaoVisita = 'Encerrada', idUsuarioAlteracao = :uid
                 WHERE idVisita = :id AND situacaoVisita = 'Em andamento'"
            );
            $upd->execute(['uid' => (int) $usuarioAtual['idUsuario'], 'id' => $idVisita]);
            appRegistrarAuditoria('gestao-acolhidos', 'editar', 'Visita encerrada (saída registrada): #' . $idVisita . '.', 'tbVisitaAcolhido', $idVisita, null, $usuarioAtual);
            header('Location: ' . appTabUrl('controle-visitas.php?resultado=visita-encerrada#pesquisa'));
            exit;
        }

        if ($acao === 'excluirVisita') {
            $idVisita = filter_var($textoPost('idVisita'), FILTER_VALIDATE_INT);
            if (!$idVisita || $idVisita < 1) {
                throw new InvalidArgumentException('Visita inválida.');
            }
            $del = $pdo->prepare('DELETE FROM tbVisitaAcolhido WHERE idVisita = :id');
            $del->execute(['id' => $idVisita]);
            appRegistrarAuditoria('gestao-acolhidos', 'excluir', 'Registro de visita excluído: #' . $idVisita . '.', 'tbVisitaAcolhido', $idVisita, null, $usuarioAtual);
            header('Location: ' . appTabUrl('controle-visitas.php?resultado=visita-excluida#pesquisa'));
            exit;
        }

        if ($acao === 'salvarAutorizacao') {
            $formAutEnviado = true;
            $idAut = filter_var($textoPost('idAutorizacao') ?: '0', FILTER_VALIDATE_INT);
            $idAcolhido = filter_var($textoPost('idAcolhidoAut'), FILTER_VALIDATE_INT);
            $nome = $textoPost('nomeVisitanteAut');
            $doc = $textoPost('documentoAut');
            $vinculo = $textoPost('parentescoAut');
            $tel = $textoPost('telefoneAut');
            $tipo = $textoPost('tipoPermissao');
            $motivo = $textoPost('motivoObservacao');
            $ativo = isset($_POST['ativoAut']) ? 1 : 0;

            if ($idAut === false || $idAut < 0
                || !$idAcolhido || $idAcolhido < 1
                || $nome === '' || mb_strlen($nome, 'UTF-8') > 150
                || mb_strlen($doc, 'UTF-8') > 30
                || $vinculo === '' || mb_strlen($vinculo, 'UTF-8') > 80
                || mb_strlen($tel, 'UTF-8') > 30
                || !in_array($tipo, $tiposPermissaoValidos, true)
                || mb_strlen($motivo, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Confira o acolhido, nome, vínculo e tipo de permissão.');
            }

            $paramsAut = [
                'idAcolhido' => $idAcolhido,
                'nomeVisitante' => $nome,
                'documento' => $doc !== '' ? $doc : null,
                'parentescoVinculo' => $vinculo,
                'telefone' => $tel !== '' ? $tel : null,
                'tipoPermissao' => $tipo,
                'motivoObservacao' => $motivo !== '' ? $motivo : null,
                'ativo' => $ativo,
            ];
            if ($idAut > 0) {
                $upd = $pdo->prepare(
                    'UPDATE tbVisitanteAutorizacao
                     SET idAcolhido = :idAcolhido, nomeVisitante = :nomeVisitante, documento = :documento,
                         parentescoVinculo = :parentescoVinculo, telefone = :telefone,
                         tipoPermissao = :tipoPermissao, motivoObservacao = :motivoObservacao,
                         ativo = :ativo, idUsuarioAlteracao = :uid
                     WHERE idAutorizacao = :id'
                );
                $upd->execute($paramsAut + ['uid' => (int) $usuarioAtual['idUsuario'], 'id' => $idAut]);
                appRegistrarAuditoria('gestao-acolhidos', 'editar', 'Autorização/restrição de visita atualizada: ' . $nome . ' (' . $tipo . ').', 'tbVisitanteAutorizacao', $idAut, ['idAcolhido' => $idAcolhido, 'tipo' => $tipo], $usuarioAtual);
                header('Location: ' . appTabUrl('controle-visitas.php?resultado=aut-salva&subaba=autorizacoes#manutencao'));
                exit;
            }
            $ins = $pdo->prepare(
                'INSERT INTO tbVisitanteAutorizacao
                    (idAcolhido, nomeVisitante, documento, parentescoVinculo, telefone, tipoPermissao, motivoObservacao, ativo, idUsuarioCriacao)
                 VALUES
                    (:idAcolhido, :nomeVisitante, :documento, :parentescoVinculo, :telefone, :tipoPermissao, :motivoObservacao, :ativo, :uid)'
            );
            $ins->execute($paramsAut + ['uid' => (int) $usuarioAtual['idUsuario']]);
            $novoId = (int) $pdo->lastInsertId();
            appRegistrarAuditoria('gestao-acolhidos', 'criar', 'Autorização/restrição de visita cadastrada: ' . $nome . ' (' . $tipo . ').', 'tbVisitanteAutorizacao', $novoId, ['idAcolhido' => $idAcolhido, 'tipo' => $tipo], $usuarioAtual);
            header('Location: ' . appTabUrl('controle-visitas.php?resultado=aut-salva&subaba=autorizacoes#manutencao'));
            exit;
        }

        if ($acao === 'excluirAutorizacao') {
            $idAut = filter_var($textoPost('idAutorizacao'), FILTER_VALIDATE_INT);
            if (!$idAut || $idAut < 1) {
                throw new InvalidArgumentException('Registro inválido.');
            }
            $del = $pdo->prepare('DELETE FROM tbVisitanteAutorizacao WHERE idAutorizacao = :id');
            $del->execute(['id' => $idAut]);
            appRegistrarAuditoria('gestao-acolhidos', 'excluir', 'Autorização/restrição de visita excluída: #' . $idAut . '.', 'tbVisitanteAutorizacao', $idAut, null, $usuarioAtual);
            header('Location: ' . appTabUrl('controle-visitas.php?resultado=aut-excluida&subaba=autorizacoes#manutencao'));
            exit;
        }

        throw new InvalidArgumentException('Ação inválida.');
    } catch (InvalidArgumentException $e) {
        $erro = $e->getMessage();
    } catch (PDOException $e) {
        error_log('Falha no controle de visitas: ' . $e->getMessage());
        $erro = 'Não foi possível concluir a operação. Verifique os dados informados.';
    }
}

$idEditarVisita = is_scalar($_GET['editar'] ?? null) ? filter_var($_GET['editar'], FILTER_VALIDATE_INT) : false;
if (!$formVisitaEnviado && $idEditarVisita && $idEditarVisita > 0) {
    $stmtEd = $pdo->prepare(
        'SELECT v.*, uc.nomeCompleto AS criadoPorNome, ua.nomeCompleto AS alteradoPorNome
         FROM tbVisitaAcolhido v
         INNER JOIN tbUsuario uc ON uc.idUsuario = v.idUsuarioCriacao
         LEFT JOIN tbUsuario ua ON ua.idUsuario = v.idUsuarioAlteracao
         WHERE v.idVisita = :id LIMIT 1'
    );
    $stmtEd->execute(['id' => $idEditarVisita]);
    $visitaEdicao = $stmtEd->fetch(PDO::FETCH_ASSOC) ?: null;
}

$idEditarAut = is_scalar($_GET['editarAut'] ?? null) ? filter_var($_GET['editarAut'], FILTER_VALIDATE_INT) : false;
if (!$formAutEnviado && $idEditarAut && $idEditarAut > 0) {
    $stmtEdA = $pdo->prepare(
        'SELECT aut.*, uc.nomeCompleto AS criadoPorNome, ua.nomeCompleto AS alteradoPorNome
         FROM tbVisitanteAutorizacao aut
         INNER JOIN tbUsuario uc ON uc.idUsuario = aut.idUsuarioCriacao
         LEFT JOIN tbUsuario ua ON ua.idUsuario = aut.idUsuarioAlteracao
         WHERE aut.idAutorizacao = :id LIMIT 1'
    );
    $stmtEdA->execute(['id' => $idEditarAut]);
    $autorizacaoEdicao = $stmtEdA->fetch(PDO::FETCH_ASSOC) ?: null;
}

$formatarAuditoria = static function ($id, $nome, $data): string {
    if ($id === null || $nome === null || $data === null) {
        return '—';
    }
    $ts = strtotime((string) $data);
    return $ts === false ? '—' : (int) $id . ' - ' . $nome . ' - ' . date('d/m/Y H:i', $ts);
};
$visitaCriadoPor = !empty($visitaEdicao['idUsuarioCriacao'])
    ? $formatarAuditoria($visitaEdicao['idUsuarioCriacao'], $visitaEdicao['criadoPorNome'] ?? null, $visitaEdicao['criadoEm'] ?? null)
    : (int) $usuarioAtual['idUsuario'] . ' - ' . $usuarioAtual['nomeCompleto'] . ' - ' . date('d/m/Y H:i');
$visitaAlteradoPor = !empty($visitaEdicao['idUsuarioAlteracao'])
    ? $formatarAuditoria($visitaEdicao['idUsuarioAlteracao'], $visitaEdicao['alteradoPorNome'] ?? null, $visitaEdicao['atualizadoEm'] ?? null)
    : '—';
$autCriadoPor = !empty($autorizacaoEdicao['idUsuarioCriacao'])
    ? $formatarAuditoria($autorizacaoEdicao['idUsuarioCriacao'], $autorizacaoEdicao['criadoPorNome'] ?? null, $autorizacaoEdicao['criadoEm'] ?? null)
    : (int) $usuarioAtual['idUsuario'] . ' - ' . $usuarioAtual['nomeCompleto'] . ' - ' . date('d/m/Y H:i');
$autAlteradoPor = !empty($autorizacaoEdicao['idUsuarioAlteracao'])
    ? $formatarAuditoria($autorizacaoEdicao['idUsuarioAlteracao'], $autorizacaoEdicao['alteradoPorNome'] ?? null, $autorizacaoEdicao['atualizadoEm'] ?? null)
    : '—';

$acolhimentosAtivos = $pdo->query(
    'SELECT a.idAcolhimento, a.idAcolhido, a.dataEntrada, ac.nomeCompleto
     FROM tbAcolhimento a
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
     WHERE a.dataSaida IS NULL
     ORDER BY ac.nomeCompleto ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$todosAcolhidos = $pdo->query(
    'SELECT idAcolhido, nomeCompleto FROM tbAcolhido ORDER BY nomeCompleto ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$visitas = $pdo->query(
    'SELECT v.*, ac.nomeCompleto AS nomeAcolhido,
            u.nomeCompleto AS criadoPor
     FROM tbVisitaAcolhido v
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = v.idAcolhido
     INNER JOIN tbUsuario u ON u.idUsuario = v.idUsuarioCriacao
     ORDER BY (v.situacaoVisita = \'Em andamento\') DESC, v.dataHoraEntrada DESC, v.idVisita DESC
     LIMIT 300'
)->fetchAll(PDO::FETCH_ASSOC);

$autorizacoes = $pdo->query(
    'SELECT aut.*, ac.nomeCompleto AS nomeAcolhido
     FROM tbVisitanteAutorizacao aut
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = aut.idAcolhido
     ORDER BY aut.ativo DESC, aut.tipoPermissao DESC, ac.nomeCompleto ASC, aut.nomeVisitante ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$kpiEmAndamento = 0;
$kpiHoje = 0;
$kpiMes = 0;
$hojeYmd = date('Y-m-d');
$mesYm = date('Y-m');
foreach ($visitas as $v) {
    if ($v['situacaoVisita'] === 'Em andamento') {
        $kpiEmAndamento++;
    }
    if (str_starts_with((string) $v['dataHoraEntrada'], $hojeYmd)) {
        $kpiHoje++;
    }
    if (str_starts_with((string) $v['dataHoraEntrada'], $mesYm)) {
        $kpiMes++;
    }
}
$kpiRestricoes = count(array_filter(
    $autorizacoes,
    static fn (array $r): bool => (int) $r['ativo'] === 1 && $r['tipoPermissao'] === 'Restrito / Proibido'
));

$subabaInicial = ($formAutEnviado || $autorizacaoEdicao || ($_GET['subaba'] ?? '') === 'autorizacoes')
    ? 'autorizacoes'
    : 'visita';
$abaInicial = ($formVisitaEnviado || $formAutEnviado || $visitaEdicao || $autorizacaoEdicao || ($_GET['subaba'] ?? '') === 'autorizacoes' || ($_GET['aba'] ?? '') === 'manutencao')
    ? 'manutencao'
    : 'pesquisa';

$mensagens = [
    'visita-criada' => 'Visita registrada com sucesso.',
    'visita-atualizada' => 'Registro de visita atualizado.',
    'visita-encerrada' => 'Saída do visitante registrada e visita encerrada.',
    'visita-excluida' => 'Registro de visita excluído.',
    'aut-salva' => 'Autorização / restrição de visitante salva.',
    'aut-excluida' => 'Autorização / restrição removida.',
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
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Controle de Visitas</h1>

            <!-- KPIs -->
            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Visitas em andamento</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-900"><?php echo $kpiEmAndamento; ?></p>
                </div>
                <div class="rounded-xl border border-teal-200 bg-teal-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Visitas hoje</p>
                    <p class="mt-1 text-2xl font-bold text-teal-900"><?php echo $kpiHoje; ?></p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Visitas no mês</p>
                    <p class="mt-1 text-2xl font-bold text-slate-800"><?php echo $kpiMes; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiRestricoes > 0 ? 'border-rose-200 bg-rose-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiRestricoes > 0 ? 'text-rose-700' : 'text-slate-500'; ?>">Restrições judiciais ativas</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiRestricoes > 0 ? 'text-rose-900' : 'text-slate-800'; ?>"><?php echo $kpiRestricoes; ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO (Subabas: Registrar Visita | Autorizados e Restrições) -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <div class="mb-5 flex border-b border-gray-200" data-visita-subtabs data-initial="<?php echo appEscape($subabaInicial); ?>">
                    <button type="button" data-visita-subtab="visita" class="border-b-2 px-4 py-2 text-sm font-medium <?php echo $subabaInicial === 'visita' ? 'border-elo-teal text-elo-teal' : 'border-transparent text-gray-500 hover:text-gray-700'; ?>">
                        Registrar / Editar Visita
                    </button>
                    <button type="button" data-visita-subtab="autorizacoes" class="border-b-2 px-4 py-2 text-sm font-medium <?php echo $subabaInicial === 'autorizacoes' ? 'border-elo-teal text-elo-teal' : 'border-transparent text-gray-500 hover:text-gray-700'; ?>">
                        Autorizados e Restrições (<?php echo count($autorizacoes); ?>)
                    </button>
                </div>

                <!-- Subpainel 1: Formulário de Visita -->
                <section data-visita-subpanel="visita" <?php echo $subabaInicial === 'visita' ? '' : 'hidden'; ?> class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold"><?php echo !empty($visitaEdicao['idVisita']) ? 'Alterar registro de visita' : 'Registrar nova visita'; ?></h2>
                        <?php if (!empty($visitaEdicao['idVisita'])): ?>
                            <div class="flex items-center gap-3">
                                <?php if (($visitaEdicao['situacaoVisita'] ?? '') !== 'Bloqueada / Recusada'): ?>
                                    <button type="button" data-etiqueta-abrir="<?php echo (int) $visitaEdicao['idVisita']; ?>" class="inline-flex items-center gap-1.5 rounded border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100">
                                        <i class="ph ph-printer text-base" aria-hidden="true"></i> Etiqueta de visitante
                                    </button>
                                <?php endif; ?>
                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?aba=manutencao#manutencao')); ?>" class="text-sm font-medium text-elo-teal hover:underline">Nova visita</a>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!$acolhimentosAtivos && empty($visitaEdicao['idVisita'])): ?>
                        <p class="mb-4 rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">Não há acolhidos ativos no momento para registrar visitas.</p>
                    <?php endif; ?>
                    <form method="post" class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="salvarVisita">
                        <input type="hidden" name="idVisita" value="<?php echo (int) ($visitaEdicao['idVisita'] ?? 0); ?>">

                        <?php
                        $comboConfig = [
                            'id' => 'pesquisaAcolhimentoVisita',
                            'name' => 'idAcolhimento',
                            'hiddenId' => 'selectAcolhimentoVisita',
                            'wrapperClass' => 'md:col-span-2',
                            'label' => 'Acolhido (em acolhimento ativo) *',
                            'placeholder' => 'Pesquise ou selecione o acolhido...',
                            'required' => true,
                            'disabled' => !$acolhimentosAtivos,
                            'value' => (string) ($visitaEdicao['idAcolhimento'] ?? ''),
                            'options' => array_map(static fn (array $ac): array => [
                                'value' => (int) $ac['idAcolhimento'],
                                'label' => (string) $ac['nomeCompleto'],
                            ], $acolhimentosAtivos),
                        ];
                        include __DIR__ . '/../../../components/searchable-combobox.php';
                        ?>
                        <label class="text-sm font-medium text-gray-700">Situação da visita *
                            <select name="situacaoVisita" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                <?php foreach ($situacoesValidas as $sit): ?>
                                    <option value="<?php echo appEscape($sit); ?>" <?php echo ($visitaEdicao['situacaoVisita'] ?? 'Em andamento') === $sit ? 'selected' : ''; ?>><?php echo appEscape($sit); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <!-- Painel dinâmico de Restrições e Autorizados do Acolhido selecionado -->
                        <div id="painelRegrasVisitante" class="hidden space-y-2 md:col-span-2 lg:col-span-3">
                            <div id="boxRestricoesVisitante" class="hidden rounded-lg border-2 border-rose-300 bg-rose-50 p-3 text-xs text-rose-900"></div>
                            <div id="boxAutorizadosVisitante" class="hidden rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 text-xs text-emerald-900"></div>
                        </div>

                        <label class="text-sm font-medium text-gray-700">Nome do visitante *
                            <input name="nomeVisitante" id="inputNomeVisitante" required maxlength="150" value="<?php echo appEscape((string) ($visitaEdicao['nomeVisitante'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Parentesco / vínculo *
                            <input name="parentescoVinculo" id="inputParentescoVisitante" required maxlength="80" placeholder="Ex.: Mãe, Avó, Tia, Amigo, Advogado" value="<?php echo appEscape((string) ($visitaEdicao['parentescoVinculo'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">CPF / RG do visitante
                            <input name="documentoVisitante" id="inputDocVisitante" maxlength="30" value="<?php echo appEscape((string) ($visitaEdicao['documentoVisitante'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Telefone do visitante
                            <input name="telefoneVisitante" id="inputTelVisitante" maxlength="30" value="<?php echo appEscape((string) ($visitaEdicao['telefoneVisitante'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Data e hora de entrada *
                            <input type="datetime-local" name="dataHoraEntrada" required value="<?php echo appEscape($paraInputDateTime($visitaEdicao['dataHoraEntrada'] ?? date('Y-m-d H:i:s'))); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700">Data e hora de saída (opcional)
                            <input type="datetime-local" name="dataHoraSaida" value="<?php echo appEscape($paraInputDateTime($visitaEdicao['dataHoraSaida'] ?? null)); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-gray-700 md:col-span-2 lg:col-span-3">Observações da visita
                            <textarea name="observacoes" maxlength="500" rows="2" placeholder="Itens trazidos, comportamento, intercorrências ou motivo de recusa..." class="mt-1 w-full rounded border border-gray-300 px-3 py-2"><?php echo appEscape((string) ($visitaEdicao['observacoes'] ?? '')); ?></textarea>
                        </label>
                        <div class="grid gap-4 md:col-span-2 md:grid-cols-2 lg:col-span-3">
                            <label class="text-sm font-medium text-gray-700">Criado por
                                <input type="text" value="<?php echo appEscape($visitaCriadoPor); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                            </label>
                            <label class="text-sm font-medium text-gray-700">Alterado por
                                <input type="text" value="<?php echo appEscape($visitaAlteradoPor); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                            </label>
                        </div>
                        <div class="flex justify-end gap-2 md:col-span-2 lg:col-span-3">
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '#pesquisa')); ?>" class="rounded border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</a>
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                                <i class="ph ph-floppy-disk text-lg" aria-hidden="true"></i> Salvar visita
                            </button>
                        </div>
                    </form>
                </section>

                <!-- Subpainel 2: Autorizados e Restrições Judiciais -->
                <section data-visita-subpanel="autorizacoes" <?php echo $subabaInicial === 'autorizacoes' ? '' : 'hidden'; ?> class="space-y-5">
                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <div class="mb-4 flex items-center justify-between gap-2">
                            <h2 class="text-lg font-semibold"><?php echo !empty($autorizacaoEdicao['idAutorizacao']) ? 'Editar autorização / restrição' : 'Cadastrar visitante autorizado ou restrição judicial'; ?></h2>
                            <?php if (!empty($autorizacaoEdicao['idAutorizacao'])): ?>
                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?subaba=autorizacoes#manutencao')); ?>" class="text-sm font-medium text-elo-teal hover:underline">Novo cadastro</a>
                            <?php endif; ?>
                        </div>
                        <form method="post" class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                            <input type="hidden" name="acao" value="salvarAutorizacao">
                            <input type="hidden" name="idAutorizacao" value="<?php echo (int) ($autorizacaoEdicao['idAutorizacao'] ?? 0); ?>">
                            <?php
                            $comboConfig = [
                                'id' => 'pesquisaAcolhidoAut',
                                'name' => 'idAcolhidoAut',
                                'label' => 'Acolhido *',
                                'placeholder' => 'Pesquise ou selecione o acolhido...',
                                'required' => true,
                                'value' => (string) ($autorizacaoEdicao['idAcolhido'] ?? ''),
                                'options' => array_map(static fn (array $ac): array => [
                                    'value' => (int) $ac['idAcolhido'],
                                    'label' => (string) $ac['nomeCompleto'],
                                ], $todosAcolhidos),
                            ];
                            include __DIR__ . '/../../../components/searchable-combobox.php';
                            ?>
                            <label class="text-sm font-medium text-gray-700">Nome do visitante *
                                <input name="nomeVisitanteAut" required maxlength="150" value="<?php echo appEscape((string) ($autorizacaoEdicao['nomeVisitante'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                            <label class="text-sm font-medium text-gray-700">Tipo de permissão *
                                <select name="tipoPermissao" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                    <?php foreach ($tiposPermissaoValidos as $tp): ?>
                                        <option value="<?php echo appEscape($tp); ?>" <?php echo ($autorizacaoEdicao['tipoPermissao'] ?? 'Autorizado') === $tp ? 'selected' : ''; ?>><?php echo appEscape($tp); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="text-sm font-medium text-gray-700">Parentesco / vínculo *
                                <input name="parentescoAut" required maxlength="80" value="<?php echo appEscape((string) ($autorizacaoEdicao['parentescoVinculo'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                            <label class="text-sm font-medium text-gray-700">CPF / RG
                                <input name="documentoAut" maxlength="30" value="<?php echo appEscape((string) ($autorizacaoEdicao['documento'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                            <label class="text-sm font-medium text-gray-700">Telefone
                                <input name="telefoneAut" maxlength="30" value="<?php echo appEscape((string) ($autorizacaoEdicao['telefone'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                            <label class="text-sm font-medium text-gray-700 md:col-span-2 lg:col-span-3">Motivo / decisão judicial / observação
                                <input name="motivoObservacao" maxlength="500" placeholder="Ex.: Medida protetiva nº ... ou autorizado pela equipe técnica aos sábados" value="<?php echo appEscape((string) ($autorizacaoEdicao['motivoObservacao'] ?? '')); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                            </label>
                            <div class="grid gap-4 md:col-span-2 md:grid-cols-2 lg:col-span-3">
                                <label class="text-sm font-medium text-gray-700">Criado por
                                    <input type="text" value="<?php echo appEscape($autCriadoPor); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                                </label>
                                <label class="text-sm font-medium text-gray-700">Alterado por
                                    <input type="text" value="<?php echo appEscape($autAlteradoPor); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                                </label>
                            </div>
                            <label class="inline-flex items-center gap-2 text-sm font-medium text-gray-700">
                                <input type="checkbox" name="ativoAut" value="1" <?php echo !isset($autorizacaoEdicao['ativo']) || (int) $autorizacaoEdicao['ativo'] === 1 ? 'checked' : ''; ?> class="rounded border-gray-300 text-elo-teal">
                                Regra ativa
                            </label>
                            <div class="flex justify-end md:col-span-1 lg:col-span-2">
                                <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                                    <i class="ph ph-floppy-disk text-lg" aria-hidden="true"></i> Salvar regra
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-lg font-semibold">Lista de autorizados e restrições</h2>
                            <input data-filter-input="listaAutorizacoes" type="search" placeholder="Pesquisar regras..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[900px] text-left text-sm">
                                <thead class="border-b bg-gray-50 text-gray-600">
                                    <tr><th class="p-3">Acolhido</th><th class="p-3">Visitante</th><th class="p-3">Vínculo</th><th class="p-3">Permissão</th><th class="p-3">Motivo / Obs.</th><th class="p-3">Ações</th></tr>
                                </thead>
                                <tbody id="listaAutorizacoes">
                                    <?php foreach ($autorizacoes as $aut): ?>
                                        <tr class="border-b hover:bg-gray-50 <?php echo (int) $aut['ativo'] === 0 ? 'opacity-60' : ''; ?>">
                                            <td class="p-3 font-medium"><?php echo appEscape((string) $aut['nomeAcolhido']); ?></td>
                                            <td class="p-3">
                                                <p class="font-medium text-gray-800"><?php echo appEscape((string) $aut['nomeVisitante']); ?></p>
                                                <p class="text-xs text-gray-500"><?php echo appEscape((string) ($aut['documento'] ?: 'Sem doc.') . (!empty($aut['telefone']) ? ' · ' . $aut['telefone'] : '')); ?></p>
                                            </td>
                                            <td class="p-3"><?php echo appEscape((string) $aut['parentescoVinculo']); ?></td>
                                            <td class="whitespace-nowrap p-3">
                                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?php echo $aut['tipoPermissao'] === 'Restrito / Proibido' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'; ?>">
                                                    <?php echo appEscape((string) $aut['tipoPermissao']); ?>
                                                </span>
                                                <?php if ((int) $aut['ativo'] === 0): ?><span class="ml-1 text-xs text-gray-400">(Inativa)</span><?php endif; ?>
                                            </td>
                                            <td class="max-w-xs p-3 text-xs text-gray-600"><?php echo appEscape((string) ($aut['motivoObservacao'] ?: '—')); ?></td>
                                            <td class="whitespace-nowrap p-3">
                                                <div class="flex items-center gap-2">
                                                    <a href="<?php echo appEscape(appTabUrl($urlAtual . '?editarAut=' . (int) $aut['idAutorizacao'] . '&subaba=autorizacoes#manutencao')); ?>" class="inline-flex h-8 w-8 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/10" aria-label="Editar regra"><i class="ph ph-pencil-simple text-base" aria-hidden="true"></i></a>
                                                    <form method="post" data-confirm="Excluir esta autorização/restrição?">
                                                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                        <input type="hidden" name="acao" value="excluirAutorizacao">
                                                        <input type="hidden" name="idAutorizacao" value="<?php echo (int) $aut['idAutorizacao']; ?>">
                                                        <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50" aria-label="Excluir regra"><i class="ph ph-trash text-base" aria-hidden="true"></i></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$autorizacoes): ?>
                                        <tr><td colspan="6" class="p-8 text-center text-gray-500">Nenhuma autorização ou restrição cadastrada.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </section>

            <!-- ABA PESQUISA -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Histórico de visitas</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaVisitas" type="search" placeholder="Pesquisar acolhido, visitante..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '?subaba=autorizacoes#manutencao')); ?>" class="rounded border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-800 hover:bg-rose-100">Autorizados / Restrições</a>
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Registrar visita</button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1050px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr><th class="p-3">Acolhido</th><th class="p-3">Visitante</th><th class="p-3">Vínculo</th><th class="p-3">Entrada</th><th class="p-3">Saída</th><th class="p-3">Situação</th><th class="p-3">Ações</th></tr>
                            </thead>
                            <tbody id="listaVisitas">
                                <?php foreach ($visitas as $v): ?>
                                    <?php
                                    $badgeSit = $v['situacaoVisita'] === 'Em andamento'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : ($v['situacaoVisita'] === 'Bloqueada / Recusada' ? 'bg-rose-100 text-rose-800' : 'bg-gray-100 text-gray-700');
                                    ?>
                                    <tr class="border-b hover:bg-gray-50">
                                        <td class="p-3 font-medium text-gray-800"><?php echo appEscape((string) $v['nomeAcolhido']); ?><span class="block text-xs font-normal text-gray-500">Acolhimento #<?php echo (int) $v['idAcolhimento']; ?></span></td>
                                        <td class="p-3">
                                            <p class="font-medium text-gray-800"><?php echo appEscape((string) $v['nomeVisitante']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo appEscape((string) ($v['documentoVisitante'] ?: '—') . (!empty($v['telefoneVisitante']) ? ' · ' . $v['telefoneVisitante'] : '')); ?></p>
                                        </td>
                                        <td class="p-3"><?php echo appEscape((string) $v['parentescoVinculo']); ?></td>
                                        <td class="whitespace-nowrap p-3"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $v['dataHoraEntrada']))); ?></td>
                                        <td class="whitespace-nowrap p-3"><?php echo $v['dataHoraSaida'] !== null ? appEscape(date('d/m/Y H:i', strtotime((string) $v['dataHoraSaida']))) : '—'; ?></td>
                                        <td class="whitespace-nowrap p-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold <?php echo $badgeSit; ?>"><?php echo appEscape((string) $v['situacaoVisita']); ?></span></td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-2">
                                                <?php if ($v['situacaoVisita'] === 'Em andamento'): ?>
                                                    <form method="post" data-confirm="Registrar saída e encerrar esta visita agora?">
                                                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                        <input type="hidden" name="acao" value="encerrarVisita">
                                                        <input type="hidden" name="idVisita" value="<?php echo (int) $v['idVisita']; ?>">
                                                        <button type="submit" class="inline-flex items-center gap-1 rounded border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100">
                                                            <i class="ph ph-check-circle text-base" aria-hidden="true"></i> Encerrar
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($v['situacaoVisita'] !== 'Bloqueada / Recusada'): ?>
                                                    <button type="button" data-etiqueta-abrir="<?php echo (int) $v['idVisita']; ?>" class="inline-flex items-center gap-1 rounded border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100" title="Imprimir etiqueta térmica de visitante">
                                                        <i class="ph ph-printer text-base" aria-hidden="true"></i> Etiqueta
                                                    </button>
                                                <?php endif; ?>
                                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . (int) $v['idVisita'] . '#manutencao')); ?>" class="inline-flex h-8 w-8 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/10" aria-label="Editar visita"><i class="ph ph-pencil-simple text-base" aria-hidden="true"></i></a>
                                                <form method="post" data-confirm="Excluir este registro de visita?">
                                                    <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                    <input type="hidden" name="acao" value="excluirVisita">
                                                    <input type="hidden" name="idVisita" value="<?php echo (int) $v['idVisita']; ?>">
                                                    <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50" aria-label="Excluir visita"><i class="ph ph-trash text-base" aria-hidden="true"></i></button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$visitas): ?>
                                    <tr><td colspan="7" class="p-8 text-center text-gray-500">Nenhuma visita registrada até o momento.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        </main>
    </div>
    <!-- Modal de Etiqueta Térmica de Visitante -->
    <div id="modalEtiquetaPortaria" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4" role="dialog" aria-modal="true" aria-labelledby="tituloModalEtiqueta">
        <div class="flex w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3.5">
                <div class="flex items-center gap-2">
                    <i class="ph ph-identification-badge text-xl text-elo-teal" aria-hidden="true"></i>
                    <h2 id="tituloModalEtiqueta" class="text-base font-bold text-gray-800">Etiqueta Térmica — Visitante</h2>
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
                <iframe id="iframeEtiquetaPortaria" title="Pré-visualização da etiqueta térmica" class="h-[340px] w-full border-0"></iframe>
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
            // Modal de etiqueta térmica de visitante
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
                p.set('tipo', 'visita');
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

            // Subabas
            const subtabs = document.querySelector('[data-visita-subtabs]');
            if (subtabs) {
                const btns = Array.from(subtabs.querySelectorAll('[data-visita-subtab]'));
                const panels = Array.from(document.querySelectorAll('[data-visita-subpanel]'));
                const activate = (name) => {
                    btns.forEach((b) => {
                        const on = b.dataset.visitaSubtab === name;
                        b.classList.toggle('border-elo-teal', on);
                        b.classList.toggle('text-elo-teal', on);
                        b.classList.toggle('border-transparent', !on);
                        b.classList.toggle('text-gray-500', !on);
                    });
                    panels.forEach((p) => { p.hidden = p.dataset.visitaSubpanel !== name; });
                };
                btns.forEach((b) => b.addEventListener('click', () => activate(b.dataset.visitaSubtab)));
            }

            // Busca dinâmica de autorizados e restrições ao escolher acolhido
            const selAcolhimento = document.getElementById('selectAcolhimentoVisita');
            const painelRegras = document.getElementById('painelRegrasVisitante');
            const boxRestr = document.getElementById('boxRestricoesVisitante');
            const boxAut = document.getElementById('boxAutorizadosVisitante');
            const inpNome = document.getElementById('inputNomeVisitante');
            const inpParentesco = document.getElementById('inputParentescoVisitante');
            const inpDoc = document.getElementById('inputDocVisitante');
            const inpTel = document.getElementById('inputTelVisitante');
            const csrfToken = <?php echo json_encode(appCsrfToken(), JSON_THROW_ON_ERROR); ?>;
            const tabToken = <?php echo json_encode((string) (appCurrentTabToken() ?? ''), JSON_THROW_ON_ERROR); ?>;

            const carregarRegras = async () => {
                if (!selAcolhimento || !painelRegras) return;
                const val = selAcolhimento.value;
                if (!val) {
                    painelRegras.classList.add('hidden');
                    return;
                }
                const body = new FormData();
                body.set('csrfToken', csrfToken);
                if (tabToken) body.set('tabToken', tabToken);
                body.set('acao', 'buscarAutorizacoesAcolhido');
                body.set('idAcolhimento', val);
                try {
                    const r = await fetch(window.location.href, { method: 'POST', body, credentials: 'same-origin' });
                    const data = await r.json();
                    boxRestr.replaceChildren();
                    boxAut.replaceChildren();
                    let temAlgo = false;
                    if (data.restritos && data.restritos.length) {
                        temAlgo = true;
                        const titulo = document.createElement('p');
                        titulo.className = 'mb-1.5 font-bold text-rose-800';
                        titulo.textContent = '⚠ RESTRIÇÃO / PROIBIÇÃO DE VISITA PARA ESTE ACOLHIDO:';
                        boxRestr.append(titulo);
                        data.restritos.forEach((item) => {
                            const p = document.createElement('p');
                            p.textContent = `• ${item.nomeVisitante} (${item.parentescoVinculo})` + (item.documento ? ` — Doc: ${item.documento}` : '') + (item.motivoObservacao ? ` — ${item.motivoObservacao}` : '');
                            boxRestr.append(p);
                        });
                        boxRestr.classList.remove('hidden');
                    } else {
                        boxRestr.classList.add('hidden');
                    }
                    if (data.autorizados && data.autorizados.length) {
                        temAlgo = true;
                        const titulo = document.createElement('p');
                        titulo.className = 'mb-2 font-semibold text-emerald-900';
                        titulo.textContent = 'Visitantes autorizados (clique para preencher rapidamente):';
                        boxAut.append(titulo);
                        const wrap = document.createElement('div');
                        wrap.className = 'flex flex-wrap gap-1.5';
                        data.autorizados.forEach((item) => {
                            const b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'rounded-full border border-emerald-300 bg-white px-2.5 py-1 text-xs font-medium text-emerald-800 hover:bg-emerald-100';
                            b.textContent = `${item.nomeVisitante} (${item.parentescoVinculo})`;
                            b.addEventListener('click', () => {
                                if (inpNome) inpNome.value = item.nomeVisitante || '';
                                if (inpParentesco) inpParentesco.value = item.parentescoVinculo || '';
                                if (inpDoc) inpDoc.value = item.documento || '';
                                if (inpTel) inpTel.value = item.telefone || '';
                            });
                            wrap.append(b);
                        });
                        boxAut.append(wrap);
                        boxAut.classList.remove('hidden');
                    } else {
                        boxAut.classList.add('hidden');
                    }
                    painelRegras.classList.toggle('hidden', !temAlgo);
                } catch {}
            };
            selAcolhimento?.addEventListener('change', carregarRegras);
            if (selAcolhimento?.value) carregarRegras();
        })();
    </script>
</body>
</html>
