<?php

declare(strict_types=1);

namespace Shop\Storage;

use Shop\Settings;

final class Connection
{
    public static function open(Settings $settings): \PDO
    {
        $pdo = new \PDO('sqlite:' . $settings->database, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA busy_timeout = 2000; PRAGMA synchronous = OFF');

        return $pdo;
    }
}
