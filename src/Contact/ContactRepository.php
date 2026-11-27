<?php

declare(strict_types=1);

namespace App\Contact;

use App\Database\Connection;
use InvalidArgumentException;
use PDO;

/**
 * Data access for `contact_requests` (the website contact form). Prepared statements only.
 */
final class ContactRepository
{
    public const STATUSES = ['new', 'read', 'replied', 'archived'];

    /** @param array{name:string,email:string,phone:?string,topic:string,message:string,ip_hash:?string} $data */
    public static function create(array $data): int
    {
        $pdo  = Connection::fromEnv();
        $stmt = $pdo->prepare(
            'INSERT INTO contact_requests (name, email, phone, topic, message, ip_hash)
             VALUES (:name, :email, :phone, :topic, :message, :ip_hash)'
        );
        $stmt->execute([
            'name'    => mb_substr($data['name'], 0, 150),
            'email'   => mb_substr($data['email'], 0, 191),
            'phone'   => $data['phone'] !== null && $data['phone'] !== '' ? mb_substr($data['phone'], 0, 40) : null,
            'topic'   => mb_substr($data['topic'], 0, 100),
            'message' => $data['message'],
            'ip_hash' => $data['ip_hash'],
        ]);

        return (int) $pdo->lastInsertId();
    }

    public static function countRecentFromIp(string $ipHash, int $minutes): int
    {
        $stmt = Connection::fromEnv()->prepare(
            'SELECT COUNT(*) FROM contact_requests WHERE ip_hash = :ip AND created_at > (NOW() - INTERVAL :minutes MINUTE)'
        );
        $stmt->bindValue('ip', $ipHash);
        $stmt->bindValue('minutes', $minutes, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    public static function recordAlert(int $id, ?string $error): void
    {
        if ($error === null) {
            Connection::fromEnv()->prepare('UPDATE contact_requests SET alert_sent_at = NOW(), alert_error = NULL WHERE id = :id')
                ->execute(['id' => $id]);
            return;
        }
        Connection::fromEnv()->prepare('UPDATE contact_requests SET alert_error = :e WHERE id = :id')
            ->execute(['id' => $id, 'e' => mb_substr($error, 0, 255)]);
    }

    public static function recordAck(int $id): void
    {
        Connection::fromEnv()->prepare('UPDATE contact_requests SET ack_sent_at = NOW() WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * List view. $status: null = inbox (everything except archived), 'all' = everything, or one status.
     * $search matches name, email, phone or message.
     *
     * @return array{rows: list<array<string,mixed>>, total: int}
     */
    public static function paginate(?string $status, string $search, int $page, int $perPage = 25): array
    {
        $where  = [];
        $params = [];
        if ($status === 'all') {
            $where[] = '1 = 1';
        } elseif ($status !== null) {
            if (!in_array($status, self::STATUSES, true)) {
                throw new InvalidArgumentException('Invalid status filter.');
            }
            $where[] = 'status = :status';
            $params['status'] = $status;
        } else {
            $where[] = "status <> 'archived'";
        }
        if ($search !== '') {
            // Escape LIKE wildcards so the admin's text is matched literally.
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $where[] = '(name LIKE :q1 OR email LIKE :q2 OR phone LIKE :q3 OR message LIKE :q4)';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $whereSql = 'WHERE ' . implode(' AND ', $where);

        $pdo   = Connection::fromEnv();
        $count = $pdo->prepare("SELECT COUNT(*) FROM contact_requests {$whereSql}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT id, status, name, email, phone, topic, LEFT(message, 160) AS preview, created_at, alert_sent_at, alert_error
             FROM contact_requests {$whereSql} ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', max(0, ($page - 1) * $perPage), PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total];
    }

    /** @return array<string, int> count per status */
    public static function statusCounts(): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach (Connection::fromEnv()->query('SELECT status, COUNT(*) AS n FROM contact_requests GROUP BY status') as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }

        return $counts;
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $stmt = Connection::fromEnv()->prepare('SELECT * FROM contact_requests WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public static function setStatus(int $id, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Invalid status.');
        }
        // Remember when it was first marked replied.
        Connection::fromEnv()->prepare(
            "UPDATE contact_requests SET status = :status,
                    replied_at = IF(:s2 = 'replied' AND replied_at IS NULL, NOW(), replied_at)
             WHERE id = :id"
        )->execute(['status' => $status, 's2' => $status, 'id' => $id]);
    }

    public static function setNote(int $id, ?string $note): void
    {
        Connection::fromEnv()->prepare('UPDATE contact_requests SET admin_note = :note WHERE id = :id')
            ->execute(['note' => $note, 'id' => $id]);
    }
}
