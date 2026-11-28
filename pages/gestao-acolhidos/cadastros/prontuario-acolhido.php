<?php
require_once __DIR__ . '/../../../auth/access.php';
require_once __DIR__ . '/../../../auth/acolhido-fotos.php';
$usuarioAtual = appRequirePage('gestao-acolhidos.cadastros/acolhidos');
$pdo = appPdo();

$idInput = $_GET['id'] ?? null;
$idAcolhido = is_scalar($idInput) ? filter_var($idInput, FILTER_VALIDATE_INT) : false;
if ($idAcolhido === false || $idAcolhido < 1) {
    http_response_code(404);
    exit('Acolhido não encontrado.');
}

$stmtAcolhido = $pdo->prepare(
    'SELECT a.*, criador.nomeCompleto AS criadoPor
     FROM tbAcolhido a
     INNER JOIN tbUsuario criador ON criador.idUsuario = a.idUsuarioCriacao
     WHERE a.idAcolhido = :id
     LIMIT 1'
);
$stmtAcolhido->execute(['id' => $idAcolhido]);
$acolhido = $stmtAcolhido->fetch(PDO::FETCH_ASSOC);
if (!$acolhido) {
    http_response_code(404);
    exit('Acolhido não encontrado.');
}

$instituicao = $pdo->query('SELECT * FROM tbInformacoesInstituicao WHERE idInformacoes = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];

$stmtFichas = $pdo->prepare(
    'SELECT f.*, u.nomeCompleto AS criadoPor
     FROM tbFichaMedica f
     INNER JOIN tbUsuario u ON u.idUsuario = f.idUsuarioCriacao
     WHERE f.idAcolhido = :id
     ORDER BY f.dataRegistro DESC, f.idFichaMedica DESC
     LIMIT 10'
);
$stmtFichas->execute(['id' => $idAcolhido]);
$fichas = $stmtFichas->fetchAll(PDO::FETCH_ASSOC);
$ultimaFicha = $fichas[0] ?? null;

$stmtAcolhimentos = $pdo->prepare(
    'SELECT a.*, u.nomeCompleto AS criadoPor
     FROM tbAcolhimento a
     INNER JOIN tbUsuario u ON u.idUsuario = a.idUsuarioCriacao
     WHERE a.idAcolhido = :id
     ORDER BY a.dataEntrada DESC, a.idAcolhimento DESC
     LIMIT 15'
);
$stmtAcolhimentos->execute(['id' => $idAcolhido]);
$acolhimentos = $stmtAcolhimentos->fetchAll(PDO::FETCH_ASSOC);
$acolhimentoAtual = null;
foreach ($acolhimentos as $ac) {
    if ($ac['dataSaida'] === null) {
        $acolhimentoAtual = $ac;
        break;
    }
}
$acolhimentoReferencia = $acolhimentoAtual ?? ($acolhimentos[0] ?? null);

$acomodacaoAtual = null;
$historicoAcomodacoes = [];
if ($acolhimentoReferencia) {
    $stmtAc = $pdo->prepare(
        'SELECT h.*
         FROM tbAcomodacaoAcolhido h
         INNER JOIN tbAcolhimento a ON a.idAcolhimento = h.idAcolhimento
         WHERE a.idAcolhido = :id
         ORDER BY h.inicioEm DESC, h.idAcomodacao DESC
         LIMIT 10'
    );
    $stmtAc->execute(['id' => $idAcolhido]);
    $historicoAcomodacoes = $stmtAc->fetchAll(PDO::FETCH_ASSOC);
    foreach ($historicoAcomodacoes as $hAc) {
        if ($hAc['fimEm'] === null) {
            $acomodacaoAtual = $hAc;
            break;
        }
    }
}

$documentos = [];
try {
    $stmtDocs = $pdo->prepare(
        'SELECT tipoDocumento, titulo, numeroDocumento, dataDocumento, nomeOriginalArquivo
         FROM tbDocumentoAcolhido
         WHERE idAcolhido = :id
         ORDER BY criadoEm DESC, idDocumentoAcolhido DESC'
    );
    $stmtDocs->execute(['id' => $idAcolhido]);
    $documentos = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable) {
    $documentos = [];
}

$formatarCpf = static function (?string $cpf): string {
    $d = preg_replace('/\D+/', '', (string) $cpf) ?? '';
    return strlen($d) === 11
        ? substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-' . substr($d, 9, 2)
        : ($d !== '' ? $d : 'Não informado');
};
$formatarCnpj = static function (?string $cnpj): string {
    $d = preg_replace('/\D+/', '', (string) $cnpj) ?? '';
    return strlen($d) === 14
        ? substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2)
        : $d;
};
$formatarCep = static function (?string $cep): string {
    $d = preg_replace('/\D+/', '', (string) $cep) ?? '';
    return strlen($d) === 8 ? substr($d, 0, 5) . '-' . substr($d, 5, 3) : $d;
};
$decodificarJsonLista = static function (?string $raw): array {
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    try {
        $arr = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        return is_array($arr) ? $arr : [];
    } catch (Throwable) {
        return [];
    }
};

