<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
@ini_set('display_errors', '0');

define('CAR_HOST', 'http://101.109.240.50:88');
define('CAR_HLS',  'http://101.109.240.50:6604');
define('CAR_USER', 'admin');
define('CAR_PASS', 'Thep.625');

function proxyFetch(string $url, int $timeout = 20): ?string {
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
    ]);
    $body = curl_exec($c);
    $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    return ($code === 200 && $body !== false && $body !== '') ? $body : null;
}

$type = $_GET['type'] ?? '';

// ── Init: login + call getVideoDevice for every online device ─────────────────
if ($type === 'init') {
    header('Content-Type: application/json');
    $login = json_decode(proxyFetch(
        CAR_HOST . '/StandardApiAction_login.action?account=' . urlencode(CAR_USER) . '&password=' . urlencode(CAR_PASS)
    ) ?? '{}', true);
    if (($login['result'] ?? -1) !== 0 || empty($login['jsession'])) {
        echo json_encode(['ok' => false, 'error' => 'login failed']);
        exit;
    }
    $jsession = $login['jsession'];
    $devIds   = array_filter(array_map('trim', explode(',', $_GET['devIds'] ?? '')));

    // Fire all getVideoDevice calls in parallel via curl_multi
    $mh = curl_multi_init();
    $handles = [];
    foreach ($devIds as $did) {
        $ch = curl_init(CAR_HOST . '/StandardApiAction_getVideoDevice.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode($did));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_USERAGENT => 'Mozilla/5.0']);
        curl_multi_add_handle($mh, $ch);
        $handles[] = $ch;
    }
    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.5);
    } while ($running > 0);
    foreach ($handles as $ch) { curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    curl_multi_close($mh);

    echo json_encode(['ok' => true, 'jsession' => $jsession]);
    exit;
}

// ── m3u8: proxy playlist, rewrite segment URLs to go through this proxy ───────
if ($type === 'm3u8') {
    $devIdno  = preg_replace('/[^a-zA-Z0-9]/', '', $_GET['devIdno'] ?? '');
    $ch       = intval($_GET['ch']     ?? 0);
    $stream   = intval($_GET['stream'] ?? 1);
    $jsession = $_GET['jsession']      ?? '';

    $m3u8Url = CAR_HLS . '/hls/1_' . $devIdno . '_' . $ch . '_' . $stream . '.m3u8?JSESSIONID=' . urlencode($jsession);
    $body = proxyFetch($m3u8Url);
    if (!$body) {
        // Port 6604 may not be open for this device yet — call getVideoDevice and retry once
        proxyFetch(CAR_HOST . '/StandardApiAction_getVideoDevice.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode($devIdno), 10);
        sleep(2);
        $body = proxyFetch($m3u8Url, 25);
    }
    if (!$body) { http_response_code(502); exit; }

    $base = 'car_hls_proxy.php?type=ts&jsession=' . urlencode($jsession)
          . '&devIdno=' . rawurlencode($devIdno) . '&ch=' . $ch . '&stream=' . $stream . '&seg=';

    $out = [];
    foreach (array_map('trim', explode("\n", $body)) as $line) {
        $out[] = ($line !== '' && $line[0] !== '#') ? $base . rawurlencode($line) : $line;
    }

    header('Content-Type: application/vnd.apple.mpegurl');
    header('Cache-Control: no-store');
    echo implode("\n", $out);
    exit;
}

// ── ts: proxy a single segment ────────────────────────────────────────────────
if ($type === 'ts') {
    $devIdno  = preg_replace('/[^a-zA-Z0-9]/', '', $_GET['devIdno'] ?? '');
    $ch       = intval($_GET['ch']     ?? 0);
    $stream   = intval($_GET['stream'] ?? 1);
    $seg      = $_GET['seg']           ?? '';   // PHP auto-decodes the URL-encoding

    $tsUrl = CAR_HLS . '/hls/1_' . $devIdno . '_' . $ch . '_' . $stream . '/' . $seg;

    $c = curl_init($tsUrl);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'Mozilla/5.0']);
    $data = curl_exec($c);
    $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);

    if ($code !== 200 || !$data) { http_response_code(502); exit; }

    header('Content-Type: video/mp2t');
    header('Cache-Control: no-store');
    echo $data;
    exit;
}

http_response_code(400);
