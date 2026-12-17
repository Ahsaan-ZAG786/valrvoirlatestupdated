<?php

$missing = [];
$required = ['APP_URL', 'APP_KEY', 'CUSTOMER_INDEX_KEY', 'BLOB_READ_WRITE_TOKEN', 'MAIL_HOST', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS'];
if (!getenv('DB_URL')) {
    $required = array_merge($required, ['DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD']);
} else {
    $parts = parse_url(getenv('DB_URL'));
    if (!$parts || empty($parts['host']) || empty($parts['user']) || empty($parts['pass']) || empty(trim($parts['path'] ?? '', '/'))) {
        fwrite(STDERR, "Invalid database connection settings.\n");
        exit(1);
    }
    parse_str($parts['query'] ?? '', $options);
    if (getenv('DB_CONNECTION') === 'pgsql' && !in_array($options['sslmode'] ?? 'require', ['require', 'verify-ca', 'verify-full'], true)) {
        fwrite(STDERR, "PostgreSQL requires TLS.\n");
        exit(1);
    }
}
foreach ($required as $key) {
    if (!strlen((string) getenv($key))) {
        $missing[] = $key;
    }
}
if ($missing) {
    fwrite(STDERR, 'Missing settings: '.implode(', ', $missing).PHP_EOL);
    exit(1);
}
$key = getenv('APP_KEY');
if (str_starts_with($key, 'base64:')) {
    $key = base64_decode(substr($key, 7), true);
}
if (strlen((string) $key) !== 32 || strlen(getenv('CUSTOMER_INDEX_KEY')) < 32
    || !preg_match('~^https://[a-z0-9.-]+$~iD', getenv('APP_URL'))
    || str_contains((string) getenv('TRUSTED_PROXIES'), '*')) {
    fwrite(STDERR, "Invalid production key, URL or proxy configuration.\n");
    exit(1);
}
