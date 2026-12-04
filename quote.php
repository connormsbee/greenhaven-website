<?php
// Green Haven Outdoor Care - website quote form handler.
// Emails each lead to Connor and keeps a backup copy outside public_html so no lead is ever lost.

header('X-Robots-Tag: noindex');
require __DIR__ . '/lead-reply.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /#quote', true, 303);
    exit;
}

$TO       = 'connor@greenhavenoutdoor.com';
$FROM     = 'email@greenhavenoutdoor.com';
$BACKUP   = dirname($_SERVER['DOCUMENT_ROOT']) . '/leads/quote-requests.csv';

function field($key, $max = 300) {
    $v = isset($_POST[$key]) ? trim((string)$_POST[$key]) : '';
    $v = str_replace(["\r", "\0"], '', $v);
    return mb_substr($v, 0, $max);
}
function oneline($v) { return preg_replace('/\s+/', ' ', $v); }
function services() {
    $raw = $_POST['service'] ?? [];
    if (!is_array($raw)) $raw = [$raw];
    $out = [];
    foreach ($raw as $v) {
        $v = trim(str_replace(["\r", "\0", "\n"], ' ', (string)$v));
        if ($v !== '') $out[] = mb_substr($v, 0, 80);
    }
    return implode(', ', array_slice(array_unique($out), 0, 12));
}

$wantsJson = isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'text/html') === false;
function finish($ok, $wantsJson, $msg = '') {
    if ($wantsJson) {
        http_response_code($ok ? 200 : 400);
        header('Content-Type: application/json');
        echo json_encode(['ok' => $ok, 'message' => $msg]);
    } else {
        header('Location: ' . ($ok ? '/thank-you/' : '/#quote'), true, 303);
    }
    exit;
}

// Spam trap: real people never fill the hidden "website" field.
if (field('website') !== '') finish(true, $wantsJson);

$lead = [
    'received' => date('Y-m-d H:i:s'),
    'name'     => oneline(field('name', 120)),
    'phone'    => oneline(field('phone', 40)),
    'email'    => oneline(field('email', 160)),
    'address'  => oneline(field('address', 200)),
    'service'  => oneline(services()),
    'source'   => oneline(field('source', 80)),
    'message'  => field('message', 3000),
    'page'     => oneline(field('page', 200)),
    'timeline' => oneline(field('timeline', 80)),
    'contact_pref' => in_array(field('contact_pref', 10), ['Text', 'Call', 'Email'], true) ? field('contact_pref', 10) : '',
];

if ($lead['name'] === '' || $lead['phone'] === '' || $lead['service'] === ''
    || $lead['source'] === ''
    || ($lead['contact_pref'] === 'Email' && $lead['email'] === '')
    || ($lead['email'] !== '' && !filter_var($lead['email'], FILTER_VALIDATE_EMAIL))) {
    finish(false, $wantsJson, 'Please fill in your name, phone, service, how you heard about us, and an email if you prefer email.');
}

// Backup copy first, so the lead is saved even if email fails.
$dir = dirname($BACKUP);
if (!is_dir($dir)) @mkdir($dir, 0750, true);
if ($fh = @fopen($BACKUP, 'a')) {
    if (flock($fh, LOCK_EX)) {
        if (filesize($BACKUP) === 0) fputcsv($fh, array_keys($lead));
        fputcsv($fh, array_values($lead));
        flock($fh, LOCK_UN);
    }
    fclose($fh);
}

// Automatic first reply (text or email, by their preference). Never blocks the lead from saving.
try { $autoReply = gh_auto_reply($lead); } catch (Throwable $e) { $autoReply = 'FAILED (error) - reply to this lead yourself.'; error_log('Green Haven auto-reply: ' . $e->getMessage()); }

$subject = ($lead['contact_pref'] === 'Call' ? 'CALL BACK - ' : '') . 'New quote request: ' . mb_substr($lead['service'], 0, 90) . ' - ' . $lead['name'];
$body  = "New quote request from greenhavenoutdoor.com\n\n";
$body .= "Name:     {$lead['name']}\n";
$body .= "Phone:    {$lead['phone']}\n";
$body .= "Email:    " . ($lead['email'] !== '' ? $lead['email'] : '(not given)') . "\n";
$body .= "Preferred contact: " . ($lead['contact_pref'] !== '' ? $lead['contact_pref'] : '(not given)') . "\n";
$body .= "Auto-reply: {$autoReply}\n";
$body .= "Address:  " . ($lead['address'] !== '' ? $lead['address'] : '(not given)') . "\n";
$body .= "Service:  {$lead['service']}\n";
$body .= "Start:    " . ($lead['timeline'] !== '' ? $lead['timeline'] : '(not given)') . "\n";
$body .= "Lead source: " . ($lead['source'] !== '' ? $lead['source'] : 'Not given') . "\n";
$body .= "Received: {$lead['received']}\n\n";
$body .= "Project details:\n" . ($lead['message'] !== '' ? $lead['message'] : '(none)') . "\n";

$subject  = preg_replace('/[^\x20-\x7E]/', '', $subject);
$headers  = "From: Green Haven Website <{$FROM}>\r\n";
// No Reply-To with the customer's address: "from our own domain, replies go elsewhere"
// makes Gmail flag the lead as phishing, which hides it from the New Lead Alert agent.
// The customer's email is in the body instead.
$headers .= "MIME-Version: 1.0\r\n";
$headers .= "Content-Type: text/plain; charset=UTF-8";

$sent = @mail($TO, $subject, $body, $headers, '-f' . $FROM);
if (!$sent) error_log('Green Haven quote email failed for ' . $lead['name'] . ' ' . $lead['phone']);

finish(true, $wantsJson);
