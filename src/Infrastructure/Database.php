<?php
declare(strict_types=1);

namespace ShuttleBook\Infrastructure;

use PDO;
use RuntimeException;

/**
 * Menyediakan koneksi PDO ke basis data MySQL dengan mesin penyimpanan InnoDB.
 */
final class Database
{
    private static ?PDO $shared = null;

    public static function connect(?string $envPath = null): PDO
    {
        if ($envPath !== null && is_file($envPath)) {
            Config::load($envPath);
            self::$shared = null;
        }
        if (self::$shared instanceof PDO) {
            return self::$shared;
        }

        $host = Config::get('DB_HOST', '127.0.0.1');
        $port = Config::get('DB_PORT', '3306');
        $dbName = Config::get('DB_NAME', 'shuttlebook');
        $user = Config::get('DB_USER');
        $pass = Config::get('DB_PASSWORD');

        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // Samakan zona waktu sesi MySQL dengan Asia/Jakarta agar NOW() sesuai dengan waktu PHP.
        $pdo->exec("SET time_zone = '+07:00'");

        if ($envPath === null) {
            self::$shared = $pdo;
        }
        return $pdo;
    }

    public static function resetShared(): void
    {
        self::$shared = null;
    }
}
