<?php
require_once __DIR__ . '/../../../auth/access.php';

$tipoRaw = is_scalar($_GET['tipo'] ?? null) ? trim((string) $_GET['tipo']) : '';
$tipo = $tipoRaw === 'saida' ? 'saida' : ($tipoRaw === 'visita' ? 'visita' : '');
if ($tipo === '') {
    http_response_code(400);
    exit('Tipo de etiqueta inválido.');
}

// Exige a permissão correspondente à tela de origem
$usuarioAtual = $tipo === 'visita'
    ? appRequirePage('gestao-acolhidos.movimentacoes/controle-visitas')
    : appRequirePage('gestao-acolhidos.movimentacoes/saidas-temporarias');

$pdo = appPdo();
$idInput = $_GET['id'] ?? null;
$id = is_scalar($idInput) ? filter_var($idInput, FILTER_VALIDATE_INT) : false;
if ($id === false || $id < 1) {
    http_response_code(404);
    exit('Registro não encontrado para geração de etiqueta.');
}

$tamanhos = [
    '80x50' => ['w' => 80, 'h' => 50, 'nome' => '80 × 50 mm (Adesivo padrão)'],
    '100x60' => ['w' => 100, 'h' => 60, 'nome' => '100 × 60 mm (Etiqueta grande)'],
    '58x40' => ['w' => 58, 'h' => 40, 'nome' => '58 × 40 mm (Compacta 58mm)'],
    '80x80' => ['w' => 80, 'h' => 80, 'nome' => '80 × 80 mm (Bobina 80mm)'],
];
$tamKey = is_scalar($_GET['tam'] ?? null) ? (string) $_GET['tam'] : '80x50';
if (!isset($tamanhos[$tamKey])) {
    $tamKey = '80x50';
}
$dim = $tamanhos[$tamKey];
$compacto = $dim['w'] <= 60;
$grande = $dim['w'] >= 95 || $dim['h'] >= 70;
$formatoPdf = ($_GET['formato'] ?? '') === 'pdf';
$autoPrint = ($_GET['autoprint'] ?? '') === '1';

$instituicao = $pdo->query(
    'SELECT razaoSocial, nomeFantasia, telefone, email, logradouro, numero, complemento, bairro, cidade, uf
     FROM tbInformacoesInstituicao
     WHERE idInformacoes = 1
     LIMIT 1'
)->fetch(PDO::FETCH_ASSOC) ?: [];

$nomeInst = trim((string) ($instituicao['nomeFantasia'] ?? ''))
    ?: trim((string) ($instituicao['razaoSocial'] ?? ''))
    ?: 'Casa de Acolhimento';

$formatarTel = static function (?string $tel): string {
    $d = preg_replace('/\D+/', '', (string) $tel) ?? '';
    if (strlen($d) === 11) {
        return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 5) . '-' . substr($d, 7);
    }
    if (strlen($d) === 10) {
        return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 4) . '-' . substr($d, 6);
    }
    return trim((string) $tel);
};

$telInst = $formatarTel($instituicao['telefone'] ?? null);
$endPartes = [];
$logr = trim((string) ($instituicao['logradouro'] ?? ''));
$num = trim((string) ($instituicao['numero'] ?? ''));
if ($logr !== '') {
    $endPartes[] = $logr . ($num !== '' ? ', ' . $num : '');
}
if (!empty($instituicao['bairro'])) {
    $endPartes[] = trim((string) $instituicao['bairro']);
}
$cidUf = trim((string) ($instituicao['cidade'] ?? ''));
if (!empty($instituicao['uf'])) {
    $cidUf .= ($cidUf !== '' ? '/' : '') . strtoupper(trim((string) $instituicao['uf']));
}
if ($cidUf !== '') {
    $endPartes[] = $cidUf;
}
$enderecoInst = implode(' - ', $endPartes);

