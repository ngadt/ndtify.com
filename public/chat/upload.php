<?php
/**
 * NDTify Live Chat – visitor file upload (screenshots, PDFs…) → Telegram topic.
 *
 * POST multipart/form-data: token, file, text (optional caption)
 * Returns the stored message (same shape as api.php "send"), already delivered.
 *
 * Images go out as sendPhoto (Telegram shows them inline), everything else as
 * sendDocument. The file is NOT kept on this server: the row stores the
 * Telegram file_id, and file.php streams it back for the widget – exactly like
 * agent attachments.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_fail('POST only', 405);
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $originHost = parse_url($origin, PHP_URL_HOST);
    $selfHost   = explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
    if ($originHost !== null && $selfHost !== '' && strcasecmp($originHost, $selfHost) !== 0) {
        json_fail('Forbidden origin', 403);
    }
}

const UPLOAD_MAX_BYTES = 10 * 1024 * 1024;
const UPLOAD_TYPES = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'image/gif'       => 'gif',
    'application/pdf' => 'pdf',
    'text/plain'      => 'txt',
    'application/zip' => 'zip',
];

$token = (string) ($_POST['token'] ?? '');
$conv  = $token !== '' ? conv_by_token($token) : null;
if ($conv === null) {
    json_fail('Unknown conversation', 404, ['reset' => true]);
}

$f = $_FILES['file'] ?? null;
if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
    json_fail('No file received');
}
if ((int) $f['size'] > UPLOAD_MAX_BYTES || (int) $f['size'] < 1) {
    json_fail('File too large (max 10 MB)');
}

$mime = function_exists('mime_content_type') ? (string) @mime_content_type($f['tmp_name']) : (string) ($f['type'] ?? '');
if (!isset(UPLOAD_TYPES[$mime])) {
    json_fail('Only images (JPG, PNG, WebP, GIF), PDF, TXT or ZIP');
}

$name = (string) ($f['name'] ?? '');
$name = preg_replace('/[^\w.\- ]+/u', '_', $name) ?: '';
if ($name === '' || strpos($name, '.') === false) {
    $name = 'file.' . UPLOAD_TYPES[$mime];
}
$name = str_limit($name, 120);
$text = str_limit((string) ($_POST['text'] ?? ''), 1000);
$text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? $text;
$now  = time();

// Rate limit like text messages.
$st = db()->prepare('SELECT COUNT(*) FROM messages WHERE conv_id = ? AND sender = "visitor" AND created_at > ?');
$st->execute([$conv['id'], $now - 60]);
if ((int) $st->fetchColumn() >= CHAT_RATE_PER_MINUTE) {
    json_fail('You are sending too fast. Please wait a moment.', 429);
}

if (!tg_configured()) {
    json_fail('Chat not configured', 503);
}

// Deliver queued text first so the order in Telegram matches the widget.
retry_pending($conv);
$conv = ensure_topic(conv_by_token($token));
if ($conv === null) {
    json_fail('Could not open the conversation topic, please try again.', 503);
}

$isImage = strpos($mime, 'image/') === 0 && $mime !== 'image/gif';
$method  = $isImage ? 'sendPhoto' : 'sendDocument';
$field   = $isImage ? 'photo' : 'document';
$params  = [
    'chat_id'           => TG_CHAT_ID,
    'message_thread_id' => (int) $conv['thread_id'],
    $field              => new CURLFile($f['tmp_name'], $mime, $name),
];
if ($text !== '') {
    $params['caption'] = $text;
}

$ch = curl_init(rtrim(TG_API_BASE, '/') . '/bot' . TG_BOT_TOKEN . '/' . $method);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $params,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 40,
    CURLOPT_CONNECTTIMEOUT => 6,
]);
$raw = curl_exec($ch);
$err = $raw === false ? curl_error($ch) : null;
curl_close($ch);
$res = $raw === false ? null : json_decode((string) $raw, true);

if (!is_array($res) || empty($res['ok'])) {
    error_log('[ndt-chat] upload ' . $method . ' failed: ' . ($err ?? ($res['description'] ?? '?')));
    json_fail('Could not deliver the file, please try again.', 502);
}

$m = $res['result'];
if ($isImage && !empty($m['photo'])) {
    $best   = end($m['photo']);
    $fileId = $best['file_id'];
    $size   = $best['file_size'] ?? (int) $f['size'];
} else {
    $fileId = $m['document']['file_id'] ?? null;
    $size   = $m['document']['file_size'] ?? (int) $f['size'];
}

$msgId = insert_message((int) $conv['id'], 'visitor', [
    'text'           => $text !== '' ? $text : null,
    'attach_type'    => $isImage || $mime === 'image/gif' ? 'image' : 'file',
    'attach_name'    => $name,
    'attach_file_id' => $fileId,
    'attach_size'    => $size,
    'tg_message_id'  => (int) ($m['message_id'] ?? 0),
    'status'         => 'sent',
    'created_at'     => $now,
]);
conv_touch((int) $conv['id'], ['last_seen_at' => $now]);

$st = db()->prepare('SELECT * FROM messages WHERE id = ?');
$st->execute([$msgId]);
json_out([
    'ok'        => true,
    'message'   => message_public($st->fetch(), $token),
    'delivered' => true,
    'status'    => $conv['status'],
    'online'    => agent_online(),
]);
