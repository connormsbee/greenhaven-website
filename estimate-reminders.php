<?php
// Green Haven Outdoor Care - text reminder to the client 1 hour before an estimate visit.
//
// Runs from a Hostinger cron job every 5 minutes:  php estimate-reminders.php
// Reads Connor's Google Calendar (read-only) through its private iCal address, finds estimate
// visits starting in about an hour, and texts the client once from (484) 588-1664 via Quo.
//
// Which events count (Connor, Nov 29, 2026):
//  - Title has the word "estimate" anywhere (e.g. "Estimate – Barb Decker", "Smith estimate"), whoever created it, or
//  - A booking made through his Google Calendar booking link (description has "Booked by").
// Skips: cancelled events, events with no phone number, anything already reminded,
// and any reminder that would go out before 7 AM or after 8 PM.
//
// Private settings live OUTSIDE public_html, in:  ../private/calendar-config.php
//   <?php return ['ical_url' => 'https://calendar.google.com/calendar/ical/.../basic.ics'];

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/lead-reply.php';   // shared Quo key, sending, quiet hours, logging

const ER_MIN_BEFORE = 50;   // send when the visit is 50-70 minutes away (cron runs every 5 min)
const ER_MAX_BEFORE = 70;

function er_log($s) { gh_log('[estimate-reminder] ' . $s); }

$cfgFile = gh_private_dir() . '/calendar-config.php';
$cfg = is_file($cfgFile) ? include $cfgFile : null;
$url = is_array($cfg) ? trim((string)($cfg['ical_url'] ?? '')) : '';
if ($url === '' || stripos($url, 'PASTE') !== false) exit;   // not set up yet
if (!gh_in_hours()) exit;

$key = gh_quo_key();
if ($key === '') { er_log('no Quo key'); exit; }

// 1. Download the calendar.
$ch = curl_init($url);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true]);
$ics = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($code !== 200 || !is_string($ics) || strpos($ics, 'BEGIN:VCALENDAR') === false) { er_log("calendar download failed ($code)"); exit; }

// 2. Parse events (unfold lines, unescape text).
$ics = preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $ics));
function er_text($v) { return str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $v); }
function er_time($prop, $val) {
    $tz = 'America/New_York';
    if (preg_match('/TZID=([^;:]+)/', $prop, $m)) $tz = $m[1];
    if (preg_match('/^(\d{8}T\d{6})Z$/', $val, $m)) return DateTime::createFromFormat('Ymd\THis', $m[1], new DateTimeZone('UTC'));
    if (preg_match('/^(\d{8}T\d{6})$/', $val, $m)) return DateTime::createFromFormat('Ymd\THis', $m[1], new DateTimeZone($tz));
    return null;   // all-day events are never estimate visits
}

$now = time();
$events = [];
foreach (explode("BEGIN:VEVENT", $ics) as $i => $chunk) {
    if ($i === 0) continue;
    $chunk = explode("END:VEVENT", $chunk)[0];
    $e = ['uid' => '', 'summary' => '', 'desc' => '', 'status' => '', 'start' => null];
    foreach (explode("\n", $chunk) as $line) {
        if (!preg_match('/^([A-Z\-]+)([^:]*):(.*)$/', $line, $m)) continue;
        [$all, $name, $params, $val] = $m;
        if ($name === 'UID') $e['uid'] = $val;
        elseif ($name === 'SUMMARY') $e['summary'] = er_text($val);
        elseif ($name === 'DESCRIPTION') $e['desc'] = er_text($val);
        elseif ($name === 'STATUS') $e['status'] = strtoupper($val);
        elseif ($name === 'DTSTART') $e['start'] = er_time($params, $val);
    }
    if (!$e['start'] || $e['status'] === 'CANCELLED') continue;
    $mins = ($e['start']->getTimestamp() - $now) / 60;
    if ($mins < ER_MIN_BEFORE || $mins > ER_MAX_BEFORE) continue;
    $isEstimate = preg_match('/\bestimates?\b/i', $e['summary']) || stripos($e['desc'], 'Booked by') !== false;
    // Not a visit: to-do style events like "Send estimate to Bob" or "Write Smith estimate".
    if (preg_match('/\b(send|email|text|write|create|finish|follow|review|call)\b/i', $e['summary'])) $isEstimate = false;
    if (!$isEstimate) continue;
    $events[] = $e;
}
if (!$events) exit;

// 3. Already reminded?
$doneFile = gh_private_dir() . '/estimate-reminded.json';
$done = is_file($doneFile) ? (array)json_decode((string)@file_get_contents($doneFile), true) : [];
$done = array_filter($done, fn($t) => $t > $now - 30 * 86400);

foreach ($events as $e) {
    $id = $e['uid'] . '@' . $e['start']->getTimestamp();
    if (isset($done[$id])) continue;

    // Phone: first US number in the description (then the title).
    $phone = '';
    if (preg_match('/(?:\+?1[\s.\-]?)?\(?\d{3}\)?[\s.\-]?\d{3}[\s.\-]?\d{4}/', $e['desc'] . "\n" . $e['summary'], $pm)) $phone = gh_e164($pm[0]);
    if ($phone === '' || $phone === GH_FROM_NUMBER) { er_log("no phone for \"{$e['summary']}\" - skipped"); $done[$id] = $now; continue; }

    // First name: "Estimate – Barb Decker (...)" / "... (Barb Decker)" / line after "Booked by".
    $name = '';
    if (preg_match('/^\s*estimate\s*[–\-:]\s*([^(\n]+)/iu', $e['summary'], $nm)) $name = $nm[1];
    elseif (preg_match('/Booked by\s*\n\s*([^\n]+)/i', $e['desc'], $nm)) $name = $nm[1];
    elseif (preg_match('/\(([^)]+)\)\s*$/', $e['summary'], $nm)) $name = $nm[1];
    $first = trim(explode(' ', trim(preg_replace('/[^\p{L}\'\- ]/u', '', $name)))[0] ?? '');
    $greet = $first !== '' ? 'Hi ' . mb_convert_case(mb_strtolower($first), MB_CASE_TITLE) . ', ' : 'Hi, ';

    $local = clone $e['start'];
    $local->setTimezone(new DateTimeZone(GH_TZ));
    $time = $local->format('g:i');

    $text = $greet . "just a reminder I'll be stopping by around $time today for your estimate. See you soon!" . GH_SIGNOFF;

    $ok = gh_send_text($phone, $text, $key);
    $done[$id] = $now;
    er_log(($ok ? 'sent' : 'FAILED') . " to $phone for \"{$e['summary']}\" at $time");
    if (!$ok) gh_tell_connor('Estimate reminder did not send: ' . $e['summary'],
        "The 1-hour reminder text for \"{$e['summary']}\" at $time did not go through. You may want to text them yourself.\n\nPhone: $phone\n");
}
@file_put_contents($doneFile, json_encode($done), LOCK_EX);
