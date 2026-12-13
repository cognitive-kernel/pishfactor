<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Database
{
    public static function connect(array $config): PDO
    {
        if (($config['username'] ?? '') === '' || ($config['password'] ?? '') === '') {
            throw new RuntimeException('اطلاعات اتصال دیتابیس در فایل .env تکمیل نشده است.');
        }
        $trust = !empty($config['trust_server_certificate']) ? 'TrustServerCertificate=1;' : 'TrustServerCertificate=0;';
        $dsn = sprintf('sqlsrv:Server=%s;Database=%s;%sCharacterSet=UTF-8', $config['host'], $config['database'], $trust);
        return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
