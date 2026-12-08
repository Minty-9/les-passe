<?php
class Estate {
    public const PLANS = [
        'starter' => ['label' => 'Starter', 'cap' => 30],
        'growth'  => ['label' => 'Growth',  'cap' => 200],
        'pro'     => ['label' => 'Pro',     'cap' => 2000],
    ];

    private PDO $db;

    public function __construct() {
        $this->db = Database::connect();
    }

    public function all(): array {
        return $this->db->query(
            "SELECT e.*,
                (SELECT COUNT(*) FROM users u WHERE u.estate_id = e.id AND u.role = 'resident') AS residents,
                (SELECT COUNT(*) FROM users u WHERE u.estate_id = e.id AND u.role = 'guard') AS guards,
                (SELECT a.name  FROM users a WHERE a.estate_id = e.id AND a.role = 'admin' ORDER BY a.id LIMIT 1) AS admin_name,
                (SELECT a.email FROM users a WHERE a.estate_id = e.id AND a.role = 'admin' ORDER BY a.id LIMIT 1) AS admin_email,
                (SELECT a.phone FROM users a WHERE a.estate_id = e.id AND a.role = 'admin' ORDER BY a.id LIMIT 1) AS admin_phone
             FROM estates e
             ORDER BY e.id"
        )->fetchAll();
    }

    public function find(int $id): ?array {
        $st = $this->db->prepare('SELECT * FROM estates WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    // Estate + its first admin, all or nothing
    public function createWithAdmin(array $estate, array $admin): void {
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare(
                'INSERT INTO estates (name, address, city, plan, resident_cap, log_retention_days, trial_ends_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $st->execute([
                $estate['name'], $estate['address'], $estate['city'], $estate['plan'],
                $estate['resident_cap'], $estate['log_retention_days'], $estate['trial_ends_at']
            ]);
            $estateId = (int) $this->db->lastInsertId();

            $st = $this->db->prepare(
                "INSERT INTO users (estate_id, name, email, phone, password, role)
                 VALUES (?, ?, ?, ?, ?, 'admin')"
            );
            $st->execute([$estateId, $admin['name'], $admin['email'], $admin['phone'], $admin['password']]);

            $this->db->commit();
        } catch (Throwable $ex) {
            $this->db->rollBack();
            throw $ex;
        }
    }

    // Records that the estate was given pause notice (today)
    public function recordNotice(int $id): bool {
        $st = $this->db->prepare("UPDATE estates SET pause_notice_at = NOW() WHERE id = ? AND status = 'active'");
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }

        // Active residents vs the plan cap
    public function residentUsage(int $id): array {
        $st = $this->db->prepare(
            "SELECT e.resident_cap AS cap,
                    (SELECT COUNT(*) FROM users u WHERE u.estate_id = e.id AND u.role = 'resident' AND u.status = 'active') AS used
             FROM estates e WHERE e.id = ? LIMIT 1"
        );
        $st->execute([$id]);
        $row = $st->fetch();
        return ['cap' => (int) ($row['cap'] ?? 0), 'used' => (int) ($row['used'] ?? 0)];
    }

    public function firstAdmin(int $id): ?array {
        $st = $this->db->prepare("SELECT id, name, email FROM users WHERE estate_id = ? AND role = 'admin' ORDER BY id LIMIT 1");
        $st->execute([$id]);
        return $st->fetch() ?: null;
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

    // status: 'active' (resume, clears pause + notice), 'soft_paused' or 'suspended' (full pause)
    public function setPause(int $id, string $status): bool {
        if ($status === 'active') {
            $st = $this->db->prepare(
                "UPDATE estates SET status = 'active', paused_at = NULL, pause_notice_at = NULL WHERE id = ?"
            );
            $st->execute([$id]);
        } else {
            $st = $this->db->prepare(
                'UPDATE estates SET status = ?, paused_at = COALESCE(paused_at, NOW()) WHERE id = ?'
            );
            $st->execute([$status, $id]);
        }
        return $st->rowCount() > 0;
    }
}




