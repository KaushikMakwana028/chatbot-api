<?php defined('BASEPATH') or exit('No direct script access allowed');

$adminBase   = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$reports     = $reports ?? [];
$search      = (string) ($search ?? '');
$selStatus   = (string) ($selected_status ?? '');
$selType     = (string) ($selected_type ?? '');
$totalRows   = (int) ($total_rows ?? count($reports));
$currentPage = (int) ($current_page ?? 1);
$perPage     = (int) ($per_page ?? 10);
$totalPages  = (int) ($total_pages ?? 1);
?>

<div class="ax-wrap">
    <!-- Header -->
    <div class="ax-head">
        <div class="ax-head-left">
            <div class="ax-head-title">
                <h1><?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'report' : 'reports' ?></h1>
                <p>Review reported users and single reported messages. Private chat history stays strictly confidential.</p>
            </div>
        </div>
        <div class="ax-head-actions">
            <a href="<?= $adminBase ?>/users" class="ax-btn">
                <i class="bi bi-people"></i> Manage Users
            </a>
        </div>
    </div>

    <!-- Main AJAX-Powered Reports Panel -->
    <div class="ax-panel mb-0" data-ax-ajax-panel="1" id="reportsListPanel">
        <form action="<?= $adminBase ?>/reports" method="GET" class="ax-toolbar" data-ajax-search-form="1">
            <div class="ax-search" style="max-width: 390px;">
                <i class="bi bi-search"></i>
                <input
                    type="text"
                    id="reportSearchInput"
                    name="search"
                    placeholder="Search user, @username, reason, or message..."
                    value="<?= html_escape($search) ?>"
                    data-ajax-search="1"
                    autocomplete="off"
                >
                <?php if ($search !== '' || $selStatus !== '' || $selType !== ''): ?>
                    <a href="<?= $adminBase ?>/reports" class="text-muted" title="Clear filters"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>

            <div class="d-flex align-items-center gap-2 ms-auto flex-wrap">
                <select name="type" class="ax-filter-select" data-ajax-filter="1" aria-label="Filter report type">
                    <option value="">All Types</option>
                    <option value="user" <?= $selType === 'user' ? 'selected' : '' ?>>User Reports</option>
                    <option value="message" <?= $selType === 'message' ? 'selected' : '' ?>>Message Reports</option>
                </select>
                <select name="status" class="ax-filter-select" data-ajax-filter="1" aria-label="Filter status">
                    <option value="">All Status</option>
                    <option value="pending" <?= $selStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="blocked" <?= $selStatus === 'blocked' ? 'selected' : '' ?>>Blocked</option>
                    <option value="dismissed" <?= $selStatus === 'dismissed' ? 'selected' : '' ?>>Dismissed</option>
                </select>
            </div>
        </form>

        <?php if (!empty($reports)): ?>
            <div class="p-3 p-md-4 d-flex flex-column gap-3">
                <?php foreach ($reports as $r):
                    $rid        = (int) $r['id'];
                    $rType      = ($r['report_type'] ?? 'user') === 'message' ? 'message' : 'user';
                    $rStatus    = $r['status'] ?? 'pending';
                    $repUserId  = (int) ($r['reported_user_id'] ?? 0);
                    $repName    = $r['reported_name'] ?: ('User #' . $repUserId);
                    $reporter   = $r['reporter_name'] ?: ('User #' . (int) $r['reporter_id']);
                    $alreadyBlocked = ((int) ($r['reported_is_blocked'] ?? 0) === 1);

                    $statusClass = 'pending';
                    $statusLabel = 'Pending';
                    if ($rStatus === 'blocked') {
                        $statusClass = 'inactive';
                        $statusLabel = 'User Blocked';
                    } elseif ($rStatus === 'dismissed') {
                        $statusClass = 'active';
                        $statusLabel = 'Dismissed';
                    }
                ?>
                    <div class="card2" style="padding: 18px 20px; border-radius: 18px;">
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="stat-pill" style="background: <?= $rType === 'message' ? 'var(--purple-bg)' : 'var(--tint)' ?>; color: <?= $rType === 'message' ? 'var(--purple)' : 'var(--brand)' ?>;">
                                    <i class="bi <?= $rType === 'message' ? 'bi-chat-square-quote-fill' : 'bi-person-exclamation' ?> me-1"></i>
                                    <?= $rType === 'message' ? 'Message Report' : 'User Report' ?>
                                </span>
                                <span class="ax-status <?= $statusClass ?>">
                                    <span class="ax-status-dot"></span>
                                    <span><?= $statusLabel ?></span>
                                </span>
                                <span class="xs mut">
                                    #RPT-<?= $rid ?> · <?= date('d M Y, h:i A', strtotime($r['created_at'])) ?>
                                </span>
                            </div>

                            <?php if ($rStatus === 'pending'): ?>
                                <div class="d-flex align-items-center gap-2">
                                    <form method="POST" action="<?= $adminBase ?>/reports/dismiss/<?= $rid ?>" class="d-inline"
                                          onsubmit="return confirmAdminAction(this, 'Dismiss Report #<?= $rid ?>?', 'This report will be marked as dismissed without blocking the user.', 'Yes, Dismiss');">
                                        <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">
                                        <button type="submit" class="ax-btn" style="padding: 7px 14px; font-size: 12.5px;">
                                            <i class="bi bi-check2-circle"></i> Dismiss
                                        </button>
                                    </form>

                                    <form method="POST" action="<?= $adminBase ?>/reports/block_user/<?= $rid ?>" class="d-inline"
                                          onsubmit="return confirmAdminAction(this, 'Block <?= addslashes(html_escape($repName)) ?>?', 'This user will immediately be blocked from logging in or using the ChatApp API.', 'Yes, Block User');">
                                        <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">
                                        <button type="submit" class="ax-btn del" style="padding: 7px 14px; font-size: 12.5px;">
                                            <i class="bi bi-slash-circle"></i> Block User
                                        </button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="row g-2 small mb-2">
                            <div class="col-md-4">
                                <span class="mut d-block xs text-uppercase fw-semibold">Reported User</span>
                                <?php if ($repUserId > 0): ?>
                                    <a href="<?= $adminBase ?>/users/detail/<?= $repUserId ?>" class="fw-bold" style="color: var(--brand); text-decoration: none;">
                                        <?= html_escape($repName) ?>
                                        <?= !empty($r['reported_username']) ? ' (@' . html_escape($r['reported_username']) . ')' : '' ?>
                                    </a>
                                    <?php if ($alreadyBlocked): ?>
                                        <span class="badge rounded-pill text-bg-danger ms-1" style="font-size: 10px;">Blocked</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="fw-semibold"><?= html_escape($repName) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4">
                                <span class="mut d-block xs text-uppercase fw-semibold">Reported By</span>
                                <span class="fw-semibold">
                                    <?= html_escape($reporter) ?>
                                    <?= !empty($r['reporter_username']) ? ' (@' . html_escape($r['reporter_username']) . ')' : '' ?>
                                </span>
                            </div>
                            <div class="col-md-4">
                                <span class="mut d-block xs text-uppercase fw-semibold">Reason</span>
                                <span class="fw-semibold" style="color: var(--red);"><?= html_escape($r['reason']) ?></span>
                            </div>
                        </div>

                        <?php if ($rType === 'message'): ?>
                            <div class="mt-2 p-3 rounded-3" style="background: var(--soft); border: 1px dashed var(--line);">
                                <div class="xs fw-bold text-uppercase mb-1" style="color: var(--brand); letter-spacing: .05em;">
                                    <i class="bi bi-shield-lock me-1"></i>Reported Message Only (Private Chat Hidden)
                                </div>
                                <div class="small fw-medium" style="word-break: break-word;">
                                    <?= html_escape($r['message_snapshot'] ?: '[Reported message content unavailable]') ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($r['details'])): ?>
                            <div class="mt-2 xs mut">
                                <strong>Reporter notes:</strong> <?= html_escape($r['details']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination Footer -->
            <?php if ($totalPages > 1):
                $qBase = $adminBase . '/reports?';
                $qParams = [];
                if ($search !== '') $qParams['search'] = $search;
                if ($selStatus !== '') $qParams['status'] = $selStatus;
                if ($selType !== '') $qParams['type'] = $selType;
                $startItem = (($currentPage - 1) * $perPage) + 1;
                $endItem = min($totalRows, $currentPage * $perPage);
            ?>
                <div class="ax-foot">
                    <span>Showing <strong><?= $startItem ?>–<?= $endItem ?></strong> of <strong><?= number_format($totalRows) ?></strong> reports</span>
                    <ul class="pagination">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $qBase . http_build_query(array_merge($qParams, ['page' => max(1, $currentPage - 1)])) ?>">&laquo;</a>
                        </li>
                        <?php for ($p = max(1, $currentPage - 2); $p <= min($totalPages, $currentPage + 2); $p++): ?>
                            <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="<?= $qBase . http_build_query(array_merge($qParams, ['page' => $p])) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $qBase . http_build_query(array_merge($qParams, ['page' => min($totalPages, $currentPage + 1)])) ?>">&raquo;</a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="ax-empty">
                <div class="ax-empty-ico"><i class="bi bi-flag"></i></div>
                <h4>No reports found</h4>
                <p>User and message reports submitted from the mobile app will appear here.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
