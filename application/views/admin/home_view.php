<?php defined('BASEPATH') or exit('No direct script access allowed');

$s = $stats ?? [];
$totalUsers    = (int) ($s['total_users'] ?? 0);
$activeUsers   = (int) ($s['active_users'] ?? 0);
$blockedUsers  = (int) ($s['blocked_users'] ?? 0);
$newToday      = (int) ($s['new_users_today'] ?? 0);
$newWeek       = (int) ($s['new_users_week'] ?? 0);
$totalMessages = (int) ($s['total_messages'] ?? 0);
$msgsToday     = (int) ($s['messages_today'] ?? 0);
$dmMsgs        = (int) ($s['dm_messages'] ?? 0);
$grpMsgs       = (int) ($s['group_messages'] ?? 0);
$totalGroups   = (int) ($s['total_groups'] ?? 0);
$groupMembers  = (int) ($s['total_group_members'] ?? 0);
$totalCalls    = (int) ($s['total_calls'] ?? 0);
$audioCalls    = (int) ($s['audio_calls'] ?? 0);
$videoCalls    = (int) ($s['video_calls'] ?? 0);
$oneToOneCalls = (int) ($s['one_to_one_calls'] ?? 0);
$grpCalls      = (int) ($s['group_calls'] ?? 0);

$adminName = $current_admin['name'] ?? 'Admin';
$firstName = explode(' ', trim($adminName))[0] ?: 'Admin';
$hour = (int) date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$adminBase = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
?>

<!-- ========== FilterBook-Style Greeting Header ========== -->
<div class="hello">
    <div>
        <div class="sm mut">
            <i class="bi bi-calendar3 me-1"></i>
            <span><?= date('l, j F Y') ?></span>
        </div>
        <h1><?= $greeting ?>, <?= html_escape($firstName) ?></h1>
        <p>
            <b id="heroUsersCount"><?= number_format($totalUsers) ?> total users</b>,
            <b id="heroMsgsCount"><?= number_format($totalMessages) ?> messages</b> sent, and
            <b id="heroCallsCount"><?= number_format($totalCalls) ?> calls</b> logged across the platform.
        </p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="chip" id="refreshDashBtn">
            <i class="bi bi-arrow-clockwise" id="refreshIcon" style="color: var(--brand);"></i>
            <span>Refresh</span>
        </button>
        <a href="<?= $adminBase ?>/users" class="btn-p">
            <i class="bi bi-people-fill"></i>
            <span>Manage Users</span>
        </a>
    </div>
</div>

