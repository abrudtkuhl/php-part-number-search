<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Tests run against a real MariaDB/MySQL through mysqli and reset the schema
// from db/schema.sql and db/seed.sql. Connection comes from DB_* env vars.
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('DB_PORT') ?: 3306);
$name = getenv('DB_NAME') ?: 'parts_search';

$rootUser = getenv('DB_ROOT_USER');
$rootPass = getenv('DB_ROOT_PASS');

if ($rootUser !== false && $rootUser !== '') {
    $admin = new mysqli($host, $rootUser, (string) $rootPass, '', $port);
    $admin->query('CREATE DATABASE IF NOT EXISTS ' . $name);
    $admin->close();
}

$db = PartSearch\Database::connect();
$db->query('DROP TABLE IF EXISTS part_aliases');
$db->query('DROP TABLE IF EXISTS products');
$db->multi_query((string) file_get_contents(__DIR__ . '/../db/schema.sql'));
while ($db->more_results() && $db->next_result()) {
}
$db->multi_query((string) file_get_contents(__DIR__ . '/../db/seed.sql'));
while ($db->more_results() && $db->next_result()) {
}
$db->close();
