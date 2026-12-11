<?php defined('BASEPATH') or exit('No direct script access allowed');

$adminBase   = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$users       = $users ?? [];
$search      = (string) ($search ?? '');
$selStatus   = (string) ($selected_status ?? '');
$totalRows   = (int) ($total_rows ?? count($users));
$currentPage = (int) ($current_page ?? 1);
$perPage     = (int) ($per_page ?? 12);
$totalPages  = (int) ($total_pages ?? 1);
?>

<div class="ax-wrap">
    <!-- FilterBook / AXIS List Header -->
    <div class="ax-head">
        <div class="ax-head-left">
            <div class="ax-head-title">
                <h1><?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'user' : 'users' ?></h1>
                <p>Search registered chat users, view profile details, block or unblock accounts, or delete users.</p>
            </div>
        </div>
        <div class="ax-head-actions">
            <a href="<?= $adminBase ?>/home" class="ax-btn">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
        </div>
    </div>

    <!-- Main AJAX-Powered List Panel -->
    <div class="ax-panel mb-0" data-ax-ajax-panel="1" id="usersListPanel">
        <form action="<?= $adminBase ?>/users" method="GET" class="ax-toolbar" data-ajax-search-form="1">
            <div class="ax-search" style="max-width: 440px;">
                <i class="bi bi-search"></i>
                <input
                    type="text"
                    id="userSearchInput"
                    name="search"
                    placeholder="Search name, @username, email or mobile..."
                    value="<?= html_escape($search) ?>"
                    data-ajax-search="1"
                    autocomplete="off"
                >
                <?php if ($search !== '' || $selStatus !== ''): ?>
                    <a href="<?= $adminBase ?>/users" class="text-muted" title="Clear filters"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>

            <div class="d-flex align-items-center gap-2 ms-auto flex-wrap">
                <select name="status" class="ax-filter-select" data-ajax-filter="1" aria-label="Filter user status">
                    <option value="">All Status</option>
                    <option value="active" <?= $selStatus === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="blocked" <?= $selStatus === 'blocked' ? 'selected' : '' ?>>Blocked</option>
                </select>
            </div>
        </form>

        <?php if (!empty($users)): ?>
            <div class="ax-cols" style="grid-template-columns: 2.2fr 1.2fr 1.3fr 115px 115px 125px;">
                <div>User</div>
                <div>Username</div>
                <div>Contact</div>
                <div>Joined</div>
                <div>Status</div>
                <div class="text-end">Actions</div>
            </div>

            <?php foreach ($users as $idx => $u):
                $uid        = (int) $u['id'];
                $isBlocked  = ((int) $u['is_blocked'] === 1);
                $isOnline   = ((int) $u['is_online'] === 1) && !empty($u['last_seen']) && (time() - strtotime($u['last_seen']) <= 60);
                $cleanChars = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($u['name'] ?: 'U'));
                $initials   = strtoupper(substr($cleanChars !== '' ? $cleanChars : 'U', 0, 2));
                $imgSrc     = '';
                if (!empty($u['profile_image'])) {
                    $imgSrc = preg_match('/^https?:\/\//i', $u['profile_image'])
                        ? $u['profile_image']
                        : rtrim(base_url(), '/') . '/' . ltrim($u['profile_image'], '/');
                }
            ?>
                <div class="ax-row" style="grid-template-columns: 2.2fr 1.2fr 1.3fr 115px 115px 125px;">
                    <!-- Name & Email -->
                    <div class="ax-who">
                        <?php if ($imgSrc !== ''): ?>
                            <img src="<?= html_escape($imgSrc) ?>" alt="<?= html_escape($u['name']) ?>" class="av">
                        <?php else: ?>
                            <span class="av a<?= $idx % 5 ?>"><?= html_escape($initials) ?></span>
                        <?php endif; ?>
                        <div class="ax-who-txt">
                            <a href="<?= $adminBase ?>/users/detail/<?= $uid ?>" class="ax-who-name">
                                <?= html_escape($u['name']) ?>
                                <?php if ($isOnline && !$isBlocked): ?>
                                    <i class="bi bi-circle-fill ms-1" style="font-size: 7px; color: var(--green); vertical-align: middle;" title="Online now"></i>
                                <?php endif; ?>
                            </a>
                            <span class="ax-who-sub"><?= html_escape($u['email'] ?: 'No email') ?></span>
                        </div>
                    </div>

                    <!-- Username -->
                    <div class="sm" style="color: var(--brand); font-weight: 600;">
                        <?= !empty($u['username']) ? '@' . html_escape($u['username']) : '<span class="mut fw-normal">—</span>' ?>
                    </div>

                    <!-- Mobile -->
                    <div class="sm">
                        <?php if (!empty($u['mobile'])): ?>
                            <i class="bi bi-telephone me-1" style="color: var(--brand); font-size: 12px;"></i><?= html_escape($u['mobile']) ?>
                        <?php else: ?>
                            <span class="xs mut fst-italic">No mobile</span>
                        <?php endif; ?>
                    </div>

                    <!-- Joined -->
                    <div class="sm mut">
                        <?= date('j M Y', strtotime($u['created_at'])) ?>
                    </div>

                    <!-- Status -->
                    <div>
                        <span class="ax-status <?= $isBlocked ? 'inactive' : 'active' ?>">
                            <span class="ax-status-dot"></span>
                            <span><?= $isBlocked ? 'Blocked' : 'Active' ?></span>
                        </span>
                    </div>

                    <!-- Actions -->
                    <div class="ax-acts">
                        <a href="<?= $adminBase ?>/users/detail/<?= $uid ?>" class="ax-act-btn view" title="View Profile">
                            <i class="bi bi-eye"></i>
                        </a>

                        <form method="POST" action="<?= $adminBase ?>/users/toggle_block/<?= $uid ?>" class="d-inline"
                              onsubmit="return confirmBlockUser(this, '<?= addslashes(html_escape($u['name'])) ?>', <?= $isBlocked ? 'true' : 'false' ?>);">
                            <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">
                            <button type="submit"
                                    class="ax-act-btn <?= $isBlocked ? 'ok' : 'warn' ?>"
                                    title="<?= $isBlocked ? 'Unblock User' : 'Block User' ?>">
                                <i class="bi <?= $isBlocked ? 'bi-unlock' : 'bi-slash-circle' ?>"></i>
                            </button>
                        </form>

                        <form method="POST" action="<?= $adminBase ?>/users/delete/<?= $uid ?>" class="d-inline"
                              onsubmit="return confirmAdminAction(this, 'Delete <?= addslashes(html_escape($u['name'])) ?>?', 'This will permanently delete the user account and tokens. This action cannot be undone.', 'Yes, Delete');">
                            <input type="hidden" name="csrf_token" value="<?= html_escape($csrf_token) ?>">
                            <button type="submit" class="ax-act-btn del" title="Delete User">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Pagination Footer -->
            <?php if ($totalPages > 1):
                $qBase = $adminBase . '/users?';
                $qParams = [];
                if ($search !== '') $qParams['search'] = $search;
                if ($selStatus !== '') $qParams['status'] = $selStatus;
                $startItem = (($currentPage - 1) * $perPage) + 1;
                $endItem = min($totalRows, $currentPage * $perPage);
            ?>
                <div class="ax-foot">
                    <span>Showing <strong><?= $startItem ?>–<?= $endItem ?></strong> of <strong><?= number_format($totalRows) ?></strong> users</span>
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
                <div class="ax-empty-ico"><i class="bi bi-people"></i></div>
                <h4>No users match your filter</h4>
                <p>Try clearing the search query or changing the status filter.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
