<?php
declare(strict_types=1);

// Call only after the DELETE commits. A gallery path can also be used as a banner.
function finishRecapDeletion(PDO $pdo, array $paths): never
{
    $pending = [];
    if ($paths) {
        try {
            $references = $pdo->query(
                'SELECT banner_img FROM events WHERE banner_img IS NOT NULL
                 UNION ALL SELECT recap_video_url FROM events WHERE recap_video_url IS NOT NULL
                 UNION ALL SELECT image_path FROM event_recap_photos'
            )->fetchAll(PDO::FETCH_COLUMN);
            $dir = dirname(__DIR__) . '/uploads/recaps';
            foreach ($paths as $path) {
                if (!preg_match('~^uploads/recaps/([0-9a-f]{32}\.(?:jpg|png|webp))$~D', $path, $match)) {
                    $pending[] = $path;
                    continue;
                }
                foreach ($references as $reference) {
                    // Also preserve URL or relative-path aliases, including encoded filenames.
                    do {
                        $previous = $reference;
                        $reference = rawurldecode($reference);
                    } while ($previous !== $reference);
                    if (stripos($reference, $match[1]) !== false) {
                        continue 2;
                    }
                }
                $file = $dir . '/' . $match[1];
                if (is_link($file) || is_link($dir) || is_link(dirname($dir))) {
                    $pending[] = $path;
                } elseif (file_exists($file)) {
                    try {
                        if (!is_file($file) || !unlink($file)) {
                            $pending[] = $path;
                        }
                    } catch (Throwable $error) {
                        $pending[] = $path;
                    }
                }
            }
        } catch (Throwable $error) {
            $pending = $paths;
        }
    }
    if ($pending) {
        error_log('Recap file cleanup requires review: ' . json_encode($pending));
        respond(200, ['message' => 'Deleted', 'cleanup_pending' => $pending]);
    }
    http_response_code(204);
    exit;
}
