<?php
class AdminController {
    private const IMPORT_MAX_ROWS = 300;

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

        public function approve() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/admin/residents');
        }
        $usage = (new Estate())->residentUsage(current_estate_id());
        if ($usage['used'] >= $usage['cap']) {
            set_flash('error', 'Resident limit reached (' . $usage['cap'] . '). Email hello@lespasse.ng to upgrade your plan.');
            redirect(APP_URL . '/admin/residents');
        }
        $ok = (new User())->approve((int) ($_POST['user_id'] ?? 0), current_estate_id());
        set_flash($ok ? 'success' : 'error', $ok ? 'Resident approved. They can sign in now.' : 'Could not approve that request.');
        redirect(APP_URL . '/admin/residents');
    }

    public function reject() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/admin/residents');
        }
        $ok = (new User())->reject((int) ($_POST['user_id'] ?? 0), current_estate_id());
        set_flash($ok ? 'success' : 'error', $ok ? 'Request removed.' : 'Could not remove that request.');
        redirect(APP_URL . '/admin/residents');
    }

    public function invite() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(APP_URL . '/admin/residents');
        }
        $estates = new Estate();
        $do      = $_POST['do'] ?? '';
        if ($do === 'generate') {
            $estates->regenerateInviteCode(current_estate_id());
            set_flash('success', 'New sign-up code created. Any older code no longer works.');
        } elseif ($do === 'off') {
            $estates->clearInviteCode(current_estate_id());
            set_flash('success', 'Resident sign-up is turned off.');
        }
        redirect(APP_URL . '/admin/residents');
    }

    // ---------- CSV import (residents only) ----------
    // upload -> preview -> confirm -> one-time credentials page.
    // Nothing sensitive goes in the session: the confirm step re-sends the rows,
    // and everything is re-validated on the server before anything is saved.
    public function import() {
        $estateId = current_estate_id();
        $users    = new User();
        $usage    = (new Estate())->residentUsage($estateId);
        $stage    = 'upload';
        $error    = null;
        $rows     = [];
        $results  = [];
        $failed   = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $step = $_POST['step'] ?? '';

            if ($step === 'preview') {
                $parsed = $this->parseCsvUpload($_FILES['csv'] ?? null, $error);
                if ($parsed !== null) {
                    $rows  = $this->checkImportRows($parsed, $users, $usage);
                    $stage = 'preview';
                }
            } elseif ($step === 'confirm') {
                $posted = json_decode((string) ($_POST['rows'] ?? ''), true);
                if (!is_array($posted) || !$posted) {
                    $error = 'Nothing to import.';
                } else {
                    set_time_limit(120);
                    $posted  = array_slice($posted, 0, self::IMPORT_MAX_ROWS);
                    $checked = $this->checkImportRows($posted, $users, $usage);

                    foreach ($checked as $r) {
                        if ($r['status'] !== 'ok') {
                            $failed[] = $r;
                            continue;
                        }
                        $temp = User::tempPassword();
                        try {
                            // Lower cost than login passwords: these are random temporary ones,
                            // and 300 hashes at the default cost would block the server for too long.
                            $ok = $users->create([
                                'estate_id' => $estateId,
                                'name'      => $r['name'],
                                'email'     => $r['email'] !== '' ? $r['email'] : null,
                                'phone'     => $r['phone'] !== '' ? $r['phone'] : null,
                                'password'  => password_hash($temp, PASSWORD_BCRYPT, ['cost' => 8]),
                                'role'      => 'resident',
                                'unit'      => $r['unit'],
                            ]);
                        } catch (Throwable $ex) {
                            error_log('CSV import row failed: ' . $ex->getMessage());
                            $ok = false;
                        }

                        if ($ok) {
                            $results[] = [
                                'name'     => $r['name'],
                                'unit'     => $r['unit'],
                                'phone'    => $r['phone'],
                                'email'    => $r['email'],
                                'password' => $temp,
                            ];
                        } else {
                            $r['status'] = 'invalid';
                            $r['reason'] = 'Could not be saved';
                            $failed[]    = $r;
                        }
                    }
                    $stage = 'done';
                }
            }
        }

        require_once __DIR__ . '/../../views/admin/import.php';
    }

    // Reads the uploaded file into [name, unit, phone, email] rows, or returns null with $error set.
    private function parseCsvUpload($file, ?string &$error): ?array {
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = 'Choose a CSV file to upload.';
            return null;
        }
        if ((int) $file['size'] > 300 * 1024) {
            $error = 'That file is too large (max 300 KB).';
            return null;
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt'], true)) {
            $error = 'Please upload a .csv file (in Excel: File > Save As > CSV).';
            return null;
        }

        $text = (string) file_get_contents($file['tmp_name']);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);               // Excel's BOM
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');  // older Excel exports
        }
        $text  = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_values(array_filter(explode("\n", $text), fn($l) => trim($l) !== ''));
        if (!$lines) {
            $error = 'That file is empty.';
            return null;
        }

        // Delimiter: whichever of , ; tab appears most in the first line
        $delim = ',';
        $best  = 0;
        foreach ([',', ';', "\t"] as $d) {
            $n = substr_count($lines[0], $d);
            if ($n > $best) {
                $best  = $n;
                $delim = $d;
            }
        }

        // Header row (optional). Without one, the order is: name, unit, phone, email.
        $synonyms = [
            'name'  => ['name', 'fullname', 'resident', 'residentname'],
            'unit'  => ['unit', 'house', 'houseno', 'housenumber', 'flat', 'apartment', 'unithouseno', 'address'],
            'phone' => ['phone', 'phonenumber', 'mobile', 'mobilenumber', 'tel', 'telephone', 'whatsapp', 'whatsappnumber', 'gsm'],
            'email' => ['email', 'emailaddress'],
        ];
        $header = array_map(
            fn($c) => preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) $c))),
            str_getcsv($lines[0], $delim, '"', '')
        );
        $col = [];
        foreach ($header as $idx => $h) {
            foreach ($synonyms as $field => $names) {
                if (!isset($col[$field]) && in_array($h, $names, true)) {
                    $col[$field] = $idx;
                    break;
                }
            }
        }
        if (isset($col['name'])) {
            $start = 1;
        } else {
            $col   = ['name' => 0, 'unit' => 1, 'phone' => 2, 'email' => 3];
            $start = 0;
        }

        $rows = [];
        for ($i = $start; $i < count($lines); $i++) {
            $cells = str_getcsv($lines[$i], $delim, '"', '');
            $row   = [];
            foreach (['name', 'unit', 'phone', 'email'] as $f) {
                $row[$f] = (isset($col[$f]) && isset($cells[$col[$f]])) ? trim((string) $cells[$col[$f]]) : '';
            }
            if ($row['name'] === '' && $row['unit'] === '' && $row['phone'] === '' && $row['email'] === '') {
                continue;
            }
            $rows[] = $row;
        }

        if (!$rows) {
            $error = 'No residents found in that file.';
            return null;
        }
        if (count($rows) > self::IMPORT_MAX_ROWS) {
            $error = 'Too many rows (max ' . self::IMPORT_MAX_ROWS . ' per file). Split it into smaller files.';
            return null;
        }
        return $rows;
    }

    // Validates each row: ok | invalid | duplicate | over_cap
    private function checkImportRows(array $raw, User $users, array $usage): array {
        $remaining  = max(0, $usage['cap'] - $usage['used']);
        $seenEmails = [];
        $seenPhones = [];
        $out        = [];

        foreach ($raw as $i => $r) {
            if (!is_array($r)) {
                continue;
            }
            $name  = trim((string) ($r['name']  ?? ''));
            $unit  = trim((string) ($r['unit']  ?? ''));
            $email = strtolower(trim((string) ($r['email'] ?? '')));
            $phRaw = trim((string) ($r['phone'] ?? ''));
            $phone = $phRaw !== '' ? User::normalizePhone($phRaw) : null;

            $status = 'ok';
            $reason = '';

            if ($name === '' || $unit === '') {
                $status = 'invalid';
                $reason = 'Name and unit are required';
            } elseif (mb_strlen($name) > 120 || mb_strlen($unit) > 40 || strlen($email) > 160) {
                $status = 'invalid';
                $reason = 'Name, unit or email is too long';
            } elseif ($email === '' && $phRaw === '') {
                $status = 'invalid';
                $reason = 'Needs an email or a phone number';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $status = 'invalid';
                $reason = 'Email looks wrong';
            } elseif ($phRaw !== '' && $phone === null) {
                $status = 'invalid';
                $reason = 'Phone number looks wrong';
            } elseif (($email !== '' && isset($seenEmails[$email])) || ($phone !== null && isset($seenPhones[$phone]))) {
                $status = 'duplicate';
                $reason = 'Repeated in this file';
            } elseif (($email !== '' && $users->findByEmail($email)) || ($phone !== null && $users->findByPhone($phone))) {
                $status = 'duplicate';
                $reason = 'Already has an account';
            } elseif ($remaining <= 0) {
                $status = 'over_cap';
                $reason = 'Over your plan limit';
            }

            if ($status === 'ok') {
                $remaining--;
                if ($email !== '') {
                    $seenEmails[$email] = true;
                }
                if ($phone !== null) {
                    $seenPhones[$phone] = true;
                }
            }

            $out[] = [
                'line'      => (int) $i + 1,
                'name'      => $name,
                'unit'      => $unit,
                'phone'     => $phone ?? '',
                'raw_phone' => $phRaw,
                'email'     => $email,
                'status'    => $status,
                'reason'    => $reason,
            ];
        }
        return $out;
    }
}
