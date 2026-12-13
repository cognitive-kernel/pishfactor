<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Database
{
    /**
     * Open a SQL Server connection using the same sqlsrv_connect API
     * already used by the existing XAMPP applications.
     *
     * @return resource
     */
    public static function connect(array $config)
    {
        if (!function_exists('sqlsrv_connect')) {
            throw new RuntimeException('افزونه sqlsrv در محیط اجرای وب بارگذاری نشده است.');
        }

        if (($config['username'] ?? '') === '' || ($config['password'] ?? '') === '') {
            throw new RuntimeException('اطلاعات اتصال دیتابیس در فایل .env تکمیل نشده است.');
        }

        $server = (string)($config['host'] ?? '');
        if ($server === '') {
            throw new RuntimeException('آدرس سرور دیتابیس تنظیم نشده است.');
        }

        $connectionInfo = [
            'Database' => (string)$config['database'],
            'UID' => (string)$config['username'],
            'PWD' => (string)$config['password'],
            'CharacterSet' => 'UTF-8',
            'TrustServerCertificate' => !empty($config['trust_server_certificate']),
        ];

        $connection = sqlsrv_connect($server, $connectionInfo);
        if ($connection === false) {
            $errors = sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: [];
            $messages = array_map(
                static fn(array $error): string => trim((string)($error['message'] ?? 'SQL Server connection failed')),
                $errors
            );
            throw new RuntimeException('اتصال به دیتابیس برقرار نشد: ' . implode(' | ', $messages));
        }

        return $connection;
    }
}
