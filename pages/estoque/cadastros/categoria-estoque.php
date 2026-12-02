<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.cadastros/categoria-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/estoque/cadastros/categoria-estoque.php';
$erro = '';
$resultado = is_scalar($_GET['resultado'] ?? null) ? (string) $_GET['resultado'] : '';

$textoPost = static fn (string $k): string => is_scalar($_POST[$k] ?? null) ? trim((string) $_POST[$k]) : '';
$formatarAuditoria = static function ($id, $nome, $data): string {
    if ($id === null || $nome === null || $data === null) {
        return '—';
    }
    $ts = strtotime((string) $data);
    return $ts === false ? '—' : (int) $id . ' - ' . $nome . ' - ' . date('d/m/Y H:i', $ts);
};

$tiposCategoriaValidos = [
    'Insumo Geral',
    'Medicamento',
    'Alimento',
    'Higiene / Limpeza',
    'Vestuário / Enxoval',
    'Material de Enfermagem',
];

$categoriaEdicao = null;
$formEnviado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acao = $textoPost('acao');

    try {
        if ($acao === 'salvar') {
            $formEnviado = true;
            $idCategoria = filter_var($textoPost('idCategoriaEstoque') ?: '0', FILTER_VALIDATE_INT);
            $nome = $textoPost('nomeCategoria');
            $descricao = $textoPost('descricaoCategoria');
            $tipoCategoria = $textoPost('tipoCategoria') ?: 'Insumo Geral';
            $controlaValidade = isset($_POST['controlaValidade']) ? 1 : 0;
            $itemControlado = isset($_POST['itemControlado']) ? 1 : 0;
            $ativo = isset($_POST['ativo']) ? 1 : 0;

            $categoriaEdicao = [
                'idCategoriaEstoque' => $idCategoria ?: 0,
                'nomeCategoria' => $nome,
                'descricaoCategoria' => $descricao,
                'tipoCategoria' => $tipoCategoria,
                'controlaValidade' => $controlaValidade,
                'itemControlado' => $itemControlado,
                'ativo' => $ativo,
            ];

            if ($idCategoria === false || $idCategoria < 0
                || $nome === '' || mb_strlen($nome, 'UTF-8') > 120
                || mb_strlen($descricao, 'UTF-8') > 500
                || !in_array($tipoCategoria, $tiposCategoriaValidos, true)) {
                throw new InvalidArgumentException('Informe o nome da categoria (até 120 caracteres), um perfil válido e uma descrição de até 500 caracteres.');
            }

            $dupStmt = $pdo->prepare(
                'SELECT idCategoriaEstoque FROM tbCategoriaEstoque
                 WHERE LOWER(nomeCategoria) = LOWER(:nome) AND idCategoriaEstoque <> :id
                 LIMIT 1'
            );
            $dupStmt->execute(['nome' => $nome, 'id' => (int) $idCategoria]);
            if ($dupStmt->fetchColumn() !== false) {
                throw new InvalidArgumentException('Já existe uma categoria de estoque cadastrada com este nome.');
            }

            $params = [
                'nomeCategoria' => $nome,
                'descricaoCategoria' => $descricao !== '' ? $descricao : null,
                'tipoCategoria' => $tipoCategoria,
                'controlaValidade' => $controlaValidade,
                'itemControlado' => $itemControlado,
                'ativo' => $ativo,
            ];

            if ($idCategoria > 0) {
                $upd = $pdo->prepare(
                    'UPDATE tbCategoriaEstoque
                     SET nomeCategoria = :nomeCategoria,
                         descricaoCategoria = :descricaoCategoria,
                         tipoCategoria = :tipoCategoria,
                         controlaValidade = :controlaValidade,
                         itemControlado = :itemControlado,
                         ativo = :ativo,
                         idUsuarioAlteracao = :uid
                     WHERE idCategoriaEstoque = :id'
                );
                $upd->execute($params + ['uid' => (int) $usuarioAtual['idUsuario'], 'id' => (int) $idCategoria]);
                appRegistrarAuditoria(
                    'estoque',
                    'editar',
                    'Categoria de estoque atualizada: ' . $nome . ' (' . $tipoCategoria . ').',
                    'tbCategoriaEstoque',
                    (int) $idCategoria,
                    ['tipoCategoria' => $tipoCategoria, 'controlaValidade' => $controlaValidade === 1, 'itemControlado' => $itemControlado === 1, 'ativo' => $ativo === 1],
                    $usuarioAtual
                );
                header('Location: ' . appTabUrl('categoria-estoque.php?resultado=atualizada#pesquisa'));
                exit;
            }

            $ins = $pdo->prepare(
                'INSERT INTO tbCategoriaEstoque
                    (nomeCategoria, descricaoCategoria, tipoCategoria, controlaValidade, itemControlado, ativo, idUsuarioCriacao)
                 VALUES
                    (:nomeCategoria, :descricaoCategoria, :tipoCategoria, :controlaValidade, :itemControlado, :ativo, :uid)'
            );
            $ins->execute($params + ['uid' => (int) $usuarioAtual['idUsuario']]);
            $novoId = (int) $pdo->lastInsertId();
            appRegistrarAuditoria(
                'estoque',
                'criar',
                'Categoria de estoque cadastrada: ' . $nome . ' (' . $tipoCategoria . ').',
                'tbCategoriaEstoque',
                $novoId,
                ['tipoCategoria' => $tipoCategoria, 'controlaValidade' => $controlaValidade === 1, 'itemControlado' => $itemControlado === 1],
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('categoria-estoque.php?resultado=criada#pesquisa'));
            exit;
        }

        if ($acao === 'excluir') {
            $idCategoria = filter_var($textoPost('idCategoriaEstoque'), FILTER_VALIDATE_INT);
            if (!$idCategoria || $idCategoria < 1) {
                throw new InvalidArgumentException('Categoria inválida.');
            }
            $stNome = $pdo->prepare('SELECT nomeCategoria FROM tbCategoriaEstoque WHERE idCategoriaEstoque = :id LIMIT 1');
            $stNome->execute(['id' => $idCategoria]);
            $nomeExcluida = $stNome->fetchColumn();
            if ($nomeExcluida === false) {
                throw new InvalidArgumentException('Categoria não encontrada.');
            }

            $del = $pdo->prepare('DELETE FROM tbCategoriaEstoque WHERE idCategoriaEstoque = :id');
            $del->execute(['id' => $idCategoria]);
            appRegistrarAuditoria(
                'estoque',
                'excluir',
                'Categoria de estoque excluída: ' . (string) $nomeExcluida . '.',
                'tbCategoriaEstoque',
                $idCategoria,
                null,
                $usuarioAtual
            );
            header('Location: ' . appTabUrl('categoria-estoque.php?resultado=excluida#pesquisa'));
            exit;
        }

        throw new InvalidArgumentException('Ação inválida.');
    } catch (InvalidArgumentException $e) {
        $erro = $e->getMessage();
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            $erro = 'Não é possível excluir esta categoria pois já existem itens vinculados a ela. Inative-a para manter o histórico.';
        } else {
            error_log('Falha em categorias de estoque: ' . $e->getMessage());
            $erro = 'Não foi possível salvar a categoria de estoque.';
        }
    }
}

