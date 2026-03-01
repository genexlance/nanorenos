PRD: Watermark controls for placement and opacity (GD-only)
1) Objective

Add a simple ass watermark feature to Nano-Renos WP plugin.
Admin can pick a watermark image.
Admin can set where it sits and how strong it looks.
Engine uses PHP-GD only.

2) Out of scope

Imagick support

Text watermarks

Batch backfill for old media

3) UX and settings

New submenu: Watermark under the plugin menu.

Fields:

Enable watermark checkbox

Watermark image media picker (enqueue the WP media library only when our submenu screen is active by checking for `'_page_' . self::MENU_SLUG` inside `admin_enqueue_scripts`)

PNG with alpha suggested

Position select
Values: top-left, top-right, bottom-left, bottom-right, center

Opacity number 0–100
0 = invisible
100 = full strength

Scale number 5–90
Percent of base image width

Margin number px
Padding from the chosen edge

 Defaults:

enabled: off

image: none

position: bottom-right

opacity: 60

scale: 25

margin: 24

Validation rules:

opacity: clamp 0..100

scale: clamp 5..90

margin: clamp 0..200

position: must be one of the listed values

4) Data model

Single option row: nr_watermark
Shape:

{
  "enabled": 0,
  "image_id": 0,
  "position": "bottom-right",
  "opacity": 60,
  "scale": 25,
  "margin": 24
}

5) System behavior

On image generation the plugin writes the file to disk.

If watermark is enabled and a valid image is set, run GD watermark.

Save over the same file. Keep the original format.

If GD is missing, show one admin warning and skip watermarking.

6) Technical design
6.1 Engine

Loader: base image via imagecreatefrom* based on extension
Supported: PNG, JPG. WebP if GD has it.

Loader: watermark image via imagecreatefrom*
Prefer PNG for alpha.

Resize watermark
Target width = base width × scale%
Keep aspect ratio with imagecopyresampled

Opacity
Walk watermark pixels.
Mix per-pixel alpha with global opacity value.
Write back new alpha.

Placement
Compute (x, y) from position and margin.
Center uses floor division.

Blit
Alpha-aware copy into base image.
Do not use imagecopymerge since it breaks alpha.

Save
Write back in the same format
JPG quality 92
WebP quality 90
PNG keeps alpha

6.2 Capability checks & admin UX

nr_has_gd() helper

Admin notice if GD is not present (use the same `_page_` substring guard on `get_current_screen()->id` so the notice only renders on the Watermark page)

6.3 Integration point

After generator writes $final_path

Call NR_Watermark::apply($final_path, get_option('nr_watermark'))

When adding scripts or notices for the submenu, reference the stored menu slug (`nr-watermark`) rather than assuming the **top level** slug. WordPress prefixes the hook with the parent slug (e.g. `parent-slug_page_nr-watermark`), so rely on substring matching instead of strict equality to ensure the media picker JS loads reliably.

6.4 Error handling

If watermark image missing: log in debug, skip

If save fails: log in debug, keep original file

No user-facing errors on the front end

7) Security

Only users with manage_options can edit settings

Sanitize all inputs on save

Use wp_get_attachment_image_url and get_attached_file for media

No public endpoints added

8) Performance

Watermark is scaled once per image.

For typical 1024–2048 px outputs this is fast ass.

Memory use is bounded by GD surfaces for base and scaled WM.

9) Telemetry (optional)

Count how many images were watermarked

Do not log paths or PII

10) QA test cases

Functional:

Enable off → generate → no watermark on output.

Enable on with PNG watermark. Position each of the 5 options.

Opacity 100 → strong mark. Opacity 20 → faint mark.

Scale 10 vs 50 vs 80. Mark grows as expected.

Margin 0 vs 100. Offsets are correct.

Base JPG → output JPG with watermark.

Base PNG with alpha → output PNG with alpha preserved.

Base WebP (if supported) → output WebP.

Missing watermark image ID → skip silently, no crash.

Capability:
10. GD missing → admin sees warning. Generation still works, no mark.

Bounds:
11. Opacity < 0 or > 100 clamps.
12. Scale < 5 or > 90 clamps.
13. Margin < 0 or > 200 clamps.

Error paths:
14. Watermark file unreadable → skip and log in debug.
15. Save failure mocked → original file preserved.

11) Acceptance criteria

An admin can set placement and opacity from the Watermark page.

Generated images show the watermark in the right spot, with the right strength.

Output format stays the same as input.

No hard crash if GD is missing or media is bad.

All QA cases above pass.

12) Deliverables

Files to add:

includes/class-nr-watermark-settings.php

includes/class-nr-watermark.php

Changes to main plugin:

require_once both classes

Instantiate settings class and call init()

Call NR_Watermark::apply() right after saving the image

13) Later v2 ideas

Text watermark with font size and angle

Tiled pattern mode for proofs

Per-size rules for thumbnails

Backfill CLI to watermark existing files
