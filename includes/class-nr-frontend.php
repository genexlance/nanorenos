<?php
/**
 * Frontend asset loading, shortcode, and block registration.
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_Frontend
{
    private $settings;
    private $presets;
    private $materials;

    public function __construct(NR_Settings $settings, NR_Presets $presets, NR_Materials $materials)
    {
        $this->settings = $settings;
        $this->presets = $presets;
        $this->materials = $materials;
    }

    public function init(): void
    {
        add_action('init', [$this, 'register_block']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_public_assets']);
        add_action('enqueue_block_editor_assets', [$this, 'enqueue_editor_assets']);
        add_shortcode('nano_renos', [$this, 'render_shortcode']);
    }

    private function register_asset_handles(): void
    {
        if (!wp_style_is('nr-frontend', 'registered')) {
            wp_register_style('nr-frontend', NR_PLUGIN_URL . 'assets/css/nr-frontend.css', [], NR_VERSION);
        }
        if (!wp_script_is('nr-frontend', 'registered')) {
            wp_register_script('nr-frontend', NR_PLUGIN_URL . 'assets/js/nr-frontend.js', [], NR_VERSION, true);
            wp_localize_script('nr-frontend', 'nrFrontendConfig', $this->frontend_config());
        }
    }

    public function enqueue_public_assets(): void
    {
        $this->register_asset_handles();
    }

    public function enqueue_editor_assets(): void
    {
        $this->register_asset_handles();
        wp_enqueue_style('nr-frontend');
        wp_enqueue_script('nr-frontend');
    }

    public function enqueue_assets(): void
    {
        $this->register_asset_handles();
        wp_enqueue_style('nr-frontend');
        wp_enqueue_script('nr-frontend');
    }

    public function render_shortcode($atts = [], $content = ''): string
    {
        $this->enqueue_assets();
        $instance_id = wp_unique_id('nr-app-');
        return '<div id="' . esc_attr($instance_id) . '" class="nr-app" data-nr-instance="' . esc_attr($instance_id) . '"></div>';
    }

    public function register_block(): void
    {
        if (!function_exists('register_block_type')) {
            return;
        }
        $this->register_asset_handles();
        register_block_type('nano-renos/designer', [
            'render_callback' => [$this, 'render_block'],
            'style' => 'nr-frontend',
            'editor_script' => 'nr-frontend',
            'editor_style' => 'nr-frontend',
        ]);
    }

    public function render_block($attributes = [], $content = ''): string
    {
        return $this->render_shortcode();
    }

    private function frontend_config(): array
    {
        $settings = $this->settings->get_all();
        $presets = $this->presets->get_presets();
        $materials = $this->materials->get_materials();
        return [
            'restUrl' => esc_url_raw(rest_url('nano-renos/v1/')),
            'restNonce' => wp_create_nonce('wp_rest'),
            'maxUploadBytes' => 10 * 1024 * 1024,
            'allowedMimeTypes' => ['image/jpeg', 'image/png', 'image/webp'],
            'minDimensions' => ['width' => 800, 'height' => 600],
            'maxDimensions' => 4000,
            'presets' => $presets,
            'materials' => $materials,
            'materialTypes' => $this->materials->get_material_types(),
            'maxInspirationImages' => 3,
            'strings' => [
                'uploadPrompt' => __('Upload your room photo', 'nano-renos'),
                'selectPrompt' => __('Define your renovation vision', 'nano-renos'),
                'generateAction' => __('Generate Renovation', 'nano-renos'),
                'iterateAction' => __('Iterate on Result', 'nano-renos'),
                'processing' => __('Generating preview...', 'nano-renos'),
                'errorGeneric' => __('Something went wrong. Please try again.', 'nano-renos'),
                'rateLimited' => __('Too many requests. Please wait a moment before trying again.', 'nano-renos'),
                'iterationReady' => __('Result ready — refine it with new instructions or inspiration images.', 'nano-renos'),
                'iterationUsingResult' => __('Using the generated image as the base for refinement.', 'nano-renos'),
                'iterationRevert' => __('Revert to original room image', 'nano-renos'),
                'startOver' => __('Start Over', 'nano-renos'),
            ],
            'features' => [
                'useImagesApi' => (bool) $settings['use_images_api'],
            ],
        ];
    }
}
