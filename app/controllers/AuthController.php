<?php
class AuthController {
    public function login() {
        require_once __DIR__ . '/../../views/auth/login.php';
    }
    public function register() {
        require_once __DIR__ . '/../../views/auth/register.php';
    }
    public function logout() {
        logout_user();
        redirect(APP_URL . '/auth/login');
    }
    public function password() {
        if (!is_logged_in()) {
            redirect(APP_URL . '/auth/login');
        }
        refresh_session_user();
        require_once __DIR__ . '/../../views/auth/password.php';
    }
}
