<?php
/**
 * Plugin Name: Nano-Renos
 * Description: AI-powered renovation visualizations that respect the room’s structure while applying targeted upgrades.
 * Version: 0.1.0
 * Author: Genex Marketing Agency Ltd.
 * License: GPL-2.0-or-later
 * Text Domain: nano-renos
 */

if (!defined('ABSPATH')) {
    exit;
}

define('NR_VERSION', '0.1.0');
if (!defined('NR_PLUGIN_FILE')) {
    define('NR_PLUGIN_FILE', __FILE__);
}
if (!defined('NR_PLUGIN_DIR')) {
    define('NR_PLUGIN_DIR', plugin_dir_path(__FILE__));
}
if (!defined('NR_PLUGIN_URL')) {
    define('NR_PLUGIN_URL', plugin_dir_url(__FILE__));
}

require_once NR_PLUGIN_DIR . 'includes/class-nr-autoloader.php';

NR_Autoloader::init();
require_once NR_PLUGIN_DIR . 'includes/nr-watermark-helpers.php';

register_activation_hook(NR_PLUGIN_FILE, 'nr_activate_plugin');
register_deactivation_hook(NR_PLUGIN_FILE, 'nr_deactivate_plugin');

function nr_activate_plugin(bool $network_wide): void
{
    if ($network_wide && is_multisite()) {
        foreach (get_sites(['fields' => 'ids']) as $blog_id) {
            switch_to_blog($blog_id);
            NR_Plugin::activate();
            restore_current_blog();
        }
    } else {
        NR_Plugin::activate();
    }
}

function nr_deactivate_plugin(bool $network_wide): void
{
    if ($network_wide && is_multisite()) {
        foreach (get_sites(['fields' => 'ids']) as $blog_id) {
            switch_to_blog($blog_id);
            NR_Plugin::deactivate();
            restore_current_blog();
        }
    } else {
        NR_Plugin::deactivate();
    }
}

function nr_run_plugin(): void
{
    $plugin = new NR_Plugin();
    $plugin->init();
}
add_action('plugins_loaded', 'nr_run_plugin');
