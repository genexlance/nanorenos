<?php
/**
 * Watermark settings admin UI and option handling.
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_Watermark_Settings
{
    public const OPTION_NAME = 'nr_watermark';
    public const MENU_SLUG = 'nr-watermark';

    public function init(): void
    {
        if (!is_admin()) {
            return;
        }
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_notices', [$this, 'maybe_render_gd_notice']);
    }

    public function register_menu(): void
    {
        add_submenu_page(
            'nr-nano-renos',
            esc_html__('Watermark', 'nano-renos'),
            esc_html__('Watermark', 'nano-renos'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'render_page']
        );
    }

    public function register_settings(): void
    {
        register_setting('nr_watermark_group', self::OPTION_NAME, [$this, 'sanitize']);
    }

    public function enqueue_assets(string $hook): void
    {
        if (strpos($hook, '_page_' . self::MENU_SLUG) === false) {
            return;
        }

        wp_enqueue_media();
        wp_enqueue_style(
            'nr-watermark-settings',
            NR_PLUGIN_URL . 'assets/css/nr-watermark-admin.css',
            [],
            NR_VERSION
        );
        wp_enqueue_script(
            'nr-watermark-settings',
            NR_PLUGIN_URL . 'assets/js/nr-watermark-admin.js',
            ['wp-util'],
            NR_VERSION,
            true
        );
        wp_localize_script(
            'nr-watermark-settings',
            'nrWatermarkSettings',
            [
                'choose' => esc_html__('Choose Watermark', 'nano-renos'),
                'update' => esc_html__('Use Image', 'nano-renos'),
                'clear' => esc_html__('Remove', 'nano-renos'),
            ]
        );
    }

    public function maybe_render_gd_notice(): void
    {
        if (!function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, '_page_' . self::MENU_SLUG) === false) {
            return;
        }
        if (nr_has_gd()) {
            return;
        }

        echo '<div class="notice notice-warning"><p>' . esc_html__('The PHP GD extension is not available. Watermarks will be skipped during image generation.', 'nano-renos') . '</p></div>';
    }

    public function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage watermarks.', 'nano-renos'));
        }

        $settings = self::get_settings();
        $positions = self::position_labels();
        $image_id = absint($settings['image_id']);
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'medium') : '';

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Watermark Settings', 'nano-renos') . '</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields('nr_watermark_group');

        echo '<table class="form-table" role="presentation">';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Enable watermark', 'nano-renos') . '</th>';
        echo '<td>';
        printf(
            '<label><input type="checkbox" name="%1$s[enabled]" value="1"%2$s> %3$s</label>',
            esc_attr(self::OPTION_NAME),
            checked(!empty($settings['enabled']), true, false),
            esc_html__('Apply the watermark to generated images.', 'nano-renos')
        );
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Watermark image', 'nano-renos') . '</th>';
        echo '<td>';
        printf(
            '<input type="hidden" id="nr-watermark-image-id" name="%1$s[image_id]" value="%2$d" />',
            esc_attr(self::OPTION_NAME),
            $image_id
        );
        echo '<div id="nr-watermark-preview" class="nr-watermark-preview">';
        if ($image_url) {
            printf('<img src="%1$s" alt="%2$s" />', esc_url($image_url), esc_attr__('Selected watermark', 'nano-renos'));
        }
        echo '</div>';
        echo '<button type="button" class="button" id="nr-watermark-choose">' . esc_html__('Select Image', 'nano-renos') . '</button> ';
        echo '<button type="button" class="button" id="nr-watermark-clear">' . esc_html__('Remove', 'nano-renos') . '</button>';
        echo '<p class="description">' . esc_html__('Use a PNG with transparency for best results.', 'nano-renos') . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Position', 'nano-renos') . '</th>';
        echo '<td>';
        printf('<select name="%1$s[position]">', esc_attr(self::OPTION_NAME));
        foreach ($positions as $value => $label) {
            printf('<option value="%1$s"%3$s>%2$s</option>', esc_attr($value), $label, selected($settings['position'], $value, false));
        }
        echo '</select>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Opacity', 'nano-renos') . '</th>';
        echo '<td>';
        printf(
            '<input type="number" name="%1$s[opacity]" value="%2$d" min="0" max="100" />',
            esc_attr(self::OPTION_NAME),
            intval($settings['opacity'])
        );
        echo '<p class="description">' . esc_html__('0 is invisible and 100 is fully opaque.', 'nano-renos') . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Scale (%)', 'nano-renos') . '</th>';
        echo '<td>';
        printf(
            '<input type="number" name="%1$s[scale]" value="%2$d" min="5" max="90" />',
            esc_attr(self::OPTION_NAME),
            intval($settings['scale'])
        );
        echo '<p class="description">' . esc_html__('Percentage of the base image width used for the watermark width.', 'nano-renos') . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Margin (px)', 'nano-renos') . '</th>';
        echo '<td>';
        printf(
            '<input type="number" name="%1$s[margin]" value="%2$d" min="0" max="200" />',
            esc_attr(self::OPTION_NAME),
            intval($settings['margin'])
        );
        echo '<p class="description">' . esc_html__('Applies padding from the selected edge.', 'nano-renos') . '</p>';
        echo '</td>';
        echo '</tr>';

        echo '</table>';
        submit_button();
        echo '</form>';
        echo '</div>';
    }

    public function sanitize($input): array
    {
        if (!is_array($input)) {
            $input = [];
        }
        $defaults = self::defaults();
        $stored = self::get_settings();

        $stored['enabled'] = empty($input['enabled']) ? 0 : 1;
        $stored['image_id'] = isset($input['image_id']) ? absint($input['image_id']) : 0;

        $positions = array_keys(self::position_labels());
        $stored['position'] = in_array($input['position'] ?? '', $positions, true) ? $input['position'] : $defaults['position'];

        $stored['opacity'] = self::clamp_int($input['opacity'] ?? $defaults['opacity'], 0, 100);
        $stored['scale'] = self::clamp_int($input['scale'] ?? $defaults['scale'], 5, 90);
        $stored['margin'] = self::clamp_int($input['margin'] ?? $defaults['margin'], 0, 200);

        return $stored;
    }

    public static function get_settings(): array
    {
        $stored = get_option(self::OPTION_NAME, []);
        if (!is_array($stored)) {
            $stored = [];
        }
        $settings = array_merge(self::defaults(), $stored);

        $settings['enabled'] = empty($settings['enabled']) ? 0 : 1;
        $settings['image_id'] = absint($settings['image_id']);
        $settings['position'] = array_key_exists($settings['position'], self::position_labels())
            ? $settings['position']
            : self::defaults()['position'];
        $settings['opacity'] = self::clamp_int($settings['opacity'], 0, 100);
        $settings['scale'] = self::clamp_int($settings['scale'], 5, 90);
        $settings['margin'] = self::clamp_int($settings['margin'], 0, 200);

        return $settings;
    }

    public static function defaults(): array
    {
        return [
            'enabled' => 0,
            'image_id' => 0,
            'position' => 'bottom-right',
            'opacity' => 60,
            'scale' => 25,
            'margin' => 24,
        ];
    }

    private static function position_labels(): array
    {
        return [
            'top-left' => esc_html__('Top Left', 'nano-renos'),
            'top-right' => esc_html__('Top Right', 'nano-renos'),
            'bottom-left' => esc_html__('Bottom Left', 'nano-renos'),
            'bottom-right' => esc_html__('Bottom Right', 'nano-renos'),
            'center' => esc_html__('Center', 'nano-renos'),
        ];
    }

    private static function clamp_int($value, int $min, int $max): int
    {
        $value = (int) $value;
        if ($value < $min) {
            return $min;
        }
        if ($value > $max) {
            return $max;
        }
        return $value;
    }
}
