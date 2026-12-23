<?php
/** Public, read-only GUEST feed. Google authorization stays in Apps Script. */
namespace NailGuestGBP;

defined('ABSPATH') || exit;

const DOMAIN = 'twelor.jp';
const STAMP = '_nail_gbp_first_public';
const SKIP = '_nail_gbp_exclude';
const WINDOW = 7 * DAY_IN_SECONDS;

function eligible($post) {
    return $post && $post->post_type === 'gallery'
        && $post->post_status === 'publish' && $post->post_password === ''
        && get_post_meta($post->ID, 'gallery_main_category', true) === 'guest'
        && (string) get_post_meta($post->ID, 'gallery_display_gallery', true) === '1'
        && !get_post_meta($post->ID, SKIP, true);
}

function box($post) {
    wp_nonce_field('guest_gbp_' . $post->ID, '_guest_gbp_nonce', false);
    echo '<p>GUESTの新規公開分のみ対象です。写真・説明文のGoogle掲載許可をご確認ください。</p>';
    echo '<label><input type="checkbox" name="guest_gbp_exclude" value="1" '
        . checked('1', get_post_meta($post->ID, SKIP, true), false)
        . '> Googleに掲載しない（同期先を含む）</label>';
    echo '<p>送信後の修正・削除はGoogleで行ってください。送信結果はGoogle側でご確認ください。</p>';
    $stamp = get_post_meta($post->ID, STAMP, true);
    if ($stamp === '' || $stamp === 'off') {
        echo '<p>この投稿は自動連携の対象外です。</p>';
    } elseif ((int) $stamp > 0 && eligible($post) && !photo($post->ID)) {
        echo '<p>連携できるアイキャッチ画像がありません。JPGまたはPNGをご確認ください。</p>';
    }
}
add_action('add_meta_boxes_gallery', function () {
    add_meta_box('nail-guest-gbp', 'Google投稿（GUEST限定）', __NAMESPACE__ . '\\box', 'gallery', 'side');
});

// Enroll new galleries and save the exclusion before the existing site-to-site
// sync takes its metadata snapshot on save_post. Never enroll historical posts.
function before_sync($id, $post, $update) {
    if (wp_is_post_revision($id) || wp_is_post_autosave($id)
        || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        || get_post_meta($id, '_sync_in_progress', true) === '1') {
        return;
    }
    if (isset($_POST['_guest_gbp_nonce']) && is_string($_POST['_guest_gbp_nonce'])
        && wp_verify_nonce(wp_unslash($_POST['_guest_gbp_nonce']), 'guest_gbp_' . $id)
        && current_user_can('edit_post', $id)) {
        update_post_meta($id, SKIP, ($_POST['guest_gbp_exclude'] ?? '') === '1' ? '1' : '0');
    }
    if (!$update) {
        add_post_meta($id, STAMP, 'pending', true);
    }
    // Passwords are not transferred by the site mirror. Fail closed on both sites.
    $stage = get_post_meta($id, STAMP, true);
    if ($stage !== '' && ($post->post_password !== '' ||
        ($post->post_status === 'publish' && get_post_meta($id, SKIP, true)))) {
        update_post_meta($id, STAMP, 'off');
    }
}
add_action('save_post_gallery', __NAMESPACE__ . '\\before_sync', 5, 3);

function finish_publication($post) {
    if (!$post || $post->post_type !== 'gallery') {
        return;
    }
    $id = $post->ID;
    $stage = get_post_meta($id, STAMP, true);
    if ($stage === 'pending' && $post->post_status === 'publish') {
        update_post_meta($id, STAMP, eligible($post) ? (string) time() : 'off', 'pending');
    } elseif ((int) $stage > 0 && !eligible($post)) {
        update_post_meta($id, STAMP, 'off', $stage);
    }
}

