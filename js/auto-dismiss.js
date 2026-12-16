document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-auto-dismiss]').forEach((notice) => {
        const delay = Number.parseInt(notice.dataset.autoDismiss || '6000', 10);
        let timer;

        const dismiss = () => {
            notice.style.transition = 'opacity 300ms ease, transform 300ms ease';
            notice.style.opacity = '0';
            notice.style.transform = 'translateY(-4px)';
            window.setTimeout(() => notice.remove(), 320);
        };

        const startTimer = (milliseconds = delay) => {
            window.clearTimeout(timer);
            timer = window.setTimeout(dismiss, milliseconds);
        };

        notice.addEventListener('mouseenter', () => window.clearTimeout(timer));
        notice.addEventListener('mouseleave', () => startTimer(1500));
        notice.addEventListener('focusin', () => window.clearTimeout(timer));
        notice.addEventListener('focusout', () => startTimer(1500));
        notice.querySelector('[data-dismiss]')?.addEventListener('click', () => {
            window.clearTimeout(timer);
            dismiss();
        });

        startTimer();
    });
});
