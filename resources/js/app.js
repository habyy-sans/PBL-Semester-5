import Alpine from 'alpinejs';
import '@hotwired/turbo';
import notificationBell from './notifications';
import './custom-selects';
import './scroll-autohide';

window.Alpine = Alpine;

Alpine.data('notificationBell', notificationBell);

Alpine.start();

window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        window.location.reload();
    }
});

const updateSidebarActiveState = () => {
    const currentPath = window.location.pathname.replace(/\/+$/, '') || '/';

    document.querySelectorAll('#sidebar .menu-item').forEach((link) => {
        const linkPath = new URL(link.href, window.location.origin).pathname.replace(/\/+$/, '') || '/';
        const isActive = currentPath === linkPath || currentPath.startsWith(`${linkPath}/`);

        link.classList.toggle('active', isActive);
        if (isActive) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }
    });
};

document.addEventListener('turbo:load', updateSidebarActiveState);
document.addEventListener('turbo:frame-load', updateSidebarActiveState);

const loadedModuleUrls = new Set(
    Array.from(document.querySelectorAll('script[type="module"][src]')).map((el) => el.src)
);

const isExecutableInlineScript = (script) => {
    const type = (script.getAttribute('type') || '').trim().toLowerCase();
    return type === '' || type === 'text/javascript' || type === 'application/javascript';
};

const executeInlineScript = (script) => {
    const newScript = document.createElement('script');
    Array.from(script.attributes).forEach((attr) => {
        if (attr.name !== 'data-turbo-eval-before') {
            newScript.setAttribute(attr.name, attr.value);
        }
    });
    newScript.textContent = script.textContent;

    try {
        document.head.appendChild(newScript);
    } catch (error) {
        console.error('Failed to execute Turbo frame script:', error);
    } finally {
        newScript.remove();
    }
};

document.addEventListener('turbo:before-frame-render', (event) => {
    const frame = event.target;
    if (!(frame instanceof Element) || frame.id !== 'role-page') {
        return;
    }

    const defaultRender = event.detail?.render;
    if (typeof defaultRender !== 'function') {
        return;
    }

    event.detail.render = (currentFrame, newFrame) => {
        const preScripts = [];
        const postScripts = [];
        const moduleScripts = [];

        newFrame.querySelectorAll('script').forEach((script) => {
            const type = (script.getAttribute('type') || '').trim().toLowerCase();
            const rawSrc = script.getAttribute('src');

            if (type === 'module' && rawSrc) {
                moduleScripts.push(new URL(rawSrc, window.location.href).href);
            } else if (!rawSrc && isExecutableInlineScript(script)) {
                if (script.hasAttribute('data-turbo-eval-before')) {
                    preScripts.push(script);
                } else {
                    postScripts.push(script);
                }
            }

            script.remove();
        });

        preScripts.forEach(executeInlineScript);

        if (typeof Alpine.destroyTree === 'function') {
            Alpine.destroyTree(currentFrame);
        }

        defaultRender(currentFrame, newFrame);

        postScripts.forEach(executeInlineScript);

        moduleScripts.forEach((src) => {
            if (!loadedModuleUrls.has(src)) {
                loadedModuleUrls.add(src);
                const mod = document.createElement('script');
                mod.type = 'module';
                mod.src = src;
                document.head.appendChild(mod);
            } else if (typeof window.initManagerDashboard === 'function') {
                window.initManagerDashboard();
            }
        });
    };
});

document.addEventListener('click', (event) => {
    const closeTrigger = event.target instanceof Element
        ? event.target.closest('[data-dialog-close]')
        : null;
    if (closeTrigger) {
        const targetDialog = document.getElementById(closeTrigger.dataset.dialogClose);
        if (targetDialog && typeof targetDialog.close === 'function') {
            targetDialog.close();
        }
        return;
    }

    if (event.target instanceof HTMLDialogElement && event.target.open) {
        const rect = event.target.getBoundingClientRect();
        const clickedInside = event.clientX >= rect.left
            && event.clientX <= rect.right
            && event.clientY >= rect.top
            && event.clientY <= rect.bottom;
        if (!clickedInside) {
            event.target.close();
        }
    }
});

document.addEventListener('change', (event) => {
    const target = event.target;
    if (target instanceof Element && target.matches('[data-auto-submit]')) {
        const form = target.form;
        if (form && typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form?.submit();
        }
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (
        form instanceof HTMLFormElement
        && (form.matches('[data-prevent-double-submit]') || form.closest('dialog.admin-confirm-dialog'))
    ) {
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
        }
    }
});