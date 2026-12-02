(() => {
    const normalize = (value) => String(value || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase('pt-BR');

    const initCombobox = (combobox) => {
        if (!combobox || combobox.dataset.searchableReady === '1') return;
        combobox.dataset.searchableReady = '1';

        const input = combobox.querySelector('[data-searchable-input]');
        const valueInput = combobox.querySelector('[data-searchable-value]');
        const toggle = combobox.querySelector('[data-searchable-toggle]');
        const results = combobox.querySelector('[data-searchable-results]');
        const message = combobox.querySelector('[data-searchable-message]');
        if (!input || !valueInput || !toggle || !results) return;

        const useFixed = combobox.dataset.searchableFixed === '1';
        const getOptions = () => Array.from(results.querySelectorAll('[data-searchable-option]'));
        let activeIndex = -1;

        const emptyMessage = document.createElement('p');
        emptyMessage.className = 'hidden px-3 py-2 text-sm text-gray-500';
        emptyMessage.textContent = 'Nenhum resultado encontrado.';
        emptyMessage.setAttribute('role', 'status');
        results.append(emptyMessage);

        const positionResults = () => {
            if (!useFixed) return;
            const rect = input.getBoundingClientRect();
            const toggleRect = toggle.getBoundingClientRect();
            const width = Math.max(220, (toggleRect.right || rect.right) - rect.left);
            const spaceBelow = window.innerHeight - rect.bottom - 12;
            results.style.position = 'fixed';
            results.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - width - 8))}px`;
            results.style.width = `${Math.min(width, window.innerWidth - 16)}px`;
            results.style.zIndex = '60';
            if (spaceBelow < 180 && rect.top > spaceBelow) {
                results.style.top = 'auto';
                results.style.bottom = `${window.innerHeight - rect.top + 4}px`;
            } else {
                results.style.bottom = 'auto';
                results.style.top = `${rect.bottom + 4}px`;
            }
        };

        const close = () => {
            results.classList.add('hidden');
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        };

        const show = (query = '') => {
            const options = getOptions();
            const normalizedQuery = normalize(query.trim());
            let visibleCount = 0;
            options.forEach((option, index) => {
                if (!option.id) option.id = `${input.id || 'searchable-combobox'}-option-${index}`;
                const hay = normalize(option.dataset.search || option.dataset.label || option.textContent);
                const visible = hay.includes(normalizedQuery);
                option.hidden = !visible;
                option.setAttribute('aria-selected', 'false');
                option.classList.remove('bg-elo-teal/10');
                if (visible) visibleCount++;
            });
            emptyMessage.classList.toggle('hidden', visibleCount > 0);
            positionResults();
            results.classList.remove('hidden');
            input.setAttribute('aria-expanded', 'true');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
            if (message) {
                message.textContent = visibleCount === options.length
                    ? 'Abra a lista ou digite para filtrar.'
                    : `${visibleCount} opção(ões) encontrada(s).`;
            }
        };

        const emitChange = (option) => {
            valueInput.dispatchEvent(new Event('change', { bubbles: true }));
            combobox.dispatchEvent(new CustomEvent('searchable-change', {
                bubbles: true,
                detail: { value: valueInput.value, option: option || null },
            }));
        };

        const select = (option, silent = false) => {
            const val = option?.dataset?.value ?? '';
            input.value = val === '' ? '' : (option.dataset.label || option.textContent.trim());
            valueInput.value = val;
            input.setCustomValidity('');
            close();
            if (!silent) emitChange(option);
        };

        const bindOption = (option, index) => {
            if (option.dataset.searchableOptBound === '1') return;
            option.dataset.searchableOptBound = '1';
            if (!option.id) option.id = `${input.id || 'searchable-combobox'}-option-${index}`;
            option.addEventListener('pointerdown', (event) => event.preventDefault());
            option.addEventListener('click', () => select(option));
        };

        getOptions().forEach(bindOption);

        toggle.addEventListener('pointerdown', (event) => event.preventDefault());
        toggle.addEventListener('click', () => {
            if (input.disabled) return;
            if (input.getAttribute('aria-expanded') === 'true') close();
            else {
                input.focus();
                show();
            }
        });

        input.addEventListener('focus', () => show());
        input.addEventListener('input', () => {
            const prev = valueInput.value;
            valueInput.value = '';
            const trimmed = input.value.trim();
            input.setCustomValidity(trimmed === '' ? '' : 'Selecione uma opção da lista.');
            if (prev !== '') emitChange(null);
            show(input.value);
        });

        input.addEventListener('keydown', (event) => {
            const visibleOptions = getOptions().filter((option) => !option.hidden);
            if (event.key === 'Escape') {
                close();
                return;
            }
            if (input.getAttribute('aria-expanded') !== 'true') return;
            if (event.key === 'Enter' && visibleOptions.length === 0) {
                event.preventDefault();
                return;
            }
            if (!visibleOptions.length || !['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
            event.preventDefault();
            if (event.key === 'Enter') {
                if (activeIndex >= 0) select(visibleOptions[activeIndex]);
                else if (visibleOptions.length === 1) select(visibleOptions[0]);
                return;
            }
            activeIndex = event.key === 'ArrowDown'
                ? (activeIndex + 1) % visibleOptions.length
                : (activeIndex - 1 + visibleOptions.length) % visibleOptions.length;
            visibleOptions.forEach((option, index) => {
                const active = index === activeIndex;
                option.setAttribute('aria-selected', String(active));
                option.classList.toggle('bg-elo-teal/10', active);
            });
            input.setAttribute('aria-activedescendant', visibleOptions[activeIndex].id);
            visibleOptions[activeIndex].scrollIntoView({ block: 'nearest' });
        });

        input.addEventListener('blur', () => {
            window.setTimeout(() => {
                if (!combobox.contains(document.activeElement)) close();
            }, 120);
        });

        if (useFixed) {
            window.addEventListener('scroll', () => {
                if (input.getAttribute('aria-expanded') === 'true') positionResults();
            }, true);
            window.addEventListener('resize', () => {
                if (input.getAttribute('aria-expanded') === 'true') positionResults();
            });
        }

        input.form?.addEventListener('submit', (event) => {
            if (input.disabled) return;
            const hasValue = valueInput.value !== '';
            const hasTypedText = input.value.trim() !== '';
            if (hasValue) {
                input.setCustomValidity('');
                return;
            }
            if (!input.required && !hasTypedText) {
                input.setCustomValidity('');
                return;
            }
            input.setCustomValidity('Selecione uma opção da lista.');
            input.reportValidity();
            event.preventDefault();
            input.focus();
        });

        combobox.setSearchableValue = (val, silent = false) => {
            const strVal = String(val ?? '');
            if (strVal === '') {
                input.value = '';
                valueInput.value = '';
                input.setCustomValidity('');
                if (!silent) emitChange(null);
                return;
            }
            const opt = getOptions().find((o) => String(o.dataset.value ?? '') === strVal);
            if (opt) select(opt, silent);
        };

        combobox.refreshSearchableOptions = () => {
            getOptions().forEach(bindOption);
        };
    };

    window.initSearchableCombobox = initCombobox;
    document.querySelectorAll('[data-searchable-combobox]').forEach(initCombobox);
})();
