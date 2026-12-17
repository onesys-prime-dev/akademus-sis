<?php

/**
 * Worktree-local PHPUnit bootstrap.
 *
 * This worktree's `vendor/` is a symlink back to the main checkout's
 * `vendor/` directory (shared, not reinstalled per worktree). Composer's
 * generated autoloader computes `$baseDir` from the *resolved* (symlink-
 * followed) location of vendor/composer/ClassLoader.php, which is always
 * the main checkout — so both the optimized classmap and the PSR-4
 * fallback for the `App\` and `Config\` namespaces resolve to the main
 * checkout's `app/` files, never this worktree's, no matter what's
 * edited here.
 *
 * Fix: prepend an autoloader that resolves `App\`/`Config\` classes
 * against *this* worktree's own `app/` directory (computed from this
 * file's own, unsymlinked, location) before composer's loader ever runs.
 * Once a class is defined this way, composer's own autoloader is never
 * consulted for it again.
 */
spl_autoload_register(static function (string $class): void {
    $map = [
        'Config\\' => __DIR__ . '/../app/Config/',
        'App\\'    => __DIR__ . '/../app/',
    ];

    foreach ($map as $prefix => $dir) {
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            $relative = substr($class, strlen($prefix));
            $file     = $dir . str_replace('\\', '/', $relative) . '.php';

            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
}, true, true);

require __DIR__ . '/../vendor/codeigniter4/framework/system/Test/bootstrap.php';
