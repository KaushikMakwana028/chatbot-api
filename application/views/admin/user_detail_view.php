<?php defined('BASEPATH') or exit('No direct script access allowed');

$adminBase  = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$u          = $user ?? [];
$sum        = $summary ?? [];
$uid        = (int) ($u['id'] ?? 0);
$isBlocked  = ((int) ($u['is_blocked'] ?? 0) === 1);
$isOnline   = ((int) ($u['is_online'] ?? 0) === 1) && !empty($u['last_seen']) && (time() - strtotime($u['last_seen']) <= 60);
$cleanChars = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($u['name'] ?: 'U'));
$initials   = strtoupper(substr($cleanChars !== '' ? $cleanChars : 'U', 0, 2));
$imgSrc     = '';
if (!empty($u['profile_image'])) {
    $imgSrc = preg_match('/^https?:\/\//i', $u['profile_image'])
        ? $u['profile_image']
        : rtrim(base_url(), '/') . '/' . ltrim($u['profile_image'], '/');
}
?>

<div class="ax-wrap">
    <!-- FilterBook / AXIS Profile Detail Header -->
    <div class="ax-head">
        <div class="ax-head-left">
            <div class="ax-head-avatar round">
                <?php if ($imgSrc !== ''): ?>
                    <img src="<?= html_escape($imgSrc) ?>" alt="<?= html_escape($u['name'] ?? '') ?>">
                <?php else: ?>
                    <?= html_escape($initials) ?>
                <?php endif; ?>
            </div>
            <div class="ax-head-title">
                <h1><?= html_escape($u['name'] ?? '') ?></h1>
                <p>
                    #USR-<?= str_pad((string) $uid, 4, '0', STR_PAD_LEFT) ?>
                    <?php if (!empty($u['username'])): ?>
                        · @<?= html_escape($u['username']) ?>
                    <?php endif; ?>
                    · <span class="ax-status <?= $isBlocked ? 'inactive' : 'active' ?>" style="padding: 2px 9px; font-size: 11px;">
                        <span class="ax-status-dot"></span>
                        <span><?= $isBlocked ? 'Blocked' : ($isOnline ? 'Online' : 'Active') ?></span>
                    </span>
                </p>
            </div>
        </div>

        <div class="ax-head-actions">
            <a href="<?= $adminBase ?>/users" class="ax-btn">
                <i class="bi bi-arrow-left"></i> Back to Users
            </a>

            <form method="POST" action="<?= $adminBase ?>/users/toggle_block/<?= $uid ?>" class="d-inline"
                  onsubmit="return confirmBlockUser(this, '<?= addslashes(html_escape($u['name'] ?? '')) ?>', <?= $isBlocked ? 'true' : 'false' ?>);">
                <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">
                <button type="submit" class="ax-btn <?= $isBlocked ? 'ok' : '' ?>">
                    <i class="bi <?= $isBlocked ? 'bi-unlock-fill' : 'bi-slash-circle' ?>"></i>
                    <span><?= $isBlocked ? 'Unblock User' : 'Block User' ?></span>
                </button>
            </form>

            <form method="POST" action="<?= $adminBase ?>/users/delete/<?= $uid ?>" class="d-inline"
                  onsubmit="return confirmAdminAction(this, 'Delete <?= addslashes(html_escape($u['name'] ?? '')) ?>?', 'All account records and tokens for this user will be permanently deleted.', 'Yes, Delete User');">
                <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">
                <input type="hidden" name="redirect_to" value="list">
                <button type="submit" class="ax-btn del full-mob">
                    <i class="bi bi-trash-fill"></i> Delete User
                </button>
            </form>
        </div>
    </div>

    <!-- Aggregate Counts Only (Privacy Rule: Never Expose Private Chats) -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="kpi on">
                <div class="d-flex align-items-center">
                    <span class="ic"><i class="bi bi-chat-dots-fill"></i></span>
                    <span class="sm mut">Messages sent</span>
                </div>
                <div class="v"><span data-to="<?= (int) ($sum['messages_sent'] ?? 0) ?>"><?= number_format((int) ($sum['messages_sent'] ?? 0)) ?></span></div>
                <div class="xs"><span>Count only (private content hidden)</span></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi k2">
                <div class="d-flex align-items-center">
                    <span class="ic"><i class="bi bi-collection-fill"></i></span>
                    <span class="sm mut">Groups joined</span>
                </div>
                <div class="v"><span data-to="<?= (int) ($sum['groups_joined'] ?? 0) ?>"><?= number_format((int) ($sum['groups_joined'] ?? 0)) ?></span></div>
                <div class="xs"><span class="mut">Active memberships</span></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi k3">
                <div class="d-flex align-items-center">
                    <span class="ic"><i class="bi bi-telephone-fill"></i></span>
                    <span class="sm mut">Total calls</span>
                </div>
                <div class="v"><span data-to="<?= (int) ($sum['calls_total'] ?? 0) ?>"><?= number_format((int) ($sum['calls_total'] ?? 0)) ?></span></div>
                <div class="xs"><span class="mut">1-to-1 calls logged</span></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi k4">
                <div class="d-flex align-items-center">
                    <span class="ic"><i class="bi bi-person-check-fill"></i></span>
                    <span class="sm mut">Connections</span>
                </div>
                <div class="v"><span data-to="<?= (int) ($sum['friends_total'] ?? 0) ?>"><?= number_format((int) ($sum['friends_total'] ?? 0)) ?></span></div>
                <div class="xs"><span class="mut">Accepted friends</span></div>
            </div>
        </div>
    </div>

    <!-- 2-Column Account Details + Moderation Status -->
    <div class="ax-cards-grid">
        <div class="ax-panel mb-0">
            <div class="ax-panel-head">
                <div class="ax-panel-head-left">
                    <div class="ax-panel-ico"><i class="bi bi-person-badge"></i></div>
                    <h3>Profile Information</h3>
                </div>
                <span class="ax-panel-count">Chat User</span>
            </div>
            <div class="ax-panel-body">
                <div class="ax-info-row">
                    <span class="ax-info-label"><i class="bi bi-at"></i> Username</span>
                    <span class="ax-info-val"><?= !empty($u['username']) ? '@' . html_escape($u['username']) : '—' ?></span>
                </div>
                <div class="ax-info-row">
                    <span class="ax-info-label"><i class="bi bi-envelope"></i> Email</span>
                    <span class="ax-info-val"><?= html_escape($u['email'] ?: 'Not provided') ?></span>
                </div>
                <div class="ax-info-row">
                    <span class="ax-info-label"><i class="bi bi-telephone"></i> Mobile</span>
                    <span class="ax-info-val"><?= html_escape($u['mobile'] ?: 'Not provided') ?></span>
                </div>
                <div class="ax-info-row">
                    <span class="ax-info-label"><i class="bi bi-chat-quote"></i> Bio / About</span>
                    <span class="ax-info-val"><?= html_escape($u['about'] ?: '—') ?></span>
                </div>
                <div class="ax-info-row">
                    <span class="ax-info-label"><i class="bi bi-calendar3"></i> Registered</span>
                    <span class="ax-info-val"><?= date('d M Y, h:i A', strtotime($u['created_at'])) ?></span>
                </div>
            </div>
        </div>

        <div class="ax-panel mb-0">
            <div class="ax-panel-head">
                <div class="ax-panel-head-left">
                    <div class="ax-panel-ico"><i class="bi bi-shield-check"></i></div>
                    <h3>Account &amp; Access Status</h3>
                </div>
                <span class="ax-status <?= $isBlocked ? 'inactive' : 'active' ?>">
                    <span class="ax-status-dot"></span><?= $isBlocked ? 'Blocked' : 'Active' ?>
                </span>
            </div>
            <div class="ax-panel-body">
                <div class="ax-info-row">
                    <span class="ax-info-label"><i class="bi bi-broadcast"></i> Presence</span>
                    <span class="ax-info-val"><?= $isOnline ? 'Online right now' : (!empty($u['last_seen']) ? 'Last seen ' . date('d M Y, h:i A', strtotime($u['last_seen'])) : 'Never seen') ?></span>
                </div>
                <div class="ax-info-row">
                    <span class="ax-info-label"><i class="bi bi-lock"></i> API &amp; Login Access</span>
                    <span class="ax-info-val" style="color: <?= $isBlocked ? 'var(--red)' : 'var(--green)' ?>;">
                        <?= $isBlocked ? 'Blocked (Denied on login &amp; API)' : 'Allowed' ?>
                    </span>
                </div>
                <?php if ($isBlocked): ?>
                    <div class="ax-info-row">
                        <span class="ax-info-label"><i class="bi bi-clock-history"></i> Blocked At</span>
                        <span class="ax-info-val"><?= !empty($u['blocked_at']) ? date('d M Y, h:i A', strtotime($u['blocked_at'])) : '—' ?></span>
                    </div>
                    <div class="ax-info-row">
                        <span class="ax-info-label"><i class="bi bi-exclamation-circle"></i> Block Reason</span>
                        <span class="ax-info-val"><?= html_escape($u['block_reason'] ?: 'Blocked by administrator') ?></span>
                    </div>
                <?php endif; ?>
                <div class="ax-info-row">
                    <span class="ax-info-label"><i class="bi bi-eye-slash"></i> Privacy Guard</span>
                    <span class="ax-info-val" style="color: var(--mut); font-weight: 500;">Private 1-to-1 chats are hidden from Admin</span>
                </div>
            </div>
        </div>
    </div>
</div>
