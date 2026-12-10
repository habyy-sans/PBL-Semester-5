const SELECT_SELECTOR = 'select:not([multiple])';
const ENHANCED_CLASS = 'kop-select-native';
let dropdownId = 0;

function getDropdown(select) {
    return select.closest('.kop-select-dropdown');
}

function getOptionLabel(option) {
    return (option.label || option.textContent || '').trim();
}

function syncDropdown(wrapper) {
    const select = wrapper.querySelector('select');
    const button = wrapper.querySelector('.kop-select-button');
    const label = wrapper.querySelector('.kop-select-label');
    const list = wrapper.querySelector('.kop-select-list');

    if (!select || !button || !label || !list) return;

    const selectedOption = select.options[select.selectedIndex];
    label.textContent = selectedOption ? getOptionLabel(selectedOption) : '';
    button.disabled = select.matches(':disabled');
    if (select.getAttribute('aria-invalid') === 'true') {
        button.setAttribute('aria-invalid', 'true');
    } else {
        button.removeAttribute('aria-invalid');
    }

    list.replaceChildren(...Array.from(select.options, (option, index) => {
        const item = document.createElement('li');
        const optionButton = document.createElement('button');
        const selected = index === select.selectedIndex;
        const groupDisabled = option.parentElement?.tagName === 'OPTGROUP' && option.parentElement.disabled;

        item.setAttribute('role', 'none');
        optionButton.type = 'button';
        optionButton.setAttribute('role', 'option');
        optionButton.setAttribute('aria-selected', selected ? 'true' : 'false');
        optionButton.dataset.optionIndex = String(index);
        optionButton.classList.toggle('is-active', selected);
        optionButton.disabled = option.disabled || groupDisabled;
        optionButton.textContent = getOptionLabel(option);
        item.append(optionButton);

        return item;
    }));
}

function setOpen(wrapper, open, focusSelected = false) {
    wrapper.classList.toggle('is-open', open);
    const button = wrapper.querySelector('.kop-select-button');
    button.setAttribute('aria-expanded', open ? 'true' : 'false');

    if (open && focusSelected) {
        const selected = wrapper.querySelector('[role="option"][aria-selected="true"]:not(:disabled)');
        const firstEnabled = wrapper.querySelector('[role="option"]:not(:disabled)');
        (selected || firstEnabled)?.focus();
    }
}

function closeOpenDropdowns(except = null) {
    document.querySelectorAll('.kop-select-dropdown.is-open').forEach((wrapper) => {
        if (wrapper !== except) setOpen(wrapper, false);
    });
}

function syncButtonStyle(select, button) {
    const style = window.getComputedStyle(select);

    button.style.border = style.border;
    button.style.borderRadius = style.borderRadius;
    button.style.backgroundColor = style.backgroundColor;
    button.style.color = style.color;
    button.style.fontFamily = style.fontFamily;
    button.style.fontSize = style.fontSize;
    button.style.fontWeight = style.fontWeight;
    button.style.lineHeight = style.lineHeight;
    button.style.letterSpacing = style.letterSpacing;
    button.style.paddingTop = style.paddingTop;
    button.style.paddingBottom = style.paddingBottom;
    button.style.paddingLeft = style.paddingLeft;
    button.style.paddingRight = `${Math.max(28, parseFloat(style.paddingRight) + 18)}px`;
    button.style.height = style.height;
    button.style.minHeight = style.minHeight;
    button.style.boxSizing = style.boxSizing;
    button.style.textAlign = 'left';
}

function initializeSelect(select) {
    if (
        select.dataset.kopSelectEnhanced === 'true'
        || select.multiple
        || select.size > 1
        || select.classList.contains('kop-dropdown-native')
        || select.closest('.kop-dropdown')
    ) {
        return;
    }

    const parent = select.parentElement;
    if (!parent) return;

    const selectRect = select.getBoundingClientRect();
    const parentWidth = parent.getBoundingClientRect().width;
    const fillsParent = selectRect.width > 0
        && parentWidth > 0
        && selectRect.width >= parentWidth - 2;

    const wrapper = document.createElement('div');
    wrapper.className = 'kop-dropdown kop-select-dropdown';
    wrapper.style.width = fillsParent || selectRect.width === 0
        ? '100%'
        : `${selectRect.width}px`;
    wrapper.style.flex = window.getComputedStyle(select).flex;
    wrapper.style.alignSelf = window.getComputedStyle(select).alignSelf;
    wrapper.style.margin = window.getComputedStyle(select).margin;

    const listId = `kop-select-list-${++dropdownId}`;
    const button = document.createElement('button');
    const label = document.createElement('span');
    const list = document.createElement('ul');
    const selectLabel = select.getAttribute('aria-label')
        || Array.from(select.labels || [], (item) => item.textContent.trim()).filter(Boolean).join(' ');

    button.type = 'button';
    button.className = `${select.className} kop-dropdown-btn kop-select-button`;
    button.classList.remove('kop-dropdown-native', ENHANCED_CLASS);
    button.setAttribute('role', 'combobox');
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', listId);
    button.setAttribute('aria-label', selectLabel || select.name.replace(/[_-]+/g, ' ') || 'Pilih opsi');
    button.disabled = select.matches(':disabled');

    label.className = 'kop-select-label';
    button.append(label);
    syncButtonStyle(select, button);

    list.id = listId;
    list.className = 'kop-dropdown-list kop-select-list';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', selectLabel || 'Pilihan');

    select.dataset.kopSelectEnhanced = 'true';
    select.classList.add(ENHANCED_CLASS);
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');

    parent.insertBefore(wrapper, select);
    wrapper.append(select, button, list);

    select.addEventListener('change', () => {
        if (select.validity.valid) button.removeAttribute('aria-invalid');
        syncDropdown(wrapper);
    });
    select.addEventListener('invalid', () => {
        button.setAttribute('aria-invalid', 'true');
        button.focus();
    });

    wrapper.addEventListener('focusout', () => {
        window.setTimeout(() => {
            if (!wrapper.contains(document.activeElement)) setOpen(wrapper, false);
        }, 0);
    });

    syncDropdown(wrapper);
}

