<?php
defined('BASEPATH') or exit('No direct script access allowed');

// Ensure Composer autoload is loaded if present
if (file_exists(FCPATH . 'vendor/autoload.php')) {
    require_once FCPATH . 'vendor/autoload.php';
}

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;

/**
 * WhatsApp-like 1-to-1 Chat Backend API Controller
 *
 * COMPLETE ENDPOINTS REFERENCE:
 * ---------------------------------------------------------------------------------------------------------------------
 * Method | Endpoint                   | Auth? | Parameters / Description
 * ---------------------------------------------------------------------------------------------------------------------
 * GET    | /api/install                | No    | None. Creates DB tables & upload folders.
 * POST   | /api/register               | No    | name, email|mobile (min 1 required), password (min 6).
 * POST   | /api/login                  | No    | login (email/mobile), password, [fcm_token], [device_info].
 * POST   | /api/logout                 | Yes   | [fcm_token]. Deletes device token and sets is_online = 0.
 * GET    | /api/profile                | Yes   | Returns authenticated user profile.
 * POST   | /api/update_profile         | Yes   | [name], [about], [email], [mobile], [password], [old_password].
 * POST   | /api/update_profile_image   | Yes   | image (multipart file: jpg/png/webp, max 2MB).
 * POST   | /api/save_token             | Yes   | fcm_token, [device_info].
 * GET    | /api/users                  | Yes   | Returns all users except current user with live status.
 * GET    | /api/conversations          | Yes   | Returns conversations with last message, unread count & partner info.
 * GET    | /api/messages               | Yes   | other_user_id | conversation_id, [after_id], [before_id], [limit].
 * POST   | /api/send_message           | Yes   | receiver_id, message_text.
 * POST   | /api/send_media             | Yes   | receiver_id, file (multipart: jpg/png/webp/mp4 <= 2MB), [caption].
 * POST   | /api/mark_read              | Yes   | other_user_id. Marks all messages from that user as read.
 * POST   | /api/heartbeat              | Yes   | Keeps online status active and updates last_seen timestamp.
 * GET    | /api/user_status            | Yes   | other_user_id. Returns live is_online and last_seen.
 * ---------------------------------------------------------------------------------------------------------------------
 */
class Api extends CI_Controller
{
    // =========================================================================
    // CONFIGURATION CONSTANTS
    // =========================================================================
    // Cryptographically secure 256-bit (32-byte / 64-hex) secret key for HS256 JWT tokens.
    // Can also be set/overridden in production via the JWT_SECRET environment variable.
    const JWT_SECRET               = 'f26f33cb5fcdf5eb5c0a14b296f9622639cf9ebcfb13c5ea9d3cc9d9a3ffd9a7';
    // Permanent session: 100 years expiry (36500 days) so users stay permanently logged in like WhatsApp/Telegram
    const JWT_EXPIRY_DAYS          = 36500;
    const FCM_PROJECT_ID           = 'chat-app-test-4bbab';
    // Service account filename or relative path.
    // Dynamic resolution in get_fcm_service_account_path() works across local XAMPP and live production servers.
    const FCM_SERVICE_ACCOUNT_PATH = 'firebase-service-account.json';
    const NOTIFICATIONS_ENABLED    = true; // Push notifications enabled (new-account registration broadcast remains disabled)
    const MAX_UPLOAD_BYTES         = 2097152; // 2MB
    const MAX_POST_UPLOAD_BYTES    = 5242880; // 5MB
    const UPLOAD_PROFILE_DIR       = 'uploads/profile/';
    const UPLOAD_CHAT_DIR          = 'uploads/chat/';
    const UPLOAD_POSTS_DIR         = 'uploads/posts/';

    /**
     * Constructor
     */
    public function __construct()
    {
        parent::__construct();

        // Load built-in CodeIgniter database & URL helper
        $this->load->database();
        $this->load->helper('url');

        // Handle CORS headers and OPTIONS preflight
        $this->handle_cors();

        // Ensure upload directories and index protection exist
        $this->ensure_directories();

        // Ensure database schema migrations exist
        $this->ensure_schema();
    }

    // =========================================================================
    // 1. SYSTEM & INSTALLATION
    // =========================================================================

    /**
     * GET api/install
     * Verifies storage directories and checks database connectivity/tables.
     */
    public function install()
    {
        $this->ensure_directories();

        $required_tables = ['users', 'device_tokens', 'conversations', 'messages', 'notification_logs'];
        $existing_tables = $this->db->list_tables();
        $missing         = array_values(array_diff($required_tables, $existing_tables));

        if (!empty($missing)) {
            $this->response(false, 'Database tables missing. Please run the SQL schema in MySQL/phpMyAdmin.', [
                'missing_tables'  => $missing,
                'existing_tables' => $existing_tables
            ], 422);
        }

        $this->response(true, 'Database connection and storage directories verified successfully', [
            'tables' => $existing_tables
        ], 200);
    }

    // =========================================================================
    // 2. AUTHENTICATION ENDPOINTS
    // =========================================================================

