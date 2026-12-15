<?php
declare(strict_types=1);

/**
 * Transparent AES-256-GCM authenticated encryption at rest for private clinical scans and previews.
 *
 * Binary envelope format (version 1):
 *   "DEPDENC1" (8 bytes) || IV (12 bytes CSPRNG) || GCM Tag (16 bytes) || Ciphertext
 *
 * Backward compatibility:
 * - Newly stored clinical scans and PDF page-1 previews are encrypted automatically whenever
 *   $config['storage_encrypt'] is enabled (default true) and OpenSSL is available.
 * - Legacy pre-existing plaintext files on disk (missing the "DEPDENC1" magic prefix) are still
 *   read cleanly until migrated via `php tools/encrypt-existing-scans.php`.
 * - Any corrupted or tampered encrypted envelope fails GCM authentication and raises RuntimeException.
 */

const STORAGE_ENC_MAGIC = 'DEPDENC1';
const STORAGE_ENC_CIPHER = 'aes-256-gcm';
const STORAGE_ENC_IV_LEN = 12;
const STORAGE_ENC_TAG_LEN = 16;

/** Decode a 32-byte encryption key from hex, "hex:...", or "base64:..." configuration strings. */
function decode_storage_key(string $raw): string
{
    $clean = trim($raw);
    if (str_starts_with($clean, 'base64:')) {
        $bin = base64_decode(substr($clean, 7), true);
        if (is_string($bin) && strlen($bin) === 32) {
            return $bin;
        }
        throw new RuntimeException('Configured base64 storage_encryption_key must decode to exactly 32 bytes.');
    }
    if (str_starts_with($clean, 'hex:')) {
        $clean = substr($clean, 4);
    }
    if (preg_match('/\A[a-fA-F0-9]{64}\z/', $clean) === 1) {
        $bin = hex2bin($clean);
        if (is_string($bin) && strlen($bin) === 32) {
            return $bin;
        }
    }
    throw new RuntimeException('Configured storage_encryption_key must be 64 hex characters or "base64:<32-byte-key>".');
}

/**
 * Resolve the 32-byte binary AES-256 key for private scan storage, or return null if encryption is disabled.
 *
 * Resolution order:
 * 1. Explicit $config['storage_encryption_key'] (recommended for production / multi-node setups).
 * 2. Installation-local keyfile `<storage_dir>/.storage.key` (0600, outside htdocs) created automatically
 *    on first use when $config['storage_encrypt'] is true.
 */
function storage_crypto_key(array $config): ?string
{
    if (array_key_exists('storage_encrypt', $config) && empty($config['storage_encrypt'])) {
        return null;
    }
    if (!extension_loaded('openssl') || !in_array(STORAGE_ENC_CIPHER, openssl_get_cipher_methods(), true)) {
        return null;
    }
    $explicit = trim((string)($config['storage_encryption_key'] ?? ''));
    if ($explicit !== '') {
        return decode_storage_key($explicit);
    }

    $dir = !empty($_SERVER['DOCUMENT_ROOT']) && function_exists('scan_root')
        ? scan_root($config)
        : (string)($config['storage_dir'] ?? '');
    if ($dir === '') {
        return null;
    }
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Private storage directory could not be initialized for encryption key.');
    }
    $keyFile = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . '.storage.key';
    if (is_file($keyFile) && is_readable($keyFile)) {
        $stored = trim((string)file_get_contents($keyFile));
        if ($stored !== '') {
            return decode_storage_key($stored);
        }
    }

    $hexKey = bin2hex(random_bytes(32));
    $tmp = $keyFile . '.tmp_' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $hexKey . "\n", LOCK_EX) === false) {
        throw new RuntimeException('Could not initialize local storage encryption keyfile.');
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $keyFile)) {
        @unlink($tmp);
        if (is_file($keyFile) && is_readable($keyFile)) {
            return decode_storage_key(trim((string)file_get_contents($keyFile)));
        }
        throw new RuntimeException('Could not persist local storage encryption keyfile.');
    }
    @chmod($keyFile, 0600);
    return decode_storage_key($hexKey);
}