$fotoDataUri = null;
$fotoPath = appAcolhidoFotoPath(is_string($acolhido['caminhoFoto'] ?? null) ? $acolhido['caminhoFoto'] : null);
if ($fotoPath !== null && is_file($fotoPath)) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($fotoPath);
    if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
        $rawImg = @file_get_contents($fotoPath);
        $src = is_string($rawImg) ? @imagecreatefromstring($rawImg) : false;
        if ($src !== false) {
            $sw = imagesx($src);
            $sh = imagesy($src);
            $targetRatio = 3 / 4;
            $srcRatio = $sw / max(1, $sh);
            if ($srcRatio > $targetRatio) {
                $cropH = $sh;
                $cropW = (int) round($sh * $targetRatio);
                $cropX = (int) round(($sw - $cropW) / 2);
                $cropY = 0;
            } else {
                $cropW = $sw;
                $cropH = (int) round($sw / $targetRatio);
                $cropX = 0;
                $cropY = (int) round(($sh - $cropH) / 2);
            }
            $dst = imagecreatetruecolor(240, 320);
            imagecopyresampled($dst, $src, 0, 0, $cropX, $cropY, 240, 320, max(1, $cropW), max(1, $cropH));
            ob_start();
            imagejpeg($dst, null, 88);
            $jpegData = ob_get_clean();
            imagedestroy($src);
            imagedestroy($dst);
            if (is_string($jpegData) && $jpegData !== '') {
                $fotoDataUri = 'data:image/jpeg;base64,' . base64_encode($jpegData);
            }
        }
    }
    if ($fotoDataUri === null && is_string($mime) && str_starts_with($mime, 'image/')) {
        $bytes = @file_get_contents($fotoPath);
        if (is_string($bytes) && $bytes !== '') {
            $fotoDataUri = 'data:' . $mime . ';base64,' . base64_encode($bytes);
        }
    }
}

$nascDt = new DateTimeImmutable((string) $acolhido['dataNascimento']);
$idade = $nascDt->diff(new DateTimeImmutable('today'))->y;

$nomeInst = trim((string) ($instituicao['nomeFantasia'] ?? ''))
    ?: trim((string) ($instituicao['razaoSocial'] ?? ''))
    ?: 'Casa de Acolhimento · Sistema Elo';
$cnpjInst = $formatarCnpj($instituicao['cnpj'] ?? '');
$enderecoAcolhido = (int) $acolhido['moradorRua'] === 1
    ? 'Situação de rua' . (!empty($acolhido['localMoradia']) ? ' — Ref.: ' . $acolhido['localMoradia'] : '')
    : (implode(' · ', array_filter([
        trim((string) ($acolhido['logradouro'] ?? '') . (!empty($acolhido['numero']) ? ', ' . $acolhido['numero'] : '') . (!empty($acolhido['complemento']) ? ' - ' . $acolhido['complemento'] : '')),
        (string) ($acolhido['bairro'] ?? ''),
        trim((string) ($acolhido['cidade'] ?? '') . (!empty($acolhido['uf']) ? '/' . $acolhido['uf'] : ''), '/'),
        !empty($acolhido['cep']) ? 'CEP ' . $formatarCep((string) $acolhido['cep']) : '',
    ], static fn (string $v): bool => trim($v) !== '')) ?: 'Não informado');