function initializeSelects(root = document) {
    if (root instanceof HTMLSelectElement) {
        initializeSelect(root);
        return;
    }

    if (root instanceof Element || root instanceof Document) {
        root.querySelectorAll(SELECT_SELECTOR).forEach(initializeSelect);
    }
}

function handleClick(event) {
    if (!(event.target instanceof Element)) return;

    const wrapper = event.target.closest('.kop-select-dropdown');
    if (!wrapper) {
        closeOpenDropdowns();
        return;
    }

    const toggle = event.target.closest('.kop-select-button');
    if (toggle) {
        const shouldOpen = !wrapper.classList.contains('is-open');
        syncDropdown(wrapper);
        closeOpenDropdowns(wrapper);
        setOpen(wrapper, shouldOpen);
        return;
    }

    const option = event.target.closest('[data-option-index]');
    if (!option || option.disabled) return;

    const select = wrapper.querySelector('select');
    const index = Number(option.dataset.optionIndex);
    if (select.selectedIndex !== index) {
        select.selectedIndex = index;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    } else {
        syncDropdown(wrapper);
    }

    setOpen(wrapper, false);
    wrapper.querySelector('.kop-select-button').focus();
}

function handleKeydown(event) {
    const target = event.target;
    if (!(target instanceof Element)) return;

    const wrapper = target.closest('.kop-select-dropdown');
    if (!wrapper) return;

    const isToggle = target.closest('.kop-select-button');
    const options = Array.from(wrapper.querySelectorAll('[role="option"]:not(:disabled)'));
    if (event.key === 'Escape' && wrapper.classList.contains('is-open')) {
        event.preventDefault();
        setOpen(wrapper, false);
        wrapper.querySelector('.kop-select-button').focus();
        return;
    }

    if (isToggle && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
        event.preventDefault();
        closeOpenDropdowns(wrapper);
        setOpen(wrapper, true, true);
        return;
    }

    if (!target.matches('[role="option"]') || options.length === 0) return;

    const currentIndex = options.indexOf(target);
    let nextIndex = currentIndex;
    if (event.key === 'ArrowDown') nextIndex = (currentIndex + 1) % options.length;
    else if (event.key === 'ArrowUp') nextIndex = (currentIndex - 1 + options.length) % options.length;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = options.length - 1;
    else return;

    event.preventDefault();
    options[nextIndex].focus();
}

function handleLabelClick(event) {
    if (!(event.target instanceof Element)) return;

    const label = event.target.closest('label[for]');
    const select = label && document.getElementById(label.htmlFor);
    if (!select || !select.classList.contains(ENHANCED_CLASS)) return;

    event.preventDefault();
    getDropdown(select)?.querySelector('.kop-select-button').focus();
}

function handleFormReset(event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    window.setTimeout(() => {
        form.querySelectorAll('.kop-select-dropdown select').forEach((select) => {
            const wrapper = getDropdown(select);
            if (wrapper) syncDropdown(wrapper);
        });
    }, 0);
}

function observeSelects() {
    const observer = new MutationObserver((records) => {
        records.forEach((record) => {
            if (record.type === 'childList') {
                record.addedNodes.forEach((node) => {
                    if (node instanceof Element) initializeSelects(node);
                });
            }

            const target = record.target;
            const select = target instanceof HTMLSelectElement
                ? target
                : target instanceof Element
                    ? target.closest('select')
                    : null;
            const wrapper = select && getDropdown(select);

            if (wrapper) {
                syncDropdown(wrapper);
            } else if (record.type === 'attributes' && target instanceof Element) {
                initializeSelects(target);
            }
        });
    });

    observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class', 'disabled', 'hidden', 'selected', 'style'],
        childList: true,
        subtree: true,
    });
}

initializeSelects();
observeSelects();
document.addEventListener('click', handleClick);
document.addEventListener('click', handleLabelClick);
document.addEventListener('keydown', handleKeydown);
document.addEventListener('reset', handleFormReset);
document.addEventListener('turbo:load', () => initializeSelects());
document.addEventListener('turbo:frame-load', (event) => initializeSelects(event.target));
