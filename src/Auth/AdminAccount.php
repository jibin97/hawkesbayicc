<?php

declare(strict_types=1);

namespace App\Auth;

use App\Database\Connection;
use PDOException;

/**
 * Validates and creates admin accounts. Used by bin/create-admin.php and the web installer.
 */
final class AdminAccount
{
    public const MIN_PASSWORD_LENGTH = 12;
    public const MAX_PASSWORD_BYTES  = 72; // bcrypt (PASSWORD_DEFAULT) ignores bytes beyond 72

    /** Lower-cased email, or null if invalid. */
    public static function email(string $email): ?string
    {
        $email = strtolower(trim($email));

        return strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /** Trimmed name, or null if empty, too long or containing control characters. */
    public static function name(string $name): ?string
    {
        $name = trim($name);

        return preg_match('/^.{1,100}$/u', $name) === 1 && preg_match('/\p{Cc}/u', $name) !== 1 ? $name : null;
    }

    /** What's wrong with a new password, or null if it is acceptable. */
    public static function passwordProblem(string $password): ?string
    {
        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return 'Password must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters.';
        }
        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            return 'Password must be at most ' . self::MAX_PASSWORD_BYTES . ' bytes.';
        }

        return null;
    }

    /**
     * Insert an active admin. Inputs must already be validated with the methods above.
     *
     * @throws PDOException (driver code 1062 = email already exists)
     */
    public static function create(string $email, string $name, string $password): int
    {
        $pdo  = Connection::fromEnv();
        $stmt = $pdo->prepare(
            'INSERT INTO users (email, password_hash, name, role, is_active)
             VALUES (:email, :password_hash, :name, :role, 1)'
        );
        $stmt->execute([
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'name'          => $name,
            'role'          => 'admin',
        ]);

        return (int) $pdo->lastInsertId();
    }

    public static function count(): int
    {
        return (int) Connection::fromEnv()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    /**
     * A safe explanation of a database error: never the raw message, which can include the DB user and host.
     */
    public static function dbErrorHint(PDOException $e): string
    {
        $code = $e->errorInfo[1] ?? null;

        return match ($code ?? (int) $e->getCode()) {
            1044, 1045 => 'access denied: check DB_USERNAME / DB_PASSWORD in .env, and that the user has access to the database',
            1049       => 'unknown database: check DB_NAME in .env',
            1146       => 'a table is missing: run the migrations first',
            2002       => 'cannot reach MySQL: check DB_HOST / DB_PORT in .env',
            default    => 'error code ' . ($code ?? $e->getCode()),
        };
    }
}