$dados = null;
if ($tipo === 'visita') {
    $stmt = $pdo->prepare(
        'SELECT v.idVisita, v.idAcolhimento, v.nomeVisitante, v.documentoVisitante,
                v.parentescoVinculo, v.dataHoraEntrada, v.situacaoVisita,
                ac.nomeCompleto AS nomeAcolhido
         FROM tbVisitaAcolhido v
         INNER JOIN tbAcolhido ac ON ac.idAcolhido = v.idAcolhido
         WHERE v.idVisita = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => $id]);
    $dados = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$dados) {
        http_response_code(404);
        exit('Visita não encontrada.');
    }
    $codigo = 'V-' . str_pad((string) $dados['idVisita'], 5, '0', STR_PAD_LEFT);
    $tituloDoc = 'Etiqueta Visitante ' . $codigo;
    $dataEntradaFmt = date('d/m/Y', strtotime((string) $dados['dataHoraEntrada']));
    $horaEntradaFmt = date('H:i', strtotime((string) $dados['dataHoraEntrada']));
} else {
    $stmt = $pdo->prepare(
        'SELECT s.idSaidaTemporaria, s.idAcolhimento, s.motivoSaida, s.destino,
                s.acompanhanteResponsavel, s.telefoneContato, s.dataHoraSaida,
                s.previsaoRetorno, s.statusSaida,
                ac.nomeCompleto AS nomeAcolhido
         FROM tbSaidaTemporaria s
         INNER JOIN tbAcolhido ac ON ac.idAcolhido = s.idAcolhido
         WHERE s.idSaidaTemporaria = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => $id]);
    $dados = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$dados) {
        http_response_code(404);
        exit('Saída temporária não encontrada.');
    }
    $codigo = 'S-' . str_pad((string) $dados['idSaidaTemporaria'], 5, '0', STR_PAD_LEFT);
    $tituloDoc = 'Identificacao Saida ' . $codigo;
    $telSaida = $formatarTel($dados['telefoneContato'] ?? null);
    $telPrincipalEmergencia = $telInst !== '' ? $telInst : ($telSaida !== '' ? $telSaida : 'Informar na instituição');
    $dataSaidaFmt = date('d/m/Y H:i', strtotime((string) $dados['dataHoraSaida']));
    $prevRetornoFmt = !empty($dados['previsaoRetorno']) ? date('d/m/Y H:i', strtotime((string) $dados['previsaoRetorno'])) : '';
}

// Tipografia escalada para caber perfeitamente em cada tamanho de etiqueta térmica (sem corte nem estouro)
$padMm = $compacto ? '1.8mm 2.2mm' : ($grande ? '3mm 3.5mm' : '2.2mm 2.8mm');
$fsBanner = $compacto ? '11pt' : ($grande ? '16pt' : '13.5pt');
$fsBannerSub = $compacto ? '5.6pt' : ($grande ? '7.5pt' : '6.4pt');
$fsNome = $compacto ? '9.5pt' : ($grande ? '13.5pt' : '11.5pt');
$fsTel = $compacto ? '9.5pt' : ($grande ? '13pt' : '11pt');
$fsLinha = $compacto ? '6.6pt' : ($grande ? '8.6pt' : '7.6pt');
$fsLbl = $compacto ? '5.4pt' : ($grande ? '6.8pt' : '6pt');
$fsRodape = $compacto ? '5.2pt' : ($grande ? '6.6pt' : '5.8pt');

if ($tipo === 'visita') {
    $conteudoEtiqueta = '
        <div class="banner">
            <span class="banner-title">VISITANTE</span>
            <span class="banner-code">' . appEscape($codigo) . '</span>
        </div>
        <div class="body-box">
            <div class="field">
                <span class="lbl">Nome do visitante</span>
                <div class="nome-destaque">' . appEscape((string) $dados['nomeVisitante']) . '</div>
            </div>
            <div class="divider"></div>
            <table class="meta-tbl">
                <tr>
                    <td colspan="2">
                        <span class="lbl">Acolhido(a) visitado(a)</span>
                        <div class="val bold">' . appEscape((string) $dados['nomeAcolhido']) . '</div>
                    </td>
                </tr>
                <tr>
                    <td style="width:55%">
                        <span class="lbl">Vínculo / Parentesco</span>
                        <div class="val">' . appEscape((string) $dados['parentescoVinculo']) . '</div>
                    </td>
                    <td style="width:45%; text-align:right;">
                        <span class="lbl">Data / Entrada</span>
                        <div class="val bold">' . appEscape($dataEntradaFmt . ' ' . $horaEntradaFmt) . '</div>
                    </td>
                </tr>
            </table>
        </div>
        <div class="footer-bar">
            <span>' . appEscape($nomeInst) . '</span>
            <span>Uso visível obrigatório</span>
        </div>';
} else {
    $linhaContatoExtra = '';
    if (!empty($dados['acompanhanteResponsavel']) || $telSaida !== '') {
        $partesExtra = array_filter([
            trim((string) ($dados['acompanhanteResponsavel'] ?? '')),
            ($telInst !== '' && $telSaida !== '' && $telSaida !== $telInst) ? $telSaida : '',
        ], static fn (string $v): bool => $v !== '');
        if ($partesExtra) {
            $linhaContatoExtra = '<tr><td colspan="2"><span class="lbl">Acompanhante / Contato</span><div class="val">' . appEscape(implode(' · ', $partesExtra)) . '</div></td></tr>';
        }
    }

    $conteudoEtiqueta = '
        <div class="banner banner-emerg">
            <div class="banner-emerg-top">
                <span class="banner-title-sm">IDENTIFICAÇÃO · SAÍDA TEMPORÁRIA</span>
                <span class="banner-code">' . appEscape($codigo) . '</span>
            </div>
            <div class="banner-sub">EM CASO DE PERDA OU DESORIENTAÇÃO, ENTRE EM CONTATO</div>
        </div>
        <div class="body-box">
            <div class="emerg-phone-box">
                <span class="lbl">Ligue para a instituição</span>
                <div class="tel-destaque">' . appEscape($telPrincipalEmergencia) . '</div>
            </div>
            <table class="meta-tbl">
                <tr>
                    <td colspan="2">
                        <span class="lbl">Acolhido(a)</span>
                        <div class="nome-destaque-sm">' . appEscape((string) $dados['nomeAcolhido']) . '</div>
                    </td>
                </tr>
                <tr>
                    <td colspan="2">
                        <span class="lbl">Instituição' . ($enderecoInst !== '' ? ' / Endereço' : '') . '</span>
                        <div class="val">' . appEscape($nomeInst . ($enderecoInst !== '' ? ' · ' . $enderecoInst : '')) . '</div>
                    </td>
                </tr>
                ' . $linhaContatoExtra . '
            </table>
        </div>
        <div class="footer-bar">
            <span>Saída: ' . appEscape($dataSaidaFmt) . '</span>
            <span>' . ($prevRetornoFmt !== '' ? 'Prev.: ' . appEscape($prevRetornoFmt) : 'Portaria') . '</span>
        </div>';
}