<!-- ========== Row 1: 5 Core Dashboard KPI Cards (FilterBook Sparkline Style) ========== -->
<div class="row g-3 mb-4">
    <!-- 1. Total Users (Primary Emerald Hero Card) -->
    <div class="col-6 col-md-4 col-xl">
        <div class="kpi k1 on">
            <div class="d-flex align-items-center">
                <span class="ic"><i class="bi bi-people-fill"></i></span>
                <span class="sm mut">Total users</span>
            </div>
            <div class="v">
                <span id="kpiTotalUsers" data-to="<?= $totalUsers ?>"><?= number_format($totalUsers) ?></span>
            </div>
            <div class="xs">
                <span id="kpiUsersSub"><?= $activeUsers ?> active · <?= $blockedUsers ?> blocked</span>
            </div>
            <svg viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true">
                <path class="spk" vector-effect="non-scaling-stroke" d="M0,30 L28,25 L56,27 L85,20 L114,22 L142,14 L170,12 L200,7" />
            </svg>
        </div>
    </div>

    <!-- 2. New Users Today -->
    <div class="col-6 col-md-4 col-xl">
        <div class="kpi k2">
            <div class="d-flex align-items-center">
                <span class="ic"><i class="bi bi-person-plus-fill"></i></span>
                <span class="sm mut">New today</span>
            </div>
            <div class="v">
                <span id="kpiNewToday" data-to="<?= $newToday ?>"><?= number_format($newToday) ?></span>
            </div>
            <div class="xs">
                <span class="good"><i class="bi bi-graph-up-arrow me-1"></i><?= $newWeek ?> this week</span>
            </div>
            <svg viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true">
                <path class="spk" vector-effect="non-scaling-stroke" d="M0,32 L30,30 L60,24 L90,26 L120,18 L155,15 L200,10" />
            </svg>
        </div>
    </div>

    <!-- 3. Total Messages -->
    <div class="col-6 col-md-4 col-xl">
        <div class="kpi k3">
            <div class="d-flex align-items-center">
                <span class="ic"><i class="bi bi-chat-text-fill"></i></span>
                <span class="sm mut">Total messages</span>
            </div>
            <div class="v">
                <span id="kpiTotalMessages" data-to="<?= $totalMessages ?>"><?= number_format($totalMessages) ?></span>
            </div>
            <div class="xs">
                <span class="good" id="kpiMsgsSub"><?= $msgsToday ?> today</span>
            </div>
            <svg viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true">
                <path class="spk" vector-effect="non-scaling-stroke" d="M0,28 L25,22 L50,26 L75,18 L105,21 L140,12 L170,15 L200,6" />
            </svg>
        </div>
    </div>

    <!-- 4. Total Groups -->
    <div class="col-6 col-md-6 col-xl">
        <div class="kpi k4">
            <div class="d-flex align-items-center">
                <span class="ic"><i class="bi bi-collection-fill"></i></span>
                <span class="sm mut">Total groups</span>
            </div>
            <div class="v">
                <span id="kpiTotalGroups" data-to="<?= $totalGroups ?>"><?= number_format($totalGroups) ?></span>
            </div>
            <div class="xs">
                <span class="mut" id="kpiGroupsSub"><?= $groupMembers ?> active members</span>
            </div>
            <svg viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true">
                <path class="spk" vector-effect="non-scaling-stroke" d="M0,31 L40,26 L80,27 L120,19 L160,16 L200,11" />
            </svg>
        </div>
    </div>

    <!-- 5. Total Calls -->
    <div class="col-12 col-md-6 col-xl">
        <div class="kpi k5">
            <div class="d-flex align-items-center">
                <span class="ic"><i class="bi bi-telephone-fill"></i></span>
                <span class="sm mut">Total calls</span>
            </div>
            <div class="v">
                <span id="kpiTotalCalls" data-to="<?= $totalCalls ?>"><?= number_format($totalCalls) ?></span>
            </div>
            <div class="xs">
                <span class="mut" id="kpiCallsSub"><?= $audioCalls ?> audio · <?= $videoCalls ?> video</span>
            </div>
            <svg viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true">
                <path class="spk" vector-effect="non-scaling-stroke" d="M0,30 L32,27 L64,20 L96,24 L132,16 L166,18 L200,9" />
            </svg>
        </div>
    </div>
</div>

