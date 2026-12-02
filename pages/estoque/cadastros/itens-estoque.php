<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.cadastros/itens-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/estoque/cadastros/itens-estoque.php';
$erro = '';
$resultado = is_scalar($_GET['resultado'] ?? null) ? (string) $_GET['resultado'] : '';

$textoPost = static fn (string $k): string => is_scalar($_POST[$k] ?? null) ? trim((string) $_POST[$k]) : '';
$parseDecimal = static function (string $val): ?float {
    $v = trim($val);
    if ($v === '') {
        return 0.0;
    }
    $norm = str_replace([' ', '.'], ['', ''], $v);
    if (str_contains($v, ',')) {
        $norm = str_replace(',', '.', $norm);
    } else {
        $norm = str_replace(' ', '', $v);
    }
    if (!is_numeric($norm)) {
        return null;
    }
    $num = (float) $norm;
    return $num < 0 ? null : round($num, 3);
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

$unidadesSugeridas = [
    'un' => 'Unidade (un)',
    'comp' => 'Comprimido (comp)',
    'caps' => 'Cápsula (caps)',
    'ampola' => 'Ampola',
    'frasco' => 'Frasco',
    'bisnaga' => 'Bisnaga',
    'sache' => 'Sachê',
    'mL' => 'Mililitro (mL)',
    'L' => 'Litro (L)',
    'g' => 'Grama (g)',
    'kg' => 'Quilograma (kg)',
    'pct' => 'Pacote (pct)',
    'cx' => 'Caixa (cx)',
    'cartela' => 'Cartela',
    'rolo' => 'Rolo',
    'par' => 'Par',
    'kit' => 'Kit',
    'fardo' => 'Fardo',
];
$embalagensSugeridas = [
    'cx' => 'Caixa (cx)',
    'cartela' => 'Cartela',
    'pct' => 'Pacote (pct)',
    'fardo' => 'Fardo',
    'frasco' => 'Frasco',
    'rolo' => 'Rolo',
    'kit' => 'Kit',
    'galao' => 'Galão',
    'saco' => 'Saco',
];
$formasFarmaceuticas = [
    'Comprimido',
    'Cápsula',
    'Gotas / Solução Oral',
    'Xarope / Suspensão',
    'Injetável',
    'Pomada / Creme / Gel',
    'Spray / Aerossol',
    'Colírio',
    'Sachê / Pó',
    'Supositório',
    'Outro',
];
$viasAdministracao = [
    'Oral',
    'Sublingual',
    'Tópica',
    'Injetável (IM / IV / SC)',
    'Oftálmica',
    'Nasal',
    'Inalatória',
    'Otológica',
    'Retal',
    'Outra',
];
$opcoesReceita = [
    'Não exige',
    'Receita Simples',
    'Receita Especial / Controlado',
];
$opcoesConservacao = [
    'Temperatura Ambiente',
    'Local Seco e Arejado',
    'Refrigerado (Geladeira 2°C a 8°C)',
    'Congelado (Freezer)',
    'Proteger da Luz',
];

$itemEdicao = null;
$formEnviado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acao = $textoPost('acao');

    try {
        if ($acao === 'salvar') {
            $formEnviado = true;
            $idItem = filter_var($textoPost('idItemEstoque') ?: '0', FILTER_VALIDATE_INT);
            $idCategoria = filter_var($textoPost('idCategoriaEstoque'), FILTER_VALIDATE_INT);
            $idLocalRaw = $textoPost('idLocalPadrao');
            $idLocal = $idLocalRaw !== '' ? filter_var($idLocalRaw, FILTER_VALIDATE_INT) : null;
            $codigoBarras = $textoPost('codigoBarras');
            $nomeItem = $textoPost('nomeItem');
            $marcaLaboratorio = $textoPost('marcaLaboratorio');
            $descricaoPrincipioAtivo = $textoPost('descricaoPrincipioAtivo');
            $unidadeMedida = $textoPost('unidadeMedida') ?: 'un';
            $unidadeEmbalagem = $textoPost('unidadeEmbalagem');
            $fatorRaw = $textoPost('fatorConversao');
            $fatorConversao = $unidadeEmbalagem === '' ? 1.0 : $parseDecimal($fatorRaw);
            $qtdMinima = $parseDecimal($textoPost('quantidadeMinima'));
            $controlaValidade = isset($_POST['controlaValidade']) ? 1 : 0;
            $itemControlado = isset($_POST['itemControlado']) ? 1 : 0;
            $dosagem = $textoPost('dosagemConcentracao');
            $formaFarm = $textoPost('formaFarmaceutica');
            $viaAdm = $textoPost('viaAdministracao');
            $exigeReceita = $textoPost('exigeReceita') ?: 'Não exige';
            $conservacao = $textoPost('conservacao');
            $tamanho = $textoPost('tamanhoEspecificacao');
            $observacoes = $textoPost('observacoes');
            $ativo = isset($_POST['ativo']) ? 1 : 0;

            $itemEdicao = [
                'idItemEstoque' => $idItem ?: 0,
                'idCategoriaEstoque' => $idCategoria ?: '',
                'idLocalPadrao' => $idLocal ?: '',
                'codigoBarras' => $codigoBarras,
                'nomeItem' => $nomeItem,
                'marcaLaboratorio' => $marcaLaboratorio,
                'descricaoPrincipioAtivo' => $descricaoPrincipioAtivo,
                'unidadeMedida' => $unidadeMedida,
                'unidadeEmbalagem' => $unidadeEmbalagem,
                'fatorConversao' => $fatorConversao ?? 1.0,
                'quantidadeMinima' => $qtdMinima ?? 0,
                'controlaValidade' => $controlaValidade,
                'itemControlado' => $itemControlado,
                'dosagemConcentracao' => $dosagem,
                'formaFarmaceutica' => $formaFarm,
                'viaAdministracao' => $viaAdm,
                'exigeReceita' => $exigeReceita,
                'conservacao' => $conservacao,
                'tamanhoEspecificacao' => $tamanho,
                'observacoes' => $observacoes,
                'ativo' => $ativo,
            ];

            if ($idItem === false || $idItem < 0
                || !$idCategoria || $idCategoria < 1
                || ($idLocalRaw !== '' && (!$idLocal || $idLocal < 1))
                || $nomeItem === '' || mb_strlen($nomeItem, 'UTF-8') > 160
                || mb_strlen($codigoBarras, 'UTF-8') > 60
                || mb_strlen($marcaLaboratorio, 'UTF-8') > 120
                || mb_strlen($descricaoPrincipioAtivo, 'UTF-8') > 500
                || $unidadeMedida === '' || mb_strlen($unidadeMedida, 'UTF-8') > 30
                || mb_strlen($unidadeEmbalagem, 'UTF-8') > 30
                || $qtdMinima === null
                || mb_strlen($dosagem, 'UTF-8') > 80
                || mb_strlen($formaFarm, 'UTF-8') > 60
                || mb_strlen($viaAdm, 'UTF-8') > 60
                || !in_array($exigeReceita, $opcoesReceita, true)
                || mb_strlen($conservacao, 'UTF-8') > 80
                || mb_strlen($tamanho, 'UTF-8') > 80
                || mb_strlen($observacoes, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Confira a categoria, nome do item, unidade de consumo, quantidade mínima e limites dos campos.');
            }

            if ($unidadeEmbalagem !== '') {
                if ($fatorConversao === null || $fatorConversao <= 0) {
                    throw new InvalidArgumentException('Informe quantas unidades de consumo existem em 1 embalagem (valor maior que zero).');
                }
                if ($unidadeEmbalagem === $unidadeMedida && abs($fatorConversao - 1.0) < 0.0005) {
                    $unidadeEmbalagem = '';
                    $fatorConversao = 1.0;
                }
            } else {
                $fatorConversao = 1.0;
            }

            $stCat = $pdo->prepare('SELECT idCategoriaEstoque, tipoCategoria FROM tbCategoriaEstoque WHERE idCategoriaEstoque = :id LIMIT 1');
            $stCat->execute(['id' => $idCategoria]);
            $catRow = $stCat->fetch(PDO::FETCH_ASSOC);
            if (!$catRow) {
                throw new InvalidArgumentException('Selecione uma categoria de estoque válida.');
            }
            $tipoCat = (string) $catRow['tipoCategoria'];

            // Higieniza campos contextuais que não se aplicam ao tipo da categoria selecionada
            if ($tipoCat !== 'Medicamento') {
                $dosagem = '';
                $formaFarm = '';
                $viaAdm = '';
                $exigeReceita = 'Não exige';
            }
            if ($tipoCat !== 'Alimento' && $tipoCat !== 'Medicamento') {
                $conservacao = '';
            }
            if ($tipoCat !== 'Vestuário / Enxoval') {
                $tamanho = '';
            }

            if ($codigoBarras !== '') {
                $stDupCod = $pdo->prepare(
                    'SELECT idItemEstoque FROM tbItemEstoque
                     WHERE codigoBarras = :cod AND idItemEstoque <> :id LIMIT 1'
                );
                $stDupCod->execute(['cod' => $codigoBarras, 'id' => (int) $idItem]);
                if ($stDupCod->fetchColumn() !== false) {
                    throw new InvalidArgumentException('Já existe outro item cadastrado com este código de barras.');
                }
            }

            $params = [
                'idCategoriaEstoque' => (int) $idCategoria,
                'idLocalPadrao' => $idLocal ? (int) $idLocal : null,
                'codigoBarras' => $codigoBarras !== '' ? $codigoBarras : null,
                'nomeItem' => $nomeItem,
                'marcaLaboratorio' => $marcaLaboratorio !== '' ? $marcaLaboratorio : null,
                'descricaoPrincipioAtivo' => $descricaoPrincipioAtivo !== '' ? $descricaoPrincipioAtivo : null,
                'unidadeMedida' => $unidadeMedida,
                'unidadeEmbalagem' => $unidadeEmbalagem !== '' ? $unidadeEmbalagem : null,
                'fatorConversao' => $fatorConversao,
                'quantidadeMinima' => $qtdMinima,
                'controlaValidade' => $controlaValidade,
                'itemControlado' => $itemControlado,
                'dosagemConcentracao' => $dosagem !== '' ? $dosagem : null,
                'formaFarmaceutica' => $formaFarm !== '' ? $formaFarm : null,
                'viaAdministracao' => $viaAdm !== '' ? $viaAdm : null,
                'exigeReceita' => $exigeReceita,
                'conservacao' => $conservacao !== '' ? $conservacao : null,
                'tamanhoEspecificacao' => $tamanho !== '' ? $tamanho : null,
                'observacoes' => $observacoes !== '' ? $observacoes : null,
                'ativo' => $ativo,
            ];

            if ($idItem > 0) {
                $upd = $pdo->prepare(
                    'UPDATE tbItemEstoque
                     SET idCategoriaEstoque = :idCategoriaEstoque,
                         idLocalPadrao = :idLocalPadrao,
                         codigoBarras = :codigoBarras,
                         nomeItem = :nomeItem,
                         marcaLaboratorio = :marcaLaboratorio,
                         descricaoPrincipioAtivo = :descricaoPrincipioAtivo,
                         unidadeMedida = :unidadeMedida,
                         unidadeEmbalagem = :unidadeEmbalagem,
                         fatorConversao = :fatorConversao,
                         quantidadeMinima = :quantidadeMinima,
                         controlaValidade = :controlaValidade,
                         itemControlado = :itemControlado,
                         dosagemConcentracao = :dosagemConcentracao,
                         formaFarmaceutica = :formaFarmaceutica,
                         viaAdministracao = :viaAdministracao,
                         exigeReceita = :exigeReceita,
                         conservacao = :conservacao,
                         tamanhoEspecificacao = :tamanhoEspecificacao,
                         observacoes = :observacoes,
                         ativo = :ativo,
                         idUsuarioAlteracao = :uid
                     WHERE idItemEstoque = :id'
                );
                $upd->execute($params + ['uid' => (int) $usuarioAtual['idUsuario'], 'id' => (int) $idItem]);
                appRegistrarAuditoria('estoque', 'editar', 'Item de estoque atualizado: ' . $nomeItem . ' (' . $tipoCat . ').', 'tbItemEstoque', (int) $idItem, ['tipoCategoria' => $tipoCat, 'unidade' => $unidadeMedida], $usuarioAtual);
                header('Location: ' . appTabUrl('itens-estoque.php?resultado=atualizado#pesquisa'));
                exit;
            }

            $ins = $pdo->prepare(
                'INSERT INTO tbItemEstoque
                    (idCategoriaEstoque, idLocalPadrao, codigoBarras, nomeItem, marcaLaboratorio,
                     descricaoPrincipioAtivo, unidadeMedida, unidadeEmbalagem, fatorConversao,
                     quantidadeMinima, controlaValidade,
                     itemControlado, dosagemConcentracao, formaFarmaceutica, viaAdministracao,
                     exigeReceita, conservacao, tamanhoEspecificacao, observacoes, ativo, idUsuarioCriacao)
                 VALUES
                    (:idCategoriaEstoque, :idLocalPadrao, :codigoBarras, :nomeItem, :marcaLaboratorio,
                     :descricaoPrincipioAtivo, :unidadeMedida, :unidadeEmbalagem, :fatorConversao,
                     :quantidadeMinima, :controlaValidade,
                     :itemControlado, :dosagemConcentracao, :formaFarmaceutica, :viaAdministracao,
                     :exigeReceita, :conservacao, :tamanhoEspecificacao, :observacoes, :ativo, :uid)'
            );
            $ins->execute($params + ['uid' => (int) $usuarioAtual['idUsuario']]);
            $novoId = (int) $pdo->lastInsertId();
            appRegistrarAuditoria('estoque', 'criar', 'Item de estoque cadastrado: ' . $nomeItem . ' (' . $tipoCat . ').', 'tbItemEstoque', $novoId, ['tipoCategoria' => $tipoCat, 'unidade' => $unidadeMedida], $usuarioAtual);
            header('Location: ' . appTabUrl('itens-estoque.php?resultado=criado#pesquisa'));
            exit;
        }

        if ($acao === 'excluir') {
            $idItem = filter_var($textoPost('idItemEstoque'), FILTER_VALIDATE_INT);
            if (!$idItem || $idItem < 1) {
                throw new InvalidArgumentException('Item inválido.');
            }
            $stNome = $pdo->prepare('SELECT nomeItem FROM tbItemEstoque WHERE idItemEstoque = :id LIMIT 1');
            $stNome->execute(['id' => $idItem]);
            $nomeExcluido = $stNome->fetchColumn();
            if ($nomeExcluido === false) {
                throw new InvalidArgumentException('Item não encontrado.');
            }
            $del = $pdo->prepare('DELETE FROM tbItemEstoque WHERE idItemEstoque = :id');
            $del->execute(['id' => $idItem]);
            appRegistrarAuditoria('estoque', 'excluir', 'Item de estoque excluído: ' . (string) $nomeExcluido . '.', 'tbItemEstoque', $idItem, null, $usuarioAtual);
            header('Location: ' . appTabUrl('itens-estoque.php?resultado=excluido#pesquisa'));
            exit;
        }

        throw new InvalidArgumentException('Ação inválida.');
    } catch (InvalidArgumentException $e) {
        $erro = $e->getMessage();
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            $erro = 'Não é possível excluir este item pois já possui movimentações ou lotes registrados. Inative-o para preservar o histórico.';
        } else {
            error_log('Falha em itens de estoque: ' . $e->getMessage());
            $erro = 'Não foi possível salvar o item de estoque.';
        }
    }
}

