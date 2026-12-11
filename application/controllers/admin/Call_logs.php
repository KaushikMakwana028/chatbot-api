<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/_Admin_base.php';

/**
 * Admin Call Logs Controller (Extra Feature #7)
 * Route: /admin/call_logs
 * Lists 1-to-1 (`calls`) and Group (`group_calls`) audio/video call logs
 * showing caller, receiver/group, call type, timestamp, status, and duration.
 */
class Call_logs extends Admin_base_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->require_admin_auth();
    }

    public function index()
    {
        $search  = trim((string) $this->input->get('search'));
        $type    = trim((string) $this->input->get('type'));
        $mode    = trim((string) $this->input->get('mode'));
        $status  = trim((string) $this->input->get('status'));
        $page    = max(1, (int) $this->input->get('page'));
        $perPage = 15;

        $baseSubquery = "
            SELECT
                c.id,
                CAST('direct' AS CHAR(16)) COLLATE utf8mb4_unicode_ci AS call_mode,
                c.caller_id,
                CAST(u1.name AS CHAR(150)) COLLATE utf8mb4_unicode_ci AS caller_name,
                CAST(u1.username AS CHAR(60)) COLLATE utf8mb4_unicode_ci AS caller_username,
                c.receiver_id AS target_id,
                CAST(u2.name AS CHAR(150)) COLLATE utf8mb4_unicode_ci AS target_name,
                CAST(u2.username AS CHAR(60)) COLLATE utf8mb4_unicode_ci AS target_username,
                CAST(c.call_type AS CHAR(16)) COLLATE utf8mb4_unicode_ci AS call_type,
                CAST(c.status AS CHAR(24)) COLLATE utf8mb4_unicode_ci AS status,
                COALESCE(
                    NULLIF(c.duration_seconds, 0),
                    IF(c.started_at IS NOT NULL AND c.ended_at IS NOT NULL,
                       GREATEST(0, TIMESTAMPDIFF(SECOND, c.started_at, c.ended_at)), 0)
                ) AS duration_sec,
                c.created_at AS call_time
            FROM calls c
            LEFT JOIN users u1 ON u1.id = c.caller_id
            LEFT JOIN users u2 ON u2.id = c.receiver_id

            UNION ALL

            SELECT
                gc.id,
                CAST('group' AS CHAR(16)) COLLATE utf8mb4_unicode_ci AS call_mode,
                gc.initiator_id AS caller_id,
                CAST(u3.name AS CHAR(150)) COLLATE utf8mb4_unicode_ci AS caller_name,
                CAST(u3.username AS CHAR(60)) COLLATE utf8mb4_unicode_ci AS caller_username,
                gc.group_id AS target_id,
                CAST(g.title AS CHAR(150)) COLLATE utf8mb4_unicode_ci AS target_name,
                CAST(NULL AS CHAR(60)) COLLATE utf8mb4_unicode_ci AS target_username,
                CAST(gc.call_type AS CHAR(16)) COLLATE utf8mb4_unicode_ci AS call_type,
                CAST(gc.status AS CHAR(24)) COLLATE utf8mb4_unicode_ci AS status,
                IF(gc.ended_at IS NOT NULL,
                   GREATEST(0, TIMESTAMPDIFF(SECOND, gc.created_at, gc.ended_at)), 0) AS duration_sec,
                gc.created_at AS call_time
            FROM group_calls gc
            LEFT JOIN users u3 ON u3.id = gc.initiator_id
            LEFT JOIN `groups` g ON g.id = gc.group_id
        ";

        $whereSql = '1 = 1';
        $types    = '';
        $params   = [];

        if (in_array($type, ['audio', 'video'], true)) {
            $whereSql .= ' AND call_type = ?';
            $types    .= 's';
            $params[]  = $type;
        }

        if (in_array($mode, ['direct', 'group'], true)) {
            $whereSql .= ' AND call_mode = ?';
            $types    .= 's';
            $params[]  = $mode;
        }

        if ($status !== '' && in_array($status, ['ringing', 'accepted', 'ended', 'missed', 'rejected', 'busy', 'cancelled', 'active'], true)) {
            $whereSql .= ' AND status = ?';
            $types    .= 's';
            $params[]  = $status;
        }

        if ($search !== '') {
            $cleanLike = '%' . ltrim($search, '@') . '%';
            $whereSql .= ' AND (caller_name LIKE ? OR caller_username LIKE ? OR target_name LIKE ? OR target_username LIKE ?)';
            $types    .= 'ssss';
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
        }

        // Count total filtered calls
        $totalRows = 0;
        $stmtCnt   = $this->db->conn_id->prepare("SELECT COUNT(*) AS cnt FROM ({$baseSubquery}) AS all_calls WHERE {$whereSql}");
        if ($stmtCnt) {
            $this->bind_dynamic($stmtCnt, $types, $params);
            $stmtCnt->execute();
            $totalRows = (int) ($stmtCnt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stmtCnt->close();
        }

        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $calls      = [];
        $listTypes  = $types . 'ii';
        $listParams = array_merge($params, [$perPage, $offset]);
        $stmtList   = $this->db->conn_id->prepare(
            "SELECT * FROM ({$baseSubquery}) AS all_calls WHERE {$whereSql} ORDER BY call_time DESC, id DESC LIMIT ? OFFSET ?"
        );
        if ($stmtList) {
            $this->bind_dynamic($stmtList, $listTypes, $listParams);
            $stmtList->execute();
            $calls = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtList->close();
        }

        $this->render_admin('admin/call_logs_view', [
            'page_title'      => 'Call Logs',
            'active_page'     => 'call_logs',
            'calls'           => $calls,
            'search'          => $search,
            'selected_type'   => $type,
            'selected_mode'   => $mode,
            'selected_status' => $status,
            'total_rows'      => $totalRows,
            'current_page'    => $page,
            'per_page'        => $perPage,
            'total_pages'     => $totalPages,
        ]);
    }

    private function bind_dynamic($stmt, string $types, array $params): void
    {
        if (!$stmt || $types === '' || empty($params)) {
            return;
        }
        $refs = [$types];
        foreach ($params as $k => $v) {
            $refs[] = &$params[$k];
        }
        call_user_func_array([$stmt, 'bind_param'], $refs);
    }
}
