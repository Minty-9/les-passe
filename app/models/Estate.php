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

        // status: 'active' (resume), 'soft_paused' or 'suspended' (full pause)
    public function setPause(int $id, string $status, ?string $noticeDate): bool {
        if ($status === 'active') {
            $st = $this->db->prepare(
                "UPDATE estates SET status = 'active', paused_at = NULL, pause_notice_at = NULL WHERE id = ?"
            );
            $st->execute([$id]);
        } else {
            $st = $this->db->prepare(
                'UPDATE estates SET status = ?, paused_at = COALESCE(paused_at, NOW()), pause_notice_at = ? WHERE id = ?'
            );
            $st->execute([$status, $noticeDate, $id]);
        }
        return $st->rowCount() > 0;
    }
    }

    public function all(): array {
        return $this->db->query(
            "SELECT e.*,
                (SELECT COUNT(*) FROM users u WHERE u.estate_id = e.id AND u.role = 'resident') AS residents,
                (SELECT COUNT(*) FROM users u WHERE u.estate_id = e.id AND u.role = 'guard') AS guards
             FROM estates e
             ORDER BY e.id"
        )->fetchAll();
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
}
