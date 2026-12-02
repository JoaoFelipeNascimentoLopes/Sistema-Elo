<?php
require_once __DIR__ . '/../../../auth/access.php';
$usuarioAtual = appRequirePage('estoque.cadastros/locais-estoque');
$pdo = appPdo();
$baseUrl = appBaseUrl();
$urlAtual = $baseUrl . '/pages/estoque/cadastros/locais-estoque.php';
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

$tiposLocalValidos = [
    'Despensa / Cozinha',
    'Farmácia / Enfermaria',
    'Almoxarifado Geral',
    'Higiene / Limpeza',
    'Rouparia / Enxoval',
    'Geladeira / Câmara Fria',
    'Outro',
];

$localEdicao = null;
$formEnviado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    appValidateCsrf();
    $acao = $textoPost('acao');

    try {
        if ($acao === 'salvar') {
            $formEnviado = true;
            $idLocal = filter_var($textoPost('idLocalEstoque') ?: '0', FILTER_VALIDATE_INT);
            $nome = $textoPost('nomeLocal');
            $tipo = $textoPost('tipoLocal') ?: 'Almoxarifado Geral';
            $descricao = $textoPost('descricaoLocal');
            $ativo = isset($_POST['ativo']) ? 1 : 0;

            $localEdicao = [
                'idLocalEstoque' => $idLocal ?: 0,
                'nomeLocal' => $nome,
                'tipoLocal' => $tipo,
                'descricaoLocal' => $descricao,
                'ativo' => $ativo,
            ];

            if ($idLocal === false || $idLocal < 0
                || $nome === '' || mb_strlen($nome, 'UTF-8') > 120
                || !in_array($tipo, $tiposLocalValidos, true)
                || mb_strlen($descricao, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Informe o nome do local (até 120 caracteres), tipo válido e descrição de até 500 caracteres.');
            }

            $dupStmt = $pdo->prepare(
                'SELECT idLocalEstoque FROM tbLocalEstoque
                 WHERE LOWER(nomeLocal) = LOWER(:nome) AND idLocalEstoque <> :id
                 LIMIT 1'
            );
            $dupStmt->execute(['nome' => $nome, 'id' => (int) $idLocal]);
            if ($dupStmt->fetchColumn() !== false) {
                throw new InvalidArgumentException('Já existe um local de armazenagem cadastrado com este nome.');
            }

            $params = [
                'nomeLocal' => $nome,
                'tipoLocal' => $tipo,
                'descricaoLocal' => $descricao !== '' ? $descricao : null,
                'ativo' => $ativo,
            ];

            if ($idLocal > 0) {
                $upd = $pdo->prepare(
                    'UPDATE tbLocalEstoque
                     SET nomeLocal = :nomeLocal,
                         tipoLocal = :tipoLocal,
                         descricaoLocal = :descricaoLocal,
                         ativo = :ativo,
                         idUsuarioAlteracao = :uid
                     WHERE idLocalEstoque = :id'
                );
                $upd->execute($params + ['uid' => (int) $usuarioAtual['idUsuario'], 'id' => (int) $idLocal]);
                appRegistrarAuditoria('estoque', 'editar', 'Local de armazenagem atualizado: ' . $nome . ' (' . $tipo . ').', 'tbLocalEstoque', (int) $idLocal, ['tipoLocal' => $tipo, 'ativo' => $ativo === 1], $usuarioAtual);
                header('Location: ' . appTabUrl('locais-estoque.php?resultado=atualizado#pesquisa'));
                exit;
            }

            $ins = $pdo->prepare(
                'INSERT INTO tbLocalEstoque (nomeLocal, tipoLocal, descricaoLocal, ativo, idUsuarioCriacao)
                 VALUES (:nomeLocal, :tipoLocal, :descricaoLocal, :ativo, :uid)'
            );
            $ins->execute($params + ['uid' => (int) $usuarioAtual['idUsuario']]);
            $novoId = (int) $pdo->lastInsertId();
            appRegistrarAuditoria('estoque', 'criar', 'Local de armazenagem cadastrado: ' . $nome . ' (' . $tipo . ').', 'tbLocalEstoque', $novoId, ['tipoLocal' => $tipo], $usuarioAtual);
            header('Location: ' . appTabUrl('locais-estoque.php?resultado=criado#pesquisa'));
            exit;
        }

        if ($acao === 'excluir') {
            $idLocal = filter_var($textoPost('idLocalEstoque'), FILTER_VALIDATE_INT);
            if (!$idLocal || $idLocal < 1) {
                throw new InvalidArgumentException('Local inválido.');
            }
            $stNome = $pdo->prepare('SELECT nomeLocal FROM tbLocalEstoque WHERE idLocalEstoque = :id LIMIT 1');
            $stNome->execute(['id' => $idLocal]);
            $nomeExcluido = $stNome->fetchColumn();
            if ($nomeExcluido === false) {
                throw new InvalidArgumentException('Local não encontrado.');
            }

            $del = $pdo->prepare('DELETE FROM tbLocalEstoque WHERE idLocalEstoque = :id');
            $del->execute(['id' => $idLocal]);
            appRegistrarAuditoria('estoque', 'excluir', 'Local de armazenagem excluído: ' . (string) $nomeExcluido . '.', 'tbLocalEstoque', $idLocal, null, $usuarioAtual);
            header('Location: ' . appTabUrl('locais-estoque.php?resultado=excluido#pesquisa'));
            exit;
        }

        throw new InvalidArgumentException('Ação inválida.');
    } catch (InvalidArgumentException $e) {
        $erro = $e->getMessage();
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            $erro = 'Não é possível excluir este local pois existem registros vinculados a ele. Inative-o para manter o histórico.';
        } else {
            error_log('Falha em locais de estoque: ' . $e->getMessage());
            $erro = 'Não foi possível salvar o local de armazenagem.';
        }
    }
}