$alergias = $ultimaFicha ? $decodificarJsonLista((string) $ultimaFicha['alergias']) : [];
$dependencias = $ultimaFicha ? $decodificarJsonLista((string) $ultimaFicha['dependencias']) : [];
$relevancias = $ultimaFicha ? $decodificarJsonLista((string) $ultimaFicha['relevanciasClinicas']) : [];
$inventario = $acolhimentoReferencia ? $decodificarJsonLista((string) $acolhimentoReferencia['inventarioPertences']) : [];
$inventarioSaida = $acolhimentoReferencia ? $decodificarJsonLista((string) ($acolhimentoReferencia['inventarioSaida'] ?? '')) : [];

$renderBadges = static function (array $items, string $class = 'badge'): string {
    if (!$items) {
        return '<span class="muted">Nenhum registro</span>';
    }
    $out = '';
    foreach ($items as $it) {
        if (is_string($it) && trim($it) !== '') {
            $out .= '<span class="' . $class . '">' . appEscape($it) . '</span> ';
        }
    }
    return $out !== '' ? $out : '<span class="muted">Nenhum registro</span>';
};

$statusSituacaoHtml = $acolhimentoAtual
    ? '<span class="pill pill-green">Acolhido Ativo · Desde ' . appEscape(date('d/m/Y', strtotime((string) $acolhimentoAtual['dataEntrada']))) . '</span>'
    : '<span class="pill pill-gray">Sem acolhimento ativo no momento</span>';

$leitoTexto = $acomodacaoAtual
    ? $acomodacaoAtual['blocoSnapshot'] . ' › Quarto ' . $acomodacaoAtual['quartoSnapshot'] . ' › Leito ' . $acomodacaoAtual['leitoSnapshot']
    : ($acolhimentoAtual ? 'Aguardando alocação de leito' : '—');

