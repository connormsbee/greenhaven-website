<?php
// Green Haven Outdoor Care - automatic first reply to website quote requests.
//
// Used by quote.php (right after a lead comes in) and by a Hostinger cron job
// (php lead-reply.php --queue, every 10 minutes) that sends replies held for quiet hours.
//
// Rules (set by Connor, Nov 29, 2026):
//  - Reply the way the lead asked: Text (via Quo) or Email. "Call" gets no auto-reply;
//    Connor is flagged to call them back.
//  - Snow removal leads never get an auto-reply; Connor handles those himself.
//  - Existing contacts (anyone already texting with the business line) never get it.
//  - Customer messages only go out 7 AM - 8 PM Eastern; after hours they wait until 7 AM.
//  - If a text fails, send it by email instead; if that fails too, tell Connor.
//
// Private settings live OUTSIDE public_html, in:  ../private/quo-config.php
//   <?php return ['quo_api_key' => 'YOUR_QUO_API_KEY'];
// Without that file, texts can't send: email fallback / Connor alert takes over.

if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

const GH_FROM_NUMBER  = '+14845881664';
const GH_QUO_LINE_ID  = 'PN9Klk55uE';
const GH_BOOKING_LINK = 'https://calendar.app.google/mQnHNK8Lvfv11biL6';
const GH_CONNOR       = 'connor@greenhavenoutdoor.com';
const GH_MAIL_FROM    = 'email@greenhavenoutdoor.com';
const GH_TZ           = 'America/New_York';
const GH_OPEN_HOUR    = 7;   // first hour customer messages may go out
const GH_CLOSE_HOUR   = 20;  // messages stop at 8:00 PM
const GH_SIGNOFF      = "\n\nThank you!\nConnor\nGreen Haven Outdoor Care";

function gh_private_dir() {
    $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($root === '' || PHP_SAPI === 'cli') $root = __DIR__;
    return dirname($root) . '/private';
}

function gh_quo_key() {
    $f = gh_private_dir() . '/quo-config.php';
    $cfg = is_file($f) ? include $f : null;
    return is_array($cfg) ? trim((string)($cfg['quo_api_key'] ?? '')) : '';
}

function gh_log($line) {
    $dir = gh_private_dir();
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    @file_put_contents($dir . '/lead-reply.log', date('Y-m-d H:i:s') . '  ' . $line . "\n", FILE_APPEND | LOCK_EX);
}

// "(484) 588-1664" -> "+14845881664"; '' if it isn't a usable US number.
function gh_e164($phone) {
    $d = preg_replace('/\D/', '', (string)$phone);
    if (strlen($d) === 11 && $d[0] === '1') $d = substr($d, 1);
    return strlen($d) === 10 ? '+1' . $d : '';
}

function gh_in_hours($ts = null) {
    $now = new DateTime('@' . ($ts ?? time()));
    $now->setTimezone(new DateTimeZone(GH_TZ));
    $h = (int)$now->format('G');
    return $h >= GH_OPEN_HOUR && $h < GH_CLOSE_HOUR;
}

function gh_first_name($name) {
    $first = trim(explode(' ', trim($name))[0] ?? '');
    return $first === '' ? 'there' : mb_convert_case(mb_strtolower($first), MB_CASE_TITLE);
}

