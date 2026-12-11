<?php defined('BASEPATH') or exit('No direct script access allowed');

$adminBase   = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$calls       = $calls ?? [];
$search      = (string) ($search ?? '');
$selType     = (string) ($selected_type ?? '');
$selMode     = (string) ($selected_mode ?? '');
$selStatus   = (string) ($selected_status ?? '');
$totalRows   = (int) ($total_rows ?? count($calls));
$currentPage = (int) ($current_page ?? 1);
$perPage     = (int) ($per_page ?? 15);
$totalPages  = (int) ($total_pages ?? 1);

$formatDuration = function (int $seconds): string {
    if ($seconds <= 0) {
        return '—';
    }
    $hrs  = intdiv($seconds, 3600);
    $mins = intdiv($seconds % 3600, 60);
    $secs = $seconds % 60;
    if ($hrs > 0) {
        return sprintf('%dh %dm %ds', $hrs, $mins, $secs);
    }
    return $mins > 0 ? sprintf('%dm %02ds', $mins, $secs) : sprintf('%ds', $secs);
};
?>

<div class="ax-wrap">
    <!-- Header -->
    <div class="ax-head">
        <div class="ax-head-left">
            <div class="ax-head-title">
                <h1><?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'call log' : 'call logs' ?></h1>
                <p>Monitor 1-to-1 and group audio/video call activity, timestamps, status, and durations.</p>
            </div>
        </div>
        <div class="ax-head-actions">
            <a href="<?= $adminBase ?>/home" class="ax-btn">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
        </div>
    </div>

    <!-- Main AJAX-Powered Call Logs Panel -->
    <div class="ax-panel mb-0" data-ax-ajax-panel="1" id="callLogsPanel">
        <form action="<?= $adminBase ?>/call_logs" method="GET" class="ax-toolbar" data-ajax-search-form="1">
            <div class="ax-search" style="max-width: 340px;">
                <i class="bi bi-search"></i>
                <input
                    type="text"
                    id="callSearchInput"
                    name="search"
                    placeholder="Search caller, receiver or group..."
                    value="<?= html_escape($search) ?>"
                    data-ajax-search="1"
                    autocomplete="off"
                >
                <?php if ($search !== '' || $selType !== '' || $selMode !== '' || $selStatus !== ''): ?>
                    <a href="<?= $adminBase ?>/call_logs" class="text-muted" title="Clear filters"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>

            <div class="d-flex align-items-center gap-2 ms-auto flex-wrap">
                <select name="mode" class="ax-filter-select" data-ajax-filter="1" aria-label="Filter scope">
                    <option value="">All Calls</option>
                    <option value="direct" <?= $selMode === 'direct' ? 'selected' : '' ?>>1-to-1</option>
                    <option value="group" <?= $selMode === 'group' ? 'selected' : '' ?>>Group Calls</option>
                </select>
                <select name="type" class="ax-filter-select" data-ajax-filter="1" aria-label="Filter media type">
                    <option value="">Audio &amp; Video</option>
                    <option value="audio" <?= $selType === 'audio' ? 'selected' : '' ?>>Audio Only</option>
                    <option value="video" <?= $selType === 'video' ? 'selected' : '' ?>>Video Only</option>
                </select>
                <select name="status" class="ax-filter-select" data-ajax-filter="1" aria-label="Filter status">
                    <option value="">All Status</option>
                    <option value="ended" <?= $selStatus === 'ended' ? 'selected' : '' ?>>Ended</option>
                    <option value="accepted" <?= $selStatus === 'accepted' ? 'selected' : '' ?>>Accepted</option>
                    <option value="missed" <?= $selStatus === 'missed' ? 'selected' : '' ?>>Missed</option>
                    <option value="rejected" <?= $selStatus === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    <option value="ringing" <?= $selStatus === 'ringing' ? 'selected' : '' ?>>Ringing</option>
                    <option value="active" <?= $selStatus === 'active' ? 'selected' : '' ?>>Active</option>
                </select>
            </div>
        </form>

        <?php if (!empty($calls)): ?>
            <div class="ax-cols" style="grid-template-columns: 1.5fr 1.6fr 120px 155px 100px 115px;">
                <div>Caller</div>
                <div>Receiver / Group</div>
                <div>Call Type</div>
                <div>Time</div>
                <div>Duration</div>
                <div>Status</div>
            </div>

            <?php foreach ($calls as $c):
                $isGroup  = ($c['call_mode'] ?? 'direct') === 'group';
                $isVideo  = ($c['call_type'] ?? 'audio') === 'video';
                $cStatus  = (string) ($c['status'] ?? 'ended');
                $durSec   = (int) ($c['duration_sec'] ?? 0);

                $callerId   = (int) ($c['caller_id'] ?? 0);
                $callerName = $c['caller_name'] ?: ('User #' . $callerId);
                $targetId   = (int) ($c['target_id'] ?? 0);
                $targetName = $c['target_name'] ?: ($isGroup ? 'Group #' . $targetId : 'User #' . $targetId);

                $stClass = 'active';
                if (in_array($cStatus, ['missed', 'rejected', 'cancelled', 'busy'], true)) {
                    $stClass = 'inactive';
                } elseif (in_array($cStatus, ['ringing', 'active'], true)) {
                    $stClass = 'pending';
                }
            ?>
                <div class="ax-row" style="grid-template-columns: 1.5fr 1.6fr 120px 155px 100px 115px;">
                    <!-- Caller -->
                    <div>
                        <a href="<?= $adminBase ?>/users/detail/<?= $callerId ?>" class="ax-who-name" style="color: var(--ink);">
                            <?= html_escape($callerName) ?>
                        </a>
                        <?php if (!empty($c['caller_username'])): ?>
                            <span class="ax-who-sub">@<?= html_escape($c['caller_username']) ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Receiver / Group -->
                    <div>
                        <?php if ($isGroup): ?>
                            <a href="<?= $adminBase ?>/groups/detail/<?= $targetId ?>" class="ax-who-name" style="color: var(--brand);">
                                <i class="bi bi-collection-fill me-1"></i><?= html_escape($targetName) ?>
                            </a>
                            <span class="ax-who-sub">Group Call</span>
                        <?php else: ?>
                            <a href="<?= $adminBase ?>/users/detail/<?= $targetId ?>" class="ax-who-name" style="color: var(--ink);">
                                <?= html_escape($targetName) ?>
                            </a>
                            <?php if (!empty($c['target_username'])): ?>
                                <span class="ax-who-sub">@<?= html_escape($c['target_username']) ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Audio or Video -->
                    <div>
                        <span class="stat-pill" style="background: <?= $isVideo ? 'var(--purple-bg)' : 'var(--tint)' ?>; color: <?= $isVideo ? 'var(--purple)' : 'var(--brand)' ?>;">
                            <i class="bi <?= $isVideo ? 'bi-camera-video-fill' : 'bi-telephone-fill' ?> me-1"></i>
                            <?= $isVideo ? 'Video' : 'Audio' ?>
                        </span>
                    </div>

                    <!-- Time -->
                    <div class="sm mut">
                        <?= date('d M Y, h:i A', strtotime($c['call_time'])) ?>
                    </div>

                    <!-- Duration -->
                    <div class="sm fw-semibold">
                        <?= $formatDuration($durSec) ?>
                    </div>

                    <!-- Status -->
                    <div>
                        <span class="ax-status <?= $stClass ?>">
                            <span class="ax-status-dot"></span>
                            <span><?= ucfirst(html_escape($cStatus)) ?></span>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Pagination Footer -->
            <?php if ($totalPages > 1):
                $qBase = $adminBase . '/call_logs?';
                $qParams = [];
                if ($search !== '') $qParams['search'] = $search;
                if ($selType !== '') $qParams['type'] = $selType;
                if ($selMode !== '') $qParams['mode'] = $selMode;
                if ($selStatus !== '') $qParams['status'] = $selStatus;
                $startItem = (($currentPage - 1) * $perPage) + 1;
                $endItem = min($totalRows, $currentPage * $perPage);
            ?>
                <div class="ax-foot">
                    <span>Showing <strong><?= $startItem ?>–<?= $endItem ?></strong> of <strong><?= number_format($totalRows) ?></strong> calls</span>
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
                <div class="ax-empty-ico"><i class="bi bi-telephone-x"></i></div>
                <h4>No call logs found</h4>
                <p>1-to-1 and group audio/video call records will appear here once calls are placed.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
