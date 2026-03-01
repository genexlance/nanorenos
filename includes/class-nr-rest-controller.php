<?php
/**
 * REST API endpoints for Nano-Renos.
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_REST_Controller extends WP_REST_Controller
{
    protected $namespace = 'nano-renos/v1';
    private $settings;
    private $presets;
    private $materials;
    private $gemini;
    private $rate_limiter;

    public function __construct(NR_Settings $settings, NR_Presets $presets, NR_Materials $materials)
    {
        $this->settings = $settings;
        $this->presets = $presets;
        $this->materials = $materials;
        $this->gemini = new NR_Gemini_Client($settings);
        $this->rate_limiter = new NR_Rate_Limiter();
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/presets', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => [$this, 'verify_nonce'],
            'callback' => [$this, 'list_presets'],
        ]);

        register_rest_route($this->namespace, '/process', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => [$this, 'verify_nonce'],
            'callback' => [$this, 'process_request'],
            'args' => [
                'sample' => ['required' => true],
            ],
        ]);
    }

    public function verify_nonce(): bool
    {
        $nonce = null;
        if (!empty($_SERVER['HTTP_X_WP_NONCE'])) {
            $nonce = $_SERVER['HTTP_X_WP_NONCE'];
        } elseif (isset($_REQUEST['_wpnonce'])) {
            $nonce = $_REQUEST['_wpnonce'];
        }
        if (!$nonce) {
            return false;
        }
        return (bool) wp_verify_nonce($nonce, 'wp_rest');
    }

    public function list_presets(WP_REST_Request $request)
    {
        return rest_ensure_response([
            'presets' => $this->presets->get_presets(),
            'materials' => $this->materials->get_materials(),
            'materialTypes' => $this->materials->get_material_types(),
        ]);
    }

    public function process_request(WP_REST_Request $request)
    {
        $rate_limit = (int) $this->settings->get('rate_limit_rpm', 10);
        $identifier = $this->get_rate_identifier($request);
        if (!$this->rate_limiter->allow($identifier, $rate_limit)) {
            return new WP_REST_Response(['message' => __('Slow down - please wait a few seconds and try again.', 'nano-renos')], 429);
        }

        $sample_param = $request->get_param('sample');
        $sample = is_string($sample_param) ? json_decode($sample_param, true) : $sample_param;

        if (!is_array($sample) || empty($sample)) {
            return new WP_REST_Response(['message' => __('Invalid or missing renovation selection.', 'nano-renos')], 400);
        }

        $files = $request->get_file_params();
        $room_file = $files['roomImage'] ?? null;
        if (is_array($room_file) && isset($room_file['tmp_name']) && is_array($room_file['tmp_name'])) {
            $room_file = [
                'tmp_name' => $room_file['tmp_name'][0] ?? '',
                'name' => $room_file['name'][0] ?? '',
                'type' => $room_file['type'][0] ?? '',
                'size' => $room_file['size'][0] ?? 0,
                'error' => $room_file['error'][0] ?? 0,
            ];
        }
        if (!$room_file) {
            return new WP_REST_Response(['message' => __('Room image is required.', 'nano-renos')], 400);
        }

        $validation = $this->validate_room_image($room_file);
        if (is_wp_error($validation)) {
            return new WP_REST_Response(['message' => $validation->get_error_message()], 400);
        }

        $room_encoded = $this->encode_file($room_file);
        if (!empty($validation['mime'])) {
            $room_encoded['mime'] = $validation['mime'];
        }
        $inspirations = $this->prepare_inspiration_images($files['inspirationImages'] ?? null);
        if (is_wp_error($inspirations)) {
            return new WP_REST_Response(['message' => $inspirations->get_error_message()], 400);
        }

        $iteration_param = $request->get_param('iteration');
        $iteration = is_string($iteration_param) ? json_decode($iteration_param, true) : (is_array($iteration_param) ? $iteration_param : []);

        $result = $this->gemini->render_renovation(
            $room_encoded,
            $this->normalize_sample($sample),
            $inspirations,
            $this->normalize_iteration($iteration),
            (int) $validation['width'],
            (int) $validation['height']
        );

        if (!empty($result['error'])) {
            return new WP_REST_Response(['message' => $result['error']], 500);
        }

        $storage = $this->persist_result($result);
        $response = [
            'original_width' => (int) $validation['width'],
            'original_height' => (int) $validation['height'],
            'inspiration_count' => count($inspirations),
        ];
        if (!empty($storage['url'])) {
            $response['processed_url'] = $storage['url'];
        }
        if (!empty($result['base64'])) {
            $response['processed_base64'] = 'data:' . ($result['mime_type'] ?? 'image/png') . ';base64,' . $result['base64'];
        }
        if (!empty($storage['attachment_id'])) {
            $response['attachment_id'] = $storage['attachment_id'];
        }
        return rest_ensure_response($response);
    }

    private function get_rate_identifier(WP_REST_Request $request): string
    {
        if (is_user_logged_in()) {
            return 'user_' . get_current_user_id();
        }
        $ip = $request->get_header('X-Forwarded-For');
        if ($ip) {
            $ip = explode(',', $ip)[0];
        }
        if (!$ip) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'anon';
        }
        return 'ip_' . sanitize_key($ip);
    }

    private function validate_room_image(array $file)
    {
        if (empty($file['tmp_name']) || !file_exists($file['tmp_name'])) {
            return new WP_Error('nr_room_missing', __('Missing room image upload.', 'nano-renos'));
        }
        if ($file['size'] > 10 * 1024 * 1024) {
            return new WP_Error('nr_room_size', __('Room image exceeds 10MB limit.', 'nano-renos'));
        }
        $info = getimagesize($file['tmp_name']);
        if (!$info) {
            return new WP_Error('nr_room_invalid', __('Unable to read room image metadata.', 'nano-renos'));
        }
        $mime = $info['mime'] ?? '';
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $allowed, true)) {
            return new WP_Error('nr_room_type', __('Unsupported room image format.', 'nano-renos'));
        }
        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        $meets_primary = ($width >= 800 && $height >= 600);
        $meets_rotated = ($width >= 600 && $height >= 800);
        if (!$meets_primary && !$meets_rotated) {
            return new WP_Error(
                'nr_room_dimensions',
                sprintf(
                    /* translators: 1: detected image width, 2: detected image height */
                    __('Room image must be at least 800px on the longer side and 600px on the shorter side. Detected size: %1$dx%2$d.', 'nano-renos'),
                    $width,
                    $height
                )
            );
        }
        if ($width > 4000 || $height > 4000) {
            return new WP_Error('nr_room_dimensions_max', __('Room image must be 4000px or smaller on each edge.', 'nano-renos'));
        }
        return ['width' => $width, 'height' => $height, 'mime' => $mime];
    }

    private function normalize_sample(array $sample): array
    {
        $normalized = [
            'id' => sanitize_text_field($sample['id'] ?? ''),
            'name' => sanitize_text_field($sample['name'] ?? ''),
            'prompt' => sanitize_textarea_field($sample['prompt'] ?? ''),
            'material_id' => sanitize_text_field($sample['materialId'] ?? ''),
            'material_name' => sanitize_text_field($sample['materialName'] ?? ''),
            'dimension' => sanitize_text_field($sample['dimension'] ?? ''),
            'style' => sanitize_text_field($sample['style'] ?? ''),
            'scope' => sanitize_text_field($sample['scope'] ?? ''),
            'material_types' => [],
        ];
        if (!empty($sample['materialTypes']) && is_array($sample['materialTypes'])) {
            foreach ($sample['materialTypes'] as $type) {
                $normalized['material_types'][] = sanitize_text_field($type);
            }
        }
        $normalized['material_types'] = array_values(array_unique(array_filter($normalized['material_types'])));
        if (!empty($normalized['id']) && is_numeric($normalized['id'])) {
            $preset = $this->presets->get_preset((int) $normalized['id']);
            if ($preset) {
                $normalized['name'] = $preset['title'];
                if (!empty($preset['dimension'])) {
                    $normalized['dimension'] = $preset['dimension'];
                }
                if (!empty($preset['style'])) {
                    $normalized['style'] = $preset['style'];
                }
                if (!empty($preset['description'])) {
                    $normalized['prompt'] .= ' ' . $preset['description'];
                }
                if (!empty($preset['scope'])) {
                    $normalized['scope'] = $preset['scope'];
                }
            }
        }
        if (!empty($normalized['material_id']) && empty($normalized['material_name'])) {
            $material = $this->materials->get_material((int) $normalized['material_id']);
            if ($material) {
                $normalized['material_name'] = $material['name'];
                if (empty($normalized['dimension']) && !empty($material['dimensions'])) {
                    $normalized['dimension'] = implode(', ', $material['dimensions']);
                }
                if (empty($normalized['style']) && !empty($material['styles'])) {
                    $normalized['style'] = implode(', ', $material['styles']);
                }
                if (empty($normalized['material_types']) && !empty($material['types'])) {
                    $normalized['material_types'] = wp_list_pluck($material['types'], 'name');
                }
            }
        }
        $normalized['scope'] = trim($normalized['scope']);
        $normalized['prompt'] = trim($normalized['prompt']);
        return $normalized;
    }

    private function normalize_iteration(array $iteration = []): array
    {
        $stage = sanitize_text_field($iteration['stage'] ?? 'initial');
        if (!in_array($stage, ['initial', 'refine'], true)) {
            $stage = 'initial';
        }
        $extra = sanitize_textarea_field($iteration['extraPrompt'] ?? '');
        if (function_exists('mb_substr')) {
            $extra = mb_substr($extra, 0, 500);
        } else {
            $extra = substr($extra, 0, 500);
        }
        return [
            'stage' => $stage,
            'extra_prompt' => trim($extra),
        ];
    }

    private function prepare_inspiration_images($file_param)
    {
        if (empty($file_param)) {
            return [];
        }
        $files = array_slice($this->normalize_files_array($file_param), 0, 3);
        $processed = [];
        foreach ($files as $file) {
            if (empty($file['tmp_name'])) {
                continue;
            }
            $validation = $this->validate_inspiration_image($file);
            if (is_wp_error($validation)) {
                return $validation;
            }
            $processed[] = $this->encode_file($file);
        }
        return $processed;
    }

    private function normalize_files_array($file_param): array
    {
        if (!is_array($file_param)) {
            return [];
        }
        if (isset($file_param['tmp_name']) && !is_array($file_param['tmp_name'])) {
            return [$file_param];
        }
        $normalized = [];
        $tmp_names = $file_param['tmp_name'] ?? [];
        $names = $file_param['name'] ?? [];
        $types = $file_param['type'] ?? [];
        $sizes = $file_param['size'] ?? [];
        $errors = $file_param['error'] ?? [];
        foreach ($tmp_names as $index => $tmp_name) {
            if (empty($tmp_name)) {
                continue;
            }
            $normalized[] = [
                'tmp_name' => $tmp_name,
                'name' => $names[$index] ?? '',
                'type' => $types[$index] ?? '',
                'size' => $sizes[$index] ?? 0,
                'error' => $errors[$index] ?? 0,
            ];
        }
        return $normalized;
    }

    private function validate_inspiration_image(array $file)
    {
        if (!empty($file['error'])) {
            return new WP_Error('nr_inspiration_upload', __('Unable to read inspiration image.', 'nano-renos'));
        }
        if ($file['size'] > 10 * 1024 * 1024) {
            return new WP_Error('nr_inspiration_size', __('Inspiration image exceeds 10MB limit.', 'nano-renos'));
        }
        $info = getimagesize($file['tmp_name']);
        if (!$info) {
            return new WP_Error('nr_inspiration_invalid', __('Unable to read inspiration image.', 'nano-renos'));
        }
        $mime = $info['mime'] ?? '';
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $allowed, true)) {
            return new WP_Error('nr_inspiration_type', __('Unsupported inspiration image format.', 'nano-renos'));
        }
        if (($info[0] ?? 0) < 400 || ($info[1] ?? 0) < 400) {
            return new WP_Error('nr_inspiration_dimensions', __('Inspiration images must be at least 400x400 pixels.', 'nano-renos'));
        }
        return true;
    }

    private function encode_file(array $file): array
    {
        $contents = file_get_contents($file['tmp_name']);
        return [
            'base64' => base64_encode($contents),
            'mime' => $file['type'] ?? 'image/png',
            'name' => $file['name'] ?? '',
        ];
    }

    private function persist_result(array $result): array
    {
        if (empty($result['base64'])) {
            return ['url' => $result['remote_url'] ?? '', 'attachment_id' => 0];
        }
        $binary = base64_decode($result['base64'], true);
        if ($binary === false) {
            return ['processed_base64' => $result['base64']];
        }
        [$extension, $mime] = $this->normalize_mime_type($result['mime_type'] ?? 'image/png');
        $filename = 'nano-renos-' . time() . '.' . $extension;
        $upload = wp_upload_bits($filename, null, $binary);
        if (!empty($upload['error'])) {
            return ['processed_base64' => $result['base64']];
        }
        $file_path = $upload['file'];
        $url = $upload['url'];
        $watermark_settings = NR_Watermark_Settings::get_settings();
        NR_Watermark::apply($file_path, $watermark_settings);
        $attachment = [
            'post_mime_type' => wp_check_filetype($file_path)['type'] ?: $mime,
            'post_title' => 'Nano-Renos Result ' . current_time('mysql'),
            'post_content' => '',
            'post_status' => 'inherit',
        ];
        $attachment_id = wp_insert_attachment($attachment, $file_path);
        if (!is_wp_error($attachment_id)) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id, $file_path));
        } else {
            $attachment_id = 0;
        }
        return ['url' => $url, 'attachment_id' => $attachment_id];
    }

    private function normalize_mime_type(string $mime): array
    {
        $mime = strtolower(trim($mime));
        $map = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/webp' => 'webp',
        ];
        if (!isset($map[$mime])) {
            return ['png', 'image/png'];
        }
        $normalized = $mime === 'image/jpg' ? 'image/jpeg' : $mime;
        return [$map[$mime], $normalized];
    }
}
