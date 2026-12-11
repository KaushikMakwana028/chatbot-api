<?php defined('BASEPATH') or exit('No direct script access allowed');

$adminBase     = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$audience      = $audience ?? ['active_users' => 0, 'device_tokens' => 0];
$fcmReady      = !empty($fcm_ready);
$announcements = $announcements ?? [];
$activeUsers   = (int) ($audience['active_users'] ?? 0);
$deviceTokens  = (int) ($audience['device_tokens'] ?? 0);
?>

<div class="ax-wrap">
    <div class="ax-head">
        <div class="ax-head-left">
            <div class="ax-head-title">
                <h1>Announcements</h1>
                <p>Broadcast push notifications to all active ChatApp users (<?= number_format($activeUsers) ?> users · <?= number_format($deviceTokens) ?> active devices).</p>
            </div>
        </div>
        <div class="ax-head-actions">
            <span class="ax-status <?= $fcmReady ? 'active' : 'pending' ?>">
                <span class="ax-status-dot"></span>
                <span><?= $fcmReady ? 'FCM Ready' : 'FCM Log Mode (No Service Key)' ?></span>
            </span>
        </div>
    </div>

    <div class="row g-3">
        <!-- Compose Broadcast Card -->
        <div class="col-lg-5">
            <div class="ax-panel mb-0">
                <div class="ax-panel-head">
                    <div class="ax-panel-head-left">
                        <div class="ax-panel-ico"><i class="bi bi-megaphone-fill"></i></div>
                        <h3>New Broadcast</h3>
                    </div>
                    <span class="ax-panel-count"><?= number_format($activeUsers) ?> users</span>
                </div>
                <div class="ax-panel-body">
                    <form method="POST" action="<?= $adminBase ?>/announcements/send" id="announcementForm"
                          onsubmit="return confirmAdminAction(this, 'Send Announcement?', 'This notification will be sent to all <?= $activeUsers ?> active users.', 'Yes, Send Now');">
                        <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">

                        <div class="mb-3">
                            <label for="annTitle" class="ca-form-label">Notification Title</label>
                            <input
                                type="text"
                                id="annTitle"
                                name="title"
                                class="form-control rounded-3"
                                placeholder="e.g. Scheduled Maintenance or New Feature!"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label for="annBody" class="ca-form-label">Message Body</label>
                            <textarea
                                id="annBody"
                                name="body"
                                rows="4"
                                class="form-control rounded-3"
                                placeholder="Write your announcement message for all users..."
                                maxlength="1000"
                                required
                            ></textarea>
                        </div>

                        <button type="submit" class="ca-btn-submit">
                            <i class="bi bi-send-fill"></i>
                            <span>Broadcast to All Users</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- History Panel -->
        <div class="col-lg-7">
            <div class="ax-panel mb-0" data-ax-ajax-panel="1" id="announcementsHistoryPanel">
                <div class="ax-panel-head">
                    <div class="ax-panel-head-left">
                        <div class="ax-panel-ico"><i class="bi bi-clock-history"></i></div>
                        <h3>Broadcast History</h3>
                    </div>
                    <span class="ax-panel-count"><?= count($announcements) ?> sent</span>
                </div>

                <?php if (!empty($announcements)): ?>
                    <div class="p-3 d-flex flex-column gap-3">
                        <?php foreach ($announcements as $a): ?>
                            <div class="card2" style="padding: 16px 18px; border-radius: 16px;">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <h6 class="mb-0 fw-bold"><?= html_escape($a['title']) ?></h6>
                                    <span class="xs mut flex-shrink-0"><?= date('d M Y, h:i A', strtotime($a['created_at'])) ?></span>
                                </div>
                                <p class="small mut mb-2" style="white-space: pre-line;"><?= html_escape($a['body']) ?></p>
                                <div class="d-flex flex-wrap gap-2 xs">
                                    <span class="stat-pill" style="background: var(--tint); color: var(--brand);">
                                        <i class="bi bi-people me-1"></i><?= (int) $a['target_users_count'] ?> users
                                    </span>
                                    <span class="stat-pill" style="background: var(--green-bg); color: var(--green);">
                                        <i class="bi bi-phone me-1"></i><?= (int) $a['devices_sent'] ?>/<?= (int) $a['devices_targeted'] ?> pushes sent
                                    </span>
                                    <span class="mut ms-auto">by <?= html_escape($a['admin_name'] ?: 'Admin') ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="ax-empty">
                        <div class="ax-empty-ico"><i class="bi bi-megaphone"></i></div>
                        <h4>No announcements yet</h4>
                        <p>Your sent announcements will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
