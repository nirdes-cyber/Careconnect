<?php
declare(strict_types=1);

/**
 * CareConnect PDO Database-Backed PHP Session Handler
 * Enables permanent 7-day (168h) login sessions across stateless / serverless
 * containers (Vercel, multi-node Docker, load-balanced VPS).
 * Opt-in via SESSION_DRIVER=database (or auto-enabled on Vercel with MySQL).
 */
class CareConnectDbSessionHandler implements SessionHandlerInterface
{
    private PDO $pdo;
    private int $ttl;

    public function __construct(PDO $pdo, int $ttlSeconds = 604800)
    {
        $this->pdo = $pdo;
        $this->ttl = max(300, $ttlSeconds);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = $this->pdo->prepare('SELECT data, expires_at FROM user_sessions WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return '';
            }
            if ((int)$row['expires_at'] < time()) {
                $this->destroy($id);
                return '';
            }
            return (string)$row['data'];
        } catch (Throwable) {
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $now = time();
            $exp = $now + $this->ttl;
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare(
                    'INSERT INTO user_sessions (id, data, expires_at, updated_at) VALUES (?, ?, ?, ?)
                     ON CONFLICT(id) DO UPDATE SET data = excluded.data, expires_at = excluded.expires_at, updated_at = excluded.updated_at'
                );
            } else {
                $stmt = $this->pdo->prepare(
                    'INSERT INTO user_sessions (id, data, expires_at, updated_at) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at), updated_at = VALUES(updated_at)'
                );
            }
            return $stmt->execute([$id, $data, $exp, $now]);
        } catch (Throwable) {
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM user_sessions WHERE id = ?');
            return $stmt->execute([$id]);
        } catch (Throwable) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM user_sessions WHERE expires_at < ?');
            $stmt->execute([time()]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return false;
        }
    }
}
