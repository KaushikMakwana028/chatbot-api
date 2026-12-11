<?php defined('BASEPATH') or exit('No direct script access allowed');

$adminBase   = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$groups      = $groups ?? [];
$search      = (string) ($search ?? '');
$totalRows   = (int) ($total_rows ?? count($groups));
$currentPage = (int) ($current_page ?? 1);
$perPage     = (int) ($per_page ?? 12);
$totalPages  = (int) ($total_pages ?? 1);
?>

<div class="ax-wrap">
    <!-- FilterBook / AXIS Header -->
    <div class="ax-head">
        <div class="ax-head-left">
            <div class="ax-head-title">
                <h1><?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'group' : 'groups' ?></h1>
                <p>Inspect chat groups, view member lists &amp; admin roles, or delete groups cleanly.</p>
            </div>
        </div>
        <div class="ax-head-actions">
            <a href="<?= $adminBase ?>/home" class="ax-btn">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
        </div>
    </div>

    <!-- Main AJAX-Powered Group List -->
    <div class="ax-panel mb-0" data-ax-ajax-panel="1" id="groupsListPanel">
        <form action="<?= $adminBase ?>/groups" method="GET" class="ax-toolbar" data-ajax-search-form="1">
            <div class="ax-search" style="max-width: 440px;">
                <i class="bi bi-search"></i>
                <input
                    type="text"
                    id="groupSearchInput"
                    name="search"
                    placeholder="Search group title, description or creator..."
                    value="<?= html_escape($search) ?>"
                    data-ajax-search="1"
                    autocomplete="off"
                >
                <?php if ($search !== ''): ?>
                    <a href="<?= $adminBase ?>/groups" class="text-muted" title="Clear search"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (!empty($groups)): ?>
            <div class="ax-cols" style="grid-template-columns: 2.3fr 1.3fr 125px 115px 115px 95px;">
                <div>Group</div>
                <div>Created By</div>
                <div>Members</div>
                <div>Messages</div>
                <div>Created</div>
                <div class="text-end">Actions</div>
            </div>

            <?php foreach ($groups as $idx => $g):
                $gid        = (int) $g['id'];
                $activeMem  = (int) ($g['active_members'] ?? 0);
                $pendingMem = (int) ($g['pending_members'] ?? 0);
                $totalMsgs  = (int) ($g['total_messages'] ?? 0);
                $cleanChars = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($g['title'] ?: 'G'));
                $initials   = strtoupper(substr($cleanChars !== '' ? $cleanChars : 'G', 0, 2));
                $iconSrc    = '';
                if (!empty($g['icon'])) {
                    $iconSrc = preg_match('/^https?:\/\//i', $g['icon'])
                        ? $g['icon']
                        : rtrim(base_url(), '/') . '/' . ltrim($g['icon'], '/');
                }
            ?>
                <div class="ax-row" style="grid-template-columns: 2.3fr 1.3fr 125px 115px 115px 95px;">
                    <!-- Group Title & Desc -->
                    <div class="ax-who">
                        <?php if ($iconSrc !== ''): ?>
                            <img src="<?= html_escape($iconSrc) ?>" alt="<?= html_escape($g['title']) ?>" class="av">
                        <?php else: ?>
                            <span class="av a<?= $idx % 5 ?>"><?= html_escape($initials) ?></span>
                        <?php endif; ?>
                        <div class="ax-who-txt">
                            <a href="<?= $adminBase ?>/groups/detail/<?= $gid ?>" class="ax-who-name">
                                <?= html_escape($g['title']) ?>
                            </a>
                            <span class="ax-who-sub"><?= html_escape($g['description'] ?: 'No description') ?></span>
                        </div>
                    </div>

                    <!-- Creator -->
                    <div class="sm">
                        <?php if (!empty($g['creator_name'])): ?>
                            <span class="fw-medium"><?= html_escape($g['creator_name']) ?></span>
                            <?php if (!empty($g['creator_username'])): ?>
                                <span class="d-block xs mut">@<?= html_escape($g['creator_username']) ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="xs mut fst-italic">Unknown creator</span>
                        <?php endif; ?>
                    </div>

                    <!-- Members -->
                    <div>
                        <a href="<?= $adminBase ?>/groups/detail/<?= $gid ?>" class="ax-status active" style="text-decoration: none;">
                            <i class="bi bi-people-fill"></i>
                            <span><?= $activeMem ?> <?= $pendingMem > 0 ? "(+$pendingMem)" : '' ?></span>
                        </a>
                    </div>

                    <!-- Message Count -->
                    <div class="sm mut fw-medium">
                        <i class="bi bi-chat-dots me-1" style="color: var(--brand);"></i><?= number_format($totalMsgs) ?>
                    </div>

                    <!-- Created Date -->
                    <div class="sm mut">
                        <?= date('j M Y', strtotime($g['created_at'])) ?>
                    </div>

                    <!-- Actions -->
                    <div class="ax-acts">
                        <a href="<?= $adminBase ?>/groups/detail/<?= $gid ?>" class="ax-act-btn view" title="View Group &amp; Members">
                            <i class="bi bi-eye"></i>
                        </a>

                        <form method="POST" action="<?= $adminBase ?>/groups/delete/<?= $gid ?>" class="d-inline"
                              onsubmit="return confirmAdminAction(this, 'Delete group &quot;<?= addslashes(html_escape($g['title'])) ?>&quot;?', 'All group memberships, group messages, and group call logs will be permanently deleted.', 'Yes, Delete Group');">
                            <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">
                            <button type="submit" class="ax-act-btn del" title="Delete Group">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Pagination Footer -->
            <?php if ($totalPages > 1):
                $qBase = $adminBase . '/groups?';
                $qParams = $search !== '' ? ['search' => $search] : [];
                $startItem = (($currentPage - 1) * $perPage) + 1;
                $endItem = min($totalRows, $currentPage * $perPage);
            ?>
                <div class="ax-foot">
                    <span>Showing <strong><?= $startItem ?>–<?= $endItem ?></strong> of <strong><?= number_format($totalRows) ?></strong> groups</span>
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
                <div class="ax-empty-ico"><i class="bi bi-collection"></i></div>
                <h4>No groups found</h4>
                <p>Groups created inside the mobile app will appear here.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
