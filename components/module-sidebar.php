<?php
require_once __DIR__ . '/../auth/access.php';

$sidebarModuleKey = (string) ($sidebarModuleKey ?? '');
$sidebarCatalog = appPageCatalog()[$sidebarModuleKey] ?? null;
if ($sidebarCatalog === null) {
    throw new InvalidArgumentException('Módulo inválido para a sidebar.');
}

$sidebarUser = appCurrentUser();
$sidebarGroups = appSidebarPageGroups($sidebarModuleKey);
$sidebarGroupIcons = [
    'dashboards' => 'ph-gauge',
    'cadastros' => 'ph-file-text',
    'movimentacoes' => 'ph-arrows-left-right',
    'relatorios' => 'ph-chart-bar',
];
$sidebarCurrentPage = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
$sidebarGroupOpen = [];
foreach ($sidebarGroups as $groupKey => $group) {
    $sidebarGroupOpen[$groupKey] = false;
    foreach ($group['paginas'] as $page) {
        $pagePath = realpath(__DIR__ . '/../pages/' . $sidebarModuleKey . '/' . $page['arquivo']);
        if ($pagePath !== false && $pagePath === $sidebarCurrentPage) {
            $sidebarGroupOpen[$groupKey] = true;
            break;
        }
    }
}
$sidebarId = 'sidebar-' . $sidebarModuleKey;
$searchId = 'pesquisa-telas-' . $sidebarModuleKey;
$emptyId = 'pesquisa-vazia-' . $sidebarModuleKey;
?>
<div data-sidebar-backdrop class="fixed inset-0 z-40 hidden bg-slate-900/50 backdrop-blur-[1px] lg:hidden" aria-hidden="true"></div>
<aside id="<?php echo appEscape($sidebarId); ?>" data-sidebar
       class="fixed inset-y-0 left-0 z-50 flex h-full min-h-0 w-72 max-w-[85vw] -translate-x-full shrink-0 flex-col border-r border-gray-300 bg-white shadow-xl transition-transform duration-200 ease-out lg:static lg:z-auto lg:translate-x-0 lg:shadow-sm">
    <div class="flex items-center justify-between gap-2 border-b border-gray-300 bg-gray-200/60 px-3 py-2.5 lg:py-2">
        <div class="min-w-0">
            <span class="block text-sm font-semibold text-gray-800">Navegação</span>
            <?php if (!empty($sidebarUser['nomeCompleto'])): ?>
                <span class="block truncate text-[11px] text-gray-500 md:hidden"><?php echo appEscape((string) $sidebarUser['nomeCompleto']); ?></span>
            <?php endif; ?>
        </div>
        <button type="button" data-mobile-sidebar-close aria-label="Fechar menu de navegação"
                class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-100 lg:hidden">
            <i class="ph ph-x text-lg" aria-hidden="true"></i>
        </button>
    </div>

    <div class="border-b border-gray-200 bg-gray-50 p-2">
        <div class="relative">
            <input id="<?php echo appEscape($searchId); ?>" data-sidebar-search type="search" placeholder="Pesquise o programa desejado..." aria-label="Pesquisar telas"
                   class="w-full rounded border border-gray-300 py-1.5 pl-2.5 pr-8 text-xs text-gray-700 shadow-inner transition-all focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal">
            <i class="ph ph-magnifying-glass pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-sm text-gray-400"></i>
        </div>
    </div>

    <div class="custom-scrollbar min-h-0 flex-1 overflow-y-auto p-2 pb-20 text-sm font-medium text-gray-700">
        <p id="<?php echo appEscape($emptyId); ?>" data-sidebar-empty class="hidden p-2 text-xs text-gray-500">Nenhuma tela encontrada.</p>
        <?php foreach ($sidebarGroups as $groupKey => $group): ?>
            <?php
            $menuId = 'menu-' . $sidebarModuleKey . '-' . $groupKey;
            $iconId = 'icon-' . $sidebarModuleKey . '-' . $groupKey;
            $open = $sidebarGroupOpen[$groupKey];
            ?>
            <div class="mb-1" data-sidebar-folder>
                <button type="button" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>" data-sidebar-toggle
                        class="group flex w-full items-center rounded px-1.5 py-2 transition-colors hover:bg-gray-100 lg:p-1">
                    <i id="<?php echo appEscape($iconId); ?>" class="ph-fill <?php echo $open ? 'ph-minus-square' : 'ph-plus-square'; ?> mr-1.5 text-gray-400 group-hover:text-elo-teal"></i>
                    <i class="ph-fill ph-folder mr-2 text-xl text-yellow-400"></i>
                    <span><?php echo appEscape($group['nome']); ?></span>
                </button>
                <nav id="<?php echo appEscape($menuId); ?>" class="<?php echo $open ? 'flex' : 'hidden'; ?> mt-1 flex-col gap-0.5 pl-6 lg:pl-7">
                    <?php foreach ($group['paginas'] as $page): ?>
                        <?php
                        $pageIcon = $sidebarGroupIcons[$groupKey];
                        $pagePath = realpath(__DIR__ . '/../pages/' . $sidebarModuleKey . '/' . $page['arquivo']);
                        $isCurrent = $pagePath !== false && $pagePath === $sidebarCurrentPage;
                        ?>
                        <a href="<?php echo appEscape($page['url']); ?>"
                           <?php echo $isCurrent ? 'aria-current="page"' : ''; ?>
                           class="flex items-center rounded px-2 py-2 transition-colors lg:p-1 <?php echo $isCurrent ? 'bg-elo-teal/10 font-semibold text-elo-teal' : 'text-gray-700 hover:bg-elo-teal/10 hover:text-elo-teal'; ?>">
                            <i class="ph-fill <?php echo appEscape($pageIcon); ?> mr-2 shrink-0 text-base <?php echo $isCurrent ? 'text-elo-teal' : 'text-gray-400'; ?>"></i>
                            <span class="min-w-0 truncate"><?php echo appEscape($page['nome']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>
        <?php endforeach; ?>
    </div>
</aside>
