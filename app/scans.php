<?php
declare(strict_types=1);

/**
 * Laboratory scan intake, local storage outside htdocs, Python OCR bridge,
 * and authenticated file/preview delivery.
 *
 * Troubleshooting quick check:
 * - "storage folder outside htdocs": check storage_dir in app/config.php or app/config.local.php.
 * - "Python OCR service is unavailable": start `python ocr/server.py` on 127.0.0.1:8765.
 * - Large upload rejected before reaching PHP: check upload_max_filesize / post_max_size in php.ini.
 */

// --- 1. Document Types & Private Storage Root ---

const MAX_SCAN_BYTES = 8 * 1024 * 1024;
const SCAN_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
const DOCUMENT_TYPES = [
    'laboratory' => 'Laboratory report',
    'xray' => 'X-ray report or image',
    'ecg' => 'ECG report or tracing',
    'other' => 'Other clinical report',
];

/** Validate that a clinical document type key belongs to DOCUMENT_TYPES. */
function document_type(string $type): string
{
    if (!isset(DOCUMENT_TYPES[$type])) {
        throw new DomainException('Choose a clinical document type.');
    }
    return $type;
}

/** Resolve and validate the private report storage root (must never live inside Apache htdocs). */
function scan_root(array $config): string
{
    $folder = $config['storage_dir'];
    if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
        throw new RuntimeException('The report storage folder could not be created.');
    }
    $root = realpath($folder);
    $public = realpath($_SERVER['DOCUMENT_ROOT']);
    if ($root === false || $public === false) {
        throw new RuntimeException('The report storage folder could not be opened.');
    }
    $normalized = static fn(string $path): string => strtolower(str_replace('\\', '/', $path));
    if (str_starts_with($normalized($root) . '/', rtrim($normalized($public), '/') . '/')) {
        throw new RuntimeException('Choose a report storage folder outside htdocs in app/config.local.php.');
    }
    return $root;
}

/** Build an absolute storage path after strictly validating the generated storage key format. */
function scan_path(array $config, string $key): string
{
    if (!preg_match('/\A[a-f0-9]{36}\.(pdf|jpg|png)\z/', $key)) {
        throw new RuntimeException('The report file could not be located.');
    }
    return scan_root($config) . DIRECTORY_SEPARATOR . $key;
}

// --- 2. Upload Validation, Staging & Cleanup ---

/**
 * Validate a single normalized $_FILES entry (or bundled demo sample) and move it into private storage.
 *
 * Checks PHP upload errors, 8 MB size limit, real MIME type via finfo (never trusting client headers),
 * and image pixel bounds before generating a random storage key and SHA-256 duplicate hash.
 */
