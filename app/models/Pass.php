<?php
class Pass {
    private PDO $db;

    public function __construct() {
        $this->db = Database::connect();
    }

    public function create(array $data): int {
        $stmt = $this->db->prepare(
            'INSERT INTO passes (estate_id, resident_id, visitor_name, visitor_phone, code, duration_hrs, expires_at, public_token)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['estate_id'], $data['resident_id'], $data['visitor_name'],
            $data['visitor_phone'] ?? null, $data['code'],
            $data['duration_hrs'], $data['expires_at'],
            bin2hex(random_bytes(12))
        ]);
        return (int) $this->db->lastInsertId();
    }

    // Scoped to one estate: a guard can only look up passes issued in their own estate.
    public function findByCode(string $code, int $estateId): ?array {
        $stmt = $this->db->prepare(
            'SELECT p.*, u.name AS resident_name, u.unit, e.name AS estate_name
             FROM passes p
             JOIN users u ON u.id = p.resident_id
             JOIN estates e ON e.id = p.estate_id
             WHERE p.code = ? AND p.estate_id = ? LIMIT 1'
        );
        $stmt->execute([$code, $estateId]);
        return $stmt->fetch() ?: null;
    }

    public function findById(int $id): ?array {
        $stmt = $this->db->prepare('SELECT * FROM passes WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    // Public visitor page: the unguessable token is the only key. No resident details here.
    public function findByToken(string $token): ?array {
        $stmt = $this->db->prepare(
            'SELECT p.*, e.name AS estate_name, e.gate_phone
             FROM passes p
             JOIN estates e ON e.id = p.estate_id
             WHERE p.public_token = ? LIMIT 1'
        );
        $stmt->execute([$token]);
        return $stmt->fetch() ?: null;
    }

    // Passes created before public links existed get their token the first time they are shared.
    public function ensureToken(int $id): string {
        $stmt = $this->db->prepare('SELECT public_token FROM passes WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $token = $stmt->fetchColumn();
        if ($token) {
            return (string) $token;
        }
        $this->db->prepare('UPDATE passes SET public_token = ? WHERE id = ? AND public_token IS NULL')
                 ->execute([bin2hex(random_bytes(12)), $id]);
        $stmt->execute([$id]);
        return (string) $stmt->fetchColumn();
    }

    public function allForResident(int $residentId): array {
        $stmt = $this->db->prepare(
            'SELECT * FROM passes WHERE resident_id = ? ORDER BY created_at DESC'
        );
        $stmt->execute([$residentId]);
        return $stmt->fetchAll();
    }

    // Atomic: only one gate can ever win. Returns false if the pass was already
    // used, cancelled or expired a split second earlier.
    public function markUsed(int $id, int $estateId): bool {
        $stmt = $this->db->prepare(
            "UPDATE passes SET status = 'used'
             WHERE id = ? AND estate_id = ? AND status = 'active' AND expires_at > NOW()"
        );
        $stmt->execute([$id, $estateId]);
        return $stmt->rowCount() === 1;
    }

    public function cancel(int $id, int $residentId): bool {
        $stmt = $this->db->prepare(
            'UPDATE passes SET status = "cancelled" WHERE id = ? AND resident_id = ? AND status = "active"'
        );
        return $stmt->execute([$id, $residentId]);
    }

    public function todayForEstate(int $estateId): array {
        $stmt = $this->db->prepare(
            'SELECT p.*, u.name AS resident_name, u.unit
             FROM passes p JOIN users u ON u.id = p.resident_id
             WHERE p.estate_id = ? AND DATE(p.created_at) = CURDATE()
             ORDER BY p.created_at DESC'
        );
        $stmt->execute([$estateId]);
        return $stmt->fetchAll();
    }
}
