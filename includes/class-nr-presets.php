<?php
/**
 * Renovation preset post type & metadata management.
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_Presets
{
    private $meta_fields = [
        'dimension' => '_nr_dimension',
        'style' => '_nr_style',
        'scope' => '_nr_scope',
    ];

    public function register(): void
    {
        $labels = [
            'name' => esc_html__('Renovation Presets', 'nano-renos'),
            'singular_name' => esc_html__('Renovation Preset', 'nano-renos'),
            'add_new' => esc_html__('Add New Preset', 'nano-renos'),
            'add_new_item' => esc_html__('Add New Renovation Preset', 'nano-renos'),
            'edit_item' => esc_html__('Edit Renovation Preset', 'nano-renos'),
            'new_item' => esc_html__('New Renovation Preset', 'nano-renos'),
            'view_item' => esc_html__('View Renovation Preset', 'nano-renos'),
            'search_items' => esc_html__('Search Renovation Presets', 'nano-renos'),
            'not_found' => esc_html__('No renovation presets found.', 'nano-renos'),
            'menu_name' => esc_html__('Renovation Presets', 'nano-renos'),
        ];

        $args = [
            'labels' => $labels,
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => false,
            'supports' => ['title', 'editor', 'thumbnail'],
            'capability_type' => 'post',
        ];

        register_post_type('nr_design', $args);
    }

    public function register_meta_boxes(): void
    {
        add_meta_box(
            'nr_design_details',
            esc_html__('Renovation Details', 'nano-renos'),
            [$this, 'render_meta_box'],
            'nr_design',
            'normal',
            'high'
        );
    }

    public function render_meta_box(WP_Post $post): void
    {
        wp_nonce_field('nr_save_preset', 'nr_preset_nonce');
        $values = $this->get_meta_values($post->ID);

        echo '<p><label for="nr_scope">' . esc_html__('Areas to update (e.g., cabinets, flooring, backsplash)', 'nano-renos') . '</label> ';
        echo '<input type="text" id="nr_scope" name="nr_scope" class="widefat" value="' . esc_attr($values['scope']) . '" placeholder="' . esc_attr__('List the surfaces this preset is allowed to change.', 'nano-renos') . '"/></p>';

        echo '<p><label for="nr_dimension">' . esc_html__('Material dimensions (optional)', 'nano-renos') . '</label> ';
        echo '<input type="text" id="nr_dimension" name="nr_dimension" class="widefat" value="' . esc_attr($values['dimension']) . '" placeholder="' . esc_attr__('e.g., 4 in x 12 in tile, 2 cm quartz slab', 'nano-renos') . '"/></p>';

        echo '<p><label for="nr_style">' . esc_html__('Style notes', 'nano-renos') . '</label> ';
        echo '<input type="text" id="nr_style" name="nr_style" class="widefat" value="' . esc_attr($values['style']) . '" placeholder="' . esc_attr__('e.g., Warm oak with matte finish', 'nano-renos') . '"/></p>';

        echo '<p class="description">' . esc_html__('Use the editor for a detailed design brief. Add a featured image to show the hero inspiration.', 'nano-renos') . '</p>';
    }

    public function save_post(int $post_id, WP_Post $post): void
    {
        if ($post->post_type !== 'nr_design') {
            return;
        }
        if (!isset($_POST['nr_preset_nonce']) || !wp_verify_nonce($_POST['nr_preset_nonce'], 'nr_save_preset')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $updates = [
            'dimension' => isset($_POST['nr_dimension']) ? sanitize_text_field($_POST['nr_dimension']) : '',
            'style' => isset($_POST['nr_style']) ? sanitize_text_field($_POST['nr_style']) : '',
            'scope' => isset($_POST['nr_scope']) ? sanitize_text_field($_POST['nr_scope']) : '',
        ];

        foreach ($updates as $key => $value) {
            $meta_key = $this->meta_fields[$key];
            if ($value === '') {
                delete_post_meta($post_id, $meta_key);
            } else {
                update_post_meta($post_id, $meta_key, $value);
            }
        }
    }

    private function get_meta_values(int $post_id): array
    {
        $values = [];
        foreach ($this->meta_fields as $key => $meta_key) {
            $values[$key] = get_post_meta($post_id, $meta_key, true) ?: '';
        }
        return $values;
    }

    public function admin_columns(array $columns): array
    {
        $columns['nr_scope'] = esc_html__('Focus', 'nano-renos');
        $columns['nr_style'] = esc_html__('Style', 'nano-renos');
        return $columns;
    }

    public function render_admin_columns(string $column, int $post_id): void
    {
        switch ($column) {
            case 'nr_scope':
                echo esc_html(get_post_meta($post_id, $this->meta_fields['scope'], true));
                break;
            case 'nr_style':
                echo esc_html(get_post_meta($post_id, $this->meta_fields['style'], true));
                break;
        }
    }

    public function get_presets(): array
    {
        $query = new WP_Query([
            'post_type' => 'nr_design',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
        $items = [];
        foreach ($query->posts as $post) {
            $items[] = $this->format_preset($post);
        }
        wp_reset_postdata();
        return $items;
    }

    public function format_preset(WP_Post $post): array
    {
        $meta = $this->get_meta_values($post->ID);
        $thumbnail = get_the_post_thumbnail_url($post, 'medium');
        return [
            'id' => (string) $post->ID,
            'title' => get_the_title($post),
            'description' => wp_strip_all_tags($post->post_content),
            'dimension' => $meta['dimension'],
            'style' => $meta['style'],
            'scope' => $meta['scope'],
            'thumbnail' => $thumbnail ?: '',
        ];
    }

    public function get_preset($id): ?array
    {
        $post = get_post((int) $id);
        if (!$post || $post->post_type !== 'nr_design') {
            return null;
        }
        return $this->format_preset($post);
    }
}