$cssBase = '
@page {
    size: ' . $dim['w'] . 'mm ' . $dim['h'] . 'mm;
    margin: 0;
}
* { box-sizing: border-box; }
html, body {
    margin: 0;
    padding: 0;
    background: ' . ($formatoPdf ? '#ffffff' : '#e2e8f0') . ';
    font-family: "DejaVu Sans", Arial, Helvetica, sans-serif;
    color: #000000;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}
.stage {
    ' . ($formatoPdf ? '' : 'min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 14px;') . '
}
.label-sheet {
    width: ' . $dim['w'] . 'mm;
    height: ' . $dim['h'] . 'mm;
    background: #ffffff;
    border: ' . ($formatoPdf ? '0.4mm solid #000000' : '1px dashed #64748b') . ';
    overflow: hidden;
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.banner {
    background: #000000;
    color: #ffffff;
    padding: ' . ($compacto ? '1.3mm 2.2mm' : '1.8mm 2.8mm') . ';
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.banner-emerg {
    display: block;
    padding: ' . ($compacto ? '1.1mm 2.2mm' : '1.4mm 2.8mm') . ';
}
.banner-emerg-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.banner-title {
    font-size: ' . $fsBanner . ';
    font-weight: 800;
    letter-spacing: 1.6px;
    line-height: 1;
}
.banner-title-sm {
    font-size: ' . ($compacto ? '6.6pt' : ($grande ? '9pt' : '7.8pt')) . ';
    font-weight: 800;
    letter-spacing: 0.4px;
    line-height: 1.05;
}
.banner-sub {
    font-size: ' . $fsBannerSub . ';
    font-weight: 700;
    letter-spacing: 0.2px;
    margin-top: 0.6mm;
    line-height: 1.05;
}
.banner-code {
    font-size: ' . $fsRodape . ';
    font-weight: 700;
    border: 0.3mm solid #ffffff;
    padding: 0.3mm 1.1mm;
    line-height: 1;
}
.body-box {
    flex: 1;
    padding: ' . $padMm . ';
    display: flex;
    flex-direction: column;
    justify-content: center;
    overflow: hidden;
}
.lbl {
    display: block;
    font-size: ' . $fsLbl . ';
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    line-height: 1.1;
}
.nome-destaque {
    font-size: ' . $fsNome . ';
    font-weight: 800;
    line-height: 1.12;
    margin-top: 0.5mm;
    word-break: break-word;
}
.nome-destaque-sm {
    font-size: ' . ($compacto ? '8pt' : ($grande ? '10.8pt' : '9.2pt')) . ';
    font-weight: 800;
    line-height: 1.12;
    word-break: break-word;
}
.emerg-phone-box {
    border: 0.45mm solid #000000;
    padding: ' . ($compacto ? '0.7mm 1.4mm' : '1mm 1.8mm') . ';
    text-align: center;
    margin-bottom: ' . ($compacto ? '1mm' : '1.4mm') . ';
}
.tel-destaque {
    font-size: ' . $fsTel . ';
    font-weight: 800;
    letter-spacing: 0.5px;
    line-height: 1.1;
}
.divider {
    border-top: 0.35mm solid #000000;
    margin: ' . ($compacto ? '1mm 0' : '1.4mm 0') . ';
}
.meta-tbl {
    width: 100%;
    border-collapse: collapse;
}
.meta-tbl td {
    padding: ' . ($compacto ? '0.35mm 0' : '0.5mm 0') . ';
    vertical-align: top;
}
.val {
    font-size: ' . $fsLinha . ';
    line-height: 1.16;
    word-break: break-word;
}
.bold { font-weight: 700; }
.footer-bar {
    border-top: 0.35mm solid #000000;
    padding: ' . ($compacto ? '0.7mm 2.2mm' : '1mm 2.8mm') . ';
    font-size: ' . $fsRodape . ';
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: space-between;
    line-height: 1.1;
}
@media print {
    html, body { background: #ffffff !important; }
    .stage { min-height: auto; padding: 0; display: block; }
    .label-sheet { border: none; }
}
';

if ($formatoPdf) {
    // Versão PDF compatível com Dompdf (usa layout em tabela em vez de flexbox para precisão absoluta)
    $pdfCss = '
    @page { margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; font-family: "DejaVu Sans", sans-serif; color: #000000; }
    .wrap { width: ' . $dim['w'] . 'mm; height: ' . $dim['h'] . 'mm; border: 0.3mm solid #000000; position: relative; overflow: hidden; }
    .banner-tbl { width: 100%; border-collapse: collapse; background: #000000; color: #ffffff; }
    .banner-tbl td { padding: ' . ($compacto ? '1.3mm 2mm' : '1.7mm 2.6mm') . '; vertical-align: middle; }
    .banner-title { font-size: ' . $fsBanner . '; font-weight: bold; letter-spacing: 1.4px; }
    .banner-title-sm { font-size: ' . ($compacto ? '6.6pt' : ($grande ? '9pt' : '7.8pt')) . '; font-weight: bold; }
    .banner-sub { font-size: ' . $fsBannerSub . '; font-weight: bold; padding-top: 0.4mm; }
    .banner-code { font-size: ' . $fsRodape . '; font-weight: bold; border: 0.3mm solid #ffffff; padding: 0.3mm 1mm; }
    .body-pdf { padding: ' . $padMm . '; }
    .lbl { display: block; font-size: ' . $fsLbl . '; font-weight: bold; text-transform: uppercase; line-height: 1.1; }
    .nome-destaque { font-size: ' . $fsNome . '; font-weight: bold; line-height: 1.12; margin-top: 0.4mm; }
    .nome-destaque-sm { font-size: ' . ($compacto ? '8pt' : ($grande ? '10.8pt' : '9.2pt')) . '; font-weight: bold; line-height: 1.12; }
    .divider { border-top: 0.35mm solid #000000; margin: ' . ($compacto ? '0.9mm 0' : '1.3mm 0') . '; }
    .emerg-phone-box { border: 0.45mm solid #000000; padding: ' . ($compacto ? '0.6mm 1.2mm' : '0.9mm 1.6mm') . '; text-align: center; margin-bottom: ' . ($compacto ? '0.9mm' : '1.3mm') . '; }
    .tel-destaque { font-size: ' . $fsTel . '; font-weight: bold; line-height: 1.1; }
    .meta-tbl { width: 100%; border-collapse: collapse; }
    .meta-tbl td { padding: ' . ($compacto ? '0.3mm 0' : '0.45mm 0') . '; vertical-align: top; }
    .val { font-size: ' . $fsLinha . '; line-height: 1.15; }
    .bold { font-weight: bold; }
    .footer-tbl { position: absolute; bottom: 0; left: 0; right: 0; width: 100%; border-collapse: collapse; border-top: 0.35mm solid #000000; }
    .footer-tbl td { padding: ' . ($compacto ? '0.7mm 2mm' : '0.9mm 2.6mm') . '; font-size: ' . $fsRodape . '; font-weight: bold; }
    ';

    if ($tipo === 'visita') {
        $pdfBody = '
            <table class="banner-tbl"><tr>
                <td class="banner-title">VISITANTE</td>
                <td style="text-align:right;"><span class="banner-code">' . appEscape($codigo) . '</span></td>
            </tr></table>
            <div class="body-pdf">
                <span class="lbl">Nome do visitante</span>
                <div class="nome-destaque">' . appEscape((string) $dados['nomeVisitante']) . '</div>
                <div class="divider"></div>
                <table class="meta-tbl">
                    <tr><td colspan="2"><span class="lbl">Acolhido(a) visitado(a)</span><div class="val bold">' . appEscape((string) $dados['nomeAcolhido']) . '</div></td></tr>
                    <tr>
                        <td style="width:55%"><span class="lbl">Vínculo / Parentesco</span><div class="val">' . appEscape((string) $dados['parentescoVinculo']) . '</div></td>
                        <td style="width:45%; text-align:right;"><span class="lbl">Data / Entrada</span><div class="val bold">' . appEscape($dataEntradaFmt . ' ' . $horaEntradaFmt) . '</div></td>
                    </tr>
                </table>
            </div>
            <table class="footer-tbl"><tr>
                <td>' . appEscape($nomeInst) . '</td>
                <td style="text-align:right;">Uso visível obrigatório</td>
            </tr></table>';
    } else {
        $linhaContatoPdf = '';
        if (!empty($dados['acompanhanteResponsavel']) || $telSaida !== '') {
            $partesExtra = array_filter([
                trim((string) ($dados['acompanhanteResponsavel'] ?? '')),
                ($telInst !== '' && $telSaida !== '' && $telSaida !== $telInst) ? $telSaida : '',
            ], static fn (string $v): bool => $v !== '');
            if ($partesExtra) {
                $linhaContatoPdf = '<tr><td colspan="2"><span class="lbl">Acompanhante / Contato</span><div class="val">' . appEscape(implode(' · ', $partesExtra)) . '</div></td></tr>';
            }
        }
        $pdfBody = '
            <table class="banner-tbl">
                <tr>
                    <td class="banner-title-sm">IDENTIFICAÇÃO · SAÍDA TEMPORÁRIA</td>
                    <td style="text-align:right;"><span class="banner-code">' . appEscape($codigo) . '</span></td>
                </tr>
                <tr>
                    <td colspan="2" class="banner-sub" style="padding-top:0;">EM CASO DE PERDA OU DESORIENTAÇÃO, ENTRE EM CONTATO</td>
                </tr>
            </table>
            <div class="body-pdf">
                <div class="emerg-phone-box">
                    <span class="lbl">Ligue para a instituição</span>
                    <div class="tel-destaque">' . appEscape($telPrincipalEmergencia) . '</div>
                </div>
                <table class="meta-tbl">
                    <tr><td colspan="2"><span class="lbl">Acolhido(a)</span><div class="nome-destaque-sm">' . appEscape((string) $dados['nomeAcolhido']) . '</div></td></tr>
                    <tr><td colspan="2"><span class="lbl">Instituição' . ($enderecoInst !== '' ? ' / Endereço' : '') . '</span><div class="val">' . appEscape($nomeInst . ($enderecoInst !== '' ? ' · ' . $enderecoInst : '')) . '</div></td></tr>
                    ' . $linhaContatoPdf . '
                </table>
            </div>
            <table class="footer-tbl"><tr>
                <td>Saída: ' . appEscape($dataSaidaFmt) . '</td>
                <td style="text-align:right;">' . ($prevRetornoFmt !== '' ? 'Prev.: ' . appEscape($prevRetornoFmt) : 'Portaria') . '</td>
            </tr></table>';
    }

    $htmlPdf = '<!DOCTYPE html><html lang="pt-br"><head><meta charset="UTF-8"><style>' . $pdfCss . '</style></head><body><div class="wrap">' . $pdfBody . '</div></body></html>';

    require_once __DIR__ . '/../../../vendor/autoload.php';
    $options = new Dompdf\Options();
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isRemoteEnabled', false);

    $wPt = ($dim['w'] / 25.4) * 72;
    $hPt = ($dim['h'] / 25.4) * 72;
    $dompdf = new Dompdf\Dompdf($options);
    $dompdf->loadHtml($htmlPdf, 'UTF-8');
    $dompdf->setPaper([0, 0, $wPt, $hPt]);
    $dompdf->render();

    $baixar = ($_GET['download'] ?? '') === '1';
    $dompdf->stream('etiqueta-' . $tipo . '-' . strtolower($codigo) . '-' . $tamKey . '.pdf', ['Attachment' => $baixar]);
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title><?php echo appEscape($tituloDoc); ?></title>
    <style><?php echo $cssBase; ?></style>
</head>
<body>
    <div class="stage">
        <div class="label-sheet">
            <?php echo $conteudoEtiqueta; ?>
        </div>
    </div>
    <?php if ($autoPrint): ?>
        <script>
            window.addEventListener('load', () => {
                setTimeout(() => { window.print(); }, 180);
            });
        </script>
    <?php endif; ?>
</body>
</html>
