<?php

declare(strict_types=1);

/**
 * Mimics non-Composer TER autoload: only Libraries/firebase/php-jwt, no Composer vendor.
 */
$src = dirname(__DIR__, 3) . '/Libraries/firebase/php-jwt/src';

spl_autoload_register(static function (string $class) use ($src): void {
    $prefix = 'Firebase\\JWT\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = $src . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$token = Firebase\JWT\JWT::encode(['uid' => 1], 'secret', 'HS512');
$payload = Firebase\JWT\JWT::decode($token, new Firebase\JWT\Key('secret', 'HS512'));
echo (string)$payload->uid;
