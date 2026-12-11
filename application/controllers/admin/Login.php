<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/_Admin_base.php';

/**
 * Admin Login & Logout Controller
 * Routes: /admin/login  and  /admin/login/logout  (plus /admin/logout alias)
 * Uses permanent HMAC cookie + CI session so admins don't need to re-login until Logout.
 */
class Login extends Admin_base_controller
{
    public function index()
    {
        // Auto-redirect to /admin/home if session OR permanent cookie is already valid
        if ($this->resolve_authenticated_admin() !== null) {
            if ($this->input->is_ajax_request()) {
                return $this->json_reply(true, 'Already signed in.', ['redirect' => $this->admin_url('home')]);
            }
            redirect($this->admin_url('home'));
            return;
        }

        $error      = (string) $this->session->flashdata('error');
        $success    = (string) $this->session->flashdata('success');
        $emailInput = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $emailInput = trim((string) $this->input->post('email'));
            $password   = (string) $this->input->post('password');

            if (!$this->check_csrf_token()) {
                $error = 'Security token mismatch. Please refresh and try again.';
            } elseif ($emailInput === '' || $password === '') {
                $error = 'Please enter both admin email/username and password.';
            } else {
                // Prepared statement: check users table with role = 1 (Admin)
                $stmt = $this->db->conn_id->prepare(
                    'SELECT id, name, username, email, password_hash, role, is_blocked
                     FROM users
                     WHERE (LOWER(email) = LOWER(?) OR LOWER(username) = LOWER(?))
                       AND role = 1
                     LIMIT 1'
                );
                $stmt->bind_param('ss', $emailInput, $emailInput);
                $stmt->execute();
                $admin = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$admin || !password_verify($password, $admin['password_hash'])) {
                    $error = 'Invalid admin email or password.';
                } elseif ((int) $admin['is_blocked'] === 1) {
                    $error = 'This admin account is currently blocked.';
                } else {
                    // Prevent session fixation & issue permanent session + cookie
                    $this->session->sess_regenerate(true);
                    $this->store_admin_session($admin);

                    // Update last_seen timestamp
                    $upd = $this->db->conn_id->prepare('UPDATE users SET last_seen = NOW() WHERE id = ?');
                    $aid = (int) $admin['id'];
                    $upd->bind_param('i', $aid);
                    $upd->execute();
                    $upd->close();

                    $this->session->set_flashdata('success', 'Welcome back, ' . $admin['name'] . '!');

                    if ($this->input->is_ajax_request()) {
                        return $this->json_reply(true, 'Login successful.', ['redirect' => $this->admin_url('home')]);
                    }
                    redirect($this->admin_url('home'));
                    return;
                }
            }

            if ($this->input->is_ajax_request()) {
                return $this->json_reply(false, $error, ['csrf_token' => $this->get_csrf_token()], 401);
            }
        }

        $this->load->view('admin/login_view', [
            'error'       => $error,
            'success'     => $success,
            'email_input' => $emailInput,
            'csrf_token'  => $this->get_csrf_token(),
            'login_url'   => $this->admin_url('login'),
        ]);
    }

    /**
     * Admin Logout (/admin/login/logout)
     * Clears both CI session and permanent cookie so admin must sign in again.
     */
    public function logout()
    {
        $this->clear_persist_cookie();
        $this->session->unset_userdata('admin_user');
        $this->session->sess_regenerate(true);
        $this->session->set_flashdata('success', 'You have been signed out safely.');
        redirect($this->admin_url('login'));
    }

    private function json_reply(bool $status, string $message, array $extra = [], int $httpCode = 200): void
    {
        $this->output
            ->set_status_header($httpCode)
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode(array_merge([
                'status'  => $status,
                'message' => $message,
            ], $extra)));
    }
}
