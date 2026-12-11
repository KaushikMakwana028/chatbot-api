<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login · ChatApp</title>

    <script>
        try {
            var t = localStorage.getItem('ca-admin-theme') || 'light';
            document.documentElement.dataset.theme = t;
            document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php $this->load->view('admin/partials/theme_styles'); ?>
</head>
<body class="ca-login-body">

    <button type="button" class="ibtn ca-login-theme-btn" id="loginThemeToggle" title="Toggle Dark Mode" aria-label="Toggle Dark Mode">
        <i class="bi bi-moon"></i>
    </button>

    <div class="ca-login-card">
        <div class="ca-login-header">
            <div class="ca-login-badge">
                <i class="bi bi-chat-dots-fill"></i>
            </div>
            <h1>ChatApp Admin</h1>
            <p>Sign in with your administrator credentials</p>
        </div>

        <div class="ca-login-form-wrap">
            <form method="POST" action="<?= html_escape($login_url) ?>" id="adminLoginForm" novalidate>
                <input type="hidden" name="csrf_token" id="csrfTokenInput" value="<?= html_escape($csrf_token) ?>">

                <div class="mb-3">
                    <label for="email" class="ca-form-label">Admin Email or Username</label>
                    <div class="ca-input-wrap">
                        <i class="bi bi-envelope ca-input-icon"></i>
                        <input
                            type="text"
                            id="email"
                            name="email"
                            class="form-control ca-input-ps"
                            placeholder="admin@gmail.com"
                            value="<?= html_escape($email_input ?? '') ?>"
                            required
                            autofocus
                        >
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="ca-form-label">Password</label>
                    <div class="ca-input-wrap">
                        <i class="bi bi-lock ca-input-icon"></i>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control ca-input-ps ca-input-pe"
                            placeholder="Enter admin password"
                            required
                        >
                        <button type="button" class="ca-eye-btn" id="togglePwdBtn" aria-label="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="ca-btn-submit" id="loginSubmitBtn">
                    <i class="bi bi-shield-lock-fill"></i>
                    <span>Sign In to Admin Panel</span>
                </button>
            </form>

            <div class="ca-cred-hint">
                <i class="bi bi-info-circle me-1" style="color: var(--brand);"></i>
                Only accounts with <code>role = 1</code> can access <code>/admin</code>. Chat users (<code>role = 0</code>) are separated automatically.
            </div>
        </div>
    </div>

    <script>
        (function () {
            const btn = document.getElementById('loginThemeToggle');
            const apply = (t) => {
                document.documentElement.dataset.theme = t;
                document.documentElement.setAttribute('data-theme', t);
                try { localStorage.setItem('ca-admin-theme', t); } catch (e) {}
                if (btn) {
                    btn.querySelector('i').className = t === 'dark' ? 'bi bi-sun' : 'bi bi-moon';
                }
            };
            apply(document.documentElement.dataset.theme || 'light');
            if (btn) {
                btn.addEventListener('click', () => {
                    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
                    apply(next);
                });
            }

            const pwd = document.getElementById('password');
            const eye = document.getElementById('togglePwdBtn');
            if (pwd && eye) {
                eye.addEventListener('click', () => {
                    const isPass = pwd.type === 'password';
                    pwd.type = isPass ? 'text' : 'password';
                    eye.querySelector('i').className = isPass ? 'bi bi-eye-slash' : 'bi bi-eye';
                });
            }

            // Show initial server flash messages via SweetAlert2
            const initialSuccess = <?= json_encode($success ?? '') ?>;
            const initialError = <?= json_encode($error ?? '') ?>;
            if (initialSuccess) {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: initialSuccess, showConfirmButton: false, timer: 2500, timerProgressBar: true });
            } else if (initialError) {
                Swal.fire({ icon: 'error', title: 'Sign In Notice', text: initialError, confirmButtonText: 'OK' });
            }

            // Smooth AJAX login with SweetAlert2 feedback
            const form = document.getElementById('adminLoginForm');
            const submitBtn = document.getElementById('loginSubmitBtn');
            const csrfInput = document.getElementById('csrfTokenInput');

            if (form) {
                form.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    submitBtn.disabled = true;
                    const origHtml = submitBtn.innerHTML;
                    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span><span>Signing in...</span>';

                    try {
                        const res = await fetch(form.action, {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            body: new FormData(form)
                        });
                        const data = await res.json();
                        if (data && data.status && data.redirect) {
                            window.location.href = data.redirect;
                            return;
                        }
                        if (data && data.csrf_token && csrfInput) {
                            csrfInput.value = data.csrf_token;
                        }
                        Swal.fire({
                            icon: 'error',
                            title: 'Login Failed',
                            text: (data && data.message) ? data.message : 'Invalid admin email or password.',
                            confirmButtonText: 'Try Again'
                        });
                    } catch (err) {
                        form.submit();
                        return;
                    }
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origHtml;
                });
            }
        })();
    </script>
</body>
</html>
