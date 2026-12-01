// Buraq UI helpers: theme toggle, dropdowns, mobile sidebar, delete confirms.
(function () {
    const root = document.documentElement;

    document.addEventListener('click', function (e) {
        const themeBtn = e.target.closest('[data-theme-toggle]');
        if (themeBtn) {
            const next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            root.setAttribute('data-theme', next);
            localStorage.setItem('buraq-theme', next);
            return;
        }

        const dd = e.target.closest('[data-dropdown]');
        document.querySelectorAll('.dropdown.open').forEach(function (el) {
            if (!dd || !dd.parentElement.contains(el)) el.classList.remove('open');
        });
        if (dd) {
            dd.parentElement.querySelector('.dropdown').classList.toggle('open');
            return;
        }

        if (e.target.closest('[data-nav-toggle]') || e.target.classList.contains('overlay')) {
            document.body.classList.toggle('nav-open');
        }
    });

    document.addEventListener('submit', function (e) {
        const msg = e.target.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) e.preventDefault();
    });

    // Password generator for "generate" buttons next to password inputs.
    document.querySelectorAll('[data-generate]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const input = document.getElementById(btn.getAttribute('data-generate'));
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
            const bytes = crypto.getRandomValues(new Uint32Array(12));
            input.value = Array.from(bytes, function (b) { return chars[b % chars.length]; }).join('');
            input.type = 'text';
        });
    });
})();
