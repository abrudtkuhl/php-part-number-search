<?php

declare(strict_types=1);

namespace PartSearch;

use mysqli;

final class Database
{
    /** Connect with mysqli using DB_* environment variables (defaults match docker compose). */
    public static function connect(): mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $db = new mysqli(
            getenv('DB_HOST') ?: '127.0.0.1',
            getenv('DB_USER') ?: 'parts',
            getenv('DB_PASS') ?: 'parts',
            getenv('DB_NAME') ?: 'parts_search',
            (int) (getenv('DB_PORT') ?: 3306),
        );
        $db->set_charset('utf8mb4');

        return $db;
    }
}