$idEditar = is_scalar($_GET['editar'] ?? null) ? filter_var($_GET['editar'], FILTER_VALIDATE_INT) : false;
if (!$formEnviado && $idEditar && $idEditar > 0) {
    $stEd = $pdo->prepare('SELECT * FROM tbCategoriaEstoque WHERE idCategoriaEstoque = :id LIMIT 1');
    $stEd->execute(['id' => $idEditar]);
    $categoriaEdicao = $stEd->fetch(PDO::FETCH_ASSOC) ?: null;
}

$categorias = $pdo->query(
    'SELECT c.*,
            criador.nomeCompleto AS criadoPor,
            alterador.nomeCompleto AS alteradoPor
     FROM tbCategoriaEstoque c
     INNER JOIN tbUsuario criador ON criador.idUsuario = c.idUsuarioCriacao
     LEFT JOIN tbUsuario alterador ON alterador.idUsuario = c.idUsuarioAlteracao
     ORDER BY c.ativo DESC, c.nomeCategoria ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$kpiTotal = count($categorias);
$kpiAtivas = 0;
$kpiValidade = 0;
$kpiControlados = 0;
foreach ($categorias as $cat) {
    if ((int) $cat['ativo'] === 1) {
        $kpiAtivas++;
    }
    if ((int) $cat['controlaValidade'] === 1) {
        $kpiValidade++;
    }
    if ((int) $cat['itemControlado'] === 1) {
        $kpiControlados++;
    }
}

$abaInicial = ($formEnviado || $categoriaEdicao || ($_GET['aba'] ?? '') === 'manutencao') ? 'manutencao' : 'pesquisa';
$mensagens = [
    'criada' => 'Categoria de estoque cadastrada com sucesso.',
    'atualizada' => 'Categoria de estoque atualizada com sucesso.',
    'excluida' => 'Categoria de estoque excluída com sucesso.',
];
$toastSuccess = $mensagens[$resultado] ?? '';
$toastError = $erro;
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
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Categorias de Estoque</h1>

            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total cadastradas</p>
                    <p class="mt-1 text-2xl font-bold text-slate-800"><?php echo $kpiTotal; ?></p>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Categorias ativas</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-900"><?php echo $kpiAtivas; ?></p>
                </div>
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Controlam validade</p>
                    <p class="mt-1 text-2xl font-bold text-amber-900"><?php echo $kpiValidade; ?></p>
                </div>
                <div class="rounded-xl border border-rose-200 bg-rose-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-rose-700">Itens controlados</p>
                    <p class="mt-1 text-2xl font-bold text-rose-900"><?php echo $kpiControlados; ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">
                            <?php echo !empty($categoriaEdicao['idCategoriaEstoque']) ? 'Alterar categoria de estoque' : 'Cadastrar categoria de estoque'; ?>
                        </h2>
                        <?php if (!empty($categoriaEdicao['idCategoriaEstoque'])): ?>
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '?aba=manutencao#manutencao')); ?>" class="text-sm font-medium text-elo-teal hover:underline">Nova categoria</a>
                        <?php endif; ?>
                    </div>

                    <form method="post" class="grid gap-4 md:grid-cols-2">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="salvar">
                        <input type="hidden" name="idCategoriaEstoque" value="<?php echo (int) ($categoriaEdicao['idCategoriaEstoque'] ?? 0); ?>">

                        <label class="text-sm font-medium text-gray-700">Nome da categoria *
                            <input name="nomeCategoria" required maxlength="120"
                                   placeholder="Ex.: Alimentos, Medicamentos, Higiene Pessoal, Limpeza, Enxoval..."
                                   value="<?php echo appEscape((string) ($categoriaEdicao['nomeCategoria'] ?? '')); ?>"
                                   class="mt-1 w-full rounded border border-gray-300 px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
                        </label>

                        <label class="text-sm font-medium text-gray-700">Perfil / tipo do formulário *
                            <select name="tipoCategoria" id="selectTipoCategoria" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
                                <?php foreach ($tiposCategoriaValidos as $tipoOpt): ?>
                                    <option value="<?php echo appEscape($tipoOpt); ?>" <?php echo ($categoriaEdicao['tipoCategoria'] ?? 'Insumo Geral') === $tipoOpt ? 'selected' : ''; ?>>
                                        <?php echo appEscape($tipoOpt); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="mt-1 block text-xs font-normal text-gray-500">Define os campos dinâmicos exibidos ao cadastrar itens desta categoria (ex.: dosagem e princípio ativo para Medicamento).</span>
                        </label>

                        <label class="text-sm font-medium text-gray-700 md:col-span-2">Descrição (opcional)
                            <textarea name="descricaoCategoria" maxlength="500" rows="3"
                                      placeholder="Descreva que tipos de suprimentos pertencem a esta categoria e eventuais orientações de armazenagem..."
                                      class="mt-1 w-full rounded border border-gray-300 px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal"><?php echo appEscape((string) ($categoriaEdicao['descricaoCategoria'] ?? '')); ?></textarea>
                        </label>

                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 md:col-span-2">
                            <p class="mb-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Regras de controle da categoria</p>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <label class="flex cursor-pointer items-start gap-2.5 text-sm text-gray-700">
                                    <input type="checkbox" name="controlaValidade" value="1"
                                           <?php echo (int) ($categoriaEdicao['controlaValidade'] ?? 0) === 1 ? 'checked' : ''; ?>
                                           class="mt-0.5 rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                                    <span>
                                        <strong class="block font-medium text-gray-800">Controlar validade / lote</strong>
                                        <span class="text-xs text-gray-500">Ideal para alimentos, medicamentos e itens perecíveis.</span>
                                    </span>
                                </label>

                                <label class="flex cursor-pointer items-start gap-2.5 text-sm text-gray-700">
                                    <input type="checkbox" name="itemControlado" value="1"
                                           <?php echo (int) ($categoriaEdicao['itemControlado'] ?? 0) === 1 ? 'checked' : ''; ?>
                                           class="mt-0.5 rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                                    <span>
                                        <strong class="block font-medium text-gray-800">Itens controlados</strong>
                                        <span class="text-xs text-gray-500">Destaque para psicotrópicos ou insumos de acesso restrito.</span>
                                    </span>
                                </label>

                                <label class="flex cursor-pointer items-start gap-2.5 text-sm text-gray-700">
                                    <input type="checkbox" name="ativo" value="1"
                                           <?php echo !isset($categoriaEdicao['ativo']) || (int) $categoriaEdicao['ativo'] === 1 ? 'checked' : ''; ?>
                                           class="mt-0.5 rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                                    <span>
                                        <strong class="block font-medium text-gray-800">Categoria ativa</strong>
                                        <span class="text-xs text-gray-500">Categorias inativas ficam ocultas para novos itens.</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="flex justify-end gap-2 md:col-span-2">
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '#pesquisa')); ?>" class="rounded border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</a>
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                                <i class="ph ph-floppy-disk text-lg" aria-hidden="true"></i> Salvar categoria
                            </button>
                        </div>
                    </form>
                </section>
            </section>

            <!-- ABA PESQUISA -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Categorias cadastradas</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaCategoriasEstoque" type="search" placeholder="Pesquisar categoria, descrição..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <?php if (appCanAccess('estoque.relatorios/categoria-estoque', $usuarioAtual)): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/relatorios/categoria-estoque.php')); ?>" class="inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                    <i class="ph ph-file-pdf text-base text-rose-600" aria-hidden="true"></i> Relatório
                                </a>
                            <?php endif; ?>
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Nova categoria</button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[920px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="p-3">ID</th>
                                    <th class="p-3">Categoria</th>
                                    <th class="p-3">Controles</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3">Auditoria</th>
                                    <th class="p-3">Ações</th>
                                </tr>
                            </thead>
                            <tbody id="listaCategoriasEstoque">
                                <?php foreach ($categorias as $c): ?>
                                    <tr class="border-b hover:bg-gray-50 <?php echo (int) $c['ativo'] === 0 ? 'opacity-65' : ''; ?>">
                                        <td class="whitespace-nowrap p-3 font-mono text-xs text-gray-500">#<?php echo (int) $c['idCategoriaEstoque']; ?></td>
                                        <td class="p-3">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <p class="font-semibold text-gray-800" data-preserve-case><?php echo appEscape((string) $c['nomeCategoria']); ?></p>
                                                <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700"><?php echo appEscape((string) ($c['tipoCategoria'] ?? 'Insumo Geral')); ?></span>
                                            </div>
                                            <?php if (!empty($c['descricaoCategoria'])): ?>
                                                <p class="mt-0.5 max-w-md text-xs text-gray-500" data-preserve-case><?php echo appEscape((string) $c['descricaoCategoria']); ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-3">
                                            <div class="flex flex-wrap gap-1.5">
                                                <?php if ((int) $c['controlaValidade'] === 1): ?>
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                                        <i class="ph ph-calendar-x text-sm" aria-hidden="true"></i> Validade / Lote
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ((int) $c['itemControlado'] === 1): ?>
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-semibold text-rose-800">
                                                        <i class="ph ph-shield-warning text-sm" aria-hidden="true"></i> Controlado
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ((int) $c['controlaValidade'] === 0 && (int) $c['itemControlado'] === 0): ?>
                                                    <span class="text-xs text-gray-400">Padrão</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?php echo (int) $c['ativo'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-700'; ?>">
                                                <?php echo (int) $c['ativo'] === 1 ? 'Ativa' : 'Inativa'; ?>
                                            </span>
                                        </td>
                                        <td class="min-w-[230px] p-3 text-xs text-gray-600">
                                            <p><b>Criado:</b> <?php echo appEscape($formatarAuditoria($c['idUsuarioCriacao'], $c['criadoPor'], $c['criadoEm'])); ?></p>
                                            <p class="mt-0.5"><b>Alterado:</b> <?php echo appEscape($formatarAuditoria($c['idUsuarioAlteracao'], $c['alteradoPor'], $c['atualizadoEm'])); ?></p>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-2">
                                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . (int) $c['idCategoriaEstoque'] . '#manutencao')); ?>"
                                                   class="inline-flex h-8 w-8 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/10"
                                                   aria-label="Editar categoria" title="Editar categoria">
                                                    <i class="ph ph-pencil-simple text-base" aria-hidden="true"></i>
                                                </a>
                                                <form method="post" data-confirm="Deseja realmente excluir esta categoria de estoque?">
                                                    <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                    <input type="hidden" name="acao" value="excluir">
                                                    <input type="hidden" name="idCategoriaEstoque" value="<?php echo (int) $c['idCategoriaEstoque']; ?>">
                                                    <button type="submit"
                                                            class="inline-flex h-8 w-8 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50"
                                                            aria-label="Excluir categoria" title="Excluir categoria">
                                                        <i class="ph ph-trash text-base" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$categorias): ?>
                                    <tr><td colspan="6" class="p-8 text-center text-gray-500">Nenhuma categoria de estoque cadastrada até o momento.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        </main>
    </div>
    <?php include __DIR__ . '/../../../components/toast.php'; ?>
    <script src="<?php echo appEscape($baseUrl . '/assets/js/app.js?v=' . appJavascriptVersion()); ?>"></script>
    <script>
        (() => {
            const selTipo = document.getElementById('selectTipoCategoria');
            const chkValidade = document.querySelector('input[name="controlaValidade"]');
            selTipo?.addEventListener('change', () => {
                if (chkValidade && (selTipo.value === 'Medicamento' || selTipo.value === 'Alimento')) {
                    chkValidade.checked = true;
                }
            });
        })();
    </script>
</body>
</html>