function stage_scan(array $config, bool $sample, ?array $fileOverride = null): array
{
    if ($sample) {
        $original = __DIR__ . '/../samples/northstar-report.pdf';
        $name = 'northstar-report.pdf';
    } else {
        $file = $fileOverride ?? ($_FILES['report_file'] ?? null);
        if (!is_array($file)) {
            throw new RuntimeException('Choose a PDF, JPG, or PNG file, or capture a page with your camera.');
        }
        $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('This file exceeds the 8 MB upload limit. Split the report or scan at a lower resolution and try again.');
        }
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Choose a PDF, JPG, or PNG file, or capture a page with your camera.');
        }
        if ($uploadError === UPLOAD_ERR_PARTIAL) {
            error_log('stage_scan UPLOAD_ERR_PARTIAL for ' . (string)($file['name'] ?? 'unknown'));
            throw new RuntimeException('The upload was interrupted mid-transfer. Tap retry to upload again.');
        }
        if ($uploadError !== UPLOAD_ERR_OK || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            error_log('stage_scan upload error code=' . (int)$uploadError . ' name=' . (string)($file['name'] ?? 'unknown'));
            throw new RuntimeException('The file upload could not be completed. Try again with a PDF, JPG, or PNG file up to 8 MB.');
        }
        $original = $file['tmp_name'];
        $name = basename(str_replace('\\', '/', (string)$file['name']));
        $name = substr(preg_replace('/[^a-zA-Z0-9. _-]/', '_', $name) ?? '', 0, 140) ?: 'report';
    }
    $size = filesize($original);
    if ($size === false || $size < 1) {
        throw new RuntimeException('Try again. The selected file is empty.');
    }
    if ($size > MAX_SCAN_BYTES) {
        throw new RuntimeException('This file exceeds the 8 MB upload limit. Split the report or scan at a lower resolution and try again.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($original);
    if (!isset(SCAN_TYPES[$mime])) {
        throw new RuntimeException('Unsupported file type. Upload a PDF, JPG, or PNG clinical report.');
    }
    if ($mime !== 'application/pdf') {
        $dims = @getimagesize($original);
        if ($dims === false || min($dims[0], $dims[1]) < 350 || $dims[0] * $dims[1] > 30_000_000) {
            throw new RuntimeException('Try again. Capture or scan the full page clearly (at least 350 pixels per side and under 30 megapixels).');
        }
    }
    $key = bin2hex(random_bytes(18)) . '.' . SCAN_TYPES[$mime];
    $target = scan_path($config, $key);
    $plainHash = hash_file('sha256', $original);
    $plainBytes = is_readable($original) ? file_get_contents($original) : false;
    if (!is_string($plainHash) || !is_string($plainBytes)) {
        throw new RuntimeException('The scan could not be read from upload storage.');
    }
    if (function_exists('storage_write_bytes')) {
        storage_write_bytes($config, $target, $plainBytes);
        if (!$sample && is_file($original)) {
            @unlink($original);
        }
        if ($sample) {
            $samplePreview = @file_get_contents(__DIR__ . '/../samples/northstar-report.png');
            if (is_string($samplePreview)) {
                storage_write_bytes($config, $target . '.preview.png', $samplePreview);
            }
        }
    } else {
        $moved = $sample ? copy($original, $target) : move_uploaded_file($original, $target);
        if (!$moved) {
            throw new RuntimeException('The scan could not be copied to report storage.');
        }
        if ($sample) {
            copy(__DIR__ . '/../samples/northstar-report.png', $target . '.preview.png');
        }
    }
    return ['key' => $key, 'mime' => $mime, 'name' => $name, 'hash' => $plainHash];
}

/**
 * Fallback scan stager for base64-encoded single files (used automatically when mobile WebKit/proxy
 * interrupts multipart uploads). Runs identical 8 MB, real-MIME finfo, and pixel-bound checks.
 */
function stage_scan_from_base64(array $config, string $encoded, string $rawName): array
{
    $clean = trim($encoded);
    if (str_starts_with($clean, 'data:')) {
        $comma = strpos($clean, ',');
        $clean = $comma !== false ? substr($clean, $comma + 1) : '';
    }
    // Reject oversized base64 strings before decoding (~4/3 expansion + whitespace slack).
    if ($clean === '' || strlen($clean) > (int)ceil(MAX_SCAN_BYTES * 1.4)) {
        throw new RuntimeException('This file exceeds the 8 MB upload limit. Split the report or scan at a lower resolution and try again.');
    }
    $bytes = base64_decode($clean, true);
    if ($bytes === false || strlen($bytes) < 1) {
        throw new RuntimeException('The uploaded scan could not be decoded. Capture or select the file again.');
    }
    if (strlen($bytes) > MAX_SCAN_BYTES) {
        throw new RuntimeException('This file exceeds the 8 MB upload limit. Split the report or scan at a lower resolution and try again.');
    }
    $root = scan_root($config);
    $tmp = $root . DIRECTORY_SEPARATOR . 'tmp_' . bin2hex(random_bytes(12));
    if (@file_put_contents($tmp, $bytes, LOCK_EX) === false) {
        throw new RuntimeException('The scan could not be saved to temporary storage.');
    }
    try {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(SCAN_TYPES[$mime])) {
            throw new RuntimeException('Unsupported file type. Upload a PDF, JPG, or PNG clinical report.');
        }
        if ($mime !== 'application/pdf') {
            $dims = @getimagesize($tmp);
            if ($dims === false || min($dims[0], $dims[1]) < 350 || $dims[0] * $dims[1] > 30_000_000) {
                throw new RuntimeException('Try again. Capture or scan the full page clearly (at least 350 pixels per side and under 30 megapixels).');
            }
        }
        $name = basename(str_replace('\\', '/', $rawName));
        $name = substr(preg_replace('/[^a-zA-Z0-9. _-]/', '_', $name) ?? '', 0, 140) ?: 'camera-scan.' . SCAN_TYPES[$mime];
        $key = bin2hex(random_bytes(18)) . '.' . SCAN_TYPES[$mime];
        $target = scan_path($config, $key);
        $plainHash = hash('sha256', $bytes);
        if (function_exists('storage_write_bytes')) {
            storage_write_bytes($config, $target, $bytes);
            @unlink($tmp);
        } elseif (!@rename($tmp, $target)) {
            throw new RuntimeException('The scan could not be copied to report storage.');
        }
        return ['key' => $key, 'mime' => $mime, 'name' => $name, 'hash' => $plainHash];
    } catch (Throwable $e) {
        @unlink($tmp);
        throw $e;
    }
}

