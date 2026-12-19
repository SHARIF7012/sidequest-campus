<?php
declare(strict_types=1);

// Decode pixels and write a clean static image back to PHP's temporary upload.
function rewriteBanner(string $path, string $extension): bool
{
    $readers = ['jpg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'webp' => 'imagecreatefromwebp'];
    ini_set('gd.jpeg_ignore_warning', '0');
    set_error_handler(static function (int $level, string $message): never {
        throw new UnexpectedValueException('Invalid image');
    }, E_WARNING);
    try {
        try {
            $image = $readers[$extension]($path);
        } catch (UnexpectedValueException $error) {
            return false;
        }
        if (!$image) {
            return false;
        }
        imagesavealpha($image, true);
        $written = match ($extension) {
            'jpg' => imagejpeg($image, $path, 90),
            'png' => imagepng($image, $path),
            'webp' => imagewebp($image, $path, 90),
        };
        clearstatcache(true, $path);
        if (!$written || filesize($path) === 0) {
            throw new RuntimeException('Image write failed');
        }
        return true;
    } finally {
        restore_error_handler();
    }
}

function uploadedImageExtension(array $file, string $label): string
{
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        respond(413, ['error' => $label . ' exceeds 5 MiB']);
    }
    if (in_array($file['error'], [UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_EXTENSION], true)) {
        throw new RuntimeException('Upload unavailable');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        respond(400, ['error' => 'One ' . strtolower($label) . ' image is required']);
    }
    $path = $file['tmp_name'];
    if (filesize($path) > 5 * 1024 * 1024) {
        respond(413, ['error' => $label . ' exceeds 5 MiB']);
    }
    $formats = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $info = isset($formats[$mime]) ? getimagesize($path) : false;
    if (!$info || $info['mime'] !== $mime || !$info[0] || !$info[1]) {
        respond(400, ['error' => 'Invalid ' . strtolower($label) . ' image']);
    }
    if ($info[0] * $info[1] > 24000000) {
        respond(413, ['error' => $label . ' exceeds 24 megapixels']);
    }
    $extension = $formats[$mime];
    if (extension_loaded('gd')) {
        $valid = rewriteBanner($path, $extension);
    } else {
        $php = dirname(php_ini_loaded_file()) . '/php.exe';
        $process = proc_open([$php, '-d', 'extension=gd', '-d', 'display_errors=0',
            __DIR__ . '/banner_image.php', $path, $extension],
            [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
        $code = proc_close($process);
        if (!in_array($code, [0, 2], true)) {
            throw new RuntimeException('Image processing unavailable');
        }
        $valid = $code === 0;
    }
    if (!$valid) {
        respond(400, ['error' => 'Invalid ' . strtolower($label) . ' image']);
    }
    return $extension;
}

// XAMPP can ship GD without enabling it in Apache's php.ini.
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(rewriteBanner($argv[1], $argv[2]) ? 0 : 2);
}