<!-- ========== Row 2: Activity Chart + Platform Breakdown & Quick Actions ========== -->
<div class="row g-3">
    <!-- Left: Activity Chart (AJAX 7D / 14D / 30D Switcher) -->
    <div class="col-lg-8">
        <div class="card2">
            <div class="h">
                <div>
                    <b>Platform Activity</b>
                    <small id="chartSubtitle">Daily messages &amp; new registrations (last 7 days)</small>
                </div>
                <div class="seg" id="chartRangeTabs" role="group" aria-label="Chart range">
                    <button type="button" class="on" data-days="7">7D</button>
                    <button type="button" data-days="14">14D</button>
                    <button type="button" data-days="30">30D</button>
                </div>
            </div>
            <div style="position: relative; height: 280px; width: 100%;">
                <canvas id="activityChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Right: Breakdown & Quick Actions -->
    <div class="col-lg-4">
        <div class="card2 d-flex flex-column justify-content-between">
            <div>
                <div class="h">
                    <div>
                        <b>System Breakdown</b>
                        <small>Messages &amp; Calls distribution</small>
                    </div>
                </div>

                <div class="mb-4">
                    <div class="stat-row">
                        <span><i class="bi bi-chat-left-dots me-2" style="color: var(--brand);"></i>1-to-1 Messages</span>
                        <span class="stat-pill" style="background: var(--tint); color: var(--brand);" id="bdDmMsgs"><?= number_format($dmMsgs) ?></span>
                    </div>
                    <div class="stat-row">
                        <span><i class="bi bi-people me-2" style="color: var(--blue);"></i>Group Messages</span>
                        <span class="stat-pill" style="background: var(--blue-bg); color: var(--blue);" id="bdGrpMsgs"><?= number_format($grpMsgs) ?></span>
                    </div>
                    <div class="stat-row">
                        <span><i class="bi bi-telephone-outbound me-2" style="color: var(--amber);"></i>1-to-1 Calls</span>
                        <span class="stat-pill" style="background: var(--amber-bg); color: var(--amber);" id="bdOneCalls"><?= number_format($oneToOneCalls) ?></span>
                    </div>
                    <div class="stat-row">
                        <span><i class="bi bi-camera-video me-2" style="color: var(--purple);"></i>Group Calls</span>
                        <span class="stat-pill" style="background: var(--purple-bg); color: var(--purple);" id="bdGrpCalls"><?= number_format($grpCalls) ?></span>
                    </div>
                </div>
            </div>

            <div>
                <div class="sm mut fw-semibold mb-2">Quick Moderation</div>
                <div class="qb-grid">
                    <a href="<?= $adminBase ?>/users" class="qb">
                        <span class="qb-ico"><i class="bi bi-people-fill"></i></span>
                        <span>Users</span>
                    </a>
                    <a href="<?= $adminBase ?>/groups" class="qb">
                        <span class="qb-ico"><i class="bi bi-collection-fill"></i></span>
                        <span>Groups</span>
                    </a>
                    <a href="<?= $adminBase ?>/reports" class="qb">
                        <span class="qb-ico"><i class="bi bi-flag-fill"></i></span>
                        <span>Reports</span>
                    </a>
                    <a href="<?= $adminBase ?>/announcements" class="qb">
                        <span class="qb-ico"><i class="bi bi-megaphone-fill"></i></span>
                        <span>Announce</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const initialChart = <?= json_encode($chart ?? ['labels' => [], 'messages' => [], 'new_users' => []]) ?>;
    const chartEndpoint = '<?= $adminBase ?>/home/chart_data';
    let currentDays = 7;
    let chartInstance = null;

    function getThemeColors() {
        const isDark = document.documentElement.dataset.theme === 'dark';
        return {
            text: isDark ? '#94A3B8' : '#64748B',
            grid: isDark ? '#1E2235' : '#E2E8F0',
            msgBar: isDark ? '#6366F1' : '#4F46E5',
            msgBg: isDark ? 'rgba(99, 102, 241, 0.8)' : 'rgba(79, 70, 229, 0.88)',
            userLine: '#7C3AED'
        };
    }

    function renderActivityChart(series) {
        const canvas = document.getElementById('activityChart');
        if (!canvas || typeof Chart === 'undefined') return;
        const c = getThemeColors();

        if (chartInstance) {
            chartInstance.destroy();
        }

        chartInstance = new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: series.labels || [],
                datasets: [
                    {
                        label: 'Messages',
                        data: series.messages || [],
                        backgroundColor: c.msgBg,
                        borderColor: c.msgBar,
                        borderWidth: 1,
                        borderRadius: 6,
                        maxBarThickness: 28,
                        order: 2
                    },
                    {
                        label: 'New Users',
                        data: series.new_users || [],
                        type: 'line',
                        borderColor: c.userLine,
                        backgroundColor: 'rgba(37, 99, 235, 0.14)',
                        borderWidth: 2.5,
                        pointRadius: 3.5,
                        pointBackgroundColor: c.userLine,
                        tension: 0.35,
                        fill: true,
                        order: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'top',
                        align: 'end',
                        labels: {
                            color: c.text,
                            usePointStyle: true,
                            boxWidth: 8,
                            font: { family: 'Poppins', size: 12 }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: c.text, font: { family: 'Poppins', size: 11 } }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0, color: c.text, font: { family: 'Poppins', size: 11 } },
                        grid: { color: c.grid }
                    }
                }
            }
        });
    }

    function updateKpiDom(stats) {
        if (!stats) return;
        const setTxt = (id, txt) => {
            const el = document.getElementById(id);
            if (el) el.textContent = txt;
        };
        const fmt = (n) => Number(n || 0).toLocaleString('en-IN');

        setTxt('kpiTotalUsers', fmt(stats.total_users));
        setTxt('kpiUsersSub', `${stats.active_users} active · ${stats.blocked_users} blocked`);
        setTxt('kpiNewToday', fmt(stats.new_users_today));
        setTxt('kpiTotalMessages', fmt(stats.total_messages));
        setTxt('kpiMsgsSub', `${stats.messages_today} today`);
        setTxt('kpiTotalGroups', fmt(stats.total_groups));
        setTxt('kpiGroupsSub', `${stats.total_group_members} active members`);
        setTxt('kpiTotalCalls', fmt(stats.total_calls));
        setTxt('kpiCallsSub', `${stats.audio_calls} audio · ${stats.video_calls} video`);

        setTxt('heroUsersCount', `${fmt(stats.total_users)} total users`);
        setTxt('heroMsgsCount', `${fmt(stats.total_messages)} messages`);
        setTxt('heroCallsCount', `${fmt(stats.total_calls)} calls`);

        setTxt('bdDmMsgs', fmt(stats.dm_messages));
        setTxt('bdGrpMsgs', fmt(stats.group_messages));
        setTxt('bdOneCalls', fmt(stats.one_to_one_calls));
        setTxt('bdGrpCalls', fmt(stats.group_calls));
    }

    async function loadDashboardRange(days, showToast) {
        currentDays = days;
        const refreshIcon = document.getElementById('refreshIcon');
        if (refreshIcon) refreshIcon.classList.add('spin-anim');

        try {
            const res = await fetch(`${chartEndpoint}?days=${days}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            if (data && data.status) {
                updateKpiDom(data.stats);
                renderActivityChart(data.chart);
                const sub = document.getElementById('chartSubtitle');
                if (sub) sub.textContent = `Daily messages & new registrations (last ${days} days)`;
                if (showToast && window.caToast) window.caToast('success', 'Dashboard refreshed');
            }
        } catch (err) {
            if (window.caToast) window.caToast('error', 'Failed to refresh stats');
        } finally {
            if (refreshIcon) refreshIcon.classList.remove('spin-anim');
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            renderActivityChart(initialChart);
        });
    } else {
        renderActivityChart(initialChart);
    }

    // AJAX range selector (7D / 14D / 30D)
    document.querySelectorAll('#chartRangeTabs button').forEach((btn) => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#chartRangeTabs button').forEach((b) => b.classList.remove('on'));
            this.classList.add('on');
            loadDashboardRange(Number(this.dataset.days || 7), false);
        });
    });

    // AJAX Refresh button
    const refreshBtn = document.getElementById('refreshDashBtn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', function () {
            loadDashboardRange(currentDays, true);
        });
    }

    // Re-color chart smoothly if user toggles Light/True Black mode
    window.addEventListener('ca-theme-change', function () {
        if (chartInstance) {
            renderActivityChart({
                labels: chartInstance.data.labels,
                messages: chartInstance.data.datasets[0].data,
                new_users: chartInstance.data.datasets[1].data
            });
        }
    });
})();
</script>
