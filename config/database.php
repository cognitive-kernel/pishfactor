<?php
declare(strict_types=1);

return [
    'app' => [
        'host' => getenv('APP_DB_HOST') ?: '192.168.1.76',
        'database' => getenv('APP_DB_NAME') ?: 'PishFactor',
        'username' => getenv('APP_DB_USER') ?: '',
        'password' => getenv('APP_DB_PASSWORD') ?: '',
        'trust_server_certificate' => filter_var(getenv('APP_DB_TRUST_CERT') ?: 'true', FILTER_VALIDATE_BOOLEAN),
    ],
    'rahkaran' => [
        'host' => getenv('RAHKARAN_DB_HOST') ?: '192.168.1.100',
        'database' => getenv('RAHKARAN_DB_NAME') ?: 'Rahkaran_sg3',
        'username' => getenv('RAHKARAN_DB_USER') ?: '',
        'password' => getenv('RAHKARAN_DB_PASSWORD') ?: '',
        'trust_server_certificate' => filter_var(getenv('RAHKARAN_DB_TRUST_CERT') ?: 'true', FILTER_VALIDATE_BOOLEAN),
    ],
];
