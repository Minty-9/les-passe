<?php
class AdminController {
    public function index() {
        require_once __DIR__ . '/../../views/admin/dashboard.php';
    }
    public function residents() {
        require_once __DIR__ . '/../../views/admin/residents.php';
    }
    public function logs() {
        require_once __DIR__ . '/../../views/admin/logs.php';
    }
    public function suspend() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/admin/residents');
        }
        $userId    = (int) ($_POST['user_id'] ?? 0);
        $newStatus = $_POST['new_status'] ?? 'active';
        $newStatus = in_array($newStatus, ['active', 'suspended'], true) ? $newStatus : 'active';

        $userModel = new User();

        // Reactivating a resident must respect the plan's resident cap
        if ($newStatus === 'active') {
            $target = $userModel->findById($userId);
            if ($target
                && (int) $target['estate_id'] === current_estate_id()
                && $target['role'] === 'resident'
                && $target['status'] !== 'active') {
                $usage = (new Estate())->residentUsage(current_estate_id());
                if ($usage['used'] >= $usage['cap']) {
                    set_flash('error', 'Resident limit reached (' . $usage['cap'] . '). Email hello@lespasse.ng to upgrade your plan.');
                    redirect(APP_URL . '/admin/residents');
                }
            }
        }

        // Scoped to this admin's own estate
        $updated = $userModel->updateStatus($userId, $newStatus, current_estate_id());

        if ($updated) {
            set_flash('success', $newStatus === 'active' ? 'Account reactivated.' : 'Account suspended.');
        } else {
            set_flash('error', 'Could not update that account.');
        }
        redirect(APP_URL . '/admin/residents');
    }
    public function resetPassword() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/admin/residents');
        }
        $userId    = (int) ($_POST['user_id'] ?? 0);
        $userModel = new User();
        $target    = $userModel->findById($userId);

        // Only residents and guards of this admin's own estate
        if (!$target
            || (int) $target['estate_id'] !== current_estate_id()
            || !in_array($target['role'], ['resident', 'guard'], true)) {
            set_flash('error', 'Could not reset that account.');
            redirect(APP_URL . '/admin/residents');
        }

        $temp = User::tempPassword();
        $userModel->setPassword($userId, password_hash($temp, PASSWORD_DEFAULT));
        set_flash('success', "Password reset for {$target['name']}. Temporary password: {$temp} (share it securely and ask them to change it after signing in).");
        redirect(APP_URL . '/admin/residents');
    }
    public function addResident() {
        redirect(APP_URL . '/admin/residents');
    }
}
