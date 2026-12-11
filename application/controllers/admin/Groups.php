<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/_Admin_base.php';

/**
 * Admin Group Management Controller
 * Routes: /admin/groups, /admin/groups/detail/{id}, /admin/groups/delete/{id}
 * Lists groups, shows group members & roles (never exposes chat messages),
 * and deletes groups safely inside a DB transaction using prepared statements.
 */
class Groups extends Admin_base_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->require_admin_auth();
    }

    /**
     * List & search chat groups with pagination.
     */
    public function index()
    {
        $search  = trim((string) $this->input->get('search'));
        $page    = max(1, (int) $this->input->get('page'));
        $perPage = 12;

        $whereSql = '1 = 1';
        $types    = '';
        $params   = [];

        if ($search !== '') {
            $cleanLike = '%' . ltrim($search, '@') . '%';
            $whereSql .= ' AND (g.title LIKE ? OR g.description LIKE ? OR u.name LIKE ? OR u.username LIKE ?)';
            $types    .= 'ssss';
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
            $params[]  = $cleanLike;
        }

        // Count matching groups
        $stmtCnt = $this->db->conn_id->prepare(
            "SELECT COUNT(*) AS cnt
             FROM `groups` g
             LEFT JOIN users u ON u.id = g.created_by
             WHERE {$whereSql}"
        );
        $this->bind_dynamic($stmtCnt, $types, $params);
        $stmtCnt->execute();
        $totalRows = (int) ($stmtCnt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmtCnt->close();

        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        // Fetch paginated groups with creator info and aggregate counts only
        $listTypes  = $types . 'ii';
        $listParams = array_merge($params, [$perPage, $offset]);
        $stmtList   = $this->db->conn_id->prepare(
            "SELECT
                g.id,
                g.title,
                g.description,
                g.icon,
                g.created_by,
                g.created_at,
                u.name AS creator_name,
                u.username AS creator_username,
                (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id AND gm.status = 'active') AS active_members,
                (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id AND gm.status = 'pending') AS pending_members,
                (SELECT COUNT(*) FROM messages m WHERE m.group_id = g.id AND m.is_deleted = 0) AS total_messages
             FROM `groups` g
             LEFT JOIN users u ON u.id = g.created_by
             WHERE {$whereSql}
             ORDER BY g.created_at DESC, g.id DESC
             LIMIT ? OFFSET ?"
        );
        $this->bind_dynamic($stmtList, $listTypes, $listParams);
        $stmtList->execute();
        $groups = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtList->close();

        $this->render_admin('admin/groups_view', [
            'page_title'   => 'Groups',
            'active_page'  => 'groups',
            'groups'       => $groups,
            'search'       => $search,
            'total_rows'   => $totalRows,
            'current_page' => $page,
            'per_page'     => $perPage,
            'total_pages'  => $totalPages,
        ]);
    }

    /**
     * View group details & member list (private group messages remain hidden).
     */
    public function detail($id = 0)
    {
        $groupId = (int) $id;
        if ($groupId <= 0) {
            $this->session->set_flashdata('error', 'Invalid group ID.');
            redirect($this->admin_url('groups'));
            return;
        }

        $stmt = $this->db->conn_id->prepare(
            'SELECT g.id, g.title, g.description, g.icon, g.created_by, g.created_at, g.updated_at,
                    u.name AS creator_name, u.username AS creator_username
             FROM `groups` g
             LEFT JOIN users u ON u.id = g.created_by
             WHERE g.id = ?
             LIMIT 1'
        );
        $stmt->bind_param('i', $groupId);
        $stmt->execute();
        $group = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$group) {
            $this->session->set_flashdata('error', 'Group not found.');
            redirect($this->admin_url('groups'));
            return;
        }

        // Fetch members & roles
        $stmtM = $this->db->conn_id->prepare(
            "SELECT gm.id AS membership_id, gm.user_id, gm.role AS member_role, gm.status AS member_status, gm.joined_at,
                    u.name, u.username, u.email, u.profile_image, u.is_blocked, u.is_online, u.last_seen
             FROM group_members gm
             LEFT JOIN users u ON u.id = gm.user_id
             WHERE gm.group_id = ?
             ORDER BY FIELD(gm.status, 'active', 'pending'), FIELD(gm.role, 'admin', 'member'), gm.joined_at ASC"
        );
        $stmtM->bind_param('i', $groupId);
        $stmtM->execute();
        $members = $stmtM->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtM->close();

        // Aggregate counts (messages count & group calls count only)
        $summary = [
            'active_members'  => 0,
            'pending_members' => 0,
            'total_messages'  => 0,
            'total_calls'     => 0,
        ];
        foreach ($members as $m) {
            if (($m['member_status'] ?? '') === 'pending') {
                $summary['pending_members']++;
            } else {
                $summary['active_members']++;
            }
        }

        $sMsg = $this->db->conn_id->prepare('SELECT COUNT(*) AS cnt FROM messages WHERE group_id = ? AND is_deleted = 0');
        $sMsg->bind_param('i', $groupId);
        $sMsg->execute();
        $summary['total_messages'] = (int) ($sMsg->get_result()->fetch_assoc()['cnt'] ?? 0);
        $sMsg->close();

        $sCall = $this->db->conn_id->prepare('SELECT COUNT(*) AS cnt FROM group_calls WHERE group_id = ?');
        $sCall->bind_param('i', $groupId);
        $sCall->execute();
        $summary['total_calls'] = (int) ($sCall->get_result()->fetch_assoc()['cnt'] ?? 0);
        $sCall->close();

        $this->render_admin('admin/group_detail_view', [
            'page_title'  => $group['title'] ?: 'Group Details',
            'active_page' => 'groups',
            'group'       => $group,
            'members'     => $members,
            'summary'     => $summary,
        ]);
    }

    /**
     * Permanently delete a group and its memberships/calls/messages (POST + CSRF verified).
     */
    public function delete($id = 0)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->check_csrf_token()) {
            return $this->action_response(false, 'Invalid security token or request method.', null, 403);
        }

        $groupId = (int) $id;
        $stmt = $this->db->conn_id->prepare('SELECT id, title, icon FROM `groups` WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $groupId);
        $stmt->execute();
        $group = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$group) {
            return $this->action_response(false, 'Group not found.', null, 404);
        }

        $this->db->conn_id->begin_transaction();
        try {
            // Remove group call signals & participants if any exist
            $dSig = $this->db->conn_id->prepare(
                'DELETE gcs FROM group_call_signals gcs
                 INNER JOIN group_calls gc ON gc.id = gcs.group_call_id
                 WHERE gc.group_id = ?'
            );
            $dSig->bind_param('i', $groupId);
            $dSig->execute();
            $dSig->close();

            $dPart = $this->db->conn_id->prepare(
                'DELETE gcp FROM group_call_participants gcp
                 INNER JOIN group_calls gc ON gc.id = gcp.group_call_id
                 WHERE gc.group_id = ?'
            );
            $dPart->bind_param('i', $groupId);
            $dPart->execute();
            $dPart->close();

            $dCalls = $this->db->conn_id->prepare('DELETE FROM group_calls WHERE group_id = ?');
            $dCalls->bind_param('i', $groupId);
            $dCalls->execute();
            $dCalls->close();

            $dMsgs = $this->db->conn_id->prepare('DELETE FROM messages WHERE group_id = ?');
            $dMsgs->bind_param('i', $groupId);
            $dMsgs->execute();
            $dMsgs->close();

            $dMem = $this->db->conn_id->prepare('DELETE FROM group_members WHERE group_id = ?');
            $dMem->bind_param('i', $groupId);
            $dMem->execute();
            $dMem->close();

            $dGrp = $this->db->conn_id->prepare('DELETE FROM `groups` WHERE id = ?');
            $dGrp->bind_param('i', $groupId);
            $dGrp->execute();
            $dGrp->close();

            $this->db->conn_id->commit();
        } catch (Throwable $e) {
            $this->db->conn_id->rollback();
            return $this->action_response(false, 'Could not delete group due to a database error.', null, 500);
        }

        if (!empty($group['icon']) && !preg_match('/^https?:\/\//i', $group['icon'])) {
            $localPath = FCPATH . ltrim($group['icon'], '/\\');
            if (is_file($localPath)) {
                @unlink($localPath);
            }
        }

        $redirectTarget = $this->input->post('redirect_to') === 'list' ? $this->admin_url('groups') : null;
        return $this->action_response(true, 'Group "' . $group['title'] . '" deleted permanently.', $redirectTarget);
    }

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
        redirect($redirectUrl ?: $this->admin_url('groups'));
    }
}
