const runWhenReady = (callback) => {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
        callback();
    }
};

const normalizeSearchText = (value) => value
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLocaleLowerCase();

const normalizeUiTitleCase = (text) => {
    const lowercaseWords = new Set([
        'a', 'à', 'às', 'as', 'ao', 'aos', 'com', 'da', 'das', 'de', 'do', 'dos',
        'dum', 'duma', 'dumas', 'duns', 'e', 'em', 'entre', 'na', 'nas', 'no', 'nos',
        'num', 'numa', 'numas', 'nuns', 'o', 'os', 'ou', 'para', 'pela', 'pelas',
        'pelo', 'pelos', 'por', 'sem', 'sob', 'sobre', 'um', 'uma', 'umas', 'uns'
    ]);
    let wordIndex = 0;

    return text.replace(/(^|[^\p{L}\p{N}]+)([\p{L}][\p{L}'’]*)/gu, (match, separator, word) => {
        const normalizedWord = word.toLocaleLowerCase('pt-BR');
        const formattedWord = wordIndex > 0 && lowercaseWords.has(normalizedWord)
            ? normalizedWord
            : word.charAt(0).toLocaleUpperCase('pt-BR') + word.slice(1);
        wordIndex++;
        return separator + formattedWord;
    });
};

const applyUiTitleCase = () => {
    if (!document.body) return;

    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
        acceptNode(node) {
            const parent = node.parentElement;
            if (!parent || !node.nodeValue.trim()
                || parent.closest('script, style, textarea, input, code, pre, td, [contenteditable="true"], [data-preserve-case]')) {
                return NodeFilter.FILTER_REJECT;
            }
            return NodeFilter.FILTER_ACCEPT;
        }
    });
    const textNodes = [];
    while (walker.nextNode()) textNodes.push(walker.currentNode);

    textNodes.forEach((node) => {
        node.nodeValue = normalizeUiTitleCase(node.nodeValue);
    });
};

