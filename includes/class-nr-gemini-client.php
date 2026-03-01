<?php
/**
 * Google Gemini API integration.
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_Gemini_Client
{
    private const DEFAULT_IMAGE_MODEL = 'gemini-3.1-flash-image-preview';

    private $settings;
    private $base = 'https://generativelanguage.googleapis.com/v1beta';

    public function __construct(NR_Settings $settings)
    {
        $this->settings = $settings;
    }

    public function render_renovation(array $room_image, array $sample, array $inspirations, array $iteration, int $width, int $height): array
    {
        $api_key = $this->settings->get('gemini_api_key');
        if (!$api_key) {
            return ['error' => __('Gemini API key missing. Add it under Settings.', 'nano-renos')];
        }

        $model_id = $this->normalize_image_model_id(
            $this->settings->get('gemini_image_model', self::DEFAULT_IMAGE_MODEL)
        );
        if (!$model_id) {
            return ['error' => __('Gemini Image Model is not configured in settings.', 'nano-renos')];
        }

        $prompt = $this->build_prompt($sample, $iteration, $width, $height, count($inspirations));

        $url = $this->get_model_endpoint($model_id, true) . '?key=' . rawurlencode($api_key);
        $body = $this->build_body($model_id, true, $prompt, $room_image, $inspirations);
        $response = $this->request($url, $body, $model_id);

        if (is_wp_error($response)) {
            return ['error' => '[' . $model_id . '] ' . $response->get_error_message()];
        }

        $parsed = $this->parse_response($response);
        if (!empty($parsed) && empty($parsed['error'])) {
            return $parsed; // Success, we have an image
        }

        // Failure, let's get a detailed error message.
        $error_detail = '';
        if (!empty($parsed['error'])) {
            $error_detail = $parsed['error'];
        } else {
            $response_body = wp_remote_retrieve_body($response);
            $json = json_decode($response_body, true);

            if (!is_array($json)) {
                $error_detail = 'Malformed API response: ' . substr($response_body, 0, 500);
            } elseif (!empty($json['error']['message'])) {
                $error_detail = 'API Error: ' . $json['error']['message'];
            } elseif (empty($json['candidates'])) {
                $error_detail = 'API returned no candidates. Response: ' . substr($response_body, 0, 500);
            } else {
                $error_detail = __('No image returned', 'nano-renos');
            }
        }
        return ['error' => '[' . $model_id . '] ' . $error_detail];
    }

    private function build_prompt(array $sample, array $iteration, int $width, int $height, int $inspiration_count): string
    {
        $has_prompt = !empty($sample['prompt']);
        $scope = !empty($sample['scope']) ? $sample['scope'] : '';
        $iteration_prompt = !empty($iteration['extra_prompt']) ? $iteration['extra_prompt'] : '';
        $is_iteration = !empty($iteration['stage']) && $iteration['stage'] !== 'initial';
        $pieces = [];
        if ($width && $height) {
            $pieces[] = sprintf('IMPORTANT: Output image must be exactly %1$dx%2$d pixels.', $width, $height);
        }
        $pieces[] = 'You are an expert renovation retoucher. Create photorealistic edits that preserve the original architecture, perspective, lighting, people, pets, and untouched furnishings.';
        if ($scope) {
            $pieces[] = 'Allowed updates: ' . $scope . '. Do not change anything outside of these surfaces.';
        } else {
            $pieces[] = 'Only modify the elements explicitly described by the user. All other details must remain as-is.';
        }
        if ($inspiration_count > 0) {
            $pieces[] = 'Match the look and material qualities shown in the attached inspiration images. Use them as the primary reference for color, texture, pattern, and finish.';
        }

        if (!empty($sample['material_name'])) {
            $pieces[] = 'Base material: ' . $sample['material_name'] . '.';
        } elseif (!empty($sample['name'])) {
            $pieces[] = 'Preset: ' . $sample['name'] . '.';
        }
        if (!empty($sample['material_types']) && is_array($sample['material_types'])) {
            $pieces[] = 'Material categories to emphasise: ' . implode(', ', $sample['material_types']) . '.';
        }
        if (!empty($sample['dimension'])) {
            $pieces[] = 'Preferred dimensions or scale cues: ' . $sample['dimension'] . '.';
        }
        if (!empty($sample['style'])) {
            $pieces[] = 'Style direction: ' . $sample['style'] . '.';
        }
        if ($has_prompt) {
            $pieces[] = 'Design narrative: ' . $sample['prompt'] . '.';
        }
        if ($is_iteration) {
            $pieces[] = 'This is an iteration on a previously generated concept. Keep successful changes already present and layer the new requests on top of them.';
        }
        if ($iteration_prompt) {
            $pieces[] = 'New refinement requests: ' . $iteration_prompt . '.';
        }

        $pieces[] = 'Respect original proportions, angles, reflections, and shadows. Maintain the same viewpoint and composition.';
        $pieces[] = 'Output the edited image directly with no transparency.';
        return implode(' ', array_filter($pieces));
    }

    private function build_body(string $model_id, bool $via_images_api, string $prompt, array $room_image, array $inspirations): array
    {
        $parts = [['text' => $prompt]];
        foreach ($inspirations as $reference) {
            if (empty($reference['base64']) || empty($reference['mime'])) {
                continue;
            }
            $parts[] = [
                'inlineData' => [
                    'mimeType' => $reference['mime'],
                    'data' => $reference['base64'],
                ],
            ];
        }
        $parts[] = [
            'inlineData' => [
                'mimeType' => $room_image['mime'],
                'data' => $room_image['base64'],
            ],
        ];

        if ($via_images_api) {
            return [
                'contents' => [
                    ['role' => 'user', 'parts' => $parts],
                ],
                'generationConfig' => [
                    'responseModalities' => ['Image'],
                ],
            ];
        }

        return [
            'contents' => [
                ['role' => 'user', 'parts' => $parts],
            ],
            'generationConfig' => [
                'temperature' => 0.2,
                'responseModalities' => ['Image'],
            ],
        ];
    }

    private function normalize_image_model_id($model_id): string
    {
        $raw = is_string($model_id) ? trim($model_id) : '';
        if ($raw === '') {
            return '';
        }

        $legacy_map = [
            'gemini-2.0-flash-preview' => self::DEFAULT_IMAGE_MODEL,
            'gemini-2.5-flash-image-preview' => self::DEFAULT_IMAGE_MODEL,
            'gemini-2.5-flash-image' => self::DEFAULT_IMAGE_MODEL,
            'nano-banana' => self::DEFAULT_IMAGE_MODEL,
            'nano-banana-2' => self::DEFAULT_IMAGE_MODEL,
        ];
        $normalized_key = strtolower($raw);
        if (isset($legacy_map[$normalized_key])) {
            return $legacy_map[$normalized_key];
        }

        return $raw;
    }

    private function get_model_endpoint(string $model_id, bool $via_images_api): string
    {
        if (strpos($model_id, 'models/') === 0) {
            return 'https://generativelanguage.googleapis.com/v1beta/' . $model_id . ':generateContent';
        }
        if ($via_images_api) {
            return 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model_id) . ':generateContent';
        }
        return $this->base . '/models/' . rawurlencode($model_id) . ':generateContent';
    }

    private function request(string $url, array $body, string $model_id)
    {
        $response = wp_remote_post($url, [
            'timeout' => 120,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode($body),
        ]);
        if ($this->settings->get('enable_debug_logging')) {
            error_log('[NR] Gemini request to model: ' . $model_id);
            if (is_wp_error($response)) {
                error_log('[NR] Gemini WP_Error: ' . $response->get_error_message());
            } else {
                $code = wp_remote_retrieve_response_code($response);
                error_log('[NR] Gemini response code: ' . $code);
                if ($code >= 400) {
                    error_log('[NR] Gemini error response body: ' . wp_remote_retrieve_body($response));
                }
            }
        }
        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        if ($code >= 400) {
            $message = wp_remote_retrieve_body($response);
            return new WP_Error('nr_gemini_error', 'HTTP ' . $code . ': ' . $message);
        }
        return $response;
    }

    private function parse_response($response): array
    {
        $body = wp_remote_retrieve_body($response);
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return [];
        }
        $candidates = $json['candidates'] ?? [];
        foreach ($candidates as $candidate) {
            $parts = $candidate['content']['parts'] ?? [];
            foreach ($parts as $part) {
                if (!empty($part['inlineData']['data'])) {
                    return [
                        'mime_type' => $part['inlineData']['mimeType'] ?? 'image/png',
                        'base64' => $part['inlineData']['data'],
                    ];
                }
                if (!empty($part['fileData']['fileUri'])) {
                    return [
                        'mime_type' => $part['fileData']['mimeType'] ?? 'image/png',
                        'remote_url' => $part['fileData']['fileUri'],
                    ];
                }
            }
        }
        if (!empty($json['promptFeedback']['blockReason'])) {
            return ['error' => 'Gemini blocked request: ' . $json['promptFeedback']['blockReason']];
        }
        return [];
    }
}
