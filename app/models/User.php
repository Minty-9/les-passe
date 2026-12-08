<?php
class User {
    private PDO $db;

    public function __construct() {
        $this->db = Database::connect();
    }

    // Any status on purpose: login.php decides what to tell a suspended user,
    // and the admin "add user" duplicate check must also see suspended emails.
    public function findByEmail(string $email): ?array {
        $stmt = $this->db->prepare(
            'SELECT u.*, e.name AS estate_name, e.status AS estate_status
             FROM users u
             JOIN estates e ON e.id = u.estate_id
             WHERE u.email = ? LIMIT 1'
        );
        $stmt->execute([$email]);
        return $stmt->fetch() ?: null;
    }

    // $phone must already be normalized (see normalizePhone)
    public function findByPhone(string $phone): ?array {
        $stmt = $this->db->prepare(
            'SELECT u.*, e.name AS estate_name, e.status AS estate_status
             FROM users u
             JOIN estates e ON e.id = u.estate_id
             WHERE u.phone = ? LIMIT 1'
        );
        $stmt->execute([$phone]);
        return $stmt->fetch() ?: null;
    }

    // Login box accepts an email or a phone number
    public function findByLogin(string $login): ?array {
        $login = trim($login);
        if ($login === '') return null;
        if (strpos($login, '@') !== false) {
            return $this->findByEmail($login);
        }
        $phone = self::normalizePhone($login);
        return $phone !== null ? $this->findByPhone($phone) : null;
    }

    public function findById(int $id): ?array {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function allResidents(int $estateId): array {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE estate_id = ? AND role = 'resident' AND status <> 'pending' ORDER BY name");
        $stmt->execute([$estateId]);
        return $stmt->fetchAll();
    }

    public function allByRole(int $estateId, string $role): array {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE estate_id = ? AND role = ? ORDER BY name');
        $stmt->execute([$estateId, $role]);
        return $stmt->fetchAll();
    }

    public function create(array $data): bool {
        $stmt = $this->db->prepare(
            'INSERT INTO users (estate_id, name, email, phone, password, role, unit, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        return $stmt->execute([
            $data['estate_id'], $data['name'], $data['email'],
            $data['phone'], $data['password'], $data['role'], $data['unit'] ?? null,
            $data['status'] ?? 'active'
        ]);
    }

    // Only touches residents and guards inside the given estate.
    // An admin can't suspend users of another estate, other admins, or themselves.
    public function updateStatus(int $id, string $status, int $estateId): bool {
        $stmt = $this->db->prepare(
            "UPDATE users SET status = ?
             WHERE id = ? AND estate_id = ? AND role IN ('resident','guard')"
        );
        $stmt->execute([$status, $id, $estateId]);
        return $stmt->rowCount() > 0;
    }

    // Sets a new password hash and signs the user out of their devices.
    // $keepSessionId keeps one session alive (the one changing its own password).
    public function setPassword(int $id, string $hash, ?string $keepSessionId = null): void {
        $this->db->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$hash, $id]);
        if ($keepSessionId !== null) {
            $this->db->prepare('DELETE FROM sessions WHERE user_id = ? AND id <> ?')->execute([$id, $keepSessionId]);
        } else {
            $this->db->prepare('DELETE FROM sessions WHERE user_id = ?')->execute([$id]);
        }
    }

    // Nigerian mobile -> 11-digit local format (08012345678), or null if it isn't one.
    // Accepts 0801..., 801..., +234 801..., 234801..., with spaces or dashes.
    public static function normalizePhone(string $raw): ?string {
        $d = preg_replace('/\D+/', '', $raw);
        if ($d === '') return null;
        if (strpos($d, '234') === 0 && strlen($d) === 13) {
            $d = '0' . substr($d, 3);
        } elseif (strlen($d) === 10 && $d[0] !== '0') {
            $d = '0' . $d;
        }
        return preg_match('/^0[789][01]\d{8}$/', $d) ? $d : null;
    }

        public function findByInviteCode(string $code): ?array {
        if ($code === '') return null;
        $st = $this->db->prepare('SELECT * FROM estates WHERE invite_code = ? LIMIT 1');
        $st->execute([$code]);
        return $st->fetch() ?: null;
    }

    // 8 characters, no look-alikes (0/O, 1/I/L). Old code stops working immediately.
    public function regenerateInviteCode(int $id): string {
        $chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while ($this->findByInviteCode($code));
        $this->db->prepare('UPDATE estates SET invite_code = ? WHERE id = ?')->execute([$code, $id]);
        return $code;
    }

    public function clearInviteCode(int $id): void {
        $this->db->prepare('UPDATE estates SET invite_code = NULL WHERE id = ?')->execute([$id]);
    }

    public static function tempPassword(int $len = 10): string {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }
}