// The form's checkboxes -> plain words for "We would be happy to help with ___."
function gh_request_words($services) {
    $map = [
        'Landscape design / plantings'          => 'a landscape design and new plantings',
        'Paver patio'                           => 'a paver patio',
        'Retaining wall'                        => 'a retaining wall',
        'Walkway or steps'                      => 'a walkway or steps',
        'Fire pit, water feature or lighting'   => 'a fire pit, water feature or lighting',
        'Drainage problem'                      => 'your drainage problem',
        'Lawn maintenance'                      => 'lawn maintenance',
        'Leaf cleanup'                          => 'a leaf cleanup',
        'Mulch & spring cleanup'                => 'mulch and a spring cleanup',
    ];
    $parts = [];
    foreach (array_map('trim', explode(',', str_replace('Fire pit, water feature or lighting', 'FIREPIT', $services))) as $s) {
        if ($s === 'FIREPIT') $s = 'Fire pit, water feature or lighting';
        if (isset($map[$s])) $parts[] = $map[$s];
    }
    $parts = array_values(array_unique($parts));
    if (!$parts) return 'your landscaping';
    if (count($parts) === 1) return $parts[0];
    $last = array_pop($parts);
    return implode(', ', $parts) . ' and ' . $last;
}

function gh_is_snow($services) {
    return stripos($services, 'snow') !== false;
}

function gh_message($lead) {
    return 'Hi ' . gh_first_name($lead['name']) . ', this is Connor from Green Haven Outdoor Care. '
         . 'Thank you for reaching out! We would be happy to help with ' . gh_request_words($lead['service']) . '. '
         . 'Do you have any time to meet and discuss details? You can pick a time that works for you here: '
         . GH_BOOKING_LINK . "\n" . 'If none of those times work, just reply with a day and time that is better for you.'
         . GH_SIGNOFF;
}

function gh_quo($method, $path, $key, $body = null) {
    $ch = curl_init('https://api.quo.com' . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => ['Authorization: ' . $key, 'Content-Type: application/json'],
    ];
    if ($body !== null) $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    curl_setopt_array($ch, $opts);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $res === false ? null : json_decode($res, true)];
}

// true = this number has texted with the business line before (existing contact).
// null = couldn't check.
function gh_known_contact($e164, $key) {
    if ($key === '' || $e164 === '') return null;
    [$code, $data] = gh_quo('GET', '/v1/messages?phoneNumberId=' . GH_QUO_LINE_ID
        . '&participants%5B%5D=' . rawurlencode($e164) . '&maxResults=1', $key);
    if ($code !== 200 || !is_array($data)) return null;
    return !empty($data['data']);
}

function gh_send_text($e164, $text, $key) {
    if ($key === '' || $e164 === '') return false;
    [$code] = gh_quo('POST', '/v1/messages', $key, ['content' => $text, 'from' => GH_FROM_NUMBER, 'to' => [$e164]]);
    return $code >= 200 && $code < 300;
}

function gh_send_email($to, $text) {
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $body = $text . "\n(484) 588-1664\nhttps://greenhavenoutdoor.com\n";
    $headers  = "From: Connor at Green Haven Outdoor Care <" . GH_MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . GH_CONNOR . "\r\n";
    $headers .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8";
    return @mail($to, 'Your Green Haven estimate request', $body, $headers, '-f' . GH_MAIL_FROM);
}

function gh_tell_connor($subject, $text) {
    $headers = "From: Green Haven Website <" . GH_MAIL_FROM . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8";
    @mail(GH_CONNOR, preg_replace('/[^\x20-\x7E]/', '', $subject), $text, $headers, '-f' . GH_MAIL_FROM);
}

// Don't reply twice to the same phone within 3 days (double submits, re-sends).
function gh_recently_replied($e164, $mark = false) {
    if ($e164 === '') return false;
    $f = gh_private_dir() . '/lead-replied.json';
    $seen = is_file($f) ? (array)json_decode((string)@file_get_contents($f), true) : [];
    $cut = time() - 3 * 86400;
    $seen = array_filter($seen, fn($t) => $t > $cut);
    $hit = isset($seen[$e164]);
    if ($mark) { $seen[$e164] = time(); @file_put_contents($f, json_encode($seen), LOCK_EX); }
    return $hit;
}

