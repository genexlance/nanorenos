<?php
/**
 * Core plugin bootstrapper.
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_Plugin
{
    private $settings;
    private $presets;
    private $materials;
    private $rest;
    private $frontend;
    private $watermark_settings;

    public function init(): void
    {
        $this->settings = new NR_Settings();
        $this->presets = new NR_Presets();
        $this->materials = new NR_Materials();
        $this->watermark_settings = new NR_Watermark_Settings();
        $this->frontend = new NR_Frontend($this->settings, $this->presets, $this->materials);
        $this->rest = new NR_REST_Controller($this->settings, $this->presets, $this->materials);

        if (is_admin()) {
            add_action('admin_menu', [$this, 'register_admin_menu']);
            add_action('admin_menu', [$this->settings, 'register_menu']);
            add_action('add_meta_boxes', [$this->presets, 'register_meta_boxes']);
            add_action('save_post', [$this->presets, 'save_post'], 10, 2);
            add_filter('manage_nr_design_posts_columns', [$this->presets, 'admin_columns']);
            add_action('manage_nr_design_posts_custom_column', [$this->presets, 'render_admin_columns'], 10, 2);
            add_action('add_meta_boxes', [$this->materials, 'register_meta_boxes']);
            add_action('save_post', [$this->materials, 'save_post'], 10, 2);
            add_filter('plugin_action_links_' . plugin_basename(NR_PLUGIN_FILE), [$this, 'settings_link']);
            $this->watermark_settings->init();
        }

        add_action('init', [$this->presets, 'register']);
        add_action('init', [$this->materials, 'register']);
        add_action('init', [$this->materials, 'register_taxonomy']);
        add_action('rest_api_init', [$this->rest, 'register_routes']);

        $this->settings->init();
        $this->frontend->init();
    }

    public function register_admin_menu(): void
    {
        add_menu_page(
            esc_html__('Nano-Renos', 'nano-renos'),
            esc_html__('Nano-Renos', 'nano-renos'),
            'manage_options',
            'nr-nano-renos',
            [$this, 'render_dashboard'],
            'dashicons-art',
            25
        );

        add_submenu_page(
            'nr-nano-renos',
            esc_html__('Dashboard', 'nano-renos'),
            esc_html__('Dashboard', 'nano-renos'),
            'manage_options',
            'nr-nano-renos',
            [$this, 'render_dashboard']
        );

        add_submenu_page(
            'nr-nano-renos',
            esc_html__('Renovation Presets', 'nano-renos'),
            esc_html__('Renovation Presets', 'nano-renos'),
            'edit_posts',
            'edit.php?post_type=nr_design'
        );

        add_submenu_page(
            'nr-nano-renos',
            esc_html__('Material Library', 'nano-renos'),
            esc_html__('Material Library', 'nano-renos'),
            'edit_posts',
            'edit.php?post_type=nr_material'
        );
    }

    public function render_dashboard(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'nano-renos'));
        }

        $settings_url = admin_url('admin.php?page=nr-settings');
        $presets_url = admin_url('edit.php?post_type=nr_design');
        $materials_url = admin_url('edit.php?post_type=nr_material');

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Nano-Renos Dashboard', 'nano-renos') . '</h1>';
        echo '<p>' . esc_html__('Quick links to configure AI-powered renovation workflows and manage reference data.', 'nano-renos') . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url($presets_url) . '">' . esc_html__('Manage Renovation Presets', 'nano-renos') . '</a> ';
        echo '<a class="button" href="' . esc_url($materials_url) . '">' . esc_html__('Manage Material Library', 'nano-renos') . '</a> ';
        echo '<a class="button" href="' . esc_url($settings_url) . '">' . esc_html__('Open Settings', 'nano-renos') . '</a></p>';
        echo '<h2>' . esc_html__('Getting Started', 'nano-renos') . '</h2>';
        echo '<ol>';
        echo '<li>' . esc_html__('Add presets for common renovation scenarios under Renovation Presets.', 'nano-renos') . '</li>';
        echo '<li>' . esc_html__('Define material types, specifications, and styles in the Material Library.', 'nano-renos') . '</li>';
        echo '<li>' . esc_html__('Configure your Google Gemini API credentials under Settings.', 'nano-renos') . '</li>';
        echo '<li>' . esc_html__('Insert the Nano-Renos block or shortcode into a page.', 'nano-renos') . '</li>';
        echo '</ol>';
        echo '</div>';
    }

    public function settings_link(array $links): array
    {
        $url = admin_url('admin.php?page=nr-settings');
        $links[] = '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'nano-renos') . '</a>';
        return $links;
    }

    public static function activate(): void
    {
        (new NR_Presets())->register();
        $materials = new NR_Materials();
        $materials->register();
        $materials->register_taxonomy();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }
}
