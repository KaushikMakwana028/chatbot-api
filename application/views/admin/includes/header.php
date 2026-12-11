<?php
defined('BASEPATH') or exit('No direct script access allowed');

$active_page = $active_page ?? 'home';
$page_title  = $page_title ?? 'Dashboard';
$admin_base  = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');

$adminName  = $current_admin['name'] ?? 'Admin';
$adminEmail = $current_admin['email'] ?? 'admin@gmail.com';
$cleanChars = preg_replace('/[^a-zA-Z]/', '', (string) $adminName);
$initials   = strtoupper(substr($cleanChars !== '' ? $cleanChars : 'AD', 0, 2));

$navUsersCount   = (int) ($nav_counts['users'] ?? 0);
$navGroupsCount  = (int) ($nav_counts['groups'] ?? 0);
$navPendingReports = (int) ($nav_counts['reports'] ?? 0);

$flashSuccess = (string) $this->session->flashdata('success');
$flashError   = (string) $this->session->flashdata('error');
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= html_escape($page_title) ?> · ChatApp Admin</title>

    <script>
        try {
            var t = localStorage.getItem('ca-admin-theme') || 'light';
            document.documentElement.dataset.theme = t;
            document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    </script>

    <!-- Poppins + Bootstrap 5 + Bootstrap Icons + SweetAlert2 -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php $this->load->view('admin/partials/theme_styles'); ?>
</head>
<body>
    <div class="app">
        <div class="ov" id="ov"></div>

        <!-- ========== Floating Rounded Sidebar ========== -->
        <aside class="side" id="side" aria-label="Primary Navigation">
            <a href="<?= $admin_base ?>/home" class="brand">
                <span class="brand-badge"><i class="bi bi-chat-dots-fill"></i></span>
                <div>
                    <span class="wm">ChatApp</span>
                    <span class="wm-sub">Admin Panel</span>
                </div>
                <button class="sx" id="close" type="button" aria-label="Close menu">
                    <i class="bi bi-x-lg"></i>
                </button>
            </a>

            <nav class="menu" aria-label="Main navigation">
                <div class="lbl">MAIN</div>
                <a href="<?= $admin_base ?>/home" <?= $active_page === 'home' ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-grid-1x2-fill"></i>
                    <span>Dashboard</span>
                </a>
                <a href="<?= $admin_base ?>/users" <?= $active_page === 'users' ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-people-fill"></i>
                    <span>Users</span>
                    <?php if ($navUsersCount > 0): ?>
                        <span class="bd"><?= $navUsersCount ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?= $admin_base ?>/groups" <?= $active_page === 'groups' ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-collection-fill"></i>
                    <span>Groups</span>
                    <?php if ($navGroupsCount > 0): ?>
                        <span class="bd"><?= $navGroupsCount ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?= $admin_base ?>/reports" <?= $active_page === 'reports' ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-flag-fill"></i>
                    <span>Reports</span>
                    <?php if ($navPendingReports > 0): ?>
                        <span class="bd r"><?= $navPendingReports ?></span>
                    <?php endif; ?>
                </a>

                <div class="lbl">EXTRAS &amp; LOGS</div>
                <a href="<?= $admin_base ?>/announcements" <?= $active_page === 'announcements' ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-megaphone-fill"></i>
                    <span>Announcements</span>
                </a>
                <a href="<?= $admin_base ?>/call_logs" <?= $active_page === 'call_logs' ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-telephone-fill"></i>
                    <span>Call Logs</span>
                </a>

                <div class="lbl">SECURITY</div>
                <a href="<?= $admin_base ?>/change_password" <?= $active_page === 'change_password' ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-shield-lock-fill"></i>
                    <span>Change Password</span>
                </a>
            </nav>

            <!-- Sidebar Bottom Profile Card -->
            <div class="sb">
                <div class="me" id="userProfileTrigger" title="Admin Options">
                    <span class="av"><?= html_escape($initials) ?></span>
                    <div>
                        <b><?= html_escape($adminName) ?></b>
                        <small><?= html_escape($adminEmail) ?></small>
                    </div>
                    <i class="bi bi-three-dots ms-auto text-muted"></i>

                    <div class="user-dropdown-pane" id="userDropdownPane">
                        <a href="<?= $admin_base ?>/change_password"><i class="bi bi-key"></i> Change Password</a>
                        <a href="<?= $admin_base ?>/home"><i class="bi bi-speedometer2"></i> Dashboard</a>
                        <hr>
                        <a href="<?= $admin_base ?>/login/logout" class="danger-link" data-no-ajax="1"><i class="bi bi-box-arrow-right"></i> Log out</a>
                    </div>
                </div>
            </div>
        </aside>

        <!-- ========== Main Content ========== -->
        <main class="main" id="main">
            <header class="top">
                <button class="ibtn d-lg-none" id="menu" type="button" aria-label="Open menu" aria-controls="side" aria-expanded="false">
                    <i class="bi bi-list fs-5"></i>
                </button>

                <span class="crumb">
                    <span>ChatApp</span>
                    <i class="bi bi-chevron-right small opacity-75"></i>
                    <b><?= html_escape($page_title) ?></b>
                </span>

                <span class="chip d-none d-sm-inline-flex" title="Today">
                    <i class="bi bi-calendar3"></i>
                    <span><?= date('j M Y') ?></span>
                </span>

                <a href="<?= $admin_base ?>/reports" class="ibtn" title="Pending Reports" aria-label="Pending Reports">
                    <i class="bi bi-bell"></i>
                    <?php if ($navPendingReports > 0): ?>
                        <span class="dot"><?= $navPendingReports ?></span>
                    <?php endif; ?>
                </a>

                <button class="ibtn" id="theme" type="button" title="Toggle Dark Mode" aria-label="Toggle Dark Mode">
                    <i class="bi bi-moon"></i>
                </button>

                <a href="<?= $admin_base ?>/login/logout" class="chip text-danger border-danger-subtle d-none d-md-inline-flex" title="Logout" data-no-ajax="1">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Logout</span>
                </a>
            </header>

            <div class="adm-page-content" id="admPageContent" data-flash-success="<?= html_escape($flashSuccess) ?>" data-flash-error="<?= html_escape($flashError) ?>">
