<?php defined('BASEPATH') or exit('No direct script access allowed');

$adminBase  = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$g          = $group ?? [];
$members    = $members ?? [];
$sum        = $summary ?? [];
$gid        = (int) ($g['id'] ?? 0);
$cleanChars = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($g['title'] ?: 'G'));
$initials   = strtoupper(substr($cleanChars !== '' ? $cleanChars : 'G', 0, 2));
$iconSrc    = '';
if (!empty($g['icon'])) {
    $iconSrc = preg_match('/^https?:\/\//i', $g['icon'])
        ? $g['icon']
        : rtrim(base_url(), '/') . '/' . ltrim($g['icon'], '/');
}
?>

<div class="ax-wrap">
    <!-- FilterBook / AXIS Group Detail Header -->
    <div class="ax-head">
        <div class="ax-head-left">
            <div class="ax-head-avatar">
                <?php if ($iconSrc !== ''): ?>
                    <img src="<?= html_escape($iconSrc) ?>" alt="<?= html_escape($g['title'] ?? '') ?>">
                <?php else: ?>
                    <?= html_escape($initials) ?>
                <?php endif; ?>
            </div>
            <div class="ax-head-title">
                <h1><?= html_escape($g['title'] ?? '') ?></h1>
                <p>
                    #GRP-<?= str_pad((string) $gid, 4, '0', STR_PAD_LEFT) ?>
                    · Created by <strong><?= html_escape($g['creator_name'] ?? 'Unknown') ?></strong>
                    · <?= date('j M Y', strtotime($g['created_at'])) ?>
                </p>
            </div>
        </div>

        <div class="ax-head-actions">
            <a href="<?= $adminBase ?>/groups" class="ax-btn">
                <i class="bi bi-arrow-left"></i> Back to Groups
            </a>

            <form method="POST" action="<?= $adminBase ?>/groups/delete/<?= $gid ?>" class="d-inline"
                  onsubmit="return confirmAdminAction(this, 'Delete group &quot;<?= addslashes(html_escape($g['title'] ?? '')) ?>&quot;?', 'All memberships, group chat history, and group calls will be permanently deleted.', 'Yes, Delete Group');">
                <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">
                <input type="hidden" name="redirect_to" value="list">
                <button type="submit" class="ax-btn del full-mob">
                    <i class="bi bi-trash-fill"></i> Delete Group
                </button>
            </form>
        </div>
    </div>

    <!-- Summary KPI Cards (Counts only — chat content hidden) -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="kpi on">
                <div class="d-flex align-items-center">
                    <span class="ic"><i class="bi bi-people-fill"></i></span>
                    <span class="sm mut">Active members</span>
                </div>
                <div class="v"><span data-to="<?= (int) ($sum['active_members'] ?? 0) ?>"><?= number_format((int) ($sum['active_members'] ?? 0)) ?></span></div>
                <div class="xs"><span>Approved participants</span></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi k4">
                <div class="d-flex align-items-center">
                    <span class="ic"><i class="bi bi-hourglass-split"></i></span>
                    <span class="sm mut">Pending</span>
                </div>
                <div class="v"><span data-to="<?= (int) ($sum['pending_members'] ?? 0) ?>"><?= number_format((int) ($sum['pending_members'] ?? 0)) ?></span></div>
                <div class="xs"><span class="mut">Awaiting group approval</span></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi k3">
                <div class="d-flex align-items-center">
                    <span class="ic"><i class="bi bi-chat-dots-fill"></i></span>
                    <span class="sm mut">Messages count</span>
                </div>
                <div class="v"><span data-to="<?= (int) ($sum['total_messages'] ?? 0) ?>"><?= number_format((int) ($sum['total_messages'] ?? 0)) ?></span></div>
                <div class="xs"><span class="mut">Private messages hidden</span></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi k5">
                <div class="d-flex align-items-center">
                    <span class="ic"><i class="bi bi-camera-video-fill"></i></span>
                    <span class="sm mut">Group calls</span>
                </div>
                <div class="v"><span data-to="<?= (int) ($sum['total_calls'] ?? 0) ?>"><?= number_format((int) ($sum['total_calls'] ?? 0)) ?></span></div>
                <div class="xs"><span class="mut">Voice &amp; video sessions</span></div>
            </div>
        </div>
    </div>

    <!-- Group Info Card -->
    <div class="ax-panel">
        <div class="ax-panel-head">
            <div class="ax-panel-head-left">
                <div class="ax-panel-ico"><i class="bi bi-info-circle"></i></div>
                <h3>Group Information</h3>
            </div>
            <span class="ax-panel-count">ID #<?= $gid ?></span>
        </div>
        <div class="ax-panel-body">
            <div class="ax-info-row">
                <span class="ax-info-label"><i class="bi bi-card-heading"></i> Description</span>
                <span class="ax-info-val"><?= html_escape($g['description'] ?: 'No description provided') ?></span>
            </div>
            <div class="ax-info-row">
                <span class="ax-info-label"><i class="bi bi-person-workspace"></i> Creator</span>
                <span class="ax-info-val">
                    <?php if (!empty($g['created_by'])): ?>
                        <a href="<?= $adminBase ?>/users/detail/<?= (int) $g['created_by'] ?>" style="color: var(--brand); text-decoration: none;">
                            <?= html_escape($g['creator_name'] ?? 'User #' . (int) $g['created_by']) ?>
                            <?= !empty($g['creator_username']) ? ' (@' . html_escape($g['creator_username']) . ')' : '' ?>
                        </a>
                    <?php else: ?>
                        Unknown
                    <?php endif; ?>
                </span>
            </div>
            <div class="ax-info-row">
                <span class="ax-info-label"><i class="bi bi-eye-slash"></i> Privacy Guard</span>
                <span class="ax-info-val" style="color: var(--mut); font-weight: 500;">Private group chat messages are never shown to Admin</span>
            </div>
        </div>
    </div>

    <!-- Group Members Panel -->
    <div class="ax-panel mb-0">
        <div class="ax-panel-head">
            <div class="ax-panel-head-left">
                <div class="ax-panel-ico"><i class="bi bi-people-fill"></i></div>
                <h3>Group Members</h3>
            </div>
            <span class="ax-panel-count"><?= count($members) ?> total</span>
        </div>

        <?php if (!empty($members)): ?>
            <div class="ax-cols" style="grid-template-columns: 2.2fr 1.2fr 115px 115px 125px 70px;">
                <div>Member</div>
                <div>Username</div>
                <div>Group Role</div>
                <div>Membership</div>
                <div>Account Status</div>
                <div class="text-end">View</div>
            </div>

            <?php foreach ($members as $idx => $m):
                $mid        = (int) ($m['user_id'] ?? 0);
                $mName      = $m['name'] ?: ('User #' . $mid);
                $mRole      = ($m['member_role'] ?? 'member') === 'admin' ? 'Admin' : 'Member';
                $mPending   = ($m['member_status'] ?? 'active') === 'pending';
                $uBlocked   = ((int) ($m['is_blocked'] ?? 0) === 1);
                $cleanChars = preg_replace('/[^a-zA-Z0-9]/', '', (string) $mName);
                $initials   = strtoupper(substr($cleanChars !== '' ? $cleanChars : 'M', 0, 2));
                $imgSrc     = '';
                if (!empty($m['profile_image'])) {
                    $imgSrc = preg_match('/^https?:\/\//i', $m['profile_image'])
                        ? $m['profile_image']
                        : rtrim(base_url(), '/') . '/' . ltrim($m['profile_image'], '/');
                }
            ?>
                <div class="ax-row" style="grid-template-columns: 2.2fr 1.2fr 115px 115px 125px 70px;">
                    <div class="ax-who">
                        <?php if ($imgSrc !== ''): ?>
                            <img src="<?= html_escape($imgSrc) ?>" alt="<?= html_escape($mName) ?>" class="av">
                        <?php else: ?>
                            <span class="av a<?= $idx % 5 ?>"><?= html_escape($initials) ?></span>
                        <?php endif; ?>
                        <div class="ax-who-txt">
                            <a href="<?= $adminBase ?>/users/detail/<?= $mid ?>" class="ax-who-name"><?= html_escape($mName) ?></a>
                            <span class="ax-who-sub"><?= html_escape($m['email'] ?: 'No email') ?></span>
                        </div>
                    </div>

                    <div class="sm" style="color: var(--brand); font-weight: 600;">
                        <?= !empty($m['username']) ? '@' . html_escape($m['username']) : '<span class="mut fw-normal">—</span>' ?>
                    </div>

                    <div>
                        <span class="stat-pill" style="background: <?= $mRole === 'Admin' ? 'var(--tint)' : 'var(--soft)' ?>; color: <?= $mRole === 'Admin' ? 'var(--brand)' : 'var(--mut)' ?>;">
                            <?= $mRole ?>
                        </span>
                    </div>

                    <div>
                        <span class="ax-status <?= $mPending ? 'pending' : 'active' ?>">
                            <span class="ax-status-dot"></span>
                            <span><?= $mPending ? 'Pending' : 'Active' ?></span>
                        </span>
                    </div>

                    <div>
                        <span class="ax-status <?= $uBlocked ? 'inactive' : 'active' ?>">
                            <span class="ax-status-dot"></span>
                            <span><?= $uBlocked ? 'Blocked' : 'Active' ?></span>
                        </span>
                    </div>

                    <div class="ax-acts">
                        <a href="<?= $adminBase ?>/users/detail/<?= $mid ?>" class="ax-act-btn view" title="View User Profile">
                            <i class="bi bi-eye"></i>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="ax-empty">
                <div class="ax-empty-ico"><i class="bi bi-people"></i></div>
                <h4>No members in this group</h4>
                <p>No active or pending memberships were found for this group.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
