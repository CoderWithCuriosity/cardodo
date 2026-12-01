<?php
declare(strict_types=1);

/*
 * Colour themes.
 *
 * The admin picks a ready-made preset, or "custom" with a background colour and an
 * accent colour. Everything else (panels, lines, text, muted text, the accent shades,
 * and the hover and focus colours) is worked out from those two colours, so every
 * theme stays consistent. The result is written into each page as CSS variables.
 */

const THEME_DEFAULT = 'light';

const THEME_PRESETS = [
    'light'       => ['label' => 'Light · Emerald', 'bg' => '#ffffff', 'accent' => '#0a8a5c'],
    'light-blue'  => ['label' => 'Light · Blue',    'bg' => '#ffffff', 'accent' => '#2563eb'],
    'rose'        => ['label' => 'Rose',            'bg' => '#fff7f8', 'accent' => '#e11d48'],
    'dark'        => ['label' => 'Dark · Emerald',  'bg' => '#0b0f0d', 'accent' => '#17e59b'],
    'blue-black'  => ['label' => 'Blue & Black',    'bg' => '#05070d', 'accent' => '#3b82f6'],
    'green-black' => ['label' => 'Green & Black',   'bg' => '#030805', 'accent' => '#22c55e'],
    'violet'      => ['label' => 'Violet & Black',  'bg' => '#09070f', 'accent' => '#a78bfa'],
    'black-gold'  => ['label' => 'Black & Gold',    'bg' => '#080706', 'accent' => '#f5b841'],
    'slate'       => ['label' => 'Slate',           'bg' => '#1e2330', 'accent' => '#38bdf8'],
];

function theme_is_hex(string $value): bool
{
    return preg_match('/^#[0-9a-f]{6}$/i', $value) === 1;
}

/** Blends colour $a toward $b. $t = 0 gives $a, $t = 1 gives $b. */
function theme_mix(string $a, string $b, float $t): string
{
    $out = '#';
    for ($i = 1; $i <= 5; $i += 2) {
        $x = (int) hexdec(substr($a, $i, 2));
        $y = (int) hexdec(substr($b, $i, 2));
        $out .= str_pad(dechex((int) round($x + ($y - $x) * $t)), 2, '0', STR_PAD_LEFT);
    }
    return $out;
}

/** "r g b" channel list, so CSS can write rgb(var(--em-rgb) / 0.5). */
function theme_rgb(string $hex): string
{
    return hexdec(substr($hex, 1, 2)) . ' ' . hexdec(substr($hex, 3, 2)) . ' ' . hexdec(substr($hex, 5, 2));
}

/** Relative brightness from 0 (black) to 1 (white). */
function theme_brightness(string $hex): float
{
    $lin = [];
    for ($i = 1; $i <= 5; $i += 2) {
        $v = hexdec(substr($hex, $i, 2)) / 255;
        $lin[] = $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }
    return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
}

/**
 * Every colour token the stylesheet uses, worked out from a background and an accent.
 * A dark background gets light text, and the reverse.
 */
function theme_palette(string $bg, string $accent): array
{
    $dark  = theme_brightness($bg) < 0.25;
    $text  = $dark ? '#eef7f2' : '#0b1f16';
    $em    = $accent;
    $onEm  = theme_brightness($accent) > 0.35 ? '#03130c' : '#ffffff';
    $surf  = $dark ? theme_mix($bg, $text, 0.05) : $bg;

    return [
        'color-scheme' => $dark ? 'dark' : 'light',
        'bg'           => $bg,
        'bg-rgb'       => theme_rgb($bg),
        'surface'      => $surf,
        'panel'        => theme_mix($bg, $accent, $dark ? 0.07 : 0.035),
        'panel-2'      => theme_mix($bg, $accent, $dark ? 0.12 : 0.07),
        'field'        => $dark ? theme_mix($bg, '#000000', 0.3) : $bg,
        'sheet'        => $surf,
        'tint'         => theme_mix($bg, $accent, 0.1),
        'line'         => theme_mix($bg, $accent, $dark ? 0.16 : 0.13),
        'line-strong'  => theme_mix($bg, $accent, $dark ? 0.32 : 0.28),
        'text'         => $text,
        'text-rgb'     => theme_rgb($text),
        'muted'        => theme_mix($text, $bg, 0.38),
        'em'           => $em,
        'em-rgb'       => theme_rgb($em),
        'em-2'         => theme_mix($accent, '#000000', 0.18),
        'em-3'         => theme_mix($accent, '#000000', 0.38),
        'em-hi'        => theme_mix($accent, '#ffffff', 0.45),
        'em-glow'      => 'rgb(' . theme_rgb($em) . ' / 0.22)',
        'on-em'        => $onEm,
        'shade-rgb'    => $dark ? '0 0 0' : '11 31 22',
        'warn'         => $dark ? '#e0a43a' : '#b7791f',
        'warn-ink'     => $dark ? '#ffe7a6' : '#6b4a00',
        'danger'       => $dark ? '#ff5f70' : '#d92d45',
        'danger-ink'   => $dark ? '#ffb3bb' : '#a3263a',
        'info-ink'     => $dark ? '#9fd8ff' : '#1d5f8f',
    ];
}

/** The two colours to use for the current settings. Falls back to the default preset. */
function theme_colors(array $settings): array
{
    $id = (string) ($settings['theme'] ?? THEME_DEFAULT);
    if ($id === 'custom') {
        $bg     = strtolower((string) ($settings['custom_bg'] ?? ''));
        $accent = strtolower((string) ($settings['custom_accent'] ?? ''));
        if (theme_is_hex($bg) && theme_is_hex($accent)) {
            return ['bg' => $bg, 'accent' => $accent];
        }
    }
    $preset = THEME_PRESETS[$id] ?? THEME_PRESETS[THEME_DEFAULT];
    return ['bg' => $preset['bg'], 'accent' => $preset['accent']];
}

/** The <style> block that every page puts in its <head>. Values are only hex colours or fixed numbers. */
function theme_style_tag(array $settings): string
{
    $colors = theme_colors($settings);
    $tokens = theme_palette($colors['bg'], $colors['accent']);
    $scheme = $tokens['color-scheme'];
    unset($tokens['color-scheme']);

    $vars = '';
    foreach ($tokens as $name => $value) {
        $vars .= '--' . $name . ':' . $value . ';';
    }
    return '<style id="pd-theme">:root{' . $vars . 'color-scheme:' . $scheme . ';}</style>';
}

/** Presets for the admin picker: id, label, colours, and the text colour each one uses. */
function theme_presets_list(): array
{
    $list = [];
    foreach (THEME_PRESETS as $id => $p) {
        $list[] = [
            'id'     => $id,
            'label'  => $p['label'],
            'bg'     => $p['bg'],
            'accent' => $p['accent'],
            'text'   => theme_palette($p['bg'], $p['accent'])['text'],
        ];
    }
    return $list;
}

/**
 * URL for a static file, with its modified time as a version number. A changed file gets a new
 * URL, so phones and browsers that cached the old copy fetch the new one. $prefix is '../' on admin pages.
 */
function asset_url(string $file, string $prefix = ''): string
{
    $time = @filemtime(__DIR__ . '/../' . $file);
    return $prefix . $file . '?v=' . ($time !== false ? $time : 1);
}