/** Normalize a multi-file $_FILES['report_files'] array into an ordered list of single-file entries. */
function uploaded_file_entries(string $multiField = 'report_files', string $singleField = 'report_file'): array
{
    if (isset($_FILES[$multiField]) && is_array($_FILES[$multiField]['name'] ?? null)) {
        $entries = [];
        $count = count($_FILES[$multiField]['name']);
        for ($i = 0; $i < $count; $i++) {
            $err = (int)($_FILES[$multiField]['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $entries[] = [
                'name' => (string)($_FILES[$multiField]['name'][$i] ?? ''),
                'type' => (string)($_FILES[$multiField]['type'][$i] ?? ''),
                'tmp_name' => (string)($_FILES[$multiField]['tmp_name'][$i] ?? ''),
                'error' => $err,
                'size' => (int)($_FILES[$multiField]['size'][$i] ?? 0),
            ];
        }
        if ($entries) {
            return $entries;
        }
    }
    if (isset($_FILES[$singleField]) && is_array($_FILES[$singleField])
        && (int)($_FILES[$singleField]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        return [$_FILES[$singleField]];
    }
    return [];
}

/** Remove a staged scan file and its optional PDF page-1 preview from private storage. */
function delete_scan(array $config, array $scan): void
{
    $file = scan_path($config, $scan['key']);
    foreach ([$file, $file . '.preview.png'] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

// --- 3. PHP-to-Python OCR Bridge & Authenticated File Streaming ---

/**
 * Send a staged scan to the local Python OCR service (POST /extract).
 *
 * Contract with ocr/server.py:
 * - HTTP 200: returns {fields, results, warnings, engine, document_check, optional preview_png}.
 *   wrong_document rejects intake. recognized and manual_review can proceed to the queue.
 * - HTTP 422 with retry=true: unreadable/blurry/blank/over-5-page file -> throws RuntimeException
 *   so actions.php deletes the staged scan and prompts the user to retake/re-upload.
 * - Connection failure / non-retry error: falls back to engine='manual' with a warning so
 *   clinic staff can still enter results manually beside the attached original.
 */
function read_scan(array $config, array $scan, string $type): array
{
    $fallback = ['fields' => [], 'results' => [], 'warnings' => [], 'engine' => 'manual', 'document_check' => 'manual_review'];
    if (!function_exists('curl_init')) {
        $fallback['warnings'][] = 'PHP cURL is disabled. Enable it in XAMPP to use Python extraction, or enter the results manually.';
        return $fallback;
    }
    $path = scan_path($config, $scan['key']);
    try {
        $bytes = function_exists('storage_read_bytes')
            ? storage_read_bytes($config, $path)
            : (is_readable($path) ? file_get_contents($path) : false);
    } catch (Throwable) {
        $bytes = false;
    }
    if (!is_string($bytes)) {
        throw new RuntimeException('The attached original could not be opened.');
    }
    $url = rtrim($config['ocr_url'], '/') . '/extract';
    $headers = ['Content-Type: ' . $scan['mime'], 'X-Document-Type: ' . $type, 'Expect:'];
    $ocrSecret = trim((string)($config['ocr_shared_secret'] ?? ''));
    if ($ocrSecret !== '') {
        $headers[] = 'X-OCR-Secret: ' . $ocrSecret;
    }
    $handle = curl_init($url);
    // Bypass system HTTP proxies for local loopback requests so XAMPP/Windows proxies do not intercept 127.0.0.1:8765.
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $bytes,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_NOPROXY => '127.0.0.1,localhost,::1',
    ]);
    $result = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $curlError = curl_errno($handle);
    curl_close($handle);
    if (!is_string($result)) {
        // Fall back gracefully to manual review when OCR is unreachable or times out.
        $fallback['warnings'][] = $curlError === CURLE_OPERATION_TIMEDOUT
            ? 'OCR took too long to read this file. Try a clearer scan or enter the results manually.'
            : 'The local Python OCR service is unavailable. Start python ocr/server.py or compare the original and enter the results manually.';
        return $fallback;
    }
    $decoded = json_decode($result, true);
    if ($status === 422 && ($decoded['retry'] ?? false) && is_string($decoded['message'] ?? null)) {
        // Propagate retake instructions (blurry, blank, encrypted, or over 5-page PDF) to reject intake.
        throw new RuntimeException($decoded['message']);
    }
    if (($decoded['document_check'] ?? '') === 'wrong_document') {
        // Reject non-clinical documents such as payment receipts before creating a draft.
        throw new RuntimeException($decoded['warnings'][0] ?? 'Upload the clinical report instead of the payment receipt.');
    }
    if (!is_array($decoded) || $status !== 200 || !isset($decoded['fields'], $decoded['results'], $decoded['warnings'], $decoded['engine'])) {
        $fallback['warnings'][] = is_string($decoded['message'] ?? null) ? $decoded['message'] : 'Python could not read that file. Check the scan and enter results manually.';
        return $fallback;
    }
    // Persist Python's rendered page-1 PNG preview alongside PDF originals for the side-by-side review screen.
    if ($scan['mime'] === 'application/pdf' && is_string($decoded['preview_png'] ?? null)) {
        $preview = base64_decode($decoded['preview_png'], true);
        if (is_string($preview) && strlen($preview) <= 2 * 1024 * 1024 && str_starts_with($preview, "\x89PNG\r\n\x1a\n")) {
            if (function_exists('storage_write_bytes')) {
                storage_write_bytes($config, $path . '.preview.png', $preview);
            } else {
                file_put_contents($path . '.preview.png', $preview, LOCK_EX);
            }
        }
    }
    unset($decoded['preview_png']);
    $decoded['document_check'] = ($decoded['document_check'] ?? '') === 'recognized' ? 'recognized' : 'manual_review';
    return $decoded;
}

/** Return static practice fields when loading the demo sample while Python OCR is offline. */
function sample_draft(): array
{
    return [
        'fields' => ['employee_no' => 'DEMO-0147', 'name' => 'Mara Santos', 'report_no' => 'LAB-1126-018',
            'report_date' => '2026-11-26', 'laboratory' => 'Northstar Diagnostic Lab'],
        'results' => [
            ['test_name' => 'Fasting blood glucose', 'result_value' => '96', 'unit' => 'mg/dL'],
            ['test_name' => 'Total cholesterol', 'result_value' => '176', 'unit' => 'mg/dL'],
            ['test_name' => 'Triglycerides', 'result_value' => '104', 'unit' => 'mg/dL'],
        ],
        'engine' => 'sample',
        'document_check' => 'manual_review',
        'warnings' => ['The sample fields were loaded for practice. Start Python and try the sample again to test extraction.'],
    ];
}

/**
 * Stream an attached original scan or rendered PDF page-1 preview after public/index.php
 * has verified session role and record ownership.
 * When $inline is true for a PDF, frame-ancestors 'self' allows the review screen's fallback iframe.
 */
function deliver_scan(array $config, array $report, bool $preview, bool $inline = false, bool $download = false): never
{
    if (!$report['storage_key'] || !isset(SCAN_TYPES[$report['source_mime']])) {
        problem(404, 'No source file is attached to this report.');
    }
    $path = scan_path($config, $report['storage_key']);
    $mime = $report['source_mime'];
    if ($preview && $mime === 'application/pdf') {
        $path .= '.preview.png';
        $mime = 'image/png';
    }
    if (!is_file($path)) {
        problem(404, 'The original or preview could not be found.');
    }
    try {
        $payload = function_exists('storage_read_bytes')
            ? storage_read_bytes($config, $path)
            : (string)file_get_contents($path);
    } catch (Throwable) {
        problem(500, 'The stored clinical file could not be decrypted or verified.');
    }
    if ($mime === 'application/pdf' && $inline && !$download) {
        header("Content-Security-Policy: default-src 'self'; frame-ancestors 'self'; base-uri 'none'");
    }
    header('Content-Type: ' . $mime);
    $disposition = ($download || ($mime === 'application/pdf' && !$inline)) ? 'attachment' : 'inline';
    header('Content-Disposition: ' . $disposition . '; filename="clinical-source.' . SCAN_TYPES[$mime] . '"');
    header('Content-Length: ' . strlen($payload));
    echo $payload;
    exit;
}

// --- 4. Private Profile Photo (Avatar) Storage & Processing ---

const MAX_AVATAR_BYTES = 10 * 1024 * 1024;
const AVATAR_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

/** Resolve the private avatars directory inside storage_dir (outside Apache htdocs). */
function avatar_root(array $config): string
{
    $base = !empty($_SERVER['DOCUMENT_ROOT']) ? scan_root($config) : (string)$config['storage_dir'];
    if (!is_dir($base) && !mkdir($base, 0700, true) && !is_dir($base)) {
        throw new RuntimeException('The profile photo storage folder could not be created.');
    }
    $dir = rtrim($base, '\\/') . DIRECTORY_SEPARATOR . 'avatars';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('The profile photo directory could not be created.');
    }
    $real = realpath($dir);
    if ($real === false) {
        throw new RuntimeException('The profile photo directory could not be opened.');
    }
    return $real;
}

/** Validate avatar key format strictly and return its full private filesystem path. */
function avatar_path(array $config, string $key): string
{
    if (!preg_match('/\Aav_[a-f0-9]{24}\.jpg\z/', $key)) {
        throw new RuntimeException('Invalid profile photo reference.');
    }
    return avatar_root($config) . DIRECTORY_SEPARATOR . $key;
}

/** Build the authenticated cache-busted URL for an account's uploaded profile photo, or null if unset. */
function account_avatar_url(?array $account): ?string
{
    $key = (string)($account['avatar_key'] ?? '');
    $id = (int)($account['id'] ?? 0);
    if ($id < 1 || !preg_match('/\Aav_[a-f0-9]{24}\.jpg\z/', $key)) {
        return null;
    }
    return url('avatar', ['id' => $id, 'v' => substr($key, 3, 10)]);
}

/** Look up the linked account's avatar metadata for an employee ID (if any). */
function employee_avatar_url(PDO $db, int $employeeId): ?string
{
    if ($employeeId < 1) {
        return null;
    }
    $acc = row($db, 'SELECT id, avatar_key FROM accounts WHERE employee_id = ? AND avatar_key IS NOT NULL LIMIT 1', [$employeeId]);
    return $acc ? account_avatar_url($acc) : null;
}

/**
 * Validate, center-crop to 480x480 square, strip EXIF metadata via GD JPEG re-encode,
 * and store a user profile photo inside private storage outside htdocs.
 */
function save_avatar_upload(array $config, ?array $file, bool $allowNonUploaded = false): string
{
    if (!is_array($file)) {
        throw new DomainException('Choose a JPG, PNG, or WebP photo to upload.');
    }
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        throw new DomainException('Profile photo exceeds the 10 MB limit. Choose a smaller image.');
    }
    if ($err === UPLOAD_ERR_NO_FILE) {
        throw new DomainException('Choose a JPG, PNG, or WebP photo first.');
    }
    if ($err !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || (!$allowNonUploaded && !is_uploaded_file($file['tmp_name']))) {
        throw new DomainException('Could not read the uploaded photo. Try again.');
    }
    $tmp = $file['tmp_name'];
    $size = @filesize($tmp);
    if ($size === false || $size < 1) {
        throw new DomainException('The selected image file is empty.');
    }
    if ($size > MAX_AVATAR_BYTES) {
        throw new DomainException('Profile photo must be 10 MB or smaller.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmp);
    if (!in_array($mime, AVATAR_MIMES, true)) {
        throw new DomainException('Upload a JPG, PNG, or WebP image.');
    }
    $info = @getimagesize($tmp);
    if (!is_array($info) || $info[0] < 40 || $info[1] < 40 || $info[0] > 10000 || $info[1] > 10000 || ($info[0] * $info[1]) > 64000000) {
        throw new DomainException('Image dimensions must be between 40×40 and 10000×10000 pixels (up to 64 MP).');
    }

    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($tmp),
        'image/png' => @imagecreatefrompng($tmp),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
        default => false,
    };
    if (!$src) {
        throw new DomainException('That image could not be processed. Try a standard JPG or PNG photo.');
    }

    // Honor common smartphone EXIF orientation for JPEGs before cropping.
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp);
        $orient = (int)($exif['Orientation'] ?? 1);
        $angle = match ($orient) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rot = @imagerotate($src, $angle, 0);
            if ($rot) {
                imagedestroy($src);
                $src = $rot;
            }
        }
    }

    $w = imagesx($src);
    $h = imagesy($src);
    $side = min($w, $h);
    $srcX = (int)floor(($w - $side) / 2);
    // Bias slightly upward on tall portraits so faces stay nicely centered.
    $srcY = $h > $w ? (int)floor(($h - $side) / 3) : (int)floor(($h - $side) / 2);

    $target = 720;
    $dst = imagecreatetruecolor($target, $target);
    $bg = imagecolorallocate($dst, 232, 228, 218); // warm stone matte backdrop for transparent PNGs
    imagefill($dst, 0, 0, $bg);
    imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $target, $target, $side, $side);
    imagedestroy($src);

    $key = 'av_' . bin2hex(random_bytes(12)) . '.jpg';
    $destPath = avatar_path($config, $key);
    $ok = @imagejpeg($dst, $destPath, 90);
    imagedestroy($dst);
    if (!$ok || !is_file($destPath)) {
        throw new RuntimeException('Could not save the profile photo.');
    }
    return $key;
}

