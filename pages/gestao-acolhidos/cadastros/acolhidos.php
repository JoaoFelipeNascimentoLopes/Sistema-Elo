<?php
require_once __DIR__ . '/../../../auth/access.php';
require_once __DIR__ . '/../../../auth/acolhido-fotos.php';
require_once __DIR__ . '/../../../auth/acolhido-documentos.php';
$usuarioAtual = appRequirePage('gestao-acolhidos.cadastros/acolhidos');
$tiposDocumentoAcolhido = [
    'RG / Identidade',
    'CPF',
    'Certidão de Nascimento',
    'Cartão SUS',
    'Guia de Acolhimento',
    'Ofício / Decisão Judicial',
    'Laudo / Receita Médica',
    'Histórico Escolar',
    'Outros',
];
$pdo = appPdo();
$baseUrl = appBaseUrl();
$erro = '';
$resultado = is_scalar($_GET['resultado'] ?? null) ? (string) $_GET['resultado'] : '';
$idEdicaoInput = $_GET['editar'] ?? null;
$idEdicao = is_scalar($idEdicaoInput) ? filter_var($idEdicaoInput, FILTER_VALIDATE_INT) : false;
$dadosAcolhido = [
    'idAcolhido' => 0, 'nomeCompleto' => '', 'cpf' => '', 'rg' => '',
    'dataNascimento' => '', 'sexo' => 'Não informado', 'nomeMae' => '',
    'maeDesconhecida' => 0, 'nomePai' => '', 'paiDesconhecido' => 0,
    'caminhoFoto' => null, 'moradorRua' => 0, 'localMoradia' => '',
    'cep' => '', 'logradouro' => '', 'numero' => '', 'complemento' => '',
    'bairro' => '', 'cidade' => '', 'uf' => '',
];
$dadosFicha = [
    'idFichaMedica' => 0, 'idAcolhido' => 0, 'tipoSanguineo' => 'Não informado',
    'alergias' => [], 'dependencias' => [], 'relevanciasClinicas' => [],
    'dataRegistro' => date('Y-m-d'),
];
$formAcolhidoFoiEnviado = false;
$formFichaFoiEnviado = false;
$formDocumentoFoiEnviado = false;
$podeGerenciarFicha = false;
$fotoNovaRelativa = null;
$documentoNovoRelativo = null;

