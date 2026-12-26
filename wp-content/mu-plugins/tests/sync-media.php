<?php
/**
 * Integration regression tests against real WordPress and an isolated MySQL.
 * Run with PHP's mysqli, fileinfo and GD extensions, and a disposable MySQL
 * listening ONLY on 127.0.0.1:13307 (root with an empty password).
 * No local-site database, real gallery or external HTTP service is used.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 3);
$runtime = $root . '/.tmp/wps-sync-tests/run-' . bin2hex(random_bytes(4));
mkdir($runtime . '/content/mu-plugins', 0777, true);
mkdir($runtime . '/content/plugins', 0777, true);
mkdir($runtime . '/content/themes', 0777, true);
$database = 'wps_sync_test_' . bin2hex(random_bytes(4));
$connection = new mysqli('127.0.0.1', 'root', '', '', 13307);
$connection->query('CREATE DATABASE ' . $database . ' CHARACTER SET utf8mb4');

define('ABSPATH', $root . '/');
define('DB_HOST', '127.0.0.1:13307');
define('DB_NAME', $database);
define('DB_USER', 'root');
define('DB_PASSWORD', '');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
define('WP_CONTENT_DIR', $runtime . '/content');
define('WP_CONTENT_URL', 'http://sync-test.invalid/content');
define('WP_SITEURL', 'http://sync-test.invalid');
define('WP_HOME', 'http://sync-test.invalid');
define('WP_INSTALLING', true);
define('DISABLE_WP_CRON', true);
define('WP_DEBUG', true);
define('WP_DEBUG_DISPLAY', true);
define('WP_DEBUG_LOG', false);
define('SYNC_SITE_URL', 'http://receiver.invalid');
define('SYNC_AUTH_USER', 'test-admin');
define('SYNC_AUTH_PASS', 'test-only');
define('WP_TEMP_DIR', $runtime . '/');
$table_prefix = 'wp_';
$_SERVER['HTTP_HOST'] = 'sync-test.invalid';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require ABSPATH . 'wp-settings.php';

// No request is permitted to escape the test process.
$http_handler = null;
$requests = array();
add_filter('pre_http_request', function ($pre, $args, $url) use (&$http_handler, &$requests) {
    $data = isset($args['body']) ? json_decode($args['body'], true) : null;
    if (isset($args['body']) && preg_match('/name="metadata"\r\n\r\n(.*?)\r\n--/s', $args['body'], $match)) {
        $data = json_decode($match[1], true);
    }
    $requests[] = array($args['method'], $url, $data, $args);
    return $http_handler ? $http_handler($args, $url) : new WP_Error('test_network_blocked', 'No test HTTP handler');
}, 10, 3);
add_filter('pre_wp_mail', '__return_true');
require ABSPATH . 'wp-admin/includes/upgrade.php';
wp_install('Sync regression', 'test-admin', 'test@example.invalid', false, '', 'test-only-password');
wp_set_current_user(1);
register_post_type('gallery', array('public' => true, 'supports' => array('title', 'thumbnail')));
add_theme_support('post-thumbnails');
require dirname(__DIR__) . '/wp-sync-sites.php';
wps_sync_init();
$requests = array();

function check_sync($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}
function sync_request($body) {
    $request = new WP_REST_Request('POST');
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(wp_json_encode($body));
    return $request;
}
function sync_response($body, $status = 200) {
    return array('response' => array('code' => $status, 'message' => ''), 'body' => wp_json_encode($body), 'headers' => array());
}

$http_server = null;
try {
    $image = imagecreatetruecolor(640, 480);
    imagefill($image, 0, 0, imagecolorallocate($image, 180, 120, 150));
    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    imagedestroy($image);
    if (getenv('WPS_SYNC_TEST_IMAGE')) {
        $png = file_get_contents(getenv('WPS_SYNC_TEST_IMAGE'));
    }
    $media = array(
        'id' => 12449, 'post_title' => 'FOOT test', 'file_name' => 'FOOTベージュマグネットワンカラーHK.png',
        'mime_type' => 'image/png', 'file_data' => base64_encode($png),
        'post_date' => '2026-11-14 14:48:39',
        'meta' => array('_sync_started_at' => 1, '_sync_retry_attempt' => 4, '_wp_attachment_image_alt' => 'Test alt'),
    );
    $gallery = array(
        'id' => 12470, 'post_type' => 'gallery', 'post_title' => 'FOOT test gallery',
        'post_status' => 'publish', 'thumbnail_id' => 12449,
        'meta' => array('_thumbnail_id' => 12449, 'gallery_main_category' => 'guest', '_sync_retry_attempt' => 4),
    );

    $result = wps_sync_rest_post(sync_request($gallery));
    check_sync(is_wp_error($result) && $result->get_error_code() === 'missing_thumbnail' && !get_post(12470), 'Missing media rejects the post before creating a broken gallery');
    $result = wps_sync_rest_media(sync_request($media));
    check_sync(!is_wp_error($result) && $result->get_data()['attachment_id'] === 12449, 'Missing media is imported with its original ID');
    check_sync(wps_sync_media_is_ready(12449), 'Imported image has a real file and local thumbnail metadata');
    check_sync(!get_post_meta(12449, '_sync_retry_attempt', true) && !wps_sync_is_syncing(12449), 'Remote retry and lock metadata never pollute local state');
    $result = wps_sync_rest_post(sync_request($gallery));
    check_sync(!is_wp_error($result) && get_post_thumbnail_id(12470) === 12449 && get_the_post_thumbnail_url(12470, 'large'), 'Gallery renders its thumbnail after missing media is restored');
    check_sync(count($requests) === 0, 'Inbound media and post do not echo back to the sender');

    $first_file = get_attached_file(12449);
    $file_count = count(glob(dirname($first_file) . '/*'));
    $result = wps_sync_rest_media(sync_request($media));
    check_sync(!is_wp_error($result) && get_attached_file(12449) === $first_file && count(glob(dirname($first_file) . '/*')) === $file_count, 'Repeated delivery reuses the same file without creating numbered copies');

    $meta = wp_get_attachment_metadata(12449);
    $thumbnail = dirname($first_file) . '/' . $meta['sizes']['thumbnail']['file'];
    unlink($thumbnail); // Only this test's isolated upload is removed.
    check_sync(!wps_sync_media_is_ready(12449), 'Missing thumbnail file is detected even if the media record exists');
    $result = wps_sync_rest_media(sync_request($media));
    check_sync(!is_wp_error($result) && is_file($thumbnail), 'Re-delivery regenerates a missing thumbnail');

    $bad_media = array_replace($media, array('file_data' => 'not-base64!'));
    $result = wps_sync_rest_media(sync_request($bad_media));
    check_sync(is_wp_error($result) && is_file($first_file) && !wps_sync_is_syncing(12449), 'Invalid payload preserves the good image and releases its lock');
    add_filter('wp_insert_post_empty_content', '__return_true');
    try {
        $result = wps_sync_rest_media(sync_request($media));
        check_sync(is_wp_error($result) && get_attached_file(12449) === $first_file && wps_sync_media_is_ready(12449), 'Database write failure during re-delivery preserves the existing image');
    } finally {
        remove_filter('wp_insert_post_empty_content', '__return_true');
    }
    check_sync(!wps_sync_is_syncing(12449), 'Database write failure releases the media lock');
    $result = wps_sync_rest_media(sync_request(array_replace($media, array('id' => 12470))));
    check_sync(is_wp_error($result) && $result->get_error_code() === 'id_conflict' && get_post_type(12470) === 'gallery', 'Media ID collision cannot overwrite a gallery');

    // Exercise actual PHP multipart parsing and is_uploaded_file(), not a mocked file array.
    $config = array();
    foreach (array('ABSPATH', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_CHARSET', 'DB_COLLATE',
        'WP_CONTENT_DIR', 'WP_CONTENT_URL', 'WP_SITEURL', 'WP_HOME', 'WP_INSTALLING', 'DISABLE_WP_CRON',
        'SYNC_SITE_URL', 'SYNC_AUTH_USER', 'SYNC_AUTH_PASS', 'WP_TEMP_DIR') as $name) {
        $config[$name] = constant($name);
    }
    file_put_contents($runtime . '/http-config.json', wp_json_encode($config));
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $command = array(PHP_BINARY, '-d', 'extension_dir=' . ini_get('extension_dir'));
    foreach (array('mysqli', 'gd', 'fileinfo', 'mbstring') as $extension) {
        $command[] = '-d';
        $command[] = 'extension=' . $extension;
    }
    $command = array_merge($command, array('-S', $address, __DIR__ . '/fixtures/media-router.php'));
    $http_server = proc_open($command, array(0 => array('pipe', 'r'),
        1 => array('file', $runtime . '/http.log', 'a'), 2 => array('file', $runtime . '/http.log', 'a')),
        $pipes, $root, array_merge(getenv(), array('WPS_SYNC_TEST_CONFIG' => $runtime . '/http-config.json')),
        array('bypass_shell' => true, 'create_new_console' => false));
    check_sync(is_resource($http_server), 'Loopback multipart test server starts');
    fclose($pipes[0]);
    for ($i = 0; $i < 100; $i++) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $errstr, 0.1);
        if ($probe) { fclose($probe); break; }
        usleep(50000);
    }
    check_sync($i < 100, 'Loopback multipart test server accepts connections');
    $http_handler = function ($args) use ($address) {
        $headers = array();
        foreach ($args['headers'] as $name => $value) { $headers[] = $name . ': ' . $value; }
        $context = stream_context_create(array('http' => array('method' => 'POST',
            'header' => implode("\r\n", $headers), 'content' => $args['body'], 'ignore_errors' => true)));
        $body = file_get_contents('http://' . $address . '/sync/v1/media', false, $context);
        preg_match('/\s(\d{3})\s/', $http_response_header[0], $status);
        return array('response' => array('code' => (int) $status[1]), 'body' => $body, 'headers' => array());
    };
    $multipart_media = array_replace(wps_sync_get_media_data(12449), array('id' => 12480));
    $result = wps_sync_remote_request('media', 'POST', $multipart_media, $first_file);
    check_sync(is_array($result) && $result['attachment_id'] === 12480, 'Binary multipart request imports through the real WordPress REST route');
    clean_post_cache(12480);
    $multipart_file = get_attached_file(12480);
    check_sync(wps_sync_media_is_ready(12480) && hash_file('sha256', $multipart_file) === hash('sha256', $png), 'Multipart preserves every image byte and generates display metadata');
    check_sync(str_starts_with(basename($multipart_file), 'FOOTベージュマグネットワンカラーHK'), 'Multipart preserves the Japanese filename');
    check_sync(get_the_title(12480) === $media['post_title'] && get_post_meta(12480, '_wp_attachment_image_alt', true) === 'Test alt', 'Multipart preserves title and attachment metadata');
    $result = wps_sync_remote_request('media', 'POST', $multipart_media, $first_file);
    check_sync(is_array($result) && get_attached_file(12480) === $multipart_file, 'Multipart retry reuses the existing attachment');
    $multipart = wps_sync_build_media_request($multipart_media, $first_file);
    $corrupt = $http_handler(array('headers' => array('Content-Type' => $multipart['content_type'],
        'Authorization' => 'Basic ' . base64_encode(SYNC_AUTH_USER . ':' . SYNC_AUTH_PASS)),
        'body' => str_replace(hash('sha256', $png), str_repeat('0', 64), $multipart['body'])));
    check_sync($corrupt['response']['code'] === 400 && hash_file('sha256', $multipart_file) === hash('sha256', $png), 'Corrupted multipart transfer is rejected without changing the existing image');
    $spoofed = new WP_REST_Request('POST');
    $spoofed->set_body_params(array('metadata' => wp_json_encode($multipart_media)));
    $spoofed->set_file_params(array('file' => array('error' => UPLOAD_ERR_OK, 'tmp_name' => $first_file)));
    check_sync(is_wp_error(wps_sync_rest_media($spoofed)), 'Only actual PHP-uploaded temporary files are accepted');

    // Reproduce the original failure: source has media, receiver lacks it.
    $requests = array();
    $http_handler = function ($args, $url) {
        if ($args['method'] === 'GET') {
            return sync_response(array('success' => true, 'attachment_id' => 12449, 'ready' => false));
        }
        if (str_ends_with($url, '/media')) {
            return sync_response(array('success' => true, 'attachment_id' => 12449));
        }
        return sync_response(array('success' => true, 'post_id' => 12470));
    };
    check_sync(wps_sync_post(12470, get_post(12470), true), 'Re-saving a gallery sends its missing image before sending the post');
    check_sync(array_column($requests, 0) === array('GET', 'POST', 'POST') && str_ends_with($requests[1][1], '/media') && str_ends_with($requests[2][1], '/post'), 'Transfer order is media check, image, then gallery');
    check_sync(str_starts_with($requests[1][3]['headers']['Content-Type'], 'multipart/form-data;') &&
        !isset($requests[1][2]['file_data']) && strpos($requests[1][3]['body'], $png) !== false, 'Gallery recovery sends binary media instead of Base64 JSON');
    foreach ($requests as $request) {
        foreach (($request[2]['meta'] ?? array()) as $key => $value) {
            check_sync(!str_starts_with($key, '_sync_'), 'Outbound payload excludes internal state: ' . $key);
        }
    }
    check_sync(!wp_next_scheduled('wps_sync_retry', array(12449, 'media')) && !wp_next_scheduled('wps_sync_retry', array(12470, 'post')), 'Successful recovery clears retry jobs for image and gallery');

    $requests = array();
    $http_handler = function ($args, $url) {
        if ($args['method'] === 'GET') {
            return sync_response(array('success' => true, 'attachment_id' => 12449, 'ready' => false));
        }
        return new WP_Error('http_request_failed', 'Simulated connection failure');
    };
    check_sync(!wps_sync_post(12470, get_post(12470), true), 'Connection failure is not reported as sync success');
    check_sync(count($requests) === 3 && !str_ends_with($requests[2][1], '/post'), 'Failed image transfer never sends the gallery prematurely');
    $post_retry = wp_next_scheduled('wps_sync_retry', array(12470, 'post'));
    check_sync($post_retry && wp_next_scheduled('wps_sync_retry', array(12449, 'media')), 'Failed media and gallery are both queued for delayed retry');
    wps_sync_schedule_retry(12470, 'post');
    check_sync(wp_next_scheduled('wps_sync_retry', array(12470, 'post')) === $post_retry, 'Repeated failures do not duplicate or postpone a pending retry');
    $requests = array();
    $http_handler = function ($args) {
        return $args['method'] === 'GET'
            ? sync_response(array('success' => true, 'attachment_id' => 12449, 'ready' => false))
            : array('response' => array('code' => 403), 'body' => '', 'headers' => array());
    };
    check_sync(!wps_sync_post(12470, get_post(12470), true) && count($requests) === 2 &&
        wp_next_scheduled('wps_sync_retry', array(12449, 'media')), 'An empty HTTP 403 keeps the repair queued and does not send the gallery');
    $pagenow = 'post.php';
    $_GET['post'] = 12470;
    ob_start();
    wps_sync_admin_notice();
    check_sync(strpos(ob_get_clean(), '同期はまだ完了していません') !== false, 'Pending sync is visible in the editor instead of looking like complete success');

    $requests = array();
    $http_handler = function ($args, $url) {
        if ($args['method'] === 'GET') {
            return sync_response(array('success' => true, 'attachment_id' => 12449, 'ready' => true));
        }
        return sync_response(array('success' => true, 'post_id' => 12470));
    };
    remove_action('save_post', 'wps_sync_saved_post', 10);
    wp_update_post(array('ID' => 12470, 'post_title' => 'Latest title'));
    add_action('save_post', 'wps_sync_saved_post', 10, 3);
    wp_unschedule_event($post_retry, 'wps_sync_retry', array(12470, 'post'));
    do_action('wps_sync_retry', 12470, 'post');
    check_sync($requests[1][2]['post_title'] === 'Latest title' && count($requests) === 2, 'Cron retries the latest post and skips re-uploading a healthy image');
    check_sync(!wp_next_scheduled('wps_sync_retry', array(12470, 'post')), 'Successful Cron retry clears the scheduled job');
    ob_start();
    wps_sync_admin_notice();
    check_sync(ob_get_clean() === '', 'The pending warning disappears after confirmed sync success');
    unset($_GET['post']);

    $media_retry = wp_next_scheduled('wps_sync_retry', array(12449, 'media'));
    $http_handler = function () { return sync_response(array('success' => true, 'attachment_id' => 999)); };
    check_sync(!wps_sync_media(12449) && wp_next_scheduled('wps_sync_retry', array(12449, 'media')), 'HTTP 200 with the wrong media ID does not discard the retry');
    $http_handler = function () { return sync_response(array('success' => true, 'attachment_id' => 12449)); };
    wp_unschedule_event($media_retry, 'wps_sync_retry', array(12449, 'media'));
    do_action('wps_sync_retry', 12449, 'media');
    check_sync(!wp_next_scheduled('wps_sync_retry', array(12449, 'media')), 'Delayed media retry clears its job after confirmed success');

    $requests = array();
    $http_handler = function () { return sync_response(array('code' => 'syncing'), 400); };
    check_sync(!wps_sync_post(12470, get_post(12470), true) && count($requests) === 1 && wp_next_scheduled('wps_sync_retry', array(12470, 'post')), 'Busy receiver defers the gallery instead of dropping it or uploading over an active sync');
    wps_sync_clear_retry(12470, 'post');

    $requests = array();
    wps_sync_schedule_retry(999999, 'post');
    do_action('wps_sync_retry', 999999, 'post');
    check_sync(!wp_next_scheduled('wps_sync_retry', array(999999, 'post')) && !$requests, 'Retry for a deleted object is cancelled without recreating it');

    wps_sync_set_syncing(12449, true);
    check_sync(wps_sync_is_syncing(12449), 'Active lock blocks re-entrant sync');
    update_post_meta(12449, '_sync_started_at', time() - 601);
    check_sync(!wps_sync_is_syncing(12449), 'Lock left by interrupted PHP expires after ten minutes');
    update_post_meta(12449, '_sync_in_progress', '1');
    check_sync(wps_sync_is_syncing(12449) && get_post_meta(12449, '_sync_started_at', true), 'Legacy lock acquires an expiry instead of blocking forever');
    wps_sync_set_syncing(12449, false);

    $throw = function () { throw new RuntimeException('Simulated receiver failure'); };
    add_filter('wp_insert_post_data', $throw);
    try {
        wps_sync_rest_post(sync_request($gallery));
        throw new RuntimeException('Expected receiver exception');
    } catch (RuntimeException $error) {
        check_sync($error->getMessage() === 'Simulated receiver failure', 'Receiver exception was injected');
    } finally {
        remove_filter('wp_insert_post_data', $throw);
    }
    check_sync(!wps_sync_is_syncing(12470), 'Receiver exception always releases the post lock');

    // Simulate a busy receiver and loss of both single and recurring cron entries.
    $requests = array();
    $http_handler = function () {
        $reply = sync_response(array(), 429);
        $reply['headers']['retry-after'] = '125';
        return $reply;
    };
    wps_sync_saved_post(12470, get_post(12470), true);
    $ticket = get_post_meta(12470, '_sync_due_post', true);
    check_sync($ticket && count($requests) === 1 && get_option('wps_sync_pause_until') >= time() + 120, '429 defers dispatch and honors Retry-After');
    wps_sync_saved_media(12449);
    check_sync(get_post_meta(12449, '_sync_due_media', true) && count($requests) === 1, 'Other saves during cooldown stay queued without an HTTP burst');
    wp_clear_scheduled_hook('wps_sync_retry', array(12470, 'post'));
    wp_clear_scheduled_hook('wps_sync_drain');
    wps_sync_ensure_worker();
    check_sync(wp_next_scheduled('wps_sync_drain') && !wp_next_scheduled('wps_sync_retry', array(12470, 'post')), 'Recurring worker heals its own lost schedule');
    $requests = array();
    $http_handler = function ($args, $url) {
        if ($args['method'] === 'GET') {
            return sync_response(array('success' => true, 'attachment_id' => 12449, 'ready' => true));
        }
        return sync_response(array('success' => true, 'attachment_id' => 12449, 'post_id' => 12470));
    };
    delete_option('wps_sync_pause_until');
    $new = wps_sync_mark_pending(12470, 'post', time() - 1);
    wps_sync_run_ticket(12470, 'post', $ticket);
    check_sync(!$requests && get_post_meta(12470, '_sync_due_post', true) === $new, 'Stale worker cannot send a newer edit');
    wps_sync_clear_retry(12470, 'post', $ticket);
    check_sync(get_post_meta(12470, '_sync_due_post', true) === $new, 'A late success cannot remove a newer edit');
    wps_sync_drain();
    check_sync(count($requests) === 3 && !get_post_meta(12470, '_sync_due_post', true) && !get_post_meta(12449, '_sync_due_media', true), 'Lost cron entries recovered from independent database markers');
    wps_sync_drain();
    wps_sync_retry(12470, 'post');
    check_sync(count($requests) === 3, 'A stale cron event cannot replay a successful post');
    $requests = array();
    $name = 'wps_sync_' . md5(DB_NAME . ':' . $wpdb->prefix);
    $connection->query("SELECT GET_LOCK('$name',0)");
    try {
        wps_sync_saved_post(12470, get_post(12470), true);
        check_sync(!$requests && get_post_meta(12470, '_sync_due_post', true), 'Another database connection owns the sender, so no concurrent HTTP request is made');
    } finally {
        $connection->query("SELECT RELEASE_LOCK('$name')");
    }
    wps_sync_drain();
    check_sync(count($requests) === 2 && !get_post_meta(12470, '_sync_due_post', true), 'Busy sender leaves recoverable work');
    $requests = array();
    $guarded = array_replace($gallery, array('missing_guest_only' => true, 'post_status' => 'publish'));
    $result = wps_sync_rest_post(sync_request($guarded));
    check_sync(is_wp_error($result) && $result->get_error_code() === 'already_present' && get_the_title(12470) === 'Latest title', 'Manual recovery cannot overwrite a published gallery');
    $guarded['id'] = 12500;
    $result = wps_sync_rest_post(sync_request($guarded));
    check_sync(!is_wp_error($result) && get_post_status(12500) === 'publish' && !$requests, 'Missing-only recovery inserts an absent gallery without bouncing it back');
    $result = wps_sync_rest_post(sync_request($guarded));
    check_sync(is_wp_error($result) && $result->get_error_code() === 'already_present', 'Duplicate manual submissions cannot overwrite the recovered gallery');
    update_post_meta(12470, 'gallery_display_gallery', '1');
    update_post_meta(12470, '_sync_retry_attempt', 1);
    check_sync(wps_sync_recoverable(12470) && !wps_sync_recoverable(12500), 'Manual control only accepts a failed, unscheduled GUEST gallery');
    check_sync(wps_sync_recover_guest(12470) && !empty($requests[1][2]['missing_guest_only']) && !wps_sync_recoverable(12470), 'Confirmed manual delivery clears its legacy failure record');
    check_sync(!wps_sync_recover_guest(12470) && count($requests) === 2, 'Replaying the same admin action sends nothing');

    // The post-new.php placeholder is safe to complete. An edited draft is not.
    $guarded['id'] = 12501;
    $placeholder = array('id' => 12501, 'post_type' => 'gallery', 'post_status' => 'auto-draft', 'post_title' => 'Auto Draft');
    $result = wps_sync_rest_post(sync_request($placeholder));
    check_sync(!is_wp_error($result) && get_post_status(12501) === 'auto-draft', 'Receiver has an auto-draft placeholder before initial publication');
    $result = wps_sync_rest_post(sync_request($guarded));
    check_sync(!is_wp_error($result) && get_post_status(12501) === 'publish' && (int) get_post_thumbnail_id(12501) === 12449, 'Manual recovery completes the auto-draft in place with its image');
    $placeholder['id'] = $guarded['id'] = 12502;
    $placeholder['post_status'] = 'draft';
    $placeholder['post_title'] = 'Existing draft';
    wps_sync_rest_post(sync_request($placeholder));
    $result = wps_sync_rest_post(sync_request($guarded));
    check_sync(is_wp_error($result) && get_the_title(12502) === 'Existing draft', 'A regular draft cannot be overwritten by recovery');
    $requests = array();
    $http_handler = function ($args) {
        return $args['method'] === 'GET' ? sync_response(array('success' => true, 'attachment_id' => 12449, 'ready' => true))
            : sync_response(array('code' => 'already_present'), 409);
    };
    update_post_meta(12470, '_sync_retry_attempt', 1);
    check_sync(!wps_sync_recover_guest(12470) && wps_sync_recoverable(12470) && !wp_next_scheduled('wps_sync_retry', array(12470, 'post')), 'Rejected manual recovery does not schedule an unguarded retry');
    wps_sync_drain();
    check_sync(count($requests) === 2, 'Historical failures are not batch published');
    delete_post_meta(12470, '_sync_retry_attempt');

    $routes = rest_get_server()->get_routes();
    $methods = array();
    foreach ($routes['/sync/v1/media/(?P<id>\d+)'] as $route) {
        $methods = array_merge($methods, array_keys($route['methods']));
    }
    check_sync(in_array('GET', $methods, true) && in_array('DELETE', $methods, true), 'Media health route coexists with the existing delete route');
    echo "All sync regression checks passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error . "\n");
    $failed = true;
} finally {
    if (is_resource($http_server)) {
        proc_terminate($http_server);
        proc_close($http_server);
    }
    $connection->query('DROP DATABASE ' . $database);
    $connection->close();
}
exit(empty($failed) ? 0 : 1);
