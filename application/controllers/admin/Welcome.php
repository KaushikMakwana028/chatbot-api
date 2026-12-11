<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/_Admin_base.php';

/**
 * Default /admin Entry Controller
 * Automatically opens /admin/home if admin session or permanent cookie is stored,
 * otherwise redirects cleanly to /admin/login.
 */
class Welcome extends Admin_base_controller
{
    public function index()
    {
        if ($this->resolve_authenticated_admin() !== null) {
            redirect($this->admin_url('home'));
            return;
        }
        redirect($this->admin_url('login'));
    }
}
