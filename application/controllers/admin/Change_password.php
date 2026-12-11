<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/_Admin_base.php';

/**
 * Admin Change Password Controller (Extra Feature #8)
 * Route: /admin/change_password
 * Verifies current hashed password with password_verify() and saves
 * the new password using password_hash() via mysqli prepared statements.
 */
class Change_password extends Admin_base_controller
{
    public function __construct()
    {
        parent::__construct();
        $this->require_admin_auth();
    }

    public function index()
    {
        $error   = '';
        $success = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $currentPwd = (string) $this->input->post('current_password');
            $newPwd     = (string) $this->input->post('new_password');
            $confirmPwd = (string) $this->input->post('confirm_password');
            $adminId    = (int) ($this->current_admin['id'] ?? 0);

            if (!$this->check_csrf_token()) {
                $error = 'Security token mismatch. Please refresh and try again.';
            } elseif ($currentPwd === '' || $newPwd === '' || $confirmPwd === '') {
                $error = 'All password fields are required.';
            } elseif (strlen($newPwd) < 6) {
                $error = 'New password must be at least 6 characters long.';
            } elseif ($newPwd !== $confirmPwd) {
                $error = 'New password and confirm password do not match.';
            } elseif ($currentPwd === $newPwd) {
                $error = 'New password must be different from your current password.';
            } else {
                // Prepared statement: verify current password hash for authenticated admin (role = 1)
                $stmt = $this->db->conn_id->prepare(
                    'SELECT id, password_hash FROM users WHERE id = ? AND role = 1 LIMIT 1'
                );
                $stmt->bind_param('i', $adminId);
                $stmt->execute();
                $adminRow = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$adminRow || !password_verify($currentPwd, $adminRow['password_hash'])) {
                    $error = 'Current password is incorrect.';
                } else {
                    $newHash = password_hash($newPwd, PASSWORD_DEFAULT);
                    $upd = $this->db->conn_id->prepare(
                        'UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ? AND role = 1'
                    );
                    $upd->bind_param('si', $newHash, $adminId);
                    $upd->execute();
                    $upd->close();

                    $this->session->sess_regenerate(true);
                    $this->set_persist_cookie($adminId, $newHash);
                    $success = 'Admin password updated successfully!';
                }
            }

            if ($this->input->is_ajax_request()) {
                $this->output
                    ->set_status_header($error !== '' ? 422 : 200)
                    ->set_content_type('application/json', 'utf-8')
                    ->set_output(json_encode([
                        'status'  => $error === '',
                        'message' => $error !== '' ? $error : $success,
                    ]));
                return;
            }

            if ($error === '') {
                $this->session->set_flashdata('success', $success);
                redirect($this->admin_url('change_password'));
                return;
            }
        }

        $this->render_admin('admin/change_password_view', [
            'page_title'  => 'Change Password',
            'active_page' => 'change_password',
            'form_error'  => $error,
        ]);
    }
}