/** Delete an old avatar file safely (no error if already missing). */
function delete_avatar_file(array $config, ?string $key): void
{
    if (!is_string($key) || !preg_match('/\Aav_[a-f0-9]{24}\.jpg\z/', $key)) {
        return;
    }
    try {
        $path = avatar_path($config, $key);
        if (is_file($path)) {
            @unlink($path);
        }
    } catch (Throwable) {
    }
}

/** Stream an authorized user profile photo from private storage. */
function deliver_avatar(array $config, string $key): never
{
    try {
        $path = avatar_path($config, $key);
    } catch (Throwable) {
        problem(404, 'Profile photo unavailable.');
    }
    if (!is_file($path)) {
        problem(404, 'Profile photo unavailable.');
    }
    header('Cache-Control: private, max-age=3600');
    header('Content-Type: image/jpeg');
    header('Content-Disposition: inline; filename="profile-photo.jpg"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

// --- 5. Review Form Submitted Result Row Parser ---

/** Parse submitted lab result array inputs from the clinic review form (capped at 40 rows). */
function submitted_tests(?array $employeeOriginals = null): array
{
    $tests = [];
    $originals = $employeeOriginals === null ? null : array_column($employeeOriginals, null, 'row_order');
    $names = is_array($_POST['test_name'] ?? null) ? $_POST['test_name'] : [];
    foreach (array_slice($names, 0, 40, true) as $key => $name) {
        $test = [];
        foreach (['test_name', 'result_value', 'unit', 'panel', 'reference_range', 'remark'] as $field) {
            $part = is_array($_POST[$field] ?? null) ? ($_POST[$field][$key] ?? '') : '';
            $test[$field] = is_string($part) ? trim($part) : '';
        }
        if (implode('', array_intersect_key($test, array_flip(['test_name', 'result_value', 'unit', 'panel', 'reference_range', 'remark']))) !== '') {
            if ($originals !== null) {
                // Employees cannot supply or clear clinic verification flags.
                $order = (int)($_POST['original_row'][$key] ?? 0);
                $source = $originals[$order] ?? [];
                $reasons = $source['review_reasons'] ?? [];
                if (!$source || array_diff_assoc($test, $source)) {
                    $reasons[] = 'Employee entry';
                }
                $test['review_reasons'] = array_values(array_unique($reasons));
                $test['row_order'] = $order;
            } else {
                $reasonsRaw = is_array($_POST['review_reasons'] ?? null) ? ($_POST['review_reasons'][$key] ?? '') : '';
                $decodedReasons = is_string($reasonsRaw) && $reasonsRaw !== '' ? json_decode($reasonsRaw, true) : [];
                $test['review_reasons'] = is_array($decodedReasons) ? array_values(array_filter($decodedReasons, 'is_string')) : [];
            }
            $tests[] = $test;
        }
    }
    return $tests;
}

function validate_report_tests(array $tests, bool $isEcg): void
{
    foreach ($tests as $test) {
        $panelAllowed = $test['panel'] === '' || in_array($test['panel'], LAB_PANELS, true)
            || ($isEcg && $test['panel'] === 'ECG');
        if ($test['test_name'] === '' || mb_strlen($test['test_name']) > 120
            || mb_strlen($test['result_value']) > 200 || mb_strlen($test['unit']) > 40
            || mb_strlen($test['reference_range']) > 200 || mb_strlen($test['remark']) > 200
            || !$panelAllowed) {
            throw new DomainException('Check the test name, panel, and printed details in each row.');
        }
    }
}
