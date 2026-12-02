import Alpine from 'alpinejs';
import notificationBell from './notifications';
import './scroll-autohide';

window.Alpine = Alpine;

Alpine.data('notificationBell', notificationBell);

Alpine.start();

document.addEventListener('change', (event) => {
    const target = event.target;
    if (target instanceof Element && target.matches('[data-auto-submit]')) {
        target.form?.submit();
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.matches('[data-prevent-double-submit]')) {
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
        }
    }
});