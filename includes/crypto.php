<?php
/*
 * Crypto wallet helpers: QR image uploads and the public wallet list.
 * Uploaded QR images live in /uploads (images only, PHP execution blocked there).
 */

const UPLOAD_DIR    = __DIR__ . '/../uploads';
const QR_MAX_BYTES  = 2097152; // 2 MB

/** Validate and store an uploaded QR image. Returns the stored file name. */
function save_qr_upload(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The QR image could not be uploaded');
    }
    if (($file['size'] ?? 0) > QR_MAX_BYTES) {
        throw new RuntimeException('The QR image must be under 2 MB');
    }

    $info = @getimagesize($file['tmp_name']);
    $ext = match ($info['mime'] ?? '') {
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        default      => null,
    };
    if ($info === false || $ext === null) {
        throw new RuntimeException('Use a PNG, JPG, WEBP or GIF image for the QR code');
    }

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
    $name = 'qr_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException('The QR image could not be saved');
    }
    return $name;
}

/** Remove a stored QR image. Only names we generated are touched. */
function delete_qr(string $name): void
{
    if (preg_match('/^qr_[a-f0-9]{16}\.(png|jpg|webp|gif)$/', $name)) {
        @unlink(UPLOAD_DIR . '/' . $name);
    }
}

/** Wallets as buyers see them. */
function public_wallets(array $settings): array
{
    $out = [];
    foreach ($settings['crypto_wallets'] ?? [] as $w) {
        if (!is_array($w) || empty($w['id'])) {
            continue;
        }
        $out[] = [
            'id'      => (string) $w['id'],
            'token'   => (string) $w['token'],
            'network' => (string) $w['network'],
            'address' => (string) ($w['address'] ?? ''),
            'qr_url'  => !empty($w['qr']) ? public_base_url() . '/uploads/' . basename((string) $w['qr']) : '',
        ];
    }
    return $out;
}