$idEditar = is_scalar($_GET['editar'] ?? null) ? filter_var($_GET['editar'], FILTER_VALIDATE_INT) : false;
if (!$formEnviado && $idEditar && $idEditar > 0) {
    $stEd = $pdo->prepare('SELECT * FROM tbLocalEstoque WHERE idLocalEstoque = :id LIMIT 1');
    $stEd->execute(['id' => $idEditar]);
    $localEdicao = $stEd->fetch(PDO::FETCH_ASSOC) ?: null;
}

$locais = $pdo->query(
    'SELECT l.*,
            (SELECT COUNT(*) FROM tbItemEstoque i WHERE i.idLocalPadrao = l.idLocalEstoque AND i.ativo = 1) AS totalItens,
            criador.nomeCompleto AS criadoPor,
            alterador.nomeCompleto AS alteradoPor
     FROM tbLocalEstoque l
     INNER JOIN tbUsuario criador ON criador.idUsuario = l.idUsuarioCriacao
     LEFT JOIN tbUsuario alterador ON alterador.idUsuario = l.idUsuarioAlteracao
     ORDER BY l.ativo DESC, l.nomeLocal ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$kpiTotal = count($locais);
$kpiAtivos = 0;
$kpiFarmacia = 0;
$kpiRefrigerados = 0;
foreach ($locais as $loc) {
    if ((int) $loc['ativo'] === 1) {
        $kpiAtivos++;
    }
    if ($loc['tipoLocal'] === 'Farmácia / Enfermaria') {
        $kpiFarmacia++;
    }
    if ($loc['tipoLocal'] === 'Geladeira / Câmara Fria') {
        $kpiRefrigerados++;
    }
}

$abaInicial = ($formEnviado || $localEdicao || ($_GET['aba'] ?? '') === 'manutencao') ? 'manutencao' : 'pesquisa';
$mensagens = [
    'criado' => 'Local de armazenagem cadastrado com sucesso.',
    'atualizado' => 'Local de armazenagem atualizado com sucesso.',
    'excluido' => 'Local de armazenagem excluído com sucesso.',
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
            <h1 class="mb-6 text-2xl font-bold text-gray-800">Locais de Armazenagem</h1>

            <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total cadastrados</p>
                    <p class="mt-1 text-2xl font-bold text-slate-800"><?php echo $kpiTotal; ?></p>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Locais ativos</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-900"><?php echo $kpiAtivos; ?></p>
                </div>
                <div class="rounded-xl border border-rose-200 bg-rose-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-rose-700">Farmácia / Enfermaria</p>
                    <p class="mt-1 text-2xl font-bold text-rose-900"><?php echo $kpiFarmacia; ?></p>
                </div>
                <div class="rounded-xl border border-sky-200 bg-sky-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-sky-700">Refrigerados</p>
                    <p class="mt-1 text-2xl font-bold text-sky-900"><?php echo $kpiRefrigerados; ?></p>
                </div>
            </div>

            <?php include __DIR__ . '/../../../components/tabs-pesquisa-manutencao.php'; ?>

            <!-- ABA MANUTENÇÃO -->
            <section id="painel-manutencao" role="tabpanel" aria-labelledby="tab-manutencao" <?php echo $abaInicial === 'manutencao' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">
                            <?php echo !empty($localEdicao['idLocalEstoque']) ? 'Alterar local de armazenagem' : 'Cadastrar local de armazenagem'; ?>
                        </h2>
                        <?php if (!empty($localEdicao['idLocalEstoque'])): ?>
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '?aba=manutencao#manutencao')); ?>" class="text-sm font-medium text-elo-teal hover:underline">Novo local</a>
                        <?php endif; ?>
                    </div>

                    <form method="post" class="grid gap-4 md:grid-cols-2">
                        <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                        <input type="hidden" name="acao" value="salvar">
                        <input type="hidden" name="idLocalEstoque" value="<?php echo (int) ($localEdicao['idLocalEstoque'] ?? 0); ?>">

                        <label class="text-sm font-medium text-gray-700">Nome do local *
                            <input name="nomeLocal" required maxlength="120"
                                   placeholder="Ex.: Despensa Principal, Armário Farmácia, Geladeira Enfermaria, Rouparia Bloco A..."
                                   value="<?php echo appEscape((string) ($localEdicao['nomeLocal'] ?? '')); ?>"
                                   class="mt-1 w-full rounded border border-gray-300 px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
                        </label>

                        <label class="text-sm font-medium text-gray-700">Tipo de ambiente *
                            <select name="tipoLocal" required class="mt-1 w-full rounded border border-gray-300 bg-white px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
                                <?php foreach ($tiposLocalValidos as $tp): ?>
                                    <option value="<?php echo appEscape($tp); ?>" <?php echo ($localEdicao['tipoLocal'] ?? 'Almoxarifado Geral') === $tp ? 'selected' : ''; ?>>
                                        <?php echo appEscape($tp); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label class="text-sm font-medium text-gray-700 md:col-span-2">Descrição / localização física (opcional)
                            <textarea name="descricaoLocal" maxlength="500" rows="3"
                                      placeholder="Ex.: Sala ao lado da cozinha, prateleiras identificadas de A1 a C4, acesso restrito com chave..."
                                      class="mt-1 w-full rounded border border-gray-300 px-3 py-2 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal"><?php echo appEscape((string) ($localEdicao['descricaoLocal'] ?? '')); ?></textarea>
                        </label>

                        <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-gray-700 md:col-span-2">
                            <input type="checkbox" name="ativo" value="1"
                                   <?php echo !isset($localEdicao['ativo']) || (int) $localEdicao['ativo'] === 1 ? 'checked' : ''; ?>
                                   class="rounded border-gray-300 text-elo-teal focus:ring-elo-teal">
                            Local ativo para armazenagem
                        </label>

                        <div class="flex justify-end gap-2 md:col-span-2">
                            <a href="<?php echo appEscape(appTabUrl($urlAtual . '#pesquisa')); ?>" class="rounded border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</a>
                            <button type="submit" class="inline-flex items-center gap-2 rounded bg-elo-teal px-5 py-2 text-sm font-semibold text-white hover:bg-elo-green">
                                <i class="ph ph-floppy-disk text-lg" aria-hidden="true"></i> Salvar local
                            </button>
                        </div>
                    </form>
                </section>
            </section>

            <!-- ABA PESQUISA -->
            <section id="painel-pesquisa" role="tabpanel" aria-labelledby="tab-pesquisa" <?php echo $abaInicial === 'pesquisa' ? '' : 'hidden'; ?>>
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 class="text-lg font-semibold">Locais cadastrados</h2>
                        <div class="flex flex-wrap gap-2">
                            <input data-filter-input="listaLocaisEstoque" type="search" placeholder="Pesquisar local, tipo..." class="rounded border border-gray-300 px-3 py-2 text-sm">
                            <?php if (appCanAccess('estoque.relatorios/locais-estoque', $usuarioAtual)): ?>
                                <a href="<?php echo appEscape(appTabUrl($baseUrl . '/pages/estoque/relatorios/locais-estoque.php')); ?>" class="inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                    <i class="ph ph-file-pdf text-base text-rose-600" aria-hidden="true"></i> Relatório
                                </a>
                            <?php endif; ?>
                            <button type="button" data-tab-open="manutencao" class="rounded bg-elo-teal px-4 py-2 text-sm font-medium text-white hover:bg-elo-green">+ Novo local</button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <thead class="border-b bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="p-3">ID</th>
                                    <th class="p-3">Local</th>
                                    <th class="p-3">Tipo</th>
                                    <th class="p-3">Itens vinculados</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3">Auditoria</th>
                                    <th class="p-3">Ações</th>
                                </tr>
                            </thead>
                            <tbody id="listaLocaisEstoque">
                                <?php foreach ($locais as $loc): ?>
                                    <tr class="border-b hover:bg-gray-50 <?php echo (int) $loc['ativo'] === 0 ? 'opacity-65' : ''; ?>">
                                        <td class="whitespace-nowrap p-3 font-mono text-xs text-gray-500">#<?php echo (int) $loc['idLocalEstoque']; ?></td>
                                        <td class="p-3">
                                            <p class="font-semibold text-gray-800" data-preserve-case><?php echo appEscape((string) $loc['nomeLocal']); ?></p>
                                            <?php if (!empty($loc['descricaoLocal'])): ?>
                                                <p class="mt-0.5 max-w-md text-xs text-gray-500" data-preserve-case><?php echo appEscape((string) $loc['descricaoLocal']); ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700"><?php echo appEscape((string) $loc['tipoLocal']); ?></span>
                                        </td>
                                        <td class="whitespace-nowrap p-3 text-xs font-semibold text-gray-700"><?php echo (int) $loc['totalItens']; ?> item(ns)</td>
                                        <td class="whitespace-nowrap p-3">
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?php echo (int) $loc['ativo'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-700'; ?>">
                                                <?php echo (int) $loc['ativo'] === 1 ? 'Ativo' : 'Inativo'; ?>
                                            </span>
                                        </td>
                                        <td class="min-w-[230px] p-3 text-xs text-gray-600">
                                            <p><b>Criado:</b> <?php echo appEscape($formatarAuditoria($loc['idUsuarioCriacao'], $loc['criadoPor'], $loc['criadoEm'])); ?></p>
                                            <p class="mt-0.5"><b>Alterado:</b> <?php echo appEscape($formatarAuditoria($loc['idUsuarioAlteracao'], $loc['alteradoPor'], $loc['atualizadoEm'])); ?></p>
                                        </td>
                                        <td class="whitespace-nowrap p-3">
                                            <div class="flex items-center gap-2">
                                                <a href="<?php echo appEscape(appTabUrl($urlAtual . '?editar=' . (int) $loc['idLocalEstoque'] . '#manutencao')); ?>"
                                                   class="inline-flex h-8 w-8 items-center justify-center rounded border border-gray-200 text-elo-teal hover:bg-elo-teal/10"
                                                   aria-label="Editar local" title="Editar local">
                                                    <i class="ph ph-pencil-simple text-base" aria-hidden="true"></i>
                                                </a>
                                                <form method="post" data-confirm="Deseja realmente excluir este local de armazenagem?">
                                                    <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
                                                    <input type="hidden" name="acao" value="excluir">
                                                    <input type="hidden" name="idLocalEstoque" value="<?php echo (int) $loc['idLocalEstoque']; ?>">
                                                    <button type="submit"
                                                            class="inline-flex h-8 w-8 items-center justify-center rounded border border-red-200 text-red-600 hover:bg-red-50"
                                                            aria-label="Excluir local" title="Excluir local">
                                                        <i class="ph ph-trash text-base" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$locais): ?>
                                    <tr><td colspan="7" class="p-8 text-center text-gray-500">Nenhum local de armazenagem cadastrado até o momento.</td></tr>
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
</body>
</html>
