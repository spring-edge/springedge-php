<?php
// For projects without Composer (e.g. a WordPress plugin): require this file once.
spl_autoload_register(function ($class) {
    $prefix = 'SpringEdge\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
