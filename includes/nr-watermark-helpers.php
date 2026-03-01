<?php
/**
 * Shared helper functions for watermark support.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('nr_has_gd')) {
    function nr_has_gd(): bool
    {
        return extension_loaded('gd') && function_exists('gd_info') && function_exists('imagecreatetruecolor');
    }
}
