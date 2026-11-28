<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('gestao-acolhidos.movimentacoes/acolhimento');
$pdo = appPdo();

$idInput = $_GET['id'] ?? null;
$idAcolhimento = is_scalar($idInput) ? filter_var($idInput, FILTER_VALIDATE_INT) : false;
$tipo = ($_GET['tipo'] ?? 'entrada') === 'desligamento' ? 'desligamento' : 'entrada';
if ($idAcolhimento === false || $idAcolhimento < 1) {
    http_response_code(404);
    exit('Acolhimento não encontrado.');
}

$stmt = $pdo->prepare(
    'SELECT a.*,
            ac.nomeCompleto AS acolhidoNome, ac.cpf AS acolhidoCpf, ac.rg AS acolhidoRg,
            ac.dataNascimento AS acolhidoNascimento, ac.nomeMae, ac.maeDesconhecida,
            ac.nomePai, ac.paiDesconhecido,
            u.nomeCompleto AS registradoPor
     FROM tbAcolhimento a
     INNER JOIN tbAcolhido ac ON ac.idAcolhido = a.idAcolhido
     INNER JOIN tbUsuario u ON u.idUsuario = a.idUsuarioCriacao
     WHERE a.idAcolhimento = :id
     LIMIT 1'
);
$stmt->execute(['id' => $idAcolhimento]);
$reg = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$reg) {
    http_response_code(404);
    exit('Acolhimento não encontrado.');
}
if ($tipo === 'desligamento' && empty($reg['dataSaida'])) {
    http_response_code(409);
    exit('Este acolhimento ainda não possui data de saída registrada para emissão do Termo de Desligamento.');
}

