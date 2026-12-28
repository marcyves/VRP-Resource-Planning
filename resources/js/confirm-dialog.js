// Replaces native confirm() for forms carrying data-confirm-message.
// Falls back to the native prompt when <dialog> is unavailable, so a
// destructive action is never submitted without confirmation.
document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.getElementById('confirm-dialog');
    const message = document.getElementById('confirm-dialog-message');
    let pendingForm = null;

    document.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-confirm-message]');
        if (!form || form.dataset.confirmAccepted === 'true') {
            return;
        }

        event.preventDefault();

        if (!dialog || typeof dialog.showModal !== 'function') {
            if (window.confirm(form.dataset.confirmMessage)) {
                form.dataset.confirmAccepted = 'true';
                form.requestSubmit();
            }
            return;
        }

        pendingForm = form;
        message.textContent = form.dataset.confirmMessage;
        dialog.showModal();
    });

    dialog?.querySelector('[data-confirm-cancel]')?.addEventListener('click', () => {
        pendingForm = null;
        dialog.close();
    });

    dialog?.querySelector('[data-confirm-accept]')?.addEventListener('click', () => {
        const form = pendingForm;
        pendingForm = null;
        dialog.close();
        if (form) {
            form.dataset.confirmAccepted = 'true';
            form.requestSubmit();
        }
    });

    dialog?.addEventListener('cancel', () => {
        pendingForm = null;
    });
});