/** Encrypt plaintext bytes into the authenticated DEPDENC1 AES-256-GCM binary envelope. */
function storage_encrypt_bytes(string $plaintext, string $key): string
{
    $iv = random_bytes(STORAGE_ENC_IV_LEN);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $plaintext,
        STORAGE_ENC_CIPHER,
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        STORAGE_ENC_MAGIC,
        STORAGE_ENC_TAG_LEN
    );
    if (!is_string($ciphertext) || strlen($tag) !== STORAGE_ENC_TAG_LEN) {
        throw new RuntimeException('AES-256-GCM encryption failed.');
    }
    return STORAGE_ENC_MAGIC . $iv . $tag . $ciphertext;
}

/** Decrypt and authenticate a DEPDENC1 AES-256-GCM binary envelope. Throws on tampering or wrong key. */
function storage_decrypt_bytes(string $envelope, string $key): string
{
    $headerLen = strlen(STORAGE_ENC_MAGIC) + STORAGE_ENC_IV_LEN + STORAGE_ENC_TAG_LEN;
    if (!str_starts_with($envelope, STORAGE_ENC_MAGIC) || strlen($envelope) < $headerLen) {
        throw new RuntimeException('Encrypted file envelope is corrupted or truncated.');
    }
    $iv = substr($envelope, strlen(STORAGE_ENC_MAGIC), STORAGE_ENC_IV_LEN);
    $tag = substr($envelope, strlen(STORAGE_ENC_MAGIC) + STORAGE_ENC_IV_LEN, STORAGE_ENC_TAG_LEN);
    $ciphertext = substr($envelope, $headerLen);

    $plaintext = openssl_decrypt(
        $ciphertext,
        STORAGE_ENC_CIPHER,
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        STORAGE_ENC_MAGIC
    );
    if (!is_string($plaintext)) {
        throw new RuntimeException('Encrypted file failed integrity verification or encryption key mismatch.');
    }
    return $plaintext;
}

/** Return true when a file on disk carries the DEPDENC1 authenticated encryption header. */
function storage_is_encrypted_file(string $path): bool
{
    if (!is_file($path) || !is_readable($path)) {
        return false;
    }
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return false;
    }
    $head = fread($fh, strlen(STORAGE_ENC_MAGIC));
    fclose($fh);
    return $head === STORAGE_ENC_MAGIC;
}

/**
 * Atomically persist bytes to private storage, transparently encrypting with AES-256-GCM
 * when storage encryption is active. Returns true if stored encrypted.
 */
function storage_write_bytes(array $config, string $path, string $plaintext): bool
{
    $key = storage_crypto_key($config);
    $payload = $key !== null ? storage_encrypt_bytes($plaintext, $key) : $plaintext;
    $tmp = $path . '.wtmp_' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
        throw new RuntimeException('Could not write file to private storage.');
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException('Could not finalize file in private storage.');
    }
    return $key !== null;
}

/**
 * Read a file from private storage, transparently authenticating & decrypting DEPDENC1 envelopes
 * while preserving read compatibility with legacy pre-encryption plaintext files.
 */
function storage_read_bytes(array $config, string $path): string
{
    $raw = is_readable($path) ? file_get_contents($path) : false;
    if (!is_string($raw)) {
        throw new RuntimeException('The stored clinical file could not be read.');
    }
    if (!str_starts_with($raw, STORAGE_ENC_MAGIC)) {
        return $raw;
    }
    $key = storage_crypto_key(array_merge($config, ['storage_encrypt' => true]));
    if ($key === null) {
        throw new RuntimeException('An encryption key is required to read this protected clinical file.');
    }
    return storage_decrypt_bytes($raw, $key);
}
