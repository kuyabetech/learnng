<?php
// zoom.php - FIXED: Server-to-Server OAuth (2025–2026 standard)

// === Replace these with your REAL Server-to-Server OAuth credentials ===
define('ZOOM_ACCOUNT_ID',   'AcsqCHS4TAySIQamqpRJSA');   // ← your existing Account ID is correct
define('ZOOM_CLIENT_ID',    'T0kn_ewSKKtC3vqTWtdgw');
define('ZOOM_CLIENT_SECRET','Nex3SdtBEp1Si2GDVvTVKUdq6lVyuW14');

/**
 * Get fresh OAuth access token
 * Call this before every API request (tokens expire ~1 hour)
 */
function getZoomAccessToken() {
    $url = "https://zoom.us/oauth/token?grant_type=account_credentials&account_id=" . urlencode(ZOOM_ACCOUNT_ID);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_USERPWD        => ZOOM_CLIENT_ID . ":" . ZOOM_CLIENT_SECRET,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        error_log("Zoom OAuth token failed - HTTP $httpCode: $response");
        return false;
    }

    $data = json_decode($response, true);
    return $data['access_token'] ?? false;
}

/**
 * Create Zoom meeting (replaces your old function)
 */
function createZoomMeeting($topic, $start_time, $duration = 60, $timezone = 'Africa/Lagos') {
    $accessToken = getZoomAccessToken();
    if (!$accessToken) {
        return ['error' => 'Failed to obtain Zoom access token. Check Client ID/Secret and Account ID.'];
    }

    // Convert to UTC
    $local = new DateTime($start_time, new DateTimeZone($timezone));
    $local->setTimezone(new DateTimeZone('UTC'));
    $utc_time = $local->format('Y-m-d\TH:i:s\Z');

    $payload = [
        'topic'      => $topic,
        'type'       => 2, // Scheduled meeting
        'start_time' => $utc_time,
        'duration'   => $duration,
        'timezone'   => $timezone,
        'settings'   => [
            'host_video'        => true,
            'participant_video' => true,
            'join_before_host'  => false,
            'mute_upon_entry'   => true,
            'waiting_room'      => true,
        ]
    ];

    $ch = curl_init('https://api.zoom.us/v2/users/me/meetings');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ],
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 201) {
        return json_decode($response, true);
    }

    error_log("Zoom meeting creation failed - HTTP $httpCode: $response");
    return ['error' => "Failed to create meeting (HTTP $httpCode). Check error log."];
}

// ─── Example usage ───
$meeting = createZoomMeeting(
    "Live Class: Web Development",
    "2026-02-01 14:00:00", // your local time
    90                     // minutes
);

if (isset($meeting['error'])) {
    echo "<h2>Error:</h2><pre>" . htmlspecialchars($meeting['error']) . "</pre>";
} else {
    echo "<h2>Meeting Created Successfully</h2>";
   // echo "<p>Join URL: <a href='{$meeting['join_url']}'>{$meeting['join_url']}</a></p>";
   // echo "<p>Host Start URL: <a href='{$meeting['start_url']}'>{$meeting['start_url']}</a></p>";
}
?>