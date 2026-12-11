<?php defined('BASEPATH') or exit('No direct script access allowed');

$adminBase = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$admin     = $current_admin ?? [];
?>

<div class="ax-wrap">
    <!-- Header -->
    <div class="ax-head">
        <div class="ax-head-left">
            <div class="ax-head-title">
                <h1>Change Admin Password</h1>
                <p>Update your administrator login password securely (stored using <code>password_hash</code>).</p>
            </div>
        </div>
        <div class="ax-head-actions">
            <a href="<?= $adminBase ?>/home" class="ax-btn">
                <i class="bi bi-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <div class="row g-3">
        <!-- Left Card: Admin Account Info -->
        <div class="col-lg-5">
            <div class="ax-panel mb-0">
                <div class="ax-panel-head">
                    <div class="ax-panel-head-left">
                        <div class="ax-panel-ico"><i class="bi bi-shield-check"></i></div>
                        <h3>Administrator Account</h3>
                    </div>
                    <span class="ax-panel-count">Role = 1</span>
                </div>
                <div class="ax-panel-body">
                    <div class="ax-info-row">
                        <span class="ax-info-label"><i class="bi bi-person"></i> Name</span>
                        <span class="ax-info-val"><?= html_escape($admin['name'] ?? 'Admin') ?></span>
                    </div>
                    <div class="ax-info-row">
                        <span class="ax-info-label"><i class="bi bi-at"></i> Username</span>
                        <span class="ax-info-val">@<?= html_escape($admin['username'] ?? 'admin') ?></span>
                    </div>
                    <div class="ax-info-row">
                        <span class="ax-info-label"><i class="bi bi-envelope"></i> Email</span>
                        <span class="ax-info-val"><?= html_escape($admin['email'] ?? 'admin@gmail.com') ?></span>
                    </div>
                    <div class="ax-info-row">
                        <span class="ax-info-label"><i class="bi bi-key"></i> Hashing</span>
                        <span class="ax-info-val">PHP Bcrypt (`PASSWORD_DEFAULT`)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Card: Change Password Form -->
        <div class="col-lg-7">
            <div class="ax-panel mb-0">
                <div class="ax-panel-head">
                    <div class="ax-panel-head-left">
                        <div class="ax-panel-ico"><i class="bi bi-shield-lock-fill"></i></div>
                        <h3>Update Password</h3>
                    </div>
                </div>
                <div class="ax-panel-body">
                    <form method="POST" action="<?= $adminBase ?>/change_password" id="changePwdForm" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">

                        <div class="mb-3">
                            <label for="current_password" class="ca-form-label">Current Password</label>
                            <div class="ca-input-wrap">
                                <i class="bi bi-lock ca-input-icon"></i>
                                <input
                                    type="password"
                                    id="current_password"
                                    name="current_password"
                                    class="form-control ca-input-ps ca-input-pe"
                                    placeholder="Enter current password"
                                    required
                                >
                                <button type="button" class="ca-eye-btn toggle-pwd" data-target="current_password" aria-label="Show current password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="ca-form-label">New Password</label>
                            <div class="ca-input-wrap">
                                <i class="bi bi-key ca-input-icon"></i>
                                <input
                                    type="password"
                                    id="new_password"
                                    name="new_password"
                                    class="form-control ca-input-ps ca-input-pe"
                                    placeholder="Minimum 6 characters"
                                    minlength="6"
                                    required
                                >
                                <button type="button" class="ca-eye-btn toggle-pwd" data-target="new_password" aria-label="Show new password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="confirm_password" class="ca-form-label">Confirm New Password</label>
                            <div class="ca-input-wrap">
                                <i class="bi bi-check2-circle ca-input-icon"></i>
                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    class="form-control ca-input-ps ca-input-pe"
                                    placeholder="Re-enter new password"
                                    minlength="6"
                                    required
                                >
                                <button type="button" class="ca-eye-btn toggle-pwd" data-target="confirm_password" aria-label="Show confirm password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Live Rule Indicators -->
                        <div class="d-flex flex-wrap gap-3 mb-4 xs mut" id="pwdRuleHints">
                            <span id="ruleLen"><i class="bi bi-circle me-1"></i>At least 6 characters</span>
                            <span id="ruleMatch"><i class="bi bi-circle me-1"></i>Passwords match</span>
                        </div>

                        <button type="submit" class="ca-btn-submit" id="savePwdBtn">
                            <i class="bi bi-shield-check"></i>
                            <span>Update Admin Password</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('changePwdForm');
    const curEl = document.getElementById('current_password');
    const newEl = document.getElementById('new_password');
    const confEl = document.getElementById('confirm_password');
    const ruleLen = document.getElementById('ruleLen');
    const ruleMatch = document.getElementById('ruleMatch');
    const saveBtn = document.getElementById('savePwdBtn');

    // Toggle visibility buttons
    document.querySelectorAll('.toggle-pwd').forEach((btn) => {
        btn.addEventListener('click', function () {
            const target = document.getElementById(this.dataset.target);
            if (!target) return;
            const show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            this.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });

    function updateHints() {
        const vNew = newEl ? newEl.value : '';
        const vConf = confEl ? confEl.value : '';
        const lenOk = vNew.length >= 6;
        const matchOk = vNew.length > 0 && vNew === vConf;

        if (ruleLen) {
            ruleLen.style.color = lenOk ? 'var(--green)' : 'var(--mut)';
            ruleLen.innerHTML = `<i class="bi ${lenOk ? 'bi-check-circle-fill' : 'bi-circle'} me-1"></i>At least 6 characters`;
        }
        if (ruleMatch) {
            ruleMatch.style.color = matchOk ? 'var(--green)' : 'var(--mut)';
            ruleMatch.innerHTML = `<i class="bi ${matchOk ? 'bi-check-circle-fill' : 'bi-circle'} me-1"></i>Passwords match`;
        }
    }

    if (newEl) newEl.addEventListener('input', updateHints);
    if (confEl) confEl.addEventListener('input', updateHints);

    const serverErr = <?= json_encode($form_error ?? '') ?>;
    if (serverErr) {
        Swal.fire({ icon: 'error', title: 'Password Update Failed', text: serverErr });
    }

    if (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (!curEl.value || !newEl.value || !confEl.value) {
                Swal.fire({ icon: 'warning', title: 'Missing Fields', text: 'Please fill in all three password fields.' });
                return;
            }
            if (newEl.value.length < 6) {
                Swal.fire({ icon: 'warning', title: 'Weak Password', text: 'New password must be at least 6 characters.' });
                return;
            }
            if (newEl.value !== confEl.value) {
                Swal.fire({ icon: 'warning', title: 'Mismatch', text: 'New password and confirm password do not match.' });
                return;
            }

            saveBtn.disabled = true;
            const origHtml = saveBtn.innerHTML;
            saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span><span>Updating...</span>';

            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form)
                });
                const data = await res.json();
                if (data && data.status) {
                    form.reset();
                    updateHints();
                    Swal.fire({ icon: 'success', title: 'Updated!', text: data.message || 'Password updated successfully.' });
                } else {
                    Swal.fire({ icon: 'error', title: 'Update Failed', text: (data && data.message) || 'Could not update password.' });
                }
            } catch (err) {
                form.submit();
                return;
            }
            saveBtn.disabled = false;
            saveBtn.innerHTML = origHtml;
        });
    }
})();
</script>
