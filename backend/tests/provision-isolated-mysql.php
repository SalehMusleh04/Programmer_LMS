<?php

declare(strict_types=1);

$backend = dirname(__DIR__);
$environmentFile = $backend.'/.env.testing';
$expectedDataDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'Programmer_LMS_mariadb_test_10432';

if (! is_file($environmentFile)
    || ! preg_match('/^DB_PASSWORD=(.*)$/m', file_get_contents($environmentFile), $matches)) {
    fwrite(STDERR, "Missing local DB_PASSWORD in backend/.env.testing.\n");
    exit(2);
}

$password = trim($matches[1]);
$pdo = new PDO('mysql:host=127.0.0.1;port=3307', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
]);

$server = $pdo->query('SELECT @@port AS port, @@datadir AS datadir, @@bind_address AS bind_address, CURRENT_USER() AS account')->fetch();
$actualDataDirectory = rtrim(str_replace('\\', '/', $server->datadir), '/');
$expectedDataDirectory = rtrim(str_replace('\\', '/', $expectedDataDirectory), '/');

if ((int) $server->port !== 3307
    || $server->bind_address !== '127.0.0.1'
    || $server->account !== 'root@localhost'
    || strcasecmp($actualDataDirectory, $expectedDataDirectory) !== 0) {
    fwrite(STDERR, "Refusing to provision: connected MariaDB is not the isolated local test instance.\n");
    exit(3);
}

$schemaExists = (bool) $pdo->query("SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='programmer_lms_test'")->fetchColumn();

if ($schemaExists) {
    $tables = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='programmer_lms_test'")->fetchColumn();
    if ((int) $tables > 0) {
        fwrite(STDERR, "Refusing to provision over an existing test schema with tables.\n");
        exit(4);
    }
} else {
    $pdo->exec('CREATE DATABASE programmer_lms_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}

$accountExists = (bool) $pdo->query("SELECT 1 FROM mysql.user WHERE User='programmer_lms_tester' AND Host='localhost'")->fetchColumn();

if (! $accountExists) {
    $quotedPassword = $pdo->quote($password);
    $pdo->exec("CREATE USER 'programmer_lms_tester'@'localhost' IDENTIFIED BY {$quotedPassword}");
}

$pdo->exec("GRANT ALL PRIVILEGES ON programmer_lms_test.* TO 'programmer_lms_tester'@'localhost'");
$grants = $pdo->query("SHOW GRANTS FOR 'programmer_lms_tester'@'localhost'")->fetchAll(PDO::FETCH_COLUMN);
$hasSchemaGrant = false;
$hasBroadGrant = false;

foreach ($grants as $grant) {
    $hasSchemaGrant = $hasSchemaGrant || str_contains($grant, 'ON `programmer_lms_test`.*');
    $hasBroadGrant = $hasBroadGrant || (str_contains($grant, 'ON *.*') && ! str_contains($grant, 'USAGE ON *.*'));
}

if (! $hasSchemaGrant || $hasBroadGrant) {
    fwrite(STDERR, "Test account grants are not restricted to programmer_lms_test.\n");
    exit(5);
}

echo "Provisioned programmer_lms_test on the isolated localhost:3307 instance.\n";