// Actually send, by the lead's preference, with email as the fallback for a failed text.
// Returns a one-line status for Connor.
function gh_deliver($lead) {
    $key  = gh_quo_key();
    $e164 = gh_e164($lead['phone']);
    $msg  = $lead['custom_message'] ?? gh_message($lead);   // text leads carry their own wording
    $pref = $lead['contact_pref'];

    if ($pref === 'Text') {
        if (gh_send_text($e164, $msg, $key)) { gh_recently_replied($e164, true); return 'Text sent automatically.'; }
        $why = $key === '' ? 'Quo API key not set up' : ($e164 === '' ? 'phone number not valid' : 'Quo did not accept it');
        if (($lead['email'] ?? '') !== '' && gh_send_email($lead['email'], $msg)) { gh_recently_replied($e164, true); return "Text FAILED ($why), so it was emailed instead."; }
        return "Text FAILED ($why) and " . (($lead['email'] ?? '') === '' ? 'no email was given' : 'the email also failed') . ' - reply to this lead yourself.';
    }
    if ($pref === 'Email') {
        if (gh_send_email($lead['email'], $msg)) { gh_recently_replied($e164, true); return 'Email sent automatically.'; }
        if (gh_send_text($e164, $msg, $key)) { gh_recently_replied($e164, true); return 'Email FAILED, so it was texted instead.'; }
        return 'Email FAILED and the text backup failed too - reply to this lead yourself.';
    }
    return 'Not sent.';
}

// Called by quote.php. Returns the "Auto-reply:" line for Connor's lead email.
function gh_auto_reply($lead) {
    $pref = $lead['contact_pref'];
    if ($pref === 'Call') return 'none - they want a CALL. Call them back.';
    if (gh_is_snow($lead['service'])) return 'skipped - snow lead, you reply.';
    if ($pref !== 'Text' && $pref !== 'Email') return 'skipped - no contact preference given, you reply.';

    $e164 = gh_e164($lead['phone']);
    if (gh_recently_replied($e164)) return 'skipped - already auto-replied to this number in the last 3 days.';
    $known = gh_known_contact($e164, gh_quo_key());
    if ($known === true) return 'skipped - this number already has a conversation with you in Quo (existing contact), you reply.';

    if (!gh_in_hours()) {
        $f = gh_private_dir() . '/lead-queue.json';
        if (!is_dir(dirname($f))) @mkdir(dirname($f), 0750, true);
        $q = is_file($f) ? (array)json_decode((string)@file_get_contents($f), true) : [];
        $q[] = $lead;
        @file_put_contents($f, json_encode(array_values($q)), LOCK_EX);
        gh_log('queued ' . $lead['name'] . ' ' . $e164);
        return 'after hours - ' . strtolower($pref) . ' will go out automatically at 7 AM.';
    }
    $status = gh_deliver($lead);
    gh_log($lead['name'] . ' ' . $e164 . ' -> ' . $status);
    return $status;
}

// Cron: send anything held overnight once it's 7 AM or later.
function gh_run_queue() {
    if (!gh_in_hours()) return;
    $f = gh_private_dir() . '/lead-queue.json';
    if (!is_file($f)) return;
    $fh = fopen($f, 'c+');
    if (!$fh || !flock($fh, LOCK_EX)) return;
    $q = (array)json_decode((string)stream_get_contents($fh), true);
    ftruncate($fh, 0); rewind($fh); fwrite($fh, '[]'); fflush($fh);
    flock($fh, LOCK_UN); fclose($fh);
    foreach ($q as $lead) {
        $status = gh_deliver($lead);
        gh_log('queue ' . $lead['name'] . ' -> ' . $status);
        if (stripos($status, 'FAILED') !== false) {
            gh_tell_connor('Auto-reply problem: ' . $lead['name'], "The 7 AM auto-reply for this lead had a problem:\n$status\n\nName: {$lead['name']}\nPhone: {$lead['phone']}\nEmail: {$lead['email']}\nService: {$lead['service']}\n");
        }
    }
}

if (PHP_SAPI === 'cli' && in_array('--queue', $argv ?? [], true)) gh_run_queue();
