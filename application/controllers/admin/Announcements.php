<?php
defined('BASEPATH') or exit('No direct script access allowed');

if (file_exists(FCPATH . 'vendor/autoload.php')) {
    require_once FCPATH . 'vendor/autoload.php';
}

use Firebase\JWT\JWT;

require_once __DIR__ . '/_Admin_base.php';

/**
 * Admin Announcements Controller (Extra Feature #6)
 * Routes: /admin/announcements, /admin/announcements/send
 * Sends a push notification to all active unblocked chat users (role = 0)
 * using the existing FCM HTTP v1 setup and saves broadcast history.
 */
class Announcements extends Admin_base_controller
{
    const FCM_PROJECT_ID = 'chat-app-test-4bbab';

    public function __construct()
    {
        parent::__construct();
        $this->require_admin_auth();
    }

    public function index()
    {
        $audience = $this->get_audience_summary();
        $fcmReady = ($this->resolve_service_account_path() !== null);

        $history = [];
        $stmt = $this->db->conn_id->prepare(
            'SELECT a.id, a.admin_id, a.title, a.body, a.target_users_count, a.devices_targeted, a.devices_sent, a.created_at,
                    u.name AS admin_name
             FROM announcements a
             LEFT JOIN users u ON u.id = a.admin_id
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT 30'
        );
        if ($stmt) {
            $stmt->execute();
            $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        $this->render_admin('admin/announcements_view', [
            'page_title'    => 'Announcements',
            'active_page'   => 'announcements',
            'audience'      => $audience,
            'fcm_ready'     => $fcmReady,
            'announcements' => $history,
        ]);
    }

    /**
     * Broadcast an announcement notification to all active chat users (POST + CSRF verified).
     */
    public function send()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->check_csrf_token()) {
            return $this->json_or_redirect(false, 'Invalid security token or request method.', 403);
        }

        $title   = trim((string) $this->input->post('title'));
        $body    = trim((string) $this->input->post('body'));
        $adminId = (int) ($this->current_admin['id'] ?? 0);

        if ($title === '' || $body === '') {
            return $this->json_or_redirect(false, 'Both announcement title and message body are required.', 422);
        }

        $title = substr($title, 0, 150);
        $body  = substr($body, 0, 1000);

        $audience = $this->get_audience_summary();
        $activeUsersCount = $audience['active_users'];

        // Fetch device tokens of active, unblocked chat users (role = 0, is_blocked = 0)
        $tokens  = [];
        $stmtTok = $this->db->conn_id->prepare(
            'SELECT dt.id AS token_id, dt.user_id, dt.fcm_token
             FROM device_tokens dt
             INNER JOIN users u ON u.id = dt.user_id
             WHERE u.role = 0 AND u.is_blocked = 0'
        );
        if ($stmtTok) {
            $stmtTok->execute();
            $tokens = $stmtTok->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtTok->close();
        }

        $devicesTargeted = count($tokens);
        $devicesSent     = 0;
        $accessToken     = $this->get_fcm_access_token();

