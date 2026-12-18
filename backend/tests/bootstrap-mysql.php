<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

$testingEnvironment = dirname(__DIR__).'/.env.testing';

if (! is_file($testingEnvironment)) {
    fwrite(STDERR, "Missing backend/.env.testing. Follow docs/testing/mysql-test-environment.md first.\n");
    exit(2);
}

if (! preg_match('/^DB_PASSWORD=(.*)$/m', file_get_contents($testingEnvironment), $matches)) {
    fwrite(STDERR, "backend/.env.testing must contain DB_PASSWORD for the local test account.\n");
    exit(2);
}

$testPassword = trim($matches[1]);
putenv('DB_PASSWORD='.$testPassword);
$_ENV['DB_PASSWORD'] = $testPassword;
$_SERVER['DB_PASSWORD'] = $testPassword;

if (getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'mysql'
    || ! in_array(getenv('DB_HOST'), ['localhost', '127.0.0.1'], true)
    || ! in_array(getenv('DB_PORT'), ['3306', '3307'], true)
    || getenv('DB_DATABASE') !== 'programmer_lms_test'
    || getenv('DB_USERNAME') !== 'programmer_lms_tester'
    || getenv('DB_URL') !== '') {
    fwrite(STDERR, "Unsafe MySQL test configuration. Refusing to start PHPUnit.\n");
    exit(2);
}