$idEditar = is_scalar($_GET['editar'] ?? null) ? filter_var($_GET['editar'], FILTER_VALIDATE_INT) : false;
if (!$formEnviado && $idEditar && $idEditar > 0) {
    $stEd = $pdo->prepare('SELECT * FROM tbItemEstoque WHERE idItemEstoque = :id LIMIT 1');
    $stEd->execute(['id' => $idEditar]);
    $itemEdicao = $stEd->fetch(PDO::FETCH_ASSOC) ?: null;
}

$categoriasDisponiveis = $pdo->query(
    'SELECT idCategoriaEstoque, nomeCategoria, tipoCategoria, controlaValidade, itemControlado, ativo
     FROM tbCategoriaEstoque
     ORDER BY ativo DESC, nomeCategoria ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$locaisDisponiveis = $pdo->query(
    'SELECT idLocalEstoque, nomeLocal, tipoLocal, ativo
     FROM tbLocalEstoque
     ORDER BY ativo DESC, nomeLocal ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$itens = $pdo->query(
    'SELECT i.*,
            c.nomeCategoria, c.tipoCategoria,
            l.nomeLocal,
            criador.nomeCompleto AS criadoPor,
            alterador.nomeCompleto AS alteradoPor
     FROM tbItemEstoque i
     INNER JOIN tbCategoriaEstoque c ON c.idCategoriaEstoque = i.idCategoriaEstoque
     LEFT JOIN tbLocalEstoque l ON l.idLocalEstoque = i.idLocalPadrao
     INNER JOIN tbUsuario criador ON criador.idUsuario = i.idUsuarioCriacao
     LEFT JOIN tbUsuario alterador ON alterador.idUsuario = i.idUsuarioAlteracao
     ORDER BY i.ativo DESC, (i.quantidadeAtual <= i.quantidadeMinima) DESC, i.nomeItem ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$kpiTotal = count($itens);
$kpiAbaixoMinimo = 0;
$kpiZerados = 0;
$kpiMedicamentos = 0;
foreach ($itens as $it) {
    if ((int) $it['ativo'] === 1) {
        $atual = (float) $it['quantidadeAtual'];
        $min = (float) $it['quantidadeMinima'];
        if ($atual <= 0.0001) {
            $kpiZerados++;
        }
        if ($min > 0 && $atual <= $min) {
            $kpiAbaixoMinimo++;
        }
    }
    if ($it['tipoCategoria'] === 'Medicamento') {
        $kpiMedicamentos++;
    }
}

$abaInicial = ($formEnviado || $itemEdicao || ($_GET['aba'] ?? '') === 'manutencao') ? 'manutencao' : 'pesquisa';
$mensagens = [
    'criado' => 'Item cadastrado no catálogo de estoque.',
    'atualizado' => 'Item de estoque atualizado com sucesso.',
    'excluido' => 'Item excluído do catálogo.',
];
$toastSuccess = $mensagens[$resultado] ?? '';
$toastError = $erro;
$podeCategorias = appCanAccess('estoque.cadastros/categoria-estoque', $usuarioAtual);
$podeLocais = appCanAccess('estoque.cadastros/locais-estoque', $usuarioAtual);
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
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Itens e Suprimentos</h1>

            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Itens no catálogo</p>
                    <p class="mt-1 text-2xl font-bold text-slate-800"><?php echo $kpiTotal; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiAbaixoMinimo > 0 ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiAbaixoMinimo > 0 ? 'text-amber-700' : 'text-slate-500'; ?>">Abaixo do mínimo</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiAbaixoMinimo > 0 ? 'text-amber-900' : 'text-slate-800'; ?>"><?php echo $kpiAbaixoMinimo; ?></p>
                </div>
                <div class="rounded-xl border <?php echo $kpiZerados > 0 ? 'border-rose-300 bg-rose-50' : 'border-slate-200 bg-white'; ?> p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide <?php echo $kpiZerados > 0 ? 'text-rose-700' : 'text-slate-500'; ?>">Estoque zerado</p>
                    <p class="mt-1 text-2xl font-bold <?php echo $kpiZerados > 0 ? 'text-rose-900' : 'text-slate-800'; ?>"><?php echo $kpiZerados; ?></p>
                </div>
                <div class="rounded-xl border border-teal-200 bg-teal-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Medicamentos</p>
                    <p class="mt-1 text-2xl font-bold text-teal-900"><?php echo $kpiMedicamentos; ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">
                            <?php echo !empty($itemEdicao['idItemEstoque']) ? 'Alterar item de estoque' : 'Cadastrar novo item / suprimento'; ?>
                        </h2>
                        <?php if (!empty($itemEdicao['idItemEstoque'])): ?>
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '?aba=manutencao#manutencao')); ?>" class="text-sm font-medium text-elo-teal hover:underline">Novo item</a>
                        <?php endif; ?>
                    </div>

                    <?php if (!$categoriasDisponiveis): ?>
                        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            Cadastre pelo menos uma categoria de estoque antes de incluir itens.
                            <?php if ($podeCategorias): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/cadastros/categoria-estoque.php?aba=manutencao#manutencao')); ?>" class="ml-1 font-semibold underline">Cadastrar categoria agora</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="space-y-5">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="salvar">
                        <input type="hidden" name="idItemEstoque" value="<?php echo (int) ($itemEdicao['idItemEstoque'] ?? 0); ?>">

                        <!-- 1. Classificação e Identificação -->
                        <?php
                        $opcoesCatCombo = [];
                        foreach ($categoriasDisponiveis as $cat) {
                            $selCat = (int) ($itemEdicao['idCategoriaEstoque'] ?? 0) === (int) $cat['idCategoriaEstoque'];
                            if ((int) $cat['ativo'] === 0 && !$selCat) {
                                continue;
                            }
                            $opcoesCatCombo[] = [
                                'value' => (int) $cat['idCategoriaEstoque'],
                                'label' => $cat['nomeCategoria'] . ' (' . $cat['tipoCategoria'] . ')',
                                'attrs' => [
                                    'data-tipo-categoria' => (string) $cat['tipoCategoria'],
                                    'data-controla-validade' => (string) (int) $cat['controlaValidade'],
                                    'data-item-controlado' => (string) (int) $cat['itemControlado'],
                                ],
                            ];
                        }
                        $opcoesLocCombo = [];
                        foreach ($locaisDisponiveis as $loc) {
                            $selLoc = (int) ($itemEdicao['idLocalPadrao'] ?? 0) === (int) $loc['idLocalEstoque'];
                            if ((int) $loc['ativo'] === 0 && !$selLoc) {
                                continue;
                            }
                            $opcoesLocCombo[] = [
                                'value' => (int) $loc['idLocalEstoque'],
                                'label' => $loc['nomeLocal'] . ' · ' . $loc['tipoLocal'],
                            ];
                        }
                        ?>
                        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            <?php
                            $comboConfig = [
                                'id' => 'pesquisaCategoriaItem',
                                'name' => 'idCategoriaEstoque',
                                'hiddenId' => 'selectCategoriaItem',
                                'wrapperId' => 'comboCategoriaItem',
                                'label' => 'Categoria *',
                                'placeholder' => 'Pesquise ou selecione a categoria...',
                                'required' => true,
                                'disabled' => !$opcoesCatCombo,
                                'value' => (string) ($itemEdicao['idCategoriaEstoque'] ?? ''),
                                'options' => $opcoesCatCombo,
                            ];
                            include __DIR__ . '/../../../components/searchable-combobox.php';

                            $comboConfig = [
                                'id' => 'pesquisaLocalPadraoItem',
                                'name' => 'idLocalPadrao',
                                'label' => 'Local padrão de armazenagem',
                                'placeholder' => 'Pesquise ou selecione um local (opcional)...',
                                'required' => false,
                                'emptyOptionLabel' => 'Não definido',
                                'value' => (string) ($itemEdicao['idLocalPadrao'] ?? ''),
                                'options' => $opcoesLocCombo,
                            ];
                            include __DIR__ . '/../../../components/searchable-combobox.php';
                            ?>

                            <label class="text-sm font-medium text-gray-700">Código de barras (EAN / opcional)
                                <input name="codigoBarras" id="inputCodigoBarrasItem" maxlength="60" autocomplete="off"
                                       placeholder="Bipe com leitor USB ou digite..."
                                       value="<?php echo appEscape((string) ($itemEdicao['codigoBarras'] ?? '')); ?>"
                                       class="mt-1 w-full rounded border border-gray-300 px-3 py-2 font-mono text-sm focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
                            </label>
                        </div>

                        <!-- Banner Dinâmico do Perfil Selecionado -->
                        <div id="bannerPerfilCategoria" class="hidden rounded-lg border px-4 py-2.5 text-xs font-medium"></div>

                        <!-- 2. Dados Principais (rótulos se adaptam dinamicamente ao perfil da categoria!) -->
                        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            <label class="text-sm font-medium text-gray-700 md:col-span-2">
                                <span id="lblNomeItem">Nome do item / suprimento *</span>
                                <input name="nomeItem" id="inputNomeItem" required maxlength="160"
                                       placeholder="Ex.: Arroz Branco Tipo 1, Sabonete Líquido, Papel Higiênico..."
                                       value="<?php echo appEscape((string) ($itemEdicao['nomeItem'] ?? '')); ?>"
                                       class="mt-1 w-full rounded border border-gray-300 px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
                            </label>

                            <label class="text-sm font-medium text-gray-700">
                                <span id="lblMarcaLaboratorio">Marca / Fabricante</span>
                                <input name="marcaLaboratorio" id="inputMarcaLaboratorio" maxlength="120"
                                       placeholder="Ex.: Camil, Dove, Medley..."
                                       value="<?php echo appEscape((string) ($itemEdicao['marcaLaboratorio'] ?? '')); ?>"
                                       class="mt-1 w-full rounded border border-gray-300 px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
                            </label>

                            <label class="text-sm font-medium text-gray-700 md:col-span-2 lg:col-span-3">
                                <span id="lblDescricaoPrincipio">Descrição / Especificação</span>
                                <input name="descricaoPrincipioAtivo" id="inputDescricaoPrincipio" maxlength="500"
                                       placeholder="Detalhes adicionais, especificações ou composição..."
                                       value="<?php echo appEscape((string) ($itemEdicao['descricaoPrincipioAtivo'] ?? '')); ?>"
                                       class="mt-1 w-full rounded border border-gray-300 px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
                            </label>
                        </div>

                        <!-- 3A. Bloco Dinâmico Exclusivo: MEDICAMENTO -->
                        <div id="secaoMedicamento" class="hidden rounded-xl border border-teal-200 bg-teal-50/50 p-4">
                            <div class="mb-3 flex items-center gap-2">
                                <i class="ph ph-pill text-xl text-elo-teal" aria-hidden="true"></i>
                                <h3 class="text-sm font-bold text-teal-900">Dados Farmacêuticos do Medicamento</h3>
                            </div>
                            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                                <label class="text-sm font-medium text-gray-700">Concentração / Dosagem
                                    <input name="dosagemConcentracao" maxlength="80" placeholder="Ex.: 500 mg, 20 mg/mL"
                                           value="<?php echo appEscape((string) ($itemEdicao['dosagemConcentracao'] ?? '')); ?>"
                                           class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                </label>
                                <label class="text-sm font-medium text-gray-700">Forma farmacêutica
                                    <select name="formaFarmaceutica" class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                        <option value="">Selecione...</option>
                                        <?php foreach ($formasFarmaceuticas as $ff): ?>
                                            <option value="<?php echo appEscape($ff); ?>" <?php echo ($itemEdicao['formaFarmaceutica'] ?? '') === $ff ? 'selected' : ''; ?>><?php echo appEscape($ff); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="text-sm font-medium text-gray-700">Via de administração
                                    <select name="viaAdministracao" class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                        <option value="">Selecione...</option>
                                        <?php foreach ($viasAdministracao as $via): ?>
                                            <option value="<?php echo appEscape($via); ?>" <?php echo ($itemEdicao['viaAdministracao'] ?? '') === $via ? 'selected' : ''; ?>><?php echo appEscape($via); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="text-sm font-medium text-gray-700">Exigência de receita
                                    <select name="exigeReceita" id="selectExigeReceita" class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                        <?php foreach ($opcoesReceita as $rec): ?>
                                            <option value="<?php echo appEscape($rec); ?>" <?php echo ($itemEdicao['exigeReceita'] ?? 'Não exige') === $rec ? 'selected' : ''; ?>><?php echo appEscape($rec); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                        </div>

                        <!-- 3B. Bloco Dinâmico: CONSERVAÇÃO (Alimento ou Medicamento) -->
                        <div id="secaoConservacao" class="hidden rounded-xl border border-sky-200 bg-sky-50/50 p-4">
                            <div class="grid gap-4 md:grid-cols-2">
                                <label class="text-sm font-medium text-gray-700">
                                    <span class="inline-flex items-center gap-1.5"><i class="ph ph-thermometer-cold text-base text-sky-700" aria-hidden="true"></i> Condição de conservação / armazenagem</span>
                                    <select name="conservacao" class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                        <option value="">Não especificado</option>
                                        <?php foreach ($opcoesConservacao as $cons): ?>
                                            <option value="<?php echo appEscape($cons); ?>" <?php echo ($itemEdicao['conservacao'] ?? '') === $cons ? 'selected' : ''; ?>><?php echo appEscape($cons); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                        </div>

                        <!-- 3C. Bloco Dinâmico: VESTUÁRIO / ENXOVAL -->
                        <div id="secaoVestuario" class="hidden rounded-xl border border-purple-200 bg-purple-50/50 p-4">
                            <div class="grid gap-4 md:grid-cols-2">
                                <label class="text-sm font-medium text-gray-700">
                                    <span class="inline-flex items-center gap-1.5"><i class="ph ph-t-shirt text-base text-purple-700" aria-hidden="true"></i> Tamanho / Medida</span>
                                    <input name="tamanhoEspecificacao" maxlength="80" placeholder="Ex.: P, M, G, GG, 38/40, Solteiro, Casal..."
                                           value="<?php echo appEscape((string) ($itemEdicao['tamanhoEspecificacao'] ?? '')); ?>"
                                           class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                </label>
                            </div>
                        </div>

                        <!-- 4. Estoque, Unidade, Conversão de Embalagem e Regras -->
                        <?php
                        $unAtual = (string) ($itemEdicao['unidadeMedida'] ?? 'un');
                        $embAtual = (string) ($itemEdicao['unidadeEmbalagem'] ?? '');
                        $fatorAtual = (float) ($itemEdicao['fatorConversao'] ?? 1);
                        $saldoFormAtual = (float) ($itemEdicao['quantidadeAtual'] ?? 0);
                        $resumoEmbForm = $formatarResumoEmbalagem($saldoFormAtual, $unAtual, $embAtual, $fatorAtual);
                        ?>
                        <div class="grid gap-4 md:grid-cols-3">
                            <label class="text-sm font-medium text-gray-700">Unidade de consumo / controle *
                                <select name="unidadeMedida" id="selectUnidadeItem" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                    <?php foreach ($unidadesSugeridas as $codUn => $rotUn): ?>
                                        <option value="<?php echo appEscape($codUn); ?>" <?php echo $unAtual === $codUn ? 'selected' : ''; ?>><?php echo appEscape($rotUn); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="mt-1 block text-[11px] font-normal text-gray-500">Menor unidade baixada nas saídas e na medicação (ex.: comp, un, frasco).</span>
                            </label>

                            <label class="text-sm font-medium text-gray-700">Quantidade mínima (alerta de reposição) *
                                <input name="quantidadeMinima" type="text" inputmode="decimal" required
                                       placeholder="Ex.: 20 ou 2,5"
                                       value="<?php echo appEscape($formatarQtd($itemEdicao['quantidadeMinima'] ?? 0)); ?>"
                                       class="mt-1 w-full rounded border border-gray-300 px-3 py-2">
                                <span class="mt-1 block text-[11px] font-normal text-gray-500">Informada na unidade de consumo selecionada ao lado.</span>
                            </label>

                            <div class="rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-2.5 text-sm">
                                <span class="block text-xs font-medium text-gray-500">Saldo atual em estoque</span>
                                <span class="mt-0.5 block text-lg font-bold text-gray-800">
                                    <?php echo appEscape($formatarQtd($saldoFormAtual) . ' ' . $unAtual); ?>
                                </span>
                                <?php if ($resumoEmbForm !== ''): ?>
                                    <span class="block text-xs font-medium text-elo-teal">Equivalente: <?php echo appEscape($resumoEmbForm); ?></span>
                                <?php endif; ?>
                                <span class="block text-[11px] text-gray-400">Atualizado pelas Entradas, Saídas e Inventários.</span>
                            </div>
                        </div>

                        <!-- Conversão de Embalagem (Entrada fechada × Consumo fracionado) -->
                        <div class="rounded-xl border border-indigo-200/80 bg-indigo-50/40 p-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <i class="ph ph-package text-lg text-indigo-700" aria-hidden="true"></i>
                                    <h3 class="text-sm font-bold text-indigo-950">Conversão de embalagem de entrada (opcional)</h3>
                                </div>
                                <span id="badgePreviaConversao" class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-indigo-800 shadow-sm ring-1 ring-indigo-200">
                                    Entrada e saída na mesma unidade
                                </span>
                            </div>
                            <div class="grid gap-4 md:grid-cols-3">
                                <label class="text-sm font-medium text-gray-700">Embalagem de entrada (compra / doação)
                                    <select name="unidadeEmbalagem" id="selectEmbalagemItem" class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2">
                                        <option value="">Sem fracionamento (mesma unidade)</option>
                                        <?php foreach ($embalagensSugeridas as $codEmb => $rotEmb): ?>
                                            <option value="<?php echo appEscape($codEmb); ?>" <?php echo $embAtual === $codEmb ? 'selected' : ''; ?>><?php echo appEscape($rotEmb); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="text-sm font-medium text-gray-700">Qtd. de consumo em 1 embalagem
                                    <input name="fatorConversao" id="inputFatorConversao" type="text" inputmode="decimal"
                                           placeholder="Ex.: 20 (1 cx = 20 comp)"
                                           value="<?php echo $embAtual !== '' ? appEscape($formatarQtd($fatorAtual)) : ''; ?>"
                                           <?php echo $embAtual === '' ? 'disabled' : ''; ?>
                                           class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-400">
                                </label>
                                <div class="flex items-center rounded-lg border border-indigo-100 bg-white/80 px-3.5 py-2 text-xs text-gray-600">
                                    <p id="textoAjudaConversao">Útil para medicamentos em caixa (ex.: 1 cx = 20 comp), pacotes de fraldas ou fardos. Nas entradas você lança a embalagem fechada e o sistema soma automaticamente na unidade de consumo.</p>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                            <div class="grid gap-3 sm:grid-cols-3">
                                <label class="flex cursor-pointer items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="controlaValidade" id="chkControlaValidadeItem" value="1"
                                           <?php echo (int) ($itemEdicao['controlaValidade'] ?? 0) === 1 ? 'checked' : ''; ?>
                                           class="rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                                    <span>Controlar lote e validade</span>
                                </label>
                                <label class="flex cursor-pointer items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="itemControlado" id="chkItemControladoItem" value="1"
                                           <?php echo (int) ($itemEdicao['itemControlado'] ?? 0) === 1 ? 'checked' : ''; ?>
                                           class="rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                                    <span>Item controlado / acesso restrito</span>
                                </label>
                                <label class="flex cursor-pointer items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="ativo" value="1"
                                           <?php echo !isset($itemEdicao['ativo']) || (int) $itemEdicao['ativo'] === 1 ? 'checked' : ''; ?>
                                           class="rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                                    <span>Item ativo no catálogo</span>
                                </label>
                            </div>
                        </div>

                        <label class="block text-sm font-medium text-gray-700">Observações gerais (opcional)
                            <textarea name="observacoes" maxlength="500" rows="2" placeholder="Observações de uso, equivalências, recomendações..."
                                      class="mt-1 w-full rounded border border-gray-300 px-3 py-2"><?php echo appEscape((string) ($itemEdicao['observacoes'] ?? '')); ?></textarea>
                        </label>

                        <div class="flex justify-end gap-2">
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '#pesquisa')); ?>" class="rounded border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</a>
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green" <?php echo !$categoriasDisponiveis ? 'disabled' : ''; ?>>
                                <i class="ph ph-floppy-disk text-lg" aria-hidden="true"></i> Salvar item
                            </button>
                        </div>
                    </form>
                </section>
            </section>

            <!-- ABA PESQUISA -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Catálogo de itens e suprimentos</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaItensEstoque" type="search" placeholder="Pesquisar item, princípio ativo, EAN, categoria..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <?php if (appCanAccess('estoque.relatorios/itens-estoque', $usuarioAtual)): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/relatorios/itens-estoque.php')); ?>" class="inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                    <i class="ph ph-file-pdf text-base text-rose-600" aria-hidden="true"></i> Posição PDF
                                </a>
                            <?php endif; ?>
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Novo item</button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1060px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="p-3">Item / Especificação</th>
                                    <th class="p-3">Categoria / Local</th>
                                    <th class="p-3">Saldo atual</th>
                                    <th class="p-3">Mínimo</th>
                                    <th class="p-3">Situação</th>
                                    <th class="p-3">Ações</th>
                                </tr>
                            </thead>
                            <tbody id="listaItensEstoque">
                                <?php foreach ($itens as $it): ?>
                                    <?php
                                    $atual = (float) $it['quantidadeAtual'];
                                    $min = (float) $it['quantidadeMinima'];
                                    $zerado = $atual <= 0.0001;
                                    $abaixo = !$zerado && $min > 0 && $atual <= $min;
                                    $badgeNivel = (int) $it['ativo'] === 0
                                        ? ['txt' => 'Inativo', 'cls' => 'bg-gray-200 text-gray-700']
                                        : ($zerado
                                            ? ['txt' => 'Zerado', 'cls' => 'bg-rose-100 text-rose-800']
                                            : ($abaixo
                                                ? ['txt' => 'Abaixo do mínimo', 'cls' => 'bg-amber-100 text-amber-800']
                                                : ['txt' => 'Normal', 'cls' => 'bg-emerald-100 text-emerald-800']));

                                    $embIt = trim((string) ($it['unidadeEmbalagem'] ?? ''));
                                    $fatorIt = (float) ($it['fatorConversao'] ?? 1);
                                    $conversaoTexto = ($embIt !== '' && $fatorIt > 0)
                                        ? ('1 ' . $embIt . ' = ' . $formatarQtd($fatorIt) . ' ' . $it['unidadeMedida'])
                                        : '';
                                    $resumoEmbIt = $formatarResumoEmbalagem($atual, (string) $it['unidadeMedida'], $embIt, $fatorIt);

                                    $detalhesJson = json_encode([
                                        'id' => (int) $it['idItemEstoque'],
                                        'nome' => (string) $it['nomeItem'],
                                        'categoria' => (string) $it['nomeCategoria'],
                                        'tipoCategoria' => (string) $it['tipoCategoria'],
                                        'local' => (string) ($it['nomeLocal'] ?: 'Não definido'),
                                        'codigoBarras' => (string) ($it['codigoBarras'] ?: '—'),
                                        'marcaLaboratorio' => (string) ($it['marcaLaboratorio'] ?: '—'),
                                        'descricaoPrincipioAtivo' => (string) ($it['descricaoPrincipioAtivo'] ?: '—'),
                                        'unidade' => (string) $it['unidadeMedida'],
                                        'conversao' => $conversaoTexto,
                                        'saldo' => $formatarQtd($atual) . ' ' . $it['unidadeMedida'] . ($resumoEmbIt !== '' ? ' (' . $resumoEmbIt . ')' : ''),
                                        'minimo' => $formatarQtd($min) . ' ' . $it['unidadeMedida'],
                                        'controlaValidade' => (int) $it['controlaValidade'] === 1,
                                        'itemControlado' => (int) $it['itemControlado'] === 1,
                                        'dosagem' => (string) ($it['dosagemConcentracao'] ?: ''),
                                        'formaFarm' => (string) ($it['formaFarmaceutica'] ?: ''),
                                        'viaAdm' => (string) ($it['viaAdministracao'] ?: ''),
                                        'exigeReceita' => (string) ($it['exigeReceita'] ?: 'Não exige'),
                                        'conservacao' => (string) ($it['conservacao'] ?: ''),
                                        'tamanho' => (string) ($it['tamanhoEspecificacao'] ?: ''),
                                        'observacoes' => (string) ($it['observacoes'] ?: ''),
                                        'criado' => $formatarAuditoria($it['idUsuarioCriacao'], $it['criadoPor'], $it['criadoEm']),
                                        'alterado' => $formatarAuditoria($it['idUsuarioAlteracao'], $it['alteradoPor'], $it['atualizadoEm']),
                                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                                    ?>
                                    <tr class="border-b hover:bg-gray-50 <?php echo (int) $it['ativo'] === 0 ? 'opacity-60' : ''; ?>">
                                        <td class="p-3">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-semibold text-gray-800" data-preserve-case><?php echo appEscape((string) $it['nomeItem']); ?></span>
                                                <?php if (!empty($it['dosagemConcentracao'])): ?>
                                                    <span class="rounded bg-teal-100 px-1.5 py-0.5 text-[11px] font-semibold text-teal-800"><?php echo appEscape((string) $it['dosagemConcentracao']); ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($it['tamanhoEspecificacao'])): ?>
                                                    <span class="rounded bg-purple-100 px-1.5 py-0.5 text-[11px] font-semibold text-purple-800"><?php echo appEscape((string) $it['tamanhoEspecificacao']); ?></span>
                                                <?php endif; ?>
                                                <?php if ((int) $it['itemControlado'] === 1): ?>
                                                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">Controlado</span>
                                                <?php endif; ?>
                                            </div>
                                            <p class="mt-0.5 text-xs text-gray-500" data-preserve-case>
                                                <?php
                                                $sub = array_filter([
                                                    !empty($it['marcaLaboratorio']) ? (string) $it['marcaLaboratorio'] : '',
                                                    $conversaoTexto !== '' ? $conversaoTexto : '',
                                                    !empty($it['descricaoPrincipioAtivo']) ? mb_strimwidth((string) $it['descricaoPrincipioAtivo'], 0, 70, '...') : '',
                                                    !empty($it['codigoBarras']) ? 'EAN: ' . $it['codigoBarras'] : '',
                                                ], static fn (string $v): bool => $v !== '');
                                                echo appEscape($sub ? implode(' · ', $sub) : ('Item #' . (int) $it['idItemEstoque']));
                                                ?>
                                            </p>
                                        </td>
                                        <td class="p-3">
                                            <p class="font-medium text-gray-800"><?php echo appEscape((string) $it['nomeCategoria']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo appEscape((string) ($it['nomeLocal'] ?: 'Sem local padrão')); ?></p>
                                        </td>
                                        <td class="whitespace-nowrap p-3 tabular-nums">
                                            <span class="block font-bold <?php echo $zerado ? 'text-rose-700' : ($abaixo ? 'text-amber-700' : 'text-gray-800'); ?>">
                                                <?php echo appEscape($formatarQtd($atual) . ' ' . $it['unidadeMedida']); ?>
                                            </span>
                                            <?php if ($resumoEmbIt !== ''): ?>
                                                <span class="block text-[11px] font-medium text-indigo-700"><?php echo appEscape($resumoEmbIt); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap p-3 text-xs tabular-nums text-gray-600">
                                            <?php echo appEscape($formatarQtd($min) . ' ' . $it['unidadeMedida']); ?>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?php echo $badgeNivel['cls']; ?>">
                                                <?php echo appEscape($badgeNivel['txt']); ?>
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-2">
                                                <button type="button" data-ficha-item="<?php echo appEscape($detalhesJson); ?>"
                                                        class="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                                        title="Ver ficha completa do item">
                                                    <i class="ph ph-eye text-base" aria-hidden="true"></i> Ficha
                                                </button>
                                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . (int) $it['idItemEstoque'] . '#manutencao')); ?>"
                                                   class="inline-flex h-8 w-8 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/10"
                                                   aria-label="Editar item" title="Editar item">
                                                    <i class="ph ph-pencil-simple text-base" aria-hidden="true"></i>
                                                </a>
                                                <form method="post" data-confirm="Deseja realmente excluir este item do catálogo?">
                                                    <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                    <input type="hidden" name="acao" value="excluir">
                                                    <input type="hidden" name="idItemEstoque" value="<?php echo (int) $it['idItemEstoque']; ?>">
                                                    <button type="submit"
                                                            class="inline-flex h-8 w-8 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50"
                                                            aria-label="Excluir item" title="Excluir item">
                                                        <i class="ph ph-trash text-base" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$itens): ?>
                                    <tr><td colspan="6" class="p-8 text-center text-gray-500">Nenhum item cadastrado no estoque até o momento.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        </main>
    </div>

    <!-- Modal Ficha Completa do Item -->
    <div id="modalFichaItemEstoque" role="dialog" aria-modal="true" aria-labelledby="tituloFichaItem"
         class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div class="w-full max-w-xl overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between gap-2 border-b px-5 py-3.5">
                <h2 id="tituloFichaItem" class="text-base font-bold text-gray-800">Ficha do Item</h2>
                <button type="button" id="btnFecharFichaItem" class="inline-flex h-8 w-8 items-center justify-center rounded text-gray-500 hover:bg-gray-100" aria-label="Fechar">
                    <i class="ph ph-x text-lg" aria-hidden="true"></i>
                </button>
            </div>
            <div id="conteudoFichaItem" class="space-y-3 p-5 text-sm"></div>
        </div>
    </div>

    <?php include __DIR__ . '/../../../components/toast.php'; ?>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/searchable-combobox.js?v=' . filemtime(__DIR__ . '/../../../assets/js/searchable-combobox.js')); ?>"></script>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
    <script>
        (() => {
            const comboCat = document.getElementById('comboCategoriaItem');
            const selCat = document.getElementById('selectCategoriaItem');
            const banner = document.getElementById('bannerPerfilCategoria');
            const lblNome = document.getElementById('lblNomeItem');
            const inpNome = document.getElementById('inputNomeItem');
            const lblMarca = document.getElementById('lblMarcaLaboratorio');
            const inpMarca = document.getElementById('inputMarcaLaboratorio');
            const lblDesc = document.getElementById('lblDescricaoPrincipio');
            const inpDesc = document.getElementById('inputDescricaoPrincipio');
            const secMed = document.getElementById('secaoMedicamento');
            const secCons = document.getElementById('secaoConservacao');
            const secVest = document.getElementById('secaoVestuario');
            const chkValidade = document.getElementById('chkControlaValidadeItem');
            const chkControlado = document.getElementById('chkItemControladoItem');
            const selReceita = document.getElementById('selectExigeReceita');
            const inpCodBarras = document.getElementById('inputCodigoBarrasItem');
            const ehEdicao = <?php echo !empty($itemEdicao['idItemEstoque']) ? 'true' : 'false'; ?>;

            // Leitor de código de barras USB envia Enter ao final: move para o nome em vez de submeter o form!
            inpCodBarras?.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    inpNome?.focus();
                }
            });

            const aplicarContextoCategoria = (porTrocaManual) => {
                if (!selCat || !comboCat) return;
                const val = selCat.value || '';
                const opt = val !== ''
                    ? comboCat.querySelector(`[data-searchable-option][data-value="${CSS.escape(val)}"]`)
                    : null;
                const tipo = opt?.dataset?.tipoCategoria || '';
                const catValidade = opt?.dataset?.controlaValidade === '1';
                const catControlado = opt?.dataset?.itemControlado === '1';

                secMed?.classList.toggle('hidden', tipo !== 'Medicamento');
                secCons?.classList.toggle('hidden', tipo !== 'Alimento' && tipo !== 'Medicamento');
                secVest?.classList.toggle('hidden', tipo !== 'Vestuário / Enxoval');

                if (tipo === 'Medicamento') {
                    if (lblNome) lblNome.textContent = 'Nome do medicamento (comercial ou genérico) *';
                    if (inpNome) inpNome.placeholder = 'Ex.: Dipirona Sódica, Losartana Potássica, Omeprazol...';
                    if (lblMarca) lblMarca.textContent = 'Laboratório / Fabricante';
                    if (inpMarca) inpMarca.placeholder = 'Ex.: Medley, EMS, Eurofarma, Neo Química...';
                    if (lblDesc) lblDesc.textContent = 'Princípio ativo / Composição';
                    if (inpDesc) inpDesc.placeholder = 'Ex.: Dipirona monoidratada, Clonazepam, Metformina...';
                    if (banner) {
                        banner.className = 'rounded-lg border border-teal-200 bg-teal-50 px-4 py-2.5 text-xs font-medium text-teal-900';
                        banner.textContent = catControlado
                            ? 'Modo Medicamento Controlado ativado: preencha princípio ativo, dosagem, forma farmacêutica, via e tipo de receita.'
                            : 'Modo Medicamento ativado: campos adaptados para laboratório, princípio ativo, dosagem, forma farmacêutica e receita.';
                    }
                } else if (tipo === 'Alimento') {
                    if (lblNome) lblNome.textContent = 'Nome do alimento / mantimento *';
                    if (inpNome) inpNome.placeholder = 'Ex.: Arroz Branco Tipo 1 (5 kg), Leite Integral, Feijão Carioca...';
                    if (lblMarca) lblMarca.textContent = 'Marca / Fabricante';
                    if (inpMarca) inpMarca.placeholder = 'Ex.: Camil, Italac, Tio João...';
                    if (lblDesc) lblDesc.textContent = 'Descrição / Informações nutricionais ou alergênicos';
                    if (inpDesc) inpDesc.placeholder = 'Ex.: Sem lactose, integral, embalagem a vácuo, contém glúten...';
                    if (banner) {
                        banner.className = 'rounded-lg border border-sky-200 bg-sky-50 px-4 py-2.5 text-xs font-medium text-sky-900';
                        banner.textContent = 'Modo Alimento ativado: controle de validade e condição de conservação disponíveis abaixo.';
                    }
                } else if (tipo === 'Vestuário / Enxoval') {
                    if (lblNome) lblNome.textContent = 'Peça de vestuário / enxoval *';
                    if (inpNome) inpNome.placeholder = 'Ex.: Cobertor microfibra, Lençol solteiro, Camiseta algodão...';
                    if (lblMarca) lblMarca.textContent = 'Marca / Fornecedor';
                    if (inpMarca) inpMarca.placeholder = 'Ex.: Teka, Hering, Doação...';
                    if (lblDesc) lblDesc.textContent = 'Descrição / Material e cor';
                    if (inpDesc) inpDesc.placeholder = 'Ex.: 100% algodão, branco, com elástico...';
                    if (banner) {
                        banner.className = 'rounded-lg border border-purple-200 bg-purple-50 px-4 py-2.5 text-xs font-medium text-purple-900';
                        banner.textContent = 'Modo Vestuário / Enxoval ativado: campo de Tamanho / Medida habilitado abaixo.';
                    }
                } else if (tipo === 'Material de Enfermagem') {
                    if (lblNome) lblNome.textContent = 'Nome do material de enfermagem *';
                    if (inpNome) inpNome.placeholder = 'Ex.: Luva de procedimento M, Fralda geriátrica G, Gaze estéril...';
                    if (lblMarca) lblMarca.textContent = 'Marca / Fabricante';
                    if (inpMarca) inpMarca.placeholder = 'Ex.: Cremer, Descarpack, Bigfral...';
                    if (lblDesc) lblDesc.textContent = 'Especificação técnica';
                    if (inpDesc) inpDesc.placeholder = 'Ex.: Estéril, sem pó, tamanho G, caixa com 100 unidades...';
                    if (banner) {
                        banner.className = 'rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-medium text-amber-900';
                        banner.textContent = 'Modo Material de Enfermagem ativado.';
                    }
                } else {
                    if (lblNome) lblNome.textContent = 'Nome do item / suprimento *';
                    if (inpNome) inpNome.placeholder = 'Ex.: Detergente neutro, Sabonete líquido, Papel A4...';
                    if (lblMarca) lblMarca.textContent = 'Marca / Fabricante';
                    if (inpMarca) inpMarca.placeholder = 'Ex.: Ypê, Dove, Chamex...';
                    if (lblDesc) lblDesc.textContent = 'Descrição / Especificação';
                    if (inpDesc) inpDesc.placeholder = 'Detalhes adicionais, especificações ou rendimento...';
                    if (banner) banner.className = 'hidden';
                }

                if (porTrocaManual) {
                    if (chkValidade) chkValidade.checked = catValidade || tipo === 'Medicamento' || tipo === 'Alimento';
                    if (chkControlado) chkControlado.checked = catControlado;
                    if (tipo === 'Medicamento' && selReceita && catControlado) {
                        selReceita.value = 'Receita Especial / Controlado';
                    }
                }
            };

            selCat?.addEventListener('change', () => aplicarContextoCategoria(true));
            aplicarContextoCategoria(!ehEdicao && Boolean(selCat?.value));

            // Prévia dinâmica da Conversão de Embalagem
            const selUnidade = document.getElementById('selectUnidadeItem');
            const selEmb = document.getElementById('selectEmbalagemItem');
            const inpFator = document.getElementById('inputFatorConversao');
            const badgeConv = document.getElementById('badgePreviaConversao');
            const txtAjudaConv = document.getElementById('textoAjudaConversao');

            const atualizarPreviaConversao = () => {
                if (!selUnidade || !selEmb || !inpFator || !badgeConv) return;
                const un = selUnidade.value || 'un';
                const emb = selEmb.value || '';
                const temEmb = emb !== '';
                inpFator.disabled = !temEmb;
                inpFator.required = temEmb;
                if (!temEmb) {
                    inpFator.value = '';
                    badgeConv.textContent = `Entrada e saída em ${un}`;
                    if (txtAjudaConv) {
                        txtAjudaConv.textContent = 'Útil para medicamentos em caixa (ex.: 1 cx = 20 comp), pacotes de fraldas ou fardos. Nas entradas você lança a embalagem fechada e o sistema soma automaticamente na unidade de consumo.';
                    }
                    return;
                }
                const valNorm = (inpFator.value || '').trim().replace(/\./g, '').replace(',', '.');
                const num = Number(valNorm);
                if (num > 0 && Number.isFinite(num)) {
                    const qtdFmt = Number.isInteger(num) ? String(num) : String(num).replace('.', ',');
                    badgeConv.textContent = `1 ${emb} = ${qtdFmt} ${un}`;
                    if (txtAjudaConv) {
                        txtAjudaConv.textContent = `Ao dar entrada de 1 ${emb}, o sistema somará automaticamente ${qtdFmt} ${un} no estoque. Nas saídas e medicações a baixa será em ${un}.`;
                    }
                } else {
                    badgeConv.textContent = `1 ${emb} = ? ${un}`;
                }
            };
            selUnidade?.addEventListener('change', atualizarPreviaConversao);
            selEmb?.addEventListener('change', () => {
                atualizarPreviaConversao();
                if (selEmb.value && inpFator && !inpFator.value) inpFator.focus();
            });
            inpFator?.addEventListener('input', atualizarPreviaConversao);
            atualizarPreviaConversao();

            // Modal Ficha do Item
            const modalFicha = document.getElementById('modalFichaItemEstoque');
            const tituloFicha = document.getElementById('tituloFichaItem');
            const bodyFicha = document.getElementById('conteudoFichaItem');
            const btnFechar = document.getElementById('btnFecharFichaItem');

            const addLinha = (parent, lbl, val) => {
                if (!val) return;
                const row = document.createElement('div');
                row.className = 'flex flex-col border-b border-gray-100 pb-2 sm:flex-row sm:justify-between sm:gap-4';
                const k = document.createElement('span');
                k.className = 'text-xs font-semibold uppercase tracking-wide text-gray-500';
                k.textContent = lbl;
                const v = document.createElement('span');
                v.className = 'text-sm font-medium text-gray-800 sm:text-right';
                v.textContent = val;
                row.append(k, v);
                parent.append(row);
            };

            document.querySelectorAll('[data-ficha-item]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    try {
                        const d = JSON.parse(btn.dataset.fichaItem || '{}');
                        if (tituloFicha) tituloFicha.textContent = `#${d.id} · ${d.nome}`;
                        if (bodyFicha) {
                            bodyFicha.replaceChildren();
                            addLinha(bodyFicha, 'Categoria / Perfil', `${d.categoria} (${d.tipoCategoria})`);
                            addLinha(bodyFicha, 'Local padrão', d.local);
                            addLinha(bodyFicha, 'Código de barras', d.codigoBarras);
                            addLinha(bodyFicha, d.tipoCategoria === 'Medicamento' ? 'Laboratório' : 'Marca / Fabricante', d.marcaLaboratorio);
                            addLinha(bodyFicha, d.tipoCategoria === 'Medicamento' ? 'Princípio ativo' : 'Descrição', d.descricaoPrincipioAtivo);
                            if (d.tipoCategoria === 'Medicamento') {
                                addLinha(bodyFicha, 'Dosagem / Concentração', d.dosagem || '—');
                                addLinha(bodyFicha, 'Forma farmacêutica', d.formaFarm || '—');
                                addLinha(bodyFicha, 'Via de administração', d.viaAdm || '—');
                                addLinha(bodyFicha, 'Receita', d.exigeReceita);
                            }
                            if (d.conservacao) addLinha(bodyFicha, 'Conservação', d.conservacao);
                            if (d.tamanho) addLinha(bodyFicha, 'Tamanho / Medida', d.tamanho);
                            if (d.conversao) addLinha(bodyFicha, 'Conversão de embalagem', d.conversao);
                            addLinha(bodyFicha, 'Saldo atual / Mínimo', `${d.saldo} (mín.: ${d.minimo})`);
                            addLinha(bodyFicha, 'Controles', [d.controlaValidade ? 'Validade / Lote' : '', d.itemControlado ? 'Item Controlado' : ''].filter(Boolean).join(' · ') || 'Padrão');
                            if (d.observacoes) addLinha(bodyFicha, 'Observações', d.observacoes);
                            addLinha(bodyFicha, 'Criado por', d.criado);
                            addLinha(bodyFicha, 'Alterado por', d.alterado);
                        }
                        modalFicha?.classList.remove('hidden');
                        modalFicha?.classList.add('flex');
                    } catch {}
                });
            });

            const fecharFicha = () => {
                modalFicha?.classList.add('hidden');
                modalFicha?.classList.remove('flex');
            };
            btnFechar?.addEventListener('click', fecharFicha);
            modalFicha?.addEventListener('click', (e) => { if (e.target === modalFicha) fecharFicha(); });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && modalFicha && !modalFicha.classList.contains('hidden')) fecharFicha();
            });
        })();
    </script>
</body>
</html>
