<?php
require_once __DIR__ . '/../auth/access.php';
$baseUrl = appBaseUrl();
$logoUrl = $baseUrl . '/assets/imgs/logo-elo.png';
$usuarioAtual = appCurrentUser();
$catalogoModulos = appPageCatalog();
$navbarModuleName = (string) ($navbarModuleName ?? 'Sistema Elo');
?>
<nav class="flex h-14 shrink-0 items-center justify-between gap-2 bg-elo-teal px-2.5 text-white shadow-md sm:h-16 sm:px-4">
    <div class="flex min-w-0 items-center gap-1.5 sm:gap-3">
        <button type="button" data-mobile-sidebar-toggle aria-expanded="false" aria-label="Abrir menu de navegação" title="Menu de navegação"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded border border-white/40 transition-colors hover:bg-white/10 lg:hidden">
            <i class="ph ph-list text-xl sm:text-2xl" aria-hidden="true"></i>
        </button>
        <button type="button" data-modal-toggle="modulosModal" title="Trocar módulo" aria-label="Trocar módulo"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded border border-white/40 transition-colors hover:bg-white/10 sm:h-10 sm:w-10">
            <i class="ph ph-squares-four text-xl sm:text-2xl" aria-hidden="true"></i>
        </button>
        <img src="<?php echo appEscape($logoUrl); ?>" alt="Logo Elo" class="h-7 shrink-0 rounded object-contain sm:h-8">
        <div class="mx-0.5 hidden h-6 w-px shrink-0 bg-white/40 sm:block" aria-hidden="true"></div>
        <span class="truncate text-sm font-medium tracking-wide sm:text-lg"><?php echo appEscape($navbarModuleName); ?></span>
    </div>

    <div class="flex shrink-0 items-center gap-1.5 sm:gap-3">
        <div class="shrink-0 whitespace-nowrap text-right text-[11px] leading-tight sm:text-sm">
            <p class="hidden font-medium md:block"><?php echo appEscape((string) ($usuarioAtual['nomeCompleto'] ?? '')); ?></p>
            <p class="flex items-center justify-end gap-1 rounded bg-white/10 px-1.5 py-1 text-[11px] text-white/95 md:bg-transparent md:p-0 md:text-xs md:text-white/80" title="Tempo restante de sessão">
                <i class="ph ph-clock text-xs md:hidden" aria-hidden="true"></i>
                <span class="hidden md:inline">Sessão restante:</span>
                <span data-session-countdown class="font-medium tabular-nums"
                    data-expires-at="<?php echo (int) ($usuarioAtual['sessionExpiresAt'] ?? time()); ?>"
                    data-refresh-url="<?php echo appEscape($baseUrl . '/auth/refresh-session.php'); ?>"
                    data-login-url="<?php echo appEscape($baseUrl . '/auth/login.php'); ?>"
                    data-password-url="<?php echo appEscape($baseUrl . '/auth/change-password.php'); ?>"
                    data-tab-token="<?php echo appEscape((string) appCurrentTabToken()); ?>"
                    data-csrf="<?php echo appEscape(appCsrfToken()); ?>">--:--</span>
            </p>
        </div>
        <div class="hidden h-8 w-px shrink-0 bg-white/40 sm:block" aria-hidden="true"></div>
        <button type="button" data-modal-toggle="configuracoesModal" title="Configurações pessoais" aria-label="Configurações pessoais"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded border border-white/40 transition-colors hover:bg-white/10 sm:h-10 sm:w-10">
            <i class="ph ph-gear text-xl sm:text-2xl" aria-hidden="true"></i>
        </button>
        <form method="post" action="<?php echo appEscape($baseUrl . '/auth/logout.php'); ?>" class="m-0 shrink-0">
            <input type="hidden" name="csrfToken" value="<?php echo appEscape(appCsrfToken()); ?>">
            <input type="hidden" name="tabToken" value="<?php echo appEscape((string) appCurrentTabToken()); ?>">
            <button type="submit" title="Sair do sistema" aria-label="Sair do sistema"
                    class="flex h-9 w-9 items-center justify-center rounded border border-white/40 transition-all hover:border-red-500 hover:bg-red-500 sm:h-10 sm:w-10">
                <i class="ph ph-sign-out text-xl sm:text-2xl" aria-hidden="true"></i>
            </button>
        </form>
    </div>
</nav>

<?php include __DIR__ . '/personal-settings-modal.php'; ?>

<div id="modulosModal" class="fixed inset-0 z-50 hidden flex items-center justify-center bg-black/50 p-3 sm:p-4">
    <div class="relative max-h-[90dvh] w-[650px] max-w-full overflow-y-auto rounded-xl bg-white p-5 shadow-2xl sm:p-6">
        <button type="button" data-modal-toggle="modulosModal" class="absolute right-4 top-4 text-gray-400 transition-colors hover:text-gray-700" aria-label="Fechar">
            <i class="ph ph-x text-2xl" aria-hidden="true"></i>
        </button>
        <h2 class="mb-5 pr-8 text-lg font-semibold text-gray-800 sm:mb-6 sm:text-xl">Módulos do Sistema</h2>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3">
            <?php foreach ($catalogoModulos as $moduleKey => $modulo): ?>
                <?php $moduleUrl = appFirstAllowedModuleUrl($moduleKey, $usuarioAtual); ?>
                <?php if ($moduleUrl === null) { continue; } ?>
                <a href="<?php echo appEscape($moduleUrl); ?>" class="group flex flex-col items-center justify-center rounded-lg border p-3.5 text-gray-600 transition-all hover:border-elo-green hover:bg-elo-green/10 hover:text-elo-teal sm:p-4">
                    <i class="ph <?php echo appEscape($modulo['icone']); ?> mb-2 text-3xl transition-transform group-hover:scale-110 sm:text-4xl" aria-hidden="true"></i>
                    <span class="text-center text-xs font-medium sm:text-sm"><?php echo appEscape($modulo['nome']); ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
