<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/_Admin_base.php';

/**
 * Admin User Management Controller
 * Routes: /admin/users, /admin/users/detail/{id},
 *         /admin/users/toggle_block/{id}, /admin/users/delete/{id}
 * Uses mysqli prepared statements for all queries & enforces role = 0 separation.
 */
class Users extends Admin_base_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->require_admin_auth();
    }

    /**
     * List & search chat users (role = 0) with status filter and pagination.
     */
    public function index()
    {
        $search = trim((string) $this->input->get('search'));
        $status = trim((string) $this->input->get('status'));
        $page   = max(1, (int) $this->input->get('page'));
        $perPage = 12;

        // Build dynamic prepared WHERE clause safely
        $whereSql = 'role = ?';
        $types    = 'i';
        $params   = [0];

        if ($status === 'active') {
            $whereSql .= ' AND is_blocked = ?';
            $types    .= 'i';
            $params[]  = 0;
        } elseif ($status === 'blocked') {
            $whereSql .= ' AND is_blocked = ?';
            $types    .= 'i';
            $params[]  = 1;
        }

        if ($search !== '') {
            $cleanLike = '%' . ltrim($search, '@') . '%';
            $whereSql .= ' AND (name LIKE ? OR username LIKE ? OR email LIKE ? OR mobile LIKE ?)';
            $types    .= 'ssss';
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
        }

        // Count matching rows
        $stmtCnt = $this->db->conn_id->prepare("SELECT COUNT(*) AS cnt FROM users WHERE {$whereSql}");
        $this->bind_dynamic($stmtCnt, $types, $params);
        $stmtCnt->execute();
        $totalRows = (int) ($stmtCnt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmtCnt->close();

        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        // Fetch paginated user list
        $listTypes  = $types . 'ii';
        $listParams = array_merge($params, [$perPage, $offset]);
        $stmtList = $this->db->conn_id->prepare(
            "SELECT id, name, username, email, mobile, profile_image, about, is_online, last_seen, is_blocked, block_reason, created_at
             FROM users
             WHERE {$whereSql}
             ORDER BY created_at DESC, id DESC
             LIMIT ? OFFSET ?"
        );
        $this->bind_dynamic($stmtList, $listTypes, $listParams);
        $stmtList->execute();
        $users = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtList->close();

        $this->render_admin('admin/users_view', [
            'page_title'      => 'Users',
            'active_page'     => 'users',
            'users'           => $users,
            'search'          => $search,
            'selected_status' => $status,
            'total_rows'      => $totalRows,
            'current_page'    => $page,
            'per_page'        => $perPage,
            'total_pages'     => $totalPages,
        ]);
    }

    /**
     * View user profile & aggregate stats (Admin never reads private chat messages).
     */
    public function detail($id = 0)
    {
        $userId = (int) $id;
        if ($userId <= 0) {
            $this->session->set_flashdata('error', 'Invalid user ID.');
            redirect($this->admin_url('users'));
            return;
        }

        $stmt = $this->db->conn_id->prepare(
            'SELECT id, name, username, email, mobile, profile_image, about, is_online, last_seen, is_blocked, blocked_at, block_reason, created_at, updated_at
             FROM users
             WHERE id = ? AND role = 0
             LIMIT 1'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $this->session->set_flashdata('error', 'User not found.');
            redirect($this->admin_url('users'));
            return;
        }

        // Aggregate activity counts only (no private chat text accessed)
        $summary = [
            'messages_sent' => 0,
            'groups_joined' => 0,
            'calls_total'   => 0,
            'friends_total' => 0,
        ];

        $s1 = $this->db->conn_id->prepare('SELECT COUNT(*) AS cnt FROM messages WHERE sender_id = ? AND is_deleted = 0');
        $s1->bind_param('i', $userId);
        $s1->execute();
        $summary['messages_sent'] = (int) ($s1->get_result()->fetch_assoc()['cnt'] ?? 0);
        $s1->close();

        $s2 = $this->db->conn_id->prepare("SELECT COUNT(*) AS cnt FROM group_members WHERE user_id = ? AND status = 'active'");
        $s2->bind_param('i', $userId);
        $s2->execute();
        $summary['groups_joined'] = (int) ($s2->get_result()->fetch_assoc()['cnt'] ?? 0);
        $s2->close();

        $s3 = $this->db->conn_id->prepare('SELECT COUNT(*) AS cnt FROM calls WHERE caller_id = ? OR receiver_id = ?');
        $s3->bind_param('ii', $userId, $userId);
        $s3->execute();
        $summary['calls_total'] = (int) ($s3->get_result()->fetch_assoc()['cnt'] ?? 0);
        $s3->close();

        $s4 = $this->db->conn_id->prepare("SELECT COUNT(*) AS cnt FROM friend_requests WHERE (sender_id = ? OR receiver_id = ?) AND status = 'accepted'");
        $s4->bind_param('ii', $userId, $userId);
        $s4->execute();
        $summary['friends_total'] = (int) ($s4->get_result()->fetch_assoc()['cnt'] ?? 0);
        $s4->close();

        $this->render_admin('admin/user_detail_view', [
            'page_title'  => $user['name'] ?: 'User Profile',
            'active_page' => 'users',
            'user'        => $user,
            'summary'     => $summary,
        ]);
    }

    /**
     * Block or Unblock a regular user (POST + CSRF verified).
     * Also clears device_tokens & sets is_online = 0 on block.
     */
    public function toggle_block($id = 0)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->check_csrf_token()) {
            return $this->action_response(false, 'Invalid security token or request method.', null, 403);
        }

        $userId = (int) $id;
        $stmt = $this->db->conn_id->prepare('SELECT id, name, is_blocked FROM users WHERE id = ? AND role = 0 LIMIT 1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            return $this->action_response(false, 'User not found.', null, 404);
        }

        $newBlocked = ((int) $user['is_blocked'] === 1) ? 0 : 1;
        $reason     = trim((string) $this->input->post('block_reason'));

        if ($newBlocked === 1) {
            $reasonVal = $reason !== '' ? substr($reason, 0, 250) : 'Blocked by administrator';
            $upd = $this->db->conn_id->prepare(
                'UPDATE users SET is_blocked = 1, is_online = 0, blocked_at = NOW(), block_reason = ? WHERE id = ?'
            );
            $upd->bind_param('si', $reasonVal, $userId);
            $upd->execute();
            $upd->close();

            // Revoke active push notification tokens for blocked user
            $delTok = $this->db->conn_id->prepare('DELETE FROM device_tokens WHERE user_id = ?');
            $delTok->bind_param('i', $userId);
            $delTok->execute();
            $delTok->close();

            $msg = $user['name'] . ' has been blocked and can no longer use the app.';
        } else {
            $upd = $this->db->conn_id->prepare(
                'UPDATE users SET is_blocked = 0, blocked_at = NULL, block_reason = NULL WHERE id = ?'
            );
            $upd->bind_param('i', $userId);
            $upd->execute();
            $upd->close();

            $msg = $user['name'] . ' has been unblocked.';
        }

        return $this->action_response(true, $msg);
    }

    /**
     * Permanently delete a regular user (POST + CSRF verified).
     */
    public function delete($id = 0)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->check_csrf_token()) {
            return $this->action_response(false, 'Invalid security token or request method.', null, 403);
        }

        $userId = (int) $id;
        $stmt = $this->db->conn_id->prepare('SELECT id, name, profile_image FROM users WHERE id = ? AND role = 0 LIMIT 1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            return $this->action_response(false, 'User not found.', null, 404);
        }

        $this->db->conn_id->begin_transaction();
        try {
            // Remove user dependencies safely using prepared statements
            $d1 = $this->db->conn_id->prepare('DELETE FROM device_tokens WHERE user_id = ?');
            $d1->bind_param('i', $userId);
            $d1->execute();
            $d1->close();

            $d2 = $this->db->conn_id->prepare('DELETE FROM friend_requests WHERE sender_id = ? OR receiver_id = ?');
            $d2->bind_param('ii', $userId, $userId);
            $d2->execute();
            $d2->close();

            $d3 = $this->db->conn_id->prepare('DELETE FROM group_members WHERE user_id = ?');
            $d3->bind_param('i', $userId);
            $d3->execute();
            $d3->close();

            $d4 = $this->db->conn_id->prepare('DELETE FROM notification_logs WHERE user_id = ?');
            $d4->bind_param('i', $userId);
            $d4->execute();
            $d4->close();

            $d5 = $this->db->conn_id->prepare('DELETE FROM conversations WHERE user1_id = ? OR user2_id = ?');
            $d5->bind_param('ii', $userId, $userId);
            $d5->execute();
            $d5->close();

            $d6 = $this->db->conn_id->prepare('DELETE FROM users WHERE id = ? AND role = 0');
            $d6->bind_param('i', $userId);
            $d6->execute();
            $d6->close();

            $this->db->conn_id->commit();
        } catch (Throwable $e) {
            $this->db->conn_id->rollback();
            return $this->action_response(false, 'Could not delete user: database constraint error.', null, 500);
        }

        // Remove local profile photo file if stored on disk
        if (!empty($user['profile_image']) && !preg_match('/^https?:\/\//i', $user['profile_image'])) {
            $localPath = FCPATH . ltrim($user['profile_image'], '/\\');
            if (is_file($localPath)) {
                @unlink($localPath);
            }
        }

        $redirectTarget = $this->input->post('redirect_to') === 'list' ? $this->admin_url('users') : null;
        return $this->action_response(true, $user['name'] . ' deleted permanently.', $redirectTarget);
    }

    /**
     * Helper to bind variable parameter arrays onto mysqli_stmt cleanly.
     */
    private function bind_dynamic($stmt, string $types, array $params): void
    {
        if ($types === '' || empty($params)) {
            return;
        }
        $refs = [$types];
        foreach ($params as $k => $v) {
            $refs[] = &$params[$k];
        }
        call_user_func_array([$stmt, 'bind_param'], $refs);
    }

    /**
     * Unified JSON (for AJAX) or Redirect (for standard POST) response.
     */
    private function action_response(bool $status, string $message, ?string $redirectUrl = null, int $httpCode = 200): void
    {
        if ($this->input->is_ajax_request()) {
            $this->output
                ->set_status_header($httpCode)
                ->set_content_type('application/json', 'utf-8')
                ->set_output(json_encode([
                    'status'   => $status,
                    'message'  => $message,
                    'redirect' => $redirectUrl,
                ]));
            return;
        }

        $this->session->set_flashdata($status ? 'success' : 'error', $message);
        redirect($redirectUrl ?: $this->admin_url('users'));
    }
}
