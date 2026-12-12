<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/db_error.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            $isInstaller = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'install.php';
            // Empty database: the tables just aren't there yet — install.
            $missingTables = stripos($e->getMessage(), '1146') !== false
                || stripos($e->getMessage(), '42S02') !== false;
            if (!$isInstaller && ($missingTables || strpos($e->getMessage(), '1049') !== false)) {
                header('Location: ' . BASE_URL . '/install.php');
                exit;
            }
            // Anything else (bad host, bad user, no rights to the database) is a
            // configuration problem: explain it instead of dumping SQLSTATE or
            // bouncing the user into an installer that will fail the same way.
            if (!$isInstaller) {
                db_error_page($e);
                exit;
            }
            throw $e;
        }
    }
    return $pdo;
}

/** Fetch all rows. */
function qa(string $sql, array $params = []): array {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Fetch one row or null. */
function qr(string $sql, array $params = []): ?array {
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

/** Fetch single scalar value. */
function qv(string $sql, array $params = []) {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchColumn();
}

/** Execute a statement, return affected rows. */
function qx(string $sql, array $params = []): int {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

/** Insert and return last insert id. */
function qi(string $sql, array $params = []): int {
    $st = db()->prepare($sql);
    $st->execute($params);
    return (int) db()->lastInsertId();
}

/** Run callback inside a transaction, commit on success. */
function tx(callable $fn) {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
