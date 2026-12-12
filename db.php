<?php
// Read DATABASE_URL: first from the server environment (Render), otherwise from .env (XAMPP)
$url = getenv('DATABASE_URL');
if (!$url && file_exists(__DIR__ . '/.env')) {
    foreach (file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with($line, 'DATABASE_URL=')) {
            $url = trim(substr($line, strlen('DATABASE_URL=')));
        }
    }
}
if (!$url) {
    http_response_code(500);
    die(json_encode(['error' => 'DATABASE_URL is not set']));
}

// Split the URL into its parts (host, user, password, database name)
$parts = parse_url($url);
parse_str($parts['query'] ?? '', $params);

$dsn = sprintf(
    'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
    $parts['host'],
    $parts['port'] ?? 5432,
    ltrim($parts['path'], '/'),
    $params['sslmode'] ?? 'require'
);

// Old libpq in XAMPP doesn't send SNI, so pass the endpoint ID inside the password.
// The endpoint ID is the first part of the host, without the "-pooler" suffix.
$endpointId = preg_replace('/-pooler$/', '', explode('.', $parts['host'])[0]);
$dbPassword = 'endpoint=' . $endpointId . '$' . urldecode($parts['pass']);

// Connect to the database
try {
    $dbc = new PDO($dsn, urldecode($parts['user']), $dbPassword, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // throw errors as exceptions
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // rows come back as associative arrays
        PDO::ATTR_EMULATE_PREPARES   => false,                   // use real prepared statements
    ]);
} catch (PDOException $e) {
    error_log('DB error: ' . $e->getMessage());   // details go to the log, not the browser
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed']));
}