$html = '<!DOCTYPE html><html lang="pt-br"><head><meta charset="UTF-8"><style>
@page { margin: 12mm 13mm 14mm 13mm; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #1e293b; line-height: 1.4; }
.header { border-bottom: 2px solid #007c89; padding-bottom: 6px; margin-bottom: 12px; }
.header-tbl { width: 100%; border-collapse: collapse; }
.inst-name { font-size: 12pt; font-weight: bold; color: #0f172a; }
.doc-title { font-size: 14pt; font-weight: bold; color: #007c89; text-transform: uppercase; letter-spacing: 0.5px; }
.muted { color: #64748b; font-size: 8pt; }
.profile-tbl { width: 100%; border-collapse: collapse; margin-bottom: 12px; border: 1px solid #cbd5e1; background: #f8fafc; }
.profile-tbl td { padding: 8px 10px; vertical-align: top; }
.photo-box { width: 28mm; text-align: center; }
.photo-img { width: 25mm; height: 33mm; border: 1px solid #cbd5e1; border-radius: 4px; }
.photo-placeholder { width: 25mm; height: 33mm; border: 1px dashed #94a3b8; background: #e2e8f0; color: #64748b; font-size: 7.5pt; line-height: 33mm; text-align: center; }
.name-big { font-size: 12.5pt; font-weight: bold; color: #0f172a; margin-bottom: 3px; }
.pill { display: inline-block; padding: 2px 7px; border-radius: 10px; font-size: 7.5pt; font-weight: bold; }
.pill-green { background: #dcfce7; color: #166534; }
.pill-gray { background: #e2e8f0; color: #475569; }
.pill-red { background: #fee2e2; color: #991b1b; }
.section { margin-bottom: 11px; page-break-inside: avoid; }
.section-title { background: #007c89; color: #ffffff; font-size: 8.5pt; font-weight: bold; text-transform: uppercase; padding: 4px 8px; letter-spacing: 0.4px; margin-bottom: 6px; }
.info-grid { width: 100%; border-collapse: collapse; }
.info-grid td { padding: 4px 6px; border: 1px solid #e2e8f0; vertical-align: top; }
.lbl { display: block; font-size: 7pt; font-weight: bold; text-transform: uppercase; color: #64748b; margin-bottom: 1px; }
.data-tbl { width: 100%; border-collapse: collapse; font-size: 8pt; }
.data-tbl th { background: #f1f5f9; color: #334155; text-align: left; padding: 4px 6px; border: 1px solid #cbd5e1; font-size: 7.5pt; text-transform: uppercase; }
.data-tbl td { padding: 4px 6px; border: 1px solid #e2e8f0; vertical-align: top; }
.badge { display: inline-block; background: #e0f2fe; color: #075985; padding: 1.5px 6px; border-radius: 3px; font-size: 7.5pt; font-weight: bold; margin: 1px 2px 1px 0; }
.badge-red { background: #fee2e2; color: #991b1b; }
.badge-amber { background: #fef3c7; color: #92400e; }
.footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 7pt; color: #64748b; border-top: 1px solid #cbd5e1; padding-top: 3px; text-align: center; }
</style></head><body>

<div class="header">
    <table class="header-tbl">
        <tr>
            <td>
                <div class="inst-name">' . appEscape($nomeInst) . '</div>
                <div class="muted">' . ($cnpjInst !== '' ? 'CNPJ: ' . appEscape($cnpjInst) . ' · ' : '') . 'Sistema Elo — Gestão de Acolhidos</div>
            </td>
            <td style="text-align:right; vertical-align:bottom;">
                <div class="doc-title">Prontuário Consolidado</div>
                <div class="muted">Cadastro #' . (int) $acolhido['idAcolhido'] . ' · Emitido em ' . date('d/m/Y H:i') . '</div>
            </td>
        </tr>
    </table>
</div>

<table class="profile-tbl">
    <tr>
        <td class="photo-box">'
            . ($fotoDataUri !== null
                ? '<img src="' . $fotoDataUri . '" class="photo-img" alt="Foto">'
                : '<div class="photo-placeholder">Sem foto</div>') .
        '</td>
        <td>
            <div class="name-big">' . appEscape((string) $acolhido['nomeCompleto']) . '</div>
            <div style="margin-bottom:6px;">' . $statusSituacaoHtml . '</div>
            <table class="info-grid" style="background:#fff;">
                <tr>
                    <td><span class="lbl">CPF</span>' . appEscape($formatarCpf($acolhido['cpf'] ?? null)) . '</td>
                    <td><span class="lbl">RG</span>' . appEscape((string) ($acolhido['rg'] ?: 'Não informado')) . '</td>
                    <td><span class="lbl">Nascimento / Idade</span>' . appEscape($nascDt->format('d/m/Y')) . ' (' . $idade . ' anos)</td>
                    <td><span class="lbl">Sexo</span>' . appEscape((string) $acolhido['sexo']) . '</td>
                </tr>
                <tr>
                    <td colspan="2"><span class="lbl">Mãe</span>' . ((int) $acolhido['maeDesconhecida'] === 1 ? 'Desconhecida / não consta' : appEscape((string) ($acolhido['nomeMae'] ?: 'Não informado'))) . '</td>
                    <td colspan="2"><span class="lbl">Pai</span>' . ((int) $acolhido['paiDesconhecido'] === 1 ? 'Desconhecido / não consta' : appEscape((string) ($acolhido['nomePai'] ?: 'Não informado'))) . '</td>
                </tr>
                <tr>
                    <td colspan="2"><span class="lbl">Endereço / Referência</span>' . appEscape($enderecoAcolhido) . '</td>
                    <td colspan="2"><span class="lbl">Acomodação / Leito Atual</span><strong>' . appEscape($leitoTexto) . '</strong></td>
                </tr>
            </table>
        </td>
    </tr>
</table>';

$html .= '<div class="section">
    <div class="section-title">1. Informações Clínicas e Ficha Médica ' . ($ultimaFicha ? '(Última atualização: ' . appEscape(date('d/m/Y', strtotime((string) $ultimaFicha['dataRegistro']))) . ' · ' . count($fichas) . ' ficha(s) no histórico)' : '') . '</div>';
if ($ultimaFicha) {
    $html .= '<table class="info-grid">
        <tr>
            <td style="width:22%;"><span class="lbl">Tipo Sanguíneo</span><strong style="font-size:11pt;color:#991b1b;">' . appEscape((string) $ultimaFicha['tipoSanguineo']) . '</strong></td>
            <td style="width:78%;"><span class="lbl">Alergias</span>' . $renderBadges($alergias, 'badge badge-red') . '</td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Dependências</span>' . $renderBadges($dependencias, 'badge badge-amber') . '</td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Relevâncias Clínicas</span>' . $renderBadges($relevancias, 'badge') . '</td>
        </tr>
    </table>';
} else {
    $html .= '<p class="muted" style="padding:4px 0;">Nenhuma ficha médica cadastrada até o momento.</p>';
}
$html .= '</div>';

$html .= '<div class="section">
    <div class="section-title">2. Acolhimento ' . ($acolhimentoAtual ? 'Atual (#' . (int) $acolhimentoAtual['idAcolhimento'] . ')' : ($acolhimentoReferencia ? 'Mais Recente (#' . (int) $acolhimentoReferencia['idAcolhimento'] . ')' : '')) . '</div>';
if ($acolhimentoReferencia) {
    $entradaDt = new DateTimeImmutable((string) $acolhimentoReferencia['dataEntrada']);
    $fimDt = !empty($acolhimentoReferencia['dataSaida']) ? new DateTimeImmutable((string) $acolhimentoReferencia['dataSaida']) : new DateTimeImmutable('today');
    $diasPermanencia = max(0, (int) $entradaDt->diff($fimDt)->days);
    $html .= '<table class="info-grid">
        <tr>
            <td><span class="lbl">Data de Entrada</span>' . appEscape($entradaDt->format('d/m/Y')) . '</td>
            <td><span class="lbl">Data de Saída</span>' . (!empty($acolhimentoReferencia['dataSaida']) ? appEscape(date('d/m/Y', strtotime((string) $acolhimentoReferencia['dataSaida']))) : 'Em andamento') . '</td>
            <td><span class="lbl">Tempo de Permanência</span>' . $diasPermanencia . ' dia(s)</td>
            <td><span class="lbl">Processo Judicial</span>' . appEscape((string) ($acolhimentoReferencia['processoJudicial'] ?: 'Não informado')) . '</td>
        </tr>
        <tr>
            <td colspan="2"><span class="lbl">Responsável Judicial / Legal</span>' . appEscape((string) ($acolhimentoReferencia['responsavelJudicial'] ?: 'Não informado')) . (!empty($acolhimentoReferencia['parentescoResponsavel']) ? ' (' . appEscape((string) $acolhimentoReferencia['parentescoResponsavel']) . ')' : '') . '</td>
            <td><span class="lbl">Documento do Responsável</span>' . appEscape((string) ($acolhimentoReferencia['documentoResponsavel'] ?: '—')) . '</td>
            <td><span class="lbl">Telefone do Responsável</span>' . appEscape((string) ($acolhimentoReferencia['telefoneResponsavel'] ?: '—')) . '</td>
        </tr>
        <tr>
            <td colspan="4"><span class="lbl">Motivo da Entrada</span>' . nl2br(appEscape((string) $acolhimentoReferencia['motivoEntrada'])) . '</td>
        </tr>';
    if (!empty($acolhimentoReferencia['motivoSaida'])) {
        $html .= '<tr><td colspan="4"><span class="lbl">Motivo da Saída / Desligamento</span>' . nl2br(appEscape((string) $acolhimentoReferencia['motivoSaida'])) . '</td></tr>';
    }
    if (!empty($acolhimentoReferencia['observacoesGerais'])) {
        $html .= '<tr><td colspan="4"><span class="lbl">Observações Gerais</span>' . nl2br(appEscape((string) $acolhimentoReferencia['observacoesGerais'])) . '</td></tr>';
    }
    $html .= '</table>';
} else {
    $html .= '<p class="muted" style="padding:4px 0;">Nenhum acolhimento registrado para esta pessoa.</p>';
}
$html .= '</div>';

if ($inventario || $inventarioSaida) {
    $html .= '<div class="section">
        <div class="section-title">3. Inventário de Pertences (Acolhimento #' . (int) $acolhimentoReferencia['idAcolhimento'] . ')</div>';
    if ($inventario) {
        $html .= '<p style="font-size:8pt;font-weight:bold;margin:0 0 3px;color:#334155;">Pertences na entrada (' . count($inventario) . ')</p>
            <table class="data-tbl" style="margin-bottom:6px;">
                <thead><tr><th style="width:45%;">Item</th><th style="width:12%;">Qtd.</th><th>Observações</th></tr></thead><tbody>';
        foreach ($inventario as $it) {
            if (!is_array($it)) {
                continue;
            }
            $html .= '<tr><td>' . appEscape((string) ($it['item'] ?? '')) . '</td><td>' . (int) ($it['quantidade'] ?? 1) . '</td><td>' . appEscape((string) ($it['observacao'] ?? '—')) . '</td></tr>';
        }
        $html .= '</tbody></table>';
    }
    if ($inventarioSaida) {
        $html .= '<p style="font-size:8pt;font-weight:bold;margin:0 0 3px;color:#3730a3;">Pertences levados na saída (' . count($inventarioSaida) . ')</p>
            <table class="data-tbl">
                <thead><tr><th style="width:45%;">Item</th><th style="width:12%;">Qtd.</th><th>Estado / Observações</th></tr></thead><tbody>';
        foreach ($inventarioSaida as $itS) {
            if (!is_array($itS)) {
                continue;
            }
            $html .= '<tr><td>' . appEscape((string) ($itS['item'] ?? '')) . '</td><td>' . (int) ($itS['quantidade'] ?? 1) . '</td><td>' . appEscape((string) ($itS['observacao'] ?? '—')) . '</td></tr>';
        }
        $html .= '</tbody></table>';
    }
    $html .= '</div>';
}

$html .= '<div class="section">
    <div class="section-title">4. Documentos Pessoais Arquivados (' . count($documentos) . ')</div>';
if ($documentos) {
    $html .= '<table class="data-tbl">
        <thead><tr><th>Tipo</th><th>Título</th><th>Número</th><th>Data</th><th>Arquivo</th></tr></thead><tbody>';
    foreach ($documentos as $doc) {
        $html .= '<tr>
            <td>' . appEscape((string) $doc['tipoDocumento']) . '</td>
            <td>' . appEscape((string) $doc['titulo']) . '</td>
            <td>' . appEscape((string) ($doc['numeroDocumento'] ?: '—')) . '</td>
            <td>' . (!empty($doc['dataDocumento']) ? appEscape(date('d/m/Y', strtotime((string) $doc['dataDocumento']))) : '—') . '</td>
            <td>' . appEscape((string) $doc['nomeOriginalArquivo']) . '</td>
        </tr>';
    }
    $html .= '</tbody></table>';
} else {
    $html .= '<p class="muted" style="padding:4px 0;">Nenhum documento pessoal digitalizado anexado a este prontuário.</p>';
}
$html .= '</div>';

if ($historicoAcomodacoes) {
    $html .= '<div class="section">
        <div class="section-title">5. Histórico Recente de Acomodações (Leitos)</div>
        <table class="data-tbl">
            <thead><tr><th>Bloco / Quarto / Leito</th><th>Início</th><th>Fim</th><th>Observações</th></tr></thead><tbody>';
    foreach ($historicoAcomodacoes as $hAc) {
        $html .= '<tr>
            <td>' . appEscape($hAc['blocoSnapshot'] . ' › Quarto ' . $hAc['quartoSnapshot'] . ' › Leito ' . $hAc['leitoSnapshot']) . '</td>
            <td>' . appEscape(date('d/m/Y H:i', strtotime((string) $hAc['inicioEm']))) . '</td>
            <td>' . ($hAc['fimEm'] === null ? '<strong>Atual</strong>' : appEscape(date('d/m/Y H:i', strtotime((string) $hAc['fimEm'])))) . '</td>
            <td>' . appEscape((string) ($hAc['observacoes'] ?: '—')) . '</td>
        </tr>';
    }
    $html .= '</tbody></table></div>';
}

$html .= '<div class="footer">Documento confidencial emitido por ' . appEscape((string) $usuarioAtual['nomeCompleto']) . ' em ' . date('d/m/Y \à\s H:i') . ' · Sistema Elo</div></body></html>';

require_once __DIR__ . '/../../../vendor/autoload.php';
$options = new \Dompdf\Options();
$options->set('defaultFont', 'DejaVu Sans');
$options->set('isRemoteEnabled', false);
$pdf = new \Dompdf\Dompdf($options);
$pdf->loadHtml($html, 'UTF-8');
$pdf->setPaper('A4', 'portrait');
$pdf->render();

$baixar = ($_GET['download'] ?? '') === '1';
appRegistrarAuditoria(
    'gestao-acolhidos',
    'exportar',
    ($baixar ? 'Prontuário consolidado baixado em PDF: ' : 'Prontuário consolidado visualizado em PDF: ') . (string) $acolhido['nomeCompleto'] . ' (#' . $idAcolhido . ').',
    'tbAcolhido',
    $idAcolhido,
    ['modo' => $baixar ? 'download' : 'visualizacao']
);
header('Cache-Control: private, no-store, max-age=0');
$pdf->stream('prontuario-acolhido-' . $idAcolhido . '.pdf', ['Attachment' => $baixar]);
exit;
