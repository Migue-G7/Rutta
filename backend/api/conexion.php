<?php
declare(strict_types=1);

function getConnection(): PDO
{
    $localConfigPath = __DIR__ . '/config.local.php';
    $localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
    if (!is_array($localConfig)) {
        throw new RuntimeException('backend/api/config.local.php debe retornar un arreglo de configuración.');
    }

    $host = getenv('RUTTA_DB_HOST') ?: ($localConfig['host'] ?? '127.0.0.1');
    $port = getenv('RUTTA_DB_PORT') ?: ($localConfig['port'] ?? '5432');
    $database = getenv('RUTTA_DB_NAME') ?: ($localConfig['database'] ?? 'rutta');
    $username = getenv('RUTTA_DB_USER') ?: ($localConfig['username'] ?? 'postgres');
    $password = getenv('RUTTA_DB_PASSWORD');
    if ($password === false) {
        $password = $localConfig['password'] ?? '';
    }

    $sslMode = getenv('RUTTA_DB_SSLMODE');
    if ($sslMode === false || $sslMode === '') {
        $sslMode = in_array(strtolower((string) $host), ['localhost', '127.0.0.1', '::1'], true)
            ? 'disable'
            : 'require';
    }

    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s', $host, $port, $database, $sslMode);

    return new PDO($dsn, (string) $username, (string) $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
