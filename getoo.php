<?php
declare(strict_types=1);
/**
 * generate.php — Generator Playlist M3U Statis untuk GitHub Actions
 * Mengadopsi struktur #EXTINF, #EXTVLCOPT, dan URL siaran ala sync_rbtv.py
 */

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
function to_upper(string $text): string {
    return function_exists('mb_strtoupper') ? mb_strtoupper($text, 'UTF-8') : strtoupper($text);
}

const API                   = 'https://apis-data10.tcllu137fien.ru';
const ORIGIN                = 'https://www.rbtv77.com';
const API_UA                = 'rbapp/--dg-snd-tv-323/3.0.323/android_10/10/Brand_model_arm64-v8a/Asia/Jakarta/en';
const REF1                  = 'https://mimi01eo.fut0newsiryroquite.cfd/';
const REF2                  = 'https://teagan01bp.mvksstick9uq6cprotection.cfd/';
const MEDIA_UA              = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Mobile Safari/537.36';
const DIGIT                 = '1';
const LANG                  = 34;
const FALLBACK_VIDEO_URL    = 'https://github.com/rohmanabdu/cloudd/raw/refs/heads/main/upcoming.mp4';
const DONATION_LOGO_URL     = 'https://static.vecteezy.com/system/resources/previews/054/224/335/non_2x/charity-icon-colored-outline-icon-style-hand-giving-money-icon-related-to-donation-and-charity-donation-elements-illustration-vector.jpg';
const DONATION_VIDEO_URL    = 'https://github.com/rohmanabdu/cloudd/raw/refs/heads/main/awal.mp4';
const DEFAULT_LOGO          = 'https://defira.my.id/sett/ev-kecil.webp';
const LOGO_WORKER_URL       = 'https://rbtv-superfull.gbrn.workers.dev/datarbtv';
const M3U_OUTPUT_FILE       = __DIR__ . '/rama_cachee.m3u';
const UPCOMING_DIR          = __DIR__ . '/segera';
const UPCOMING_M3U_FILE     = __DIR__ . '/segera/rama_upcoming.m3u';
const UPCOMING_WINDOW_MIN   = 30;
const MAX_STREAMS_PER_MATCH = 3;

// Kosongkan jika ingin memakai URL stream terverifikasi langsung;
// isi dengan URL worker/resolver (mis. 'https://worker-anda.workers.dev') jika memakai resolver eksternal.
const RESOLVER_BASE_URL     = '';

const SPORT_BUCKETS = [0, 1, 2, 3, 4, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 90];

const SPORT_LABEL = [
    0  => '📺 UMUM',
    1  => '⚽ SEPAK BOLA',
    2  => '🏀 BASKET',
    3  => '🎾 TENIS',
    4  => '⚾ BASEBALL',
    6  => '🏏 KRIKET',
    7  => '🏎️ MOTORSPORT',
    8  => '🏉 RUGBY',
    9  => '🏈 NFL',
    10 => '⚽ AUSTRALIAN FOOTBALL',
    11 => '🏑 HOKI',
    12 => '🏸 BADMINTON',
    13 => '🏐 VOLI',
    14 => '🥊 KICKBOXING',
    15 => '🚴 CYCLING',
    16 => '🤾 HANDBALL',
    90 => '⛳ GOLF',
];

/* ---------- HTTP Helpers ---------- */
function make_curl_handle(string $url, array $hdr, int $to = 10) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_TIMEOUT        => $to,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER     => $hdr,
        CURLOPT_ENCODING       => '',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    return $ch;
}

function http_get(string $url, array $hdr, int $to = 10): array {
    $ch = make_curl_handle($url, $hdr, $to);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body === false ? '' : $body];
}

