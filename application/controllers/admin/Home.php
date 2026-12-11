<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/_Admin_base.php';

/**
 * Admin Home / Dashboard Controller
 * Route: /admin/home
 * Step 2: Total Users, New Users Today, Total Messages, Total Groups, Total Calls,
 *         plus an interactive AJAX activity chart (7 / 14 / 30 days).
 */
class Home extends Admin_base_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->require_admin_auth();
    }

    public function index()
    {
        $stats = $this->fetch_dashboard_stats();
        $chart = $this->fetch_chart_series(7);

        $this->render_admin('admin/home_view', [
            'page_title'  => 'Dashboard',
            'active_page' => 'home',
            'stats'       => $stats,
            'chart'       => $chart,
        ]);
    }

    /**
     * AJAX JSON endpoint (/admin/home/chart_data?days=7|14|30)
     * Lets users refresh stats & change chart range with zero page reload.
     */
    public function chart_data()
    {
        $days = (int) $this->input->get('days');
        if (!in_array($days, [7, 14, 30], true)) {
            $days = 7;
        }

        $stats = $this->fetch_dashboard_stats();
        $chart = $this->fetch_chart_series($days);

        $this->output
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode([
                'status' => true,
                'days'   => $days,
                'stats'  => $stats,
                'chart'  => $chart,
            ]));
    }

    /**
     * Collect all dashboard KPI metrics using prepared statements.
     */
    private function fetch_dashboard_stats(): array
    {
        $stats = [
            'total_users'         => 0,
            'active_users'        => 0,
            'blocked_users'       => 0,
            'new_users_today'     => 0,
            'new_users_week'      => 0,
            'total_messages'      => 0,
            'messages_today'      => 0,
            'dm_messages'         => 0,
            'group_messages'      => 0,
            'total_groups'        => 0,
            'total_group_members' => 0,
            'total_calls'         => 0,
            'one_to_one_calls'    => 0,
            'group_calls'         => 0,
            'audio_calls'         => 0,
            'video_calls'         => 0,
        ];

        $userRole = 0;

        // 1. User metrics (role = 0 regular users only)
        $stmtU = $this->db->conn_id->prepare(
            'SELECT
                COUNT(*) AS total_users,
                SUM(CASE WHEN is_blocked = 0 THEN 1 ELSE 0 END) AS active_users,
                SUM(CASE WHEN is_blocked = 1 THEN 1 ELSE 0 END) AS blocked_users,
                SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) AS new_today,
                SUM(CASE WHEN created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) THEN 1 ELSE 0 END) AS new_week
             FROM users
             WHERE role = ?'
        );
        $stmtU->bind_param('i', $userRole);
        $stmtU->execute();
        if ($uRow = $stmtU->get_result()->fetch_assoc()) {
            $stats['total_users']     = (int) ($uRow['total_users'] ?? 0);
            $stats['active_users']    = (int) ($uRow['active_users'] ?? 0);
            $stats['blocked_users']   = (int) ($uRow['blocked_users'] ?? 0);
            $stats['new_users_today'] = (int) ($uRow['new_today'] ?? 0);
            $stats['new_users_week']  = (int) ($uRow['new_week'] ?? 0);
        }
        $stmtU->close();

        // 2. Message metrics (non-deleted messages only)
        $notDeleted = 0;
        $stmtM = $this->db->conn_id->prepare(
            'SELECT
                COUNT(*) AS total_msgs,
                SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) AS msgs_today,
                SUM(CASE WHEN group_id IS NULL THEN 1 ELSE 0 END) AS dm_msgs,
                SUM(CASE WHEN group_id IS NOT NULL THEN 1 ELSE 0 END) AS grp_msgs
             FROM messages
             WHERE is_deleted = ?'
        );
        $stmtM->bind_param('i', $notDeleted);
        $stmtM->execute();
        if ($mRow = $stmtM->get_result()->fetch_assoc()) {
            $stats['total_messages'] = (int) ($mRow['total_msgs'] ?? 0);
            $stats['messages_today'] = (int) ($mRow['msgs_today'] ?? 0);
            $stats['dm_messages']    = (int) ($mRow['dm_msgs'] ?? 0);
            $stats['group_messages'] = (int) ($mRow['grp_msgs'] ?? 0);
        }
        $stmtM->close();

        // 3. Group metrics
        $stmtG = $this->db->conn_id->prepare('SELECT COUNT(*) AS total_groups FROM `groups`');
        $stmtG->execute();
        if ($gRow = $stmtG->get_result()->fetch_assoc()) {
            $stats['total_groups'] = (int) ($gRow['total_groups'] ?? 0);
        }
        $stmtG->close();

        $activeStatus = 'active';
        $stmtGM = $this->db->conn_id->prepare('SELECT COUNT(*) AS cnt FROM group_members WHERE status = ?');
        $stmtGM->bind_param('s', $activeStatus);
        $stmtGM->execute();
        if ($gmRow = $stmtGM->get_result()->fetch_assoc()) {
            $stats['total_group_members'] = (int) ($gmRow['cnt'] ?? 0);
        }
        $stmtGM->close();

        // 4. Call metrics (1-to-1 + Group calls)
        $audioType = 'audio';
        $videoType = 'video';
        $stmtC = $this->db->conn_id->prepare(
            'SELECT
                COUNT(*) AS total_c,
                SUM(CASE WHEN call_type = ? THEN 1 ELSE 0 END) AS audio_c,
                SUM(CASE WHEN call_type = ? THEN 1 ELSE 0 END) AS video_c
             FROM calls'
        );
        $stmtC->bind_param('ss', $audioType, $videoType);
        $stmtC->execute();
        if ($cRow = $stmtC->get_result()->fetch_assoc()) {
            $stats['one_to_one_calls'] = (int) ($cRow['total_c'] ?? 0);
            $stats['audio_calls']     += (int) ($cRow['audio_c'] ?? 0);
            $stats['video_calls']     += (int) ($cRow['video_c'] ?? 0);
        }
        $stmtC->close();

        $stmtGC = $this->db->conn_id->prepare(
            'SELECT
                COUNT(*) AS total_gc,
                SUM(CASE WHEN call_type = ? THEN 1 ELSE 0 END) AS audio_gc,
                SUM(CASE WHEN call_type = ? THEN 1 ELSE 0 END) AS video_gc
             FROM group_calls'
        );
        $stmtGC->bind_param('ss', $audioType, $videoType);
        $stmtGC->execute();
        if ($gcRow = $stmtGC->get_result()->fetch_assoc()) {
            $stats['group_calls']  = (int) ($gcRow['total_gc'] ?? 0);
            $stats['audio_calls'] += (int) ($gcRow['audio_gc'] ?? 0);
            $stats['video_calls'] += (int) ($gcRow['video_gc'] ?? 0);
        }
        $stmtGC->close();

        $stats['total_calls'] = $stats['one_to_one_calls'] + $stats['group_calls'];

        return $stats;
    }

    /**
     * Build daily series for the last $days days (Messages + New Users) using prepared statements.
     */
    private function fetch_chart_series(int $days): array
    {
        $offset = $days - 1;
        $labels = [];
        $msgMap = [];
        $usrMap = [];

        for ($i = $offset; $i >= 0; $i--) {
            $dateKey = date('Y-m-d', strtotime("-{$i} days"));
            $labels[$dateKey] = date('d M', strtotime($dateKey));
            $msgMap[$dateKey] = 0;
            $usrMap[$dateKey] = 0;
        }

        // Messages per day
        $notDeleted = 0;
        $stmtM = $this->db->conn_id->prepare(
            'SELECT DATE(created_at) AS d, COUNT(*) AS cnt
             FROM messages
             WHERE is_deleted = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(created_at)'
        );
        $stmtM->bind_param('ii', $notDeleted, $offset);
        $stmtM->execute();
        $resM = $stmtM->get_result();
        while ($row = $resM->fetch_assoc()) {
            if (isset($msgMap[$row['d']])) {
                $msgMap[$row['d']] = (int) $row['cnt'];
            }
        }
        $stmtM->close();

        // New users per day
        $userRole = 0;
        $stmtU = $this->db->conn_id->prepare(
            'SELECT DATE(created_at) AS d, COUNT(*) AS cnt
             FROM users
             WHERE role = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(created_at)'
        );
        $stmtU->bind_param('ii', $userRole, $offset);
        $stmtU->execute();
        $resU = $stmtU->get_result();
        while ($row = $resU->fetch_assoc()) {
            if (isset($usrMap[$row['d']])) {
                $usrMap[$row['d']] = (int) $row['cnt'];
            }
        }
        $stmtU->close();

        return [
            'labels'    => array_values($labels),
            'messages'  => array_values($msgMap),
            'new_users' => array_values($usrMap),
        ];
    }
}
