<?php
/**
 * Componente reutilizável de Combobox Pesquisável (padrão Sistema Elo).
 * Espera o array $comboConfig definido antes do include.
 *
 * Chaves suportadas:
 * - id (string, obrigatório)
 * - name (string, obrigatório)
 * - label (string, obrigatório)
 * - options (array de ['value' => string|int, 'label' => string, 'attrs' => array<string,string>])
 * - value (string|int, opcional)
 * - placeholder (string, opcional)
 * - required (bool, default false)
 * - disabled (bool, default false)
 * - emptyOptionLabel (string|null, opcional: opção no topo para limpar/selecionar "Todos")
 * - wrapperClass (string, opcional)
 * - wrapperId (string, opcional)
 * - labelClass (string, opcional)
 * - hiddenId (string, opcional)
 * - fixed (bool, default false)
 * - showMessage (bool, default false)
 */
if (!isset($comboConfig) || !is_array($comboConfig)) {
    return;
}

$cbId = (string) ($comboConfig['id'] ?? 'combo_' . uniqid());
$cbName = (string) ($comboConfig['name'] ?? '');
$cbLabel = (string) ($comboConfig['label'] ?? '');
$cbValue = (string) ($comboConfig['value'] ?? '');
$cbPlaceholder = (string) ($comboConfig['placeholder'] ?? 'Pesquise ou selecione...');
$cbRequired = !empty($comboConfig['required']);
$cbDisabled = !empty($comboConfig['disabled']);
$cbEmptyOption = isset($comboConfig['emptyOptionLabel']) ? (string) $comboConfig['emptyOptionLabel'] : null;
$cbWrapperClass = trim('relative ' . (string) ($comboConfig['wrapperClass'] ?? ''));
$cbWrapperId = (string) ($comboConfig['wrapperId'] ?? '');
$cbLabelClass = (string) ($comboConfig['labelClass'] ?? 'block text-sm font-medium text-gray-700');
$cbHiddenId = (string) ($comboConfig['hiddenId'] ?? '');
$cbFixed = !empty($comboConfig['fixed']);
$cbShowMessage = !empty($comboConfig['showMessage']);
$cbOptions = is_array($comboConfig['options'] ?? null) ? $comboConfig['options'] : [];

$formatOptionLabel = static function (string $val, string $lbl): string {
    $valTrim = trim($val);
    $lblTrim = trim($lbl);
    if ($valTrim === '' || !ctype_digit($valTrim) || $lblTrim === '') {
        return $lblTrim;
    }
    if (preg_match('/^' . preg_quote($valTrim, '/') . '\s*[-—–]/u', $lblTrim)) {
        return $lblTrim;
    }
    return $valTrim . ' - ' . $lblTrim;
};

$cbSelectedLabel = '';
foreach ($cbOptions as $cbOpt) {
    $optValLoop = (string) ($cbOpt['value'] ?? '');
    if ($optValLoop === $cbValue && $cbValue !== '' && $cbValue !== '0') {
        $cbSelectedLabel = $formatOptionLabel($optValLoop, (string) ($cbOpt['label'] ?? ''));
        break;
    }
}
?>
<div <?php echo $cbWrapperId !== '' ? 'id="' . appEscape($cbWrapperId) . '" ' : ''; ?>class="<?php echo appEscape($cbWrapperClass); ?>" data-searchable-combobox <?php echo $cbFixed ? 'data-searchable-fixed="1"' : ''; ?>>
    <?php if ($cbLabel !== ''): ?>
        <label for="<?php echo appEscape($cbId); ?>" class="<?php echo appEscape($cbLabelClass); ?>"><?php echo appEscape($cbLabel); ?></label>
    <?php endif; ?>
    <span class="mt-1 flex">
        <input id="<?php echo appEscape($cbId); ?>"
               type="search"
               data-searchable-input
               <?php echo $cbRequired ? 'required' : ''; ?>
               <?php echo $cbDisabled ? 'disabled' : ''; ?>
               autocomplete="off"
               role="combobox"
               aria-autocomplete="list"
               aria-expanded="false"
               aria-controls="<?php echo appEscape($cbId . '_results'); ?>"
               value="<?php echo appEscape($cbSelectedLabel); ?>"
               placeholder="<?php echo appEscape($cbPlaceholder); ?>"
               class="min-w-0 flex-1 rounded-l border border-r-0 border-gray-300 bg-white px-3 py-2 text-sm font-normal text-gray-800 focus:border-elo-teal focus:outline-none disabled:bg-gray-100">
        <button type="button"
                data-searchable-toggle
                <?php echo $cbDisabled ? 'disabled' : ''; ?>
                aria-label="Abrir lista de <?php echo appEscape($cbLabel); ?>"
                class="inline-flex h-[38px] w-9 shrink-0 items-center justify-center rounded-r border border-gray-300 bg-gray-50 text-gray-600 hover:bg-gray-100 disabled:opacity-50">
            <i class="ph ph-caret-down" aria-hidden="true"></i>
        </button>
    </span>
    <input type="hidden"
           <?php echo $cbHiddenId !== '' ? 'id="' . appEscape($cbHiddenId) . '" ' : ''; ?>
           name="<?php echo appEscape($cbName); ?>"
           data-searchable-value
           value="<?php echo appEscape($cbSelectedLabel !== '' ? $cbValue : ''); ?>">
    <div id="<?php echo appEscape($cbId . '_results'); ?>"
         data-searchable-results
         role="listbox"
         class="absolute z-30 mt-1 hidden max-h-60 w-full overflow-y-auto rounded border border-gray-200 bg-white shadow-lg">
        <?php if ($cbEmptyOption !== null): ?>
            <button type="button"
                    role="option"
                    data-searchable-option
                    data-value=""
                    data-label=""
                    class="block w-full border-b border-gray-100 px-3 py-2 text-left text-sm italic text-gray-500 hover:bg-elo-teal/10">
                <?php echo appEscape($cbEmptyOption); ?>
            </button>
        <?php endif; ?>
        <?php foreach ($cbOptions as $cbOpt): ?>
            <?php
            $optVal = (string) ($cbOpt['value'] ?? '');
            $optLbl = $formatOptionLabel($optVal, (string) ($cbOpt['label'] ?? ''));
            $extraAttrs = '';
            if (!empty($cbOpt['attrs']) && is_array($cbOpt['attrs'])) {
                foreach ($cbOpt['attrs'] as $ak => $av) {
                    $extraAttrs .= ' ' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $ak) . '="' . appEscape((string) $av) . '"';
                }
            }
            ?>
            <button type="button"
                    role="option"
                    data-searchable-option
                    data-value="<?php echo appEscape($optVal); ?>"
                    data-label="<?php echo appEscape($optLbl); ?>"
                    <?php echo $extraAttrs; ?>
                    class="block w-full px-3 py-2 text-left text-sm text-gray-800 hover:bg-elo-teal/10">
                <?php echo appEscape($optLbl); ?>
            </button>
        <?php endforeach; ?>
    </div>
    <?php if ($cbShowMessage): ?>
        <p data-searchable-message role="status" class="mt-1 text-xs text-gray-500">Abra a lista ou digite para filtrar.</p>
    <?php endif; ?>
</div>
<?php unset($comboConfig); ?>
