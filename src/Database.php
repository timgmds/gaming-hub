<?php
/**
 * Connexion PDO (singleton) + raccourcis de requêtes.
 * Les erreurs SQL lèvent des exceptions : elles sont attrapées par le
 * routeur (page d'erreur) ou par l'API (réponse JSON propre).
 */

class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;

    private function __construct()
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            env('DB_HOST', 'localhost'),
            (int) env('DB_PORT', '3306'),
            env('DB_NAME', 'gaminghub')
        );

        try {
            $this->pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS', ''), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            error_log('Connexion BDD impossible : ' . $e->getMessage());
            throw new RuntimeException(
                'Impossible de se connecter à la base de données.'
                . (APP_DEBUG ? ' (' . $e->getMessage() . ')' : '')
            );
        }

        // Aligne le fuseau MySQL sur celui de PHP : NOW() reste cohérent avec time()
        $this->pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    }

    public static function getInstance(): Database
    {
        return self::$instance ??= new self();
    }

    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_values($params));
        return $stmt;
    }

    /** Une ligne (ou null) */
    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** Toutes les lignes */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /** Première colonne de la première ligne */
    public function value(string $sql, array $params = [])
    {
        $value = $this->query($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** INSERT → id inséré */
    public function insert(string $sql, array $params = []): int
    {
        $this->query($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    /** UPDATE / DELETE → nombre de lignes touchées */
    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    /** Exécute $callback dans une transaction (rollback automatique si exception) */
    public function transaction(callable $callback)
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback($this);
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}

function getDB(): Database
{
    return Database::getInstance();
}
