<?php
// Green Haven Outdoor Care - automatic first reply to brand-new leads who TEXT the business line.
//
// Quo calls this page (webhook, event "message.received") every time a text comes in.
// We never trust what the webhook says: we look the message up in Quo ourselves with the private API key.
//
// Sends Connor's first-reply text ONLY when ALL of these are true (Connor's rules, Nov 29, 2026):
//  - It's an incoming text to the business line from a normal US number (no short codes).
//  - The number is brand new: we have NEVER texted or called them, they've never called,
//    and their first text to us was less than 24 hours ago.
//  - We haven't already auto-replied to this number.
//  - AI reads everything they've sent and is CERTAIN it's a real request for landscaping /
//    hardscaping / lawn / cleanup work (not a friend, family, crew, vendor, spam, sales pitch,
//    job seeker, wrong number, or just "hi"). Anything less than certain = no text.
//  - It's not a snow lead (Connor handles those himself).
// After 8 PM the text waits until 7 AM (same queue as the website form).
// Website form replies are handled separately in quote.php and are unchanged.

require __DIR__ . '/lead-reply.php';

header('Content-Type: application/json');
header('X-Robots-Tag: noindex');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{}'; exit; }

$raw = file_get_contents('php://input');
$evt = json_decode((string)$raw, true);

// Answer Quo right away; do the work after.
echo '{"ok":true}';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

function qw_log($s) { gh_log('[text-lead] ' . $s); }

// Find the message id in the event (shape: {type, data:{object:{id, ...}}}).
$type = $evt['type'] ?? '';
$obj  = $evt['data']['object'] ?? [];
$msgId = (string)($obj['id'] ?? '');
if ($type !== 'message.received' || !preg_match('/^AC[A-Za-z0-9]+$/', $msgId)) exit;

$key = gh_quo_key();
if ($key === '') { qw_log('no Quo API key - skipped'); exit; }

// 1. Look the message up in Quo (proves it's real).
[$code, $res] = gh_quo('GET', '/v1/messages/' . rawurlencode($msgId), $key);
$m = $res['data'] ?? null;
if ($code !== 200 || !is_array($m)) { qw_log("lookup failed ($code) for $msgId"); exit; }
$from = (string)($m['from'] ?? '');
$to   = (array)($m['to'] ?? []);
if (($m['direction'] ?? '') !== 'incoming' || !in_array(GH_FROM_NUMBER, $to, true)) exit;
if (!preg_match('/^\+1\d{10}$/', $from)) { qw_log("not a US 10-digit number: $from"); exit; }

