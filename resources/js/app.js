import Alpine from 'alpinejs';
import '@hotwired/turbo';
import notificationBell from './notifications';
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