        if ($accessToken && $devicesTargeted > 0) {
            $url = 'https://fcm.googleapis.com/v1/projects/' . self::FCM_PROJECT_ID . '/messages:send';
            $logStmt = $this->db->conn_id->prepare(
                'INSERT INTO notification_logs (user_id, title, body, fcm_response, created_at) VALUES (?, ?, ?, ?, NOW())'
            );
            $delTok = $this->db->conn_id->prepare('DELETE FROM device_tokens WHERE id = ?');

            foreach ($tokens as $t) {
                $payload = [
                    'message' => [
                        'token'        => $t['fcm_token'],
                        'notification' => [
                            'title' => $title,
                            'body'  => $body,
                        ],
                        'data'         => [
                            'type'  => 'announcement',
                            'title' => $title,
                            'body'  => $body,
                        ],
                        'android'      => [
                            'priority'     => 'HIGH',
                            'notification' => [
                                'channel_id' => 'chat_messages',
                                'sound'      => 'default',
                            ],
                        ],
                    ],
                ];

                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Authorization: Bearer ' . $accessToken,
                    'Content-Type: application/json; UTF-8',
                ]);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);

                $resp     = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlErr  = curl_error($ch);
                curl_close($ch);

                if (!$curlErr && $httpCode >= 200 && $httpCode < 300) {
                    $devicesSent++;
                }

                $respStr = substr($curlErr ? ('CURL Error: ' . $curlErr) : (string) $resp, 0, 4000);
                $uid = (int) $t['user_id'];
                if ($logStmt) {
                    $logStmt->bind_param('isss', $uid, $title, $body, $respStr);
                    $logStmt->execute();
                }

                if ($delTok && ($httpCode === 404 || strpos($respStr, 'UNREGISTERED') !== false)) {
                    $tid = (int) $t['token_id'];
                    $delTok->bind_param('i', $tid);
                    $delTok->execute();
                }
            }
            if ($logStmt) {
                $logStmt->close();
            }
            if ($delTok) {
                $delTok->close();
            }
        } else {
            // Log announcement notice cleanly in notification_logs when FCM key is absent on local dev
            $logStmt = $this->db->conn_id->prepare(
                'INSERT INTO notification_logs (user_id, title, body, fcm_response, created_at)
                 SELECT id, ?, ?, ?, NOW() FROM users WHERE role = 0 AND is_blocked = 0'
            );
            if ($logStmt) {
                $note = $accessToken
                    ? 'No registered device tokens found'
                    : 'LOGGED: Firebase service account JSON not placed yet';
                $logStmt->bind_param('sss', $title, $body, $note);
                $logStmt->execute();
                $logStmt->close();
            }
        }

        // Save broadcast entry in `announcements` table
        $ins = $this->db->conn_id->prepare(
            'INSERT INTO announcements (admin_id, title, body, target_users_count, devices_targeted, devices_sent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        if (!$ins) {
            return $this->json_or_redirect(false, 'Unable to save announcement record.', 500);
        }
        $ins->bind_param('issiii', $adminId, $title, $body, $activeUsersCount, $devicesTargeted, $devicesSent);
        $ins->execute();
        $ins->close();

        if ($accessToken) {
            $msg = "Announcement broadcast complete: sent to {$devicesSent} of {$devicesTargeted} registered devices ({$activeUsersCount} active users).";
        } else {
            $msg = "Announcement saved & logged for {$activeUsersCount} active users (FCM push requires firebase-service-account.json on server).";
        }

        return $this->json_or_redirect(true, $msg);
    }

    private function get_audience_summary(): array
    {
        $summary = ['active_users' => 0, 'device_tokens' => 0];

        $s1 = $this->db->conn_id->prepare('SELECT COUNT(*) AS cnt FROM users WHERE role = 0 AND is_blocked = 0');
        if ($s1) {
            $s1->execute();
            $summary['active_users'] = (int) ($s1->get_result()->fetch_assoc()['cnt'] ?? 0);
            $s1->close();
        }

        $s2 = $this->db->conn_id->prepare(
            'SELECT COUNT(*) AS cnt
             FROM device_tokens dt
             INNER JOIN users u ON u.id = dt.user_id
             WHERE u.role = 0 AND u.is_blocked = 0'
        );
        if ($s2) {
            $s2->execute();
            $summary['device_tokens'] = (int) ($s2->get_result()->fetch_assoc()['cnt'] ?? 0);
            $s2->close();
        }

        return $summary;
    }

    private function resolve_service_account_path(): ?string
    {
        $candidates = [
            getenv('FCM_SERVICE_ACCOUNT_PATH') ?: '',
            APPPATH . 'config' . DIRECTORY_SEPARATOR . 'firebase-service-account.json',
            FCPATH . 'firebase-service-account.json',
        ];
        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    private function get_fcm_access_token(): ?string
    {
        $cacheFile = APPPATH . 'cache/fcm_oauth_token.json';
        if (is_file($cacheFile)) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (isset($cached['access_token'], $cached['expires_at']) && $cached['expires_at'] > time()) {
                return $cached['access_token'];
            }
        }

        $saPath = $this->resolve_service_account_path();
        if (!$saPath || !class_exists(JWT::class)) {
            return null;
        }

        $sa = json_decode((string) @file_get_contents($saPath), true);
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            return null;
        }

        $now    = time();
        $claims = [
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ];

        try {
            $assertion = JWT::encode($claims, $sa['private_key'], 'RS256');
        } catch (Throwable $e) {
            return null;
        }

        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $assertion,
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            return null;
        }

        $tokenData = json_decode($response, true);
        if (empty($tokenData['access_token'])) {
            return null;
        }

        @file_put_contents($cacheFile, json_encode([
            'access_token' => $tokenData['access_token'],
            'expires_at'   => $now + 3300,
        ]));

        return $tokenData['access_token'];
    }

    private function json_or_redirect(bool $status, string $message, int $httpCode = 200): void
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
        redirect($this->admin_url('announcements'));
    }
}
