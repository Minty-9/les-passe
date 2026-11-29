<?php
// ============================================
//  Les Passe — database-backed sessions
//  Keeps people (especially guards) logged in across deploys and phone restarts.
//  Uses the existing `sessions` table. 30-day sliding expiry.
// ============================================

const SESSION_LIFETIME = 60 * 60 * 24 * 30;

class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private ?PDO $pdo = null;
    private bool $failed = false;
    private int $lifetime;

    public function __construct(int $lifetime) {
        $this->lifetime = $lifetime;
    }

    // Own connection, so a database hiccup never takes down public pages
    private function db(): ?PDO {
        if ($this->pdo !== null || $this->failed) return $this->pdo;
        try {
            $port = defined('DB_PORT') ? DB_PORT : '3306';
            $this->pdo = new PDO(
                'mysql:host=' . DB_HOST . ';port=' . $port . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT            => 3,
                ]
            );
        } catch (Throwable $e) {
            $this->failed = true;
            error_log('Session DB unavailable: ' . $e->getMessage());
        }
        return $this->pdo;
    }

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false {
        $db = $this->db();
        if (!$db) return '';
        try {
            $st = $db->prepare('SELECT payload FROM sessions WHERE id = ? AND last_activity > ? LIMIT 1');
            $st->execute([$id, time() - $this->lifetime]);
            $row = $st->fetch();
            return $row ? (string) $row['payload'] : '';
        } catch (Throwable $e) {
            error_log('Session read failed: ' . $e->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool {
        $db = $this->db();
        if (!$db) return true;
        try {
            $uid = $_SESSION['user_id'] ?? null;
            $ip  = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '')[0]);
            $ua  = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
            $st  = $db->prepare(
                'REPLACE INTO sessions (id, user_id, ip_address, user_agent, payload, last_activity)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $st->execute([$id, $uid ? (int) $uid : null, substr($ip, 0, 45), $ua, $data, time()]);
        } catch (Throwable $e) {
            error_log('Session write failed: ' . $e->getMessage());
        }
        return true;
    }

    public function destroy(string $id): bool {
        $db = $this->db();
        if (!$db) return true;
        try {
            $db->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
        } catch (Throwable $e) {
            error_log('Session destroy failed: ' . $e->getMessage());
        }
        return true;
    }

    public function gc(int $max_lifetime): int|false {
        $db = $this->db();
        if (!$db) return 0;
        try {
            $st = $db->prepare('DELETE FROM sessions WHERE last_activity < ?');
            $st->execute([time() - $this->lifetime]);
            return $st->rowCount();
        } catch (Throwable $e) {
            error_log('Session gc failed: ' . $e->getMessage());
            return 0;
        }
    }

    // Strict mode: unknown or expired session ids are never accepted
    public function validateId(string $id): bool {
        $db = $this->db();
        if (!$db) return false;
        try {
            $st = $db->prepare('SELECT 1 FROM sessions WHERE id = ? AND last_activity > ? LIMIT 1');
            $st->execute([$id, time() - $this->lifetime]);
            return (bool) $st->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    // Called instead of write() when the data did not change: just slides the expiry
    public function updateTimestamp(string $id, string $data): bool {
        $db = $this->db();
        if (!$db) return true;
        try {
            $db->prepare('UPDATE sessions SET last_activity = ? WHERE id = ?')->execute([time(), $id]);
        } catch (Throwable $e) {
            error_log('Session touch failed: ' . $e->getMessage());
        }
        return true;
    }
}

// $onlyIfCookie = true: public pages (landing, privacy, terms) only start a session,
// and so only touch the database, when the visitor already has a session cookie.
function start_app_session(bool $onlyIfCookie = false): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if ($onlyIfCookie && !isset($_COOKIE[session_name()])) return;

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    $cookie = [
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ];

    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
    session_set_cookie_params($cookie);
    session_set_save_handler(new DbSessionHandler(SESSION_LIFETIME), true);
    session_start();

    // Sliding expiry: every visit pushes the cookie another 30 days out
    setcookie(session_name(), session_id(), [
        'expires'  => time() + SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
