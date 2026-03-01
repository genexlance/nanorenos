<?php
/**
 * Simple autoloader for Nano-Renos classes.
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_Autoloader
{
    public static function init(): void
    {
        spl_autoload_register([__CLASS__, 'autoload']);
    }

    public static function autoload(string $class): void
    {
        if (strpos($class, 'NR_') !== 0) {
            return;
        }
        $filename = strtolower(str_replace('_', '-', $class));
        $file = NR_PLUGIN_DIR . 'includes/class-' . $filename . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
}