function http_multi_get(array $requests, int $to = 10): array {
    if (empty($requests)) return [];
    $mh = curl_multi_init();
    $handles = [];
    foreach ($requests as $key => $req) {
        $ch = make_curl_handle($req['url'], $req['hdr'], $to);
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = $ch;
    }

    $running = null;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 0.15);
        }
    } while ($running > 0 && $status === CURLM_OK);

    $results = [];
    foreach ($handles as $key => $ch) {
        $body = curl_multi_getcontent($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $results[$key] = ['code' => $code, 'body' => $body === false ? '' : $body];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $results;
}

function api_get(string $path): array {
    return http_get(API . $path, ['User-Agent: ' . API_UA, 'origin: ' . ORIGIN], 10);
}

/* ---------- Referer & Geo ---------- */
function rb_referer(): string {
    static $ref = null;
    if ($ref !== null) return $ref;
    $ref = REF2;
    $r = api_get('/api/common/params');
    if ($r['code'] === 200 && $r['body'] !== '') {
        $plain = '';
        for ($i = 0, $n = strlen($r['body']); $i < $n; $i++) {
            $v = ord($r['body'][$i]);
            $plain .= ($v >= 33 && $v <= 126) ? chr(33 + (($v - 33 + 47) % 94)) : $r['body'][$i];
        }
        $j = json_decode($plain, true);
        if (is_array($j) && isset($j['common:p2p:v3'])) {
            $p = json_decode((string) $j['common:p2p:v3'], true);
            $rr = $p['basicConfig']['rbHeaders']['referer'] ?? '';
            if (is_string($rr) && str_starts_with($rr, 'https://')) $ref = $rr;
        }
    }
    return $ref;
}

function geo(): array {
    static $g = null;
    if ($g !== null) return $g;
    $r = api_get('/api/user/info');
    $p = pb_payload($r['body']);
    $g = ['continent' => 'AS', 'country' => 'ID'];
    if ($p !== null) {
        $g['continent'] = pb_str($p, 3, 'AS');
        $g['country']   = pb_str($p, 2, 'ID');
    }
    return $g;
}

/* ---------- Protobuf Mini-Parser ---------- */
function pb_read_varint(string $b, int &$i) {
    $x = 0; $sh = 0; $n = strlen($b);
    while ($i < $n) { $c = ord($b[$i++]); $x |= ($c & 0x7F) << $sh; if (!($c & 0x80)) return $x; $sh += 7; if ($sh > 63) return $x; }
    return $x;
}
function pb_parse(string $b): array {
    $out = []; $i = 0; $n = strlen($b);
    while ($i < $n) {
        $key = pb_read_varint($b, $i); $f = $key >> 3; $w = $key & 7;
        if ($f < 1 || $i > $n) break;
        if ($w === 0)      $out[] = [$f, 0, pb_read_varint($b, $i)];
        elseif ($w === 2)  { $l = pb_read_varint($b, $i); if ($i + $l > $n) break; $out[] = [$f, 2, substr($b, $i, $l)]; $i += $l; }
        elseif ($w === 5)  { if ($i + 4 > $n) break; $out[] = [$f, 5, substr($b, $i, 4)]; $i += 4; }
        elseif ($w === 1)  { if ($i + 8 > $n) break; $out[] = [$f, 1, substr($b, $i, 8)]; $i += 8; }
        else break;
    }
    return $out;
}
function pb_all(array $m, int $f): array { $o = []; foreach ($m as $e) if ($e[0] === $f) $o[] = $e[2]; return $o; }
function pb_var(array $m, int $f, int $d = 0) { foreach ($m as $e) if ($e[0] === $f && $e[1] === 0) return (int) $e[2]; return $d; }
function pb_str(array $m, int $f, string $d = ''): string { foreach ($m as $e) if ($e[0] === $f && $e[1] === 2) return (string) $e[2]; return $d; }
function pb_msg(array $m, int $f): array { $a = pb_all($m, $f); return $a ? pb_parse($a[0]) : []; }
function pb_payload(string $body): ?array {
    $r = pb_parse($body);
    $d = pb_all($r, 10);
    return $d ? pb_parse($d[0]) : null;
}

/* ---------- Decode Stream URL ---------- */
function rot14(string $s): string {
    $o = '';
    for ($i = 0, $len = strlen($s); $i < $len; $i++) {
        $c = $s[$i]; $v = ord($c);
        $o .= ($v >= 33 && $v < 127) ? chr(((($v + 14) % 94) + 33)) : $c;
    }
    return $o;
}
function decode_stream_url(string $enc): string { return substr(rot14($enc), 8); }

/* ---------- Worker Logos ---------- */
function parse_worker_logos(?string $body): array {
    $byId = []; $byName = [];
    if ($body !== null && $body !== '') {
        $json = json_decode($body, true);
        if (is_array($json) && !empty($json['data']) && is_array($json['data'])) {
            foreach ($json['data'] as $item) {
                $mId      = (int) ($item['matchId'] ?? 0);
                $compRaw  = trim((string) ($item['competition'] ?? ''));
                $compName = strtolower($compRaw);
                $compLogo = (!empty($item['competitionLogo']) && is_string($item['competitionLogo']))
                    ? trim($item['competitionLogo']) : '';

                if ($compName !== '' && $compLogo !== '') $byName[$compName] = $compLogo;

                $homeLogo = ''; $awayLogo = '';
                if (!empty($item['teams']) && is_array($item['teams'])) {
                    if (!empty($item['teams'][0]['logo']) && is_string($item['teams'][0]['logo'])) {
                        $homeLogo = trim($item['teams'][0]['logo']);
                        $t0Name   = strtolower(trim((string) ($item['teams'][0]['name'] ?? '')));
                        if ($t0Name !== '') $byName[$t0Name] = $homeLogo;
                    }
                    if (!empty($item['teams'][1]['logo']) && is_string($item['teams'][1]['logo'])) {
                        $awayLogo = trim($item['teams'][1]['logo']);
                        $t1Name   = strtolower(trim((string) ($item['teams'][1]['name'] ?? '')));
                        if ($t1Name !== '') $byName[$t1Name] = $awayLogo;
                    }
                }
                if ($mId > 0) {
                    $byId[$mId] = [
                        'homeLogo'    => $homeLogo,
                        'awayLogo'    => $awayLogo,
                        'compLogo'    => $compLogo,
                        'competition' => $compRaw,
                    ];
                }
            }
        }
    }
    return ['byId' => $byId, 'byName' => $byName];
}

/* ---------- Parse Match List ---------- */
function parse_live_protobuf(string $body, int $bucket): array {
    $p = pb_payload($body);
    $out = [];
    if ($p !== null) {
        $now = time() * 1000;
        $maxUpcomingMs = UPCOMING_WINDOW_MIN * 60 * 1000;

        foreach (pb_all($p, 1) as $mm) {
            $m = pb_parse($mm);
            $id     = pb_var($m, 1);
            $realSp = pb_var($m, 2, $bucket);
            $ts     = pb_var($m, 3);
            $status = pb_var($m, 4, -1);
            if ($status < 0) $status = 0;
            if ($id <= 0 || $ts <= 0) continue;
            if ($realSp <= 0) $realSp = $bucket;

            if ($status === 10000) continue;
            if ($ts + 4 * 3600 * 1000 < $now) continue;

            $isLive = ($ts <= $now);
            $isUpcoming30m = (!$isLive && ($ts - $now) <= $maxUpcomingMs);

            if (!$isLive && !$isUpcoming30m) continue;

            $lg = pb_msg($m, 10);
            $league = '';
            foreach (pb_all($lg, 3) as $nm) { $n = pb_parse($nm); $s = pb_str($n, 2); if ($s !== '') { $league = $s; break; } }
            $logo = pb_str($lg, 4);

            $home = ''; $away = ''; $disp = '';
            $homeLogo = ''; $awayLogo = '';
            foreach (pb_all($m, 30) as $cm) {
                $c2 = pb_parse($cm);
                if ($c2 && pb_str($c2, 2) !== '' && !$disp) $disp = pb_str($c2, 2);
                if (!isset($c2[0])) continue;
                $has = false; foreach ($c2 as $e) if ($e[0] === 10) { $has = true; break; }
                if (!$has) continue;
                $sub = pb_msg($c2, 10);
                $tn = '';
                foreach (pb_all($sub, 3) as $nm2) { $n2 = pb_parse($nm2); $s2 = pb_str($n2, 2); if ($s2 !== '') { $tn = $s2; break; } }
                if ($tn === '') continue;

                $tl = pb_str($sub, 4);
                if ($tl === '') $tl = pb_str($sub, 5);
                if ($tl !== '' && !str_starts_with($tl, 'http')) $tl = '';

                if ($home === '') {
                    $home = $tn; $homeLogo = $tl;
                } elseif ($away === '') {
                    $away = $tn; $awayLogo = $tl;
                }
            }

            $out[] = [
                'id' => $id, 'sport' => $realSp, 'bucket' => $bucket, 'ts' => $ts, 'live' => $isLive,
                'home' => $home, 'away' => $away, 'disp' => $disp,
                'league' => $league, 'logo' => $logo,
                'homeLogo' => $homeLogo, 'awayLogo' => $awayLogo,
            ];
        }
    }
    return $out;
}

/* ---------- Cek Apakah URL Benar-Benar M3U8 Valid (#EXTM3U) ---------- */
function is_valid_m3u8_body(string $body, int $code): bool {
    if ($code !== 200 || $body === '') return false;
    $trimmed = ltrim($body);
    if (stripos($trimmed, '<html') === 0 || stripos($trimmed, '<!doctype') === 0 || stripos($trimmed, 'Forbidden') === 0) {
        return false;
    }
    return str_starts_with($trimmed, '#EXTM3U');
}

function verify_m3u8_urls_parallel(array $candidates, string $ref): array {
    if (empty($candidates)) return [];

    $headers = [
        'User-Agent: ' . MEDIA_UA,
        'origin: ' . rtrim($ref !== '' ? $ref : REF1, '/'),
    ];
    if ($ref !== '') {
        $headers[] = 'Referer: ' . $ref;
    }

    $requests = [];
    foreach ($candidates as $key => $url) {
        $requests[$key] = ['url' => $url, 'hdr' => $headers];
    }

    $responses = http_multi_get($requests, 6);
    $valid = [];
    foreach ($responses as $key => $res) {
        if (is_valid_m3u8_body($res['body'] ?? '', (int) ($res['code'] ?? 0))) {
            $valid[$key] = $candidates[$key];
        }
    }
    return $valid;
}

/* ---------- Resolve & Verifikasi Stream URLs Secara Paralel ---------- */
function resolve_verified_live_streams(array $liveRows, string $ref): array {
    if (empty($liveRows)) return [];

    $apiHeaders = ['User-Agent: ' . API_UA, 'origin: ' . ORIGIN];
    $g = geo();

    $detailReqs = [];
    foreach ($liveRows as $mt) {
        $id = (int) $mt['id'];
        $sp = (int) $mt['sport'];
        $sf = '/sfver' . substr(md5($id . '_' . $sp), 0, 6);
        $detailReqs[$id] = [
            'url' => API . $sf . '/api/match/detail?matchId=' . $id . '&language=' . LANG . '&sportType=' . $sp . '&stream=true',
            'hdr' => $apiHeaders,
        ];
    }
    $detailRes = http_multi_get($detailReqs, 8);

    $streamReqs = [];
    $streamMeta = [];
    foreach ($liveRows as $mt) {
        $id = (int) $mt['id'];
        $sp = (int) $mt['sport'];
        $res = $detailRes[$id] ?? ['code' => 0, 'body' => ''];
        if ($res['code'] !== 200 || $res['body'] === '') continue;

        $p = pb_payload($res['body']);
        if ($p === null) continue;

        $streams = [];
        foreach (pb_all($p, 2) as $sm) {
            $s = pb_parse($sm);
            $streams[] = [
                'streamId' => pb_var($s, 1),
                'siteType' => pb_var($s, 9),
                'prio'     => pb_var($s, 8),
            ];
        }
        usort($streams, static function ($a, $b) { return $a['prio'] <=> $b['prio']; });

        $picked = array_slice($streams, 0, MAX_STREAMS_PER_MATCH);
        foreach ($picked as $idx => $st) {
            $reqKey = $id . '_' . $idx;
            $q = '/api/stream/detail?matchId=' . $id . '&sportType=' . $sp . '&streamId=' . $st['streamId']
               . '&siteType=' . $st['siteType'] . '&continent=' . urlencode($g['continent']) . '&country=' . urlencode($g['country'])
               . '&digit=' . DIGIT . '&withOriginal=false';
            $streamReqs[$reqKey] = [
                'url' => API . $q,
                'hdr' => $apiHeaders,
            ];
            $streamMeta[$reqKey] = ['matchId' => $id, 'idx' => $idx];
        }
    }

    $streamRes = http_multi_get($streamReqs, 8);

    $candidates = [];
    foreach ($streamRes as $reqKey => $res) {
        if ($res['code'] !== 200 || $res['body'] === '') continue;
        $p = pb_payload($res['body']);
        if ($p === null) continue;

        foreach (pb_all($p, 2) as $sm) {
            $s = pb_parse($sm);
            $enc = pb_str($s, 4);
            if ($enc !== '') {
                $decoded = trim(decode_stream_url($enc));
                if (preg_match('#^https?://#i', $decoded) === 1) {
                    $candidates[$reqKey] = $decoded;
                }
                break;
            }
        }
    }

    $verifiedUrls = verify_m3u8_urls_parallel($candidates, $ref);

    $resolvedByMatch = [];
    foreach ($streamMeta as $reqKey => $meta) {
        if (!isset($verifiedUrls[$reqKey])) continue;
        $mId = $meta['matchId'];
        $idx = $meta['idx'];
        if (!isset($resolvedByMatch[$mId]) || $idx < $resolvedByMatch[$mId]['idx']) {
            $resolvedByMatch[$mId] = ['idx' => $idx, 'url' => $verifiedUrls[$reqKey]];
        }
    }

    $final = [];
    foreach ($resolvedByMatch as $mId => $info) {
        $final[$mId] = $info['url'];
    }
    return $final;
}

/* ---------- Helper Formatting & Logos ---------- */
function wib(int $ms): array {
    $t = intdiv($ms, 1000) + 7 * 3600;
    return [gmdate('H:i', $t), gmdate('d/m/Y', $t)];
}

function sport_category(array $mt): string {
    $sp = (int) ($mt['sport'] ?? 0);
    if (isset(SPORT_LABEL[$sp])) return to_upper(SPORT_LABEL[$sp]);
    $bk = (int) ($mt['bucket'] ?? 0);
    if (isset(SPORT_LABEL[$bk])) return to_upper(SPORT_LABEL[$bk]);
    return to_upper(SPORT_LABEL[0]);
}

function event_label(array $mt, array $wItem = []): string {
    $event = trim((string) ($mt['league'] ?? ''));
    if ($event === '' && !empty($wItem['competition'])) {
        $event = trim((string) $wItem['competition']);
    }
    if ($event !== '') {
        $event = preg_replace('/[\r\n"]+/', ' ', $event);
        return to_upper(trim((string) $event));
    }
    return sport_category($mt);
}

function donation_entry(string $group): string {
    $upperGroup = to_upper($group);
    $upperName  = to_upper('Donasi ++');
    $safeGroup  = str_replace('"', '&quot;', $upperGroup);
    $safeLogo   = str_replace('"', '&quot;', DONATION_LOGO_URL);
    return '#EXTINF:-1 tvg-id="" tvg-name="' . $upperName . '" tvg-logo="' . $safeLogo . '" group-title="' . $safeGroup . '",' . $upperName . "\n"
         . DONATION_VIDEO_URL . "\n\n";
}

function resolve_match_logo(array $mt, array $wItem, array $byName, string $group): string {
    $homeKey   = strtolower(trim($mt['home'] ?: ''));
    $awayKey   = strtolower(trim($mt['away'] ?: ''));
    $leagueKey = strtolower(trim($group));

    $homeLogo = ($wItem['homeLogo'] ?? '') !== '' ? $wItem['homeLogo'] : (($mt['homeLogo'] ?? '') !== '' ? $mt['homeLogo'] : ($byName[$homeKey] ?? ''));
    $awayLogo = ($wItem['awayLogo'] ?? '') !== '' ? $wItem['awayLogo'] : (($mt['awayLogo'] ?? '') !== '' ? $mt['awayLogo'] : ($byName[$awayKey] ?? ''));

    $homeLogo = preg_replace('/!w\d+/', '', trim((string) $homeLogo));
    $awayLogo = preg_replace('/!w\d+/', '', trim((string) $awayLogo));

    if ($homeLogo !== '' && $awayLogo !== '') {
        $logo = "https://defira.my.id/logox/buat3.php?home=" . urlencode($homeLogo) . "&away=" . urlencode($awayLogo);
    } else {
        $compFallback = ($wItem['compLogo'] ?? '') !== '' ? $wItem['compLogo'] : (trim((string) ($mt['logo'] ?? '')) !== '' ? trim((string) $mt['logo']) : ($byName[$leagueKey] ?? ''));
        $compFallback = preg_replace('/!w\d+/', '', trim((string) $compFallback));
        $logo = $homeLogo ?: ($awayLogo ?: $compFallback);
    }

    return $logo !== '' ? $logo : DEFAULT_LOGO;
}

/* ---------- Blok #EXTINF, #EXTVLCOPT & URL Siaran (Pola sync_rbtv.py) ---------- */
function build_stream_url(int $matchId, int $sport, string $verifiedStreamUrl): string {
    $resolver = rtrim(RESOLVER_BASE_URL, '/');
    if ($resolver !== '') {
        $token = rtrim(strtr(base64_encode($matchId . ':' . $sport), '+/', '-_'), '=');
        return $resolver . '/live/' . $token . '.m3u8?s=0';
    }
    return $verifiedStreamUrl;
}

function render_m3u_item(
    string $tvgId,
    string $title,
    string $logoUrl,
    string $groupTitle,
    string $streamUrl,
    string $ref
): string {
    $safeTvgId = str_replace('"', '&quot;', $tvgId);
    $safeName  = str_replace('"', '&quot;', $title);
    $safeLogo  = str_replace('"', '&quot;', $logoUrl);
    $safeGroup = str_replace('"', '&quot;', $groupTitle);

    $lines = [
        '#EXTINF:-1 tvg-id="' . $safeTvgId . '" tvg-name="' . $safeName . '" tvg-logo="' . $safeLogo . '" group-title="' . $safeGroup . '",' . $title,
    ];
    if ($ref !== '') {
        $lines[] = '#EXTVLCOPT:http-referrer=' . $ref;
    }
    if (MEDIA_UA !== '') {
        $lines[] = '#EXTVLCOPT:http-user-agent=' . MEDIA_UA;
    }
    $lines[] = $streamUrl;
    $lines[] = '';

    return implode("\n", $lines) . "\n";
}

/* ---------- Eksekusi Utama ---------- */
echo "[" . date('Y-m-d H:i:s') . "] Mengambil daftar pertandingan...\n";

$requests = [];
$apiHeaders = ['User-Agent: ' . API_UA, 'origin: ' . ORIGIN];

foreach (SPORT_BUCKETS as $b) {
    $sf = '/sfver' . substr(md5((string) $b), 0, 6);
    $requests['b_' . $b] = [
        'url' => API . $sf . '/api/match/live?language=' . LANG . '&sportType=' . $b . '&stream=true',
        'hdr' => $apiHeaders,
    ];
}
$requests['worker'] = [
    'url' => LOGO_WORKER_URL,
    'hdr' => ['User-Agent: ' . MEDIA_UA, 'Accept: application/json'],
];

$responses = http_multi_get($requests, 10);
$workerData = parse_worker_logos($responses['worker']['body'] ?? '');
$byId   = $workerData['byId'];
$byName = $workerData['byName'];

$seenLive = []; $seenUpcoming = [];
$liveRows = []; $upcomingRows = [];

foreach (SPORT_BUCKETS as $b) {
    $res = $responses['b_' . $b] ?? ['code' => 0, 'body' => ''];
    if ($res['code'] === 200 && $res['body'] !== '') {
        foreach (parse_live_protobuf($res['body'], $b) as $mt) {
            $id = (int) $mt['id'];
            if (!empty($mt['live'])) {
                if (!isset($seenLive[$id])) { $seenLive[$id] = 1; $liveRows[] = $mt; }
            } else {
                if (!isset($seenUpcoming[$id])) { $seenUpcoming[$id] = 1; $upcomingRows[] = $mt; }
            }
        }
    }
}

$ref = rb_referer();
$streamUrls = resolve_verified_live_streams($liveRows, $ref);

$verifiedLiveRows = [];
foreach ($liveRows as $mt) {
    $id = (int) $mt['id'];
    if (!empty($streamUrls[$id])) {
        $verifiedLiveRows[] = $mt;
    }
}

echo "Ditemukan: " . count($liveRows) . " LIVE mentah -> " . count($verifiedLiveRows) . " LIVE valid (#EXTM3U), " . count($upcomingRows) . " UPCOMING (<= 30m)\n";

$sorter = static function ($a, $b) {
    $evA = sport_category($a);
    $evB = sport_category($b);
    return strcasecmp($evA, $evB) ?: ($a['ts'] <=> $b['ts']);
};
usort($verifiedLiveRows, $sorter);
usort($upcomingRows, $sorter);

/* ---------- 1. Build Playlist Utama (rama_cachee.m3u) ---------- */
$outMain = "#EXTM3U\n";
$hasMain = false;
$addedDonasiMain = [];

foreach ($verifiedLiveRows as $mt) {
    $matchId = (int) $mt['id'];
    $sport   = (int) $mt['sport'];
    $verifiedUrl = $streamUrls[$matchId];

    $hasMain = true;
    [$hm, $dmy] = wib((int) $mt['ts']);
    $wItem   = $byId[$matchId] ?? [];
    $home    = to_upper($mt['home'] ?: '');
    $away    = to_upper($mt['away'] ?: '');
    $teams   = ($home && $away) ? ($home . ' VS ' . $away) : to_upper($mt['disp'] ?: ('MATCH ' . $matchId));
    $group   = sport_category($mt);
    $event   = event_label($mt, $wItem);
    $liga    = ($event !== '' && strcasecmp($event, $group) !== 0) ? ' • ' . $event : '';
    $title   = to_upper('[ 🟢 LIVE ] ' . $teams . $liga . ' (' . $hm . ' WIB • ' . $dmy . ') - TIVORA TV');

    if (!isset($addedDonasiMain[$group])) {
        $addedDonasiMain[$group] = true;
        $outMain .= donation_entry($group);
    }

    $logo      = resolve_match_logo($mt, $wItem, $byName, $event);
    $streamUrl = build_stream_url($matchId, $sport, $verifiedUrl);
    $outMain  .= render_m3u_item('rbtv-' . $matchId, $title, $logo, $group, $streamUrl, $ref);
}

foreach ($upcomingRows as $mt) {
    $hasMain = true;
    [$hm, $dmy] = wib((int) $mt['ts']);
    $matchId = (int) $mt['id'];
    $wItem   = $byId[$matchId] ?? [];
    $home    = to_upper($mt['home'] ?: '');
    $away    = to_upper($mt['away'] ?: '');
    $teams   = ($home && $away) ? ($home . ' VS ' . $away) : to_upper($mt['disp'] ?: ('MATCH ' . $matchId));
    $group   = sport_category($mt);
    $event   = event_label($mt, $wItem);
    $liga    = ($event !== '' && strcasecmp($event, $group) !== 0) ? ' • ' . $event : '';
    $title   = to_upper('[ ⏳ SEGERA ] ' . $teams . $liga . ' (' . $hm . ' WIB • ' . $dmy . ') - TIVORA TV');

    if (!isset($addedDonasiMain[$group])) {
        $addedDonasiMain[$group] = true;
        $outMain .= donation_entry($group);
    }

    $logo     = resolve_match_logo($mt, $wItem, $byName, $event);
    $outMain .= render_m3u_item('rbtv-' . $matchId, $title, $logo, $group, FALLBACK_VIDEO_URL, '');
}

if (!$hasMain) {
    $defaultGroup = to_upper(SPORT_LABEL[0]);
    $outMain .= donation_entry($defaultGroup);
    $outMain .= render_m3u_item('rbtv-waiting', to_upper('Waiting Event - BG'), DEFAULT_LOGO, $defaultGroup, FALLBACK_VIDEO_URL, '');
}

file_put_contents(M3U_OUTPUT_FILE, $outMain);

/* ---------- 2. Build Playlist Upcoming (segera/rama_upcoming.m3u) ---------- */
if (!is_dir(UPCOMING_DIR)) {
    @mkdir(UPCOMING_DIR, 0775, true);
}

$outUp = "#EXTM3U\n";
$hasUp = false;
$addedDonasiUp = [];

foreach ($upcomingRows as $mt) {
    $hasUp = true;
    [$hm, $dmy] = wib((int) $mt['ts']);
    $matchId = (int) $mt['id'];
    $wItem   = $byId[$matchId] ?? [];
    $home    = to_upper($mt['home'] ?: '');
    $away    = to_upper($mt['away'] ?: '');
    $teams   = ($home && $away) ? ($home . ' VS ' . $away) : to_upper($mt['disp'] ?: ('MATCH ' . $matchId));
    $group   = sport_category($mt);
    $event   = event_label($mt, $wItem);
    $liga    = ($event !== '' && strcasecmp($event, $group) !== 0) ? ' • ' . $event : '';
    $title   = to_upper('⏳ [Upcoming] ' . $teams . $liga . ' (' . $hm . ' WIB • ' . $dmy . ') - BG');

    if (!isset($addedDonasiUp[$group])) {
        $addedDonasiUp[$group] = true;
        $outUp .= donation_entry($group);
    }

    $logo   = resolve_match_logo($mt, $wItem, $byName, $event);
    $outUp .= render_m3u_item('rbtv-' . $matchId, $title, $logo, $group, FALLBACK_VIDEO_URL, '');
}

if (!$hasUp) {
    $defaultGroup = to_upper(SPORT_LABEL[0]);
    $outUp .= donation_entry($defaultGroup);
    $outUp .= render_m3u_item('rbtv-waiting', to_upper('Waiting Event - BG'), DEFAULT_LOGO, $defaultGroup, FALLBACK_VIDEO_URL, '');
}

file_put_contents(UPCOMING_M3U_FILE, $outUp);
echo "Selesai generate playlist.\n";
