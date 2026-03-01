<?php
/**
 * Material definitions (dimensions, styles, and type taxonomy).
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_Materials
{
    private $meta_fields = [
        'dimensions' => '_nr_dimensions',
        'styles' => '_nr_styles',
    ];
    private $taxonomy = 'nr_material_type';

    public function register(): void
    {
        $labels = [
            'name' => esc_html__('Materials', 'nano-renos'),
            'singular_name' => esc_html__('Material', 'nano-renos'),
            'add_new_item' => esc_html__('Add New Material', 'nano-renos'),
            'edit_item' => esc_html__('Edit Material', 'nano-renos'),
            'new_item' => esc_html__('New Material', 'nano-renos'),
            'view_item' => esc_html__('View Material', 'nano-renos'),
            'search_items' => esc_html__('Search Materials', 'nano-renos'),
        ];

        register_post_type('nr_material', [
            'labels' => $labels,
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => false,
            'supports' => ['title'],
            'capability_type' => 'post',
            'taxonomies' => [$this->taxonomy],
        ]);
    }

    public function register_taxonomy(): void
    {
        $labels = [
            'name' => esc_html__('Material Types', 'nano-renos'),
            'singular_name' => esc_html__('Material Type', 'nano-renos'),
            'search_items' => esc_html__('Search Material Types', 'nano-renos'),
            'popular_items' => esc_html__('Popular Material Types', 'nano-renos'),
            'all_items' => esc_html__('All Material Types', 'nano-renos'),
            'edit_item' => esc_html__('Edit Material Type', 'nano-renos'),
            'update_item' => esc_html__('Update Material Type', 'nano-renos'),
            'add_new_item' => esc_html__('Add New Material Type', 'nano-renos'),
            'new_item_name' => esc_html__('New Material Type', 'nano-renos'),
            'menu_name' => esc_html__('Material Types', 'nano-renos'),
        ];

        register_taxonomy(
            $this->taxonomy,
            ['nr_material'],
            [
                'labels' => $labels,
                'public' => false,
                'show_ui' => true,
                'show_tagcloud' => false,
                'hierarchical' => false,
                'show_admin_column' => true,
            ]
        );
    }

    public function register_meta_boxes(): void
    {
        add_meta_box(
            'nr_material_details',
            esc_html__('Material Details', 'nano-renos'),
            [$this, 'render_meta_box'],
            'nr_material',
            'normal',
            'default'
        );
    }

    public function render_meta_box(WP_Post $post): void
    {
        wp_nonce_field('nr_save_material', 'nr_material_nonce');
        $values = $this->get_meta_values($post->ID);
        echo '<p><label for="nr_dimensions">' . esc_html__('Dimensions (one per line)', 'nano-renos') . '</label>';
        echo '<textarea id="nr_dimensions" name="nr_dimensions" class="widefat" rows="6" placeholder="6 in x 48 in plank\n2 cm slab">' . esc_textarea($values['dimensions']) . '</textarea></p>';

        echo '<p><label for="nr_styles">' . esc_html__('Style descriptors (optional, one per line)', 'nano-renos') . '</label>';
        echo '<textarea id="nr_styles" name="nr_styles" class="widefat" rows="4" placeholder="Matte white shaker\nSmoked walnut">' . esc_textarea($values['styles']) . '</textarea></p>';

        echo '<p class="description">' . esc_html__('Assign one or more Material Types in the sidebar (e.g., flooring, counters, siding).', 'nano-renos') . '</p>';
    }

    public function save_post(int $post_id, WP_Post $post): void
    {
        if ($post->post_type !== 'nr_material') {
            return;
        }
        if (!isset($_POST['nr_material_nonce']) || !wp_verify_nonce($_POST['nr_material_nonce'], 'nr_save_material')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $dimensions = isset($_POST['nr_dimensions']) ? wp_kses_post($_POST['nr_dimensions']) : '';
        $styles = isset($_POST['nr_styles']) ? wp_kses_post($_POST['nr_styles']) : '';
        $this->update_meta($post_id, 'dimensions', $dimensions);
        $this->update_meta($post_id, 'styles', $styles);
    }

    private function update_meta(int $post_id, string $key, string $value): void
    {
        $meta_key = $this->meta_fields[$key];
        $clean = trim((string) $value);
        if ($clean === '') {
            delete_post_meta($post_id, $meta_key);
            return;
        }
        update_post_meta($post_id, $meta_key, $clean);
    }

    private function get_meta_values(int $post_id): array
    {
        $values = [];
        foreach ($this->meta_fields as $key => $meta_key) {
            $values[$key] = get_post_meta($post_id, $meta_key, true) ?: '';
        }
        return $values;
    }

    public function get_materials(): array
    {
        $query = new WP_Query([
            'post_type' => 'nr_material',
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC',
            'posts_per_page' => -1,
        ]);
        $items = [];
        foreach ($query->posts as $post) {
            $items[] = $this->format_material($post);
        }
        wp_reset_postdata();
        return $items;
    }

    public function format_material(WP_Post $post): array
    {
        $meta = $this->get_meta_values($post->ID);
        $terms = get_the_terms($post, $this->taxonomy);
        return [
            'id' => (string) $post->ID,
            'name' => get_the_title($post),
            'dimensions' => $this->split_lines($meta['dimensions']),
            'styles' => $this->split_lines($meta['styles']),
            'types' => $this->format_terms($terms),
        ];
    }

    public function get_material(int $id): ?array
    {
        $post = get_post($id);
        if (!$post || $post->post_type !== 'nr_material') {
            return null;
        }
        return $this->format_material($post);
    }

    public function get_material_types(): array
    {
        $terms = get_terms([
            'taxonomy' => $this->taxonomy,
            'hide_empty' => false,
        ]);
        if (is_wp_error($terms)) {
            return [];
        }
        $items = [];
        foreach ($terms as $term) {
            $items[] = [
                'id' => (string) $term->term_id,
                'slug' => $term->slug,
                'name' => $term->name,
            ];
        }
        return $items;
    }

    private function split_lines(string $value): array
    {
        if ($value === '') {
            return [];
        }
        $lines = preg_split('/\r?\n/', $value);
        $clean = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '') {
                $clean[] = sanitize_text_field($trimmed);
            }
        }
        return $clean;
    }

    private function format_terms($terms): array
    {
        if (empty($terms) || is_wp_error($terms)) {
            return [];
        }
        $formatted = [];
        foreach ($terms as $term) {
            $formatted[] = [
                'id' => (string) $term->term_id,
                'slug' => $term->slug,
                'name' => $term->name,
            ];
        }
        return $formatted;
    }
}