$textoPost = static function (string $campo): string {
    $valor = $_POST[$campo] ?? '';
    return is_scalar($valor) ? trim((string) $valor) : '';
};
$validarData = static function (string $data): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
    return $date !== false && $date->format('Y-m-d') === $data;
};
$formatarAuditoria = static function ($idUsuario, $nomeUsuario, $dataHora): string {
    if ($idUsuario === null || $nomeUsuario === null || $dataHora === null) {
        return '—';
    }

    $timestamp = strtotime((string) $dataHora);
    if ($timestamp === false) {
        return '—';
    }

    return (int) $idUsuario . ' - ' . (string) $nomeUsuario . ' - ' . date('d/m/Y H:i', $timestamp);
};
$validarCpf = static function (string $cpf): bool {
    if (!preg_match('/^\d{11}$/', $cpf) || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    $digits = array_map('intval', str_split($cpf));
    foreach ([9, 10] as $position) {
        $sum = 0;
        for ($index = 0; $index < $position; $index++) {
            $sum += $digits[$index] * ($position + 1 - $index);
        }
        $remainder = ($sum * 10) % 11;
        if ($digits[$position] !== ($remainder === 10 ? 0 : $remainder)) {
            return false;
        }
    }
    return true;
};
$decodificarTags = static function (string $json, string $rotulo): array {
    try {
        $tags = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new InvalidArgumentException('Confira as tags do campo ' . $rotulo . '.');
    }
    if (!is_array($tags) || count($tags) > 50) {
        throw new InvalidArgumentException('O campo ' . $rotulo . ' pode conter até 50 tags.');
    }
    $resultadoTags = [];
    foreach ($tags as $tag) {
        if (!is_string($tag)) {
            throw new InvalidArgumentException('Confira as tags do campo ' . $rotulo . '.');
        }
        $tag = trim($tag);
        if ($tag === '') {
            continue;
        }
        if (mb_strlen($tag, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Cada item de ' . $rotulo . ' deve ter até 120 caracteres.');
        }
        $tag = mb_strtoupper($tag, 'UTF-8');
        $normalizada = $tag;
        if (!isset($resultadoTags[$normalizada])) {
            $resultadoTags[$normalizada] = $tag;
        }
    }
    return array_values($resultadoTags);
};
$valorCheckbox = static fn (string $campo): int => isset($_POST[$campo]) ? 1 : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acaoInput = $_POST['acao'] ?? '';
    $acao = is_scalar($acaoInput) ? (string) $acaoInput : '';

    if ($acao === 'buscarLinhaDoTempo') {
        header('Content-Type: application/json; charset=UTF-8');
        $idTimeline = filter_var($textoPost('idAcolhido'), FILTER_VALIDATE_INT);
        if (!$idTimeline || $idTimeline < 1) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Acolhido inválido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            $stmtAc = $pdo->prepare(
                'SELECT idAcolhido, nomeCompleto, dataNascimento, caminhoFoto
                 FROM tbAcolhido WHERE idAcolhido = :id LIMIT 1'
            );
            $stmtAc->execute(['id' => $idTimeline]);
            $acRow = $stmtAc->fetch(PDO::FETCH_ASSOC);
            if (!$acRow) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'message' => 'Acolhido não encontrado.'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $formatarDuracao = static function (int $dias): string {
                if ($dias <= 0) {
                    return 'Menos de 1 dia';
                }
                if ($dias === 1) {
                    return '1 dia';
                }
                if ($dias < 30) {
                    return $dias . ' dias';
                }
                $anos = intdiv($dias, 365);
                $restoAnos = $dias % 365;
                $meses = intdiv($restoAnos, 30);
                $d = $restoAnos % 30;
                $partes = [];
                if ($anos > 0) {
                    $partes[] = $anos . ($anos === 1 ? ' ano' : ' anos');
                }
                if ($meses > 0) {
                    $partes[] = $meses . ($meses === 1 ? ' mês' : ' meses');
                }
                if ($d > 0) {
                    $partes[] = $d . ($d === 1 ? ' dia' : ' dias');
                }
                return implode(' e ', $partes) . ' (' . $dias . ' dias)';
            };
            $contarJson = static function (?string $raw): int {
                if (!is_string($raw) || trim($raw) === '') {
                    return 0;
                }
                try {
                    $arr = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                    return is_array($arr) ? count($arr) : 0;
                } catch (Throwable) {
                    return 0;
                }
            };

            $stmtAdm = $pdo->prepare(
                'SELECT a.*, u.nomeCompleto AS criadoPor
                 FROM tbAcolhimento a
                 INNER JOIN tbUsuario u ON u.idUsuario = a.idUsuarioCriacao
                 WHERE a.idAcolhido = :id
                 ORDER BY a.dataEntrada DESC, a.idAcolhimento DESC'
            );
            $stmtAdm->execute(['id' => $idTimeline]);
            $admRows = $stmtAdm->fetchAll(PDO::FETCH_ASSOC);

            $leitosPorAdm = [];
            $leitoAtualTexto = null;
            if ($admRows) {
                $stmtLeitos = $pdo->prepare(
                    'SELECT h.idAcolhimento, h.blocoSnapshot, h.quartoSnapshot, h.leitoSnapshot,
                            h.inicioEm, h.fimEm, h.observacoes
                     FROM tbAcomodacaoAcolhido h
                     INNER JOIN tbAcolhimento a ON a.idAcolhimento = h.idAcolhimento
                     WHERE a.idAcolhido = :id
                     ORDER BY h.inicioEm ASC, h.idAcomodacao ASC'
                );
                $stmtLeitos->execute(['id' => $idTimeline]);
                foreach ($stmtLeitos->fetchAll(PDO::FETCH_ASSOC) as $lRow) {
                    $admId = (int) $lRow['idAcolhimento'];
                    $local = $lRow['blocoSnapshot'] . ' › Quarto ' . $lRow['quartoSnapshot'] . ' › Leito ' . $lRow['leitoSnapshot'];
                    if ($lRow['fimEm'] === null) {
                        $leitoAtualTexto = $local;
                    }
                    $leitosPorAdm[$admId][] = [
                        'local' => $local,
                        'inicio' => date('d/m/Y H:i', strtotime((string) $lRow['inicioEm'])),
                        'fim' => $lRow['fimEm'] !== null ? date('d/m/Y H:i', strtotime((string) $lRow['fimEm'])) : 'Atual',
                        'atual' => $lRow['fimEm'] === null,
                        'observacoes' => (string) ($lRow['observacoes'] ?? ''),
                    ];
                }
            }

            $podeAcolhimento = appCanAccess('gestao-acolhidos.movimentacoes/acolhimento', $usuarioAtual);
            $totalDiasAcumulados = 0;
            $ativoAgora = false;
            $itensTimeline = [];
            foreach ($admRows as $adm) {
                $admId = (int) $adm['idAcolhimento'];
                $emAndamento = $adm['dataSaida'] === null;
                if ($emAndamento) {
                    $ativoAgora = true;
                }
                $dIn = new DateTimeImmutable((string) $adm['dataEntrada']);
                $dOut = $emAndamento ? new DateTimeImmutable('today') : new DateTimeImmutable((string) $adm['dataSaida']);
                $dias = $dOut >= $dIn ? (int) $dIn->diff($dOut)->days : 0;
                $totalDiasAcumulados += $dias;
                $itensTimeline[] = [
                    'id' => $admId,
                    'dataEntrada' => $dIn->format('d/m/Y'),
                    'dataSaida' => $emAndamento ? null : $dOut->format('d/m/Y'),
                    'emAndamento' => $emAndamento,
                    'dias' => $dias,
                    'tempoTexto' => $formatarDuracao($dias),
                    'motivoEntrada' => (string) $adm['motivoEntrada'],
                    'motivoSaida' => (string) ($adm['motivoSaida'] ?? ''),
                    'responsavelJudicial' => (string) ($adm['responsavelJudicial'] ?? ''),
                    'processoJudicial' => (string) ($adm['processoJudicial'] ?? ''),
                    'qtdEntrada' => $contarJson((string) $adm['inventarioPertences']),
                    'qtdSaida' => $adm['inventarioSaida'] !== null ? $contarJson((string) $adm['inventarioSaida']) : null,
                    'criadoPor' => (string) $adm['criadoPor'],
                    'leitos' => $leitosPorAdm[$admId] ?? [],
                    'termoEntradaUrl' => $podeAcolhimento ? appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/termo-acolhimento.php?id=' . $admId . '&tipo=entrada') : null,
                    'termoEntradaDl' => $podeAcolhimento ? appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/termo-acolhimento.php?id=' . $admId . '&tipo=entrada&download=1') : null,
                    'termoSaidaUrl' => ($podeAcolhimento && !$emAndamento) ? appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/termo-acolhimento.php?id=' . $admId . '&tipo=desligamento') : null,
                    'termoSaidaDl' => ($podeAcolhimento && !$emAndamento) ? appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/termo-acolhimento.php?id=' . $admId . '&tipo=desligamento&download=1') : null,
                    'editarUrl' => $podeAcolhimento ? appTabUrl($baseUrl . '/pages/gestao-acolhidos/movimentacoes/acolhimento.php?editar=' . $admId . '#manutencao') : null,
                ];
            }

            $totalFichas = (int) $pdo->query('SELECT COUNT(*) FROM tbFichaMedica WHERE idAcolhido = ' . (int) $idTimeline)->fetchColumn();
            $totalDocs = 0;
            try {
                $totalDocs = (int) $pdo->query('SELECT COUNT(*) FROM tbDocumentoAcolhido WHERE idAcolhido = ' . (int) $idTimeline)->fetchColumn();
            } catch (Throwable) {
            }
            $nasc = new DateTimeImmutable((string) $acRow['dataNascimento']);
            $idade = $nasc->diff(new DateTimeImmutable('today'))->y;

            echo json_encode([
                'ok' => true,
                'acolhido' => [
                    'id' => (int) $acRow['idAcolhido'],
                    'nome' => (string) $acRow['nomeCompleto'],
                    'nascimento' => $nasc->format('d/m/Y'),
                    'idade' => $idade,
                    'fotoUrl' => !empty($acRow['caminhoFoto']) ? appTabUrl($baseUrl . '/auth/acolhido-foto.php?id=' . (int) $acRow['idAcolhido']) : null,
                ],
                'resumo' => [
                    'totalAcolhimentos' => count($itensTimeline),
                    'totalDiasAcumulados' => $totalDiasAcumulados,
                    'tempoAcumuladoTexto' => count($itensTimeline) > 0 ? $formatarDuracao($totalDiasAcumulados) : '0 dias',
                    'ativoAgora' => $ativoAgora,
                    'leitoAtual' => $leitoAtualTexto,
                    'totalFichas' => $totalFichas,
                    'totalDocumentos' => $totalDocs,
                ],
                'acolhimentos' => $itensTimeline,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            error_log('Falha ao carregar linha do tempo do acolhido: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Não foi possível carregar a linha do tempo.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    try {
        if ($acao === 'salvarAcolhido') {
            $formAcolhidoFoiEnviado = true;
            $idInput = $textoPost('idAcolhido');
            $idAcolhido = $idInput === '' ? 0 : filter_var($idInput, FILTER_VALIDATE_INT);
            $nomeCompleto = $textoPost('nomeCompleto');
            $cpf = preg_replace('/\D+/', '', $textoPost('cpf')) ?? '';
            $rg = $textoPost('rg');
            $dataNascimento = $textoPost('dataNascimento');
            $sexo = $textoPost('sexo');
            $maeDesconhecida = $valorCheckbox('maeDesconhecida');
            $paiDesconhecido = $valorCheckbox('paiDesconhecido');
            $nomeMae = $maeDesconhecida ? '' : $textoPost('nomeMae');
            $nomePai = $paiDesconhecido ? '' : $textoPost('nomePai');
            $moradorRua = $valorCheckbox('moradorRua');
            $localMoradia = $moradorRua ? $textoPost('localMoradia') : '';
            $cep = $moradorRua ? '' : (preg_replace('/\D+/', '', $textoPost('cep')) ?? '');
            $logradouro = $moradorRua ? '' : $textoPost('logradouro');
            $numero = $moradorRua ? '' : $textoPost('numero');
            $complemento = $moradorRua ? '' : $textoPost('complemento');
            $bairro = $moradorRua ? '' : $textoPost('bairro');
            $cidade = $moradorRua ? '' : $textoPost('cidade');
            $uf = $moradorRua ? '' : strtoupper($textoPost('uf'));
            $removerFoto = $valorCheckbox('removerFoto') === 1;
            $uploadFoto = $_FILES['foto'] ?? null;
            $temUploadFoto = is_array($uploadFoto) && ($uploadFoto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $dadosAcolhido = [
                'idAcolhido' => $idAcolhido !== false ? (int) $idAcolhido : 0,
                'nomeCompleto' => $nomeCompleto, 'cpf' => $cpf, 'rg' => $rg,
                'dataNascimento' => $dataNascimento, 'sexo' => $sexo,
                'nomeMae' => $nomeMae, 'maeDesconhecida' => $maeDesconhecida,
                'nomePai' => $nomePai, 'paiDesconhecido' => $paiDesconhecido,
                'caminhoFoto' => null, 'moradorRua' => $moradorRua,
                'localMoradia' => $localMoradia, 'cep' => $cep,
                'logradouro' => $logradouro, 'numero' => $numero,
                'complemento' => $complemento, 'bairro' => $bairro,
                'cidade' => $cidade, 'uf' => $uf,
            ];

            if ($idAcolhido === false || $idAcolhido < 0
                || $nomeCompleto === '' || mb_strlen($nomeCompleto, 'UTF-8') > 150
                || ($cpf !== '' && !$validarCpf($cpf))
                || mb_strlen($rg, 'UTF-8') > 30
                || !$validarData($dataNascimento) || $dataNascimento > date('Y-m-d')
                || !in_array($sexo, ['Feminino', 'Masculino', 'Outro', 'Não informado'], true)
                || (!$maeDesconhecida && ($nomeMae === '' || mb_strlen($nomeMae, 'UTF-8') > 150))
                || (!$paiDesconhecido && ($nomePai === '' || mb_strlen($nomePai, 'UTF-8') > 150))
                || ($localMoradia !== '' && mb_strlen($localMoradia, 'UTF-8') > 255)
                || ($cep !== '' && !preg_match('/^\d{8}$/', $cep))
                || mb_strlen($logradouro, 'UTF-8') > 150
                || mb_strlen($numero, 'UTF-8') > 20
                || mb_strlen($complemento, 'UTF-8') > 100
                || mb_strlen($bairro, 'UTF-8') > 100
                || mb_strlen($cidade, 'UTF-8') > 100
                || ($uf !== '' && !preg_match('/^[A-Z]{2}$/', $uf))
                || ($removerFoto && $temUploadFoto)) {
                throw new InvalidArgumentException('Confira os dados obrigatórios, os documentos e o endereço informados.');
            }
            if (($idAcolhido > 0 && ($idEdicao === false || $idAcolhido !== $idEdicao))
                || ($idAcolhido === 0 && $idEdicao !== false && $idEdicao > 0)) {
                throw new InvalidArgumentException('Abra um cadastro existente pela opção Editar ou use Novo cadastro para iniciar um registro.');
            }

            $fotoAnterior = null;
            if ($idAcolhido > 0) {
                $fotoStatement = $pdo->prepare('SELECT caminhoFoto FROM tbAcolhido WHERE idAcolhido = :id');
                $fotoStatement->execute(['id' => $idAcolhido]);
                $fotoAnterior = $fotoStatement->fetchColumn();
                if ($fotoAnterior === false) {
                    throw new InvalidArgumentException('Acolhido não encontrado.');
                }
            }

            if ($temUploadFoto) {
                $fotoNovaRelativa = appValidarUploadFotoAcolhido($uploadFoto);
            }
            $caminhoFoto = $removerFoto
                ? null
                : ($fotoNovaRelativa ?? (is_string($fotoAnterior) ? $fotoAnterior : null));
            $dadosAcolhido['caminhoFoto'] = $caminhoFoto;
            $valores = [
                'nomeCompleto' => $nomeCompleto,
                'cpf' => $cpf !== '' ? $cpf : null,
                'rg' => $rg !== '' ? $rg : null,
                'dataNascimento' => $dataNascimento,
                'sexo' => $sexo,
                'nomeMae' => $maeDesconhecida ? null : $nomeMae,
                'maeDesconhecida' => $maeDesconhecida,
                'nomePai' => $paiDesconhecido ? null : $nomePai,
                'paiDesconhecido' => $paiDesconhecido,
                'caminhoFoto' => $caminhoFoto,
                'moradorRua' => $moradorRua,
                'localMoradia' => $localMoradia !== '' ? $localMoradia : null,
                'cep' => $cep !== '' ? $cep : null,
                'logradouro' => $logradouro !== '' ? $logradouro : null,
                'numero' => $numero !== '' ? $numero : null,
                'complemento' => $complemento !== '' ? $complemento : null,
                'bairro' => $bairro !== '' ? $bairro : null,
                'cidade' => $cidade !== '' ? $cidade : null,
                'uf' => $uf !== '' ? $uf : null,
            ];

            if ($idAcolhido > 0) {
                $statement = $pdo->prepare(
                    'UPDATE tbAcolhido
                     SET nomeCompleto = :nomeCompleto, cpf = :cpf, rg = :rg,
                         dataNascimento = :dataNascimento, sexo = :sexo,
                         nomeMae = :nomeMae, maeDesconhecida = :maeDesconhecida,
                         nomePai = :nomePai, paiDesconhecido = :paiDesconhecido,
                         caminhoFoto = :caminhoFoto, moradorRua = :moradorRua,
                         localMoradia = :localMoradia, cep = :cep, logradouro = :logradouro,
                         numero = :numero, complemento = :complemento, bairro = :bairro,
                         cidade = :cidade, uf = :uf, idUsuarioAlteracao = :idUsuarioAlteracao
                     WHERE idAcolhido = :idAcolhido'
                );
                $statement->execute($valores + [
                    'idUsuarioAlteracao' => (int) $usuarioAtual['idUsuario'],
                    'idAcolhido' => $idAcolhido,
                ]);
                if ($statement->rowCount() === 0) {
                    $exists = $pdo->prepare('SELECT 1 FROM tbAcolhido WHERE idAcolhido = :id');
                    $exists->execute(['id' => $idAcolhido]);
                    if (!$exists->fetchColumn()) {
                        throw new InvalidArgumentException('Acolhido não encontrado.');
                    }
                }
                $fotoFoiSubstituida = $fotoNovaRelativa !== null;
                $fotoNovaRelativa = null;
                if (($fotoFoiSubstituida || $removerFoto) && is_string($fotoAnterior)) {
                    appRemoverFotoAcolhido($fotoAnterior);
                }
                header('Location: ' . appTabUrl(
                    'acolhidos.php?resultado=acolhido-atualizado&editar=' . $idAcolhido . '&subaba=acolhidos#manutencao'
                ));
                exit;
            }

            $statement = $pdo->prepare(
                'INSERT INTO tbAcolhido
                    (nomeCompleto, cpf, rg, dataNascimento, sexo, nomeMae, maeDesconhecida,
                     nomePai, paiDesconhecido, caminhoFoto, moradorRua, localMoradia, cep,
                     logradouro, numero, complemento, bairro, cidade, uf, idUsuarioCriacao)
                 VALUES
                    (:nomeCompleto, :cpf, :rg, :dataNascimento, :sexo, :nomeMae, :maeDesconhecida,
                     :nomePai, :paiDesconhecido, :caminhoFoto, :moradorRua, :localMoradia, :cep,
                     :logradouro, :numero, :complemento, :bairro, :cidade, :uf, :idUsuarioCriacao)'
            );
            $statement->execute($valores + ['idUsuarioCriacao' => (int) $usuarioAtual['idUsuario']]);
            $fotoNovaRelativa = null;
            header('Location: ' . appTabUrl('acolhidos.php?resultado=acolhido-criado#pesquisa'));
            exit;
        }

        if ($acao === 'salvarFicha') {
            $formFichaFoiEnviado = true;
            $idInput = $textoPost('idFichaModelo');
            $idFichaModelo = $idInput === '' ? 0 : filter_var($idInput, FILTER_VALIDATE_INT);
            $idAcolhidoInput = filter_var($textoPost('idAcolhido'), FILTER_VALIDATE_INT);
            $tipoSanguineo = $textoPost('tipoSanguineo');
            $dataRegistro = $textoPost('dataRegistro');
            $alergias = $decodificarTags($textoPost('alergiasJson'), 'alergias');
            $dependencias = $decodificarTags($textoPost('dependenciasJson'), 'dependências');
            $relevancias = $decodificarTags($textoPost('relevanciasClinicasJson'), 'relevâncias clínicas');
            $dadosFicha = [
                'idFichaMedica' => $idFichaModelo !== false ? (int) $idFichaModelo : 0,
                'idAcolhido' => $idAcolhidoInput !== false ? (int) $idAcolhidoInput : 0,
                'tipoSanguineo' => $tipoSanguineo, 'alergias' => $alergias,
                'dependencias' => $dependencias, 'relevanciasClinicas' => $relevancias,
                'dataRegistro' => $dataRegistro,
            ];
            if ($idFichaModelo === false || $idFichaModelo < 0 || !$idAcolhidoInput || $idAcolhidoInput < 1
                || !in_array($tipoSanguineo, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Não informado'], true)
                || !$validarData($dataRegistro) || $dataRegistro > date('Y-m-d')) {
                throw new InvalidArgumentException('Confira o acolhido, o tipo sanguíneo e a data da ficha médica.');
            }
            if ($idEdicao === false || $idEdicao < 1 || (int) $idAcolhidoInput !== $idEdicao) {
                throw new InvalidArgumentException('Para registrar uma ficha médica, abra primeiro o cadastro do acolhido pela opção Editar.');
            }
            $acolhidoEmEdicaoStatement = $pdo->prepare('SELECT 1 FROM tbAcolhido WHERE idAcolhido = :id');
            $acolhidoEmEdicaoStatement->execute(['id' => $idEdicao]);
            if (!$acolhidoEmEdicaoStatement->fetchColumn()) {
                throw new InvalidArgumentException('O cadastro do acolhido precisa existir antes de registrar a ficha médica.');
            }
            if ($idFichaModelo > 0) {
                $modeloStatement = $pdo->prepare('SELECT idAcolhido FROM tbFichaMedica WHERE idFichaMedica = :id');
                $modeloStatement->execute(['id' => $idFichaModelo]);
                $acolhidoModelo = $modeloStatement->fetchColumn();
                if ($acolhidoModelo === false) {
                    throw new InvalidArgumentException('A ficha médica usada como base não foi encontrada.');
                }
                if ((int) $acolhidoModelo !== (int) $idAcolhidoInput) {
                    throw new InvalidArgumentException('A atualização deve permanecer vinculada ao mesmo acolhido da ficha original.');
                }
            }
            $alergiasJson = json_encode($alergias, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $dependenciasJson = json_encode($dependencias, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $relevanciasJson = json_encode($relevancias, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $valoresFicha = [
                'idAcolhido' => $idAcolhidoInput,
                'tipoSanguineo' => $tipoSanguineo,
                'alergias' => $alergiasJson,
                'dependencias' => $dependenciasJson,
                'relevanciasClinicas' => $relevanciasJson,
                'dataRegistro' => $dataRegistro,
            ];
            $pdo->beginTransaction();
            $acolhidoEmEdicaoStatement = $pdo->prepare(
                'SELECT idAcolhido FROM tbAcolhido WHERE idAcolhido = :id FOR UPDATE'
            );
            $acolhidoEmEdicaoStatement->execute(['id' => $idEdicao]);
            if (!$acolhidoEmEdicaoStatement->fetchColumn()) {
                throw new InvalidArgumentException('O cadastro do acolhido precisa existir antes de registrar a ficha médica.');
            }
            $atualizarTipoSanguineo = $pdo->prepare(
                'UPDATE tbFichaMedica
                 SET tipoSanguineo = :tipoSanguineo,
                     idUsuarioAlteracao = :idUsuarioAlteracao
                 WHERE idAcolhido = :idAcolhido
                   AND tipoSanguineo <> :tipoSanguineoComparacao'
            );
            $atualizarTipoSanguineo->execute([
                'tipoSanguineo' => $tipoSanguineo,
                'idUsuarioAlteracao' => (int) $usuarioAtual['idUsuario'],
                'idAcolhido' => $idAcolhidoInput,
                'tipoSanguineoComparacao' => $tipoSanguineo,
            ]);
            $statement = $pdo->prepare(
                'INSERT INTO tbFichaMedica
                    (idAcolhido, tipoSanguineo, alergias, dependencias, relevanciasClinicas,
                     dataRegistro, idUsuarioCriacao)
                 VALUES
                    (:idAcolhido, :tipoSanguineo, :alergias, :dependencias, :relevanciasClinicas,
                     :dataRegistro, :idUsuarioCriacao)'
            );
            $statement->execute($valoresFicha + ['idUsuarioCriacao' => (int) $usuarioAtual['idUsuario']]);
            $pdo->commit();
            header('Location: ' . appTabUrl(
                 'acolhidos.php?resultado=ficha-criada&editar=' . $idEdicao . '&subaba=fichas-medicas#manutencao'
            ));
            exit;
        }

        if ($acao === 'salvarDocumentoAcolhido') {
            $formDocumentoFoiEnviado = true;
            $idAcolhidoDoc = filter_var($textoPost('idAcolhido'), FILTER_VALIDATE_INT);
            $tipoDocumento = $textoPost('tipoDocumento');
            $tituloDoc = $textoPost('tituloDocumento');
            $numeroDoc = $textoPost('numeroDocumento');
            $dataDoc = $textoPost('dataDocumento');
            $obsDoc = $textoPost('observacoesDocumento');
            $uploadDoc = $_FILES['arquivoDocumento'] ?? null;

            if (!$idAcolhidoDoc || $idAcolhidoDoc < 1 || $idEdicao === false || (int) $idAcolhidoDoc !== $idEdicao) {
                throw new InvalidArgumentException('Abra o cadastro do acolhido pela opção Editar antes de anexar documentos.');
            }
            if (!in_array($tipoDocumento, $tiposDocumentoAcolhido, true)
                || $tituloDoc === '' || mb_strlen($tituloDoc, 'UTF-8') > 150
                || mb_strlen($numeroDoc, 'UTF-8') > 80
                || ($dataDoc !== '' && !$validarData($dataDoc))
                || mb_strlen($obsDoc, 'UTF-8') > 500
                || !is_array($uploadDoc) || ($uploadDoc['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new InvalidArgumentException('Preencha tipo, título e selecione um arquivo válido (PDF, JPG, PNG ou WebP até 10 MB).');
            }

            $chkAcolhido = $pdo->prepare('SELECT nomeCompleto FROM tbAcolhido WHERE idAcolhido = :id LIMIT 1');
            $chkAcolhido->execute(['id' => $idEdicao]);
            $nomeAcolhidoDoc = $chkAcolhido->fetchColumn();
            if ($nomeAcolhidoDoc === false) {
                throw new InvalidArgumentException('Acolhido não encontrado.');
            }

            $salvoDoc = appValidarUploadDocumentoAcolhido($uploadDoc);
            $documentoNovoRelativo = $salvoDoc['caminho'];
            $insDoc = $pdo->prepare(
                'INSERT INTO tbDocumentoAcolhido
                    (idAcolhido, tipoDocumento, titulo, numeroDocumento, dataDocumento,
                     caminhoArquivo, nomeOriginalArquivo, observacoes, idUsuarioCriacao)
                 VALUES
                    (:idAcolhido, :tipoDocumento, :titulo, :numeroDocumento, :dataDocumento,
                     :caminhoArquivo, :nomeOriginalArquivo, :observacoes, :idUsuarioCriacao)'
            );
            $insDoc->execute([
                'idAcolhido' => $idEdicao,
                'tipoDocumento' => $tipoDocumento,
                'titulo' => $tituloDoc,
                'numeroDocumento' => $numeroDoc !== '' ? $numeroDoc : null,
                'dataDocumento' => $dataDoc !== '' ? $dataDoc : null,
                'caminhoArquivo' => $salvoDoc['caminho'],
                'nomeOriginalArquivo' => $salvoDoc['nomeOriginal'],
                'observacoes' => $obsDoc !== '' ? $obsDoc : null,
                'idUsuarioCriacao' => (int) $usuarioAtual['idUsuario'],
            ]);
            $idNovoDoc = (int) $pdo->lastInsertId();
            $documentoNovoRelativo = null;
            appRegistrarAuditoria(
                'gestao-acolhidos',
                'criar',
                'Documento pessoal anexado ao acolhido ' . (string) $nomeAcolhidoDoc . ': ' . $tituloDoc . ' (' . $tipoDocumento . ').',
                'tbDocumentoAcolhido',
                $idNovoDoc,
                ['idAcolhido' => $idEdicao, 'tipo' => $tipoDocumento, 'arquivo' => $salvoDoc['nomeOriginal']],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl(
                'acolhidos.php?resultado=documento-salvo&editar=' . $idEdicao . '&subaba=documentos#manutencao'
            ));
            exit;
        }

        if ($acao === 'excluirDocumentoAcolhido') {
            $formDocumentoFoiEnviado = true;
            $idDoc = filter_var($textoPost('idDocumentoAcolhido'), FILTER_VALIDATE_INT);
            if (!$idDoc || $idDoc < 1 || $idEdicao === false || $idEdicao < 1) {
                throw new InvalidArgumentException('Documento inválido.');
            }
            $buscaDoc = $pdo->prepare(
                'SELECT idDocumentoAcolhido, idAcolhido, titulo, tipoDocumento, caminhoArquivo
                 FROM tbDocumentoAcolhido WHERE idDocumentoAcolhido = :id LIMIT 1'
            );
            $buscaDoc->execute(['id' => $idDoc]);
            $docRow = $buscaDoc->fetch(PDO::FETCH_ASSOC);
            if (!$docRow || (int) $docRow['idAcolhido'] !== $idEdicao) {
                throw new InvalidArgumentException('Documento não encontrado para este acolhido.');
            }
            $delDoc = $pdo->prepare('DELETE FROM tbDocumentoAcolhido WHERE idDocumentoAcolhido = :id');
            $delDoc->execute(['id' => $idDoc]);
            try {
                appRemoverDocumentoAcolhido((string) $docRow['caminhoArquivo']);
            } catch (Throwable $fileErr) {
                error_log($fileErr->getMessage());
            }
            appRegistrarAuditoria(
                'gestao-acolhidos',
                'excluir',
                'Documento pessoal removido do acolhido #' . $idEdicao . ': ' . (string) $docRow['titulo'] . ' (' . (string) $docRow['tipoDocumento'] . ').',
                'tbDocumentoAcolhido',
                $idDoc,
                ['idAcolhido' => $idEdicao],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl(
                'acolhidos.php?resultado=documento-excluido&editar=' . $idEdicao . '&subaba=documentos#manutencao'
            ));
            exit;
        }

        if ($acao === 'excluirAcolhido') {
            $id = filter_var($textoPost('idAcolhido'), FILTER_VALIDATE_INT);
            if (!$id || $id < 1) {
                throw new InvalidArgumentException('Acolhido inválido.');
            }
            $statement = $pdo->prepare('SELECT caminhoFoto FROM tbAcolhido WHERE idAcolhido = :id');
            $statement->execute(['id' => $id]);
            $foto = $statement->fetchColumn();
            if ($foto === false) {
                throw new InvalidArgumentException('Acolhido não encontrado.');
            }
            $delete = $pdo->prepare('DELETE FROM tbAcolhido WHERE idAcolhido = :id');
            $delete->execute(['id' => $id]);
            appRemoverFotoAcolhido(is_string($foto) ? $foto : null);
            header('Location: ' . appTabUrl('acolhidos.php?resultado=acolhido-excluido#pesquisa'));
            exit;
        }

        throw new InvalidArgumentException('Ação inválida.');
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $erro = $exception->getMessage();
        if ($acao === 'salvarAcolhido') {
            $formAcolhidoFoiEnviado = true;
            if ((int) ($dadosAcolhido['idAcolhido'] ?? 0) > 0) {
                $fotoStatement = $pdo->prepare('SELECT caminhoFoto FROM tbAcolhido WHERE idAcolhido = :id');
                $fotoStatement->execute(['id' => (int) $dadosAcolhido['idAcolhido']]);
                $fotoExistente = $fotoStatement->fetchColumn();
                $dadosAcolhido['caminhoFoto'] = is_string($fotoExistente) ? $fotoExistente : null;
            }
        } elseif ($acao === 'salvarFicha') {
            $formFichaFoiEnviado = true;
        }
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Falha no cadastro de acolhido/ficha médica: ' . $exception->getMessage());
        $erro = (int) ($exception->errorInfo[1] ?? 0) === 1062
            ? 'Já existe um acolhido cadastrado com este CPF.'
            : ((int) ($exception->errorInfo[1] ?? 0) === 1451
                ? 'Não é possível excluir este acolhido enquanto houver fichas médicas ou outros registros vinculados.'
                : 'Não foi possível concluir a operação. Confira os dados e tente novamente.');
        if ($acao === 'salvarAcolhido') {
            $formAcolhidoFoiEnviado = true;
            if ((int) ($dadosAcolhido['idAcolhido'] ?? 0) > 0) {
                $fotoStatement = $pdo->prepare('SELECT caminhoFoto FROM tbAcolhido WHERE idAcolhido = :id');
                $fotoStatement->execute(['id' => (int) $dadosAcolhido['idAcolhido']]);
                $fotoExistente = $fotoStatement->fetchColumn();
                $dadosAcolhido['caminhoFoto'] = is_string($fotoExistente) ? $fotoExistente : null;
            }
        } elseif ($acao === 'salvarFicha') {
            $formFichaFoiEnviado = true;
        }
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $erro = $exception->getMessage();
        if ($acao === 'salvarAcolhido') {
            $formAcolhidoFoiEnviado = true;
        }
    } finally {
        if ($fotoNovaRelativa !== null) {
            appRemoverFotoAcolhido($fotoNovaRelativa);
            $fotoNovaRelativa = null;
        }
        if ($documentoNovoRelativo !== null) {
            try {
                appRemoverDocumentoAcolhido($documentoNovoRelativo);
            } catch (Throwable) {
            }
            $documentoNovoRelativo = null;
        }
    }
}

if ($idEdicao !== false && $idEdicao > 0) {
    $statement = $pdo->prepare(
        'SELECT a.*, criador.idUsuario AS criadoPorId, criador.nomeCompleto AS criadoPor,
                alterador.idUsuario AS alteradoPorId, alterador.nomeCompleto AS alteradoPor
         FROM tbAcolhido a
         INNER JOIN tbUsuario criador ON criador.idUsuario = a.idUsuarioCriacao
         LEFT JOIN tbUsuario alterador ON alterador.idUsuario = a.idUsuarioAlteracao
         WHERE a.idAcolhido = :id'
    );
    $statement->execute(['id' => $idEdicao]);
    $registro = $statement->fetch(PDO::FETCH_ASSOC);
    if ($registro) {
        $podeGerenciarFicha = true;
        if (!$formAcolhidoFoiEnviado) {
            $dadosAcolhido = $registro;
        } else {
            foreach (['idUsuarioCriacao', 'idUsuarioAlteracao', 'criadoEm', 'atualizadoEm', 'criadoPorId', 'criadoPor', 'alteradoPorId', 'alteradoPor'] as $campoAuditoria) {
                $dadosAcolhido[$campoAuditoria] = $registro[$campoAuditoria] ?? null;
            }
        }
    } else {
        $erro = 'Acolhido não encontrado.';
    }
}

$idFichaEdicaoInput = $_GET['editarFicha'] ?? null;
$idFichaEdicao = is_scalar($idFichaEdicaoInput) ? filter_var($idFichaEdicaoInput, FILTER_VALIDATE_INT) : false;
if ($idFichaEdicao && $idFichaEdicao > 0 && !$podeGerenciarFicha) {
    $erro = 'Para acessar uma ficha médica, edite primeiro o cadastro do acolhido.';
} elseif ($podeGerenciarFicha && !$formFichaFoiEnviado && $idFichaEdicao && $idFichaEdicao > 0) {
    $statement = $pdo->prepare('SELECT * FROM tbFichaMedica WHERE idFichaMedica = :id');
    $statement->execute(['id' => $idFichaEdicao]);
    $registro = $statement->fetch(PDO::FETCH_ASSOC);
    if ($registro && (int) $registro['idAcolhido'] === $idEdicao) {
        foreach (['alergias', 'dependencias', 'relevanciasClinicas'] as $campo) {
            try {
                $registro[$campo] = json_decode($registro[$campo], true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                error_log('Dados inválidos em ' . $campo . ' da ficha médica ' . $idFichaEdicao . ': ' . $exception->getMessage());
                $registro[$campo] = [];
            }
        }
        $registro['dataRegistro'] = date('Y-m-d');
        $dadosFicha = $registro;
    } else {
        $erro = $registro
            ? 'A ficha médica selecionada pertence a outro acolhido.'
            : 'Ficha médica não encontrada.';
    }
}

$pesquisa = is_scalar($_GET['q'] ?? null) ? trim((string) $_GET['q']) : '';
$whereAcolhidos = '';
$parametrosAcolhidos = [];
if ($pesquisa !== '') {
    $whereAcolhidos = 'WHERE a.nomeCompleto LIKE :pesquisa OR a.cpf LIKE :documento';
    $parametrosAcolhidos = ['pesquisa' => '%' . $pesquisa . '%', 'documento' => '%' . preg_replace('/\D+/', '', $pesquisa) . '%'];
    if (ctype_digit($pesquisa)) {
        $whereAcolhidos .= ' OR a.idAcolhido = :idPesquisa';
        $parametrosAcolhidos['idPesquisa'] = (int) $pesquisa;
    }
}
$acolhidosStatement = $pdo->prepare(
    'SELECT a.idAcolhido, a.nomeCompleto, a.nomeMae, a.dataNascimento,
            a.caminhoFoto, a.cidade, a.uf
     FROM tbAcolhido a ' . $whereAcolhidos . '
     ORDER BY a.nomeCompleto, a.idAcolhido
     LIMIT 100'
);
$acolhidosStatement->execute($parametrosAcolhidos);
$acolhidos = $acolhidosStatement->fetchAll(PDO::FETCH_ASSOC);
$fichas = [];
$documentosAcolhido = [];
if ($podeGerenciarFicha) {
    $docsStmt = $pdo->prepare(
        'SELECT d.*, u.nomeCompleto AS criadoPor
         FROM tbDocumentoAcolhido d
         INNER JOIN tbUsuario u ON u.idUsuario = d.idUsuarioCriacao
         WHERE d.idAcolhido = :idAcolhido
         ORDER BY d.criadoEm DESC, d.idDocumentoAcolhido DESC'
    );
    $docsStmt->execute(['idAcolhido' => $idEdicao]);
    $documentosAcolhido = $docsStmt->fetchAll(PDO::FETCH_ASSOC);
    $fichasStatement = $pdo->prepare(
        'SELECT f.idFichaMedica, f.idAcolhido, f.tipoSanguineo, f.alergias,
            f.dependencias, f.relevanciasClinicas, f.dataRegistro, f.idUsuarioCriacao,
            f.idUsuarioAlteracao, f.criadoEm, f.atualizadoEm, a.nomeCompleto,
            criador.idUsuario AS criadoPorId, criador.nomeCompleto AS criadoPor,
            alterador.idUsuario AS alteradoPorId, alterador.nomeCompleto AS alteradoPor
     FROM tbFichaMedica f
     INNER JOIN tbAcolhido a ON a.idAcolhido = f.idAcolhido
     INNER JOIN tbUsuario criador ON criador.idUsuario = f.idUsuarioCriacao
     LEFT JOIN tbUsuario alterador ON alterador.idUsuario = f.idUsuarioAlteracao
     WHERE f.idAcolhido = :idAcolhido
     ORDER BY f.dataRegistro DESC, f.idFichaMedica DESC
     LIMIT 100'
    );
    $fichasStatement->execute(['idAcolhido' => $idEdicao]);
    $fichas = $fichasStatement->fetchAll(PDO::FETCH_ASSOC);
    $tipoSanguineoStatement = $pdo->prepare(
        'SELECT tipoSanguineo FROM tbFichaMedica
         WHERE idAcolhido = :idAcolhido
         ORDER BY criadoEm DESC, idFichaMedica DESC
         LIMIT 1'
    );
    $tipoSanguineoStatement->execute(['idAcolhido' => $idEdicao]);
    $tipoSanguineoAtual = $tipoSanguineoStatement->fetchColumn();
    if (!$formFichaFoiEnviado && is_string($tipoSanguineoAtual)) {
        $dadosFicha['tipoSanguineo'] = $tipoSanguineoAtual;
    }
    if ((int) $dadosFicha['idAcolhido'] === 0) {
        $dadosFicha['idAcolhido'] = $idEdicao;
    }
}
$urlFoto = static function (array $acolhido) use ($baseUrl): ?string {
    return !empty($acolhido['caminhoFoto'])
        ? appTabUrl($baseUrl . '/auth/acolhido-foto.php?id=' . (int) $acolhido['idAcolhido'])
        : null;
};
$edicaoSolicitada = $idEdicao !== false && $idEdicao > 0;
$abaInicial = (
    $formFichaFoiEnviado
    || $formDocumentoFoiEnviado
    || $formAcolhidoFoiEnviado
    || in_array($resultado, ['ficha-criada', 'documento-salvo', 'documento-excluido'], true)
    || $edicaoSolicitada
    || ($podeGerenciarFicha && $idFichaEdicao && $idFichaEdicao > 0)
    || $podeGerenciarFicha
    || in_array($_GET['subaba'] ?? null, ['acolhidos', 'fichas-medicas', 'documentos'], true)
) ? 'manutencao' : 'pesquisa';
$subabaInicial = 'acolhidos';
if ($podeGerenciarFicha) {
    if ($formDocumentoFoiEnviado
        || in_array($resultado, ['documento-salvo', 'documento-excluido'], true)
        || (isset($_GET['subaba']) && $_GET['subaba'] === 'documentos')) {
        $subabaInicial = 'documentos';
    } elseif (($idFichaEdicao && $idFichaEdicao > 0)
        || $formFichaFoiEnviado
        || $resultado === 'ficha-criada'
        || (isset($_GET['subaba']) && $_GET['subaba'] === 'fichas-medicas')) {
        $subabaInicial = 'fichas-medicas';
    }
}
$urlAtual = $baseUrl . '/pages/gestao-acolhidos/cadastros/acolhidos.php';
$mensagensResultado = [
    'acolhido-criado' => 'Cadastro do acolhido criado.',
    'acolhido-atualizado' => 'Cadastro do acolhido atualizado.',
    'acolhido-excluido' => 'Cadastro do acolhido excluído.',
    'ficha-criada' => 'Ficha médica registrada no histórico.',
    'documento-salvo' => 'Documento pessoal anexado ao prontuário.',
    'documento-excluido' => 'Documento pessoal removido do prontuário.',
];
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
        [data-tag-list]:empty { display: none; }
        [data-photo-video][hidden], [data-camera-panel][hidden] { display: none; }
        [data-address-fields][hidden], [data-street-location][hidden] { display: none !important; }
        .medical-tag { overflow-wrap: anywhere; }
    </style>
</head>
<body class="flex h-screen flex-col overflow-hidden bg-gray-100 font-sans text-gray-800">
    <?php include __DIR__ . '/../../../components/gestao-acolhidos/navbar-gestaoacolhidos.php'; ?>
    <div class="flex min-h-0 flex-1 overflow-hidden">
        <?php include __DIR__ . '/../../../components/gestao-acolhidos/sidebar-gestaoacolhidos.php'; ?>
        <main class="min-w-0 flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Cadastro de Acolhidos</h1>

                <?php if ($erro !== ''): ?>
                    <p role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"><?php echo appEscape($erro); ?></p>
                <?php elseif (isset($mensagensResultado[$resultado])): ?>
                    <p role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800"><?php echo appEscape($mensagensResultado[$resultado]); ?></p>
                <?php endif; ?>

                <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>
                <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                    <div class="mb-5 flex border-b border-gray-200" role="tablist" aria-label="Manutenção de acolhidos" data-resident-tabs data-initial-tab="<?php echo appEscape($subabaInicial); ?>">
                        <button type="button" id="tab-acolhidos-manutencao" role="tab" aria-controls="painel-acolhidos-manutencao" data-resident-tab-target="acolhidos"
                                aria-selected="<?php echo $subabaInicial === 'acolhidos' ? 'true' : 'false'; ?>" tabindex="<?php echo $subabaInicial === 'acolhidos' ? '0' : '-1'; ?>"
                                class="border-b-2 px-4 py-2 text-sm font-medium transition-colors <?php echo $subabaInicial === 'acolhidos' ? 'border-elo-teal text-elo-teal' : 'border-transparent text-gray-500 hover:text-gray-700'; ?>">
                            Acolhidos
                        </button>
                        <?php if ($podeGerenciarFicha): ?>
                            <button type="button" id="tab-fichas-medicas" role="tab" aria-controls="painel-fichas-medicas" data-resident-tab-target="fichas-medicas"
                                    aria-selected="<?php echo $subabaInicial === 'fichas-medicas' ? 'true' : 'false'; ?>" tabindex="<?php echo $subabaInicial === 'fichas-medicas' ? '0' : '-1'; ?>"
                                    class="border-b-2 px-4 py-2 text-sm font-medium transition-colors <?php echo $subabaInicial === 'fichas-medicas' ? 'border-elo-teal text-elo-teal' : 'border-transparent text-gray-500 hover:text-gray-700'; ?>">
                                Fichas médicas
                            </button>
                            <button type="button" id="tab-documentos-acolhido" role="tab" aria-controls="painel-documentos-acolhido" data-resident-tab-target="documentos"
                                    aria-selected="<?php echo $subabaInicial === 'documentos' ? 'true' : 'false'; ?>" tabindex="<?php echo $subabaInicial === 'documentos' ? '0' : '-1'; ?>"
                                    class="border-b-2 px-4 py-2 text-sm font-medium transition-colors <?php echo $subabaInicial === 'documentos' ? 'border-elo-teal text-elo-teal' : 'border-transparent text-gray-500 hover:text-gray-700'; ?>">
                                Documentos pessoais (<?php echo count($documentosAcolhido); ?>)
                            </button>
                        <?php endif; ?>
                    </div>
                    <section id="painel-acolhidos-manutencao" role="tabpanel" aria-labelledby="tab-acolhidos-manutencao" <?php echo $subabaInicial === 'acolhidos' ? '' : 'hidden'; ?>>
                    <div class="mb-5 rounded-xl border border-gray-200 bg-white p-4 shadow-sm md:p-6">
                        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-semibold text-gray-900"><?php echo (int) $dadosAcolhido['idAcolhido'] > 0 ? 'Editar acolhido' : 'Novo acolhido'; ?></h2>
                                <?php if (!$podeGerenciarFicha): ?>
                                    <p class="mt-1 text-sm text-gray-500">Para registrar a ficha médica, salve o cadastro e depois abra o acolhido pela opção Editar na aba Pesquisa.</p>
                                <?php endif; ?>
                            </div>
                            <?php if ((int) $dadosAcolhido['idAcolhido'] > 0): ?>
                                <div class="flex flex-wrap items-center gap-3">
                                    <?php
                                    $prontuarioEditUrl = appTabUrl($baseUrl . '/pages/gestao-acolhidos/cadastros/prontuario-acolhido.php?id=' . (int) $dadosAcolhido['idAcolhido']);
                                    $prontuarioEditDl = appTabUrl($baseUrl . '/pages/gestao-acolhidos/cadastros/prontuario-acolhido.php?id=' . (int) $dadosAcolhido['idAcolhido'] . '&download=1');
                                    ?>
                                    <button type="button" data-open-timeline data-id="<?php echo (int) $dadosAcolhido['idAcolhido']; ?>" data-nome="<?php echo appEscape((string) $dadosAcolhido['nomeCompleto']); ?>" class="inline-flex items-center gap-1.5 rounded border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100">
                                        <i class="ph ph-clock-counter-clockwise text-base" aria-hidden="true"></i> Linha do tempo
                                    </button>
                                    <button type="button" data-open-doc-modal data-url="<?php echo appEscape($prontuarioEditUrl); ?>" data-download="<?php echo appEscape($prontuarioEditDl); ?>" data-titulo="<?php echo appEscape('Prontuário Consolidado — ' . (string) $dadosAcolhido['nomeCompleto']); ?>" data-ext="pdf" class="inline-flex items-center gap-1.5 rounded border border-teal-200 bg-teal-50 px-3 py-1.5 text-xs font-semibold text-teal-800 hover:bg-teal-100">
                                        <i class="ph ph-file-pdf text-base" aria-hidden="true"></i> Prontuário PDF
                                    </button>
                                    <a href="<?php echo appEscape($urlAtual . '?subaba=acolhidos#manutencao'); ?>" class="text-sm font-medium text-elo-teal hover:underline">Novo cadastro</a>
                                </div>
                            <?php endif; ?>
                        </div>
                        <form method="post" enctype="multipart/form-data" class="space-y-5" data-acolhido-form>
                            <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                            <input type="hidden" name="acao" value="salvarAcolhido">
                            <input type="hidden" name="idAcolhido" value="<?php echo (int) $dadosAcolhido['idAcolhido']; ?>">

                            <fieldset class="rounded-lg border border-gray-200 p-4">
                                <legend class="px-2 text-sm font-semibold text-gray-700">Identificação</legend>
                                <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                                    <label class="text-sm font-medium text-gray-700 md:col-span-2">Nome completo *
                                        <input name="nomeCompleto" required maxlength="150" value="<?php echo appEscape((string) $dadosAcolhido['nomeCompleto']); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2" autocomplete="name">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">CPF
                                        <input name="cpf" inputmode="numeric" maxlength="14" value="<?php echo appEscape((string) $dadosAcolhido['cpf']); ?>" placeholder="000.000.000-00" data-acolhido-cpf class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">RG
                                        <input name="rg" maxlength="30" value="<?php echo appEscape((string) $dadosAcolhido['rg']); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">Data de nascimento *
                                        <input type="date" name="dataNascimento" required max="<?php echo date('Y-m-d'); ?>" value="<?php echo appEscape((string) $dadosAcolhido['dataNascimento']); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">Sexo *
                                        <select name="sexo" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                            <?php foreach (['Feminino', 'Masculino', 'Outro', 'Não informado'] as $sexo): ?>
                                                <option value="<?php echo appEscape($sexo); ?>" <?php echo $dadosAcolhido['sexo'] === $sexo ? 'selected' : ''; ?>><?php echo appEscape($sexo); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </div>
                            </fieldset>

                            <fieldset class="rounded-lg border border-gray-200 p-4">
                                <legend class="px-2 text-sm font-semibold text-gray-700">Filiação</legend>
                                <div class="grid gap-4 md:grid-cols-2">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700" for="nomeMae">Nome da mãe <?php echo empty($dadosAcolhido['maeDesconhecida']) ? '*' : ''; ?></label>
                                        <input id="nomeMae" name="nomeMae" maxlength="150" value="<?php echo appEscape((string) $dadosAcolhido['nomeMae']); ?>" <?php echo !empty($dadosAcolhido['maeDesconhecida']) ? 'disabled' : 'required'; ?> data-parent-name class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                        <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-600">
                                            <input type="checkbox" name="maeDesconhecida" value="1" <?php echo !empty($dadosAcolhido['maeDesconhecida']) ? 'checked' : ''; ?> data-parent-unknown class="rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                                            Mãe desconhecida / não consta nos documentos
                                        </label>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700" for="nomePai">Nome do pai <?php echo empty($dadosAcolhido['paiDesconhecido']) ? '*' : ''; ?></label>
                                        <input id="nomePai" name="nomePai" maxlength="150" value="<?php echo appEscape((string) $dadosAcolhido['nomePai']); ?>" <?php echo !empty($dadosAcolhido['paiDesconhecido']) ? 'disabled' : 'required'; ?> data-parent-name class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                        <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-600">
                                            <input type="checkbox" name="paiDesconhecido" value="1" <?php echo !empty($dadosAcolhido['paiDesconhecido']) ? 'checked' : ''; ?> data-parent-unknown class="rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                                            Pai desconhecido / não consta nos documentos
                                        </label>
                                    </div>
                                </div>
                            </fieldset>

                            <fieldset class="rounded-lg border border-gray-200 p-4">
                                <legend class="px-2 text-sm font-semibold text-gray-700">Endereço</legend>
                                <label class="mb-4 inline-flex items-center gap-2 text-sm font-medium text-gray-700">
                                    <input type="checkbox" name="moradorRua" value="1" <?php echo !empty($dadosAcolhido['moradorRua']) ? 'checked' : ''; ?> data-street-resident class="rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                                    Pessoa em situação de rua
                                </label>
                                <div data-address-fields <?php echo !empty($dadosAcolhido['moradorRua']) ? 'hidden' : ''; ?> class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <label class="text-sm font-medium text-gray-700">CEP
                                            <span class="mt-1 flex gap-2">
                                                <input name="cep" inputmode="numeric" maxlength="9" value="<?php echo appEscape((string) $dadosAcolhido['cep']); ?>" data-acolhido-cep class="min-w-0 flex-1 rounded border border-gray-300 px-3 py-2">
                                                <button type="button" data-acolhido-cep-lookup class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded border border-elo-teal text-elo-teal transition-colors hover:bg-elo-teal/10 disabled:cursor-not-allowed disabled:opacity-50" aria-label="Buscar endereço pelo CEP" title="Buscar endereço pelo CEP">
                                                    <i class="ph ph-magnifying-glass text-lg" aria-hidden="true"></i>
                                                </button>
                                            </span>
                                        </label>
                                        <p data-acolhido-cep-message role="status" aria-live="polite" class="mt-1 text-xs text-gray-500"></p>
                                    </div>
                                    <label class="text-sm font-medium text-gray-700 lg:col-span-2">Logradouro
                                        <input name="logradouro" maxlength="150" value="<?php echo appEscape((string) $dadosAcolhido['logradouro']); ?>" data-acolhido-address="logradouro" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">Número
                                        <input name="numero" maxlength="20" value="<?php echo appEscape((string) $dadosAcolhido['numero']); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">Complemento
                                        <input name="complemento" maxlength="100" value="<?php echo appEscape((string) $dadosAcolhido['complemento']); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">Bairro
                                        <input name="bairro" maxlength="100" value="<?php echo appEscape((string) $dadosAcolhido['bairro']); ?>" data-acolhido-address="bairro" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">Cidade
                                        <input name="cidade" maxlength="100" value="<?php echo appEscape((string) $dadosAcolhido['cidade']); ?>" data-acolhido-address="cidade" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                    <label class="text-sm font-medium text-gray-700">UF
                                        <input name="uf" maxlength="2" value="<?php echo appEscape((string) $dadosAcolhido['uf']); ?>" data-acolhido-address="uf" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                </div>
                                <div data-street-location <?php echo empty($dadosAcolhido['moradorRua']) ? 'hidden' : ''; ?>>
                                    <label class="block text-sm font-medium text-gray-700">Local onde costuma permanecer / referência
                                        <input name="localMoradia" maxlength="255" value="<?php echo appEscape((string) $dadosAcolhido['localMoradia']); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                    </label>
                                </div>
                            </fieldset>

                            <fieldset class="rounded-lg border border-gray-200 p-4">
                                <legend class="px-2 text-sm font-semibold text-gray-700">Foto</legend>
                                <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                                    <div class="flex h-32 w-32 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-gray-50" data-photo-preview>
                                        <?php $fotoUrl = $urlFoto($dadosAcolhido); ?>
                                        <?php if ($fotoUrl !== null): ?>
                                            <img src="<?php echo appEscape($fotoUrl); ?>" alt="Foto de <?php echo appEscape((string) $dadosAcolhido['nomeCompleto']); ?>" class="h-full w-full object-cover" data-photo-image>
                                        <?php else: ?>
                                            <i class="ph ph-user text-5xl text-gray-300" data-photo-placeholder aria-hidden="true"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="space-y-3">
                                        <p class="text-sm text-gray-600">Tire uma foto com a câmera ou selecione uma imagem JPEG, PNG ou WebP de até 5 MB.</p>
                                        <div class="flex flex-wrap gap-2">
                                            <label class="inline-flex cursor-pointer items-center gap-2 rounded border border-gray-300 bg-white px-3 py-2 text-sm font-medium hover:bg-gray-50">
                                                <i class="ph ph-upload-simple text-lg" aria-hidden="true"></i> Escolher foto
                                                <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" capture="user" data-photo-input class="sr-only">
                                            </label>
                                            <button type="button" data-camera-open class="inline-flex items-center gap-2 rounded border border-elo-teal/30 px-3 py-2 text-sm font-medium text-elo-teal hover:bg-elo-teal/5">
                                                <i class="ph ph-camera text-lg" aria-hidden="true"></i> Abrir câmera
                                            </button>
                                            <?php if (!empty($dadosAcolhido['caminhoFoto'])): ?>
                                                <label class="inline-flex items-center gap-2 rounded border border-red-200 px-3 py-2 text-sm text-red-700">
                                                    <input type="checkbox" name="removerFoto" value="1" data-photo-remove class="rounded border-red-300 text-red-600">
                                                    Remover foto atual
                                                </label>
                                            <?php endif; ?>
                                        </div>
                                        <p role="status" data-photo-message class="text-xs text-gray-500"></p>
                                    </div>
                                </div>
                                <div data-camera-panel hidden class="mt-4 max-w-xl rounded-lg border border-gray-200 bg-gray-50 p-3">
                                    <video data-photo-video autoplay playsinline class="max-h-80 w-full rounded bg-black"></video>
                                    <div class="mt-3 flex gap-2">
                                        <button type="button" data-camera-capture class="rounded bg-elo-teal px-3 py-2 text-sm font-medium text-white">Capturar foto</button>
                                        <button type="button" data-camera-close class="rounded border border-gray-300 px-3 py-2 text-sm">Fechar câmera</button>
                                    </div>
                                </div>
                            </fieldset>

                            <?php if ((int) ($dadosAcolhido['idAcolhido'] ?? 0) > 0): ?>
                                <div class="grid gap-4 rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm md:grid-cols-2">
                                    <label class="font-medium text-gray-700">Criado por
                                        <input type="text" value="<?php echo appEscape($formatarAuditoria($dadosAcolhido['criadoPorId'] ?? null, $dadosAcolhido['criadoPor'] ?? null, $dadosAcolhido['criadoEm'] ?? null)); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-white px-3 py-2 text-gray-600">
                                    </label>
                                    <label class="font-medium text-gray-700">Alterado por
                                        <input type="text" value="<?php echo appEscape($formatarAuditoria($dadosAcolhido['alteradoPorId'] ?? null, $dadosAcolhido['alteradoPor'] ?? null, $dadosAcolhido['atualizadoEm'] ?? null)); ?>" disabled class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-white px-3 py-2 text-gray-600">
                                    </label>
                                </div>
                            <?php endif; ?>

                            <div class="flex flex-wrap justify-end gap-2">
                                <a href="<?php echo appEscape($urlAtual . '?subaba=acolhidos#manutencao'); ?>" class="rounded border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Limpar</a>
                                <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                                    <i class="ph ph-floppy-disk text-lg" aria-hidden="true"></i> Salvar acolhido
                                </button>
                            </div>
                        </form>
                    </div>

                    </section>

                    <?php if ($podeGerenciarFicha): ?>
                    <section id="painel-fichas-medicas" role="tabpanel" aria-labelledby="tab-fichas-medicas" <?php echo $subabaInicial === 'fichas-medicas' ? '' : 'hidden'; ?>>
                    <div class="mb-5 rounded-xl border border-gray-200 bg-white p-4 shadow-sm md:p-6">
                        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-semibold text-gray-900"><?php echo (int) $dadosFicha['idFichaMedica'] > 0 ? 'Registrar atualização da ficha' : 'Registrar ficha médica'; ?></h2>
                            </div>
                            <?php if ((int) $dadosFicha['idFichaMedica'] > 0): ?>
                                <a href="<?php echo appEscape($urlAtual . '?editar=' . $idEdicao . '&subaba=fichas-medicas#manutencao'); ?>" class="text-sm font-medium text-elo-teal hover:underline">Nova ficha</a>
                            <?php endif; ?>
                        </div>
                        <form method="post" action="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . $idEdicao . '&subaba=fichas-medicas#manutencao')); ?>" class="space-y-5" data-medical-form>
                            <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                            <input type="hidden" name="acao" value="salvarFicha">
                            <input type="hidden" name="idFichaModelo" value="<?php echo (int) $dadosFicha['idFichaMedica']; ?>">
                            <input type="hidden" name="idAcolhido" value="<?php echo $idEdicao; ?>">
                            <div class="grid gap-4 md:grid-cols-3">
                                <label class="text-sm font-medium text-gray-700 md:col-span-2">Acolhido
                                    <input value="<?php echo appEscape((string) $dadosAcolhido['nomeCompleto']); ?>" readonly class="mt-1 w-full cursor-not-allowed rounded border border-gray-200 bg-gray-100 px-3 py-2 text-gray-600">
                                </label>
                                <label class="text-sm font-medium text-gray-700">Data do registro *
                                    <input type="date" name="dataRegistro" required max="<?php echo date('Y-m-d'); ?>" value="<?php echo appEscape((string) $dadosFicha['dataRegistro']); ?>" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                </label>
                                <label class="text-sm font-medium text-gray-700 md:col-span-1">Tipo sanguíneo
                                    <select name="tipoSanguineo" class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                        <?php foreach (['Não informado', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $tipo): ?>
                                            <option value="<?php echo appEscape($tipo); ?>" <?php echo $dadosFicha['tipoSanguineo'] === $tipo ? 'selected' : ''; ?>><?php echo appEscape($tipo); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="mt-1 block text-xs font-normal text-gray-500">O tipo sanguíneo é compartilhado por todas as fichas deste acolhido.</span>
                                </label>
                            </div>
                            <?php
                            $camposTags = [
                                'alergias' => ['label' => 'Alergias', 'help' => 'Digite um item e pressione Tab, Enter ou vírgula.'],
                                'dependencias' => ['label' => 'Dependências', 'help' => 'Digite um item e pressione Tab, Enter ou vírgula.'],
                                'relevanciasClinicas' => ['label' => 'Relevâncias clínicas', 'help' => 'Digite um item e pressione Tab, Enter ou vírgula.'],
                            ];
                            foreach ($camposTags as $campo => $configuracao):
                                $jsonTags = json_encode($dadosFicha[$campo] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
                            ?>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700"><?php echo appEscape($configuracao['label']); ?></label>
                                    <div data-tag-widget class="mt-1 flex min-h-11 flex-wrap items-center gap-2 rounded border border-gray-300 bg-white p-2 focus-within:border-elo-teal focus-within:ring-1 focus-within:ring-elo-teal">
                                        <div data-tag-list class="contents"></div>
                                        <input type="text" data-tag-entry maxlength="120" placeholder="Adicionar item..." class="min-w-40 flex-1 border-0 p-1 text-sm outline-none focus:ring-0">
                                        <input type="hidden" name="<?php echo appEscape($campo); ?>Json" value="<?php echo appEscape($jsonTags ?: '[]'); ?>" data-tag-value>
                                    </div>
                                    <p class="mt-1 text-xs text-gray-500"><?php echo appEscape($configuracao['help']); ?></p>
                                </div>
                            <?php endforeach; ?>
                            <div class="flex justify-end">
                                <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                                    <i class="ph ph-floppy-disk text-lg" aria-hidden="true"></i> Registrar ficha médica
                                </button>
                            </div>
                        </form>
                    </div>

                    <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm md:p-6">
                        <div class="mb-4">
                            <h2 class="text-lg font-semibold text-gray-900">Histórico de fichas médicas</h2>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[1100px] border-collapse text-left text-sm">
                                <thead>
                                    <tr class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                                        <th class="border-y border-gray-200 px-3 py-3">Registro</th>
                                        <th class="border-y border-gray-200 px-3 py-3">Acolhido</th>
                                        <th class="border-y border-gray-200 px-3 py-3">Tipo sanguíneo</th>
                                        <th class="border-y border-gray-200 px-3 py-3">Alergias</th>
                                        <th class="border-y border-gray-200 px-3 py-3">Dependências</th>
                                        <th class="border-y border-gray-200 px-3 py-3">Auditoria</th>
                                        <th class="border-y border-gray-200 px-3 py-3 text-right">Ações</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <?php foreach ($fichas as $ficha): ?>
                                        <?php
                                        $tagsResumo = [];
                                        foreach (['alergias', 'dependencias', 'relevanciasClinicas'] as $campo) {
                                            try {
                                                $lidos = json_decode($ficha[$campo], true, 512, JSON_THROW_ON_ERROR);
                                                if (is_array($lidos)) {
                                                    $tagsResumo[$campo] = implode(', ', $lidos);
                                                } else {
                                                    $tagsResumo[$campo] = '';
                                                }
                                            } catch (JsonException) {
                                                $tagsResumo[$campo] = '';
                                            }
                                        }
                                        ?>
                                        <tr>
                                            <td class="whitespace-nowrap px-3 py-3"><span class="font-semibold text-gray-800">#<?php echo (int) $ficha['idFichaMedica']; ?></span><span class="ml-2 text-gray-500"><?php echo appEscape(date('d/m/Y', strtotime($ficha['dataRegistro']))); ?></span></td>
                                            <td class="px-3 py-3"><span class="font-medium text-gray-800"><?php echo appEscape($ficha['nomeCompleto']); ?></span><span class="block text-xs text-gray-500"><?php echo (int) $ficha['idAcolhido']; ?></span></td>
                                            <td class="px-3 py-3 text-gray-600"><?php echo appEscape($ficha['tipoSanguineo']); ?></td>
                                            <td class="max-w-48 px-3 py-3 text-gray-600"><?php echo appEscape($tagsResumo['alergias'] ?: '—'); ?></td>
                                            <td class="max-w-48 px-3 py-3 text-gray-600"><?php echo appEscape($tagsResumo['dependencias'] ?: '—'); ?></td>
                                            <td class="min-w-72 px-3 py-3 text-xs text-gray-600">
                                                <p><span class="font-medium text-gray-700">Criado:</span> <?php echo appEscape($formatarAuditoria($ficha['criadoPorId'] ?? null, $ficha['criadoPor'] ?? null, $ficha['criadoEm'] ?? null)); ?></p>
                                                <p class="mt-1"><span class="font-medium text-gray-700">Alterado:</span> <?php echo appEscape($formatarAuditoria($ficha['alteradoPorId'] ?? null, $ficha['alteradoPor'] ?? null, $ficha['atualizadoEm'] ?? null)); ?></p>
                                            </td>
                                            <td class="px-3 py-3">
                                                <div class="flex justify-end gap-2">
                                                    <button type="button" data-medical-details data-name="<?php echo appEscape($ficha['nomeCompleto']); ?>" data-date="<?php echo appEscape(date('d/m/Y', strtotime($ficha['dataRegistro']))); ?>" data-blood="<?php echo appEscape($ficha['tipoSanguineo']); ?>" data-allergies="<?php echo appEscape($tagsResumo['alergias']); ?>" data-dependencies="<?php echo appEscape($tagsResumo['dependencias']); ?>" data-relevance="<?php echo appEscape($tagsResumo['relevanciasClinicas']); ?>" class="inline-flex h-9 w-9 items-center justify-center rounded border border-gray-200 text-indigo-600 hover:bg-indigo-50" aria-label="Ver ficha médica"><i class="ph ph-eye text-lg" aria-hidden="true"></i></button>
                                                    <a href="<?php echo appEscape($urlAtual . '?editar=' . $idEdicao . '&editarFicha=' . (int) $ficha['idFichaMedica'] . '&subaba=fichas-medicas#manutencao'); ?>" class="inline-flex h-9 w-9 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/5" aria-label="Registrar atualização baseada nesta ficha"><i class="ph ph-arrow-clockwise text-lg" aria-hidden="true"></i></a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$fichas): ?>
                                        <tr><td colspan="7" class="px-3 py-10 text-center text-gray-500">Nenhuma ficha médica registrada.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                    </section>
                    <section id="painel-documentos-acolhido" role="tabpanel" aria-labelledby="tab-documentos-acolhido" <?php echo $subabaInicial === 'documentos' ? '' : 'hidden'; ?>>
                        <div class="mb-5 rounded-xl border border-gray-200 bg-white p-4 shadow-sm md:p-6">
                            <h2 class="mb-4 text-lg font-semibold text-gray-900">Anexar documento pessoal ao prontuário</h2>
                            <form method="post" enctype="multipart/form-data" action="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . $idEdicao . '&subaba=documentos#manutencao')); ?>" class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                                <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                <input type="hidden" name="acao" value="salvarDocumentoAcolhido">
                                <input type="hidden" name="idAcolhido" value="<?php echo $idEdicao; ?>">
                                <label class="text-sm font-medium text-gray-700">Tipo de documento *
                                    <select name="tipoDocumento" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                        <?php foreach ($tiposDocumentoAcolhido as $tipoDocOpt): ?>
                                            <option value="<?php echo appEscape($tipoDocOpt); ?>"><?php echo appEscape($tipoDocOpt); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="text-sm font-medium text-gray-700 lg:col-span-2">Título / descrição *
                                    <input name="tituloDocumento" required maxlength="150" placeholder="Ex.: Certidão de Nascimento (2ª via) ou Guia de Acolhimento" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                </label>
                                <label class="text-sm font-medium text-gray-700">Número do documento
                                    <input name="numeroDocumento" maxlength="80" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                </label>
                                <label class="text-sm font-medium text-gray-700">Data do documento
                                    <input type="date" name="dataDocumento" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                </label>
                                <label class="text-sm font-medium text-gray-700">Arquivo (PDF, JPG, PNG ou WebP até 10 MB) *
                                    <input type="file" name="arquivoDocumento" required accept=".pdf,image/jpeg,image/png,image/webp" class="mt-1 block w-full rounded border border-gray-300 bg-white px-2.5 py-1.5 text-sm text-gray-700 file:mr-2 file:rounded file:border-0 file:bg-elo-teal/10 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-elo-teal">
                                </label>
                                <label class="text-sm font-medium text-gray-700 md:col-span-2 lg:col-span-3">Observações
                                    <input name="observacoesDocumento" maxlength="500" class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                </label>
                                <div class="flex justify-end md:col-span-2 lg:col-span-3">
                                    <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                                        <i class="ph ph-upload-simple text-lg" aria-hidden="true"></i> Anexar documento
                                    </button>
                                </div>
                            </form>
                        </div>

                        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm md:p-6">
                            <h2 class="mb-4 text-lg font-semibold text-gray-900">Documentos arquivados de <?php echo appEscape((string) $dadosAcolhido['nomeCompleto']); ?></h2>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[900px] border-collapse text-left text-sm">
                                    <thead>
                                        <tr class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                                            <th class="border-y border-gray-200 px-3 py-3">Tipo</th>
                                            <th class="border-y border-gray-200 px-3 py-3">Título</th>
                                            <th class="border-y border-gray-200 px-3 py-3">Número / Data</th>
                                            <th class="border-y border-gray-200 px-3 py-3">Anexado por</th>
                                            <th class="border-y border-gray-200 px-3 py-3 text-right">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        <?php foreach ($documentosAcolhido as $docAc): ?>
                                            <?php
                                            $docViewUrl = appTabUrl($baseUrl . '/auth/acolhido-documento.php?id=' . (int) $docAc['idDocumentoAcolhido']);
                                            $docDlUrl = appTabUrl($baseUrl . '/auth/acolhido-documento.php?id=' . (int) $docAc['idDocumentoAcolhido'] . '&download=1');
                                            $docExt = strtolower(pathinfo((string) $docAc['caminhoArquivo'], PATHINFO_EXTENSION));
                                            ?>
                                            <tr>
                                                <td class="whitespace-nowrap px-3 py-3"><span class="rounded-full bg-teal-50 px-2.5 py-1 text-xs font-medium text-teal-800"><?php echo appEscape((string) $docAc['tipoDocumento']); ?></span></td>
                                                <td class="px-3 py-3">
                                                    <p class="font-medium text-gray-800"><?php echo appEscape((string) $docAc['titulo']); ?></p>
                                                    <p class="text-xs text-gray-500"><?php echo appEscape((string) $docAc['nomeOriginalArquivo']); ?><?php echo !empty($docAc['observacoes']) ? ' · ' . appEscape((string) $docAc['observacoes']) : ''; ?></p>
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-3 text-xs text-gray-600">
                                                    <p><?php echo appEscape((string) ($docAc['numeroDocumento'] ?: '—')); ?></p>
                                                    <p class="text-gray-400"><?php echo !empty($docAc['dataDocumento']) ? appEscape(date('d/m/Y', strtotime((string) $docAc['dataDocumento']))) : '—'; ?></p>
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-3 text-xs text-gray-600">
                                                    <p><?php echo appEscape((string) $docAc['criadoPor']); ?></p>
                                                    <p class="text-gray-400"><?php echo appEscape(date('d/m/Y H:i', strtotime((string) $docAc['criadoEm']))); ?></p>
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-3">
                                                    <div class="flex justify-end gap-2">
                                                        <button type="button" data-open-doc-modal data-url="<?php echo appEscape($docViewUrl); ?>" data-download="<?php echo appEscape($docDlUrl); ?>" data-titulo="<?php echo appEscape((string) $docAc['titulo'] . ' (' . $docAc['tipoDocumento'] . ')'); ?>" data-ext="<?php echo appEscape($docExt); ?>" class="inline-flex items-center gap-1 rounded border border-teal-200 bg-teal-50 px-2.5 py-1.5 text-xs font-medium text-teal-800 hover:bg-teal-100">
                                                            <i class="ph ph-eye text-base" aria-hidden="true"></i> Ver
                                                        </button>
                                                        <form method="post" action="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . $idEdicao . '&subaba=documentos#manutencao')); ?>" data-confirm="Excluir este documento pessoal do prontuário?">
                                                            <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                            <input type="hidden" name="acao" value="excluirDocumentoAcolhido">
                                                            <input type="hidden" name="idDocumentoAcolhido" value="<?php echo (int) $docAc['idDocumentoAcolhido']; ?>">
                                                            <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50" aria-label="Excluir documento"><i class="ph ph-trash text-base" aria-hidden="true"></i></button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (!$documentosAcolhido): ?>
                                            <tr><td colspan="5" class="px-3 py-10 text-center text-gray-500">Nenhum documento pessoal anexado para este acolhido.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </section>
                    <?php endif; ?>
                </section>
                </section>
                <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                        <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                            <h2 class="text-lg font-semibold">Pessoas cadastradas</h2>
                            <div class="flex flex-wrap gap-2">
                                <input data-filter-input="listaAcolhidos" type="search" value="<?php echo appEscape($pesquisa); ?>" placeholder="Pesquisar..." aria-label="Pesquisar acolhidos" class="rounded border border-gray-300 px-3 py-2 text-sm">
                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?subaba=acolhidos#manutencao')); ?>" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Novo cadastro</a>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[900px] text-left text-sm">
                                <thead>
                                    <tr class="border-b bg-gray-50 text-gray-600">
                                        <th class="p-3">Acolhido</th>
                                        <th class="p-3">Nome da mãe</th>
                                        <th class="p-3">Nascimento</th>
                                        <th class="p-3">Cidade/UF</th>
                                        <th class="p-3">Ações</th>
                                    </tr>
                                </thead>
                                <tbody id="listaAcolhidos">
                                    <?php foreach ($acolhidos as $acolhido): ?>
                                        <?php $fotoListaUrl = $urlFoto($acolhido); ?>
                                        <tr class="border-b hover:bg-gray-50">
                                            <td class="p-3 font-medium text-gray-800">
                                                <div class="flex items-center gap-3">
                                                    <?php if ($fotoListaUrl !== null): ?>
                                                        <img src="<?php echo appEscape($fotoListaUrl); ?>" alt="" class="h-10 w-10 rounded-full object-cover">
                                                    <?php else: ?>
                                                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-400"><i class="ph ph-user text-xl" aria-hidden="true"></i></span>
                                                    <?php endif; ?>
                                                    <div><p><?php echo (int) $acolhido['idAcolhido']; ?> — <?php echo appEscape($acolhido['nomeCompleto']); ?></p><p class="text-xs font-normal text-gray-500"></p></div>
                                                </div>
                                            </td>
                                            <td class="p-3"><?php echo appEscape((string) ($acolhido['nomeMae'] ?: '—')); ?></td>
                                            <td class="whitespace-nowrap p-3"><?php echo appEscape(date('d/m/Y', strtotime((string) $acolhido['dataNascimento']))); ?></td>
                                            <td class="p-3"><?php echo appEscape(trim((string) ($acolhido['cidade'] ?? '') . (!empty($acolhido['uf']) ? '/' . $acolhido['uf'] : ''), '/') ?: '—'); ?></td>
                                            <td class="whitespace-nowrap p-3"><div class="flex items-center gap-2">
                                                    <?php
                                                    $prontuarioRowUrl = appTabUrl($baseUrl . '/pages/gestao-acolhidos/cadastros/prontuario-acolhido.php?id=' . (int) $acolhido['idAcolhido']);
                                                    $prontuarioRowDl = appTabUrl($baseUrl . '/pages/gestao-acolhidos/cadastros/prontuario-acolhido.php?id=' . (int) $acolhido['idAcolhido'] . '&download=1');
                                                    ?>
                                                    <button type="button" data-open-timeline data-id="<?php echo (int) $acolhido['idAcolhido']; ?>" data-nome="<?php echo appEscape((string) $acolhido['nomeCompleto']); ?>" class="inline-flex items-center gap-1 rounded border border-indigo-200 bg-indigo-50 px-2.5 py-2 text-xs font-medium text-indigo-800 hover:bg-indigo-100" title="Ver linha do tempo de acolhimentos"><i class="ph ph-clock-counter-clockwise text-base" aria-hidden="true"></i> Linha do tempo</button>
                                                    <button type="button" data-open-doc-modal data-url="<?php echo appEscape($prontuarioRowUrl); ?>" data-download="<?php echo appEscape($prontuarioRowDl); ?>" data-titulo="<?php echo appEscape('Prontuário Consolidado — ' . (string) $acolhido['nomeCompleto']); ?>" data-ext="pdf" class="inline-flex items-center gap-1 rounded border border-teal-200 bg-teal-50 px-2.5 py-2 text-xs font-medium text-teal-800 hover:bg-teal-100" title="Visualizar Prontuário Consolidado em PDF"><i class="ph ph-file-pdf text-base" aria-hidden="true"></i> Prontuário</button>
                                                    <a href="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . (int) $acolhido['idAcolhido'] . '&subaba=acolhidos#manutencao')); ?>" class="inline-flex h-9 w-9 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/5" aria-label="Editar acolhido"><i class="ph ph-pencil-simple text-lg" aria-hidden="true"></i></a>
                                                    <?php if (appCanAccess('gestao-acolhidos.relatorios/fichas-medicas', $usuarioAtual)): ?>
                                                        <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/gestao-acolhidos/relatorios/fichas-medicas.php?idAcolhido=' . (int) $acolhido['idAcolhido'])); ?>" class="inline-flex h-9 w-9 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/5" aria-label="Imprimir fichas médicas" title="Imprimir fichas médicas"><i class="ph ph-printer text-lg" aria-hidden="true"></i></a>
                                                    <?php endif; ?>
                                                    <form method="post" data-confirm="Excluir este cadastro? A exclusão será bloqueada se houver fichas médicas vinculadas.">
                                                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                        <input type="hidden" name="acao" value="excluirAcolhido">
                                                        <input type="hidden" name="idAcolhido" value="<?php echo (int) $acolhido['idAcolhido']; ?>">
                                                        <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50" aria-label="Excluir acolhido"><i class="ph ph-trash text-lg" aria-hidden="true"></i></button>
                                                    </form>
                                            </div></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$acolhidos): ?>
                                        <tr><td colspan="5" class="px-3 py-10 text-center text-gray-500"><?php echo $pesquisa !== '' ? 'Nenhum acolhido encontrado.' : 'Ainda não há acolhidos cadastrados.'; ?></td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </section>
        </main>
    </div>

    <div id="modalLinhaDoTempoAcolhido" class="fixed inset-0 z-40 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-center justify-between gap-3 border-b border-gray-200 bg-gradient-to-r from-elo-teal to-elo-green px-5 py-4 text-white">
                <div class="flex min-w-0 items-center gap-3">
                    <div id="timelineFotoWrap" class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full border-2 border-white/60 bg-white/15">
                        <i class="ph ph-user text-xl text-white" aria-hidden="true"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="timelineTitulo" class="truncate text-base font-bold">Linha do Tempo de Acolhimentos</h3>
                        <p id="timelineSubtitulo" class="truncate text-xs text-white/85"></p>
                    </div>
                </div>
                <button type="button" id="timelineFechar" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-white/85 hover:bg-white/15 hover:text-white" aria-label="Fechar linha do tempo">
                    <i class="ph ph-x text-xl" aria-hidden="true"></i>
                </button>
            </div>
            <div id="timelineCorpo" class="min-h-0 flex-1 overflow-y-auto p-5"></div>
        </div>
    </div>

    <div id="modalVisualizarDocAcolhido" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="flex h-[88vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-5 py-3">
                <h3 id="modalDocAcolhidoTitulo" class="truncate text-base font-semibold text-gray-800">Documento</h3>
                <div class="flex shrink-0 items-center gap-2">
                    <a id="modalDocAcolhidoDownload" href="#" class="inline-flex items-center gap-1.5 rounded bg-elo-teal px-3 py-1.5 text-xs font-semibold text-white hover:bg-elo-green">
                        <i class="ph ph-download-simple text-sm" aria-hidden="true"></i> Baixar
                    </a>
                    <button type="button" id="modalDocAcolhidoFechar" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100 hover:text-gray-800" aria-label="Fechar">
                        <i class="ph ph-x text-xl" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <div id="modalDocAcolhidoCorpo" class="flex min-h-0 flex-1 items-center justify-center overflow-auto bg-gray-100 p-3"></div>
        </div>
    </div>

    <div data-medical-modal hidden class="fixed inset-0 z-50 items-center justify-center bg-black/50 p-4">
        <section role="dialog" aria-modal="true" aria-labelledby="medical-modal-title" class="w-full max-w-xl rounded-xl bg-white p-6 shadow-2xl">
            <div class="flex items-start justify-between gap-4">
                <div><h2 id="medical-modal-title" class="text-lg font-bold text-gray-900">Ficha médica</h2><p data-modal-subtitle class="mt-1 text-sm text-gray-500"></p></div>
                <button type="button" data-medical-modal-close class="rounded p-1 text-gray-500 hover:bg-gray-100" aria-label="Fechar"><i class="ph ph-x text-xl" aria-hidden="true"></i></button>
            </div>
            <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                <div><dt class="text-xs font-semibold uppercase text-gray-500">Tipo sanguíneo</dt><dd data-modal-blood class="mt-1 text-sm text-gray-800"></dd></div>
                <div><dt class="text-xs font-semibold uppercase text-gray-500">Alergias</dt><dd data-modal-allergies class="mt-1 text-sm text-gray-800"></dd></div>
                <div><dt class="text-xs font-semibold uppercase text-gray-500">Dependências</dt><dd data-modal-dependencies class="mt-1 text-sm text-gray-800"></dd></div>
                <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase text-gray-500">Relevâncias clínicas</dt><dd data-modal-relevance class="mt-1 whitespace-pre-wrap text-sm text-gray-800"></dd></div>
            </dl>
        </section>
    </div>

    <script>
        (() => {
            document.querySelectorAll('[data-resident-tabs]').forEach((tabs) => {
                const buttons = Array.from(tabs.querySelectorAll('[data-resident-tab-target]'));
                const panels = buttons
                    .map((button) => document.getElementById(button.getAttribute('aria-controls')))
                    .filter((panel) => panel !== null);
                const activate = (name) => {
                    const selected = buttons.find((button) => button.dataset.residentTabTarget === name)
                        || buttons[0];
                    buttons.forEach((button) => {
                        const active = button === selected;
                        button.setAttribute('aria-selected', String(active));
                        button.tabIndex = active ? 0 : -1;
                        button.classList.toggle('border-elo-teal', active);
                        button.classList.toggle('text-elo-teal', active);
                        button.classList.toggle('border-transparent', !active);
                        button.classList.toggle('text-gray-500', !active);
                        button.classList.toggle('hover:text-gray-700', !active);
                    });
                    panels.forEach((panel) => {
                        panel.hidden = panel.id !== selected.getAttribute('aria-controls');
                    });
                };
                buttons.forEach((button, index) => {
                    button.addEventListener('click', () => activate(button.dataset.residentTabTarget));
                    button.addEventListener('keydown', (event) => {
                        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
                        event.preventDefault();
                        const direction = event.key === 'ArrowRight' ? 1 : -1;
                        const next = buttons[(index + direction + buttons.length) % buttons.length];
                        activate(next.dataset.residentTabTarget);
                        next.focus();
                    });
                });
                activate(tabs.dataset.initialTab);
            });

            document.querySelectorAll('[data-parent-unknown]').forEach((checkbox) => {
                const field = checkbox.closest('div').querySelector('[data-parent-name]');
                const update = () => {
                    field.disabled = checkbox.checked;
                    field.required = !checkbox.checked;
                    if (checkbox.checked) field.value = '';
                };
                checkbox.addEventListener('change', update);
            });

            const cepInput = document.querySelector('[data-acolhido-cep]');
            const cepButton = document.querySelector('[data-acolhido-cep-lookup]');
            const cepMessage = document.querySelector('[data-acolhido-cep-message]');
            const addressInputs = Array.from(document.querySelectorAll('[data-acolhido-address]'));
            if (cepInput && cepButton && cepMessage && addressInputs.length) {
                const digitsFromCep = () => cepInput.value.replace(/\D/g, '');
                const setCepMessage = (message, kind = 'info') => {
                    cepMessage.textContent = message;
                    cepMessage.classList.toggle('text-red-600', kind === 'error');
                    cepMessage.classList.toggle('text-green-700', kind === 'success');
                    cepMessage.classList.toggle('text-gray-500', kind === 'info');
                };
                const unlockAddress = () => {
                    addressInputs.forEach((input) => {
                        if (input.readOnly) input.value = '';
                        input.readOnly = false;
                        input.removeAttribute('aria-readonly');
                        input.classList.remove('bg-gray-100', 'text-gray-600');
                    });
                };
                let previousCep = digitsFromCep();
                let loadedCep = '';
                let requestSequence = 0;
                let requestController = null;
                const formatCep = () => {
                    const digits = digitsFromCep().slice(0, 8);
                    cepInput.value = digits.length > 5 ? `${digits.slice(0, 5)}-${digits.slice(5)}` : digits;
                    cepInput.setCustomValidity(!digits || (/^\d{8}$/.test(digits) && digits !== '00000000')
                        ? ''
                        : 'Informe um CEP válido com 8 dígitos.');
                };
                const lookupCep = async () => {
                    const cep = digitsFromCep();
                    formatCep();
                    if (!/^\d{8}$/.test(cep) || cep === '00000000') {
                        cepInput.reportValidity();
                        return;
                    }
                    if (cep === loadedCep) return;
                    requestController?.abort();
                    requestController = new AbortController();
                    const controller = requestController;
                    const sequence = ++requestSequence;
                    cepButton.disabled = true;
                    setCepMessage('Consultando CEP...');
                    try {
                        const response = await fetch(`https://viacep.com.br/ws/${cep}/json/`, {
                            headers: { Accept: 'application/json' },
                            signal: controller.signal
                        });
                        if (!response.ok) throw new Error('O serviço de CEP está indisponível. Tente novamente.');
                        const address = await response.json();
                        if (sequence !== requestSequence || digitsFromCep() !== cep) return;
                        if (!address || address.erro === true) {
                            throw new Error('CEP não encontrado. Confira o número e tente novamente.');
                        }
                        if (typeof address.cep !== 'string'
                            || address.cep.replace(/\D/g, '') !== cep
                            || typeof address.localidade !== 'string'
                            || typeof address.uf !== 'string'
                            || (address.logradouro !== undefined && typeof address.logradouro !== 'string')
                            || (address.bairro !== undefined && typeof address.bairro !== 'string')) {
                            throw new Error('O serviço de CEP retornou um endereço inválido.');
                        }
                        const values = {
                            logradouro: address.logradouro || '',
                            bairro: address.bairro || '',
                            cidade: address.localidade.trim(),
                            uf: address.uf.trim().toUpperCase()
                        };
                        if (!values.cidade || !/^[A-Z]{2}$/.test(values.uf)) {
                            throw new Error('O serviço de CEP retornou um endereço incompleto.');
                        }
                        addressInputs.forEach((input) => {
                            input.value = values[input.dataset.acolhidoAddress];
                            if (input.value) {
                                input.readOnly = true;
                                input.setAttribute('aria-readonly', 'true');
                                input.classList.add('bg-gray-100', 'text-gray-600');
                            }
                        });
                        loadedCep = cep;
                        setCepMessage('Endereço preenchido. Altere o CEP para liberar os campos.', 'success');
                    } catch (error) {
                        if (error.name !== 'AbortError' && sequence === requestSequence) {
                            setCepMessage(error.message || 'Falha ao consultar o CEP. Tente novamente.', 'error');
                        }
                    } finally {
                        if (sequence === requestSequence) {
                            cepButton.disabled = false;
                            requestController = null;
                        }
                    }
                };
                cepInput.addEventListener('input', () => {
                    formatCep();
                    const cep = digitsFromCep();
                    if (cep !== previousCep) {
                        if (requestController) {
                            requestController.abort();
                            requestController = null;
                            cepButton.disabled = false;
                        }
                        requestSequence++;
                        unlockAddress();
                        loadedCep = '';
                        setCepMessage('CEP alterado. Consulte para preencher o endereço.');
                        previousCep = cep;
                    }
                });
                cepButton.addEventListener('click', lookupCep);
                formatCep();
            }

            const streetResident = document.querySelector('[data-street-resident]');
            const addressFields = document.querySelector('[data-address-fields]');
            const streetLocation = document.querySelector('[data-street-location]');
            streetResident?.addEventListener('change', () => {
                const isStreetResident = streetResident.checked;
                addressFields.hidden = isStreetResident;
                streetLocation.hidden = !isStreetResident;
                if (isStreetResident) {
                    addressFields.querySelectorAll('input').forEach((input) => {
                        input.value = '';
                        if (input.matches('[data-acolhido-cep]')) {
                            input.dispatchEvent(new Event('input', { bubbles: true }));
                        }
                        input.readOnly = false;
                        input.removeAttribute('aria-readonly');
                        input.classList.remove('bg-gray-100', 'text-gray-600');
                    });
                } else {
                    streetLocation.querySelector('input').value = '';
                }
            });

            const cpf = document.querySelector('[data-acolhido-cpf]');
            cpf?.addEventListener('input', () => {
                const digits = cpf.value.replace(/\D/g, '').slice(0, 11);
                cpf.value = digits.replace(/(\d{3})(\d)/, '$1.$2')
                    .replace(/(\d{3})(\d)/, '$1.$2')
                    .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            });

            document.querySelectorAll('[data-tag-widget]').forEach((widget) => {
                const entry = widget.querySelector('[data-tag-entry]');
                const hidden = widget.querySelector('[data-tag-value]');
                const list = widget.querySelector('[data-tag-list]');
                let tags = [];
                try {
                    const parsed = JSON.parse(hidden.value);
                    tags = Array.isArray(parsed)
                        ? parsed.filter((tag) => typeof tag === 'string').map((tag) => tag.toLocaleUpperCase('pt-BR'))
                        : [];
                } catch (error) {
                    console.error('Não foi possível carregar as tags médicas:', error);
                }
                const sync = () => {
                    hidden.value = JSON.stringify(tags);
                    list.replaceChildren(...tags.map((tag, index) => {
                        const chip = document.createElement('span');
                        chip.className = 'medical-tag inline-flex items-center gap-1 rounded-full bg-teal-50 px-2.5 py-1 text-xs font-medium text-teal-800';
                        const text = document.createElement('span');
                        text.textContent = tag;
                        const remove = document.createElement('button');
                        remove.type = 'button';
                        remove.className = 'rounded-full text-teal-700 hover:text-red-600';
                        remove.setAttribute('aria-label', `Remover ${tag}`);
                        remove.textContent = '×';
                        remove.addEventListener('click', () => {
                            tags.splice(index, 1);
                            sync();
                        });
                        chip.append(text, remove);
                        return chip;
                    }));
                };
                const add = () => {
                    const value = entry.value.toLocaleUpperCase('pt-BR').trim().replace(/,+$/g, '').trim();
                    if (!value) return false;
                    if (value.length > 120) {
                        entry.setCustomValidity('Cada item deve ter até 120 caracteres.');
                        entry.reportValidity();
                        entry.setCustomValidity('');
                        return false;
                    }
                    if (!tags.includes(value)) {
                        if (tags.length >= 50) {
                            entry.setCustomValidity('Cada campo aceita até 50 tags.');
                            entry.reportValidity();
                            entry.setCustomValidity('');
                            return false;
                        }
                        tags.push(value);
                    }
                    entry.value = '';
                    sync();
                    return true;
                };
                entry.addEventListener('input', () => {
                    const cursor = entry.selectionStart;
                    entry.value = entry.value.toLocaleUpperCase('pt-BR');
                    entry.setSelectionRange(cursor, cursor);
                });
                entry.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' || event.key === ',') {
                        event.preventDefault();
                        add();
                    } else if (event.key === 'Tab' && entry.value.trim() !== '') {
                        if (add()) event.preventDefault();
                    } else if (event.key === 'Backspace' && entry.value === '' && tags.length) {
                        tags.pop();
                        sync();
                    }
                });
                entry.addEventListener('blur', add);
                sync();
            });

            const photoInput = document.querySelector('[data-photo-input]');
            const photoPreview = document.querySelector('[data-photo-preview]');
            const photoMessage = document.querySelector('[data-photo-message]');
            const removePhoto = document.querySelector('[data-photo-remove]');
            const setPhotoPreview = (source) => {
                let image = photoPreview.querySelector('[data-photo-image]');
                if (!image) {
                    photoPreview.replaceChildren();
                    image = document.createElement('img');
                    image.dataset.photoImage = '';
                    image.alt = 'Prévia da foto selecionada';
                    image.className = 'h-full w-full object-cover';
                    photoPreview.append(image);
                }
                image.src = source;
            };
            photoInput?.addEventListener('change', () => {
                const file = photoInput.files?.[0];
                if (!file) return;
                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                    photoInput.value = '';
                    photoMessage.textContent = 'Escolha uma foto JPEG, PNG ou WebP de até 5 MB.';
                    return;
                }
                removePhoto && (removePhoto.checked = false);
                photoMessage.textContent = file.name;
                setPhotoPreview(URL.createObjectURL(file));
            });
            removePhoto?.addEventListener('change', () => {
                if (removePhoto.checked && photoInput) photoInput.value = '';
            });

            const cameraPanel = document.querySelector('[data-camera-panel]');
            const video = document.querySelector('[data-photo-video]');
            const openCamera = document.querySelector('[data-camera-open]');
            let cameraStream = null;
            const stopCamera = () => {
                cameraStream?.getTracks().forEach((track) => track.stop());
                cameraStream = null;
                video.srcObject = null;
                cameraPanel.hidden = true;
                cameraPanel.classList.add('hidden');
            };
            openCamera?.addEventListener('click', async () => {
                if (!navigator.mediaDevices?.getUserMedia) {
                    photoMessage.textContent = 'A câmera não está disponível neste navegador ou a página não está em HTTPS. Use “Escolher foto”.';
                    return;
                }
                try {
                    cameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false });
                    video.srcObject = cameraStream;
                    cameraPanel.hidden = false;
                    cameraPanel.classList.remove('hidden');
                    photoMessage.textContent = '';
                } catch (error) {
                    console.error('Falha ao acessar a câmera:', error);
                    photoMessage.textContent = 'Não foi possível acessar a câmera. Verifique a permissão do navegador ou escolha uma foto.';
                }
            });
            document.querySelector('[data-camera-close]')?.addEventListener('click', stopCamera);
            document.querySelector('[data-camera-capture]')?.addEventListener('click', () => {
                if (!video.videoWidth || !video.videoHeight || !cameraStream) {
                    photoMessage.textContent = 'A câmera ainda não está pronta para capturar.';
                    return;
                }
                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                canvas.getContext('2d').drawImage(video, 0, 0);
                canvas.toBlob((blob) => {
                    if (!blob) {
                        photoMessage.textContent = 'Não foi possível capturar a foto. Tente novamente.';
                        return;
                    }
                    const file = new File([blob], 'foto-acolhido.jpg', { type: 'image/jpeg' });
                    const transfer = new DataTransfer();
                    transfer.items.add(file);
                    photoInput.files = transfer.files;
                    photoInput.dispatchEvent(new Event('change', { bubbles: true }));
                    stopCamera();
                }, 'image/jpeg', 0.9);
            });
            window.addEventListener('pagehide', stopCamera, { once: true });

            const detailsModal = document.querySelector('[data-medical-modal]');
            const setDetail = (selector, value) => {
                detailsModal.querySelector(selector).textContent = value || 'Não informado';
            };
            document.querySelectorAll('[data-medical-details]').forEach((button) => {
                button.addEventListener('click', () => {
                    detailsModal.querySelector('[data-modal-subtitle]').textContent = `${button.dataset.name} · ${button.dataset.date}`;
                    setDetail('[data-modal-blood]', button.dataset.blood);
                    setDetail('[data-modal-allergies]', button.dataset.allergies);
                    setDetail('[data-modal-dependencies]', button.dataset.dependencies);
                    setDetail('[data-modal-relevance]', button.dataset.relevance);
                    detailsModal.hidden = false;
                    detailsModal.classList.remove('hidden');
                    detailsModal.classList.add('flex');
                });
            });
            const closeDetails = () => {
                detailsModal.hidden = true;
                detailsModal.classList.add('hidden');
                detailsModal.classList.remove('flex');
            };
            detailsModal.querySelector('[data-medical-modal-close]').addEventListener('click', closeDetails);
            detailsModal.addEventListener('click', (event) => {
                if (event.target === detailsModal) closeDetails();
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !detailsModal.hidden) closeDetails();
            });

            const docModal = document.getElementById('modalVisualizarDocAcolhido');
            const docTitulo = document.getElementById('modalDocAcolhidoTitulo');
            const docDownload = document.getElementById('modalDocAcolhidoDownload');
            const docCorpo = document.getElementById('modalDocAcolhidoCorpo');
            const docFechar = document.getElementById('modalDocAcolhidoFechar');
            if (docModal && docCorpo && docFechar) {
                const closeDocModal = () => {
                    docModal.classList.add('hidden');
                    docModal.classList.remove('flex');
                    docCorpo.replaceChildren();
                };
                docFechar.addEventListener('click', closeDocModal);
                docModal.addEventListener('click', (e) => { if (e.target === docModal) closeDocModal(); });
                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' && !docModal.classList.contains('hidden')) closeDocModal();
                });
                document.addEventListener('click', (e) => {
                    const btn = e.target.closest('[data-open-doc-modal]');
                    if (!btn) return;
                    const url = btn.dataset.url || '';
                    const dl = btn.dataset.download || url;
                    const titulo = btn.dataset.titulo || 'Documento';
                    const ext = (btn.dataset.ext || '').toLowerCase();
                    docTitulo.textContent = titulo;
                    docDownload.href = dl;
                    docCorpo.replaceChildren();
                    if (ext === 'pdf') {
                        const iframe = document.createElement('iframe');
                        iframe.src = url;
                        iframe.title = titulo;
                        iframe.className = 'h-full w-full rounded border border-gray-200 bg-white';
                        docCorpo.append(iframe);
                    } else {
                        const img = document.createElement('img');
                        img.src = url;
                        img.alt = titulo;
                        img.className = 'max-h-full max-w-full rounded object-contain shadow';
                        docCorpo.append(img);
                    }
                    docModal.classList.remove('hidden');
                    docModal.classList.add('flex');
                });
            }

            const tlModal = document.getElementById('modalLinhaDoTempoAcolhido');
            const tlTitulo = document.getElementById('timelineTitulo');
            const tlSubtitulo = document.getElementById('timelineSubtitulo');
            const tlFotoWrap = document.getElementById('timelineFotoWrap');
            const tlCorpo = document.getElementById('timelineCorpo');
            const tlFechar = document.getElementById('timelineFechar');
            const csrfTokenTimeline = <?php echo json_encode(appCsrfToken(), JSON_THROW_ON_ERROR); ?>;
            const tabTokenTimeline = <?php echo json_encode((string) (appCurrentTabToken() ?? ''), JSON_THROW_ON_ERROR); ?>;
            if (tlModal && tlCorpo && tlFechar) {
                const closeTimeline = () => {
                    tlModal.classList.add('hidden');
                    tlModal.classList.remove('flex');
                    tlCorpo.replaceChildren();
                };
                tlFechar.addEventListener('click', closeTimeline);
                tlModal.addEventListener('click', (e) => { if (e.target === tlModal) closeTimeline(); });
                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' && !tlModal.classList.contains('hidden') && docModal?.classList.contains('hidden')) {
                        closeTimeline();
                    }
                });

                const el = (tag, cls, text) => {
                    const node = document.createElement(tag);
                    if (cls) node.className = cls;
                    if (text !== undefined && text !== null) node.textContent = String(text);
                    return node;
                };

                const renderTimeline = (data) => {
                    const ac = data.acolhido;
                    const res = data.resumo;
                    tlTitulo.textContent = ac.nome;
                    tlSubtitulo.textContent = `Cadastro #${ac.id} · Nascimento: ${ac.nascimento} (${ac.idade} anos)`;
                    tlFotoWrap.replaceChildren();
                    if (ac.fotoUrl) {
                        const img = el('img', 'h-full w-full object-cover');
                        img.src = ac.fotoUrl;
                        img.alt = ac.nome;
                        tlFotoWrap.append(img);
                    } else {
                        tlFotoWrap.append(el('i', 'ph ph-user text-xl text-white'));
                    }

                    tlCorpo.replaceChildren();

                    // KPIs de resumo
                    const kpiGrid = el('div', 'mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4');
                    const makeKpi = (label, value, tone) => {
                        const box = el('div', `rounded-xl border p-3 ${tone}`);
                        box.append(el('p', 'text-[11px] font-semibold uppercase tracking-wide opacity-75', label));
                        box.append(el('p', 'mt-1 text-sm font-bold', value));
                        return box;
                    };
                    kpiGrid.append(
                        makeKpi('Passagens', `${res.totalAcolhimentos} acolhimento(s)`, 'border-teal-200 bg-teal-50 text-teal-900'),
                        makeKpi('Tempo acumulado', res.tempoAcumuladoTexto, 'border-indigo-200 bg-indigo-50 text-indigo-900'),
                        makeKpi('Situação atual', res.ativoAgora ? 'Acolhido ativo' : 'Sem acolhimento ativo', res.ativoAgora ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-gray-200 bg-gray-50 text-gray-700'),
                        makeKpi('Prontuário', `${res.totalFichas} ficha(s) · ${res.totalDocumentos} doc(s)`, 'border-slate-200 bg-slate-50 text-slate-800')
                    );
                    tlCorpo.append(kpiGrid);

                    if (res.leitoAtual) {
                        const leitoBanner = el('div', 'mb-5 flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-2.5 text-xs font-medium text-blue-900');
                        leitoBanner.append(el('i', 'ph ph-bed text-base text-blue-700'));
                        leitoBanner.append(el('span', '', `Leito atual: ${res.leitoAtual}`));
                        tlCorpo.append(leitoBanner);
                    }

                    if (!data.acolhimentos.length) {
                        const vazio = el('div', 'rounded-xl border-2 border-dashed border-gray-200 bg-gray-50 p-8 text-center text-sm text-gray-500');
                        vazio.append(el('i', 'ph ph-clock-counter-clockwise mb-2 inline-block text-3xl text-gray-400'));
                        vazio.append(el('p', 'font-medium text-gray-700', 'Nenhum acolhimento registrado ainda.'));
                        vazio.append(el('p', 'mt-1 text-xs text-gray-500', 'Assim que este acolhido for admitido em Movimentações → Acolhimentos, o histórico completo aparecerá aqui.'));
                        tlCorpo.append(vazio);
                        return;
                    }

                    // Linha do tempo vertical
                    const rail = el('div', 'relative space-y-5 border-l-2 border-gray-200 pl-6 ml-2');
                    data.acolhimentos.forEach((item) => {
                        const card = el('article', 'relative rounded-xl border border-gray-200 bg-white p-4 shadow-sm');
                        const dot = el('span', `absolute -left-[33px] top-4 flex h-4 w-4 items-center justify-center rounded-full ring-4 ring-white ${item.emAndamento ? 'bg-emerald-500' : 'bg-indigo-500'}`);
                        card.append(dot);

                        const top = el('div', 'flex flex-wrap items-center justify-between gap-2');
                        const leftHead = el('div', 'flex flex-wrap items-center gap-2');
                        leftHead.append(el('h4', 'text-sm font-bold text-gray-900', `Acolhimento #${item.id}`));
                        leftHead.append(el('span', `rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${item.emAndamento ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-700'}`, item.emAndamento ? 'Em andamento' : 'Encerrado'));
                        top.append(leftHead);
                        top.append(el('span', 'inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800', `⏱ ${item.tempoTexto}`));
                        card.append(top);

                        const datas = el('div', 'mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-gray-600');
                        datas.append(el('span', '', `Entrada: ${item.dataEntrada}`));
                        datas.append(el('span', '', `Saída: ${item.dataSaida || 'Em andamento'}`));
                        datas.append(el('span', '', `Pertences: ${item.qtdEntrada} entrada` + (item.qtdSaida !== null ? ` · ${item.qtdSaida} saída` : '')));
                        card.append(datas);

                        const motivos = el('div', 'mt-3 space-y-1.5 text-xs text-gray-700');
                        const mIn = el('p', '');
                        mIn.append(el('strong', 'text-gray-900', 'Motivo da entrada: '), document.createTextNode(item.motivoEntrada));
                        motivos.append(mIn);
                        if (item.motivoSaida) {
                            const mOut = el('p', '');
                            mOut.append(el('strong', 'text-gray-900', 'Motivo da saída: '), document.createTextNode(item.motivoSaida));
                            motivos.append(mOut);
                        }
                        if (item.responsavelJudicial || item.processoJudicial) {
                            const jud = el('p', 'text-gray-600');
                            const partesJud = [];
                            if (item.responsavelJudicial) partesJud.push(`Resp.: ${item.responsavelJudicial}`);
                            if (item.processoJudicial) partesJud.push(`Proc.: ${item.processoJudicial}`);
                            jud.textContent = partesJud.join(' · ');
                            motivos.append(jud);
                        }
                        card.append(motivos);

                        if (item.leitos && item.leitos.length) {
                            const leitosBox = el('div', 'mt-3 rounded-lg border border-gray-100 bg-gray-50 p-2.5');
                            leitosBox.append(el('p', 'mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500', `Acomodações neste período (${item.leitos.length})`));
                            const ul = el('ul', 'space-y-1 text-xs text-gray-700');
                            item.leitos.forEach((l) => {
                                const li = el('li', 'flex flex-wrap items-center justify-between gap-2');
                                li.append(el('span', 'font-medium', l.local));
                                li.append(el('span', 'text-[11px] text-gray-500', `${l.inicio} → ${l.fim}`));
                                ul.append(li);
                            });
                            leitosBox.append(ul);
                            card.append(leitosBox);
                        }

                        const actions = el('div', 'mt-3 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-2.5');
                        if (item.termoEntradaUrl) {
                            const bEnt = el('button', 'inline-flex items-center gap-1 rounded border border-teal-200 bg-teal-50 px-2.5 py-1 text-xs font-medium text-teal-800 hover:bg-teal-100', 'Termo entrada');
                            bEnt.type = 'button';
                            bEnt.dataset.openDocModal = '';
                            bEnt.dataset.url = item.termoEntradaUrl;
                            bEnt.dataset.download = item.termoEntradaDl || item.termoEntradaUrl;
                            bEnt.dataset.titulo = `Termo de Acolhimento — #${item.id} · ${ac.nome}`;
                            bEnt.dataset.ext = 'pdf';
                            actions.append(bEnt);
                        }
                        if (item.termoSaidaUrl) {
                            const bSai = el('button', 'inline-flex items-center gap-1 rounded border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-800 hover:bg-indigo-100', 'Termo saída');
                            bSai.type = 'button';
                            bSai.dataset.openDocModal = '';
                            bSai.dataset.url = item.termoSaidaUrl;
                            bSai.dataset.download = item.termoSaidaDl || item.termoSaidaUrl;
                            bSai.dataset.titulo = `Termo de Desligamento — #${item.id} · ${ac.nome}`;
                            bSai.dataset.ext = 'pdf';
                            actions.append(bSai);
                        }
                        if (item.editarUrl) {
                            const aEd = el('a', 'inline-flex items-center gap-1 rounded border border-gray-200 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50', 'Abrir acolhimento');
                            aEd.href = item.editarUrl;
                            actions.append(aEd);
                        }
                        if (actions.children.length) card.append(actions);

                        rail.append(card);
                    });
                    tlCorpo.append(rail);
                };

                document.addEventListener('click', async (e) => {
                    const btn = e.target.closest('[data-open-timeline]');
                    if (!btn) return;
                    const id = btn.dataset.id;
                    const nome = btn.dataset.nome || 'Acolhido';
                    if (!id) return;

                    tlTitulo.textContent = nome;
                    tlSubtitulo.textContent = 'Carregando linha do tempo...';
                    tlFotoWrap.replaceChildren(el('i', 'ph ph-user text-xl text-white'));
                    tlCorpo.replaceChildren(el('p', 'py-10 text-center text-sm text-gray-500', 'Buscando histórico de acolhimentos...'));
                    tlModal.classList.remove('hidden');
                    tlModal.classList.add('flex');

                    const body = new FormData();
                    body.set('csrfToken', csrfTokenTimeline);
                    if (tabTokenTimeline) body.set('tabToken', tabTokenTimeline);
                    body.set('acao', 'buscarLinhaDoTempo');
                    body.set('idAcolhido', id);
                    try {
                        const resp = await fetch(window.location.href, {
                            method: 'POST',
                            body,
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        const data = await resp.json();
                        if (!resp.ok || !data.ok) {
                            throw new Error(data.message || 'Falha ao carregar linha do tempo.');
                        }
                        renderTimeline(data);
                    } catch (err) {
                        tlCorpo.replaceChildren(el('p', 'rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700', err.message || 'Erro ao carregar linha do tempo.'));
                    }
                });
            }
        })();
    </script>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
</body>
</html>
