<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/_Admin_base.php';

/**
 * Admin Reports Moderation Controller
 * Routes: /admin/reports, /admin/reports/dismiss/{id}, /admin/reports/block_user/{id}
 * Privacy Rule: Shows ONLY reported users and the single reported message snapshot.
 * Never loads surrounding private chat conversations.
 */
class Reports extends Admin_base_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->require_admin_auth();
    }

    /**
     * List & filter reported users and messages.
     */
    public function index()
    {
        $search  = trim((string) $this->input->get('search'));
        $status  = trim((string) $this->input->get('status'));
        $type    = trim((string) $this->input->get('type'));
        $page    = max(1, (int) $this->input->get('page'));
        $perPage = 10;

        $whereSql = '1 = 1';
        $types    = '';
        $params   = [];

        if (in_array($status, ['pending', 'dismissed', 'blocked'], true)) {
            $whereSql .= ' AND r.status = ?';
            $types    .= 's';
            $params[]  = $status;
        }

        if (in_array($type, ['user', 'message'], true)) {
            $whereSql .= ' AND r.report_type = ?';
            $types    .= 's';
            $params[]  = $type;
        }

        if ($search !== '') {
            $cleanLike = '%' . ltrim($search, '@') . '%';
            $whereSql .= ' AND (ru.name LIKE ? OR ru.username LIKE ? OR rp.name LIKE ? OR rp.username LIKE ? OR r.reason LIKE ? OR r.message_snapshot LIKE ?)';
            $types    .= 'ssssss';
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
        }

        // Count matching reports
        $totalRows = 0;
        $stmtCnt   = $this->db->conn_id->prepare(
            "SELECT COUNT(*) AS cnt
             FROM reports r
             LEFT JOIN users ru ON ru.id = r.reported_user_id
             LEFT JOIN users rp ON rp.id = r.reporter_id
             WHERE {$whereSql}"
        );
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

        // Fetch paginated reports
        $reports    = [];
        $listTypes  = $types . 'ii';
        $listParams = array_merge($params, [$perPage, $offset]);
        $stmtList   = $this->db->conn_id->prepare(
            "SELECT
                r.id,
                r.reporter_id,
                r.reported_user_id,
                r.reported_message_id,
                r.report_type,
                r.message_snapshot,
                r.media_url_snapshot,
                r.reason,
                r.details,
                r.status,
                r.reviewed_at,
                r.created_at,
                ru.name AS reported_name,
                ru.username AS reported_username,
                ru.is_blocked AS reported_is_blocked,
                rp.name AS reporter_name,
                rp.username AS reporter_username
             FROM reports r
             LEFT JOIN users ru ON ru.id = r.reported_user_id
             LEFT JOIN users rp ON rp.id = r.reporter_id
             WHERE {$whereSql}
             ORDER BY FIELD(r.status, 'pending', 'blocked', 'dismissed'), r.created_at DESC, r.id DESC
             LIMIT ? OFFSET ?"
        );
        if ($stmtList) {
            $this->bind_dynamic($stmtList, $listTypes, $listParams);
            $stmtList->execute();
            $reports = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtList->close();
        }

        $this->render_admin('admin/reports_view', [
            'page_title'      => 'Reports',
            'active_page'     => 'reports',
            'reports'         => $reports,
            'search'          => $search,
            'selected_status' => $status,
            'selected_type'   => $type,
            'total_rows'      => $totalRows,
            'current_page'    => $page,
            'per_page'        => $perPage,
            'total_pages'     => $totalPages,
        ]);
    }

    /**
     * Dismiss a report without blocking the user (POST + CSRF verified).
     */
    public function dismiss($id = 0)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->check_csrf_token()) {
            return $this->action_response(false, 'Invalid security token or request method.', 403);
        }

        $reportId = (int) $id;
        $adminId  = (int) ($this->current_admin['id'] ?? 0);

        $stmt = $this->db->conn_id->prepare('SELECT id, status FROM reports WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return $this->action_response(false, 'Reports table is unavailable.', 500);
        }
        $stmt->bind_param('i', $reportId);
        $stmt->execute();
        $rep = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$rep) {
            return $this->action_response(false, 'Report not found.', 404);
        }

        $upd = $this->db->conn_id->prepare(
            "UPDATE reports SET status = 'dismissed', reviewed_by = ?, reviewed_at = NOW() WHERE id = ?"
        );
        if (!$upd) {
            return $this->action_response(false, 'Could not dismiss report.', 500);
        }
        $upd->bind_param('ii', $adminId, $reportId);
        $upd->execute();
        $upd->close();

        return $this->action_response(true, 'Report #' . $reportId . ' dismissed.');
    }

    /**
     * Block the reported user and resolve the report inside a transaction (POST + CSRF verified).
     */
    public function block_user($id = 0)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->check_csrf_token()) {
            return $this->action_response(false, 'Invalid security token or request method.', 403);
        }

        $reportId = (int) $id;
        $adminId  = (int) ($this->current_admin['id'] ?? 0);

        $stmt = $this->db->conn_id->prepare(
            'SELECT r.id, r.reported_user_id, r.reason, u.name AS reported_name
             FROM reports r
             LEFT JOIN users u ON u.id = r.reported_user_id AND u.role = 0
             WHERE r.id = ?
             LIMIT 1'
        );
        if (!$stmt) {
            return $this->action_response(false, 'Reports table is unavailable.', 500);
        }
        $stmt->bind_param('i', $reportId);
        $stmt->execute();
        $rep = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$rep) {
            return $this->action_response(false, 'Report not found.', 404);
        }

        $targetUserId = (int) ($rep['reported_user_id'] ?? 0);
        if ($targetUserId <= 0 || empty($rep['reported_name'])) {
            return $this->action_response(false, 'Reported user account no longer exists.', 404);
        }

        $blockReason = substr('Report #' . $reportId . ': ' . ($rep['reason'] ?? 'Policy violation'), 0, 250);

        $this->db->conn_id->begin_transaction();
        try {
            // 1. Block user & take offline
            $updU = $this->db->conn_id->prepare(
                'UPDATE users SET is_blocked = 1, is_online = 0, blocked_at = NOW(), block_reason = ? WHERE id = ? AND role = 0'
            );
            if (!$updU) {
                throw new RuntimeException('Failed to prepare user block statement.');
            }
            $updU->bind_param('si', $blockReason, $targetUserId);
            $updU->execute();
            $updU->close();

            // 2. Revoke push tokens
            $delTok = $this->db->conn_id->prepare('DELETE FROM device_tokens WHERE user_id = ?');
            if ($delTok) {
                $delTok->bind_param('i', $targetUserId);
                $delTok->execute();
                $delTok->close();
            }

            // 3. Mark report as blocked
            $updR = $this->db->conn_id->prepare(
                "UPDATE reports SET status = 'blocked', reviewed_by = ?, reviewed_at = NOW() WHERE id = ?"
            );
            if (!$updR) {
                throw new RuntimeException('Failed to prepare report update statement.');
            }
            $updR->bind_param('ii', $adminId, $reportId);
            $updR->execute();
            $updR->close();

            $this->db->conn_id->commit();
        } catch (Throwable $e) {
            $this->db->conn_id->rollback();
            return $this->action_response(false, 'Could not block user due to a database error.', 500);
        }

        return $this->action_response(true, $rep['reported_name'] . ' has been blocked and report #' . $reportId . ' resolved.');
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

    private function action_response(bool $status, string $message, int $httpCode = 200): void
    {
        if ($this->input->is_ajax_request()) {
            $this->output
                ->set_status_header($httpCode)
                ->set_content_type('application/json', 'utf-8')
                ->set_output(json_encode([
                    'status'  => $status,
                    'message' => $message,
                ]));
            return;
        }

        $this->session->set_flashdata($status ? 'success' : 'error', $message);
        redirect($this->admin_url('reports'));
    }
}
