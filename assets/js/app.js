/* Barangay360 — shared UI behaviour */
(function () {
    'use strict';

    // ---------------------------------------------------------
    // Mobile sidebar
    // ---------------------------------------------------------
    const sidebar = document.getElementById('appSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const toggle = document.getElementById('sidebarToggle');

    function openSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('open');
        overlay?.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
    function closeSidebar() {
        if (!sidebar) return;
        sidebar.classList.remove('open');
        overlay?.classList.remove('show');
        document.body.style.overflow = '';
    }

    toggle?.addEventListener('click', function () {
        sidebar?.classList.contains('open') ? closeSidebar() : openSidebar();
    });
    overlay?.addEventListener('click', closeSidebar);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeSidebar();
    });
    window.addEventListener('resize', function () {
        if (window.innerWidth >= 992) {
            closeSidebar();
        }
    });

    // ---------------------------------------------------------
    // Public site mobile menu
    // ---------------------------------------------------------
    const siteMenuToggle = document.getElementById('siteMenuToggle');
    const mobileNav = document.getElementById('mobileNav');
    siteMenuToggle?.addEventListener('click', function () {
        mobileNav?.classList.toggle('show');
        const icon = siteMenuToggle.querySelector('i');
        if (icon) {
            icon.className = mobileNav?.classList.contains('show') ? 'bi bi-x-lg' : 'bi bi-list';
        }
    });
    mobileNav?.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
            mobileNav.classList.remove('show');
            const icon = siteMenuToggle?.querySelector('i');
            if (icon) icon.className = 'bi bi-list';
        });
    });

    // ---------------------------------------------------------
    // Flash messages
    // ---------------------------------------------------------
    document.querySelectorAll('.flash-close').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const flash = btn.closest('.flash');
            if (flash) {
                flash.style.opacity = '0';
                flash.style.transform = 'translateY(-4px)';
                setTimeout(() => flash.remove(), 180);
            }
        });
    });
    document.querySelectorAll('.flash-success, .flash-info').forEach(function (flash) {
        setTimeout(function () {
            if (!document.body.contains(flash)) return;
            flash.style.opacity = '0';
            flash.style.transform = 'translateY(-4px)';
            setTimeout(() => flash.remove(), 200);
        }, 6000);
    });

    // ---------------------------------------------------------
    // Confirmation prompts for destructive actions
    // ---------------------------------------------------------
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        const handler = function (e) {
            const message = el.getAttribute('data-confirm') || 'Are you sure you want to continue?';
            if (!window.confirm(message)) {
                e.preventDefault();
                e.stopImmediatePropagation();
                return false;
            }
        };
        if (el.tagName === 'FORM') {
            el.addEventListener('submit', handler);
        } else {
            el.addEventListener('click', handler);
        }
    });

    // Prevent double submits
    document.querySelectorAll('form[data-loading]').forEach(function (form) {
        form.addEventListener('submit', function () {
            if (form.dataset.submitting === '1') return;
            form.dataset.submitting = '1';
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                const original = submitBtn.innerHTML;
                submitBtn.dataset.originalHtml = original;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Processing…';
            }
            // Re-enable on browser back / bfcache
            setTimeout(function () {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    if (submitBtn.dataset.originalHtml) {
                        submitBtn.innerHTML = submitBtn.dataset.originalHtml;
                    }
                }
                form.dataset.submitting = '0';
            }, 15000);
        });
    });

    // ---------------------------------------------------------
    // Password visibility toggle
    // ---------------------------------------------------------
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.querySelector(btn.getAttribute('data-toggle-password'));
            if (!target) return;
            const isPassword = target.getAttribute('type') === 'password';
            target.setAttribute('type', isPassword ? 'text' : 'password');
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
            btn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
        });
    });

    // ---------------------------------------------------------
    // File upload labels
    // ---------------------------------------------------------
    document.querySelectorAll('[data-file-input]').forEach(function (input) {
        input.addEventListener('change', function () {
            const nameEl = document.querySelector(input.getAttribute('data-file-input'));
            if (!nameEl) return;
            if (input.files && input.files.length) {
                const names = Array.from(input.files).map(f => f.name).join(', ');
                nameEl.textContent = names;
                nameEl.style.color = '#14406b';
                nameEl.style.fontWeight = '600';
            } else {
                nameEl.textContent = nameEl.getAttribute('data-empty') || 'No file selected';
                nameEl.style.color = '';
                nameEl.style.fontWeight = '';
            }
        });
    });

    // Clicking the upload drop area opens the file picker
    document.querySelectorAll('.upload-drop').forEach(function (drop) {
        const input = drop.querySelector('input[type="file"]');
        if (!input) return;
        drop.addEventListener('click', function (e) {
            if (e.target === input) return;
            input.click();
        });
    });

    // ---------------------------------------------------------
    // Bootstrap tooltips
    // ---------------------------------------------------------
    if (window.bootstrap && bootstrap.Tooltip) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            new bootstrap.Tooltip(el);
        });
    }

    // ---------------------------------------------------------
    // Auto-calculate age from date of birth where used
    // ---------------------------------------------------------
    document.querySelectorAll('[data-age-from]').forEach(function (dobInput) {
        const target = document.querySelector(dobInput.getAttribute('data-age-from'));
        if (!target) return;
        const update = function () {
            if (!dobInput.value) { target.value = ''; return; }
            const dob = new Date(dobInput.value + 'T00:00:00');
            if (isNaN(dob.getTime())) { target.value = ''; return; }
            const today = new Date();
            let age = today.getFullYear() - dob.getFullYear();
            const m = today.getMonth() - dob.getMonth();
            if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) age--;
            target.value = age >= 0 ? age : '';
        };
        dobInput.addEventListener('change', update);
        update();
    });

    // ---------------------------------------------------------
    // Copy-to-clipboard
    // ---------------------------------------------------------
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const text = btn.getAttribute('data-copy');
            if (!text) return;
            navigator.clipboard?.writeText(text).then(function () {
                const original = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check2"></i> Copied';
                setTimeout(() => { btn.innerHTML = original; }, 1600);
            });
        });
    });

    // ---------------------------------------------------------
    // Print button
    // ---------------------------------------------------------
    document.querySelectorAll('[data-print]').forEach(function (btn) {
        btn.addEventListener('click', function () { window.print(); });
    });

    // ---------------------------------------------------------
    // Theme toggle (light/dark / system preference)
    // ---------------------------------------------------------
    (function () {
        const html = document.documentElement;
        const themeToggle = document.getElementById('themeToggle');
        const themeIconLight = document.getElementById('themeIconLight');
        const themeIconDark = document.getElementById('themeIconDark');

        if (!themeToggle) return;

        // Check for saved preference or system preference
        const savedTheme = localStorage.getItem('b360-theme');
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

        if (savedTheme) {
            html.setAttribute('data-theme', savedTheme);
            updateIcons(savedTheme);
        } else if (prefersDark) {
            html.setAttribute('data-theme', 'dark');
            updateIcons('dark');
        }

        function updateIcons(theme) {
            if (theme === 'dark') {
                themeIconLight.style.display = 'none';
                themeIconDark.style.display = 'inline';
                html.setAttribute('data-theme', 'dark');
            } else {
                themeIconLight.style.display = 'inline';
                themeIconDark.style.display = 'none';
                html.setAttribute('data-theme', 'light');
            }
        }

        themeToggle.addEventListener('click', function () {
            const current = html.getAttribute('data-theme') || 'light';
            const next = current === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', next);
            localStorage.setItem('b360-theme', next);
            updateIcons(next);
        });
    })();

    // ---------------------------------------------------------
    // Simple table search (client-side, for small tables)
    // ---------------------------------------------------------
    document.querySelectorAll('[data-table-filter]').forEach(function (input) {
        const table = document.querySelector(input.getAttribute('data-table-filter'));
        if (!table) return;
        input.addEventListener('input', function () {
            const term = input.value.toLowerCase().trim();
            table.querySelectorAll('tbody tr').forEach(function (row) {
                if (row.classList.contains('no-filter')) return;
                row.style.display = row.textContent.toLowerCase().includes(term) ? '' : 'none';
            });
        });
    });
})();
