<?php
/**
 * GD-based watermark processor.
 */

if (!defined('ABSPATH')) {
    exit;
}

class NR_Watermark
{
    public static function apply(string $path, ?array $settings = null): bool
    {
        if (!nr_has_gd()) {
            return false;
        }
        if (!is_array($settings)) {
            $settings = NR_Watermark_Settings::get_settings();
        }
        $settings = self::normalize_settings($settings);
        if (!$settings['enabled'] || empty($settings['image_id'])) {
            return false;
        }
        if (!file_exists($path) || !is_readable($path) || !is_writable($path)) {
            self::log('Base image missing or not writable: ' . $path);
            return false;
        }
        $watermark_file = get_attached_file($settings['image_id']);
        if (!$watermark_file || !file_exists($watermark_file)) {
            self::log('Watermark attachment missing: ' . $settings['image_id']);
            return false;
        }

        $base = self::create_image_from_path($path);
        if (!$base) {
            self::log('Unsupported base image: ' . $path);
            return false;
        }

        $watermark = self::create_image_from_path($watermark_file);
        if (!$watermark) {
            self::log('Unsupported watermark image: ' . $watermark_file);
            self::destroy($base);
            return false;
        }

        $success = self::process($base, $watermark, $settings);

        self::destroy($watermark);
        self::destroy($base);

        return $success;
    }

    private static function normalize_settings(array $settings): array
    {
        $defaults = NR_Watermark_Settings::defaults();
        $settings = array_merge($defaults, $settings);
        $settings['enabled'] = !empty($settings['enabled']);
        $settings['image_id'] = absint($settings['image_id']);
        $settings['opacity'] = self::clamp((int) $settings['opacity'], 0, 100);
        $settings['scale'] = self::clamp((int) $settings['scale'], 5, 90);
        $settings['margin'] = self::clamp((int) $settings['margin'], 0, 200);
        $valid_positions = ['top-left', 'top-right', 'bottom-left', 'bottom-right', 'center'];
        if (!in_array($settings['position'], $valid_positions, true)) {
            $settings['position'] = $defaults['position'];
        }
        return $settings;
    }

    private static function process(array $base, array $watermark, array $settings): bool
    {
        $base_image = $base['resource'];
        $wm_image = $watermark['resource'];

        $base_width = imagesx($base_image);
        $base_height = imagesy($base_image);
        $wm_width = imagesx($wm_image);
        $wm_height = imagesy($wm_image);

        if ($base_width === 0 || $base_height === 0 || $wm_width === 0 || $wm_height === 0) {
            self::log('Invalid dimensions encountered during watermarking.');
            return false;
        }

        $target_width = max(1, (int) round($base_width * ($settings['scale'] / 100)));
        $ratio = $target_width / $wm_width;
        $target_height = max(1, (int) round($wm_height * $ratio));

        $scaled = imagecreatetruecolor($target_width, $target_height);
        if (!$scaled) {
            self::log('Unable to allocate watermark buffer.');
            return false;
        }

        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        imagecopyresampled($scaled, $wm_image, 0, 0, 0, 0, $target_width, $target_height, $wm_width, $wm_height);

        self::apply_global_opacity($scaled, $settings['opacity']);

        imagealphablending($base_image, true);
        imagesavealpha($base_image, true);

        [$dst_x, $dst_y] = self::calculate_position(
            $settings['position'],
            $settings['margin'],
            $base_width,
            $base_height,
            $target_width,
            $target_height
        );

        imagecopy($base_image, $scaled, $dst_x, $dst_y, 0, 0, $target_width, $target_height);
        imagedestroy($scaled);

        $saved = self::save_image($base_image, $base['path'], $base['type']);
        if (!$saved) {
            self::log('Failed to save watermarked image: ' . $base['path']);
        }
        return $saved;
    }

    private static function create_image_from_path(string $path): ?array
    {
        $info = @getimagesize($path);
        if (!$info || empty($info[2])) {
            return null;
        }
        $type = (int) $info[2];

        switch ($type) {
            case IMAGETYPE_PNG:
                $image = imagecreatefrompng($path);
                break;
            case IMAGETYPE_JPEG:
                $image = imagecreatefromjpeg($path);
                break;
            case IMAGETYPE_WEBP:
                $image = function_exists('imagecreatefromwebp') ? imagecreatefromwebp($path) : null;
                break;
            default:
                $image = null;
        }

        if (!$image) {
            return null;
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);

        return [
            'resource' => $image,
            'type' => $type,
            'path' => $path,
        ];
    }

    private static function apply_global_opacity($image, int $opacity): void
    {
        $opacity = self::clamp($opacity, 0, 100);
        if ($opacity >= 100) {
            return;
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $factor = $opacity / 100;
        $width = imagesx($image);
        $height = imagesy($image);
        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                $color_index = imagecolorat($image, $x, $y);
                $color = imagecolorsforindex($image, $color_index);
                $alpha = $color['alpha'];
                $new_alpha = 127 - (int) round((127 - $alpha) * $factor);
                $new_alpha = self::clamp($new_alpha, 0, 127);
                $new_color = imagecolorallocatealpha($image, $color['red'], $color['green'], $color['blue'], $new_alpha);
                imagesetpixel($image, $x, $y, $new_color);
            }
        }
    }

    private static function calculate_position(string $position, int $margin, int $base_width, int $base_height, int $wm_width, int $wm_height): array
    {
        switch ($position) {
            case 'top-left':
                $x = $margin;
                $y = $margin;
                break;
            case 'top-right':
                $x = max(0, $base_width - $wm_width - $margin);
                $y = $margin;
                break;
            case 'bottom-left':
                $x = $margin;
                $y = max(0, $base_height - $wm_height - $margin);
                break;
            case 'center':
                $x = (int) floor(($base_width - $wm_width) / 2);
                $y = (int) floor(($base_height - $wm_height) / 2);
                break;
            case 'bottom-right':
            default:
                $x = max(0, $base_width - $wm_width - $margin);
                $y = max(0, $base_height - $wm_height - $margin);
                break;
        }

        return [$x, $y];
    }

    private static function save_image($image, string $path, int $type): bool
    {
        switch ($type) {
            case IMAGETYPE_JPEG:
                return imagejpeg($image, $path, 92);
            case IMAGETYPE_WEBP:
                if (function_exists('imagewebp')) {
                    return imagewebp($image, $path, 90);
                }
                self::log('GD lacks WebP support, skipping watermark save for: ' . $path);
                return false;
            case IMAGETYPE_PNG:
            default:
                imagesavealpha($image, true);
                return imagepng($image, $path);
        }
    }

    private static function destroy(array $data): void
    {
        if (!empty($data['resource']) && is_resource($data['resource'])) {
            imagedestroy($data['resource']);
        } elseif (!empty($data['resource']) && $data['resource'] instanceof \GdImage) {
            imagedestroy($data['resource']);
        }
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        if ($value < $min) {
            return $min;
        }
        if ($value > $max) {
            return $max;
        }
        return $value;
    }

    private static function log(string $message): void
    {
        $settings = get_option('nr_settings', []);
        if (!empty($settings['enable_debug_logging'])) {
            error_log('[NR] Watermark: ' . $message);
        }
    }
}
