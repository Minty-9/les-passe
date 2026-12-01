<?php
class OwnerController {
    public function index() {
        $estates = (new Estate())->all();
        require_once __DIR__ . '/../../views/owner/estates.php';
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

        $tempPassword = $this->tempPassword();

        try {
            (new Estate())->createWithAdmin(
                [
                    'name' => $name, 'address' => $address, 'city' => $city, 'plan' => $plan,
                    'resident_cap' => $cap, 'log_retention_days' => $retention, 'trial_ends_at' => $trialDate,
                ],
                [
                    'name' => $adminName, 'email' => $adminEmail,
                    'phone' => $adminPhone !== '' ? $adminPhone : null,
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

    private function tempPassword(int $len = 12): string {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }
}