// For local edits and scheduled publications, ACF metadata is now available.
add_action('wp_after_insert_post', function ($id, $post) {
    if ($post->post_type === 'gallery' && !(defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        && get_post_meta($id, '_sync_in_progress', true) !== '1') {
        finish_publication($post);
    }
}, 100, 2);

// The mirror replaces metadata AFTER wp_insert_post. Finalize only a successful
// receive, without modifying the sync plugin or sending anything to Google here.
add_filter('rest_request_after_callbacks', function ($response, $handler, $request) {
    if ($request->get_method() === 'POST' && rtrim($request->get_route(), '/') === '/sync/v1/post'
        && ($handler['callback'] ?? '') === 'wps_sync_rest_post'
        && $response instanceof \WP_REST_Response && $response->get_status() === 200) {
        $data = $response->get_data();
        if (!empty($data['success']) && !empty($data['post_id'])) {
            finish_publication(get_post((int) $data['post_id']));
        }
    }
    return $response;
}, 10, 3);

function plain($value, $max) {
    $text = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = wp_strip_all_tags(preg_replace('~<br\s*/?>~i', "\n", $text));
    return wp_html_excerpt(trim($text), $max, '…');
}

// Use the same large image as the gallery. Never fetch a user-supplied remote URL.
function photo($id) {
    $thumb = get_post_thumbnail_id($id);
    if (!$thumb || get_post_status($thumb) !== 'publish' || get_post_field('post_password', $thumb, 'raw') !== '') {
        return null;
    }
    $image = wp_get_attachment_image_src($thumb, 'large');
    $uploads = wp_get_upload_dir();
    if (!$image || empty($uploads['basedir']) || empty($uploads['baseurl'])) {
        return null;
    }
    $url = $image[0];
    $base = trailingslashit($uploads['baseurl']);
    if (!in_array($base, ['https://' . DOMAIN . '/wp-content/uploads/', 'https://www.' . DOMAIN . '/wp-content/uploads/'], true)
        || strpos($url, $base) !== 0) {
        return null;
    }
    $rel = rawurldecode(substr($url, strlen($base)));
    if (!preg_match('~\A(?:[\pL\pN_-]+/)*[\pL\pN_-][\pL\pN\pM._＆-]*\.(?:jpe?g|png)\z~iu', $rel)
        || strpos($rel, '..') !== false) {
        return null;
    }
    $root = realpath($uploads['basedir']);
    $path = $root ? realpath($root . DIRECTORY_SEPARATOR . $rel) : false;
    if (!$path || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)
        || filesize($path) < 10240 || filesize($path) > 5242880) {
        return null;
    }
    $info = @getimagesize($path);
    $type = strtolower(pathinfo($rel, PATHINFO_EXTENSION)) === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG;
    if (!$info || $info[2] !== $type || min($info[0], $info[1]) < 250) {
        return null;
    }
    return $base . implode('/', array_map('rawurlencode', explode('/', $rel)));
}

function public_query($extra) {
    return new \WP_Query(array_merge([
        'post_type' => 'gallery', 'post_status' => 'publish', 'has_password' => false,
        'no_found_rows' => true, 'ignore_sticky_posts' => true,
        'meta_query' => [
            ['key' => 'gallery_main_category', 'value' => 'guest'],
            ['key' => 'gallery_display_gallery', 'value' => '1'],
        ],
    ], $extra));
}

// Only recent public gallery data. No post author, private metadata or admin actions.
function feed() {
    $now = time();
    $q = public_query([
        'meta_key' => STAMP, 'meta_value' => $now - WINDOW, 'meta_compare' => '>', 'meta_type' => 'NUMERIC',
        'posts_per_page' => 101, 'orderby' => ['meta_value_num' => 'DESC', 'ID' => 'DESC'],
    ]);
    $items = [];
    foreach ($q->posts as $post) {
        $id = $post->ID;
        $stamp = (int) get_post_meta($id, STAMP, true);
        if (get_post_meta($id, '_sync_in_progress', true) === '1' || $stamp <= $now - WINDOW || $stamp > $now || !eligible($post)) {
            continue;
        }
        $items[] = [
            'id' => $id, 'published' => $stamp, 'category' => 'guest',
            'title' => plain($post->post_title, 100),
            'description' => plain(get_post_meta($id, 'gallery_description', true), 600),
            'image' => photo($id),
        ];
    }
    return [
        'version' => 1, 'site' => DOMAIN, 'time' => $now,
        'overflow' => count($q->posts) > 100, 'items' => $items,
    ];
}

// A fixed, read-only public feed. No REST proxy or caller-controlled WP queries.
// Keep the site's REST, login, XML-RPC and dashboard access policies unchanged.
add_action('parse_request', function () {
    $path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
    if ($path !== '/guest-nail-feed/') {
        return;
    }
    nocache_headers();
    header('Cache-Control: no-store, max-age=0, must-revalidate');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        wp_send_json(['error' => 'GET only'], 405);
    }
    // Apps Script appends a timestamp to prevent stale intermediary caches.
    if (array_diff(array_keys($_GET), ['ts'])
        || (isset($_GET['ts']) && (!is_string($_GET['ts']) || !preg_match('/^[0-9]{1,16}$/D', $_GET['ts'])))) {
        wp_send_json(['error' => 'Invalid query'], 400);
    }
    wp_send_json(feed(), 200);
}, 20);

// Link from the Google "Learn more" button. Fall back to the gallery if removed.
function linked_guest($category, $sub) {
    $id = $_GET['gbp_guest'] ?? '';
    if ($category !== 'guest' || $sub !== 'list' || !is_string($id) || !preg_match('/^[1-9][0-9]{0,14}$/D', $id)) {
        return null;
    }
    $q = public_query(['post__in' => [(int) $id], 'posts_per_page' => 1, 'no_found_rows' => false]);
    return $q->post_count === 1 && (int) $q->posts[0]->ID === (int) $id && eligible($q->posts[0]) ? $q : null;
}