$instituicao = $pdo->query('SELECT * FROM tbInformacoesInstituicao WHERE idInformacoes = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];

$meses = [
    1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
    5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
    9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
];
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
$dataExtenso = static function (string $iso) use ($meses): string {
    $d = new DateTimeImmutable($iso);
    return $d->format('d') . ' de ' . $meses[(int) $d->format('n')] . ' de ' . $d->format('Y');
};

$inventario = [];
try {
    $parsedInv = json_decode((string) $reg['inventarioPertences'], true, 512, JSON_THROW_ON_ERROR);
    if (is_array($parsedInv)) {
        $inventario = $parsedInv;
    }
} catch (Throwable) {
    $inventario = [];
}
$temInventarioSaidaRegistrado = $reg['inventarioSaida'] !== null && trim((string) $reg['inventarioSaida']) !== '';
$inventarioSaida = [];
if ($temInventarioSaidaRegistrado) {
    try {
        $parsedInvSaida = json_decode((string) $reg['inventarioSaida'], true, 512, JSON_THROW_ON_ERROR);
        if (is_array($parsedInvSaida)) {
            $inventarioSaida = $parsedInvSaida;
        }
    } catch (Throwable) {
        $inventarioSaida = [];
    }
}

$nomeInst = trim((string) ($instituicao['razaoSocial'] ?? ''))
    ?: trim((string) ($instituicao['nomeFantasia'] ?? ''))
    ?: 'Casa de Acolhimento';
$cnpjInst = $formatarCnpj($instituicao['cnpj'] ?? '');
$cidadeUf = trim((string) ($instituicao['cidade'] ?? '') . (!empty($instituicao['uf']) ? ' - ' . $instituicao['uf'] : ''), ' -');
$enderecoInst = implode(' · ', array_filter([
    trim((string) ($instituicao['logradouro'] ?? '') . (!empty($instituicao['numero']) ? ', ' . $instituicao['numero'] : '')),
    (string) ($instituicao['bairro'] ?? ''),
    $cidadeUf,
], static fn (string $v): bool => trim($v) !== ''));

$dataRefIso = $tipo === 'desligamento' ? (string) $reg['dataSaida'] : (string) $reg['dataEntrada'];
$codigoTermo = ($tipo === 'desligamento' ? 'TDES-' : 'TENT-') . date('Y', strtotime($dataRefIso)) . '-' . str_pad((string) $idAcolhimento, 6, '0', STR_PAD_LEFT);
$tituloTermo = $tipo === 'desligamento'
    ? 'Termo de Desligamento e Devolução de Pertences'
    : 'Termo de Acolhimento e Inventário de Pertences';

$entradaDt = new DateTimeImmutable((string) $reg['dataEntrada']);
$saidaDt = !empty($reg['dataSaida']) ? new DateTimeImmutable((string) $reg['dataSaida']) : null;
$diasPermanencia = $saidaDt ? max(0, (int) $entradaDt->diff($saidaDt)->days) : null;

$maeTexto = (int) $reg['maeDesconhecida'] === 1 ? 'Não consta' : (string) ($reg['nomeMae'] ?: 'Não informado');
$paiTexto = (int) $reg['paiDesconhecido'] === 1 ? 'Não consta' : (string) ($reg['nomePai'] ?: 'Não informado');

$textoDeclaracao = $tipo === 'desligamento'
    ? 'Declaramos, para os devidos fins, que nesta data foi formalizado o <strong>desligamento institucional</strong> de <strong>' . appEscape((string) $reg['acolhidoNome']) . '</strong>, admitido(a) em <strong>' . appEscape($dataExtenso((string) $reg['dataEntrada'])) . '</strong> (permanência de ' . $diasPermanencia . ' dia(s)), com encerramento da acomodação vigente e conferência para devolução dos pertences abaixo relacionados.'
    : 'Declaramos, para os devidos fins, que nesta data foi formalizado o <strong>acolhimento institucional</strong> de <strong>' . appEscape((string) $reg['acolhidoNome']) . '</strong> nas dependências de <strong>' . appEscape($nomeInst) . '</strong>, sendo realizada a conferência e o registro do inventário de pertences recebidos no ato da admissão, conforme detalhado abaixo.';

$html = '<!DOCTYPE html><html lang="pt-br"><head><meta charset="UTF-8"><style>
@page { margin: 13mm 14mm 15mm 14mm; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 9.2pt; color: #1e293b; line-height: 1.42; }
.header { text-align: center; border-bottom: 2px solid #007c89; padding-bottom: 7px; margin-bottom: 12px; }
.inst { font-size: 11.5pt; font-weight: bold; color: #0f172a; }
.muted { font-size: 8pt; color: #64748b; }
h1 { font-size: 13pt; color: #007c89; text-align: center; margin: 8px 0 2px; text-transform: uppercase; letter-spacing: 0.4px; }
.code { text-align: center; font-size: 8.5pt; color: #475569; margin: 0 0 12px; }
.copy { text-align: justify; margin: 0 0 12px; }
.sec-title { background: #f1f5f9; border-left: 3px solid #007c89; padding: 4px 8px; font-size: 8.5pt; font-weight: bold; text-transform: uppercase; color: #0f172a; margin: 10px 0 6px; }
.grid { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
.grid td { border: 1px solid #cbd5e1; padding: 4px 7px; vertical-align: top; }
.lbl { display: block; font-size: 7pt; font-weight: bold; text-transform: uppercase; color: #64748b; }
.inv-tbl { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-bottom: 10px; }
.inv-tbl th { background: #007c89; color: #ffffff; padding: 5px 7px; text-align: left; font-size: 7.8pt; text-transform: uppercase; border: 1px solid #007c89; }
.inv-tbl td { border: 1px solid #cbd5e1; padding: 5px 7px; vertical-align: top; }
.check-box { display: inline-block; width: 10px; height: 10px; border: 1px solid #475569; }
.local-date { text-align: right; margin: 14px 0 18px; }
.sig-tbl { width: 100%; border-collapse: collapse; margin-top: 10px; page-break-inside: avoid; }
.sig-tbl td { width: 50%; padding: 14px 14px 4px; text-align: center; vertical-align: bottom; }
.sig-line { border-top: 1px solid #334155; padding-top: 4px; font-size: 8.2pt; }
.footer { position: fixed; bottom: -9mm; left: 0; right: 0; border-top: 1px solid #cbd5e1; padding-top: 3px; text-align: center; font-size: 7.2pt; color: #64748b; }
</style></head><body>

<div class="header">
    <div class="inst">' . appEscape($nomeInst) . '</div>
    <div class="muted">' . ($cnpjInst !== '' ? 'CNPJ: ' . appEscape($cnpjInst) : '') . ($enderecoInst !== '' ? ($cnpjInst !== '' ? ' · ' : '') . appEscape($enderecoInst) : '') . '</div>
</div>

<h1>' . appEscape($tituloTermo) . '</h1>
<p class="code">' . appEscape($codigoTermo) . ' · Acolhimento #' . (int) $idAcolhimento . '</p>

<p class="copy">' . $textoDeclaracao . '</p>

<div class="sec-title">1. Identificação do Acolhido e Dados do Acolhimento</div>
<table class="grid">
    <tr>
        <td colspan="2"><span class="lbl">Nome Completo</span><strong>' . appEscape((string) $reg['acolhidoNome']) . '</strong></td>
        <td><span class="lbl">CPF</span>' . appEscape($formatarCpf($reg['acolhidoCpf'] ?? null)) . '</td>
        <td><span class="lbl">RG</span>' . appEscape((string) ($reg['acolhidoRg'] ?: 'Não informado')) . '</td>
    </tr>
    <tr>
        <td><span class="lbl">Nascimento</span>' . appEscape(date('d/m/Y', strtotime((string) $reg['acolhidoNascimento']))) . '</td>
        <td><span class="lbl">Mãe</span>' . appEscape($maeTexto) . '</td>
        <td colspan="2"><span class="lbl">Pai</span>' . appEscape($paiTexto) . '</td>
    </tr>
    <tr>
        <td><span class="lbl">Data de Entrada</span>' . appEscape($entradaDt->format('d/m/Y')) . '</td>
        <td><span class="lbl">Data de Saída</span>' . ($saidaDt ? appEscape($saidaDt->format('d/m/Y')) : 'Em andamento') . '</td>
        <td colspan="2"><span class="lbl">Processo Judicial</span>' . appEscape((string) ($reg['processoJudicial'] ?: 'Não informado')) . '</td>
    </tr>
    <tr>
        <td colspan="2"><span class="lbl">Responsável Judicial / Legal</span>' . appEscape((string) ($reg['responsavelJudicial'] ?: 'Não informado')) . (!empty($reg['parentescoResponsavel']) ? ' (' . appEscape((string) $reg['parentescoResponsavel']) . ')' : '') . '</td>
        <td><span class="lbl">Documento do Responsável</span>' . appEscape((string) ($reg['documentoResponsavel'] ?: '—')) . '</td>
        <td><span class="lbl">Telefone</span>' . appEscape((string) ($reg['telefoneResponsavel'] ?: '—')) . '</td>
    </tr>
    <tr>
        <td colspan="4"><span class="lbl">Motivo da Entrada</span>' . nl2br(appEscape((string) $reg['motivoEntrada'])) . '</td>
    </tr>'
    . ($tipo === 'desligamento'
        ? '<tr><td colspan="4"><span class="lbl">Motivo do Desligamento / Saída</span>' . nl2br(appEscape((string) ($reg['motivoSaida'] ?: 'Não informado'))) . '</td></tr>'
        : '')
    . (!empty($reg['observacoesGerais'])
        ? '<tr><td colspan="4"><span class="lbl">Observações Gerais</span>' . nl2br(appEscape((string) $reg['observacoesGerais'])) . '</td></tr>'
        : '') .
'</table>';

$renderTabelaInventario = static function (array $lista, string $mensagemVazia): string {
    if (!$lista) {
        return '<p class="muted" style="margin:6px 0 12px;">' . appEscape($mensagemVazia) . '</p>';
    }
    $out = '<table class="inv-tbl">
        <thead><tr><th style="width:6%;text-align:center;">Conf.</th><th style="width:42%;">Descrição do Item</th><th style="width:10%;text-align:center;">Qtd.</th><th>Estado / Observação</th></tr></thead><tbody>';
    foreach ($lista as $item) {
        if (!is_array($item)) {
            continue;
        }
        $out .= '<tr>
            <td style="text-align:center;"><span class="check-box"></span></td>
            <td>' . appEscape((string) ($item['item'] ?? '')) . '</td>
            <td style="text-align:center;">' . (int) ($item['quantidade'] ?? 1) . '</td>
            <td>' . appEscape((string) ($item['observacao'] ?? '—')) . '</td>
        </tr>';
    }
    return $out . '</tbody></table>';
};

if ($tipo === 'desligamento') {
    $listaSaidaPrincipal = $temInventarioSaidaRegistrado ? $inventarioSaida : $inventario;
    $html .= '<div class="sec-title">2. Pertences Levados no Desligamento (' . count($listaSaidaPrincipal) . ' item(ns))</div>';
    $html .= $renderTabelaInventario($listaSaidaPrincipal, 'Nenhum item pessoal foi registrado na saída.');
    if ($temInventarioSaidaRegistrado && $inventario) {
        $html .= '<div class="sec-title">3. Referência — Pertences Registrados na Entrada (' . count($inventario) . ' item(ns))</div>';
        $html .= $renderTabelaInventario($inventario, 'Nenhum item registrado na entrada.');
    }
} else {
    $html .= '<div class="sec-title">2. Inventário de Pertences na Entrada (' . count($inventario) . ' item(ns))</div>';
    $html .= $renderTabelaInventario($inventario, 'Nenhum pertence foi declarado no ato do registro.');
}

$html .= '<p class="local-date">' . ($cidadeUf !== '' ? appEscape($cidadeUf) . ', ' : '') . appEscape($dataExtenso($dataRefIso)) . '.</p>

<table class="sig-tbl">
    <tr>
        <td><div class="sig-line"><strong>' . appEscape($nomeInst) . '</strong><br><span class="muted">Responsável pelo ' . ($tipo === 'desligamento' ? 'Desligamento' : 'Acolhimento') . '</span></div></td>
        <td><div class="sig-line"><strong>' . appEscape((string) ($reg['responsavelJudicial'] ?: $reg['acolhidoNome'])) . '</strong><br><span class="muted">' . (!empty($reg['responsavelJudicial']) ? 'Responsável Legal / Judicial' : 'Acolhido(a)') . '</span></div></td>
    </tr>
    <tr>
        <td colspan="2" style="padding-top:18px;"><div class="sig-line" style="width:52%;margin:0 auto;"><strong>Testemunha / Técnico de Referência</strong><br><span class="muted">Nome legível e CPF/RG</span></div></td>
    </tr>
</table>

<div class="footer">Emitido por ' . appEscape((string) $usuarioAtual['nomeCompleto']) . ' em ' . date('d/m/Y \à\s H:i') . ' · Sistema Elo</div>
</body></html>';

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
    ($baixar ? 'Termo baixado em PDF (' : 'Termo visualizado em PDF (') . $tipo . '): ' . $codigoTermo . ' — ' . (string) $reg['acolhidoNome'] . '.',
    'tbAcolhimento',
    $idAcolhimento,
    ['codigo' => $codigoTermo, 'tipo' => $tipo, 'modo' => $baixar ? 'download' : 'visualizacao']
);
header('Cache-Control: private, no-store, max-age=0');
$pdf->stream('termo-' . $tipo . '-acolhimento-' . $idAcolhimento . '.pdf', ['Attachment' => $baixar]);
exit;