    /**
     * POST api/register
     * Register a new user and generate a JWT token.
     */
    public function register()
    {
        $name        = $this->get_input('name');
        $username    = $this->normalize_username($this->get_input('username'));
        $email       = $this->get_input('email');
        $mobile      = $this->get_input('mobile');
        $password    = $this->get_input('password');
        $fcm_token   = $this->get_input('fcm_token');
        $device_info = $this->get_input('device_info');

        if (empty($name)) {
            $this->response(false, 'Name is required', null, 422);
        }

        if (empty($username)) {
            $this->response(false, 'Username is required', null, 422);
        }

        if (!$this->validate_username($username)) {
            $this->response(false, 'Username must be 3-30 characters and contain only lowercase letters, numbers, dots, or underscores', null, 422);
        }

        $username_count = $this->db->where('username', $username)->count_all_results('users');
        if ($username_count > 0) {
            $this->response(false, 'Username is already taken', null, 422);
        }

        if (empty($email) && empty($mobile)) {
            $this->response(false, 'At least one contact method (email or mobile) is required', null, 422);
        }

        if (!empty($email)) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->response(false, 'Invalid email format', null, 422);
            }
            $count = $this->db->where('email', $email)->count_all_results('users');
            if ($count > 0) {
                $this->response(false, 'Email is already registered', null, 422);
            }
        }

        if (!empty($mobile)) {
            if (!preg_match('/^[0-9+\-\s()]{7,25}$/', $mobile)) {
                $this->response(false, 'Invalid mobile number format', null, 422);
            }
            $count = $this->db->where('mobile', $mobile)->count_all_results('users');
            if ($count > 0) {
                $this->response(false, 'Mobile number is already registered', null, 422);
            }
        }

        if (empty($password) || strlen($password) < 6) {
            $this->response(false, 'Password must be at least 6 characters long', null, 422);
        }

        $now = date('Y-m-d H:i:s');
        $user_data = [
            'name'          => $name,
            'username'      => $username,
            'email'         => !empty($email) ? strtolower($email) : null,
            'mobile'        => !empty($mobile) ? $mobile : null,
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
            'profile_image' => null,
            'about'         => 'Hey there! I am using this app',
            'last_seen'     => $now,
            'is_online'     => 1,
            'created_at'    => $now,
            'updated_at'    => $now
        ];

        $this->db->insert('users', $user_data);
        $user_id = $this->db->insert_id();

        if (!$user_id) {
            $this->response(false, 'Registration failed. Could not create account.', null, 500);
        }

        $user = $this->db->where('id', $user_id)->get('users')->row_array();
        $token = $this->generate_jwt($user_id);

        // Automatically save FCM device token if provided during registration
        if (!empty($fcm_token)) {
            $this->db->where('fcm_token', $fcm_token)->delete('device_tokens');
            $this->db->insert('device_tokens', [
                'user_id'     => $user_id,
                'fcm_token'   => $fcm_token,
                'device_info' => $device_info ?: null,
                'updated_at'  => $now
            ]);
        }

        // Note: New-user broadcast notification intentionally disabled so existing users are not notified on sign-up.

        $this->response(true, 'User registered successfully', [
            'user'                 => $this->format_user($user),
            'token'                => $token,
            'fcm_token_registered' => !empty($fcm_token)
        ], 201);
    }

    /**
     * POST api/login
     * Login via username, email, or mobile and issue a JWT token.
     */
    public function login()
    {
        $login       = $this->get_input('login');
        $password    = $this->get_input('password');
        $fcm_token   = $this->get_input('fcm_token');
        $device_info = $this->get_input('device_info');

        if (empty($login) || empty($password)) {
            $this->response(false, 'Login identifier and password are required', null, 422);
        }

        $normalized_username = $this->normalize_username($login);

        // Auto-detect login identifier: check username, email, or mobile
        $user = $this->db->group_start()
            ->where('email', strtolower($login))
            ->or_where('mobile', $login)
            ->or_where('username', $normalized_username)
            ->group_end()
            ->get('users')
            ->row_array();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->response(false, 'Invalid login credentials', null, 401);
        }

        // Admin accounts (role = 1) must sign in via the web Admin Panel only
        if ((int)($user['role'] ?? 0) === 1) {
            $this->response(false, 'Admin accounts cannot log in to the mobile chat app.', null, 403);
        }

        // Blocked users must not be able to log in
        if ((int)($user['is_blocked'] ?? 0) === 1) {
            $this->response(false, 'Your account has been blocked by an administrator.', ['blocked' => true], 403);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->where('id', $user['id'])->update('users', [
            'is_online' => 1,
            'last_seen' => $now
        ]);

        // Save FCM token if provided (token belongs to only one user at a time)
        if (!empty($fcm_token)) {
            $this->db->where('fcm_token', $fcm_token)->delete('device_tokens');
            $this->db->insert('device_tokens', [
                'user_id'     => $user['id'],
                'fcm_token'   => $fcm_token,
                'device_info' => $device_info ?: null,
                'updated_at'  => $now
            ]);
        }

        $token = $this->generate_jwt($user['id']);

        $user['is_online'] = 1;
        $user['last_seen'] = $now;

        $this->response(true, 'Login successful', [
            'user'                 => $this->format_user($user),
            'token'                => $token,
            'fcm_token_registered' => !empty($fcm_token)
        ], 200);
    }

    /**
     * POST api/logout
     * Unregisters device token and sets is_online = 0.
     */
    public function logout()
    {
        $user = $this->authenticate();
        $fcm_token = $this->get_input('fcm_token');

        if (!empty($fcm_token)) {
            $this->db->where('user_id', $user['id'])
                ->where('fcm_token', $fcm_token)
                ->delete('device_tokens');
        } else {
            // If no specific token passed, clear all device tokens for this user
            $this->db->where('user_id', $user['id'])->delete('device_tokens');
        }

        $this->db->where('id', $user['id'])->update('users', [
            'is_online' => 0,
            'last_seen' => date('Y-m-d H:i:s')
        ]);

        $this->response(true, 'Logged out successfully', null, 200);
    }

    /**
     * POST api/change_password
     * Authenticated endpoint to change the current user's password.
     * Parameters: old_password, new_password, [confirm_password]
     */
    public function change_password()
    {
        $user             = $this->authenticate();
        $old_password     = $this->get_input('old_password');
        $new_password     = $this->get_input('new_password');
        $confirm_password = $this->get_input('confirm_password');

        if (empty($old_password)) {
            $this->response(false, 'Current password is required', null, 422);
        }

        if (!password_verify($old_password, $user['password_hash'])) {
            $this->response(false, 'Current password is incorrect', null, 400);
        }

        if (empty($new_password) || strlen($new_password) < 6) {
            $this->response(false, 'New password must be at least 6 characters long', null, 422);
        }

        if ($old_password === $new_password) {
            $this->response(false, 'New password must be different from current password', null, 400);
        }

        if ($confirm_password !== null && $confirm_password !== '' && $confirm_password !== $new_password) {
            $this->response(false, 'New password and confirmation do not match', null, 422);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->where('id', $user['id'])->update('users', [
            'password_hash' => password_hash($new_password, PASSWORD_BCRYPT),
            'updated_at'    => $now
        ]);

        $this->response(true, 'Password changed successfully', [
            'user_id'    => (int)$user['id'],
            'updated_at' => $now
        ], 200);
    }

    /**
     * POST api/forgot_password
     * Resets user password by email or mobile.
     */
    public function forgot_password()
    {
        $login        = $this->get_input('login');
        $new_password = $this->get_input('new_password');

        if (empty($login)) {
            $this->response(false, 'Email or mobile number is required', null, 422);
        }

        if (empty($new_password) || strlen($new_password) < 6) {
            $this->response(false, 'New password must be at least 6 characters long', null, 422);
        }

        $normalized_username = $this->normalize_username($login);
        $user = $this->db->group_start()
            ->where('email', strtolower($login))
            ->or_where('mobile', $login)
            ->or_where('username', $normalized_username)
            ->group_end()
            ->get('users')
            ->row_array();

        if (!$user) {
            $this->response(false, 'No user found with the provided username, email, or mobile number', null, 404);
        }

        $this->db->where('id', $user['id'])->update('users', [
            'password_hash' => password_hash($new_password, PASSWORD_BCRYPT),
            'updated_at'    => date('Y-m-d H:i:s')
        ]);

        $this->response(true, 'Password has been reset successfully. Please login with your new password.', [
            'user_id' => (int)$user['id']
        ], 200);
    }

    // =========================================================================
    // 3. PROFILE & DEVICE MANAGEMENT
    // =========================================================================

    /**
     * GET api/profile
     * Returns authenticated user profile.
     */
    public function profile()
    {
        $user = $this->authenticate();
        $this->response(true, 'Profile retrieved successfully', [
            'user' => $this->format_user($user)
        ], 200);
    }

    /**
     * POST api/update_profile
     * Updates name, about, email, mobile, and optionally password.
     */
    public function update_profile()
    {
        $user = $this->authenticate();

        $name         = $this->get_input('name');
        $username     = $this->get_input('username');
        $about        = $this->get_input('about');
        $email        = $this->get_input('email');
        $mobile       = $this->get_input('mobile');
        $password     = $this->get_input('password');
        $old_password = $this->get_input('old_password');

        $updates = [];

        if ($name !== null) {
            if (empty($name)) {
                $this->response(false, 'Name cannot be empty', null, 422);
            }
            $updates['name'] = $name;
        }

        if ($username !== null) {
            $clean_username = $this->normalize_username($username);
            if ($clean_username !== strtolower((string)($user['username'] ?? ''))) {
                if (empty($clean_username) || !$this->validate_username($clean_username)) {
                    $this->response(false, 'Username must be 3-30 characters and contain only lowercase letters, numbers, dots, or underscores', null, 422);
                }
                $exists = $this->db->where('username', $clean_username)
                    ->where('id !=', $user['id'])
                    ->count_all_results('users');
                if ($exists > 0) {
                    $this->response(false, 'Username is already taken by another account', null, 422);
                }
                $updates['username'] = $clean_username;
            }
        }

        if ($about !== null) {
            $updates['about'] = substr($about, 0, 255);
        }

        if ($email !== null && strtolower($email) !== strtolower((string)$user['email'])) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->response(false, 'Invalid email format', null, 422);
            }
            $exists = $this->db->where('email', strtolower($email))
                ->where('id !=', $user['id'])
                ->count_all_results('users');
            if ($exists > 0) {
                $this->response(false, 'Email is already taken by another account', null, 422);
            }
            $updates['email'] = strtolower($email);
        }

        if ($mobile !== null && $mobile !== (string)$user['mobile']) {
            if (!preg_match('/^[0-9+\-\s()]{7,25}$/', $mobile)) {
                $this->response(false, 'Invalid mobile number format', null, 422);
            }
            $exists = $this->db->where('mobile', $mobile)
                ->where('id !=', $user['id'])
                ->count_all_results('users');
            if ($exists > 0) {
                $this->response(false, 'Mobile number is already taken by another account', null, 422);
            }
            $updates['mobile'] = $mobile;
        }

        if ($password !== null) {
            if (empty($old_password) || !password_verify($old_password, $user['password_hash'])) {
                $this->response(false, 'Current password is required and must be correct to set a new password', null, 400);
            }
            if (strlen($password) < 6) {
                $this->response(false, 'New password must be at least 6 characters long', null, 422);
            }
            $updates['password_hash'] = password_hash($password, PASSWORD_BCRYPT);
        }

        if (!empty($updates)) {
            $updates['updated_at'] = date('Y-m-d H:i:s');
            $this->db->where('id', $user['id'])->update('users', $updates);
            $user = $this->db->where('id', $user['id'])->get('users')->row_array();
        }

        $this->response(true, 'Profile updated successfully', [
            'user' => $this->format_user($user)
        ], 200);
    }

    /**
     * POST api/update_profile_image
     * Uploads avatar (jpg/png/webp <= 2MB), deletes old file, returns full URL.
     */
    public function update_profile_image()
    {
        $user = $this->authenticate();

        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $this->response(false, 'Please select a valid image file to upload', null, 422);
        }

        if ($_FILES['image']['size'] > self::MAX_UPLOAD_BYTES) {
            $this->response(false, 'Profile image must not exceed 2MB', null, 422);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($_FILES['image']['tmp_name']);

        $allowed_mimes = [
            'image/jpeg'  => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png'   => 'png',
            'image/webp'  => 'webp'
        ];

        if (!isset($allowed_mimes[$mime])) {
            $this->response(false, 'Invalid image format. Allowed formats: JPG, PNG, WEBP', null, 422);
        }

        $extension = $allowed_mimes[$mime];
        $filename  = bin2hex(random_bytes(16)) . '.' . $extension;
        $target    = FCPATH . self::UPLOAD_PROFILE_DIR . $filename;

        // Delete old profile image if it exists in the uploads directory
        if (!empty($user['profile_image'])) {
            $old_path = FCPATH . ltrim($user['profile_image'], '/');
            if (file_exists($old_path) && is_file($old_path)) {
                $real_dir = realpath(FCPATH . self::UPLOAD_PROFILE_DIR);
                $real_old = realpath($old_path);
                if ($real_dir && $real_old && strpos($real_old, $real_dir) === 0) {
                    @unlink($real_old);
                }
            }
        }

        if (!move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
            $this->response(false, 'Failed to save uploaded image to disk', null, 500);
        }

        $rel_path = self::UPLOAD_PROFILE_DIR . $filename;
        $this->db->where('id', $user['id'])->update('users', [
            'profile_image' => $rel_path,
            'updated_at'    => date('Y-m-d H:i:s')
        ]);

        $user['profile_image'] = $rel_path;

        $this->response(true, 'Profile image updated successfully', [
            'profile_image' => base_url($rel_path),
            'user'          => $this->format_user($user)
        ], 200);
    }

    /**
     * POST api/save_token
     * Register or update an FCM device token.
     */
    public function save_token()
    {

        $user        = $this->authenticate();
        $fcm_token   = $this->get_input('fcm_token');
        $device_info = $this->get_input('device_info');

        if (empty($fcm_token)) {
            $this->response(false, 'FCM token is required', null, 422);
        }

        $now = date('Y-m-d H:i:s');
        // Ensure a token belongs to only one user at a time
        $this->db->where('fcm_token', $fcm_token)->delete('device_tokens');
        $this->db->insert('device_tokens', [
            'user_id'     => $user['id'],
            'fcm_token'   => $fcm_token,
            'device_info' => $device_info ?: null,
            'updated_at'  => $now
        ]);

        $this->response(true, 'Device token registered successfully', [
            'fcm_token' => $fcm_token
        ], 200);
    }

    /**
     * GET api/check_device_token
     * Check if current user has an FCM device token registered.
     */
    public function check_device_token()
    {
        $user   = $this->authenticate();
        $tokens = $this->db->select('id, fcm_token, device_info, updated_at')
            ->where('user_id', $user['id'])
            ->get('device_tokens')
            ->result_array();

        $this->response(true, 'Device tokens status', [
            'has_token' => !empty($tokens),
            'count'     => count($tokens),
            'tokens'    => $tokens
        ], 200);
    }

    // =========================================================================
    // 4. USERS & CHAT ENDPOINTS
    // =========================================================================

    /**
     * GET api/users
     * Returns all other users with active status, username, and connection status.
     * Supports optional ?q= search query matching username, name, email, or mobile.
     */
    public function users()
    {
        $current_user = $this->authenticate();
        $my_id = (int)$current_user['id'];
        $q = trim((string)$this->get_input('q', ''));
        $clean_q = ltrim($q, '@');

        $this->db->select('id, name, username, profile_image, about, last_seen, is_online')
            ->where('id !=', $my_id)
            ->where('role', 0);

        if ($clean_q !== '') {
            $this->db->group_start()
                ->like('username', $clean_q)
                ->or_like('name', $clean_q)
                ->or_like('email', $clean_q)
                ->or_like('mobile', $clean_q)
                ->group_end();
        }

        $users = $this->db->order_by('name', 'ASC')
            ->get('users')
            ->result_array();

        // Preload all friend_requests involving current user for O(1) lookup
        $reqs = $this->db->group_start()
            ->where('sender_id', $my_id)
            ->or_where('receiver_id', $my_id)
            ->group_end()
            ->get('friend_requests')
            ->result_array();

        $conn_map = [];
        foreach ($reqs as $r) {
            $other_id = ((int)$r['sender_id'] === $my_id) ? (int)$r['receiver_id'] : (int)$r['sender_id'];
            $status = $r['status'];
            if ($status === 'pending') {
                $status = ((int)$r['sender_id'] === $my_id) ? 'pending_sent' : 'pending_received';
            } elseif ($status === 'rejected') {
                $status = 'none';
            }
            $conn_map[$other_id] = [
                'status'     => $status,
                'request_id' => (int)$r['id']
            ];
        }

        $formatted = [];
        foreach ($users as $u) {
            $item = $this->format_user($u);
            $conn = $conn_map[(int)$u['id']] ?? ['status' => 'none', 'request_id' => null];
            $item['connection_status'] = $conn['status'];
            $item['request_id']        = $conn['request_id'];
            $formatted[] = $item;
        }

        $this->response(true, 'Users retrieved successfully', [
            'users' => $formatted
        ], 200);
    }

    /**
     * GET api/user_profile
     * Returns public Instagram-style profile + posts + connection status for any user.
     * Parameters: user_id (or username)
     */
    public function user_profile()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $user_id      = (int)$this->get_input('user_id', 0);
        $username     = $this->normalize_username($this->get_input('username', ''));

        if ($user_id <= 0 && empty($username)) {
            $user_id = $my_id;
        }

        $this->db->select('id, name, username, profile_image, about, last_seen, is_online, created_at')
            ->where('role', 0);
        if ($user_id > 0) {
            $this->db->where('id', $user_id);
        } else {
            $this->db->where('username', $username);
        }
        $target = $this->db->get('users')->row_array();

        if (!$target) {
            $this->response(false, 'User not found', null, 404);
        }

        $target_id = (int)$target['id'];
        $conn = ($target_id === $my_id)
            ? ['status' => 'self', 'request_id' => null]
            : $this->get_connection_info($my_id, $target_id);

        $block = ($target_id === $my_id)
            ? ['blocked_by_me' => false, 'has_blocked_me' => false, 'either_blocked' => false]
            : $this->get_block_status($my_id, $target_id);

        $friends_count = (int)$this->db->where('status', 'accepted')
            ->group_start()
            ->where('sender_id', $target_id)
            ->or_where('receiver_id', $target_id)
            ->group_end()
            ->count_all_results('friend_requests');

        $profile = $this->format_user($target);
        $profile['connection_status'] = $conn['status'];
        $profile['request_id']        = $conn['request_id'];
        $profile['friends_count']     = $friends_count;
        $profile['is_blocked_by_me']  = $block['blocked_by_me'];
        $profile['has_blocked_me']    = $block['has_blocked_me'];
        $profile['is_blocked']        = $block['either_blocked'];

        $this->response(true, 'User profile retrieved successfully', [
            'user'              => $profile,
            'connection_status' => $conn['status'],
            'request_id'        => $conn['request_id'],
            'friends_count'     => $friends_count,
            'is_blocked_by_me'  => $block['blocked_by_me'],
            'has_blocked_me'    => $block['has_blocked_me']
        ], 200);
    }

    /**
     * POST api/send_request
     * Sends an Instagram-style chat/connection request to another user.
     */
    public function send_request()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $receiver_id  = (int)$this->get_input('receiver_id');

        if ($receiver_id <= 0) {
            $this->response(false, 'receiver_id is required', null, 422);
        }
        if ($receiver_id === $my_id) {
            $this->response(false, 'You cannot send a request to yourself', null, 400);
        }

        $receiver = $this->db->select('id, name, username')->where('id', $receiver_id)->get('users')->row_array();
        if (!$receiver) {
            $this->response(false, 'User not found', null, 404);
        }

        $block = $this->get_block_status($my_id, $receiver_id);
        if ($block['either_blocked']) {
            $this->response(false, 'Cannot send a connection request while one of you has blocked the other', null, 403);
        }

        $existing = $this->db->group_start()
            ->group_start()->where('sender_id', $my_id)->where('receiver_id', $receiver_id)->group_end()
            ->or_group_start()->where('sender_id', $receiver_id)->where('receiver_id', $my_id)->group_end()
            ->group_end()
            ->get('friend_requests')
            ->row_array();

        $now = date('Y-m-d H:i:s');

        if ($existing) {
            if ($existing['status'] === 'accepted') {
                $this->response(true, 'You are already connected with this user', [
                    'request_id'        => (int)$existing['id'],
                    'connection_status' => 'accepted'
                ], 200);
            }
            if ($existing['status'] === 'pending') {
                if ((int)$existing['sender_id'] === $my_id) {
                    $this->response(true, 'Connection request already sent', [
                        'request_id'        => (int)$existing['id'],
                        'connection_status' => 'pending_sent'
                    ], 200);
                } else {
                    // Other user already sent a request to me -> auto-accept!
                    $this->db->where('id', $existing['id'])->update('friend_requests', [
                        'status'     => 'accepted',
                        'updated_at' => $now
                    ]);
                    $this->response(true, 'Connection request accepted! You can now message and call each other.', [
                        'request_id'        => (int)$existing['id'],
                        'connection_status' => 'accepted'
                    ], 200);
                }
            }
            // Previously rejected -> reset to pending from current user
            $this->db->where('id', $existing['id'])->update('friend_requests', [
                'sender_id'   => $my_id,
                'receiver_id' => $receiver_id,
                'status'      => 'pending',
                'updated_at'  => $now
            ]);
            $req_id = (int)$existing['id'];
        } else {
            $this->db->insert('friend_requests', [
                'sender_id'   => $my_id,
                'receiver_id' => $receiver_id,
                'status'      => 'pending',
                'created_at'  => $now,
                'updated_at'  => $now
            ]);
            $req_id = (int)$this->db->insert_id();
        }

        $this->send_fcm_notification($receiver_id, 'Connection Request', "{$current_user['name']} sent you a request", [
            'type'        => 'friend_request',
            'sender_id'   => (string)$my_id,
            'sender_name' => (string)$current_user['name'],
            'request_id'  => (string)$req_id
        ]);

        $this->response(true, 'Request sent successfully', [
            'request_id'        => $req_id,
            'connection_status' => 'pending_sent'
        ], 201);
    }

    /**
     * POST api/respond_request
     * Receiver accepts or rejects a pending connection request.
     * Parameters: request_id (or sender_id), action ('accept' | 'reject')
     */
    public function respond_request()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $request_id   = (int)$this->get_input('request_id', 0);
        $sender_id    = (int)$this->get_input('sender_id', 0);
        $action       = strtolower(trim((string)$this->get_input('action', 'accept')));

        if (!in_array($action, ['accept', 'reject'], true)) {
            $this->response(false, 'Invalid action. Use accept or reject', null, 422);
        }

        $req = null;
        if ($request_id > 0) {
            $req = $this->db->where('id', $request_id)->get('friend_requests')->row_array();
        } elseif ($sender_id > 0) {
            $req = $this->db->where('sender_id', $sender_id)
                ->where('receiver_id', $my_id)
                ->get('friend_requests')
                ->row_array();
        } else {
            $this->response(false, 'request_id or sender_id is required', null, 422);
        }

        if (!$req) {
            $this->response(false, 'Connection request not found', null, 404);
        }

        if ((int)$req['receiver_id'] !== $my_id) {
            $this->response(false, 'Only the recipient can respond to this request', null, 403);
        }

        $new_status = ($action === 'accept') ? 'accepted' : 'rejected';
        $now = date('Y-m-d H:i:s');

        $this->db->where('id', $req['id'])->update('friend_requests', [
            'status'     => $new_status,
            'updated_at' => $now
        ]);

        if ($action === 'accept') {
            $this->send_fcm_notification((int)$req['sender_id'], 'Request Accepted', "{$current_user['name']} accepted your connection request", [
                'type'        => 'request_accepted',
                'sender_id'   => (string)$my_id,
                'sender_name' => (string)$current_user['name'],
                'request_id'  => (string)$req['id']
            ]);
        }

        $this->response(true, $action === 'accept' ? 'Request accepted! You can now chat and call.' : 'Request declined', [
            'request_id'        => (int)$req['id'],
            'connection_status' => ($new_status === 'accepted') ? 'accepted' : 'none'
        ], 200);
    }

    /**
     * POST api/cancel_request
     * Sender cancels a pending outgoing connection request.
     * Parameters: request_id (or receiver_id)
     */
    public function cancel_request()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $request_id   = (int)$this->get_input('request_id', 0);
        $receiver_id  = (int)$this->get_input('receiver_id', 0);

        $this->db->where('sender_id', $my_id)->where('status', 'pending');
        if ($request_id > 0) {
            $this->db->where('id', $request_id);
        } elseif ($receiver_id > 0) {
            $this->db->where('receiver_id', $receiver_id);
        } else {
            $this->response(false, 'request_id or receiver_id is required', null, 422);
        }

        $req = $this->db->get('friend_requests')->row_array();
        if (!$req) {
            $this->response(false, 'Pending request not found', null, 404);
        }

        $this->db->where('id', $req['id'])->delete('friend_requests');

        $this->response(true, 'Request cancelled', [
            'connection_status' => 'none'
        ], 200);
    }

    /**
     * GET api/requests
     * Returns incoming and outgoing pending connection requests for current user.
     */
    public function requests()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];

        $incoming_rows = $this->db->select('fr.id AS request_id, fr.sender_id, fr.created_at, u.id, u.name, u.username, u.profile_image, u.about, u.is_online, u.last_seen')
            ->from('friend_requests fr')
            ->join('users u', 'u.id = fr.sender_id', 'inner')
            ->where('fr.receiver_id', $my_id)
            ->where('fr.status', 'pending')
            ->order_by('fr.created_at', 'DESC')
            ->get()
            ->result_array();

        $outgoing_rows = $this->db->select('fr.id AS request_id, fr.receiver_id, fr.created_at, u.id, u.name, u.username, u.profile_image, u.about, u.is_online, u.last_seen')
            ->from('friend_requests fr')
            ->join('users u', 'u.id = fr.receiver_id', 'inner')
            ->where('fr.sender_id', $my_id)
            ->where('fr.status', 'pending')
            ->order_by('fr.created_at', 'DESC')
            ->get()
            ->result_array();

        $incoming = [];
        foreach ($incoming_rows as $r) {
            $req_id = (int)$r['request_id'];
            $created = $r['created_at'];
            $u = $this->format_user($r);
            $u['request_id']   = $req_id;
            $u['requested_at'] = $created;
            $u['connection_status'] = 'pending_received';
            $incoming[] = $u;
        }

        $outgoing = [];
        foreach ($outgoing_rows as $r) {
            $req_id = (int)$r['request_id'];
            $created = $r['created_at'];
            $u = $this->format_user($r);
            $u['request_id']   = $req_id;
            $u['requested_at'] = $created;
            $u['connection_status'] = 'pending_sent';
            $outgoing[] = $u;
        }

        $this->response(true, 'Requests retrieved successfully', [
            'incoming'       => $incoming,
            'outgoing'       => $outgoing,
            'incoming_count' => count($incoming)
        ], 200);
    }

    /**
     * GET api/conversations
     * Returns all conversations ordered by recent activity with unread counts.
     */
    public function conversations()
    {
        $current_user = $this->authenticate();
        $my_id = (int)$current_user['id'];

        $sql = "SELECT c.id AS conversation_id, c.user1_id, c.user2_id, c.last_message_id, c.updated_at,
                       u.id AS partner_id, u.name AS partner_name, u.username AS partner_username,
                       u.email AS partner_email, u.mobile AS partner_mobile, u.profile_image AS partner_profile_image,
                       u.about AS partner_about, u.last_seen AS partner_last_seen, u.is_online AS partner_is_online,
                       m.id AS msg_id, m.sender_id AS msg_sender_id, m.receiver_id AS msg_receiver_id,
                       m.message_type AS msg_type, m.message_text AS msg_text, m.media_url AS msg_media_url,
                       m.media_size AS msg_media_size, m.status AS msg_status, m.created_at AS msg_created_at,
                       m.is_edited AS msg_is_edited, m.is_deleted AS msg_is_deleted,
                       m.deleted_by_sender AS msg_deleted_by_sender, m.deleted_by_receiver AS msg_deleted_by_receiver,
                       (SELECT COUNT(*) FROM messages msg 
                        WHERE msg.conversation_id = c.id 
                          AND msg.receiver_id = ? 
                          AND msg.status != 'read') AS unread_count
                FROM conversations c
                INNER JOIN users u ON u.id = IF(c.user1_id = ?, c.user2_id, c.user1_id)
                LEFT JOIN messages m ON m.id = c.last_message_id
                WHERE c.user1_id = ? OR c.user2_id = ?
                ORDER BY c.updated_at DESC";

        $rows = $this->db->query($sql, [$my_id, $my_id, $my_id, $my_id])->result_array();

        $archivedDirectIds = [];
        if ($this->db->table_exists('archived_chats')) {
            $archRows = $this->db->select('target_id')
                ->where('user_id', $my_id)
                ->where('chat_type', 'direct')
                ->get('archived_chats')
                ->result_array();
            foreach ($archRows as $ar) {
                $archivedDirectIds[(int)$ar['target_id']] = true;
            }
        }

        $mutedDirectIds = [];
        if ($this->db->table_exists('chat_mutes')) {
            $muteRows = $this->db->select('target_id')
                ->where('user_id', $my_id)
                ->where('chat_type', 'direct')
                ->get('chat_mutes')
                ->result_array();
            foreach ($muteRows as $mr) {
                $mutedDirectIds[(int)$mr['target_id']] = true;
            }
        }

        $clearedDirectMap = [];
        if ($this->db->table_exists('cleared_chats')) {
            $clrRows = $this->db->select('target_id, cleared_before_id')
                ->where('user_id', $my_id)
                ->where('chat_type', 'direct')
                ->get('cleared_chats')
                ->result_array();
            foreach ($clrRows as $cr) {
                $clearedDirectMap[(int)$cr['target_id']] = (int)$cr['cleared_before_id'];
            }
        }

        $blockedByMeIds = [];
        $blockedMeIds   = [];
        if ($this->db->table_exists('blocked_users')) {
            $bRows = $this->db->group_start()
                ->where('blocker_id', $my_id)
                ->or_where('blocked_id', $my_id)
                ->group_end()
                ->get('blocked_users')
                ->result_array();
            foreach ($bRows as $br) {
                if ((int)$br['blocker_id'] === $my_id) {
                    $blockedByMeIds[(int)$br['blocked_id']] = true;
                } else {
                    $blockedMeIds[(int)$br['blocker_id']] = true;
                }
            }
        }

        $list = [];
        foreach ($rows as $r) {
            $partner_online = (int)$r['partner_is_online'];
            if ($partner_online === 1 && !empty($r['partner_last_seen'])) {
                if ((time() - strtotime($r['partner_last_seen'])) > 60) {
                    $partner_online = 0;
                }
            }

            $pid  = (int)$r['partner_id'];
            $cid  = (int)$r['conversation_id'];
            $conn = $this->get_connection_info($my_id, $pid);
            $isBlockedByMe = isset($blockedByMeIds[$pid]);
            $hasBlockedMe  = isset($blockedMeIds[$pid]);

            $partner = [
                'id'                => $pid,
                'name'              => $r['partner_name'],
                'username'          => $r['partner_username'] ?? null,
                'email'             => $r['partner_email'],
                'mobile'            => $r['partner_mobile'],
                'profile_image'     => !empty($r['partner_profile_image']) ? base_url($r['partner_profile_image']) : null,
                'about'             => $r['partner_about'],
                'last_seen'         => $r['partner_last_seen'],
                'is_online'         => $partner_online,
                'connection_status' => $conn['status'],
                'request_id'        => $conn['request_id'],
                'is_blocked_by_me'  => $isBlockedByMe,
                'has_blocked_me'    => $hasBlockedMe,
                'is_blocked'        => ($isBlockedByMe || $hasBlockedMe),
            ];

            $clearedBefore = $clearedDirectMap[$cid] ?? 0;
            $last_message  = null;
            if (!empty($r['msg_id']) && (int)$r['msg_id'] > $clearedBefore) {
                $is_msg_deleted = !empty($r['msg_is_deleted']);
                $deleted_for_me = ((int)$r['msg_sender_id'] === $my_id && !empty($r['msg_deleted_by_sender'])) ||
                    ((int)$r['msg_receiver_id'] === $my_id && !empty($r['msg_deleted_by_receiver']));

                if (!$deleted_for_me) {
                    $last_message = [
                        'id'           => (int)$r['msg_id'],
                        'sender_id'    => (int)$r['msg_sender_id'],
                        'receiver_id'  => (int)$r['msg_receiver_id'],
                        'message_type' => $r['msg_type'],
                        'message_text' => $is_msg_deleted ? 'This message was deleted' : $r['msg_text'],
                        'media_url'    => ($is_msg_deleted || empty($r['msg_media_url'])) ? null : base_url($r['msg_media_url']),
                        'media_size'   => $is_msg_deleted ? 0 : (int)$r['msg_media_size'],
                        'status'       => $r['msg_status'],
                        'created_at'   => $r['msg_created_at'],
                        'is_edited'    => (bool)(!empty($r['msg_is_edited']) && !$is_msg_deleted),
                        'is_deleted'   => (bool)$is_msg_deleted
                    ];
                }
            }

            $list[] = [
                'id'           => $cid,
                'partner'      => $partner,
                'last_message' => $last_message,
                'unread_count' => $clearedBefore > 0 ? 0 : (int)$r['unread_count'],
                'is_archived'  => isset($archivedDirectIds[$cid]),
                'is_muted'     => isset($mutedDirectIds[$cid]),
                'updated_at'   => $r['updated_at']
            ];
        }

        $this->response(true, 'Conversations retrieved successfully', [
            'conversations' => $list
        ], 200);
    }

    /**
     * GET api/messages
     * Fetches messages in ascending order. Marks newly fetched 'sent' messages as 'delivered'.
     */
    public function messages()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id = (int)$current_user['id'];

        $conversation_id = $this->get_input('conversation_id');
        $other_user_id   = $this->get_input('other_user_id');
        $after_id        = (int)$this->get_input('after_id', 0);
        $before_id       = (int)$this->get_input('before_id', 0);
        $limit           = (int)$this->get_input('limit', 50);

        if ($limit <= 0 || $limit > 100) {
            $limit = 50;
        }

        $conv_id = null;
        if (!empty($conversation_id)) {
            $conv = $this->db->where('id', (int)$conversation_id)->get('conversations')->row_array();
            if (!$conv || ($conv['user1_id'] != $my_id && $conv['user2_id'] != $my_id)) {
                $this->response(false, 'Conversation not found or access denied', null, 404);
            }
            $conv_id = (int)$conv['id'];
        } elseif (!empty($other_user_id)) {
            $other_id = (int)$other_user_id;
            $u1 = min($my_id, $other_id);
            $u2 = max($my_id, $other_id);
            $conv = $this->db->where('user1_id', $u1)->where('user2_id', $u2)->get('conversations')->row_array();
            if (!$conv) {
                $this->response(true, 'No messages found', [
                    'conversation_id' => null,
                    'messages'        => []
                ], 200);
            }
            $conv_id = (int)$conv['id'];
        } else {
            $this->response(false, 'Either other_user_id or conversation_id is required', null, 422);
        }

        // Fetch cleared_before_id BEFORE starting the messages query builder chain!
        $cleared_before_id = 0;
        if ($this->db->table_exists('cleared_chats')) {
            $clr = $this->db->where('user_id', $my_id)
                ->where('chat_type', 'direct')
                ->where('target_id', $conv_id)
                ->get('cleared_chats')
                ->row_array();
            if ($clr && (int)$clr['cleared_before_id'] > 0) {
                $cleared_before_id = (int)$clr['cleared_before_id'];
            }
        }

        // When fetching messages sent to me that are 'sent', mark them 'delivered'
        $this->db->where('conversation_id', $conv_id)
            ->where('receiver_id', $my_id)
            ->where('status', 'sent')
            ->update('messages', ['status' => 'delivered']);

        $this->db->reset_query();
        $this->db->where('conversation_id', $conv_id);
        if ($cleared_before_id > 0) {
            $this->db->where('id >', $cleared_before_id);
        }

        // Exclude messages deleted by current user for "me"
        $this->db->group_start()
            ->where("(sender_id = {$my_id} AND (deleted_by_sender IS NULL OR deleted_by_sender = 0))")
            ->or_where("(receiver_id = {$my_id} AND (deleted_by_receiver IS NULL OR deleted_by_receiver = 0))")
            ->group_end();

        if ($after_id > 0) {
            // Polling forward for new messages
            $this->db->where('id >', $after_id);
            $this->db->order_by('id', 'ASC');
            $this->db->limit($limit);
            $raw_messages = $this->db->get('messages')->result_array();
        } elseif ($before_id > 0) {
            // Pagination scrolling backwards
            $this->db->where('id <', $before_id);
            $this->db->order_by('id', 'DESC');
            $this->db->limit($limit);
            $raw_messages = array_reverse($this->db->get('messages')->result_array());
        } else {
            // Default: most recent messages in ascending order
            $this->db->order_by('id', 'DESC');
            $this->db->limit($limit);
            $raw_messages = array_reverse($this->db->get('messages')->result_array());
        }

        $reply_ids = [];
        foreach ($raw_messages as $rm) {
            if (!empty($rm['reply_to_message_id'])) {
                $reply_ids[] = (int)$rm['reply_to_message_id'];
            }
        }
        $reply_map = $this->format_reply_map($reply_ids);

        $formatted = [];
        foreach ($raw_messages as $m) {
            $is_del = !empty($m['is_deleted']);
            $is_edt = !empty($m['is_edited']) && !$is_del;
            $rid = !empty($m['reply_to_message_id']) ? (int)$m['reply_to_message_id'] : null;
            $formatted[] = [
                'id'                  => (int)$m['id'],
                'conversation_id'     => (int)$m['conversation_id'],
                'sender_id'           => (int)$m['sender_id'],
                'receiver_id'         => (int)$m['receiver_id'],
                'message_type'        => $m['message_type'],
                'message_text'        => $is_del ? 'This message was deleted' : $m['message_text'],
                'media_url'           => ($is_del || empty($m['media_url'])) ? null : base_url($m['media_url']),
                'media_size'          => $is_del ? 0 : (int)$m['media_size'],
                'status'              => $m['status'],
                'created_at'          => $m['created_at'],
                'is_edited'           => (bool)$is_edt,
                'edited_at'           => $m['edited_at'] ?? null,
                'is_deleted'          => (bool)$is_del,
                'reply_to_message_id' => $rid,
                'reply_to'            => ($rid && isset($reply_map[$rid])) ? $reply_map[$rid] : null,
            ];
        }

        $this->response(true, 'Messages retrieved successfully', [
            'conversation_id' => $conv_id,
            'messages'        => $formatted
        ], 200);
    }

    /**
     * POST api/send_message
     * Sends a text message, auto-creates the conversation, and sends an FCM push.
     */
    public function send_message()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $sender_id    = (int)$current_user['id'];
        $receiver_id  = (int)$this->get_input('receiver_id');
        $message_text = (string)$this->get_input('message_text');
        $reply_to_id  = (int)$this->get_input('reply_to_message_id', 0);

        if (empty($receiver_id)) {
            $this->response(false, 'receiver_id is required', null, 422);
        }

        if ($receiver_id === $sender_id) {
            $this->response(false, 'You cannot send a message to yourself', null, 400);
        }

        if ($message_text === '') {
            $this->response(false, 'message_text cannot be empty', null, 422);
        }

        // Validate receiver existence
        $receiver = $this->db->select('id')->where('id', $receiver_id)->get('users')->row_array();
        if (!$receiver) {
            $this->response(false, 'Recipient user not found', null, 404);
        }

        // Check block status
        $block = $this->get_block_status($sender_id, $receiver_id);
        if ($block['either_blocked']) {
            $this->response(false, 'Cannot send message because one of you has blocked the other', null, 403);
        }

        // Instagram-style connection gate: request must be accepted before chatting
        if (!$this->are_users_connected($sender_id, $receiver_id)) {
            $this->response(false, 'Connection request must be accepted before sending messages', null, 403);
        }

        $conv_id = $this->get_or_create_conversation($sender_id, $receiver_id);
        $now     = date('Y-m-d H:i:s');

        $valid_reply_id = null;
        if ($reply_to_id > 0) {
            $ref = $this->db->where('id', $reply_to_id)->where('conversation_id', $conv_id)->get('messages')->row_array();
            if ($ref) {
                $valid_reply_id = (int)$ref['id'];
            }
        }

        // Multi-step DB transaction
        $this->db->trans_start();

        $msg_data = [
            'conversation_id'     => $conv_id,
            'sender_id'           => $sender_id,
            'receiver_id'         => $receiver_id,
            'message_type'        => 'text',
            'message_text'        => $message_text,
            'media_url'           => null,
            'media_size'          => 0,
            'status'              => 'sent',
            'created_at'          => $now
        ];
        if ($this->db->field_exists('reply_to_message_id', 'messages')) {
            $msg_data['reply_to_message_id'] = $valid_reply_id;
        }
        $this->db->insert('messages', $msg_data);
        $message_id = $this->db->insert_id();

        $this->db->where('id', $conv_id)->update('conversations', [
            'last_message_id' => $message_id,
            'updated_at'      => $now
        ]);

        // Clear sender typing indicator upon sending
        if ($this->db->table_exists('typing_status')) {
            $this->db->where('user_id', $sender_id)
                ->where('chat_type', 'direct')
                ->where('target_id', $receiver_id)
                ->delete('typing_status');
        }

        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            $this->response(false, 'Failed to save message', null, 500);
        }

        $msg_data['id'] = (int)$message_id;
        $reply_map = $valid_reply_id ? $this->format_reply_map([$valid_reply_id]) : [];
        $msg_data['reply_to'] = ($valid_reply_id && isset($reply_map[$valid_reply_id])) ? $reply_map[$valid_reply_id] : null;

        // Dispatch FCM push notification unless receiver muted this conversation
        if (!$this->is_chat_muted($receiver_id, 'direct', $conv_id)) {
            $sender_avatar = !empty($current_user['avatar']) ? (string)$current_user['avatar'] : '';
            $this->send_fcm_notification($receiver_id, $current_user['name'], $message_text, [
                'type'            => 'chat',
                'conversation_id' => (string)$conv_id,
                'sender_id'       => (string)$sender_id,
                'sender_name'     => (string)$current_user['name'],
                'sender_avatar'   => $sender_avatar,
                'msg_type'        => 'text',
                'message_id'      => (string)$message_id
            ]);
        }

        $this->response(true, 'Message sent successfully', [
            'message' => $msg_data
        ], 201);
    }

    /**
     * POST api/send_media
     * Uploads media (jpg/png/webp/mp4 <= 2MB), sends message, and triggers FCM.
     */
    public function send_media()
    {
        $current_user = $this->authenticate();
        $sender_id    = (int)$current_user['id'];
        $receiver_id  = (int)$this->get_input('receiver_id');
        $caption      = (string)$this->get_input('caption', '');

        if (empty($receiver_id)) {
            $this->response(false, 'receiver_id is required', null, 422);
        }

        if ($receiver_id === $sender_id) {
            $this->response(false, 'You cannot send media to yourself', null, 400);
        }

        $receiver = $this->db->select('id')->where('id', $receiver_id)->get('users')->row_array();
        if (!$receiver) {
            $this->response(false, 'Recipient user not found', null, 404);
        }

        $this->ensure_schema();
        $reply_to_id = (int)$this->get_input('reply_to_message_id', 0);

        $block = $this->get_block_status($sender_id, $receiver_id);
        if ($block['either_blocked']) {
            $this->response(false, 'Cannot send media because one of you has blocked the other', null, 403);
        }

        // Instagram-style connection gate: request must be accepted before sending media
        if (!$this->are_users_connected($sender_id, $receiver_id)) {
            $this->response(false, 'Connection request must be accepted before sending media', null, 403);
        }

        if (!isset($_FILES['file'])) {
            $this->response(false, 'Please select a valid file to upload', null, 422);
        }
        if ($_FILES['file']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['file']['error'] === UPLOAD_ERR_FORM_SIZE) {
            $this->response(false, 'Media file exceeds maximum allowed size of 2MB', null, 422);
        }
        if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->response(false, 'Please select a valid file to upload', null, 422);
        }

        $file_size = (int)$_FILES['file']['size'];
        if ($file_size > self::MAX_UPLOAD_BYTES) {
            $this->response(false, 'Media file exceeds maximum allowed size of 2MB', null, 422);
        }

        // Verify true MIME type using finfo (with extension fallback for AAC/M4A voice notes)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($_FILES['file']['tmp_name']);
        $orig_ext = strtolower(pathinfo($_FILES['file']['name'] ?? '', PATHINFO_EXTENSION));

        $allowed_mimes = [
            'image/jpeg'       => ['ext' => 'jpg', 'type' => 'image'],
            'image/pjpeg'      => ['ext' => 'jpg', 'type' => 'image'],
            'image/png'        => ['ext' => 'png', 'type' => 'image'],
            'image/webp'       => ['ext' => 'webp', 'type' => 'image'],
            'video/mp4'        => ['ext' => 'mp4', 'type' => 'video'],
            'audio/mp4'        => ['ext' => 'm4a', 'type' => 'audio'],
            'audio/x-m4a'      => ['ext' => 'm4a', 'type' => 'audio'],
            'audio/m4a'        => ['ext' => 'm4a', 'type' => 'audio'],
            'audio/aac'        => ['ext' => 'aac', 'type' => 'audio'],
            'audio/mpeg'       => ['ext' => 'mp3', 'type' => 'audio'],
            'audio/3gpp'       => ['ext' => '3gp', 'type' => 'audio'],
            'audio/ogg'        => ['ext' => 'ogg', 'type' => 'audio'],
            'video/3gpp'       => ['ext' => 'm4a', 'type' => 'audio'],
            'application/octet-stream' => null,
        ];

        $meta = $allowed_mimes[$mime] ?? null;
        if ($mime === 'video/mp4' && in_array($orig_ext, ['m4a', 'aac'], true)) {
            $meta = ['ext' => $orig_ext, 'type' => 'audio'];
        } elseif ($meta === null && in_array($orig_ext, ['m4a', 'aac', 'mp3', '3gp', 'ogg'], true)) {
            $meta = ['ext' => $orig_ext, 'type' => 'audio'];
        }

        if (!$meta) {
            $this->response(false, 'Invalid file format. Allowed: JPG, PNG, WEBP, MP4, M4A, AAC, MP3', null, 422);
        }

        $msg_type     = $meta['type'];
        $filename     = bin2hex(random_bytes(16)) . '.' . $meta['ext'];
        $target_path  = FCPATH . self::UPLOAD_CHAT_DIR . $filename;

        if (!move_uploaded_file($_FILES['file']['tmp_name'], $target_path)) {
            $this->response(false, 'Failed to save media file to server disk', null, 500);
        }

        $rel_media_url = self::UPLOAD_CHAT_DIR . $filename;
        $full_media_url = base_url($rel_media_url);

        $conv_id = $this->get_or_create_conversation($sender_id, $receiver_id);
        $now     = date('Y-m-d H:i:s');

        $valid_reply_id = null;
        if ($reply_to_id > 0) {
            $ref = $this->db->where('id', $reply_to_id)->where('conversation_id', $conv_id)->get('messages')->row_array();
            if ($ref) {
                $valid_reply_id = (int)$ref['id'];
            }
        }

        // Multi-step DB transaction
        $this->db->trans_start();

        $msg_data = [
            'conversation_id'     => $conv_id,
            'sender_id'           => $sender_id,
            'receiver_id'         => $receiver_id,
            'message_type'        => $msg_type,
            'message_text'        => $caption !== '' ? $caption : null,
            'media_url'           => $rel_media_url,
            'media_size'          => $file_size,
            'status'              => 'sent',
            'created_at'          => $now
        ];
        if ($this->db->field_exists('reply_to_message_id', 'messages')) {
            $msg_data['reply_to_message_id'] = $valid_reply_id;
        }
        $this->db->insert('messages', $msg_data);
        $message_id = $this->db->insert_id();

        $this->db->where('id', $conv_id)->update('conversations', [
            'last_message_id' => $message_id,
            'updated_at'      => $now
        ]);

        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            $this->response(false, 'Failed to record media message', null, 500);
        }

        $msg_data['id'] = (int)$message_id;
        $msg_data['media_url'] = $full_media_url;
        $reply_map = $valid_reply_id ? $this->format_reply_map([$valid_reply_id]) : [];
        $msg_data['reply_to'] = ($valid_reply_id && isset($reply_map[$valid_reply_id])) ? $reply_map[$valid_reply_id] : null;

        // Push notification body
        if ($msg_type === 'image') {
            $push_body = '📷 Photo';
        } elseif ($msg_type === 'audio') {
            $push_body = '🎤 Voice message';
        } else {
            $push_body = '🎥 Video';
        }
        if (!empty($caption)) {
            $push_body .= ': ' . $caption;
        }

        if (!$this->is_chat_muted($receiver_id, 'direct', $conv_id)) {
            $sender_avatar = !empty($current_user['avatar']) ? (string)$current_user['avatar'] : '';
            $this->send_fcm_notification($receiver_id, $current_user['name'], $push_body, [
                'type'            => 'chat',
                'conversation_id' => (string)$conv_id,
                'sender_id'       => (string)$sender_id,
                'sender_name'     => (string)$current_user['name'],
                'sender_avatar'   => $sender_avatar,
                'msg_type'        => $msg_type,
                'message_id'      => (string)$message_id
            ]);
        }

        $this->response(true, 'Media sent successfully', [
            'message'   => $msg_data,
            'media_url' => $full_media_url
        ], 201);
    }

    /**
     * POST api/mark_read
     * Sets all messages from other_user to me as "read".
     */
    public function mark_read()
    {
        $current_user  = $this->authenticate();
        $my_id         = (int)$current_user['id'];
        $other_user_id = (int)$this->get_input('other_user_id');

        if (empty($other_user_id)) {
            $this->response(false, 'other_user_id is required', null, 422);
        }

        $this->db->where('sender_id', $other_user_id)
            ->where('receiver_id', $my_id)
            ->where('status !=', 'read')
            ->update('messages', ['status' => 'read']);

        $affected = $this->db->affected_rows();

        $this->response(true, 'Messages marked as read', [
            'marked_count' => (int)$affected
        ], 200);
    }

    /**
     * POST api/edit_message
     * Edit text content of an existing message sent by current user.
     * Parameters: message_id (int), message_text (string)
     */
    public function edit_message()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $message_id   = (int)$this->get_input('message_id');
        $message_text = trim((string)$this->get_input('message_text'));

        if (empty($message_id)) {
            $this->response(false, 'message_id is required', null, 422);
        }

        if ($message_text === '') {
            $this->response(false, 'message_text cannot be empty', null, 422);
        }

        $msg = $this->db->where('id', $message_id)->get('messages')->row_array();
        if (!$msg) {
            $this->response(false, 'Message not found', null, 404);
        }

        if ((int)$msg['sender_id'] !== $my_id) {
            $this->response(false, 'You can only edit your own messages', null, 403);
        }

        if (!empty($msg['group_id'])) {
            $membership = $this->db->where('group_id', (int)$msg['group_id'])
                ->where('user_id', $my_id)
                ->where('status', 'active')
                ->get('group_members')
                ->row_array();
            if (!$membership) {
                $this->response(false, 'You must be an active member of this group', null, 403);
            }
        }

        if (!empty($msg['is_deleted'])) {
            $this->response(false, 'Deleted messages cannot be edited', null, 400);
        }

        if ($msg['message_type'] !== 'text') {
            $this->response(false, 'Only text messages can be edited', null, 400);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->where('id', $message_id)->update('messages', [
            'message_text' => $message_text,
            'is_edited'    => 1,
            'edited_at'    => $now
        ]);

        $updated_msg = $this->db->where('id', $message_id)->get('messages')->row_array();
        $reply_map = !empty($updated_msg['reply_to_message_id'])
            ? $this->format_reply_map([(int)$updated_msg['reply_to_message_id']])
            : [];
        $rid = !empty($updated_msg['reply_to_message_id']) ? (int)$updated_msg['reply_to_message_id'] : null;

        $formatted = [
            'id'                  => (int)$updated_msg['id'],
            'conversation_id'     => !empty($updated_msg['conversation_id']) ? (int)$updated_msg['conversation_id'] : null,
            'group_id'            => !empty($updated_msg['group_id']) ? (int)$updated_msg['group_id'] : null,
            'sender_id'           => (int)$updated_msg['sender_id'],
            'receiver_id'         => !empty($updated_msg['receiver_id']) ? (int)$updated_msg['receiver_id'] : null,
            'sender_name'         => $current_user['name'],
            'sender_avatar'       => !empty($current_user['profile_image']) ? $current_user['profile_image'] : '',
            'message_type'        => $updated_msg['message_type'],
            'message_text'        => $updated_msg['message_text'],
            'media_url'           => !empty($updated_msg['media_url']) ? $this->get_full_url($updated_msg['media_url']) : null,
            'media_size'          => (int)$updated_msg['media_size'],
            'status'              => $updated_msg['status'],
            'created_at'          => $updated_msg['created_at'],
            'is_edited'           => true,
            'edited_at'           => $updated_msg['edited_at'],
            'is_deleted'          => false,
            'reply_to_message_id' => $rid,
            'reply_to'            => ($rid && isset($reply_map[$rid])) ? $reply_map[$rid] : null,
        ];

        $this->response(true, 'Message updated successfully', [
            'message' => $formatted
        ], 200);
    }

    /**
     * POST api/delete_message
     * Deletes a direct or group message either for everyone or for me.
     * Parameters: message_id (int), delete_type ('everyone' | 'me')
     */
    public function delete_message()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $message_id   = (int)$this->get_input('message_id');
        $delete_type  = strtolower(trim((string)$this->get_input('delete_type', 'everyone')));

        if (empty($message_id)) {
            $this->response(false, 'message_id is required', null, 422);
        }

        $msg = $this->db->where('id', $message_id)->get('messages')->row_array();
        if (!$msg) {
            $this->response(false, 'Message not found', null, 404);
        }

        $is_sender = ((int)$msg['sender_id'] === $my_id);

        if (!empty($msg['group_id'])) {
            $membership = $this->db->where('group_id', (int)$msg['group_id'])
                ->where('user_id', $my_id)
                ->where('status', 'active')
                ->get('group_members')
                ->row_array();
            if (!$membership) {
                $this->response(false, 'Access denied', null, 403);
            }
            $is_group_admin = ($membership['role'] === 'admin');

            if ($delete_type === 'everyone') {
                if (!$is_sender && !$is_group_admin) {
                    $this->response(false, 'Only the sender or a group admin can delete a message for everyone', null, 403);
                }

                $this->db->where('id', $message_id)->update('messages', [
                    'is_deleted'   => 1,
                    'message_text' => 'This message was deleted',
                    'media_url'    => null,
                    'media_size'   => 0
                ]);

                $this->response(true, 'Message deleted for everyone', [
                    'message_id'  => $message_id,
                    'group_id'    => (int)$msg['group_id'],
                    'delete_type' => 'everyone'
                ], 200);
            } else {
                $existing = $this->db->where('user_id', $my_id)
                    ->where('message_id', $message_id)
                    ->get('deleted_group_messages')
                    ->row_array();
                if (!$existing) {
                    $this->db->insert('deleted_group_messages', [
                        'user_id'    => $my_id,
                        'message_id' => $message_id,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }

                $this->response(true, 'Message deleted for you', [
                    'message_id'  => $message_id,
                    'group_id'    => (int)$msg['group_id'],
                    'delete_type' => 'me'
                ], 200);
            }
            return;
        }

        $is_receiver = ((int)$msg['receiver_id'] === $my_id);

        if (!$is_sender && !$is_receiver) {
            $this->response(false, 'Access denied', null, 403);
        }

        if ($delete_type === 'everyone') {
            if (!$is_sender) {
                $this->response(false, 'Only the sender can delete a message for everyone', null, 403);
            }

            $this->db->where('id', $message_id)->update('messages', [
                'is_deleted'   => 1,
                'message_text' => 'This message was deleted',
                'media_url'    => null,
                'media_size'   => 0
            ]);

            $this->response(true, 'Message deleted for everyone', [
                'message_id'  => $message_id,
                'delete_type' => 'everyone'
            ], 200);
        } else {
            // Delete for me
            if ($is_sender) {
                $this->db->where('id', $message_id)->update('messages', ['deleted_by_sender' => 1]);
            } else {
                $this->db->where('id', $message_id)->update('messages', ['deleted_by_receiver' => 1]);
            }

            $this->response(true, 'Message deleted for you', [
                'message_id'  => $message_id,
                'delete_type' => 'me'
            ], 200);
        }
    }

    /**
     * POST api/heartbeat
     * Updates last_seen timestamp and marks is_online = 1.
     */
    public function heartbeat()
    {
        $current_user = $this->authenticate();
        $now = date('Y-m-d H:i:s');

        $this->db->where('id', $current_user['id'])->update('users', [
            'last_seen' => $now,
            'is_online' => 1
        ]);

        $this->response(true, 'Heartbeat recorded', [
            'is_online' => 1,
            'last_seen' => $now
        ], 200);
    }

    /**
     * GET api/user_status
     * Returns real-time online status and last_seen of another user.
     */
    public function user_status()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $other_user_id = (int)$this->get_input('other_user_id');

        if (empty($other_user_id)) {
            $this->response(false, 'other_user_id is required', null, 422);
        }

        $target = $this->db->select('id, last_seen, is_online')
            ->where('id', $other_user_id)
            ->get('users')
            ->row_array();

        if (!$target) {
            $this->response(false, 'User not found', null, 404);
        }

        $is_online = (int)$target['is_online'];
        if ($is_online === 1 && !empty($target['last_seen'])) {
            if ((time() - strtotime($target['last_seen'])) > 60) {
                $is_online = 0;
            }
        }

        $is_typing = false;
        if ($this->db->table_exists('typing_status')) {
            $typingRow = $this->db->where('user_id', $other_user_id)
                ->where('chat_type', 'direct')
                ->where('target_id', $my_id)
                ->where('updated_at >=', date('Y-m-d H:i:s', time() - 5))
                ->get('typing_status')
                ->row_array();
            $is_typing = !empty($typingRow);
        }

        $this->response(true, 'User status retrieved successfully', [
            'user_id'   => (int)$target['id'],
            'is_online' => $is_online,
            'last_seen' => $target['last_seen'],
            'is_typing' => $is_typing
        ], 200);
    }









    /**
     * TEMPORARY - GET api/test_push?token=FCM_TOKEN
     * Sends one test push and shows Google's raw reply. DELETE after testing.
     */
    public function test_push()
    {
        $token = $this->get_input('token');
        if (empty($token)) {
            $this->response(false, 'token is required', null, 422);
        }

        $access_token = $this->get_fcm_access_token();
        if (!$access_token) {
            $this->response(false, 'Could not get Google access token. Check the service account path, openssl/curl, and application/logs', null, 500);
        }

        $url = 'https://fcm.googleapis.com/v1/projects/' . self::FCM_PROJECT_ID . '/messages:send';
        $payload = ['message' => [
            'token'        => $token,
            'notification' => ['title' => 'Test', 'body' => 'Hello from backend'],
            'data'         => ['type' => 'test'],
            'android'      => ['priority' => 'HIGH']
        ]];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response  = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err  = curl_error($ch);
        curl_close($ch);

        $this->response($http_code === 200, $http_code === 200 ? 'Push accepted by FCM' : 'Push failed', [
            'http_code'    => $http_code,
            'curl_error'   => $curl_err,
            'fcm_response' => json_decode($response, true)
        ], 200);
    }

    /**
     * GET api/fcm_status
     * Diagnostic endpoint to check Firebase Cloud Messaging service account,
     * token status, registered devices, and recent push notification dispatch logs.
     */
    public function fcm_status()
    {
        $sa_path = $this->get_fcm_service_account_path();
        $file_exists = !empty($sa_path) && file_exists($sa_path);

        $sa_info = null;
        if ($file_exists) {
            $json = json_decode(@file_get_contents($sa_path), true);
            if (is_array($json)) {
                $sa_info = [
                    'project_id'   => $json['project_id'] ?? null,
                    'client_email' => $json['client_email'] ?? null,
                ];
            }
        }

        $token = $this->get_fcm_access_token();
        $device_tokens_count = $this->db->count_all('device_tokens');
        $recent_logs = $this->db->order_by('id', 'DESC')->limit(10)->get('notification_logs')->result_array();

        $this->response(true, 'FCM status retrieved successfully', [
            'database_name'              => $this->db->database,
            'fcm_project_id'             => self::FCM_PROJECT_ID,
            'service_account_configured' => $file_exists,
            'service_account_path'       => $sa_path,
            'service_account_info'       => $sa_info,
            'oauth_token_available'      => !empty($token),
            'registered_device_count'    => (int)$device_tokens_count,
            'recent_notification_logs'   => $recent_logs
        ], 200);
    }

    /**
     * POST api/upload_service_account
     * Installs or updates the Firebase Service Account JSON key.
     */
    public function upload_service_account()
    {
        $json_content = null;

        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $json_content = @file_get_contents($_FILES['file']['tmp_name']);
        } else {
            $json_content = $this->get_input('service_account_json');
        }

        if (empty($json_content)) {
            $this->response(false, 'Please provide service_account_json parameter or upload a JSON file under "file"', null, 422);
        }

        $decoded = json_decode($json_content, true);
        if (!is_array($decoded) || !isset($decoded['client_email']) || !isset($decoded['private_key'])) {
            $this->response(false, 'Invalid service account JSON: missing client_email or private_key fields', null, 422);
        }

        $target = FCPATH . 'firebase-service-account.json';
        $written = @file_put_contents($target, json_encode($decoded, JSON_PRETTY_PRINT));
        if (!$written) {
            $this->response(false, 'Failed to write service account to ' . $target . '. Check write permissions.', null, 500);
        }

        // Invalidate cached OAuth token
        $cache_file = APPPATH . 'cache/fcm_oauth_token.json';
        if (file_exists($cache_file)) {
            @unlink($cache_file);
        }

        $this->response(true, 'Firebase service account successfully installed and activated! Push notifications are now enabled.', [
            'project_id'   => $decoded['project_id'] ?? null,
            'client_email' => $decoded['client_email'],
            'saved_path'   => $target
        ], 200);
    }

    // =========================================================================
    // 4. GROUP CHAT ENDPOINTS
    // =========================================================================

    /**
     * POST api/create_group
     * Creates a new group. The creator is assigned role='admin', status='active'.
     * Any members added by the creator admin are added with status='active' (no permission needed).
     */
    public function create_group()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $title        = trim((string)$this->get_input('title'));
        $description  = trim((string)$this->get_input('description', ''));
        $member_ids   = $this->get_input('member_ids');

        if (empty($title)) {
            $this->response(false, 'Group title is required', null, 422);
        }

        // Handle group icon upload if provided
        $icon_url = null;
        if (isset($_FILES['icon']) && $_FILES['icon']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['icon']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                $dir = FCPATH . 'uploads/group_icons/';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $filename = 'grp_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
                if (@move_uploaded_file($_FILES['icon']['tmp_name'], $dir . $filename)) {
                    $icon_url = base_url('uploads/group_icons/' . $filename);
                }
            }
        }

        $now = date('Y-m-d H:i:s');

        $this->db->trans_start();

        $this->db->insert('groups', [
            'title'           => $title,
            'description'     => $description ?: null,
            'icon'            => $icon_url,
            'created_by'      => $my_id,
            'last_message_id' => null,
            'created_at'      => $now,
            'updated_at'      => $now
        ]);
        $group_id = (int)$this->db->insert_id();

        // Add creator as Admin (active)
        $this->db->insert('group_members', [
            'group_id'             => $group_id,
            'user_id'              => $my_id,
            'role'                 => 'admin',
            'status'               => 'active',
            'invited_by'           => $my_id,
            'last_read_message_id' => 0,
            'joined_at'            => $now
        ]);

        // Add initial members directly by admin without needing permission
        $added_user_ids = [];
        if (!empty($member_ids)) {
            $ids = is_array($member_ids) ? $member_ids : explode(',', (string)$member_ids);
            foreach ($ids as $id) {
                $uid = (int)trim($id);
                if ($uid > 0 && $uid !== $my_id) {
                    $exists = $this->db->where('id', $uid)->get('users')->row_array();
                    if ($exists) {
                        $this->db->insert('group_members', [
                            'group_id'             => $group_id,
                            'user_id'              => $uid,
                            'role'                 => 'member',
                            'status'               => 'active',
                            'invited_by'           => $my_id,
                            'last_read_message_id' => 0,
                            'joined_at'            => $now
                        ]);
                        $added_user_ids[] = $uid;
                    }
                }
            }
        }

        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            $this->response(false, 'Failed to create group', null, 500);
        }

        // Notify added members via FCM
        foreach ($added_user_ids as $uid) {
            $this->send_fcm_notification($uid, $title, "{$current_user['name']} added you to group '{$title}'", [
                'type'        => 'group_invite',
                'group_id'    => (string)$group_id,
                'group_title' => $title,
                'group_icon'  => (string)($icon_url ?: '')
            ]);
        }

        $this->response(true, 'Group created successfully', [
            'id'           => $group_id,
            'group_id'     => $group_id,
            'title'        => $title,
            'description'  => $description,
            'icon'         => $icon_url,
            'created_by'   => $my_id,
            'member_count' => count($added_user_ids) + 1
        ], 201);
    }

    /**
     * GET api/groups
     * Returns all groups where the authenticated user is an active member.
     */
    public function groups()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];

        $sql = "SELECT g.id AS group_id, g.title, g.description, g.icon, g.created_by, g.updated_at,
                       gm.role AS my_role, gm.last_read_message_id,
                       m.id AS last_msg_id, m.sender_id AS last_msg_sender_id,
                       m.message_type AS last_msg_type, m.message_text AS last_msg_text,
                       m.media_url AS last_msg_media_url, m.created_at AS last_msg_time,
                       u.name AS last_msg_sender_name,
                       (SELECT COUNT(*) FROM `group_members` WHERE `group_id` = g.id AND `status` = 'active') AS member_count,
                       (SELECT COUNT(*) FROM `group_members` WHERE `group_id` = g.id AND `status` = 'pending') AS pending_requests_count,
                       (SELECT COUNT(*) FROM `messages` WHERE `group_id` = g.id AND `id` > gm.last_read_message_id) AS unread_count
                FROM `group_members` gm
                INNER JOIN `groups` g ON g.id = gm.group_id
                LEFT JOIN `messages` m ON m.id = g.last_message_id
                LEFT JOIN `users` u ON u.id = m.sender_id
                WHERE gm.user_id = ? AND gm.status = 'active'
                ORDER BY g.updated_at DESC";

        $rows = $this->db->query($sql, [$my_id])->result_array();

        $archivedGroupIds = [];
        if ($this->db->table_exists('archived_chats')) {
            $archRows = $this->db->select('target_id')
                ->where('user_id', $my_id)
                ->where('chat_type', 'group')
                ->get('archived_chats')
                ->result_array();
            foreach ($archRows as $ar) {
                $archivedGroupIds[(int)$ar['target_id']] = true;
            }
        }

        $mutedGroupIds = [];
        if ($this->db->table_exists('chat_mutes')) {
            $muteRows = $this->db->select('target_id')
                ->where('user_id', $my_id)
                ->where('chat_type', 'group')
                ->get('chat_mutes')
                ->result_array();
            foreach ($muteRows as $mr) {
                $mutedGroupIds[(int)$mr['target_id']] = true;
            }
        }

        $clearedGroupMap = [];
        if ($this->db->table_exists('cleared_chats')) {
            $clrRows = $this->db->select('target_id, cleared_before_id')
                ->where('user_id', $my_id)
                ->where('chat_type', 'group')
                ->get('cleared_chats')
                ->result_array();
            foreach ($clrRows as $cr) {
                $clearedGroupMap[(int)$cr['target_id']] = (int)$cr['cleared_before_id'];
            }
        }

        $groups = [];
        foreach ($rows as $r) {
            $gid           = (int)$r['group_id'];
            $clearedBefore = $clearedGroupMap[$gid] ?? 0;
            $last_msg      = null;
            if (!empty($r['last_msg_id']) && (int)$r['last_msg_id'] > $clearedBefore) {
                $last_msg = [
                    'id'           => (int)$r['last_msg_id'],
                    'sender_id'    => (int)$r['last_msg_sender_id'],
                    'sender_name'  => $r['last_msg_sender_name'] ?: 'Someone',
                    'message_type' => $r['last_msg_type'],
                    'message_text' => $r['last_msg_text'],
                    'created_at'   => $r['last_msg_time']
                ];
            }

            $groups[] = [
                'id'                     => $gid,
                'group_id'               => $gid,
                'title'                  => $r['title'],
                'description'            => $r['description'] ?: '',
                'icon'                   => $r['icon'] ?: '',
                'created_by'             => (int)$r['created_by'],
                'my_role'                => $r['my_role'],
                'member_count'           => (int)$r['member_count'],
                'pending_requests_count' => ($r['my_role'] === 'admin') ? (int)$r['pending_requests_count'] : 0,
                'unread_count'           => ($clearedBefore > 0 && (int)($r['last_msg_id'] ?? 0) <= $clearedBefore) ? 0 : (int)$r['unread_count'],
                'is_archived'            => isset($archivedGroupIds[$gid]),
                'is_muted'               => isset($mutedGroupIds[$gid]),
                'last_message'           => $last_msg,
                'updated_at'             => $r['updated_at']
            ];
        }

        $this->response(true, 'Groups retrieved successfully', [
            'groups' => $groups
        ], 200);
    }

    /**
     * GET api/group_details
     * Returns full metadata, member roster, and pending approval requests (for admins).
     */
    public function group_details()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');

        if (empty($group_id)) {
            $this->response(false, 'group_id is required', null, 422);
        }

        // Verify membership
        $my_membership = $this->db->where('group_id', $group_id)
            ->where('user_id', $my_id)
            ->get('group_members')
            ->row_array();

        if (!$my_membership || $my_membership['status'] !== 'active') {
            $this->response(false, 'Access denied. You are not an active member of this group.', null, 403);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        // Active members
        $members_sql = "SELECT gm.id AS membership_id, gm.role, gm.joined_at,
                               u.id AS user_id, u.name, u.username, u.email, u.mobile, u.profile_image,
                               u.about, u.is_online, u.last_seen
                        FROM group_members gm
                        INNER JOIN users u ON u.id = gm.user_id
                        WHERE gm.group_id = ? AND gm.status = 'active'
                        ORDER BY (gm.role = 'admin') DESC, u.name ASC";
        $members = $this->db->query($members_sql, [$group_id])->result_array();

        // Pending approval requests (only visible to admins)
        $pending_requests = [];
        if ($my_membership['role'] === 'admin') {
            $pending_sql = "SELECT gm.id AS request_id, gm.joined_at AS requested_at, gm.invited_by,
                                   u.id AS user_id, u.name, u.username, u.email, u.mobile, u.profile_image,
                                   inv.name AS invited_by_name
                            FROM group_members gm
                            INNER JOIN users u ON u.id = gm.user_id
                            LEFT JOIN users inv ON inv.id = gm.invited_by
                            WHERE gm.group_id = ? AND gm.status = 'pending'
                            ORDER BY gm.joined_at ASC";
            $pending_requests = $this->db->query($pending_sql, [$group_id])->result_array();
        }

        $this->response(true, 'Group details retrieved successfully', [
            'group' => [
                'id'                     => (int)$group['id'],
                'group_id'               => (int)$group['id'],
                'title'                  => $group['title'],
                'description'            => $group['description'] ?: '',
                'icon'                   => $group['icon'] ?: '',
                'created_by'             => (int)$group['created_by'],
                'created_at'             => $group['created_at'],
                'my_role'                => $my_membership['role'],
                'member_count'           => count($members),
                'pending_requests_count' => count($pending_requests)
            ],
            'members'          => $members,
            'pending_requests' => $pending_requests
        ], 200);
    }

    /**
     * POST api/send_group_message
     * Sends a text message to a group and broadcasts FCM push notification
     * to all other active members in the group.
     */
    public function send_group_message()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $sender_id    = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');
        $message_text = trim((string)$this->get_input('message_text'));
        $reply_to_id  = (int)$this->get_input('reply_to_message_id', 0);

        if (empty($group_id)) {
            $this->response(false, 'group_id is required', null, 422);
        }
        if ($message_text === '') {
            $this->response(false, 'message_text cannot be empty', null, 422);
        }

        // Verify active membership
        $membership = $this->db->where('group_id', $group_id)
            ->where('user_id', $sender_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$membership) {
            $this->response(false, 'You must be an active member of this group to send messages', null, 403);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        $valid_reply_id = null;
        if ($reply_to_id > 0) {
            $ref = $this->db->where('id', $reply_to_id)->where('group_id', $group_id)->get('messages')->row_array();
            if ($ref) {
                $valid_reply_id = (int)$ref['id'];
            }
        }

        $now = date('Y-m-d H:i:s');

        $this->db->trans_start();

        $msg_data = [
            'conversation_id'     => null,
            'group_id'            => $group_id,
            'sender_id'           => $sender_id,
            'receiver_id'         => null,
            'message_type'        => 'text',
            'message_text'        => $message_text,
            'media_url'           => null,
            'media_size'          => 0,
            'status'              => 'sent',
            'created_at'          => $now
        ];
        if ($this->db->field_exists('reply_to_message_id', 'messages')) {
            $msg_data['reply_to_message_id'] = $valid_reply_id;
        }
        $this->db->insert('messages', $msg_data);
        $message_id = (int)$this->db->insert_id();

        // Update group last message and timestamp
        $this->db->where('id', $group_id)->update('groups', [
            'last_message_id' => $message_id,
            'updated_at'      => $now
        ]);

        // Mark sender as having read this message
        $this->db->where('group_id', $group_id)
            ->where('user_id', $sender_id)
            ->update('group_members', [
                'last_read_message_id' => $message_id
            ]);

        if ($this->db->table_exists('typing_status')) {
            $this->db->where('user_id', $sender_id)
                ->where('chat_type', 'group')
                ->where('target_id', $group_id)
                ->delete('typing_status');
        }

        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            $this->response(false, 'Failed to save group message', null, 500);
        }

        $reply_map = $valid_reply_id ? $this->format_reply_map([$valid_reply_id]) : [];
        $msg_data['id']            = $message_id;
        $msg_data['sender_name']   = $current_user['name'];
        $msg_data['sender_avatar'] = !empty($current_user['profile_image']) ? $current_user['profile_image'] : '';
        $msg_data['is_edited']     = false;
        $msg_data['is_deleted']    = false;
        $msg_data['reply_to']      = ($valid_reply_id && isset($reply_map[$valid_reply_id])) ? $reply_map[$valid_reply_id] : null;

        // Broadcast FCM to all other active members
        $this->broadcast_group_fcm($group_id, $sender_id, $group['title'], $current_user['name'] . ': ' . $message_text, [
            'type'            => 'group_chat',
            'group_id'        => (string)$group_id,
            'group_title'     => (string)$group['title'],
            'group_icon'      => (string)($group['icon'] ?: ''),
            'sender_id'       => (string)$sender_id,
            'sender_name'     => (string)$current_user['name'],
            'sender_avatar'   => (string)($current_user['profile_image'] ?: ''),
            'msg_type'        => 'text',
            'message_id'      => (string)$message_id
        ]);

        $this->response(true, 'Group message sent successfully', [
            'message' => $msg_data
        ], 201);
    }

    /**
     * POST api/send_group_media
     * Uploads media (jpg/png/webp/mp4 <= 2MB) and sends to group.
     */
    public function send_group_media()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $sender_id    = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');
        $caption      = trim((string)$this->get_input('caption', ''));
        $reply_to_id  = (int)$this->get_input('reply_to_message_id', 0);

        if (empty($group_id)) {
            $this->response(false, 'group_id is required', null, 422);
        }

        $membership = $this->db->where('group_id', $group_id)
            ->where('user_id', $sender_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$membership) {
            $this->response(false, 'You must be an active member of this group', null, 403);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        if (!isset($_FILES['file'])) {
            $this->response(false, 'Media file is required', null, 422);
        }
        if ($_FILES['file']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['file']['error'] === UPLOAD_ERR_FORM_SIZE) {
            $this->response(false, 'File size exceeds 2 MB limit', null, 413);
        }
        if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->response(false, 'Media file is required', null, 422);
        }

        $file      = $_FILES['file'];
        $file_size = (int)$file['size'];
        $ext       = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($file_size > self::MAX_UPLOAD_BYTES) {
            $this->response(false, 'File size exceeds 2 MB limit', null, 413);
        }

        $allowed_images = ['jpg', 'jpeg', 'png', 'webp'];
        $allowed_videos = ['mp4'];
        $allowed_audio  = ['m4a', 'aac', 'mp3', '3gp', 'ogg'];
        $msg_type       = null;

        if (in_array($ext, $allowed_images, true)) {
            $msg_type = 'image';
        } elseif (in_array($ext, $allowed_videos, true)) {
            $msg_type = 'video';
        } elseif (in_array($ext, $allowed_audio, true)) {
            $msg_type = 'audio';
        } else {
            $this->response(false, 'Unsupported file type. Allowed: jpg, png, webp, mp4, m4a, aac, mp3', null, 415);
        }

        $target_dir = FCPATH . self::UPLOAD_CHAT_DIR;
        if (!is_dir($target_dir)) {
            @mkdir($target_dir, 0755, true);
        }

        $filename       = 'grp_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        $dest_path      = $target_dir . $filename;
        $rel_media_url  = base_url(self::UPLOAD_CHAT_DIR . $filename);

        if (!@move_uploaded_file($file['tmp_name'], $dest_path)) {
            $this->response(false, 'Failed to save uploaded file', null, 500);
        }

        $valid_reply_id = null;
        if ($reply_to_id > 0) {
            $ref = $this->db->where('id', $reply_to_id)->where('group_id', $group_id)->get('messages')->row_array();
            if ($ref) {
                $valid_reply_id = (int)$ref['id'];
            }
        }

        $now = date('Y-m-d H:i:s');

        $this->db->trans_start();

        $msg_data = [
            'conversation_id'     => null,
            'group_id'            => $group_id,
            'sender_id'           => $sender_id,
            'receiver_id'         => null,
            'message_type'        => $msg_type,
            'message_text'        => $caption !== '' ? $caption : null,
            'media_url'           => $rel_media_url,
            'media_size'          => $file_size,
            'status'              => 'sent',
            'created_at'          => $now
        ];
        if ($this->db->field_exists('reply_to_message_id', 'messages')) {
            $msg_data['reply_to_message_id'] = $valid_reply_id;
        }
        $this->db->insert('messages', $msg_data);
        $message_id = (int)$this->db->insert_id();

        $this->db->where('id', $group_id)->update('groups', [
            'last_message_id' => $message_id,
            'updated_at'      => $now
        ]);

        $this->db->where('group_id', $group_id)
            ->where('user_id', $sender_id)
            ->update('group_members', [
                'last_read_message_id' => $message_id
            ]);

        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            $this->response(false, 'Failed to record media message', null, 500);
        }

        $reply_map = $valid_reply_id ? $this->format_reply_map([$valid_reply_id]) : [];
        $msg_data['id']            = $message_id;
        $msg_data['sender_name']   = $current_user['name'];
        $msg_data['sender_avatar'] = !empty($current_user['profile_image']) ? $current_user['profile_image'] : '';
        $msg_data['is_edited']     = false;
        $msg_data['is_deleted']    = false;
        $msg_data['reply_to']      = ($valid_reply_id && isset($reply_map[$valid_reply_id])) ? $reply_map[$valid_reply_id] : null;

        if ($msg_type === 'image') {
            $push_body = '📷 Photo';
        } elseif ($msg_type === 'audio') {
            $push_body = '🎤 Voice message';
        } else {
            $push_body = '🎥 Video';
        }
        if (!empty($caption)) {
            $push_body .= ': ' . $caption;
        }

        $this->broadcast_group_fcm($group_id, $sender_id, $group['title'], $current_user['name'] . ': ' . $push_body, [
            'type'            => 'group_chat',
            'group_id'        => (string)$group_id,
            'group_title'     => (string)$group['title'],
            'group_icon'      => (string)($group['icon'] ?: ''),
            'sender_id'       => (string)$sender_id,
            'sender_name'     => (string)$current_user['name'],
            'sender_avatar'   => (string)($current_user['profile_image'] ?: ''),
            'msg_type'        => $msg_type,
            'message_id'      => (string)$message_id
        ]);

        $this->response(true, 'Media sent successfully to group', [
            'message'   => $msg_data,
            'media_url' => $rel_media_url
        ], 201);
    }

    /**
     * GET api/group_messages
     * Fetches message history for a group with sender names and avatars.
     */
    public function group_messages()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');
        $after_id     = (int)$this->get_input('after_id', 0);
        $limit        = min(max((int)$this->get_input('limit', 50), 1), 100);

        if (empty($group_id)) {
            $this->response(false, 'group_id is required', null, 422);
        }

        $membership = $this->db->where('group_id', $group_id)
            ->where('user_id', $my_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$membership) {
            $this->response(false, 'Access denied. You are not an active member of this group.', null, 403);
        }

        $cleared_before_id = 0;
        if ($this->db->table_exists('cleared_chats')) {
            $clr = $this->db->where('user_id', $my_id)
                ->where('chat_type', 'group')
                ->where('target_id', $group_id)
                ->get('cleared_chats')
                ->row_array();
            if ($clr) {
                $cleared_before_id = (int)$clr['cleared_before_id'];
            }
        }

        $deleted_for_me_ids = [];
        if ($this->db->table_exists('deleted_group_messages')) {
            $delRows = $this->db->select('message_id')
                ->where('user_id', $my_id)
                ->get('deleted_group_messages')
                ->result_array();
            foreach ($delRows as $dr) {
                $deleted_for_me_ids[(int)$dr['message_id']] = true;
            }
        }

        $this->db->select('m.*, u.name AS sender_name, u.username AS sender_username, u.profile_image AS sender_avatar')
            ->from('messages m')
            ->join('users u', 'u.id = m.sender_id', 'inner')
            ->where('m.group_id', $group_id);

        if ($cleared_before_id > 0) {
            $this->db->where('m.id >', $cleared_before_id);
        }

        if ($after_id > 0) {
            $this->db->where('m.id >', $after_id);
            $messages = $this->db->order_by('m.id', 'ASC')
                ->limit($limit)
                ->get()
                ->result_array();
        } else {
            // Always fetch the MOST RECENT messages when loading/full-syncing a group
            $messages = $this->db->order_by('m.id', 'DESC')
                ->limit($limit)
                ->get()
                ->result_array();
            $messages = array_reverse($messages);
        }

        $reply_ids = [];
        foreach ($messages as $rm) {
            if (!empty($rm['reply_to_message_id'])) {
                $reply_ids[] = (int)$rm['reply_to_message_id'];
            }
        }
        $reply_map = $this->format_reply_map($reply_ids);

        // Filter soft-deleted & delete-for-me messages
        $clean_msgs = [];
        foreach ($messages as $m) {
            $mid = (int)$m['id'];
            if (isset($deleted_for_me_ids[$mid])) {
                continue;
            }
            $is_del = !empty($m['is_deleted']) && $m['is_deleted'] != '0';
            $is_edt = !empty($m['is_edited']) && $m['is_edited'] != '0' && !$is_del;
            $rid    = !empty($m['reply_to_message_id']) ? (int)$m['reply_to_message_id'] : null;
            $clean_msgs[] = [
                'id'                  => $mid,
                'group_id'            => (int)$m['group_id'],
                'sender_id'           => (int)$m['sender_id'],
                'sender_name'         => $m['sender_name'],
                'sender_username'     => $m['sender_username'] ?? null,
                'sender_avatar'       => $m['sender_avatar'] ?: '',
                'message_type'        => $m['message_type'],
                'message_text'        => $is_del ? 'This message was deleted' : $m['message_text'],
                'media_url'           => $is_del ? null : $m['media_url'],
                'media_size'          => (int)($m['media_size'] ?? 0),
                'status'              => $m['status'],
                'is_edited'           => (bool)$is_edt,
                'is_deleted'          => (bool)$is_del,
                'reply_to_message_id' => $rid,
                'reply_to'            => ($rid && isset($reply_map[$rid])) ? $reply_map[$rid] : null,
                'created_at'          => $m['created_at']
            ];
        }

        $typing_users = [];
        if ($this->db->table_exists('typing_status')) {
            $typing_rows = $this->db->select('u.id, u.name')
                ->from('typing_status ts')
                ->join('users u', 'u.id = ts.user_id', 'inner')
                ->where('ts.chat_type', 'group')
                ->where('ts.target_id', $group_id)
                ->where('ts.user_id !=', $my_id)
                ->where('ts.updated_at >=', date('Y-m-d H:i:s', time() - 5))
                ->get()
                ->result_array();
            foreach ($typing_rows as $tr) {
                $typing_users[] = ['id' => (int)$tr['id'], 'name' => $tr['name']];
            }
        }

        // Auto mark as read
        if (!empty($clean_msgs)) {
            $latest_id = (int)end($clean_msgs)['id'];
            if ($latest_id > (int)$membership['last_read_message_id']) {
                $this->db->where('group_id', $group_id)
                    ->where('user_id', $my_id)
                    ->update('group_members', [
                        'last_read_message_id' => $latest_id
                    ]);
            }
        }

        $this->response(true, 'Group messages retrieved successfully', [
            'group_id'     => $group_id,
            'messages'     => $clean_msgs,
            'typing_users' => $typing_users
        ], 200);
    }

    /**
     * POST api/add_group_members
     * Adds members to a group.
     * - If caller is ADMIN: Member is added immediately with status='active' (No permission needed!).
     * - If caller is REGULAR MEMBER: Member is added with status='pending' (Awaiting admin approval).
     */
    public function add_group_members()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');
        $user_ids     = $this->get_input('user_ids');

        if (empty($group_id)) {
            $this->response(false, 'group_id is required', null, 422);
        }
        if (empty($user_ids)) {
            $this->response(false, 'user_ids is required', null, 422);
        }

        $my_membership = $this->db->where('group_id', $group_id)
            ->where('user_id', $my_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$my_membership) {
            $this->response(false, 'You must be an active member of this group', null, 403);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        $is_admin = ($my_membership['role'] === 'admin');
        $status_to_assign = $is_admin ? 'active' : 'pending';

        $ids = is_array($user_ids) ? $user_ids : explode(',', (string)$user_ids);
        $added_active = [];
        $added_pending = [];
        $now = date('Y-m-d H:i:s');

        foreach ($ids as $id) {
            $uid = (int)trim($id);
            if ($uid <= 0) continue;

            $exists = $this->db->where('group_id', $group_id)
                ->where('user_id', $uid)
                ->get('group_members')
                ->row_array();

            if ($exists) {
                if ($exists['status'] === 'pending' && $is_admin) {
                    // Admin is adding a pending user -> approve them directly!
                    $this->db->where('id', $exists['id'])->update('group_members', [
                        'status'    => 'active',
                        'joined_at' => $now
                    ]);
                    $added_active[] = $uid;
                }
                continue;
            }

            $user = $this->db->where('id', $uid)->get('users')->row_array();
            if ($user) {
                $this->db->insert('group_members', [
                    'group_id'             => $group_id,
                    'user_id'              => $uid,
                    'role'                 => 'member',
                    'status'               => $status_to_assign,
                    'invited_by'           => $my_id,
                    'last_read_message_id' => 0,
                    'joined_at'            => $now
                ]);

                if ($is_admin) {
                    $added_active[] = $uid;
                    // Notify added user directly
                    $this->send_fcm_notification($uid, $group['title'], "{$current_user['name']} added you to group '{$group['title']}'", [
                        'type'        => 'group_invite',
                        'group_id'    => (string)$group_id,
                        'group_title' => (string)$group['title'],
                        'group_icon'  => (string)($group['icon'] ?: '')
                    ]);
                } else {
                    $added_pending[] = $uid;
                }
            }
        }

        // If regular member invited users, notify group admins about pending approval requests
        if (!$is_admin && !empty($added_pending)) {
            $admins = $this->db->where('group_id', $group_id)
                ->where('role', 'admin')
                ->where('status', 'active')
                ->get('group_members')
                ->result_array();

            foreach ($admins as $adm) {
                $this->send_fcm_notification($adm['user_id'], $group['title'], "{$current_user['name']} invited new members awaiting your approval", [
                    'type'        => 'group_join_request',
                    'group_id'    => (string)$group_id,
                    'group_title' => (string)$group['title']
                ]);
            }
        }

        $message = $is_admin
            ? count($added_active) . ' member(s) added successfully without approval'
            : count($added_pending) . ' member(s) invited; awaiting admin approval';

        $this->response(true, $message, [
            'added_active'      => $added_active,
            'added_pending'     => $added_pending,
            'requires_approval' => !$is_admin
        ], 200);
    }

    /**
     * POST api/approve_group_member
     * Approves or rejects a pending member request. Only callable by Group Admins.
     */
    public function approve_group_member()
    {
        $current_user   = $this->authenticate();
        $admin_id       = (int)$current_user['id'];
        $group_id       = (int)$this->get_input('group_id');
        $target_user_id = (int)$this->get_input('target_user_id');
        $action         = strtolower(trim((string)$this->get_input('action', 'approve')));

        if (empty($group_id) || empty($target_user_id)) {
            $this->response(false, 'group_id and target_user_id are required', null, 422);
        }

        // Verify caller is admin
        $admin_check = $this->db->where('group_id', $group_id)
            ->where('user_id', $admin_id)
            ->where('role', 'admin')
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$admin_check) {
            $this->response(false, 'Permission denied. Only group admins can approve or reject members.', null, 403);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        $pending_record = $this->db->where('group_id', $group_id)
            ->where('user_id', $target_user_id)
            ->where('status', 'pending')
            ->get('group_members')
            ->row_array();

        if (!$pending_record) {
            $this->response(false, 'No pending join request found for this user in this group', null, 404);
        }

        if ($action === 'approve') {
            $this->db->where('id', $pending_record['id'])->update('group_members', [
                'status'    => 'active',
                'joined_at' => date('Y-m-d H:i:s')
            ]);

            // Notify user
            $this->send_fcm_notification($target_user_id, $group['title'], "Your request to join '{$group['title']}' was approved by admin", [
                'type'        => 'group_approved',
                'group_id'    => (string)$group_id,
                'group_title' => (string)$group['title'],
                'group_icon'  => (string)($group['icon'] ?: '')
            ]);

            $this->response(true, 'Member approved successfully and added to group', null, 200);
        } else {
            $this->db->where('id', $pending_record['id'])->delete('group_members');
            $this->response(true, 'Join request rejected and removed', null, 200);
        }
    }

    /**
     * POST api/update_member_role
     * Promotes a member to Admin or demotes an Admin to Member.
     * Admin stays as admin as well when promoting others!
     */
    public function update_member_role()
    {
        $current_user   = $this->authenticate();
        $admin_id       = (int)$current_user['id'];
        $group_id       = (int)$this->get_input('group_id');
        $target_user_id = (int)$this->get_input('target_user_id');
        $new_role       = strtolower(trim((string)$this->get_input('role')));

        if (empty($group_id) || empty($target_user_id) || !in_array($new_role, ['admin', 'member'])) {
            $this->response(false, 'group_id, target_user_id, and valid role (admin/member) are required', null, 422);
        }

        // Verify caller is admin
        $admin_check = $this->db->where('group_id', $group_id)
            ->where('user_id', $admin_id)
            ->where('role', 'admin')
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$admin_check) {
            $this->response(false, 'Only group admins can change member roles', null, 403);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        $target = $this->db->where('group_id', $group_id)
            ->where('user_id', $target_user_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$target) {
            $this->response(false, 'Target user is not an active member of this group', null, 404);
        }

        // Prevent demoting group creator
        if ($target_user_id === (int)$group['created_by'] && $new_role === 'member') {
            $this->response(false, 'The group creator cannot be demoted from admin', null, 400);
        }

        $this->db->where('id', $target['id'])->update('group_members', [
            'role' => $new_role
        ]);

        // Notify user about their role change
        $role_text = ($new_role === 'admin') ? 'Group Admin' : 'Member';
        $this->send_fcm_notification($target_user_id, $group['title'], "You are now a {$role_text} of '{$group['title']}'", [
            'type'        => 'group_role_update',
            'group_id'    => (string)$group_id,
            'group_title' => (string)$group['title'],
            'new_role'    => $new_role
        ]);

        $this->response(true, "Member role updated to {$new_role} successfully", [
            'target_user_id' => $target_user_id,
            'role'           => $new_role
        ], 200);
    }

    /**
     * POST api/remove_group_member
     * Removes a member from group (or allows user to leave).
     */
    public function remove_group_member()
    {
        $current_user   = $this->authenticate();
        $caller_id      = (int)$current_user['id'];
        $group_id       = (int)$this->get_input('group_id');
        $target_user_id = (int)$this->get_input('target_user_id');

        if (empty($group_id) || empty($target_user_id)) {
            $this->response(false, 'group_id and target_user_id are required', null, 422);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        $target = $this->db->where('group_id', $group_id)
            ->where('user_id', $target_user_id)
            ->get('group_members')
            ->row_array();

        if (!$target) {
            $this->response(false, 'Member not found in group', null, 404);
        }

        if ($caller_id !== $target_user_id) {
            // Admin removing someone
            $caller_membership = $this->db->where('group_id', $group_id)
                ->where('user_id', $caller_id)
                ->where('role', 'admin')
                ->where('status', 'active')
                ->get('group_members')
                ->row_array();

            if (!$caller_membership) {
                $this->response(false, 'Only group admins can remove other members', null, 403);
            }

            if ($target_user_id === (int)$group['created_by']) {
                $this->response(false, 'The group creator cannot be removed', null, 400);
            }
        }

        $this->db->where('id', $target['id'])->delete('group_members');

        // If creator left and other members exist, promote the oldest active member to admin
        if ($target_user_id === (int)$group['created_by']) {
            $next_admin = $this->db->where('group_id', $group_id)
                ->where('status', 'active')
                ->order_by('joined_at', 'ASC')
                ->get('group_members')
                ->row_array();

            if ($next_admin) {
                $this->db->where('id', $next_admin['id'])->update('group_members', [
                    'role' => 'admin'
                ]);
            }
        }

        $this->response(true, 'Member removed from group successfully', null, 200);
    }

    /**
     * POST api/update_group
     * Updates group title, description, or group icon.
     * Accessible by group admins and group creator.
     */
    public function update_group()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');
        $title        = $this->get_input('title');
        $description  = $this->get_input('description');

        if (empty($group_id)) {
            $this->response(false, 'group_id is required', null, 422);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        // Verify user is an active admin or creator of the group
        $membership = $this->db->where('group_id', $group_id)
            ->where('user_id', $my_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        $is_creator = ((int)$group['created_by'] === $my_id);
        $is_admin   = ($membership && $membership['role'] === 'admin');

        if (!$is_creator && !$is_admin) {
            $this->response(false, 'Only group admins can update group information', null, 403);
        }

        $updates = [];

        if ($title !== null && trim($title) !== '') {
            $updates['title'] = trim($title);
        }

        if ($description !== null) {
            $updates['description'] = trim($description);
        }

        // Handle group icon upload if multipart file provided
        if (isset($_FILES['icon']) && $_FILES['icon']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['icon']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                $dir = FCPATH . 'uploads/group_icons/';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $filename = 'grp_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
                if (@move_uploaded_file($_FILES['icon']['tmp_name'], $dir . $filename)) {
                    $updates['icon'] = base_url('uploads/group_icons/' . $filename);
                }
            }
        } elseif ($this->get_input('icon')) {
            $updates['icon'] = trim($this->get_input('icon'));
        }

        if (empty($updates)) {
            $this->response(false, 'No fields provided to update', null, 422);
        }

        $updates['updated_at'] = date('Y-m-d H:i:s');
        $this->db->where('id', $group_id)->update('groups', $updates);

        $updated_group = $this->db->where('id', $group_id)->get('groups')->row_array();

        // Broadcast notification to group members
        $action_text = !empty($updates['title']) ? "renamed the group to '{$updated_group['title']}'" : "updated group info";
        $this->broadcast_group_fcm(
            $group_id,
            $my_id,
            $updated_group['title'],
            "{$current_user['name']} {$action_text}",
            [
                'type'        => 'group_updated',
                'group_id'    => (string)$group_id,
                'title'       => (string)$updated_group['title'],
                'icon'        => (string)($updated_group['icon'] ?: ''),
                'description' => (string)($updated_group['description'] ?: '')
            ]
        );

        $this->response(true, 'Group updated successfully', [
            'group_id'    => (int)$updated_group['id'],
            'title'       => $updated_group['title'],
            'description' => $updated_group['description'] ?: '',
            'icon'        => $updated_group['icon'] ?: '',
            'updated_at'  => $updated_group['updated_at']
        ], 200);
    }

    /**
     * POST api/mark_group_read
     * Marks all messages in group as read for current user.
     */
    public function mark_group_read()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');

        if (empty($group_id)) {
            $this->response(false, 'group_id is required', null, 422);
        }

        $max_msg = $this->db->select_max('id')
            ->where('group_id', $group_id)
            ->get('messages')
            ->row_array();

        $latest_id = (int)($max_msg['id'] ?? 0);

        if ($latest_id > 0) {
            $this->db->where('group_id', $group_id)
                ->where('user_id', $my_id)
                ->update('group_members', [
                    'last_read_message_id' => $latest_id
                ]);
        }

        $this->response(true, 'Group marked as read', [
            'group_id'             => $group_id,
            'last_read_message_id' => $latest_id
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | 1-TO-1 WebRTC VOICE & VIDEO CALLING ENDPOINTS (100% FREE P2P)
    |--------------------------------------------------------------------------
    */

    /**
     * POST api/call_initiate
     * Starts a 1-to-1 WebRTC audio or video call session and rings the receiver via FCM.
     */
    public function call_initiate()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $receiver_id  = (int)$this->get_input('receiver_id');
        $call_type    = strtolower(trim((string)$this->get_input('call_type'))) === 'video' ? 'video' : 'audio';
        $offer_sdp    = $this->normalize_sdp($this->get_input('offer_sdp', null, false));

        if (empty($receiver_id)) {
            $this->response(false, 'receiver_id is required', null, 422);
        }
        if ($receiver_id === $my_id) {
            $this->response(false, 'You cannot call yourself', null, 422);
        }
        if (empty($offer_sdp)) {
            $this->response(false, 'Valid offer_sdp is required to initiate a call', null, 422);
        }

        // Verify receiver exists
        $receiver = $this->db->where('id', $receiver_id)->get('users')->row_array();
        if (!$receiver) {
            $this->response(false, 'Receiver not found', null, 404);
        }

        // Block gate
        $block = $this->get_block_status($my_id, $receiver_id);
        if ($block['either_blocked']) {
            $this->response(false, 'Cannot start a call because one of you has blocked the other', null, 403);
        }

        // Instagram-style connection gate: request must be accepted before calling
        if (!$this->are_users_connected($my_id, $receiver_id)) {
            $this->response(false, 'Connection request must be accepted before starting a call', null, 403);
        }

        // Auto-expire stale ringing calls older than 40 seconds
        $this->db->query("
            UPDATE `calls`
            SET status = 'missed', ended_at = NOW(), updated_at = NOW()
            WHERE status = 'ringing'
              AND created_at < DATE_SUB(NOW(), INTERVAL 40 SECOND)
        ");

        // Self-heal stale accepted calls older than 2 hours where hangup was never delivered
        $this->db->query("
            UPDATE `calls`
            SET status = 'ended', ended_at = NOW(), updated_at = NOW()
            WHERE status = 'accepted'
              AND updated_at < DATE_SUB(NOW(), INTERVAL 2 HOUR)
        ");

        // If caller is starting a new call, cleanly close any orphaned open sessions involving caller
        $this->db->query("
            UPDATE `calls`
            SET status = IF(status = 'ringing', 'cancelled', 'ended'),
                ended_at = NOW(),
                updated_at = NOW()
            WHERE (caller_id = ? OR receiver_id = ?)
              AND status IN ('ringing', 'accepted')
              AND (caller_id = ? AND receiver_id = ? OR updated_at < DATE_SUB(NOW(), INTERVAL 90 SECOND))
        ", [$my_id, $my_id, $my_id, $receiver_id]);

        // Check if receiver is already in a live active call with someone else
        $busy_check = $this->db->query("
            SELECT id FROM `calls`
            WHERE (receiver_id = ? OR caller_id = ?)
              AND caller_id != ?
              AND receiver_id != ?
              AND (
                status = 'accepted'
                OR (status = 'ringing' AND updated_at >= DATE_SUB(NOW(), INTERVAL 35 SECOND))
              )
            LIMIT 1
        ", [$receiver_id, $receiver_id, $my_id, $my_id])->row_array();

        if ($busy_check) {
            $this->db->insert('calls', [
                'caller_id'        => $my_id,
                'receiver_id'      => $receiver_id,
                'call_type'        => $call_type,
                'status'           => 'busy',
                'offer_sdp'        => $offer_sdp ?: null,
                'started_at'       => null,
                'ended_at'         => date('Y-m-d H:i:s'),
                'duration_seconds' => 0,
                'created_at'       => date('Y-m-d H:i:s'),
                'updated_at'       => date('Y-m-d H:i:s')
            ]);
            $call_id = (int)$this->db->insert_id();

            $this->response(true, 'User is busy on another call', [
                'call_id' => $call_id,
                'status'  => 'busy'
            ], 200);
            return;
        }

        // Create ringing call record
        $now = date('Y-m-d H:i:s');
        $this->db->insert('calls', [
            'caller_id'        => $my_id,
            'receiver_id'      => $receiver_id,
            'call_type'        => $call_type,
            'status'           => 'ringing',
            'offer_sdp'        => $offer_sdp ?: null,
            'started_at'       => null,
            'ended_at'         => null,
            'duration_seconds' => 0,
            'created_at'       => $now,
            'updated_at'       => $now
        ]);
        $call_id = (int)$this->db->insert_id();

        // High priority ringing push notification via FCM
        $caller_avatar = !empty($current_user['profile_image']) ? $this->get_full_url($current_user['profile_image']) : '';
        $call_label = ($call_type === 'video') ? 'Incoming Video Call' : 'Incoming Voice Call';

        $this->send_fcm_notification(
            $receiver_id,
            $call_label,
            "{$current_user['name']} is calling...",
            [
                'type'            => 'incoming_call',
                'call_id'         => (string)$call_id,
                'caller_id'       => (string)$my_id,
                'caller_name'     => (string)$current_user['name'],
                'caller_username' => (string)($current_user['username'] ?? ''),
                'caller_avatar'   => (string)$caller_avatar,
                'call_type'       => (string)$call_type
            ]
        );

        $this->response(true, 'Call initiated successfully', [
            'call_id'     => $call_id,
            'caller_id'   => $my_id,
            'receiver_id' => $receiver_id,
            'call_type'   => $call_type,
            'status'      => 'ringing',
            'created_at'  => $now
        ], 201);
    }

    /**
     * POST api/call_answer
     * Receiver accepts the call and submits their WebRTC answer SDP.
     */
    public function call_answer()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $call_id      = (int)$this->get_input('call_id');
        $answer_sdp   = $this->normalize_sdp($this->get_input('answer_sdp', null, false));

        if (empty($call_id)) {
            $this->response(false, 'call_id is required', null, 422);
        }
        if (empty($answer_sdp)) {
            $this->response(false, 'Valid answer_sdp is required to answer call', null, 422);
        }

        $call = $this->db->where('id', $call_id)->get('calls')->row_array();
        if (!$call) {
            $this->response(false, 'Call not found', null, 404);
        }

        if ((int)$call['receiver_id'] !== $my_id) {
            $this->response(false, 'Only the receiver can accept this call', null, 403);
        }

        if ($call['status'] !== 'ringing') {
            $this->response(false, "Call is already {$call['status']}", [
                'call_id' => $call_id,
                'status'  => $call['status']
            ], 400);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->where('id', $call_id)->update('calls', [
            'status'     => 'accepted',
            'answer_sdp' => $answer_sdp ?: null,
            'started_at' => $now,
            'updated_at' => $now
        ]);

        // Insert answer signal into call_signals so caller picks it up immediately
        $this->db->insert('call_signals', [
            'call_id'    => $call_id,
            'sender_id'  => $my_id,
            'type'       => 'answer',
            'payload'    => json_encode(['answer_sdp' => $answer_sdp ?: '']),
            'created_at' => $now
        ]);

        // High priority FCM push event so caller transitions to connected without waiting
        $this->send_fcm_notification((int)$call['caller_id'], 'Call Accepted', 'Call accepted', [
            'type'       => 'call_accepted',
            'call_id'    => (string)$call_id,
            'answer_sdp' => (string)($answer_sdp ?: '')
        ]);

        $this->response(true, 'Call accepted', [
            'call_id'    => $call_id,
            'status'     => 'accepted',
            'started_at' => $now
        ], 200);
    }

    /**
     * POST api/call_reject
     * Declines or rejects an incoming ringing call.
     */
    public function call_reject()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $call_id      = (int)$this->get_input('call_id');
        $reason       = strtolower(trim((string)$this->get_input('reason')));
        $final_status = in_array($reason, ['busy', 'missed', 'rejected', 'cancelled']) ? $reason : 'rejected';

        if (empty($call_id)) {
            $this->response(false, 'call_id is required', null, 422);
        }

        $call = $this->db->where('id', $call_id)->get('calls')->row_array();
        if (!$call) {
            $this->response(false, 'Call not found', null, 404);
        }

        if ((int)$call['receiver_id'] !== $my_id && (int)$call['caller_id'] !== $my_id) {
            $this->response(false, 'Not authorized for this call', null, 403);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->where('id', $call_id)->update('calls', [
            'status'     => $final_status,
            'ended_at'   => $now,
            'updated_at' => $now
        ]);

        // Record call entry into chat conversation like WhatsApp
        $this->log_call_as_chat_message(
            $call_id,
            (int)$call['caller_id'],
            (int)$call['receiver_id'],
            $call['call_type'],
            $final_status,
            0
        );

        // Notify other user via FCM so their ringing or active call UI/notification updates immediately
        $other_user_id = ((int)$call['caller_id'] === $my_id) ? (int)$call['receiver_id'] : (int)$call['caller_id'];
        $caller_user = ((int)$call['caller_id'] === $my_id)
            ? $current_user
            : ($this->db->where('id', (int)$call['caller_id'])->get('users')->row_array() ?: []);
        $caller_avatar = !empty($caller_user['profile_image']) ? $this->get_full_url($caller_user['profile_image']) : '';
        $this->send_fcm_notification($other_user_id, 'Call Status', "Call {$final_status}", [
            'type'            => 'call_rejected',
            'call_id'         => (string)$call_id,
            'reason'          => (string)$final_status,
            'by_user_id'      => (string)$my_id,
            'caller_id'       => (string)$call['caller_id'],
            'caller_name'     => (string)($caller_user['name'] ?? 'Contact'),
            'caller_username' => (string)($caller_user['username'] ?? ''),
            'caller_avatar'   => (string)$caller_avatar,
            'call_type'       => (string)($call['call_type'] ?? 'audio')
        ]);

        $this->response(true, "Call marked as {$final_status}", [
            'call_id' => $call_id,
            'status'  => $final_status
        ], 200);
    }

    /**
     * POST api/call_end
     * Either participant ends or hangs up the active call.
     */
    public function call_end()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $call_id      = (int)$this->get_input('call_id');

        if (empty($call_id)) {
            $this->response(false, 'call_id is required', null, 422);
        }

        $call = $this->db->where('id', $call_id)->get('calls')->row_array();
        if (!$call) {
            $this->response(false, 'Call not found', null, 404);
        }

        if ((int)$call['caller_id'] !== $my_id && (int)$call['receiver_id'] !== $my_id) {
            $this->response(false, 'Not authorized for this call', null, 403);
        }

        $now = date('Y-m-d H:i:s');
        $duration = 0;
        if (!empty($call['started_at'])) {
            $duration = max(0, strtotime($now) - strtotime($call['started_at']));
        }

        $this->db->where('id', $call_id)->update('calls', [
            'status'           => 'ended',
            'ended_at'         => $now,
            'duration_seconds' => $duration,
            'updated_at'       => $now
        ]);

        // Record call entry into chat conversation like WhatsApp
        $this->log_call_as_chat_message(
            $call_id,
            (int)$call['caller_id'],
            (int)$call['receiver_id'],
            $call['call_type'],
            'ended',
            $duration
        );

        // Insert hangup signal so peer disconnects immediately
        $this->db->insert('call_signals', [
            'call_id'    => $call_id,
            'sender_id'  => $my_id,
            'type'       => 'hangup',
            'payload'    => json_encode(['by_user_id' => $my_id]),
            'created_at' => $now
        ]);

        // Push FCM hangup event to other user
        $other_user_id = ((int)$call['caller_id'] === $my_id) ? (int)$call['receiver_id'] : (int)$call['caller_id'];
        $this->send_fcm_notification($other_user_id, 'Call Ended', 'Call ended', [
            'type'       => 'call_ended',
            'call_id'    => (string)$call_id,
            'by_user_id' => (string)$my_id
        ]);

        $this->response(true, 'Call ended', [
            'call_id'          => $call_id,
            'status'           => 'ended',
            'duration_seconds' => $duration
        ], 200);
    }

    /**
     * GET api/call_status
     * Returns current status, answer SDP, and call details.
     */
    public function call_status()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $call_id      = (int)$this->get_input('call_id');

        if (empty($call_id)) {
            $this->response(false, 'call_id is required', null, 422);
        }

        $call = $this->db->where('id', $call_id)->get('calls')->row_array();
        if (!$call) {
            $this->response(false, 'Call not found', null, 404);
        }

        if ((int)$call['caller_id'] !== $my_id && (int)$call['receiver_id'] !== $my_id) {
            $this->response(false, 'Not authorized for this call', null, 403);
        }

        // Auto-mark missed if ringing for more than 75 seconds without answer
        if ($call['status'] === 'ringing') {
            $created_ts = strtotime($call['created_at']);
            if (time() - $created_ts > 75) {
                $now = date('Y-m-d H:i:s');
                $this->db->where('id', $call_id)->update('calls', [
                    'status'     => 'missed',
                    'ended_at'   => $now,
                    'updated_at' => $now
                ]);
                $this->log_call_as_chat_message(
                    $call_id,
                    (int)$call['caller_id'],
                    (int)$call['receiver_id'],
                    $call['call_type'],
                    'missed',
                    0
                );
                $call['status'] = 'missed';
                $caller_user = $this->db->where('id', (int)$call['caller_id'])->get('users')->row_array() ?: [];
                $caller_avatar = !empty($caller_user['profile_image']) ? $this->get_full_url($caller_user['profile_image']) : '';
                $this->send_fcm_notification((int)$call['receiver_id'], 'Missed Call', 'Missed call', [
                    'type'            => 'call_rejected',
                    'call_id'         => (string)$call_id,
                    'reason'          => 'missed',
                    'by_user_id'      => (string)$call['caller_id'],
                    'caller_id'       => (string)$call['caller_id'],
                    'caller_name'     => (string)($caller_user['name'] ?? 'Contact'),
                    'caller_username' => (string)($caller_user['username'] ?? ''),
                    'caller_avatar'   => (string)$caller_avatar,
                    'call_type'       => (string)($call['call_type'] ?? 'audio')
                ]);
            }
        }

        $this->response(true, 'Call status', [
            'call_id'          => (int)$call['id'],
            'caller_id'        => (int)$call['caller_id'],
            'receiver_id'      => (int)$call['receiver_id'],
            'call_type'        => $call['call_type'],
            'status'           => $call['status'],
            'offer_sdp'        => $this->normalize_sdp($call['offer_sdp']),
            'answer_sdp'       => $this->normalize_sdp($call['answer_sdp']),
            'started_at'       => $call['started_at'],
            'duration_seconds' => (int)$call['duration_seconds']
        ], 200);
    }

    /**
     * GET api/incoming_call
     * Polling fallback to detect incoming ringing calls even when push notifications are disabled.
     */
    public function incoming_call()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];

        // Auto-expire stale ringing calls older than 40 seconds
        $this->db->query("
            UPDATE `calls`
            SET status = 'missed', ended_at = NOW(), updated_at = NOW()
            WHERE status = 'ringing'
              AND created_at < DATE_SUB(NOW(), INTERVAL 40 SECOND)
        ");

        $row = $this->db->select('c.id, c.caller_id, c.receiver_id, c.call_type, c.status, c.created_at, u.name AS caller_name, u.username AS caller_username, u.profile_image AS caller_avatar')
            ->from('calls c')
            ->join('users u', 'u.id = c.caller_id', 'inner')
            ->where('c.receiver_id', $my_id)
            ->where('c.status', 'ringing')
            ->order_by('c.id', 'DESC')
            ->limit(1)
            ->get()
            ->row_array();

        if (!$row) {
            $this->response(true, 'No incoming call', ['call' => null], 200);
        }

        $this->response(true, 'Incoming call active', [
            'call' => [
                'call_id'         => (int)$row['id'],
                'caller_id'       => (int)$row['caller_id'],
                'caller_name'     => $row['caller_name'],
                'caller_username' => $row['caller_username'] ?? null,
                'caller_avatar'   => !empty($row['caller_avatar']) ? $this->get_full_url($row['caller_avatar']) : null,
                'call_type'       => $row['call_type'],
                'status'          => $row['status'],
                'created_at'      => $row['created_at']
            ]
        ], 200);
    }

    /**
     * POST api/call_signal
     * Sends an ICE candidate or session signal to peer.
     */
    public function call_signal()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $call_id      = (int)$this->get_input('call_id');
        $type         = trim((string)$this->get_input('type'));
        $payload      = $this->get_input('payload');

        if (empty($call_id) || empty($payload)) {
            $this->response(false, 'call_id and payload are required', null, 422);
        }

        $call = $this->db->where('id', $call_id)->get('calls')->row_array();
        if (!$call || ((int)$call['caller_id'] !== $my_id && (int)$call['receiver_id'] !== $my_id)) {
            $this->response(false, 'Not authorized for this call', null, 403);
        }

        $sig_type = ($type === 'hangup') ? 'hangup' : 'ice_candidate';
        $now = date('Y-m-d H:i:s');

        $this->db->insert('call_signals', [
            'call_id'    => $call_id,
            'sender_id'  => $my_id,
            'type'       => $sig_type,
            'payload'    => is_string($payload) ? $payload : json_encode($payload),
            'created_at' => $now
        ]);

        // Refresh updated_at on active calls so live sessions never time out prematurely
        if ($call['status'] === 'accepted') {
            $this->db->where('id', $call_id)->update('calls', ['updated_at' => $now]);
        }

        $this->response(true, 'Signal sent', [
            'signal_id' => (int)$this->db->insert_id()
        ], 201);
    }

    /**
     * GET api/call_signals
     * Retrieves ICE candidate signals from peer for this call.
     */
    public function call_signals()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $call_id      = (int)$this->get_input('call_id');
        $after_id     = (int)$this->get_input('after_id');

        if (empty($call_id)) {
            $this->response(false, 'call_id is required', null, 422);
        }

        $signals = $this->db->where('call_id', $call_id)
            ->where('sender_id !=', $my_id)
            ->where('id >', $after_id)
            ->order_by('id', 'ASC')
            ->get('call_signals')
            ->result_array();

        $formatted = [];
        foreach ($signals as $s) {
            $payload = json_decode($s['payload'], true);
            $formatted[] = [
                'id'         => (int)$s['id'],
                'type'       => $s['type'],
                'payload'    => $payload !== null ? $payload : $s['payload'],
                'created_at' => $s['created_at']
            ];
        }

        $this->response(true, 'Signals retrieved', [
            'signals' => $formatted
        ], 200);
    }

    /**
     * GET api/call_logs
     * Returns user call history (both incoming and outgoing).
     */
    public function call_logs()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $limit        = min(50, max(1, (int)($this->get_input('limit') ?: 25)));
        $offset       = max(0, (int)($this->get_input('offset') ?: 0));

        // Fetch 1-to-1 calls (both outgoing & received)
        $sql = "SELECT c.*,
                       caller.name AS caller_name, caller.username AS caller_username, caller.profile_image AS caller_image,
                       receiver.name AS receiver_name, receiver.username AS receiver_username, receiver.profile_image AS receiver_image
                FROM `calls` c
                INNER JOIN users caller ON caller.id = c.caller_id
                INNER JOIN users receiver ON receiver.id = c.receiver_id
                WHERE c.caller_id = ? OR c.receiver_id = ?
                ORDER BY c.id DESC
                LIMIT ? OFFSET ?";

        $rows = $this->db->query($sql, [$my_id, $my_id, $limit, $offset])->result_array();

        $calls = [];
        foreach ($rows as $r) {
            $is_outgoing = ((int)$r['caller_id'] === $my_id);
            $partner_id = $is_outgoing ? (int)$r['receiver_id'] : (int)$r['caller_id'];
            $partner_name = $is_outgoing ? $r['receiver_name'] : $r['caller_name'];
            $partner_username = $is_outgoing ? ($r['receiver_username'] ?? null) : ($r['caller_username'] ?? null);
            $partner_image = $is_outgoing ? $r['receiver_image'] : $r['caller_image'];

            $calls[] = [
                'id'               => 'call_' . (int)$r['id'],
                'raw_id'           => (int)$r['id'],
                'is_group'         => false,
                'call_type'        => $r['call_type'],
                'direction'        => $is_outgoing ? 'outgoing' : 'incoming',
                'status'           => $r['status'],
                'duration_seconds' => (int)$r['duration_seconds'],
                'partner'          => [
                    'id'            => $partner_id,
                    'name'          => $partner_name,
                    'username'      => $partner_username,
                    'profile_image' => !empty($partner_image) ? $this->get_full_url($partner_image) : null
                ],
                'started_at'       => $r['started_at'],
                'ended_at'         => $r['ended_at'],
                'created_at'       => $r['created_at']
            ];
        }

        // Also include group calls where user initiated or participated (received / joined / missed)
        if ($offset === 0 && $this->db->table_exists('group_calls') && $this->db->table_exists('group_call_participants')) {
            $gsql = "SELECT gc.id AS group_call_id, gc.group_id, gc.initiator_id, gc.call_type, gc.status AS call_status,
                            gc.created_at, gc.ended_at,
                            g.title AS group_title, g.icon AS group_icon,
                            gcp.status AS my_status, gcp.joined_at, gcp.left_at,
                            init_u.name AS initiator_name
                     FROM `group_call_participants` gcp
                     INNER JOIN `group_calls` gc ON gc.id = gcp.group_call_id
                     INNER JOIN `groups` g ON g.id = gc.group_id
                     LEFT JOIN `users` init_u ON init_u.id = gc.initiator_id
                     WHERE gcp.user_id = ?
                     ORDER BY gc.id DESC
                     LIMIT 25";
            $grows = $this->db->query($gsql, [$my_id])->result_array();
            foreach ($grows as $gr) {
                $is_out = ((int)$gr['initiator_id'] === $my_id);
                $my_status = $gr['my_status'];
                $log_status = 'ended';
                if ($my_status === 'declined') {
                    $log_status = 'rejected';
                } elseif (empty($gr['joined_at']) && !$is_out) {
                    $log_status = 'missed';
                }
                $dur = 0;
                if (!empty($gr['joined_at'])) {
                    $end_ts = !empty($gr['left_at']) ? strtotime($gr['left_at']) : (!empty($gr['ended_at']) ? strtotime($gr['ended_at']) : time());
                    $dur = max(0, $end_ts - strtotime($gr['joined_at']));
                }

                $calls[] = [
                    'id'               => 'gcall_' . (int)$gr['group_call_id'],
                    'raw_id'           => (int)$gr['group_call_id'],
                    'is_group'         => true,
                    'call_type'        => $gr['call_type'],
                    'direction'        => $is_out ? 'outgoing' : 'incoming',
                    'status'           => $log_status,
                    'duration_seconds' => (int)$dur,
                    'group'            => [
                        'id'       => (int)$gr['group_id'],
                        'group_id' => (int)$gr['group_id'],
                        'title'    => $gr['group_title'] ?: 'Group Call',
                        'icon'     => !empty($gr['group_icon']) ? $this->get_full_url($gr['group_icon']) : null,
                    ],
                    'partner'          => [
                        'id'            => (int)$gr['group_id'],
                        'name'          => ($gr['group_title'] ?: 'Group Call') . ($is_out ? '' : ' • ' . ($gr['initiator_name'] ?: 'Member')),
                        'profile_image' => !empty($gr['group_icon']) ? $this->get_full_url($gr['group_icon']) : null,
                    ],
                    'started_at'       => $gr['joined_at'],
                    'ended_at'         => $gr['ended_at'],
                    'created_at'       => $gr['created_at']
                ];
            }

            usort($calls, function ($a, $b) {
                return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
            });
            $calls = array_slice($calls, 0, $limit);
        }

        $this->response(true, 'Call logs retrieved', [
            'calls' => $calls
        ], 200);
    }

    /*
    |--------------------------------------------------------------------------
    | GROUP VOICE & VIDEO CALLING ENDPOINTS (MULTI-PEER MESH WEBRTC)
    |--------------------------------------------------------------------------
    */

    /**
     * Helper: formats all participants for a group call session
     */
    private function get_group_call_participants_list($group_call_id)
    {
        $sql = "SELECT gcp.user_id, gcp.status, gcp.joined_at, gcp.left_at, gcp.updated_at,
                       u.name, u.username, u.profile_image
                FROM `group_call_participants` gcp
                INNER JOIN `users` u ON u.id = gcp.user_id
                WHERE gcp.group_call_id = ?
                ORDER BY (gcp.status = 'joined') DESC, gcp.id ASC";
        $rows = $this->db->query($sql, [(int)$group_call_id])->result_array();
        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'user_id'       => (int)$r['user_id'],
                'name'          => $r['name'],
                'username'      => $r['username'] ?? null,
                'profile_image' => !empty($r['profile_image']) ? $this->get_full_url($r['profile_image']) : null,
                'status'        => $r['status'],
                'joined_at'     => $r['joined_at'],
            ];
        }
        return $list;
    }

    /**
     * POST api/group_call_start
     * Starts or joins an active group voice/video call and rings other active group members.
     */
    public function group_call_start()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');
        $call_type    = strtolower(trim((string)$this->get_input('call_type'))) === 'audio' ? 'audio' : 'video';

        if (empty($group_id)) {
            $this->response(false, 'group_id is required', null, 422);
        }

        // Verify caller is an active group member
        $membership = $this->db->where('group_id', $group_id)
            ->where('user_id', $my_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$membership) {
            $this->response(false, 'You must be an active member of this group to start a call', null, 403);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found', null, 404);
        }

        $now = date('Y-m-d H:i:s');

        // Auto-close orphaned active group calls older than 2 hours
        $this->db->query("
            UPDATE `group_calls`
            SET status = 'ended', ended_at = NOW()
            WHERE status = 'active'
              AND created_at < DATE_SUB(NOW(), INTERVAL 2 HOUR)
        ");

        // Reuse active call in this group if someone is already in it, otherwise create fresh
        $active_call = $this->db->where('group_id', $group_id)
            ->where('status', 'active')
            ->order_by('id', 'DESC')
            ->get('group_calls')
            ->row_array();

        if ($active_call) {
            $joined_count = (int)$this->db->where('group_call_id', (int)$active_call['id'])
                ->where('status', 'joined')
                ->count_all_results('group_call_participants');
            if ($joined_count === 0) {
                $this->db->where('id', (int)$active_call['id'])->update('group_calls', [
                    'status'   => 'ended',
                    'ended_at' => $now
                ]);
                $active_call = null;
            }
        }

        $is_new_call = false;
        if ($active_call) {
            $group_call_id = (int)$active_call['id'];
            $call_type = $active_call['call_type'];
        } else {
            $is_new_call = true;
            $this->db->insert('group_calls', [
                'group_id'     => $group_id,
                'initiator_id' => $my_id,
                'call_type'    => $call_type,
                'status'       => 'active',
                'created_at'   => $now,
                'ended_at'     => null
            ]);
            $group_call_id = (int)$this->db->insert_id();
        }

        // Upsert current user as joined
        $existing_me = $this->db->where('group_call_id', $group_call_id)
            ->where('user_id', $my_id)
            ->get('group_call_participants')
            ->row_array();

        if ($existing_me) {
            $this->db->where('id', (int)$existing_me['id'])->update('group_call_participants', [
                'status'     => 'joined',
                'joined_at'  => $now,
                'left_at'    => null,
                'updated_at' => $now
            ]);
        } else {
            $this->db->insert('group_call_participants', [
                'group_call_id' => $group_call_id,
                'user_id'       => $my_id,
                'status'        => 'joined',
                'joined_at'     => $now,
                'left_at'       => null,
                'updated_at'    => $now
            ]);
        }

        // If new call, ring all other active group members & dispatch FCM
        if ($is_new_call) {
            $other_members = $this->db->select('user_id')
                ->where('group_id', $group_id)
                ->where('status', 'active')
                ->where('user_id !=', $my_id)
                ->get('group_members')
                ->result_array();

            if (empty($other_members)) {
                $this->db->where('id', $group_call_id)->update('group_calls', [
                    'status'   => 'ended',
                    'ended_at' => $now
                ]);
                $this->db->where('group_call_id', $group_call_id)
                    ->where('user_id', $my_id)
                    ->update('group_call_participants', ['status' => 'left', 'left_at' => $now, 'updated_at' => $now]);
                $this->response(false, 'Add at least one other member to start a group call', null, 400);
            }

            $group_icon = !empty($group['icon']) ? $this->get_full_url($group['icon']) : '';
            $call_label = ($call_type === 'video') ? 'Incoming Group Video Call' : 'Incoming Group Voice Call';

            foreach ($other_members as $m) {
                $uid = (int)$m['user_id'];
                $this->db->query(
                    "INSERT INTO `group_call_participants` (group_call_id, user_id, status, updated_at)
                     VALUES (?, ?, 'ringing', ?)
                     ON DUPLICATE KEY UPDATE status = 'ringing', updated_at = VALUES(updated_at)",
                    [$group_call_id, $uid, $now]
                );

                $this->send_fcm_notification($uid, $group['title'], "{$current_user['name']} started a {$call_type} call", [
                    'type'          => 'incoming_group_call',
                    'group_call_id' => (string)$group_call_id,
                    'group_id'      => (string)$group_id,
                    'group_title'   => (string)$group['title'],
                    'group_icon'    => (string)$group_icon,
                    'caller_id'     => (string)$my_id,
                    'caller_name'   => (string)$current_user['name'],
                    'call_type'     => (string)$call_type
                ]);
            }
        }

        $participants = $this->get_group_call_participants_list($group_call_id);

        $this->response(true, 'Group call started', [
            'group_call_id' => $group_call_id,
            'group_id'      => $group_id,
            'group_title'   => $group['title'],
            'group_icon'    => !empty($group['icon']) ? $this->get_full_url($group['icon']) : null,
            'call_type'     => $call_type,
            'status'        => 'active',
            'participants'  => $participants,
            'created_at'    => $now
        ], 201);
    }

    /**
     * POST api/group_call_join
     * Joins an active group call as a participant.
     */
    public function group_call_join()
    {
        $current_user  = $this->authenticate();
        $my_id         = (int)$current_user['id'];
        $group_call_id = (int)$this->get_input('group_call_id');

        if (empty($group_call_id)) {
            $this->response(false, 'group_call_id is required', null, 422);
        }

        $gc = $this->db->where('id', $group_call_id)->get('group_calls')->row_array();
        if (!$gc || $gc['status'] !== 'active') {
            $this->response(false, 'Group call has ended', null, 404);
        }

        $membership = $this->db->where('group_id', (int)$gc['group_id'])
            ->where('user_id', $my_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        if (!$membership) {
            $this->response(false, 'You are not an active member of this group', null, 403);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->query(
            "INSERT INTO `group_call_participants` (group_call_id, user_id, status, joined_at, left_at, updated_at)
             VALUES (?, ?, 'joined', ?, NULL, ?)
             ON DUPLICATE KEY UPDATE status = 'joined', joined_at = ?, left_at = NULL, updated_at = ?",
            [$group_call_id, $my_id, $now, $now, $now, $now]
        );

        $group = $this->db->where('id', (int)$gc['group_id'])->get('groups')->row_array();
        $participants = $this->get_group_call_participants_list($group_call_id);

        $this->response(true, 'Joined group call', [
            'group_call_id' => $group_call_id,
            'group_id'      => (int)$gc['group_id'],
            'group_title'   => $group['title'] ?? 'Group Call',
            'group_icon'    => !empty($group['icon']) ? $this->get_full_url($group['icon']) : null,
            'call_type'     => $gc['call_type'],
            'status'        => 'active',
            'participants'  => $participants
        ], 200);
    }

    /**
     * POST api/group_call_leave
     * Leaves or declines a group call and ends the session once all joined participants leave.
     */
    public function group_call_leave()
    {
        $current_user  = $this->authenticate();
        $my_id         = (int)$current_user['id'];
        $group_call_id = (int)$this->get_input('group_call_id');
        $action        = strtolower(trim((string)$this->get_input('action', 'left')));
        $final_state   = ($action === 'declined') ? 'declined' : 'left';

        if (empty($group_call_id)) {
            $this->response(false, 'group_call_id is required', null, 422);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->where('group_call_id', $group_call_id)
            ->where('user_id', $my_id)
            ->update('group_call_participants', [
                'status'     => $final_state,
                'left_at'    => $now,
                'updated_at' => $now
            ]);

        // Notify remaining joined peers of departure
        $joined = $this->db->select('user_id')
            ->where('group_call_id', $group_call_id)
            ->where('status', 'joined')
            ->where('user_id !=', $my_id)
            ->get('group_call_participants')
            ->result_array();

        foreach ($joined as $j) {
            $this->db->insert('group_call_signals', [
                'group_call_id'  => $group_call_id,
                'sender_id'      => $my_id,
                'target_user_id' => (int)$j['user_id'],
                'type'           => 'leave',
                'payload'        => json_encode(['user_id' => $my_id]),
                'created_at'     => $now
            ]);
        }

        if (count($joined) === 0) {
            $ringing_peers = $this->db->select('user_id')
                ->where('group_call_id', $group_call_id)
                ->where('status', 'ringing')
                ->where('user_id !=', $my_id)
                ->get('group_call_participants')
                ->result_array();

            $this->db->where('id', $group_call_id)->update('group_calls', [
                'status'   => 'ended',
                'ended_at' => $now
            ]);
            // Stop any remaining unanswered ringing invites
            $this->db->where('group_call_id', $group_call_id)
                ->where('status', 'ringing')
                ->update('group_call_participants', ['status' => 'left', 'left_at' => $now, 'updated_at' => $now]);

            foreach ($ringing_peers as $rp) {
                $this->send_fcm_notification((int)$rp['user_id'], 'Group Call Ended', 'Group call ended', [
                    'type'          => 'group_call_ended',
                    'group_call_id' => (string)$group_call_id
                ]);
            }
        } else {
            // Check how many are still ringing; if only 1 joined person remains and nobody else is ringing, end call automatically
            $ringing_count = (int)$this->db->where('group_call_id', $group_call_id)
                ->where('status', 'ringing')
                ->count_all_results('group_call_participants');

            if (count($joined) <= 1 && $ringing_count === 0) {
                $this->db->where('id', $group_call_id)->update('group_calls', [
                    'status'   => 'ended',
                    'ended_at' => $now
                ]);
                $this->db->where('group_call_id', $group_call_id)
                    ->where('status', 'joined')
                    ->update('group_call_participants', ['status' => 'left', 'left_at' => $now, 'updated_at' => $now]);
            }
        }

        $gc_now = $this->db->select('status')->where('id', $group_call_id)->get('group_calls')->row_array();

        $this->response(true, "Group call {$final_state}", [
            'group_call_id' => $group_call_id,
            'status'        => ($gc_now && $gc_now['status'] === 'ended') ? 'ended' : 'active'
        ], 200);
    }

    /**
     * GET api/group_call_status
     * Returns live status and participant roster for a group call.
     */
    public function group_call_status()
    {
        $current_user  = $this->authenticate();
        $my_id         = (int)$current_user['id'];
        $group_call_id = (int)$this->get_input('group_call_id');

        if (empty($group_call_id)) {
            $this->response(false, 'group_call_id is required', null, 422);
        }

        $gc = $this->db->where('id', $group_call_id)->get('group_calls')->row_array();
        if (!$gc) {
            $this->response(false, 'Group call not found', null, 404);
        }

        // Verify membership
        $membership = $this->db->where('group_id', (int)$gc['group_id'])
            ->where('user_id', $my_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();
        if (!$membership) {
            $this->response(false, 'Not authorized', null, 403);
        }

        // Expire un-answered ringing invites older than 45 seconds
        $this->db->query("
            UPDATE `group_call_participants`
            SET status = 'left', updated_at = NOW()
            WHERE group_call_id = ? AND status = 'ringing' AND updated_at < DATE_SUB(NOW(), INTERVAL 45 SECOND)
        ", [$group_call_id]);

        $participants = $this->get_group_call_participants_list($group_call_id);
        $joined_count  = 0;
        $ringing_count = 0;
        foreach ($participants as $p) {
            if ($p['status'] === 'joined') $joined_count++;
            elseif ($p['status'] === 'ringing') $ringing_count++;
        }

        // End group call automatically when 0 remain OR only 1 joined person remains with nobody still ringing
        if ($gc['status'] === 'active' && ($joined_count === 0 || ($joined_count <= 1 && $ringing_count === 0))) {
            $now = date('Y-m-d H:i:s');
            $this->db->where('id', $group_call_id)->update('group_calls', [
                'status'   => 'ended',
                'ended_at' => $now
            ]);
            $this->db->where('group_call_id', $group_call_id)
                ->where('status', 'joined')
                ->update('group_call_participants', [
                    'status'     => 'left',
                    'left_at'    => $now,
                    'updated_at' => $now
                ]);
            $gc['status'] = 'ended';
        }

        $this->response(true, 'Group call status', [
            'group_call_id' => $group_call_id,
            'group_id'      => (int)$gc['group_id'],
            'call_type'     => $gc['call_type'],
            'status'        => $gc['status'],
            'participants'  => $participants
        ], 200);
    }

    /**
     * GET api/incoming_group_call
     * Polling fallback for incoming group voice/video calls.
     */
    public function incoming_group_call()
    {
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];

        $row = $this->db->select('gc.id AS group_call_id, gc.group_id, gc.initiator_id, gc.call_type, gc.created_at, g.title AS group_title, g.icon AS group_icon, u.name AS caller_name')
            ->from('group_call_participants gcp')
            ->join('group_calls gc', 'gc.id = gcp.group_call_id', 'inner')
            ->join('groups g', 'g.id = gc.group_id', 'inner')
            ->join('users u', 'u.id = gc.initiator_id', 'inner')
            ->where('gcp.user_id', $my_id)
            ->where('gcp.status', 'ringing')
            ->where('gc.status', 'active')
            ->where('gc.created_at >=', date('Y-m-d H:i:s', time() - 45))
            ->order_by('gc.id', 'DESC')
            ->limit(1)
            ->get()
            ->row_array();

        if (!$row) {
            $this->response(true, 'No incoming group call', ['group_call' => null], 200);
        }

        $this->response(true, 'Incoming group call active', [
            'group_call' => [
                'group_call_id' => (int)$row['group_call_id'],
                'group_id'      => (int)$row['group_id'],
                'group_title'   => $row['group_title'],
                'group_icon'    => !empty($row['group_icon']) ? $this->get_full_url($row['group_icon']) : null,
                'caller_id'     => (int)$row['initiator_id'],
                'caller_name'   => $row['caller_name'],
                'call_type'     => $row['call_type'],
                'created_at'    => $row['created_at']
            ]
        ], 200);
    }

    /**
     * POST api/group_call_signal
     * Routes targeted offer/answer/ICE candidate between two participants in a group call.
     */
    public function group_call_signal()
    {
        $current_user   = $this->authenticate();
        $my_id          = (int)$current_user['id'];
        $group_call_id  = (int)$this->get_input('group_call_id');
        $target_user_id = (int)$this->get_input('target_user_id');
        $type           = strtolower(trim((string)$this->get_input('type')));
        $raw_payload    = $this->get_input('payload', null, false);

        if (empty($group_call_id) || empty($target_user_id) || empty($raw_payload)) {
            $this->response(false, 'group_call_id, target_user_id, and payload are required', null, 422);
        }

        if (!in_array($type, ['offer', 'answer', 'ice_candidate', 'leave'])) {
            $this->response(false, 'Invalid signal type', null, 422);
        }

        $payload_arr = is_array($raw_payload) ? $raw_payload : json_decode((string)$raw_payload, true);
        if (is_array($payload_arr) && !empty($payload_arr['sdp'])) {
            $payload_arr['sdp'] = $this->normalize_sdp($payload_arr['sdp']);
        }
        $payload_str = is_array($payload_arr) ? json_encode($payload_arr) : (string)$raw_payload;

        $now = date('Y-m-d H:i:s');
        $this->db->insert('group_call_signals', [
            'group_call_id'  => $group_call_id,
            'sender_id'      => $my_id,
            'target_user_id' => $target_user_id,
            'type'           => $type,
            'payload'        => $payload_str,
            'created_at'     => $now
        ]);

        // Keep participant heartbeat fresh
        $this->db->where('group_call_id', $group_call_id)
            ->where('user_id', $my_id)
            ->update('group_call_participants', ['updated_at' => $now]);

        $this->response(true, 'Group signal sent', [
            'signal_id' => (int)$this->db->insert_id()
        ], 201);
    }

    /**
     * GET api/group_call_signals
     * Fetches targeted WebRTC signals sent to current user in this group call.
     */
    public function group_call_signals()
    {
        $current_user  = $this->authenticate();
        $my_id         = (int)$current_user['id'];
        $group_call_id = (int)$this->get_input('group_call_id');
        $after_id      = (int)$this->get_input('after_id', 0);

        if (empty($group_call_id)) {
            $this->response(false, 'group_call_id is required', null, 422);
        }

        $rows = $this->db->where('group_call_id', $group_call_id)
            ->where('target_user_id', $my_id)
            ->where('id >', $after_id)
            ->order_by('id', 'ASC')
            ->get('group_call_signals')
            ->result_array();

        $formatted = [];
        foreach ($rows as $s) {
            $payload = json_decode($s['payload'], true);
            if (is_array($payload) && !empty($payload['sdp'])) {
                $payload['sdp'] = $this->normalize_sdp($payload['sdp']);
            }
            $formatted[] = [
                'id'         => (int)$s['id'],
                'sender_id'  => (int)$s['sender_id'],
                'type'       => $s['type'],
                'payload'    => $payload !== null ? $payload : $s['payload'],
                'created_at' => $s['created_at']
            ];
        }

        $this->response(true, 'Group signals retrieved', [
            'signals' => $formatted
        ], 200);
    }

    /**
     * Logs call events (ended, missed, rejected) as inline chat messages
     * so they appear directly in the conversation like WhatsApp.
     */
    private function log_call_as_chat_message($call_id, $caller_id, $receiver_id, $call_type, $status, $duration_seconds = 0)
    {
        try {
            $conv_id = $this->get_or_create_conversation((int)$caller_id, (int)$receiver_id);
            if (!$conv_id) return;

            $now = date('Y-m-d H:i:s');
            $call_meta = json_encode([
                'call_id'          => (int)$call_id,
                'call_type'        => $call_type,
                'status'           => $status,
                'duration_seconds' => (int)$duration_seconds,
            ]);

            $this->db->insert('messages', [
                'conversation_id' => $conv_id,
                'sender_id'       => (int)$caller_id,
                'receiver_id'     => (int)$receiver_id,
                'message_type'    => 'call',
                'message_text'    => $call_meta,
                'media_url'       => null,
                'media_size'      => 0,
                'status'          => 'delivered',
                'created_at'      => $now
            ]);
            $msg_id = (int)$this->db->insert_id();

            $this->db->where('id', $conv_id)->update('conversations', [
                'last_message_id' => $msg_id,
                'updated_at'      => $now
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'log_call_as_chat_message failed: ' . $e->getMessage());
        }
    }

    /**
     * Broadcasts an FCM push notification to all active members of a group except the sender.
     */
    private function broadcast_group_fcm($group_id, $sender_id, $title, $body, array $data = [])
    {
        if (!self::NOTIFICATIONS_ENABLED) {
            return;
        }
        try {
            $members = $this->db->select('user_id')
                ->where('group_id', (int)$group_id)
                ->where('status', 'active')
                ->where('user_id !=', (int)$sender_id)
                ->get('group_members')
                ->result_array();

            if (empty($members)) {
                return;
            }

            $user_ids = array_column($members, 'user_id');

            // Skip message notifications for members who muted this group (calls still ring)
            if (($data['type'] ?? '') === 'group_chat' && $this->db->table_exists('chat_mutes')) {
                $muted_rows = $this->db->select('user_id')
                    ->where('chat_type', 'group')
                    ->where('target_id', (int)$group_id)
                    ->where_in('user_id', $user_ids)
                    ->get('chat_mutes')
                    ->result_array();
                $muted_ids = array_map('intval', array_column($muted_rows, 'user_id'));
                if (!empty($muted_ids)) {
                    $user_ids = array_values(array_diff(array_map('intval', $user_ids), $muted_ids));
                }
                if (empty($user_ids)) {
                    return;
                }
            }

            $tokens = $this->db->select('id, user_id, fcm_token')
                ->where_in('user_id', $user_ids)
                ->get('device_tokens')
                ->result_array();

            if (empty($tokens)) {
                return;
            }

            $access_token = $this->get_fcm_access_token();
            if (!$access_token) {
                return;
            }

            $string_data = [];
            foreach ($data as $k => $v) {
                $string_data[(string)$k] = (string)$v;
            }

            $url = 'https://fcm.googleapis.com/v1/projects/' . self::FCM_PROJECT_ID . '/messages:send';

            foreach ($tokens as $t) {
                $payload = [
                    'message' => [
                        'token'        => $t['fcm_token'],
                        'notification' => [
                            'title' => (string)$title,
                            'body'  => (string)$body
                        ],
                        'data'         => $string_data,
                        'android'      => [
                            'priority'     => 'HIGH',
                            'notification' => [
                                'channel_id'              => 'chat_messages',
                                'sound'                   => 'default',
                                'default_sound'           => true,
                                'default_vibrate_timings' => true,
                                'notification_priority'   => 'PRIORITY_MAX',
                                'visibility'              => 'PUBLIC'
                            ]
                        ]
                    ]
                ];

                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Authorization: Bearer ' . $access_token,
                    'Content-Type: application/json; UTF-8'
                ]);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 6);

                $response  = curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curl_err  = curl_error($ch);
                curl_close($ch);

                $resp_str = $curl_err ? 'CURL Error: ' . $curl_err : $response;

                // Log response
                $this->db->insert('notification_logs', [
                    'user_id'      => (int)$t['user_id'],
                    'title'        => (string)$title,
                    'body'         => (string)$body,
                    'fcm_response' => substr($resp_str, 0, 4000),
                    'created_at'   => date('Y-m-d H:i:s')
                ]);

                // Auto clean up dead tokens
                if ($http_code === 404 || strpos($resp_str, 'UNREGISTERED') !== false) {
                    $this->db->where('id', $t['id'])->delete('device_tokens');
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Group FCM Broadcast Exception: ' . $e->getMessage());
        }
    }
















    // =========================================================================
    // 5. PRIVATE UTILITY & HELPER METHODS
    // =========================================================================

    /**
     * Handles CORS headers and OPTIONS preflight requests.
     */
    private function handle_cors()
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : '';
        if ($method === 'OPTIONS') {
            $this->output->set_status_header(200)->_display();
            exit;
        }
    }

    /**
     * Output standard JSON response and terminate.
     */
    private function response($status, $message, $data = null, $http_code = 200)
    {
        if ($data === null) {
            $data = (object)[];
        }

        $payload = [
            'status'  => (bool)$status,
            'message' => (string)$message,
            'data'    => $data
        ];

        $this->output
            ->set_status_header($http_code)
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->_display();
        exit;
    }

    /**
     * Extracts input parameter supporting JSON body, form-data, and query parameters.
     */
    private function get_input($key = null, $default = null, $trim = true)
    {
        static $input_data = null;

        if ($input_data === null) {
            $get  = $this->input->get(NULL, TRUE) ?: [];
            $post = $this->input->post(NULL, TRUE) ?: [];

            // Robust query string recovery for Nginx / index.php routing
            if (!empty($_SERVER['QUERY_STRING'])) {
                $qs = $_SERVER['QUERY_STRING'];
                // Handle second '?' e.g. /api/messages?other_user_id=1
                $pos = strpos($qs, '?');
                if ($pos !== false) {
                    parse_str(substr($qs, $pos + 1), $extra_get);
                    if (is_array($extra_get)) {
                        $get = array_merge($get, $extra_get);
                    }
                }
                // Handle & e.g. /api/messages&other_user_id=1
                parse_str($qs, $all_get);
                if (is_array($all_get)) {
                    foreach ($all_get as $k => $v) {
                        if (strpos($k, '/') === false && strpos($k, 'api') === false) {
                            $get[$k] = $v;
                        }
                    }
                }
            }

            // Also check REQUEST_URI for trailing query strings
            if (!empty($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], '?') !== false) {
                $uri_parts = explode('?', $_SERVER['REQUEST_URI']);
                if (count($uri_parts) > 1) {
                    for ($i = 1; $i < count($uri_parts); $i++) {
                        parse_str($uri_parts[$i], $uri_get);
                        if (is_array($uri_get)) {
                            foreach ($uri_get as $uk => $uv) {
                                if (strpos($uk, '/') === false && strpos($uk, 'api') === false) {
                                    $get[$uk] = $uv;
                                }
                            }
                        }
                    }
                }
            }

            $raw_body = file_get_contents('php://input');
            $json = [];
            if (!empty($raw_body)) {
                $decoded = json_decode($raw_body, true);
                if (is_array($decoded)) {
                    $json = $decoded;
                }
            }

            // Merged: JSON body takes precedence, followed by POST, then GET
            $input_data = array_merge($get, $post, $json);
        }

        if ($key === null) {
            return $input_data;
        }

        if (array_key_exists($key, $input_data)) {
            $val = $input_data[$key];
            return ($trim && is_string($val)) ? trim($val) : $val;
        }

        return $default;
    }

    private function normalize_username($username)
    {
        return strtolower(ltrim(trim((string)$username), '@'));
    }

    private function validate_username($username)
    {
        return (bool)preg_match('/^[a-z0-9._]{3,30}$/', (string)$username);
    }

    private function normalize_sdp($sdp)
    {
        if (!is_string($sdp) || trim($sdp) === '') {
            return null;
        }
        $normalized = str_replace(["\r\n", "\r"], "\n", $sdp);
        $normalized = str_replace("\n", "\r\n", $normalized);
        if (substr($normalized, -2) !== "\r\n") {
            $normalized .= "\r\n";
        }
        return $normalized;
    }

    private function get_full_url($path)
    {
        if (empty($path)) {
            return null;
        }
        if (preg_match('/^https?:\/\//i', $path)) {
            return $path;
        }
        return base_url(ltrim($path, '/'));
    }

    private function get_connection_info($my_id, $other_id)
    {
        $my_id    = (int)$my_id;
        $other_id = (int)$other_id;
        if ($my_id <= 0 || $other_id <= 0) {
            return ['status' => 'none', 'request_id' => null];
        }
        if ($my_id === $other_id) {
            return ['status' => 'self', 'request_id' => null];
        }

        $req = $this->db->group_start()
            ->group_start()->where('sender_id', $my_id)->where('receiver_id', $other_id)->group_end()
            ->or_group_start()->where('sender_id', $other_id)->where('receiver_id', $my_id)->group_end()
            ->group_end()
            ->get('friend_requests')
            ->row_array();

        if (!$req) {
            return ['status' => 'none', 'request_id' => null];
        }

        $status = $req['status'];
        if ($status === 'pending') {
            $status = ((int)$req['sender_id'] === $my_id) ? 'pending_sent' : 'pending_received';
        } elseif ($status === 'rejected') {
            $status = 'none';
        }

        return [
            'status'     => $status,
            'request_id' => (int)$req['id']
        ];
    }

    private function are_users_connected($user_a, $user_b)
    {
        $info = $this->get_connection_info($user_a, $user_b);
        return $info['status'] === 'accepted';
    }

    /**
     * RFC 7515 Base64URL encoder.
     */
    private function base64url_encode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * RFC 7515 Base64URL decoder.
     */
    private function base64url_decode($data)
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/'));
    }

    /**
     * Retrieves the JWT secret key.
     * Supports environment variable override (JWT_SECRET) for live/production deployments.
     */
    private function get_jwt_secret()
    {
        $env_secret = getenv('JWT_SECRET');
        if (!empty($env_secret)) {
            return $env_secret;
        }

        return self::JWT_SECRET;
    }

    /**
     * Generate an HS256 signed JWT string for a user using Firebase JWT.
     */
    private function generate_jwt($user_id)
    {
        $now = time();
        $payload = [
            'iss' => base_url(),
            'aud' => base_url(),
            'sub' => (int)$user_id,
            'iat' => $now,
            'exp' => $now + (self::JWT_EXPIRY_DAYS * 86400)
        ];

        return JWT::encode($payload, $this->get_jwt_secret(), 'HS256');
    }

    /**
     * Extracts Bearer token from authorization headers across varied server setups.
     */
    private function get_bearer_token()
    {
        $auth_header = null;

        if (function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            foreach ($headers as $k => $v) {
                if (strtolower($k) === 'authorization') {
                    $auth_header = $v;
                    break;
                }
            }
        }

        if (!$auth_header && function_exists('getallheaders')) {
            $headers = getallheaders();
            foreach ($headers as $k => $v) {
                if (strtolower($k) === 'authorization') {
                    $auth_header = $v;
                    break;
                }
            }
        }

        if (!$auth_header) {
            if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
                $auth_header = $_SERVER['HTTP_AUTHORIZATION'];
            } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
                $auth_header = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
            }
        }

        if ($auth_header && preg_match('/Bearer\s+(\S+)/i', $auth_header, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Verifies the JWT Bearer token and returns the authenticated user row using Firebase JWT.
     */
    private function authenticate()
    {
        $token = $this->get_bearer_token();
        if (!$token) {
            $this->response(false, 'Unauthorized: Access token is missing', null, 401);
        }

        try {
            $decoded = JWT::decode($token, new Key($this->get_jwt_secret(), 'HS256'));
        } catch (ExpiredException $e) {
            $this->response(false, 'Unauthorized: Token has expired', null, 401);
        } catch (SignatureInvalidException $e) {
            $this->response(false, 'Unauthorized: Token signature verification failed', null, 401);
        } catch (\Throwable $e) {
            $this->response(false, 'Unauthorized: Invalid token (' . $e->getMessage() . ')', null, 401);
        }

        $user_id = isset($decoded->sub) ? (int)$decoded->sub : 0;
        if (!$user_id) {
            $this->response(false, 'Unauthorized: Invalid token payload', null, 401);
        }

        $user = $this->db->where('id', $user_id)->get('users')->row_array();
        if (!$user) {
            $this->response(false, 'Unauthorized: User not found', null, 401);
        }

        if ((int)($user['is_blocked'] ?? 0) === 1 || (int)($user['role'] ?? 0) === 1) {
            $this->response(false, 'Your account has been blocked by an administrator. Access denied.', ['blocked' => true], 403);
        }

        return $user;
    }

    /**
     * Cleans sensitive fields and normalizes user profile data.
     */
    private function format_user(array $user)
    {
        unset($user['password_hash']);
        $user['id'] = (int)$user['id'];

        $is_online = (int)$user['is_online'];
        if ($is_online === 1 && !empty($user['last_seen'])) {
            if ((time() - strtotime($user['last_seen'])) > 60) {
                $is_online = 0;
            }
        }
        $user['is_online'] = $is_online;

        if (!empty($user['profile_image'])) {
            if (!preg_match('/^https?:\/\//i', $user['profile_image'])) {
                $user['profile_image'] = base_url($user['profile_image']);
            }
        } else {
            $user['profile_image'] = null;
        }

        return $user;
    }

    /**
     * Finds or creates a conversation record between two users (smaller user ID in user1_id).
     */
    private function get_or_create_conversation($user_a, $user_b)
    {
        $u1 = min((int)$user_a, (int)$user_b);
        $u2 = max((int)$user_a, (int)$user_b);

        $conv = $this->db->where('user1_id', $u1)
            ->where('user2_id', $u2)
            ->get('conversations')
            ->row_array();

        if ($conv) {
            return (int)$conv['id'];
        }

        $now = date('Y-m-d H:i:s');
        $this->db->insert('conversations', [
            'user1_id'        => $u1,
            'user2_id'        => $u2,
            'last_message_id' => null,
            'updated_at'      => $now
        ]);

        return (int)$this->db->insert_id();
    }

    /**
     * Ensures required upload and cache directories exist with forbidden index files.
     */
    private function ensure_directories()
    {
        $dirs = [
            FCPATH . self::UPLOAD_PROFILE_DIR,
            FCPATH . self::UPLOAD_CHAT_DIR,
            FCPATH . self::UPLOAD_POSTS_DIR,
            APPPATH . 'cache/'
        ];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
                @file_put_contents($dir . 'index.html', '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body>Directory access forbidden.</body></html>');
            }
        }
    }

    /**
     * Automatically applies schema migrations for edit/delete columns
     * so both local development and live servers support new features immediately.
     */
    private function ensure_schema()
    {
        static $schema_checked = false;
        if ($schema_checked) {
            return;
        }
        $schema_checked = true;

        try {
            // 1. Ensure groups table exists
            if (!$this->db->table_exists('groups')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `groups` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `title` VARCHAR(150) NOT NULL,
                    `description` TEXT NULL,
                    `icon` VARCHAR(255) NULL,
                    `created_by` INT NOT NULL,
                    `last_message_id` INT NULL,
                    `created_at` DATETIME NOT NULL,
                    `updated_at` DATETIME NOT NULL,
                    INDEX (`created_by`),
                    INDEX (`updated_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            } else {
                $fields = $this->db->list_fields('groups');
                if (!in_array('title', $fields)) {
                    if (in_array('name', $fields)) {
                        $this->db->query("ALTER TABLE `groups` CHANGE `name` `title` VARCHAR(150) NOT NULL");
                    } else {
                        $this->db->query("ALTER TABLE `groups` ADD COLUMN `title` VARCHAR(150) NOT NULL");
                    }
                }
                if (!in_array('description', $fields)) {
                    $this->db->query("ALTER TABLE `groups` ADD COLUMN `description` TEXT NULL");
                }
                if (!in_array('icon', $fields)) {
                    $this->db->query("ALTER TABLE `groups` ADD COLUMN `icon` VARCHAR(255) NULL");
                }
                if (!in_array('created_by', $fields)) {
                    $this->db->query("ALTER TABLE `groups` ADD COLUMN `created_by` INT NOT NULL");
                }
                if (!in_array('last_message_id', $fields)) {
                    $this->db->query("ALTER TABLE `groups` ADD COLUMN `last_message_id` INT NULL");
                }
                if (!in_array('created_at', $fields)) {
                    $this->db->query("ALTER TABLE `groups` ADD COLUMN `created_at` DATETIME NOT NULL");
                }
                if (!in_array('updated_at', $fields)) {
                    $this->db->query("ALTER TABLE `groups` ADD COLUMN `updated_at` DATETIME NOT NULL");
                }
            }

            // 2. Ensure group_members table exists
            if (!$this->db->table_exists('group_members')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `group_members` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `group_id` INT NOT NULL,
                    `user_id` INT NOT NULL,
                    `role` ENUM('admin', 'member') DEFAULT 'member',
                    `status` ENUM('active', 'pending') DEFAULT 'active',
                    `invited_by` INT NULL,
                    `last_read_message_id` INT DEFAULT 0,
                    `joined_at` DATETIME NOT NULL,
                    UNIQUE KEY `uniq_group_user` (`group_id`, `user_id`),
                    INDEX (`user_id`, `status`),
                    INDEX (`group_id`, `status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            } else {
                $gm_fields = $this->db->list_fields('group_members');
                if (!in_array('role', $gm_fields)) {
                    $this->db->query("ALTER TABLE `group_members` ADD COLUMN `role` ENUM('admin', 'member') DEFAULT 'member'");
                }
                if (!in_array('status', $gm_fields)) {
                    $this->db->query("ALTER TABLE `group_members` ADD COLUMN `status` ENUM('active', 'pending') DEFAULT 'active'");
                }
                if (!in_array('invited_by', $gm_fields)) {
                    $this->db->query("ALTER TABLE `group_members` ADD COLUMN `invited_by` INT NULL");
                }
                if (!in_array('last_read_message_id', $gm_fields)) {
                    $this->db->query("ALTER TABLE `group_members` ADD COLUMN `last_read_message_id` INT DEFAULT 0");
                }
                if (!in_array('joined_at', $gm_fields)) {
                    $this->db->query("ALTER TABLE `group_members` ADD COLUMN `joined_at` DATETIME NOT NULL");
                }
            }

            // 3. Ensure messages table supports group chat & edits
            if ($this->db->table_exists('messages')) {
                $fields = $this->db->list_fields('messages');
                if (!in_array('group_id', $fields)) {
                    $this->db->query("ALTER TABLE `messages` ADD COLUMN `group_id` INT(10) UNSIGNED NULL AFTER `conversation_id`, ADD INDEX (`group_id`)");
                    try { $this->db->query("ALTER TABLE `messages` DROP FOREIGN KEY `fk_messages_receiver`"); } catch (\Throwable $e) {}
                    try { $this->db->query("ALTER TABLE `messages` DROP FOREIGN KEY `fk_messages_conversation`"); } catch (\Throwable $e) {}
                    $this->db->query("ALTER TABLE `messages` MODIFY `receiver_id` INT(10) UNSIGNED NULL");
                    $this->db->query("ALTER TABLE `messages` MODIFY `conversation_id` INT(10) UNSIGNED NULL");
                    try { $this->db->query("ALTER TABLE `messages` ADD CONSTRAINT `fk_messages_receiver` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE"); } catch (\Throwable $e) {}
                    try { $this->db->query("ALTER TABLE `messages` ADD CONSTRAINT `fk_messages_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE"); } catch (\Throwable $e) {}
                }
                if (!in_array('is_edited', $fields)) {
                    $this->db->query("ALTER TABLE `messages` ADD COLUMN `is_edited` TINYINT(1) NOT NULL DEFAULT 0");
                }
                if (!in_array('edited_at', $fields)) {
                    $this->db->query("ALTER TABLE `messages` ADD COLUMN `edited_at` DATETIME NULL DEFAULT NULL");
                }
                if (!in_array('is_deleted', $fields)) {
                    $this->db->query("ALTER TABLE `messages` ADD COLUMN `is_deleted` TINYINT(1) NOT NULL DEFAULT 0");
                }
                if (!in_array('deleted_by_sender', $fields)) {
                    $this->db->query("ALTER TABLE `messages` ADD COLUMN `deleted_by_sender` TINYINT(1) NOT NULL DEFAULT 0");
                }
                if (!in_array('deleted_by_receiver', $fields)) {
                    $this->db->query("ALTER TABLE `messages` ADD COLUMN `deleted_by_receiver` TINYINT(1) NOT NULL DEFAULT 0");
                }
                try {
                    $this->db->query("ALTER TABLE `messages` MODIFY COLUMN `message_type` VARCHAR(32) NOT NULL DEFAULT 'text'");
                } catch (\Throwable $e) {}
            }

            // 4. Ensure calls table exists for 1-to-1 WebRTC audio/video calls
            if (!$this->db->table_exists('calls')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `calls` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `caller_id` INT(10) UNSIGNED NOT NULL,
                    `receiver_id` INT(10) UNSIGNED NOT NULL,
                    `call_type` ENUM('audio', 'video') NOT NULL DEFAULT 'audio',
                    `status` ENUM('ringing', 'accepted', 'rejected', 'missed', 'ended', 'busy', 'cancelled') NOT NULL DEFAULT 'ringing',
                    `offer_sdp` MEDIUMTEXT NULL,
                    `answer_sdp` MEDIUMTEXT NULL,
                    `started_at` DATETIME NULL DEFAULT NULL,
                    `ended_at` DATETIME NULL DEFAULT NULL,
                    `duration_seconds` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX `idx_calls_caller` (`caller_id`),
                    INDEX `idx_calls_receiver` (`receiver_id`),
                    INDEX `idx_calls_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            } else {
                try {
                    $this->db->query("ALTER TABLE `calls` MODIFY COLUMN `status` ENUM('ringing', 'accepted', 'rejected', 'missed', 'ended', 'busy', 'cancelled') NOT NULL DEFAULT 'ringing'");
                } catch (\Throwable $e) {}
            }

            // 5. Ensure call_signals table exists for WebRTC ICE candidates
            if (!$this->db->table_exists('call_signals')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `call_signals` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `call_id` INT(10) UNSIGNED NOT NULL,
                    `sender_id` INT(10) UNSIGNED NOT NULL,
                    `type` ENUM('ice_candidate', 'answer', 'offer', 'hangup') NOT NULL,
                    `payload` MEDIUMTEXT NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_signals_call_id` (`call_id`, `id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            } else {
                try {
                    $this->db->query("ALTER TABLE `call_signals` MODIFY COLUMN `type` ENUM('ice_candidate', 'answer', 'offer', 'hangup') NOT NULL");
                } catch (\Throwable $e) {}
            }

            // 6. Ensure users.username and admin/block columns exist
            if ($this->db->table_exists('users')) {
                $user_fields = $this->db->list_fields('users');
                if (!in_array('username', $user_fields)) {
                    $this->db->query("ALTER TABLE `users` ADD COLUMN `username` VARCHAR(50) NULL DEFAULT NULL AFTER `name`, ADD UNIQUE KEY `uniq_users_username` (`username`)");
                }
                if (!in_array('role', $user_fields)) {
                    $this->db->query("ALTER TABLE `users` ADD COLUMN `role` TINYINT(1) NOT NULL DEFAULT 0 AFTER `password_hash`");
                }
                if (!in_array('is_blocked', $user_fields)) {
                    $this->db->query("ALTER TABLE `users` ADD COLUMN `is_blocked` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_online`");
                }
                if (!in_array('blocked_at', $user_fields)) {
                    $this->db->query("ALTER TABLE `users` ADD COLUMN `blocked_at` DATETIME NULL DEFAULT NULL AFTER `is_blocked`");
                }
                if (!in_array('block_reason', $user_fields)) {
                    $this->db->query("ALTER TABLE `users` ADD COLUMN `block_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `blocked_at`");
                }
            }

            // 7. Ensure friend_requests table exists
            if (!$this->db->table_exists('friend_requests')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `friend_requests` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `sender_id` INT(10) UNSIGNED NOT NULL,
                    `receiver_id` INT(10) UNSIGNED NOT NULL,
                    `status` ENUM('pending', 'accepted', 'rejected') NOT NULL DEFAULT 'pending',
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `uniq_request_pair` (`sender_id`, `receiver_id`),
                    INDEX `idx_req_receiver_status` (`receiver_id`, `status`),
                    INDEX `idx_req_sender_status` (`sender_id`, `status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }

            // 8. Ensure user_posts table exists
            if (!$this->db->table_exists('user_posts')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `user_posts` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT(10) UNSIGNED NOT NULL,
                    `image_url` VARCHAR(255) NOT NULL,
                    `caption` TEXT NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_posts_user_id` (`user_id`, `created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }

            // 9. Ensure reports and announcements tables and required columns exist
            if (!$this->db->table_exists('reports')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `reports` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `reporter_id` INT(10) UNSIGNED NOT NULL,
                    `reported_user_id` INT(10) UNSIGNED NOT NULL,
                    `reported_message_id` INT(10) UNSIGNED NULL DEFAULT NULL,
                    `report_type` ENUM('user', 'message') NOT NULL DEFAULT 'user',
                    `message_snapshot` TEXT NULL,
                    `media_url_snapshot` VARCHAR(255) NULL DEFAULT NULL,
                    `reason` VARCHAR(120) NOT NULL,
                    `details` VARCHAR(500) NULL DEFAULT NULL,
                    `status` ENUM('pending', 'dismissed', 'blocked') NOT NULL DEFAULT 'pending',
                    `reviewed_by` INT(10) UNSIGNED NULL DEFAULT NULL,
                    `reviewed_at` DATETIME NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_rep_status` (`status`),
                    INDEX `idx_rep_reported_user` (`reported_user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            } else {
                $rep_fields = $this->db->list_fields('reports');
                if (!in_array('media_url_snapshot', $rep_fields)) {
                    $this->db->query("ALTER TABLE `reports` ADD COLUMN `media_url_snapshot` VARCHAR(255) NULL DEFAULT NULL AFTER `message_snapshot`");
                }
            }

            if (!$this->db->table_exists('announcements')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `announcements` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT(10) UNSIGNED NOT NULL,
                    `title` VARCHAR(150) NOT NULL,
                    `body` TEXT NOT NULL,
                    `target_users_count` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                    `devices_targeted` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                    `devices_sent` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_ann_created` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            } else {
                $ann_fields = $this->db->list_fields('announcements');
                if (!in_array('target_users_count', $ann_fields)) {
                    $this->db->query("ALTER TABLE `announcements` ADD COLUMN `target_users_count` INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `body`");
                }
                if (!in_array('devices_targeted', $ann_fields)) {
                    $this->db->query("ALTER TABLE `announcements` ADD COLUMN `devices_targeted` INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `target_users_count`");
                }
                if (!in_array('devices_sent', $ann_fields)) {
                    $this->db->query("ALTER TABLE `announcements` ADD COLUMN `devices_sent` INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `devices_targeted`");
                }
            }

            // 10. Ensure group_calls tables exist
            if (!$this->db->table_exists('group_calls')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `group_calls` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `group_id` INT(11) NOT NULL,
                    `initiator_id` INT(11) NOT NULL,
                    `call_type` ENUM('audio', 'video') NOT NULL DEFAULT 'video',
                    `status` ENUM('active', 'ended') NOT NULL DEFAULT 'active',
                    `created_at` DATETIME NOT NULL,
                    `ended_at` DATETIME NULL DEFAULT NULL,
                    INDEX `idx_gc_group_status` (`group_id`, `status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }
            if (!$this->db->table_exists('group_call_participants')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `group_call_participants` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `group_call_id` INT(11) NOT NULL,
                    `user_id` INT(11) NOT NULL,
                    `status` ENUM('ringing', 'joined', 'left', 'declined') NOT NULL DEFAULT 'ringing',
                    `joined_at` DATETIME NULL DEFAULT NULL,
                    `left_at` DATETIME NULL DEFAULT NULL,
                    `updated_at` DATETIME NOT NULL,
                    UNIQUE KEY `uniq_gc_user` (`group_call_id`, `user_id`),
                    INDEX `idx_gcp_user_status` (`user_id`, `status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }
            if (!$this->db->table_exists('group_call_signals')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `group_call_signals` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `group_call_id` INT(11) NOT NULL,
                    `sender_id` INT(11) NOT NULL,
                    `target_user_id` INT(11) NOT NULL,
                    `type` ENUM('offer', 'answer', 'ice_candidate', 'leave') NOT NULL,
                    `payload` LONGTEXT NOT NULL,
                    `created_at` DATETIME NOT NULL,
                    INDEX `idx_gcs_target` (`group_call_id`, `target_user_id`, `id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }

            // 11. Ensure archived_chats table exists (per-user WhatsApp-style archive)
            if (!$this->db->table_exists('archived_chats')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `archived_chats` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT(10) UNSIGNED NOT NULL,
                    `chat_type` ENUM('direct', 'group') NOT NULL DEFAULT 'direct',
                    `target_id` INT(10) UNSIGNED NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uniq_user_archive` (`user_id`, `chat_type`, `target_id`),
                    INDEX `idx_archive_user` (`user_id`, `chat_type`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }

            // 12. Ensure reply_to_message_id on messages (isolated try so prior blocks cannot block it)
            } catch (\Throwable $e) { log_message('error', 'Schema pre-12 exception: ' . $e->getMessage()); }
            try {
                if ($this->db->table_exists('messages')) {
                    $msg_fields = $this->db->list_fields('messages');
                    if (!in_array('reply_to_message_id', $msg_fields)) {
                        $this->db->query("ALTER TABLE `messages` ADD COLUMN `reply_to_message_id` INT(10) UNSIGNED NULL DEFAULT NULL AFTER `media_size`, ADD INDEX `idx_msg_reply` (`reply_to_message_id`)");
                    }
                }
            } catch (\Throwable $e) { log_message('error', 'Schema reply_to exception: ' . $e->getMessage()); }
            try {

            // 13. Ensure blocked_users table exists
            if (!$this->db->table_exists('blocked_users')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `blocked_users` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `blocker_id` INT(10) UNSIGNED NOT NULL,
                    `blocked_id` INT(10) UNSIGNED NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uniq_block_pair` (`blocker_id`, `blocked_id`),
                    INDEX `idx_blocked_user` (`blocked_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }

            // 14. Ensure chat_mutes table exists
            if (!$this->db->table_exists('chat_mutes')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `chat_mutes` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT(10) UNSIGNED NOT NULL,
                    `chat_type` ENUM('direct', 'group') NOT NULL DEFAULT 'direct',
                    `target_id` INT(10) UNSIGNED NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uniq_user_mute` (`user_id`, `chat_type`, `target_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }

            // 15. Ensure cleared_chats table exists
            if (!$this->db->table_exists('cleared_chats')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `cleared_chats` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT(10) UNSIGNED NOT NULL,
                    `chat_type` ENUM('direct', 'group') NOT NULL DEFAULT 'direct',
                    `target_id` INT(10) UNSIGNED NOT NULL,
                    `cleared_before_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `uniq_user_clear` (`user_id`, `chat_type`, `target_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }

            // 16. Ensure typing_status table exists
            if (!$this->db->table_exists('typing_status')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `typing_status` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT(10) UNSIGNED NOT NULL,
                    `chat_type` ENUM('direct', 'group') NOT NULL DEFAULT 'direct',
                    `target_id` INT(10) UNSIGNED NOT NULL,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uniq_typing_state` (`user_id`, `chat_type`, `target_id`),
                    INDEX `idx_typing_lookup` (`chat_type`, `target_id`, `updated_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }

            // 17. Ensure deleted_group_messages table exists (delete for me in groups)
            if (!$this->db->table_exists('deleted_group_messages')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS `deleted_group_messages` (
                    `id` INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT(10) UNSIGNED NOT NULL,
                    `message_id` INT(10) UNSIGNED NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uniq_del_grp_msg` (`user_id`, `message_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
            }
        } catch (\Throwable $e) {
            log_message('error', 'Schema check exception: ' . $e->getMessage());
        }
    }

    /**
     * Resolves the FCM service account JSON file path dynamically.
     * Works seamlessly across both local development (e.g. XAMPP) and live production servers (Linux/Unix/Windows),
     * preventing breaks caused by hardcoded absolute paths.
     */
    private function get_fcm_service_account_path()
    {
        // 1. Check environment variable (recommended for cloud/containerized live servers)
        $env_path = getenv('FCM_SERVICE_ACCOUNT_PATH');
        if (!empty($env_path) && file_exists($env_path)) {
            return $env_path;
        }

        // 2. Check application/config directory (recommended secure location on live servers)
        $config_path = APPPATH . 'config' . DIRECTORY_SEPARATOR . 'firebase-service-account.json';
        if (file_exists($config_path)) {
            return $config_path;
        }

        // 3. Check project root directory using FCPATH (works universally in local XAMPP and live server)
        $root_path = FCPATH . 'firebase-service-account.json';
        if (file_exists($root_path)) {
            return $root_path;
        }

        // 4. Check defined constant path directly (if specified as absolute or relative)
        if (defined('self::FCM_SERVICE_ACCOUNT_PATH') && !empty(self::FCM_SERVICE_ACCOUNT_PATH)) {
            if (file_exists(self::FCM_SERVICE_ACCOUNT_PATH)) {
                return self::FCM_SERVICE_ACCOUNT_PATH;
            }
            if (file_exists(FCPATH . self::FCM_SERVICE_ACCOUNT_PATH)) {
                return FCPATH . self::FCM_SERVICE_ACCOUNT_PATH;
            }

            // Fallback: If constant still contains a legacy hardcoded path from local (e.g. C:/xampp/...),
            // extract the filename and search for it dynamically in current live root / config
            $filename = basename(self::FCM_SERVICE_ACCOUNT_PATH);
            if (file_exists(FCPATH . $filename)) {
                return FCPATH . $filename;
            }
            if (file_exists(APPPATH . 'config' . DIRECTORY_SEPARATOR . $filename)) {
                return APPPATH . 'config' . DIRECTORY_SEPARATOR . $filename;
            }
        }

        // Default to project root path if file has not been uploaded yet
        return $root_path;
    }

    /**
     * Reads Google service account, signs RS256 JWT using Firebase JWT, and retrieves OAuth access token.
     * Works seamlessly in local XAMPP and live production servers.
     */
    private function get_fcm_access_token()
    {
        $cache_file = APPPATH . 'cache/fcm_oauth_token.json';
        if (file_exists($cache_file)) {
            $cached = json_decode(@file_get_contents($cache_file), true);
            if (isset($cached['access_token']) && isset($cached['expires_at']) && $cached['expires_at'] > time()) {
                return $cached['access_token'];
            }
        }

        $sa_path = $this->get_fcm_service_account_path();
        if (!$sa_path || !file_exists($sa_path)) {
            log_message('error', 'FCM service account file not found. Expected at: ' . $sa_path);
            return null;
        }

        $sa_content = @file_get_contents($sa_path);
        $sa = json_decode($sa_content, true);
        if (!is_array($sa) || !isset($sa['client_email']) || !isset($sa['private_key'])) {
            log_message('error', 'Invalid FCM service account JSON structure in: ' . $sa_path);
            return null;
        }

        $now = time();
        $claims = [
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600
        ];

        try {
            $assertion = JWT::encode($claims, $sa['private_key'], 'RS256');
        } catch (\Throwable $e) {
            log_message('error', 'Failed to sign OAuth assertion for FCM using JWT: ' . $e->getMessage());
            return null;
        }

        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $assertion
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response  = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err  = curl_error($ch);
        curl_close($ch);

        if ($curl_err || $http_code !== 200) {
            log_message('error', 'FCM OAuth token exchange failed (HTTP ' . $http_code . '): ' . ($curl_err ?: $response));
            return null;
        }

        $token_data = json_decode($response, true);
        if (!isset($token_data['access_token'])) {
            log_message('error', 'Missing access_token in FCM OAuth response: ' . $response);
            return null;
        }

        $access_token = $token_data['access_token'];
        $expires_in   = isset($token_data['expires_in']) ? (int)$token_data['expires_in'] : 3600;

        @file_put_contents($cache_file, json_encode([
            'access_token' => $access_token,
            'expires_at'   => $now + $expires_in - 60
        ]));

        return $access_token;
    }

    /**
     * Sends FCM HTTP v1 push notification to all device tokens of a user.
     */
    private function send_fcm_notification($receiver_id, $title, $body, array $data = [])
    {
        if (!self::NOTIFICATIONS_ENABLED) {
            return;
        }
        try {
            $access_token = $this->get_fcm_access_token();
            if (!$access_token) {
                $sa_path = $this->get_fcm_service_account_path();
                $this->db->insert('notification_logs', [
                    'user_id'      => (int)$receiver_id,
                    'title'        => (string)$title,
                    'body'         => (string)$body,
                    'fcm_response' => 'NOTIFICATION PENDING: Firebase service account key not yet placed. Upload key to: ' . $sa_path,
                    'created_at'   => date('Y-m-d H:i:s')
                ]);
                return;
            }

            $tokens = $this->db->select('id, fcm_token')
                ->where('user_id', (int)$receiver_id)
                ->get('device_tokens')
                ->result_array();

            if (empty($tokens)) {
                return;
            }

            $string_data = [];
            foreach ($data as $k => $v) {
                $string_data[(string)$k] = (string)$v;
            }

            $url = 'https://fcm.googleapis.com/v1/projects/' . self::FCM_PROJECT_ID . '/messages:send';

            $call_signal_types = ['incoming_call', 'incoming_group_call', 'call_accepted', 'call_rejected', 'call_ended', 'group_call_ended'];
            $is_call_signal = isset($string_data['type']) && in_array($string_data['type'], $call_signal_types, true);

            foreach ($tokens as $t) {
                $fcm_token = $t['fcm_token'];
                if ($is_call_signal) {
                    // Send HIGH-priority data-only payload for calls so native CallPushReceiver
                    // handles CallStyle Pickup/Decline/Missed notifications cleanly on Android
                    $payload = [
                        'message' => [
                            'token'   => $fcm_token,
                            'data'    => $string_data,
                            'android' => [
                                'priority' => 'HIGH',
                                'ttl'      => '45s'
                            ]
                        ]
                    ];
                } else {
                    $payload = [
                        'message' => [
                            'token'        => $fcm_token,
                            'notification' => [
                                'title' => (string)$title,
                                'body'  => (string)$body
                            ],
                            'data'         => $string_data,
                            'android'      => [
                                'priority'     => 'HIGH',
                                'notification' => [
                                    'channel_id'              => 'chat_messages',
                                    'sound'                   => 'default',
                                    'default_sound'           => true,
                                    'default_vibrate_timings' => true,
                                    'notification_priority'   => 'PRIORITY_MAX',
                                    'visibility'              => 'PUBLIC'
                                ]
                            ]
                        ]
                    ];
                }

                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Authorization: Bearer ' . $access_token,
                    'Content-Type: application/json; UTF-8'
                ]);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 6);

                $response  = curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curl_err  = curl_error($ch);
                curl_close($ch);

                $resp_str = $curl_err ? 'CURL Error: ' . $curl_err : $response;

                // Log response
                $this->db->insert('notification_logs', [
                    'user_id'      => (int)$receiver_id,
                    'title'        => (string)$title,
                    'body'         => (string)$body,
                    'fcm_response' => substr($resp_str, 0, 4000),
                    'created_at'   => date('Y-m-d H:i:s')
                ]);

                // Clean up dead tokens that Google explicitly confirmed are UNREGISTERED (app uninstalled / replaced)
                if ($http_code === 404 || strpos($resp_str, 'UNREGISTERED') !== false) {
                    $this->db->where('id', $t['id'])->delete('device_tokens');
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'FCM Notification Exception: ' . $e->getMessage());
        }
    }

    /**
     * Broadcasts an FCM push notification to all users except the excluded user ID.
     */
    private function broadcast_fcm_notification($exclude_user_id, $title, $body, array $data = [])
    {
        if (!self::NOTIFICATIONS_ENABLED) {
            return;
        }
        try {
            $access_token = $this->get_fcm_access_token();
            if (!$access_token) {
                $sa_path = $this->get_fcm_service_account_path();
                $this->db->insert('notification_logs', [
                    'user_id'      => (int)$exclude_user_id,
                    'title'        => (string)$title,
                    'body'         => (string)$body,
                    'fcm_response' => 'NOTIFICATION PENDING: Firebase service account key not yet placed. Upload key to: ' . $sa_path,
                    'created_at'   => date('Y-m-d H:i:s')
                ]);
                return;
            }

            $tokens = $this->db->select('id, user_id, fcm_token')
                ->where('user_id !=', (int)$exclude_user_id)
                ->get('device_tokens')
                ->result_array();

            if (empty($tokens)) {
                return;
            }

            $string_data = [];
            foreach ($data as $k => $v) {
                $string_data[(string)$k] = (string)$v;
            }

            $url = 'https://fcm.googleapis.com/v1/projects/' . self::FCM_PROJECT_ID . '/messages:send';

            $call_signal_types = ['incoming_call', 'incoming_group_call', 'call_accepted', 'call_rejected', 'call_ended', 'group_call_ended'];
            $is_call_signal = isset($string_data['type']) && in_array($string_data['type'], $call_signal_types, true);

            foreach ($tokens as $t) {
                $fcm_token = $t['fcm_token'];
                if ($is_call_signal) {
                    // Send HIGH-priority data-only payload for calls so native CallPushReceiver
                    // handles CallStyle Pickup/Decline/Missed notifications cleanly on Android
                    $payload = [
                        'message' => [
                            'token'   => $fcm_token,
                            'data'    => $string_data,
                            'android' => [
                                'priority' => 'HIGH',
                                'ttl'      => '45s'
                            ]
                        ]
                    ];
                } else {
                    $payload = [
                        'message' => [
                            'token'        => $fcm_token,
                            'notification' => [
                                'title' => (string)$title,
                                'body'  => (string)$body
                            ],
                            'data'         => $string_data,
                            'android'      => [
                                'priority'     => 'HIGH',
                                'notification' => [
                                    'channel_id'              => 'chat_messages',
                                    'sound'                   => 'default',
                                    'default_sound'           => true,
                                    'default_vibrate_timings' => true,
                                    'notification_priority'   => 'PRIORITY_MAX',
                                    'visibility'              => 'PUBLIC'
                                ]
                            ]
                        ]
                    ];
                }

                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Authorization: Bearer ' . $access_token,
                    'Content-Type: application/json; UTF-8'
                ]);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);

                $response  = curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curl_err  = curl_error($ch);
                curl_close($ch);

                $resp_str = $curl_err ? 'CURL Error: ' . $curl_err : $response;

                $this->db->insert('notification_logs', [
                    'user_id'      => (int)$t['user_id'],
                    'title'        => (string)$title,
                    'body'         => (string)$body,
                    'fcm_response' => substr($resp_str, 0, 4000),
                    'created_at'   => date('Y-m-d H:i:s')
                ]);

                // Clean up dead tokens that Google explicitly confirmed are UNREGISTERED (app uninstalled / replaced)
                if ($http_code === 404 || strpos($resp_str, 'UNREGISTERED') !== false) {
                    $this->db->where('id', $t['id'])->delete('device_tokens');
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'FCM Broadcast Exception: ' . $e->getMessage());
        }
    }

    /**
     * POST api/report
     * Allows a mobile app user to report another user or a single message.
     * Stores only a snapshot of the reported message so private chats stay confidential.
     */
    public function report()
    {
        $user = $this->authenticate();
        $reporter_id = (int)$user['id'];

        $report_type      = strtolower(trim((string)$this->get_input('report_type', 'user')));
        $reported_user_id = (int)$this->get_input('reported_user_id', 0);
        $message_id       = (int)$this->get_input('message_id', 0);
        $reason           = trim((string)$this->get_input('reason', ''));
        $details          = trim((string)$this->get_input('details', ''));

        if (!in_array($report_type, ['user', 'message'], true)) {
            $report_type = 'user';
        }

        if ($reason === '') {
            $this->response(false, 'Please select a reason for this report.', null, 422);
        }

        $message_snapshot   = null;
        $media_url_snapshot = null;
        $reported_msg_val   = null;

        if ($report_type === 'message') {
            if ($message_id <= 0) {
                $this->response(false, 'Message ID is required to report a message.', null, 422);
            }

            $msg = $this->db->where('id', $message_id)->get('messages')->row_array();
            if (!$msg || (int)($msg['is_deleted'] ?? 0) === 1) {
                $this->response(false, 'Message not found or already deleted.', null, 404);
            }

            // Confirm reporter participates in this 1-to-1 chat or group
            $has_access = false;
            if (!empty($msg['group_id'])) {
                $gm = $this->db->where('group_id', (int)$msg['group_id'])
                    ->where('user_id', $reporter_id)
                    ->where('status', 'active')
                    ->get('group_members')
                    ->row_array();
                $has_access = !empty($gm);
            } else {
                $has_access = ((int)$msg['sender_id'] === $reporter_id || (int)$msg['receiver_id'] === $reporter_id);
            }

            if (!$has_access) {
                $this->response(false, 'You do not have permission to report this message.', null, 403);
            }

            $reported_user_id = (int)$msg['sender_id'];
            $reported_msg_val = $message_id;

            $mType = $msg['message_type'] ?? 'text';
            $mText = trim((string)($msg['message_text'] ?? ''));
            if ($mType === 'image') {
                $message_snapshot = $mText !== '' ? '[Image] ' . $mText : '[Image message]';
            } elseif ($mType === 'video') {
                $message_snapshot = $mText !== '' ? '[Video] ' . $mText : '[Video message]';
            } else {
                $message_snapshot = $mText !== '' ? $mText : '[Message]';
            }
            $message_snapshot = substr($message_snapshot, 0, 1500);

            if (!empty($msg['media_url'])) {
                $media_url_snapshot = preg_match('/^https?:\/\//i', $msg['media_url'])
                    ? $msg['media_url']
                    : base_url($msg['media_url']);
            }
        }

        if ($reported_user_id <= 0) {
            $this->response(false, 'Reported user ID is required.', null, 422);
        }

        if ($reported_user_id === $reporter_id) {
            $this->response(false, 'You cannot report yourself.', null, 422);
        }

        $target = $this->db->where('id', $reported_user_id)
            ->where('role', 0)
            ->get('users')
            ->row_array();
        if (!$target) {
            $this->response(false, 'Reported user not found.', null, 404);
        }

        $this->db->insert('reports', [
            'reporter_id'         => $reporter_id,
            'reported_user_id'    => $reported_user_id,
            'reported_message_id' => $reported_msg_val,
            'report_type'         => $report_type,
            'message_snapshot'    => $message_snapshot,
            'media_url_snapshot'  => $media_url_snapshot,
            'reason'              => substr($reason, 0, 120),
            'details'             => $details !== '' ? substr($details, 0, 500) : null,
            'status'              => 'pending',
            'created_at'          => date('Y-m-d H:i:s'),
        ]);

        $report_id = (int)$this->db->insert_id();

        $this->response(true, 'Report submitted successfully. Our moderators will review it.', [
            'report_id' => $report_id,
        ], 201);
    }

    /**
     * POST api/archive_chat
     * Archives or unarchives a 1-to-1 conversation or group chat for the authenticated user.
     */
    public function archive_chat()
    {
        if (strtoupper($this->input->method()) !== 'POST') {
            $this->response(false, 'Method not allowed', null, 405);
        }

        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];

        $chat_type = trim((string)$this->get_input('chat_type'));
        if (!in_array($chat_type, ['direct', 'group'], true)) {
            $chat_type = 'direct';
        }

        $target_id = (int)$this->get_input('target_id');
        if ($target_id <= 0 && $chat_type === 'direct') {
            $target_id = (int)$this->get_input('conversation_id');
        }
        if ($target_id <= 0 && $chat_type === 'group') {
            $target_id = (int)$this->get_input('group_id');
        }

        // Allow passing other_user_id as fallback for direct chats
        if ($target_id <= 0 && $chat_type === 'direct') {
            $other_id = (int)$this->get_input('other_user_id');
            if ($other_id > 0) {
                $u1 = min($my_id, $other_id);
                $u2 = max($my_id, $other_id);
                $conv = $this->db->where('user1_id', $u1)->where('user2_id', $u2)->get('conversations')->row_array();
                if ($conv) {
                    $target_id = (int)$conv['id'];
                }
            }
        }

        if ($target_id <= 0) {
            $this->response(false, 'Valid target_id is required.', null, 422);
        }

        $rawArchived = $this->get_input('archived');
        $shouldArchive = ($rawArchived === null)
            ? true
            : filter_var($rawArchived, FILTER_VALIDATE_BOOLEAN);

        if ($shouldArchive) {
            $existing = $this->db->where('user_id', $my_id)
                ->where('chat_type', $chat_type)
                ->where('target_id', $target_id)
                ->get('archived_chats')
                ->row_array();
            if (!$existing) {
                $this->db->insert('archived_chats', [
                    'user_id'    => $my_id,
                    'chat_type'  => $chat_type,
                    'target_id'  => $target_id,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        } else {
            $this->db->where('user_id', $my_id)
                ->where('chat_type', $chat_type)
                ->where('target_id', $target_id)
                ->delete('archived_chats');
        }

        $this->response(true, $shouldArchive ? 'Chat archived.' : 'Chat unarchived.', [
            'chat_type'   => $chat_type,
            'target_id'   => $target_id,
            'is_archived' => $shouldArchive,
        ], 200);
    }

    /**
     * Checks bidirectional user block status.
     */
    private function get_block_status($user_a, $user_b)
    {
        if (!$this->db->table_exists('blocked_users')) {
            return ['blocked_by_me' => false, 'has_blocked_me' => false, 'either_blocked' => false];
        }
        $rows = $this->db->group_start()
            ->group_start()->where('blocker_id', (int)$user_a)->where('blocked_id', (int)$user_b)->group_end()
            ->or_group_start()->where('blocker_id', (int)$user_b)->where('blocked_id', (int)$user_a)->group_end()
            ->group_end()
            ->get('blocked_users')
            ->result_array();

        $blocked_by_me  = false;
        $has_blocked_me = false;
        foreach ($rows as $row) {
            if ((int)$row['blocker_id'] === (int)$user_a) {
                $blocked_by_me = true;
            }
            if ((int)$row['blocker_id'] === (int)$user_b) {
                $has_blocked_me = true;
            }
        }
        return [
            'blocked_by_me'  => $blocked_by_me,
            'has_blocked_me' => $has_blocked_me,
            'either_blocked' => ($blocked_by_me || $has_blocked_me),
        ];
    }

    /**
     * Checks if a user muted message push notifications for a direct or group chat.
     */
    private function is_chat_muted($user_id, $chat_type, $target_id)
    {
        if (!$this->db->table_exists('chat_mutes') || (int)$target_id <= 0) {
            return false;
        }
        $row = $this->db->where('user_id', (int)$user_id)
            ->where('chat_type', $chat_type)
            ->where('target_id', (int)$target_id)
            ->get('chat_mutes')
            ->row_array();
        return !empty($row);
    }

    /**
     * Resolves a map of quoted reply message snapshots keyed by message id.
     */
    private function format_reply_map(array $reply_ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $reply_ids))));
        if (empty($ids)) {
            return [];
        }
        $rows = $this->db->select('m.id, m.sender_id, m.message_type, m.message_text, m.is_deleted, u.name AS sender_name')
            ->from('messages m')
            ->join('users u', 'u.id = m.sender_id', 'left')
            ->where_in('m.id', $ids)
            ->get()
            ->result_array();

        $map = [];
        foreach ($rows as $r) {
            $is_del = !empty($r['is_deleted']);
            $map[(int)$r['id']] = [
                'id'           => (int)$r['id'],
                'sender_id'    => (int)$r['sender_id'],
                'sender_name'  => $r['sender_name'] ?: 'User',
                'message_type' => $r['message_type'],
                'message_text' => $is_del ? 'This message was deleted' : ($r['message_text'] ?? ''),
                'is_deleted'   => (bool)$is_del,
            ];
        }
        return $map;
    }

    /**
     * POST api/block_user
     * Blocks or unblocks another user.
     */
    public function block_user()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $target_id    = (int)$this->get_input('target_user_id');
        if ($target_id <= 0) {
            $target_id = (int)$this->get_input('user_id');
        }
        $action = strtolower(trim((string)$this->get_input('action', 'block')));

        if ($target_id <= 0 || $target_id === $my_id) {
            $this->response(false, 'Valid target user is required.', null, 422);
        }

        if ($action === 'unblock') {
            $this->db->where('blocker_id', $my_id)->where('blocked_id', $target_id)->delete('blocked_users');
            $this->response(true, 'User unblocked.', [
                'target_user_id'   => $target_id,
                'is_blocked_by_me' => false,
            ], 200);
        } else {
            $exists = $this->db->where('blocker_id', $my_id)->where('blocked_id', $target_id)->get('blocked_users')->row_array();
            if (!$exists) {
                $this->db->insert('blocked_users', [
                    'blocker_id' => $my_id,
                    'blocked_id' => $target_id,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $this->response(true, 'User blocked.', [
                'target_user_id'   => $target_id,
                'is_blocked_by_me' => true,
            ], 200);
        }
    }

    /**
     * POST api/unfriend
     * Removes an accepted connection (or pending request) between two users.
     */
    public function unfriend()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $target_id    = (int)$this->get_input('target_user_id');
        if ($target_id <= 0) {
            $target_id = (int)$this->get_input('user_id');
        }

        if ($target_id <= 0 || $target_id === $my_id) {
            $this->response(false, 'Valid target user is required.', null, 422);
        }

        $this->db->group_start()
            ->group_start()->where('sender_id', $my_id)->where('receiver_id', $target_id)->group_end()
            ->or_group_start()->where('sender_id', $target_id)->where('receiver_id', $my_id)->group_end()
            ->group_end()
            ->delete('friend_requests');

        $this->response(true, 'Connection removed successfully.', [
            'target_user_id'    => $target_id,
            'connection_status' => 'none',
        ], 200);
    }

    /**
     * POST api/mute_chat
     * Mutes or unmutes push notifications for a 1-to-1 or group chat.
     */
    public function mute_chat()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];

        $chat_type = trim((string)$this->get_input('chat_type', 'direct'));
        if (!in_array($chat_type, ['direct', 'group'], true)) {
            $chat_type = 'direct';
        }

        $target_id = (int)$this->get_input('target_id');
        if ($target_id <= 0 && $chat_type === 'direct') {
            $target_id = (int)$this->get_input('conversation_id');
        }
        if ($target_id <= 0 && $chat_type === 'group') {
            $target_id = (int)$this->get_input('group_id');
        }
        if ($target_id <= 0 && $chat_type === 'direct') {
            $other_id = (int)$this->get_input('other_user_id');
            if ($other_id > 0) {
                $target_id = $this->get_or_create_conversation($my_id, $other_id);
            }
        }

        if ($target_id <= 0) {
            $this->response(false, 'Valid target_id is required.', null, 422);
        }

        $rawMuted = $this->get_input('muted');
        $shouldMute = ($rawMuted === null) ? true : filter_var($rawMuted, FILTER_VALIDATE_BOOLEAN);

        if ($shouldMute) {
            $exists = $this->db->where('user_id', $my_id)->where('chat_type', $chat_type)->where('target_id', $target_id)->get('chat_mutes')->row_array();
            if (!$exists) {
                $this->db->insert('chat_mutes', [
                    'user_id'    => $my_id,
                    'chat_type'  => $chat_type,
                    'target_id'  => $target_id,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        } else {
            $this->db->where('user_id', $my_id)->where('chat_type', $chat_type)->where('target_id', $target_id)->delete('chat_mutes');
        }

        $this->response(true, $shouldMute ? 'Notifications muted.' : 'Notifications unmuted.', [
            'chat_type' => $chat_type,
            'target_id' => $target_id,
            'is_muted'  => $shouldMute,
        ], 200);
    }

    /**
     * POST api/clear_chat
     * Clears chat history locally for the authenticated user without affecting the other party.
     */
    public function clear_chat()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];

        $chat_type = trim((string)$this->get_input('chat_type', 'direct'));
        if (!in_array($chat_type, ['direct', 'group'], true)) {
            $chat_type = 'direct';
        }

        $target_id = (int)$this->get_input('target_id');
        if ($target_id <= 0 && $chat_type === 'direct') {
            $target_id = (int)$this->get_input('conversation_id');
        }
        if ($target_id <= 0 && $chat_type === 'group') {
            $target_id = (int)$this->get_input('group_id');
        }
        if ($target_id <= 0 && $chat_type === 'direct') {
            $other_id = (int)$this->get_input('other_user_id');
            if ($other_id > 0) {
                $u1 = min($my_id, $other_id);
                $u2 = max($my_id, $other_id);
                $conv = $this->db->where('user1_id', $u1)->where('user2_id', $u2)->get('conversations')->row_array();
                if ($conv) {
                    $target_id = (int)$conv['id'];
                }
            }
        }

        if ($target_id <= 0) {
            $this->response(true, 'Chat is already empty.', ['cleared_before_id' => 0], 200);
        }

        if ($chat_type === 'direct') {
            $max_row = $this->db->select_max('id')->where('conversation_id', $target_id)->get('messages')->row_array();
        } else {
            $max_row = $this->db->select_max('id')->where('group_id', $target_id)->get('messages')->row_array();
        }
        $max_id = (int)($max_row['id'] ?? 0);

        $existing = $this->db->where('user_id', $my_id)->where('chat_type', $chat_type)->where('target_id', $target_id)->get('cleared_chats')->row_array();
        if ($existing) {
            $this->db->where('id', (int)$existing['id'])->update('cleared_chats', [
                'cleared_before_id' => max($max_id, (int)$existing['cleared_before_id']),
                'updated_at'        => date('Y-m-d H:i:s'),
            ]);
        } else {
            $this->db->insert('cleared_chats', [
                'user_id'           => $my_id,
                'chat_type'         => $chat_type,
                'target_id'         => $target_id,
                'cleared_before_id' => $max_id,
                'updated_at'        => date('Y-m-d H:i:s'),
            ]);
        }

        $this->response(true, 'Chat cleared.', [
            'chat_type'         => $chat_type,
            'target_id'         => $target_id,
            'cleared_before_id' => $max_id,
        ], 200);
    }

    /**
     * POST api/typing
     * Updates ephemeral typing status for a 1-to-1 partner or group.
     */
    public function typing()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];

        $chat_type = trim((string)$this->get_input('chat_type', 'direct'));
        if (!in_array($chat_type, ['direct', 'group'], true)) {
            $chat_type = 'direct';
        }
        $target_id = (int)$this->get_input('target_id');
        if ($target_id <= 0) {
            $target_id = ($chat_type === 'group')
                ? (int)$this->get_input('group_id')
                : (int)$this->get_input('other_user_id');
        }
        $is_typing = filter_var($this->get_input('is_typing', true), FILTER_VALIDATE_BOOLEAN);

        if ($target_id <= 0) {
            $this->response(false, 'target_id is required.', null, 422);
        }

        if (!$is_typing) {
            $this->db->where('user_id', $my_id)->where('chat_type', $chat_type)->where('target_id', $target_id)->delete('typing_status');
        } else {
            $now = date('Y-m-d H:i:s');
            $existing = $this->db->where('user_id', $my_id)->where('chat_type', $chat_type)->where('target_id', $target_id)->get('typing_status')->row_array();
            if ($existing) {
                $this->db->where('id', (int)$existing['id'])->update('typing_status', ['updated_at' => $now]);
            } else {
                $this->db->insert('typing_status', [
                    'user_id'    => $my_id,
                    'chat_type'  => $chat_type,
                    'target_id'  => $target_id,
                    'updated_at' => $now,
                ]);
            }
        }

        $this->response(true, 'Typing status updated', ['is_typing' => $is_typing], 200);
    }

    /**
     * POST api/delete_group
     * Permanently deletes a group (creator or active group admin only).
     */
    public function delete_group()
    {
        $this->ensure_schema();
        $current_user = $this->authenticate();
        $my_id        = (int)$current_user['id'];
        $group_id     = (int)$this->get_input('group_id');

        if ($group_id <= 0) {
            $this->response(false, 'group_id is required.', null, 422);
        }

        $group = $this->db->where('id', $group_id)->get('groups')->row_array();
        if (!$group) {
            $this->response(false, 'Group not found.', null, 404);
        }

        $membership = $this->db->where('group_id', $group_id)
            ->where('user_id', $my_id)
            ->where('status', 'active')
            ->get('group_members')
            ->row_array();

        $is_creator = ((int)$group['created_by'] === $my_id);
        $is_admin   = ($membership && $membership['role'] === 'admin');
        if (!$is_creator && !$is_admin) {
            $this->response(false, 'Only a group admin or creator can delete this group.', null, 403);
        }

        $this->db->trans_start();
        if ($this->db->table_exists('group_calls')) {
            $this->db->where('group_id', $group_id)->where('status', 'active')->update('group_calls', [
                'status'   => 'ended',
                'ended_at' => date('Y-m-d H:i:s'),
            ]);
        }
        $this->db->where('group_id', $group_id)->delete('messages');
        $this->db->where('group_id', $group_id)->delete('group_members');
        foreach (['archived_chats', 'chat_mutes', 'cleared_chats', 'typing_status'] as $tbl) {
            if ($this->db->table_exists($tbl)) {
                $this->db->where('chat_type', 'group')->where('target_id', $group_id)->delete($tbl);
            }
        }
        $this->db->where('id', $group_id)->delete('groups');
        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            $this->response(false, 'Failed to delete group.', null, 500);
        }

        $this->response(true, 'Group deleted permanently.', ['group_id' => $group_id], 200);
    }
}
