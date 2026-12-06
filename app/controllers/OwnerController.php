<?php
class OwnerController {
    public function index() {
        $estates = (new Estate())->all();
        require_once __DIR__ . '/../../views/owner/estates.php';
    }

        // Owner resets an estate admin's password (issues a fresh temporary one)
    public function resetAdmin() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/owner');
        }

        $id    = (int) ($_POST['estate_id'] ?? 0);
        $admin = ($id > 0 && $id !== current_estate_id()) ? (new Estate())->firstAdmin($id) : null;
        if (!$admin) {
            set_flash('error', 'No admin found for that estate.');
            redirect(APP_URL . '/owner');
        }

        $temp = User::tempPassword();
        (new User())->setPassword((int) $admin['id'], password_hash($temp, PASSWORD_DEFAULT));
        set_flash('success', "Admin password reset for {$admin['email']}. Temporary password: $temp (shown once).");
        redirect(APP_URL . '/owner');
    }

    public function create() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/owner');
        }

        $name       = trim($_POST['estate_name'] ?? '');
        $address    = trim($_POST['address'] ?? '');
        $city       = trim($_POST['city'] ?? '') ?: 'Lagos';
        $plan       = $_POST['plan'] ?? 'starter';
        $cap        = (int) ($_POST['resident_cap'] ?? 0);
        $retention  = (int) ($_POST['log_retention_days'] ?? 0);
        $trial      = trim($_POST['trial_ends_at'] ?? '');
        $adminName  = trim($_POST['admin_name'] ?? '');
        $adminEmail = strtolower(trim($_POST['admin_email'] ?? ''));
        $adminPhone = trim($_POST['admin_phone'] ?? '');

        if (!isset(Estate::PLANS[$plan])) {
            $plan = 'starter';
        }
        if ($cap < 1) {
            $cap = Estate::PLANS[$plan]['cap'];
        }
        if ($retention < 1) {
            $retention = 90;
        }

        $trialDate = null;
        if ($trial !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $trial);
            if (!$d || $d->format('Y-m-d') !== $trial) {
                set_flash('error', 'Trial end date is not a valid date.');
                redirect(APP_URL . '/owner');
            }
            $trialDate = $trial;
        }

        if ($name === '' || $address === '' || $adminName === '') {
            set_flash('error', 'Estate name, address and admin name are required.');
            redirect(APP_URL . '/owner');
        }
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Enter a valid admin email.');
            redirect(APP_URL . '/owner');
        }
        if ((new User())->findByEmail($adminEmail)) {
            set_flash('error', 'That email is already used by another account.');
            redirect(APP_URL . '/owner');
        }
                $phoneNorm = $adminPhone !== '' ? User::normalizePhone($adminPhone) : null;
        if ($adminPhone !== '' && $phoneNorm === null) {
            set_flash('error', 'That admin phone number does not look right. Use 11 digits, e.g. 08012345678.');
            redirect(APP_URL . '/owner');
        }
        if ($phoneNorm !== null && (new User())->findByPhone($phoneNorm)) {
            set_flash('error', 'That phone number is already used by another account.');
            redirect(APP_URL . '/owner');
        }

        $tempPassword = $this->tempPassword();

        try {
            (new Estate())->createWithAdmin(
                [
                    'name' => $name, 'address' => $address, 'city' => $city, 'plan' => $plan,
                    'resident_cap' => $cap, 'log_retention_days' => $retention, 'trial_ends_at' => $trialDate,
                ],
                [
                    'name' => $adminName, 'email' => $adminEmail,
                                        'phone' => $phoneNorm,
                    'password' => password_hash($tempPassword, PASSWORD_DEFAULT),
                ]
            );
        } catch (Throwable $ex) {
            error_log('Create estate failed: ' . $ex->getMessage());
            set_flash('error', 'Could not create the estate. Nothing was saved.');
            redirect(APP_URL . '/owner');
        }

        set_flash('success', "Estate created. Admin login: $adminEmail / temporary password: $tempPassword (copy it now, it is shown once).");
        redirect(APP_URL . '/owner');
    }

    // Step 1 of pausing: record that the estate has been given notice today
    public function notice() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/owner');
        }

        $id = (int) ($_POST['estate_id'] ?? 0);
        if ($id < 1 || $id === current_estate_id()) {
            set_flash('error', 'Pick a client estate.');
            redirect(APP_URL . '/owner');
        }

        if ((new Estate())->recordNotice($id)) {
            set_flash('success', 'Notice recorded. Use the WhatsApp or Email button on that row to send it.');
        } else {
            set_flash('error', 'Could not record notice (the estate must be active).');
        }
        redirect(APP_URL . '/owner');
    }

    // Step 2: pause / resume. Pausing needs a notice recorded at least 7 days ago.
    public function pause() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/owner');
        }

        $id   = (int) ($_POST['estate_id'] ?? 0);
        $mode = $_POST['mode'] ?? '';
        $map  = ['soft' => 'soft_paused', 'full' => 'suspended', 'resume' => 'active'];

        if ($id < 1 || !isset($map[$mode])) {
            set_flash('error', 'Pick an estate and an action.');
            redirect(APP_URL . '/owner');
        }
        if ($id === current_estate_id()) {
            set_flash('error', "You can't pause your own owner estate.");
            redirect(APP_URL . '/owner');
        }

        $estateModel = new Estate();
        $estate      = $estateModel->find($id);
        if (!$estate) {
            set_flash('error', 'Estate not found.');
            redirect(APP_URL . '/owner');
        }

        if ($mode !== 'resume') {
            if (empty($estate['pause_notice_at'])) {
                set_flash('error', 'Send the estate a notice first. Pausing unlocks 7 days later.');
                redirect(APP_URL . '/owner');
            }
            $allowedAt = strtotime($estate['pause_notice_at'] . ' +7 days');
            if ($allowedAt > time()) {
                set_flash('error', 'Pausing is allowed from ' . date('j M Y', $allowedAt) . ' (7 days after notice).');
                redirect(APP_URL . '/owner');
            }
        }

        if ($estateModel->setPause($id, $map[$mode])) {
            set_flash('success', $mode === 'resume' ? 'Estate resumed.' : ($mode === 'soft' ? 'Soft pause applied.' : 'Full pause applied.'));
        } else {
            set_flash('error', 'Nothing changed.');
        }
        redirect(APP_URL . '/owner');
    }

    private function tempPassword(int $len = 12): string {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }
}