runWhenReady(() => {
    const tabTokenKey = 'sistemaEloTabToken';
    const createTabToken = () => {
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    };
    const queryTabToken = new URLSearchParams(window.location.search).get('tabToken');
    let tabToken = /^[a-f0-9]{32}$/.test(queryTabToken || '')
        ? queryTabToken
        : window.sessionStorage.getItem(tabTokenKey);
    if (!/^[a-f0-9]{32}$/.test(tabToken || '') || window.opener) {
        tabToken = createTabToken();
    }
    window.sessionStorage.setItem(tabTokenKey, tabToken);

    if ('BroadcastChannel' in window) {
        const tabChannel = new BroadcastChannel(`sistema-elo-tab-${tabToken}`);
        let tokenInUse = false;
        tabChannel.addEventListener('message', (event) => {
            if (event.data === 'claim') {
                tabChannel.postMessage('in-use');
            } else if (event.data === 'in-use') {
                tokenInUse = true;
            }
        });
        tabChannel.postMessage('claim');
        window.setTimeout(() => {
            if (!tokenInUse) return;
            tabToken = createTabToken();
            window.sessionStorage.setItem(tabTokenKey, tabToken);
            const currentUrl = new URL(window.location.href);
            currentUrl.searchParams.set('tabToken', tabToken);
            window.location.replace(currentUrl.href);
        }, 100);
        window.addEventListener('pagehide', () => tabChannel.close(), { once: true });
    }

    const addTabTokenToUrl = (anchor, token = tabToken) => {
        const href = anchor.getAttribute('href');
        if (!href || href.startsWith('#')) return;
        const url = new URL(href, window.location.href);
        if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) return;
        url.searchParams.set('tabToken', token);
        anchor.href = url.href;
    };
    const addTabTokenToForm = (form) => {
        let input = form.querySelector('input[name="tabToken"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'tabToken';
            form.append(input);
        }
        input.value = tabToken;
    };

    document.querySelectorAll('a[href]').forEach((anchor) => {
        if (anchor.target === '_blank') {
            addTabTokenToUrl(anchor, createTabToken());
            anchor.relList.add('noopener');
        } else {
            addTabTokenToUrl(anchor);
        }
    });
    document.querySelectorAll('form').forEach(addTabTokenToForm);
    document.addEventListener('click', (event) => {
        const anchor = event.target.closest('a[href]');
        if (!anchor) return;
        const opensNewTab = anchor.target === '_blank'
            || event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1;
        if (opensNewTab) {
            addTabTokenToUrl(anchor, createTabToken());
            anchor.relList.add('noopener');
        } else {
            addTabTokenToUrl(anchor);
        }
    }, true);
    document.addEventListener('contextmenu', (event) => {
        const anchor = event.target.closest('a[href]');
        if (anchor) addTabTokenToUrl(anchor, createTabToken());
    }, true);

    applyUiTitleCase();

    document.querySelectorAll('[data-money-input]').forEach((input) => {
        const extractDigits = (value) => value.replace(/\D/g, '').slice(0, 14);
        const normalizeDigits = (value) => extractDigits(value).replace(/^0+(?=\d)/, '');
        const formatMoneyInput = (digits) => {
            if (!digits) return '';
            const padded = digits.padStart(3, '0');
            const whole = padded.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return `${whole},${padded.slice(-2)}`;
        };
        const renderMoneyInput = (digits) => {
            input.dataset.moneyDigits = normalizeDigits(digits);
            input.value = formatMoneyInput(input.dataset.moneyDigits);
            input.setSelectionRange(input.value.length, input.value.length);
        };
        const digitIndexAt = (offset) => {
            const displayDigits = input.value.slice(0, offset).replace(/\D/g, '').length;
            const paddingDigits = Math.max(0, input.value.replace(/\D/g, '').length - input.dataset.moneyDigits.length);
            return Math.max(0, Math.min(input.dataset.moneyDigits.length, displayDigits - paddingDigits));
        };
        const applyEdit = (inputType, insertedText = '') => {
            const digits = input.dataset.moneyDigits;
            const selectionStart = input.selectionStart ?? input.value.length;
            const selectionEnd = input.selectionEnd ?? selectionStart;
            let start = digitIndexAt(selectionStart);
            let end = digitIndexAt(selectionEnd);

            if (start === end && inputType === 'deleteContentBackward' && start > 0) {
                start--;
            } else if (start === end && inputType === 'deleteContentForward' && end < digits.length) {
                end++;
            }

            const insertedDigits = extractDigits(insertedText);
            const nextDigits = digits.slice(0, start) + insertedDigits + digits.slice(end);
            renderMoneyInput(nextDigits);
        };

        input.dataset.moneyDigits = normalizeDigits(input.value);
        input.value = formatMoneyInput(input.dataset.moneyDigits);
        input.addEventListener('beforeinput', (event) => {
            if (!event.inputType.startsWith('insert') && !event.inputType.startsWith('delete')) return;
            event.preventDefault();
            if (event.inputType === 'insertFromPaste') return;
            applyEdit(event.inputType, event.data || '');
        });
        input.addEventListener('paste', (event) => {
            event.preventDefault();
            applyEdit('insertFromPaste', event.clipboardData?.getData('text') || '');
        });
    });

    document.querySelectorAll('form[data-finance-contact-form]').forEach((form) => {
        const documentInput = form.elements.namedItem('documento');
        const documentType = form.elements.namedItem('tipoPessoa');
        const phoneInput = form.elements.namedItem('telefone');
        const legalOnlyFields = Array.from(form.querySelectorAll('[data-finance-legal-only]'));
        const personNameLabels = Array.from(form.querySelectorAll('[data-finance-person-name-label]'));
        const documentLabels = Array.from(form.querySelectorAll('[data-finance-document-label]'));
        const cepInput = form.querySelector('[data-finance-cep]');
        const cepButton = form.querySelector('[data-finance-cep-lookup]');
        const cepMessage = form.querySelector('[data-finance-cep-message]');
        const addressFields = Array.from(form.querySelectorAll('[data-finance-address]'));
        const areaCodes = new Set([
            '11', '12', '13', '14', '15', '16', '17', '18', '19', '21', '22', '24',
            '27', '28', '31', '32', '33', '34', '35', '37', '38', '41', '42', '43',
            '44', '45', '46', '47', '48', '49', '51', '53', '54', '55', '61', '62',
            '63', '64', '65', '66', '67', '68', '69', '71', '73', '74', '75', '77',
            '79', '81', '82', '83', '84', '85', '86', '87', '88', '89', '91', '92',
            '93', '94', '95', '96', '97', '98', '99'
        ]);
        if (!documentInput || !documentType || !phoneInput) return;

        const normalizeDocument = (value) => documentType.value === 'juridica'
            ? value.toLocaleUpperCase('pt-BR').replace(/[^A-Z0-9]/g, '').slice(0, 14)
            : value.replace(/\D/g, '').slice(0, 11);
        const formatCpf = (value) => value
            .replace(/^(\d{3})(\d)/, '$1.$2')
            .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/^(\d{3})\.(\d{3})\.(\d{3})(\d{1,2})$/, '$1.$2.$3-$4');
        const formatCnpj = (value) => value.slice(0, 2)
            + (value.length > 2 ? `.${value.slice(2, 5)}` : '')
            + (value.length > 5 ? `.${value.slice(5, 8)}` : '')
            + (value.length > 8 ? `/${value.slice(8, 12)}` : '')
            + (value.length > 12 ? `-${value.slice(12, 14)}` : '');
        const formatDocument = (value) => documentType.value === 'juridica'
            ? formatCnpj(normalizeDocument(value))
            : formatCpf(normalizeDocument(value));
        const isValidCpf = (cpf) => {
            if (!/^\d{11}$/.test(cpf) || /^(\d)\1{10}$/.test(cpf)) return false;
            const digits = Array.from(cpf, Number);
            for (const position of [9, 10]) {
                let sum = 0;
                for (let index = 0; index < position; index++) sum += digits[index] * (position + 1 - index);
                const remainder = (sum * 10) % 11;
                if (digits[position] !== (remainder === 10 ? 0 : remainder)) return false;
            }
            return true;
        };
        const isValidCnpj = (cnpj) => {
            if (!/^[A-Z0-9]{12}\d{2}$/.test(cnpj) || /^([A-Z0-9])\1{13}$/.test(cnpj)) return false;
            const calculateDigit = (base, weights) => {
                const sum = Array.from(base, (character, index) => (character.charCodeAt(0) - 48) * weights[index])
                    .reduce((total, current) => total + current, 0);
                const remainder = sum % 11;
                return remainder < 2 ? 0 : 11 - remainder;
            };
            const first = calculateDigit(cnpj.slice(0, 12), [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
            const second = calculateDigit(cnpj.slice(0, 12) + first, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
            return cnpj.slice(-2) === `${first}${second}`;
        };
        const applyMask = (input, value, formatter, characterPattern) => {
            const cursor = input.selectionStart ?? input.value.length;
            const charactersBeforeCursor = Array.from(input.value.slice(0, cursor))
                .filter((character) => characterPattern.test(character)).length;
            input.value = formatter(value);
            let nextCursor = 0;
            let seen = 0;
            while (nextCursor < input.value.length && seen < charactersBeforeCursor) {
                if (characterPattern.test(input.value[nextCursor])) seen++;
                nextCursor++;
            }
            input.setSelectionRange(nextCursor, nextCursor);
        };
        const updateDocumentValidity = () => {
            const value = normalizeDocument(documentInput.value);
            const valid = value === ''
                ? true
                : documentType.value === 'juridica' ? isValidCnpj(value) : isValidCpf(value);
            documentInput.setCustomValidity(valid ? '' : documentType.value === 'juridica'
                ? 'Informe um CNPJ válido.'
                : 'Informe um CPF válido.');
        };
        const updateDocumentMask = () => {
            const hasDocumentType = documentType.value === 'fisica' || documentType.value === 'juridica';
            documentInput.disabled = !hasDocumentType;
            const isCompany = documentType.value === 'juridica';
            legalOnlyFields.forEach((container) => {
                container.hidden = !isCompany;
                container.classList.toggle('hidden', !isCompany);
                container.querySelectorAll('input, select, textarea').forEach((input) => {
                    input.disabled = !isCompany;
                    if (!isCompany) input.value = '';
                });
            });
            personNameLabels.forEach((label) => {
                label.textContent = documentType.value === 'fisica'
                    ? 'Nome completo'
                    : isCompany ? 'Razão social' : 'Nome / razão social';
            });
            documentLabels.forEach((label) => {
                label.textContent = documentType.value === 'fisica'
                    ? 'CPF'
                    : isCompany ? 'CNPJ' : 'CPF/CNPJ';
            });
            if (!hasDocumentType) {
                documentInput.value = '';
                documentInput.placeholder = 'Selecione o tipo de pessoa primeiro';
                documentInput.inputMode = 'text';
                documentInput.setCustomValidity('');
                return;
            }
            const pattern = isCompany ? /[A-Z0-9]/i : /\d/;
            applyMask(documentInput, normalizeDocument(documentInput.value), formatDocument, pattern);
            documentInput.placeholder = isCompany ? '00.000.000/0000-00' : '000.000.000-00';
            documentInput.inputMode = isCompany ? 'text' : 'numeric';
            updateDocumentValidity();
        };
        const formatPhone = (value) => {
            const digits = value.replace(/\D/g, '').slice(0, 11);
            if (digits.length <= 2) return digits ? `(${digits}` : '';
            const subscriber = digits.slice(2);
            const split = digits.length === 11 ? 5 : 4;
            return `(${digits.slice(0, 2)}) ${subscriber.slice(0, split)}`
                + (subscriber.length > split ? `-${subscriber.slice(split)}` : '');
        };
        const isValidPhone = (value) => {
            const digits = value.replace(/\D/g, '');
            if (!digits) return true;
            if (!areaCodes.has(digits.slice(0, 2)) || /^(\d)\1+$/.test(digits)) return false;
            const subscriber = digits.slice(2);
            return (digits.length === 10 && /^[2-5]\d{7}$/.test(subscriber))
                || (digits.length === 11 && /^9\d{8}$/.test(subscriber));
        };
        const updatePhoneValidity = () => {
            phoneInput.setCustomValidity(isValidPhone(phoneInput.value)
                ? ''
                : 'Informe um telefone brasileiro válido com DDD.');
        };

        documentInput.addEventListener('input', () => {
            applyMask(documentInput, normalizeDocument(documentInput.value), formatDocument, documentType.value === 'juridica' ? /[A-Z0-9]/i : /\d/);
            updateDocumentValidity();
        });
        documentInput.addEventListener('blur', updateDocumentValidity);
        documentType.addEventListener('change', () => {
            documentInput.value = '';
            updateDocumentMask();
        });
        phoneInput.addEventListener('input', () => {
            applyMask(phoneInput, phoneInput.value.replace(/\D/g, '').slice(0, 11), formatPhone, /\d/);
            updatePhoneValidity();
        });
        phoneInput.addEventListener('blur', updatePhoneValidity);
        updateDocumentMask();
        applyMask(phoneInput, phoneInput.value.replace(/\D/g, '').slice(0, 11), formatPhone, /\d/);
        updatePhoneValidity();

        if (!cepInput || !cepButton || !cepMessage || addressFields.length === 0) return;
        const cepDigits = () => cepInput.value.replace(/\D/g, '');
        const setCepMessage = (message, isError = false, isSuccess = false) => {
            cepMessage.textContent = message;
            cepMessage.classList.toggle('text-red-600', isError);
            cepMessage.classList.toggle('text-green-700', isSuccess);
            cepMessage.classList.toggle('text-gray-500', !isError && !isSuccess);
        };
        const updateCepValidity = () => {
            const cep = cepDigits();
            cepInput.setCustomValidity(!cep || (/^\d{8}$/.test(cep) && cep !== '00000000')
                ? ''
                : 'Informe um CEP válido com 8 dígitos.');
        };
        let previousCep = cepDigits();
        let lookedUpCep = '';
        let lookupTimer = null;
        let lookupController = null;
        let lookupSequence = 0;
        const clearAddress = () => {
            addressFields.forEach((field) => {
                field.value = '';
                field.readOnly = false;
                field.removeAttribute('aria-readonly');
                field.classList.remove('bg-gray-100', 'text-gray-600');
            });
            lookedUpCep = '';
        };
        const lookupCep = async () => {
            const cep = cepDigits();
            window.clearTimeout(lookupTimer);
            updateCepValidity();
            if (!/^\d{8}$/.test(cep) || cep === '00000000') {
                cepInput.reportValidity();
                return;
            }
            if (cep === lookedUpCep) return;
            if (lookupController) lookupController.abort();
            lookupController = new AbortController();
            const controller = lookupController;
            const sequence = ++lookupSequence;
            const payload = new FormData();
            payload.set('acao', 'consultarCep');
            payload.set('cep', cep);
            payload.set('csrfToken', form.elements.namedItem('csrfToken').value);
            payload.set('tabToken', form.elements.namedItem('tabToken').value);
            cepButton.disabled = true;
            setCepMessage('Consultando CEP...');
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: payload,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controller.signal
                });
                const body = await response.text();
                let result;
                try {
                    result = JSON.parse(body);
                } catch {
                    throw new Error('Não foi possível interpretar a resposta da consulta de CEP.');
                }
                if (!response.ok) throw new Error(result.message || 'Não foi possível consultar o CEP.');
                if (sequence !== lookupSequence || cepDigits() !== cep) return;
                addressFields.forEach((field) => {
                    const value = result[field.dataset.financeAddress];
                    field.value = typeof value === 'string' ? value : '';
                    if (field.value !== '') {
                        field.readOnly = true;
                        field.setAttribute('aria-readonly', 'true');
                        field.classList.add('bg-gray-100', 'text-gray-600');
                    }
                });
                lookedUpCep = cep;
                setCepMessage('Endereço preenchido pela consulta de CEP. Altere o CEP para liberar os campos.', false, true);
            } catch (error) {
                if (error.name !== 'AbortError' && sequence === lookupSequence) {
                    setCepMessage(error.message || 'Falha ao consultar o CEP. Tente novamente.', true);
                }
            } finally {
                if (sequence === lookupSequence) {
                    cepButton.disabled = false;
                    lookupController = null;
                }
            }
        };
        cepInput.addEventListener('input', () => {
            const cep = cepDigits().slice(0, 8);
            cepInput.value = cep.length > 5 ? `${cep.slice(0, 5)}-${cep.slice(5)}` : cep;
            updateCepValidity();
            if (cep !== previousCep) {
                if (lookupController) lookupController.abort();
                lookupSequence++;
                clearAddress();
                setCepMessage('CEP alterado. O endereço pode ser consultado novamente.');
                previousCep = cep;
            }
            window.clearTimeout(lookupTimer);
            if (/^\d{8}$/.test(cep) && cep !== lookedUpCep) {
                lookupTimer = window.setTimeout(lookupCep, 450);
            }
        });
        cepButton.addEventListener('click', lookupCep);
        cepInput.addEventListener('blur', updateCepValidity);
        cepInput.value = previousCep.length > 5
            ? `${previousCep.slice(0, 5)}-${previousCep.slice(5)}`
            : previousCep;
        updateCepValidity();
    });

    document.querySelectorAll('[data-institution-info-form]').forEach((form) => {
        const cnpjInput = form.querySelector('[data-institution-cnpj]');
        const phoneInput = form.querySelector('[data-institution-phone]');
        const cepInput = form.querySelector('[data-institution-cep]');
        const cepButton = form.querySelector('[data-cep-lookup]');
        const cepMessage = form.querySelector('[data-cep-message]');
        const lockedFieldsInput = form.querySelector('[data-cep-locked-fields]');
        const lookupCompletedInput = form.querySelector('[data-cep-lookup-completed]');
        const addressFieldNames = ['logradouro', 'bairro', 'cidade', 'uf'];
        const areaCodes = new Set([
            '11', '12', '13', '14', '15', '16', '17', '18', '19', '21', '22', '24',
            '27', '28', '31', '32', '33', '34', '35', '37', '38', '41', '42', '43',
            '44', '45', '46', '47', '48', '49', '51', '53', '54', '55', '61', '62',
            '63', '64', '65', '66', '67', '68', '69', '71', '73', '74', '75', '77',
            '79', '81', '82', '83', '84', '85', '86', '87', '88', '89', '91', '92',
            '93', '94', '95', '96', '97', '98', '99'
        ]);
        if (!cnpjInput || !phoneInput || !cepInput || !cepButton || !cepMessage || !lockedFieldsInput || !lookupCompletedInput) return;

        const formatCnpj = (value) => {
            const characters = value.toLocaleUpperCase('pt-BR').replace(/[^A-Z0-9]/g, '').slice(0, 14);
            return characters.slice(0, 2)
                + (characters.length > 2 ? `.${characters.slice(2, 5)}` : '')
                + (characters.length > 5 ? `.${characters.slice(5, 8)}` : '')
                + (characters.length > 8 ? `/${characters.slice(8, 12)}` : '')
                + (characters.length > 12 ? `-${characters.slice(12, 14)}` : '');
        };
        const isValidCnpj = (value) => {
            const cnpj = value.replace(/[^A-Z0-9]/g, '');
            if (!/^[A-Z0-9]{12}\d{2}$/.test(cnpj) || /^([A-Z0-9])\1{13}$/.test(cnpj)) return false;
            const calculateDigit = (base, weights) => {
                const sum = Array.from(base, (character, index) => (character.charCodeAt(0) - 48) * weights[index])
                    .reduce((total, current) => total + current, 0);
                const remainder = sum % 11;
                return remainder < 2 ? 0 : 11 - remainder;
            };
            const first = calculateDigit(cnpj.slice(0, 12), [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
            const second = calculateDigit(cnpj.slice(0, 12) + first, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
            return cnpj.slice(-2) === `${first}${second}`;
        };
        const formatPhone = (value) => {
            const digits = value.replace(/\D/g, '').slice(0, 11);
            if (digits.length <= 2) return digits ? `(${digits}` : '';
            const areaCode = digits.slice(0, 2);
            const subscriber = digits.slice(2);
            const split = digits.length === 11 ? 5 : 4;
            return `(${areaCode}) ${subscriber.slice(0, split)}${subscriber.length > split ? `-${subscriber.slice(split)}` : ''}`;
        };
        const isValidPhone = (value) => {
            const digits = value.replace(/\D/g, '');
            if (!digits) return true;
            if (!areaCodes.has(digits.slice(0, 2)) || /^(\d)\1+$/.test(digits)) return false;
            const subscriber = digits.slice(2);
            return (digits.length === 10 && /^[2-5]\d{7}$/.test(subscriber))
                || (digits.length === 11 && /^9\d{8}$/.test(subscriber));
        };
        const updateCnpjValidity = () => {
            const empty = cnpjInput.value === '';
            cnpjInput.setCustomValidity(empty || isValidCnpj(cnpjInput.value) ? '' : 'Informe um CNPJ válido com 14 caracteres.');
        };
        const updatePhoneValidity = () => {
            phoneInput.setCustomValidity(isValidPhone(phoneInput.value) ? '' : 'Informe um telefone brasileiro válido com DDD.');
        };
        const digitsFromCep = () => cepInput.value.replace(/\D/g, '');
        const setCepMessage = (text, isError = false) => {
            cepMessage.textContent = text;
            cepMessage.classList.toggle('text-red-600', isError);
            cepMessage.classList.toggle('text-gray-500', !isError);
            cepMessage.classList.toggle('text-green-700', !isError && text.startsWith('Endereço preenchido'));
        };
        const updateCepValidity = () => {
            const digits = digitsFromCep();
            cepInput.setCustomValidity(!digits || (/^\d{8}$/.test(digits) && digits !== '00000000')
                ? ''
                : 'Informe um CEP válido com 8 dígitos.');
        };
        const getLockedFields = () => {
            try {
                const fields = JSON.parse(lockedFieldsInput.value);
                return Array.isArray(fields) ? fields.filter((field) => addressFieldNames.includes(field)) : [];
            } catch {
                return [];
            }
        };
        let lockedFields = getLockedFields();
        let lastCepValue = digitsFromCep();
        let lastLookupCep = lockedFields.length > 0 ? lastCepValue : '';
        let lookupTimer = null;
        let lookupController = null;
        let lookupSequence = 0;

        const clearAddressForCepChange = () => {
            addressFieldNames.forEach((fieldName) => {
                const field = form.elements.namedItem(fieldName);
                field.value = '';
                field.readOnly = false;
                field.removeAttribute('aria-readonly');
                field.removeAttribute('data-cep-autofilled');
                field.classList.remove('bg-gray-100', 'text-gray-600');
            });
            lockedFields = [];
            lockedFieldsInput.value = '[]';
            lookupCompletedInput.value = '0';
            lastLookupCep = '';
            setCepMessage('CEP alterado. Faça uma nova consulta ou preencha o endereço manualmente.');
        };

        const lookupAddress = async () => {
            const cep = digitsFromCep();
            window.clearTimeout(lookupTimer);
            updateCepValidity();
            if (!/^\d{8}$/.test(cep) || cep === '00000000') {
                cepInput.reportValidity();
                return;
            }
            if (cep === lastLookupCep) return;

            if (lookupController) lookupController.abort();
            lookupController = new AbortController();
            const controller = lookupController;
            const sequence = ++lookupSequence;
            const payload = new FormData();
            payload.set('acao', 'consultarCep');
            payload.set('cep', cep);
            payload.set('csrfToken', form.elements.namedItem('csrfToken').value);
            payload.set('tabToken', form.elements.namedItem('tabToken').value);
            cepButton.disabled = true;
            setCepMessage('Consultando CEP...');

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: payload,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controller.signal
                });
                const body = await response.text();
                let result;
                try {
                    result = JSON.parse(body);
                } catch {
                    throw new Error('Não foi possível interpretar a resposta da consulta de CEP.');
                }
                if (!response.ok) throw new Error(result.message || 'Não foi possível consultar o CEP.');
                if (sequence !== lookupSequence || digitsFromCep() !== cep) return;

                addressFieldNames.forEach((fieldName) => {
                    const field = form.elements.namedItem(fieldName);
                    field.value = result[fieldName] || '';
                });
                lockedFields = Array.isArray(result.lockedFields)
                    ? result.lockedFields.filter((field) => addressFieldNames.includes(field))
                    : [];
                lockedFields.forEach((fieldName) => {
                    const field = form.elements.namedItem(fieldName);
                    field.readOnly = true;
                    field.setAttribute('aria-readonly', 'true');
                    field.setAttribute('data-cep-autofilled', 'true');
                    field.classList.add('bg-gray-100', 'text-gray-600');
                });
                lockedFieldsInput.value = JSON.stringify(lockedFields);
                lookupCompletedInput.value = '1';
                lastLookupCep = cep;
                lastCepValue = cep;
                setCepMessage(lockedFields.length
                    ? 'Endereço preenchido pela consulta de CEP. Altere o CEP para liberar os campos.'
                    : 'CEP encontrado, mas o serviço não retornou os campos de endereço. Preencha-os manualmente.');
            } catch (error) {
                if (error.name !== 'AbortError' && sequence === lookupSequence) {
                    lookupCompletedInput.value = '0';
                    setCepMessage(error.message || 'Falha ao consultar o CEP. Tente novamente.', true);
                }
            } finally {
                if (sequence === lookupSequence) {
                    cepButton.disabled = false;
                    lookupController = null;
                }
            }
        };

        cnpjInput.addEventListener('input', () => {
            const cursorPosition = cnpjInput.selectionStart;
            const beforeCursor = cnpjInput.value.slice(0, cursorPosition).replace(/[^A-Z0-9]/gi, '').length;
            cnpjInput.value = formatCnpj(cnpjInput.value);
            let nextCursorPosition = 0;
            let charactersSeen = 0;
            while (nextCursorPosition < cnpjInput.value.length && charactersSeen < beforeCursor) {
                if (/[A-Z0-9]/i.test(cnpjInput.value[nextCursorPosition])) charactersSeen++;
                nextCursorPosition++;
            }
            cnpjInput.setSelectionRange(nextCursorPosition, nextCursorPosition);
            updateCnpjValidity();
        });
        phoneInput.addEventListener('input', () => {
            phoneInput.value = formatPhone(phoneInput.value);
            updatePhoneValidity();
        });
        cepInput.addEventListener('input', () => {
            const currentCep = digitsFromCep().slice(0, 8);
            cepInput.value = currentCep.length > 5
                ? `${currentCep.slice(0, 5)}-${currentCep.slice(5)}`
                : currentCep;
            updateCepValidity();
            if (currentCep !== lastCepValue) {
                if (lookupController) lookupController.abort();
                lookupSequence++;
                clearAddressForCepChange();
                lastCepValue = currentCep;
            }
            window.clearTimeout(lookupTimer);
            if (/^\d{8}$/.test(currentCep) && currentCep !== lastLookupCep) {
                lookupTimer = window.setTimeout(lookupAddress, 450);
            }
        });
        cepButton.addEventListener('click', lookupAddress);
        cnpjInput.addEventListener('blur', updateCnpjValidity);
        phoneInput.addEventListener('blur', updatePhoneValidity);
        updateCnpjValidity();
        updatePhoneValidity();
        updateCepValidity();
    });

    document.querySelectorAll('form[data-password-policy-form]').forEach((form) => {
        const passwordInput = form.querySelector('[data-password-policy-input]');
        const confirmationInput = form.querySelector('[data-password-confirm-input]');
        if (!passwordInput) return;

        const passwordLabel = passwordInput.closest('label');
        const rules = [
            ['length', 'Pelo menos 8 caracteres', (value) => Array.from(value).length >= 8],
            ['uppercase', 'Uma letra maiúscula', (value) => /\p{Lu}/u.test(value)],
            ['lowercase', 'Uma letra minúscula', (value) => /\p{Ll}/u.test(value)],
            ['number', 'Um número', (value) => /\p{N}/u.test(value)],
            ['special', 'Um caractere especial', (value) => /[\p{P}\p{S}]/u.test(value)]
        ];
        const feedback = document.createElement('ul');
        feedback.className = 'mt-2 space-y-1 text-xs text-gray-500';
        feedback.setAttribute('aria-live', 'polite');
        feedback.setAttribute('aria-label', 'Requisitos da senha');
        rules.forEach(([key, description]) => {
            const item = document.createElement('li');
            item.dataset.passwordRule = key;
            item.textContent = `○ ${description}`;
            feedback.append(item);
        });
        passwordLabel?.append(feedback);

        let confirmationFeedback = null;
        if (confirmationInput) {
            confirmationFeedback = document.createElement('p');
            confirmationFeedback.className = 'mt-1 hidden text-xs';
            confirmationFeedback.setAttribute('aria-live', 'polite');
            confirmationInput.closest('label')?.append(confirmationFeedback);
        }

        const validatePasswordPolicy = () => {
            const value = passwordInput.value;
            const isOptionalEmpty = !passwordInput.required && value === '';
            let policyIsValid = true;
            rules.forEach(([key, description, passes]) => {
                const item = feedback.querySelector(`[data-password-rule="${key}"]`);
                const valid = isOptionalEmpty || passes(value);
                policyIsValid = policyIsValid && valid;
                item.textContent = `${valid && !isOptionalEmpty ? '✓' : '○'} ${description}`;
                item.classList.toggle('text-green-700', valid && !isOptionalEmpty);
                item.classList.toggle('text-red-600', !valid && value !== '');
            });
            passwordInput.setCustomValidity(
                value !== '' && !policyIsValid
                    ? 'A senha deve atender a todos os requisitos listados.'
                    : ''
            );

            if (confirmationInput && confirmationFeedback) {
                const passwordEntered = value !== '';
                confirmationInput.required = passwordInput.required || passwordEntered;
                const shouldCompare = passwordEntered && confirmationInput.value !== '';
                const matches = !shouldCompare || value === confirmationInput.value;
                confirmationInput.setCustomValidity(matches ? '' : 'A confirmação não corresponde à nova senha.');
                confirmationInput.setAttribute('aria-invalid', String(!matches));
                confirmationFeedback.textContent = !shouldCompare
                    ? ''
                    : matches ? 'As senhas coincidem.' : 'A confirmação não corresponde à senha.';
                confirmationFeedback.classList.toggle('hidden', !shouldCompare);
                confirmationFeedback.classList.toggle('text-green-700', shouldCompare && matches);
                confirmationFeedback.classList.toggle('text-red-600', shouldCompare && !matches);
            }
        };

        passwordInput.addEventListener('input', validatePasswordPolicy);
        confirmationInput?.addEventListener('input', validatePasswordPolicy);
        form.addEventListener('reset', () => window.setTimeout(validatePasswordPolicy));
        validatePasswordPolicy();
    });

    const forcedPasswordModal = document.querySelector('[data-forced-password-modal]');
    if (forcedPasswordModal) {
        forcedPasswordModal.querySelector('input[name="senhaAtual"]')?.focus();
    }

    document.addEventListener('click', (event) => {
        const modalToggle = event.target.closest('[data-modal-toggle]');
        if (modalToggle) {
            const modal = document.getElementById(modalToggle.dataset.modalToggle);
            if (modal) modal.classList.toggle('hidden');
        }

        const sidebarToggle = event.target.closest('[data-sidebar-toggle]');
        if (sidebarToggle) {
            const folder = sidebarToggle.closest('[data-sidebar-folder]');
            const menu = folder?.querySelector('nav');
            const icon = sidebarToggle.querySelector('i[id]');
            if (menu && icon) {
                const isHidden = menu.classList.toggle('hidden');
                menu.classList.toggle('flex', !isHidden);
                icon.classList.toggle('ph-plus-square', isHidden);
                icon.classList.toggle('ph-minus-square', !isHidden);
                sidebarToggle.setAttribute('aria-expanded', String(!isHidden));
            }
        }

        const permissionDrawerToggle = event.target.closest('[data-permission-drawer-toggle]');
        if (permissionDrawerToggle) {
            const drawer = document.getElementById(permissionDrawerToggle.getAttribute('aria-controls'));
            if (drawer) {
                const expanded = permissionDrawerToggle.getAttribute('aria-expanded') !== 'true';
                drawer.hidden = !expanded;
                permissionDrawerToggle.setAttribute('aria-expanded', String(expanded));
                permissionDrawerToggle.querySelector('i')?.classList.toggle('rotate-180', expanded);
            }
        }

        const tabOpener = event.target.closest('[data-tab-open]');
        if (tabOpener) {
            const tabs = document.querySelector('[data-page-tabs]');
            const target = tabOpener.dataset.tabOpen;
            const button = tabs?.querySelector(`[data-tab-target="${target}"]`);
            if (button) button.click();
        }

        const toastClose = event.target.closest('[data-toast-close]');
        if (toastClose) {
            dismissToast(toastClose.closest('[data-toast]'));
        }

        const passwordToggle = event.target.closest('[data-password-toggle]');
        if (passwordToggle) {
            const passwordInput = document.getElementById(passwordToggle.dataset.passwordToggle);
            const icon = passwordToggle.querySelector('[data-password-icon]');
            if (passwordInput) {
                const showPassword = passwordInput.type === 'password';
                passwordInput.type = showPassword ? 'text' : 'password';
                passwordToggle.setAttribute('aria-label', showPassword ? 'Ocultar senha' : 'Mostrar senha');
                passwordToggle.setAttribute('aria-pressed', String(showPassword));
                icon?.classList.toggle('ph-eye', !showPassword);
                icon?.classList.toggle('ph-eye-slash', showPassword);
            }
        }
    });

    document.addEventListener('submit', (event) => {
        const institutionForm = event.target.closest('[data-institution-info-form]');
        if (institutionForm) {
            event.preventDefault();
            const message = institutionForm.querySelector('[data-institution-info-message]');
            const submitButton = institutionForm.querySelector('button[type="submit"]');
            const showMessage = (text, success) => {
                message.textContent = text;
                message.classList.remove('hidden', 'bg-red-50', 'text-red-700', 'bg-green-50', 'text-green-700');
                message.classList.add(success ? 'bg-green-50' : 'bg-red-50', success ? 'text-green-700' : 'text-red-700');
            };

            submitButton.disabled = true;
            fetch(institutionForm.action, {
                method: 'POST',
                body: new FormData(institutionForm),
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(async (response) => {
                    const body = await response.text();
                    let result;
                    try {
                        result = JSON.parse(body);
                    } catch {
                        throw new Error(body || 'Não foi possível salvar as informações da instituição.');
                    }
                    if (!response.ok) throw new Error(result.message || 'Não foi possível salvar as informações da instituição.');
                    showMessage(result.message, true);
                    institutionForm.querySelector('[data-cep-lookup-completed]').value = '0';
                })
                .catch((error) => {
                    showMessage(error.message || 'Falha ao salvar as informações da instituição. Tente novamente.', false);
                    if (!(error instanceof Error)) console.error(error);
                })
                .finally(() => {
                    submitButton.disabled = false;
                });
            return;
        }

        const passwordForm = event.target.closest('[data-password-change-form]');
        if (passwordForm) {
            event.preventDefault();
            const message = passwordForm.querySelector('[data-password-change-message]');
            const submitButton = passwordForm.querySelector('button[type="submit"]');
            const newPassword = passwordForm.elements.namedItem('novaSenha').value;
            const confirmation = passwordForm.elements.namedItem('confirmarSenha').value;
            const showMessage = (text, success) => {
                message.textContent = text;
                message.classList.remove('hidden', 'bg-red-50', 'text-red-700', 'bg-green-50', 'text-green-700');
                message.classList.add(success ? 'bg-green-50' : 'bg-red-50', success ? 'text-green-700' : 'text-red-700');
            };

            if (newPassword !== confirmation) {
                showMessage('A confirmação não corresponde à nova senha.', false);
                return;
            }

            submitButton.disabled = true;
            fetch(passwordForm.action, {
                method: 'POST',
                body: new FormData(passwordForm),
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(async (response) => {
                    const result = await response.json();
                    if (!response.ok) throw new Error(result.message || 'Não foi possível alterar a senha.');
                    passwordForm.reset();
                    if (passwordForm.hasAttribute('data-forced-password-change')) {
                        window.location.reload();
                        return;
                    }
                    showMessage(result.message, true);
                })
                .catch((error) => {
                    showMessage(error.message || 'Falha ao alterar a senha. Tente novamente.', false);
                    if (!(error instanceof Error)) console.error(error);
                })
                .finally(() => {
                    submitButton.disabled = false;
                });
            return;
        }

        const form = event.target.closest('form[data-confirm]');
        if (form && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });

    const countdown = document.querySelector('[data-session-countdown]');
    if (countdown) {
        let expiresAt = Number(countdown.dataset.expiresAt);
        let lastRefresh = Date.now();
        let refreshInProgress = false;

        const renderCountdown = () => {
            const remainingSeconds = Math.max(0, expiresAt - Math.floor(Date.now() / 1000));
            const minutes = Math.floor(remainingSeconds / 60);
            const seconds = remainingSeconds % 60;
            countdown.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
            if (remainingSeconds === 0) {
                window.location.assign(countdown.dataset.loginUrl);
            }
        };

        const refreshSession = () => {
            if (refreshInProgress || Date.now() - lastRefresh < 60000) return;
            lastRefresh = Date.now();
            refreshInProgress = true;
            const body = new URLSearchParams({ csrfToken: countdown.dataset.csrf });
            body.set('tabToken', tabToken);
            fetch(countdown.dataset.refreshUrl, {
                method: 'POST',
                body,
                headers: { 'X-Tab-Session': tabToken },
                credentials: 'same-origin'
            })
                .then(async (response) => {
                    const result = await response.json();
                    if (response.status === 401) {
                        window.location.assign(countdown.dataset.loginUrl);
                        return;
                    }
                    if (response.status === 403 && result.mustChangePassword) {
                        window.location.assign(countdown.dataset.passwordUrl);
                        return;
                    }
                    if (!response.ok) throw new Error('Não foi possível renovar a sessão.');
                    expiresAt = result.expiresAt;
                    countdown.dataset.expiresAt = String(expiresAt);
                    renderCountdown();
                })
                .catch((error) => console.error('Falha ao atualizar a sessão:', error))
                .finally(() => {
                    refreshInProgress = false;
                });
        };

        ['pointerdown', 'keydown', 'scroll'].forEach((eventName) => {
            document.addEventListener(eventName, refreshSession, { passive: true });
        });
        renderCountdown();
        window.setInterval(renderCountdown, 1000);
    }

    document.querySelectorAll('[data-page-tabs]').forEach((tabs) => {
        const buttons = Array.from(tabs.querySelectorAll('[data-tab-target]'));
        const panels = {
            pesquisa: document.getElementById('painel-pesquisa'),
            manutencao: document.getElementById('painel-manutencao')
        };

        const activate = (name, updateHash = false) => {
            const selected = panels[name] ? name : 'pesquisa';
            buttons.forEach((button) => {
                const active = button.dataset.tabTarget === selected;
                button.setAttribute('aria-selected', String(active));
                button.tabIndex = active ? 0 : -1;
                button.classList.toggle('border-elo-teal', active);
                button.classList.toggle('text-elo-teal', active);
                button.classList.toggle('border-transparent', !active);
                button.classList.toggle('text-gray-500', !active);
                button.classList.toggle('hover:text-gray-700', !active);
            });
            Object.entries(panels).forEach(([key, panel]) => {
                if (panel) panel.hidden = key !== selected;
            });

            if (updateHash && window.location.hash !== `#${selected}`) {
                window.history.replaceState(null, '', `#${selected}`);
            }
        };

        buttons.forEach((button, index) => {
            button.addEventListener('click', () => {
                activate(button.dataset.tabTarget, true);

                if (button.dataset.tabTarget !== 'pesquisa') return;

                const url = new URL(window.location.href);
                const isEditing = url.searchParams.has('editar') || url.searchParams.has('editarFicha');
                if (!isEditing) return;

                url.searchParams.delete('editar');
                url.searchParams.delete('editarFicha');
                url.searchParams.delete('subaba');
                url.hash = 'pesquisa';
                window.location.assign(url.toString());
            });
            button.addEventListener('keydown', (event) => {
                if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
                event.preventDefault();
                const direction = event.key === 'ArrowRight' ? 1 : -1;
                const next = buttons[(index + direction + buttons.length) % buttons.length];
                activate(next.dataset.tabTarget, true);
                next.focus();
            });
        });

        const hashTab = window.location.hash.slice(1);
        activate(panels[hashTab] ? hashTab : tabs.dataset.initialTab);
    });

    document.querySelectorAll('[data-permission-tab-wrapper]').forEach((wrapper) => {
        const buttons = Array.from(wrapper.querySelectorAll('[data-permission-tab-target]'));
        const panels = Array.from(wrapper.querySelectorAll('[data-permission-tab-panel]'));
        if (buttons.length === 0 || panels.length === 0) return;

        const activate = (name) => {
            const selected = buttons.some((button) => button.dataset.permissionTabTarget === name)
                ? name
                : buttons[0].dataset.permissionTabTarget;
            buttons.forEach((button) => {
                const active = button.dataset.permissionTabTarget === selected;
                button.setAttribute('aria-selected', String(active));
                button.tabIndex = active ? 0 : -1;
                button.classList.toggle('border-elo-teal', active);
                button.classList.toggle('text-elo-teal', active);
                button.classList.toggle('border-transparent', !active);
                button.classList.toggle('text-gray-500', !active);
                button.classList.toggle('hover:text-gray-700', !active);
            });
            panels.forEach((panel) => {
                panel.hidden = panel.dataset.permissionTabPanel !== selected;
            });
        };

        buttons.forEach((button, index) => {
            button.addEventListener('click', () => activate(button.dataset.permissionTabTarget));
            button.addEventListener('keydown', (event) => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                const nextIndex = event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                        ? buttons.length - 1
                        : (index + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
                const next = buttons[nextIndex];
                activate(next.dataset.permissionTabTarget);
                next.focus();
            });
        });

        activate(wrapper.dataset.initialPermissionTab);
    });

    document.querySelectorAll('[data-sidebar]').forEach((sidebar) => {
        const search = sidebar.querySelector('[data-sidebar-search]');
        const emptyMessage = sidebar.querySelector('[data-sidebar-empty]');
        const folders = Array.from(sidebar.querySelectorAll('[data-sidebar-folder]'));
        const initialFolderStates = folders.map((folder) => {
            const menu = folder.querySelector('nav');
            const button = folder.querySelector('[data-sidebar-toggle]');
            const icon = button?.querySelector('i[id]');
            return {
                folder,
                menuHidden: menu?.classList.contains('hidden') ?? true,
                iconClosed: icon?.classList.contains('ph-plus-square') ?? true
            };
        });

        search?.addEventListener('input', () => {
            const term = normalizeSearchText(search.value.trim());
            let visiblePages = 0;

            folders.forEach((folder) => {
                const menu = folder.querySelector('nav');
                const button = folder.querySelector('[data-sidebar-toggle]');
                const icon = button?.querySelector('i[id]');
                const links = Array.from(menu?.querySelectorAll('a') ?? []);
                let visibleInFolder = 0;

                links.forEach((link) => {
                    const matches = !term || normalizeSearchText(link.textContent.trim()).includes(term);
                    link.classList.toggle('hidden', !matches);
                    if (matches) visibleInFolder++;
                });

                visiblePages += visibleInFolder;
                if (term) {
                    const hasMatch = visibleInFolder > 0;
                    folder.classList.toggle('hidden', !hasMatch);
                    menu?.classList.toggle('hidden', !hasMatch);
                    menu?.classList.toggle('flex', hasMatch);
                    icon?.classList.toggle('ph-plus-square', !hasMatch);
                    icon?.classList.toggle('ph-minus-square', hasMatch);
                    button?.setAttribute('aria-expanded', String(hasMatch));
                }
            });

            if (!term) {
                initialFolderStates.forEach(({ folder, menuHidden, iconClosed }) => {
                    const menu = folder.querySelector('nav');
                    const button = folder.querySelector('[data-sidebar-toggle]');
                    const icon = button?.querySelector('i[id]');
                    folder.classList.remove('hidden');
                    menu?.classList.toggle('hidden', menuHidden);
                    menu?.classList.toggle('flex', !menuHidden);
                    icon?.classList.toggle('ph-plus-square', iconClosed);
                    icon?.classList.toggle('ph-minus-square', !iconClosed);
                    button?.setAttribute('aria-expanded', String(!menuHidden));
                });
            }

            if (emptyMessage) emptyMessage.classList.toggle('hidden', !term || visiblePages > 0);
        });

        const backdrop = document.querySelector('[data-sidebar-backdrop]');
        const openTriggers = Array.from(document.querySelectorAll('[data-mobile-sidebar-toggle]'));
        const closeTriggers = Array.from(sidebar.querySelectorAll('[data-mobile-sidebar-close]'));
        const desktopMq = window.matchMedia('(min-width: 1024px)');

        const setMobileSidebarOpen = (open) => {
            const shouldOpen = Boolean(open) && !desktopMq.matches;
            sidebar.dataset.mobileOpen = shouldOpen ? 'true' : 'false';
            sidebar.classList.toggle('translate-x-0', shouldOpen);
            sidebar.classList.toggle('-translate-x-full', !shouldOpen);
            backdrop?.classList.toggle('hidden', !shouldOpen);
            document.body.classList.toggle('mobile-sidebar-open', shouldOpen);
            openTriggers.forEach((btn) => btn.setAttribute('aria-expanded', String(shouldOpen)));
        };

        openTriggers.forEach((btn) => {
            btn.addEventListener('click', () => {
                setMobileSidebarOpen(sidebar.dataset.mobileOpen !== 'true');
            });
        });
        closeTriggers.forEach((btn) => btn.addEventListener('click', () => setMobileSidebarOpen(false)));
        backdrop?.addEventListener('click', () => setMobileSidebarOpen(false));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && sidebar.dataset.mobileOpen === 'true') {
                setMobileSidebarOpen(false);
            }
        });
        if (typeof desktopMq.addEventListener === 'function') {
            desktopMq.addEventListener('change', (event) => {
                if (event.matches) setMobileSidebarOpen(false);
            });
        }

        sidebar.addEventListener('click', (event) => {
            const link = event.target.closest('a');
            if (!link) return;
            if (link.origin === window.location.origin && link.pathname === window.location.pathname) {
                event.preventDefault();
                setMobileSidebarOpen(false);
            }
        });
    });

    document.querySelectorAll('[data-permission-module]').forEach((moduleFieldset) => {
        const selectAll = moduleFieldset.querySelector('[data-module-select-all]');
        const pages = Array.from(moduleFieldset.querySelectorAll('[data-module-page]'));
        if (!selectAll) return;

        const updateSelectAll = () => {
            const checkedCount = pages.filter((page) => page.checked).length;
            selectAll.checked = pages.length > 0 && checkedCount === pages.length;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < pages.length;
        };

        selectAll.addEventListener('change', () => {
            pages.forEach((page) => {
                page.checked = selectAll.checked;
            });
            selectAll.indeterminate = false;
        });
        pages.forEach((page) => page.addEventListener('change', updateSelectAll));
        updateSelectAll();
    });

    document.querySelectorAll('[data-filter-input]').forEach((input) => {
        const target = document.getElementById(input.dataset.filterInput);
        if (!target) return;

        const allRows = Array.from(target.querySelectorAll(':scope > tr'));
        const isEmptyPlaceholderRow = (row) => row.cells.length === 1 && row.cells[0].colSpan > 1;
        const dataRows = allRows.filter((row) => !isEmptyPlaceholderRow(row));
        if (dataRows.length === 0) return;

        const table = target.closest('table');
        const tableContainer = table?.closest('.overflow-x-auto') || table;
        if (!table || !tableContainer) return;

        const columnCount = table.querySelectorAll('thead th').length || dataRows[0].cells.length || 1;
        const noMatchRow = document.createElement('tr');
        noMatchRow.hidden = true;
        const noMatchCell = document.createElement('td');
        noMatchCell.colSpan = columnCount;
        noMatchCell.className = 'px-3 py-8 text-center text-sm text-gray-500';
        noMatchCell.textContent = 'Nenhum registro encontrado para a pesquisa informada.';
        noMatchRow.append(noMatchCell);
        target.append(noMatchRow);

        const pageSizeOptions = [10, 25, 50, 100];
        let pageSize = 10;
        let currentPage = 1;

        const bar = document.createElement('div');
        bar.className = 'mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-3 text-sm';
        bar.setAttribute('data-table-pagination', input.dataset.filterInput);
        bar.setAttribute('data-preserve-case', 'true');

        const leftGroup = document.createElement('div');
        leftGroup.className = 'flex flex-wrap items-center gap-3 text-xs text-gray-600';

        const sizeLabel = document.createElement('label');
        sizeLabel.className = 'inline-flex items-center gap-2';
        const sizePrefix = document.createElement('span');
        sizePrefix.textContent = 'Mostrar';
        const sizeSelect = document.createElement('select');
        sizeSelect.setAttribute('aria-label', 'Registros por página');
        sizeSelect.className = 'rounded border border-gray-300 bg-white px-2 py-1 text-xs text-gray-800 focus:border-elo-teal focus:outline-none focus:ring-1 focus:ring-elo-teal';
        pageSizeOptions.forEach((size) => {
            const option = document.createElement('option');
            option.value = String(size);
            option.textContent = String(size);
            if (size === pageSize) option.selected = true;
            sizeSelect.append(option);
        });
        const sizeSuffix = document.createElement('span');
        sizeSuffix.textContent = 'por página';
        sizeLabel.append(sizePrefix, sizeSelect, sizeSuffix);

        const divider = document.createElement('span');
        divider.className = 'text-gray-300';
        divider.textContent = '|';

        const summary = document.createElement('span');
        leftGroup.append(sizeLabel, divider, summary);

        const nav = document.createElement('nav');
        nav.className = 'flex flex-wrap items-center gap-1.5';
        nav.setAttribute('aria-label', 'Paginação da tabela');

        bar.append(leftGroup, nav);
        tableContainer.insertAdjacentElement('afterend', bar);

        const buildPageList = (page, totalPages) => {
            if (totalPages <= 7) {
                return Array.from({ length: totalPages }, (_, index) => index + 1);
            }
            const pages = [1];
            const start = Math.max(2, page - 1);
            const end = Math.min(totalPages - 1, page + 1);
            if (start > 2) pages.push(null);
            for (let num = start; num <= end; num++) pages.push(num);
            if (end < totalPages - 1) pages.push(null);
            pages.push(totalPages);
            return pages;
        };

        const createNavButton = (label, targetPage, disabled, isCurrent = false) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            if (isCurrent) {
                button.disabled = true;
                button.setAttribute('aria-current', 'page');
                button.className = 'inline-flex min-w-[28px] items-center justify-center rounded border border-elo-teal bg-elo-teal px-2 py-1.5 text-xs font-semibold text-white';
                return button;
            }
            button.disabled = disabled;
            button.className = disabled
                ? 'inline-flex min-w-[28px] cursor-not-allowed items-center justify-center rounded border border-gray-200 bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-400'
                : 'inline-flex min-w-[28px] items-center justify-center rounded border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100';
            if (!disabled) {
                button.addEventListener('click', () => {
                    currentPage = targetPage;
                    render();
                });
            }
            return button;
        };

        const render = () => {
            const term = normalizeSearchText(input.value.trim());
            const filteredRows = term === ''
                ? dataRows
                : dataRows.filter((row) => normalizeSearchText(row.textContent).includes(term));

            const totalFiltered = filteredRows.length;
            const totalPages = Math.max(1, Math.ceil(totalFiltered / pageSize));
            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;

            const startIndex = (currentPage - 1) * pageSize;
            const endIndex = startIndex + pageSize;
            const visibleSet = new Set(filteredRows.slice(startIndex, endIndex));

            dataRows.forEach((row) => {
                row.hidden = !visibleSet.has(row);
            });
            noMatchRow.hidden = totalFiltered > 0;

            if (totalFiltered === 0) {
                summary.textContent = term !== ''
                    ? `0 de ${dataRows.length} registro(s)`
                    : '0 registro(s)';
            } else {
                const startDisplay = startIndex + 1;
                const endDisplay = Math.min(totalFiltered, endIndex);
                summary.textContent = term !== ''
                    ? `Mostrando ${startDisplay}–${endDisplay} de ${totalFiltered} (filtrado de ${dataRows.length})`
                    : `Mostrando ${startDisplay}–${endDisplay} de ${totalFiltered} registro(s)`;
            }

            nav.replaceChildren();
            nav.append(createNavButton('Anterior', currentPage - 1, currentPage <= 1));
            buildPageList(currentPage, totalPages).forEach((pageItem) => {
                if (pageItem === null) {
                    const dots = document.createElement('span');
                    dots.className = 'px-1.5 text-xs text-gray-400';
                    dots.textContent = '…';
                    nav.append(dots);
                } else {
                    nav.append(createNavButton(String(pageItem), pageItem, false, pageItem === currentPage));
                }
            });
            nav.append(createNavButton('Próxima', currentPage + 1, currentPage >= totalPages));
        };

        input.addEventListener('input', () => {
            currentPage = 1;
            render();
        });
        sizeSelect.addEventListener('change', () => {
            const parsed = Number(sizeSelect.value);
            if (pageSizeOptions.includes(parsed)) {
                pageSize = parsed;
                currentPage = 1;
                render();
            }
        });

        render();
    });

    document.querySelectorAll('[data-theme-picker]').forEach((picker) => {
        const updateUrl = picker.dataset.themeUrl || '';
        const csrfToken = picker.dataset.csrf || '';
        const fallbackTabToken = picker.dataset.tabToken || '';
        const statusEl = picker.querySelector('[data-theme-status]');
        const buttons = Array.from(picker.querySelectorAll('[data-theme-choice]'));
        const currentLabels = Array.from(document.querySelectorAll('[data-theme-current-label]'));

        const syncThemeUi = (theme) => {
            document.documentElement.dataset.theme = theme;
            buttons.forEach((btn) => {
                const active = btn.dataset.themeChoice === theme;
                btn.classList.toggle('border-elo-teal', active);
                btn.classList.toggle('bg-elo-teal/5', active);
                btn.classList.toggle('border-gray-200', !active);
                const check = btn.querySelector(`[data-theme-check="${btn.dataset.themeChoice}"]`);
                if (check) check.classList.toggle('hidden', !active);
            });
            currentLabels.forEach((lbl) => {
                lbl.textContent = theme === 'escuro' ? 'Escuro' : 'Claro';
            });
        };

        buttons.forEach((btn) => {
            btn.addEventListener('click', async () => {
                const chosen = btn.dataset.themeChoice;
                if (!['claro', 'escuro'].includes(chosen)) return;
                const previous = document.documentElement.dataset.theme === 'escuro' ? 'escuro' : 'claro';
                syncThemeUi(chosen);
                if (statusEl) {
                    statusEl.textContent = 'Salvando preferência...';
                    statusEl.className = 'mt-4 min-h-[1.25rem] text-xs font-medium text-elo-teal';
                }

                const body = new FormData();
                body.set('csrfToken', csrfToken);
                body.set('tabToken', new URLSearchParams(window.location.search).get('tabToken')
                    || window.sessionStorage.getItem('sistemaEloTabToken') || fallbackTabToken);
                body.set('tema', chosen);

                try {
                    const res = await fetch(updateUrl, {
                        method: 'POST',
                        body,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    const data = await res.json();
                    if (!res.ok || !data.ok) {
                        throw new Error(data.message || 'Não foi possível salvar o tema.');
                    }
                    if (statusEl) {
                        statusEl.textContent = chosen === 'escuro'
                            ? 'Tema escuro salvo para o seu login.'
                            : 'Tema claro salvo para o seu login.';
                    }
                } catch (err) {
                    syncThemeUi(previous);
                    if (statusEl) {
                        statusEl.textContent = err.message || 'Erro ao salvar tema.';
                        statusEl.className = 'mt-4 min-h-[1.25rem] text-xs font-medium text-rose-600';
                    }
                }
            });
        });
    });

    document.querySelectorAll('[data-toast]').forEach((toast) => {
        window.setTimeout(() => dismissToast(toast), 4000);
    });
});

function dismissToast(toast) {
    if (!toast || toast.dataset.dismissed === 'true') return;
    toast.dataset.dismissed = 'true';
    toast.classList.add('opacity-0', '-translate-y-2');
    window.setTimeout(() => toast.remove(), 200);
}