// One worker per number at a time, so two quick texts can't both trigger a reply.
$lockDir = gh_private_dir() . '/text-lead-locks';
if (!is_dir($lockDir)) @mkdir($lockDir, 0750, true);
$lock = fopen($lockDir . '/' . substr($from, 1) . '.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) exit;

// Give them a moment to finish typing (people often send 2-3 texts in a row).
sleep(15);

if (gh_recently_replied($from)) { qw_log("$from already auto-replied"); exit; }

// 2. Full history with this number.
[$c1, $hist] = gh_quo('GET', '/v1/messages?phoneNumberId=' . GH_QUO_LINE_ID
    . '&participants%5B%5D=' . rawurlencode($from) . '&maxResults=50', $key);
[$c2, $calls] = gh_quo('GET', '/v1/calls?phoneNumberId=' . GH_QUO_LINE_ID
    . '&participants%5B%5D=' . rawurlencode($from) . '&maxResults=5', $key);
if ($c1 !== 200 || $c2 !== 200) { qw_log("history check failed ($c1/$c2) for $from - not sending"); exit; }
$msgs = (array)($hist['data'] ?? []);
if (!empty($calls['data'])) { qw_log("$from has call history - known number, skipped"); exit; }

$incoming = [];
$oldest = time();
foreach ($msgs as $h) {
    if (($h['direction'] ?? '') !== 'incoming') { qw_log("$from: we've texted them before - skipped"); exit; }
    $t = strtotime((string)($h['createdAt'] ?? '')) ?: time();
    $oldest = min($oldest, $t);
    $incoming[$t . '-' . ($h['id'] ?? '')] = trim((string)($h['text'] ?? ''));
}
if (time() - $oldest > 86400) { qw_log("$from first texted over 24h ago - not a fresh lead, skipped"); exit; }
ksort($incoming);
$theirText = trim(implode("\n", array_filter($incoming)));
if ($theirText === '') { qw_log("$from: no text (picture only?) - skipped"); exit; }

// 3. AI screen. Must be CERTAIN.
$cfgFile = gh_private_dir() . '/chatbot-config.php';
$cfg = is_file($cfgFile) ? include $cfgFile : null;
if (!is_array($cfg) || empty($cfg['anthropic_api_key'])) { qw_log('no Anthropic key - not sending'); exit; }

$system = <<<TXT
You screen text messages sent to the business phone of Green Haven Outdoor Care, a landscaping and hardscaping company in Collegeville, PA (services: landscape design and plantings, paver patios, retaining walls, walkways and steps, fire pits / water features / lighting, drainage, lawn maintenance, leaf cleanup, mulch and spring cleanups, snow removal).
Decide if the sender is a NEW CUSTOMER asking for that kind of work (an estimate, a quote, pricing, availability, or "can you do X at my house/property").
Answer is_lead = false for: friends, family, crew, coworkers, people who know Connor personally ("hey man", "how are you", "it's Mike"), job seekers, vendors, suppliers, salespeople, marketing/SEO/loan/AI offers, surveys, scams, links, wrong numbers, delivery or payment notices, existing customers asking about a job already scheduled or done, bare greetings, and anything unclear.
Only say is_lead = true with confidence "certain" when the text plainly asks for landscaping/hardscaping/lawn/cleanup/snow work. If you have ANY doubt, use "unsure".
Reply with JSON only, no other text:
{"is_lead": true/false, "confidence": "certain" or "unsure", "is_snow": true/false (true if they ask about snow removal or plowing at all), "first_name": "their first name if they clearly gave it, else empty", "request": "what they want in a few plain lowercase words that fit after 'We would be happy to help with', e.g. 'a paver patio', 'a spring cleanup and mulch', 'your drainage problem'", "gave_address": true/false, "reason": "a few words"}
TXT;

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => ['content-type: application/json', 'anthropic-version: 2023-06-01', 'x-api-key: ' . $cfg['anthropic_api_key']],
    CURLOPT_POSTFIELDS     => json_encode([
        'model'      => $cfg['model'] ?? 'claude-haiku-5-5',
        'max_tokens' => 300,
        'system'     => $system,
        'messages'   => [['role' => 'user', 'content' => "Text messages from $from (oldest first):\n\n" . mb_substr($theirText, 0, 2000)]],
    ]),
]);
$out = curl_exec($ch);
$ac = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
$ans = json_decode((string)$out, true);
$txt = '';
foreach ((array)($ans['content'] ?? []) as $blk) if (($blk['type'] ?? '') === 'text') $txt .= $blk['text'];
if (preg_match('/\{.*\}/s', $txt, $mm)) $txt = $mm[0];
$v = json_decode($txt, true);
if ($ac !== 200 || !is_array($v)) { qw_log("AI check failed ($ac) for $from - not sending"); exit; }

$verdict = ($v['is_lead'] ?? false) ? 'lead' : 'not lead';
qw_log("$from AI: $verdict / " . ($v['confidence'] ?? '?') . ' / snow=' . json_encode($v['is_snow'] ?? null) . ' / ' . ($v['reason'] ?? ''));
if (($v['is_lead'] ?? false) !== true || ($v['confidence'] ?? '') !== 'certain') exit;
if (($v['is_snow'] ?? false) === true) exit;

// 4. Build the text (same voice as the website reply; asks for the address if they didn't give it).
$first = trim(preg_replace('/[^\p{L}\'\- ]/u', '', (string)($v['first_name'] ?? '')));
$first = $first !== '' ? mb_convert_case(mb_strtolower(explode(' ', $first)[0]), MB_CASE_TITLE) : '';
$req = trim(preg_replace('/[^\p{L}\p{N},&\'\- ]/u', '', mb_strtolower((string)($v['request'] ?? ''))));
if ($req === '' || mb_strlen($req) > 60) $req = 'your landscaping';

$text = 'Hi' . ($first !== '' ? " $first" : '') . ', this is Connor from Green Haven Outdoor Care. Thank you for reaching out! '
      . "We would be happy to help with $req. Do you have any time to meet and discuss details? "
      . 'You can pick a time that works for you here: ' . GH_BOOKING_LINK
      . ' If none of those times work, just reply with a day and time that is better for you.'
      . (($v['gave_address'] ?? false) ? '' : ' Could you also send me the property address?')
      . ' Thanks!';

$lead = ['name' => $first !== '' ? $first : 'Text lead', 'phone' => $from, 'email' => '', 'service' => $req,
         'contact_pref' => 'Text', 'custom_message' => $text, 'source' => 'Text to business line'];

// 5. Send now, or hold for 7 AM.
if (!gh_in_hours()) {
    $f = gh_private_dir() . '/lead-queue.json';
    $q = is_file($f) ? (array)json_decode((string)@file_get_contents($f), true) : [];
    $q[] = $lead;
    @file_put_contents($f, json_encode(array_values($q)), LOCK_EX);
    gh_recently_replied($from, true);   // reserve, so a second text overnight doesn't queue twice
    qw_log("$from queued for 7 AM");
    exit;
}
qw_log("$from -> " . gh_deliver($lead));
