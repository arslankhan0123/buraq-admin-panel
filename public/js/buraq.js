// Buraq UI helpers: theme toggle, dropdowns, mobile sidebar, delete confirms.
(function () {
    const root = document.documentElement;

    document.addEventListener('click', function (e) {
        const themeBtn = e.target.closest('[data-theme-toggle]');
        if (themeBtn) {
            const next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            root.setAttribute('data-theme', next);
            localStorage.setItem('buraq-theme-choice', next);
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

/* File inputs: highlight while dragging over, and list what was picked (with image thumbnails). */
(function () {
    function size(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
    function render(input) {
        var box = input.parentNode.querySelector(':scope > .file-picked');
        if (!box) { box = document.createElement('div'); box.className = 'file-picked'; input.insertAdjacentElement('afterend', box); }
        box.innerHTML = '';
        var files = Array.prototype.slice.call(input.files || []);
        files.forEach(function (f, i) {
            var item = document.createElement('div'); item.className = 'file-item';
            var thumb;
            if (f.type.indexOf('image/') === 0) { thumb = document.createElement('img'); thumb.src = URL.createObjectURL(f); thumb.onload = function () { URL.revokeObjectURL(thumb.src); }; }
            else { thumb = document.createElement('span'); thumb.textContent = (f.name.split('.').pop() || 'file').slice(0, 4); }
            thumb.className = 'thumb';
            var meta = document.createElement('div'); meta.className = 'meta';
            var name = document.createElement('strong'); name.textContent = f.name;
            var small = document.createElement('small'); small.textContent = size(f.size);
            meta.appendChild(name); meta.appendChild(small);
            item.appendChild(thumb); item.appendChild(meta);
            if (i === 0) {
                var clear = document.createElement('button'); clear.type = 'button'; clear.className = 'file-clear';
                clear.textContent = files.length > 1 ? 'Clear all' : 'Remove';
                clear.addEventListener('click', function () { input.value = ''; render(input); });
                item.appendChild(clear);
            }
            box.appendChild(item);
        });
    }
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('input[type="file"].input')) render(e.target);
    });
    ['dragenter', 'dragover'].forEach(function (t) {
        document.addEventListener(t, function (e) { if (e.target.matches && e.target.matches('input[type="file"].input')) e.target.classList.add('is-drag'); });
    });
    ['dragleave', 'drop'].forEach(function (t) {
        document.addEventListener(t, function (e) { if (e.target.matches && e.target.matches('input[type="file"].input')) e.target.classList.remove('is-drag'); });
    });
})();

/* A location input that follows a Companies / Sites dropdown: picking a company fills in its address */
(function () {
    function setup(target) {
        var source = document.getElementById(target.dataset.fillFrom);
        if (!source) return;
        var map = {};
        try { map = JSON.parse(target.dataset.fillMap || '{}'); } catch (e) {}
        var auto = !target.value;           // a value the user typed or that came from the server is kept
        target.addEventListener('input', function () { auto = false; });
        function apply() {
            var text = map[source.value] || '';
            if (auto || !target.value) { target.value = text; auto = true; }
        }
        source.addEventListener('change', apply);
        apply();
    }
    document.querySelectorAll('[data-fill-from]').forEach(setup);
})();
