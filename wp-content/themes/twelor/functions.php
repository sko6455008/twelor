<?php
/**
 * Twelorテーマの機能
 */

// GUEST gallery integration. No keys or Google requests in WordPress.
if (is_file(__DIR__ . '/inc/gbp-guest.php')) {
    require_once __DIR__ . '/inc/gbp-guest.php';
}

// テーマのセットアップ
function twelor_setup() {
    // タイトルタグのサポート
    add_theme_support('title-tag');
   
    // アイキャッチ画像のサポート
    add_theme_support('post-thumbnails');
   
    // メニューの登録
    register_nav_menus(array(
        'primary' => __('ヘッダーメニュー', 'twelor'),
        'footer_menu' => __('フッターメニュー', 'twelor'),
        'footer_design' => __('フッターデザイン', 'twelor'),
    ));
}
add_action('after_setup_theme', 'twelor_setup');

// ヘッダーのHandギャラリーは一覧を初期表示する
function twelor_header_hand_gallery_link($atts, $menu_item, $args) {
    if (($args->theme_location ?? '') !== 'primary' || empty($atts['href'])) {
        return $atts;
    }

    $path = wp_parse_url($atts['href'], PHP_URL_PATH);
    $simple_path = wp_parse_url(home_url('/gallery_hand_design/simple/'), PHP_URL_PATH);
    if (is_string($path) && untrailingslashit($path) === untrailingslashit($simple_path)) {
        $atts['href'] = home_url('/gallery_hand_design/list/');
    }

    return $atts;
}
add_filter('nav_menu_link_attributes', 'twelor_header_hand_gallery_link', 10, 3);

// スタイルシートとスクリプトの読み込み
function twelor_scripts() {
    // Google Fonts - Lobster
    wp_enqueue_style('google-fonts-lobster', 'https://fonts.googleapis.com/css2?family=Lobster&display=swap', array(), null);
   
    // Bootstrap CSS
    wp_enqueue_style('bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css');
   
    // テーマのスタイルシート
    wp_enqueue_style('twelor-style', get_stylesheet_uri(), array(), '1.0.0');
   
    // カスタムCSS
    wp_enqueue_style('twelor-custom', get_template_directory_uri() . '/assets/css/custom.css', array(), '1.0.0');

    if (is_page_template('page-nail-catalog.php') || is_page('nail-catalog')) {
        wp_enqueue_style(
            'twelor-nail-catalog',
            get_template_directory_uri() . '/assets/css/nail-catalog.css',
            array('twelor-custom'),
            filemtime(get_template_directory() . '/assets/css/nail-catalog.css')
        );
    }
   
    // Bootstrap JavaScript
    wp_enqueue_script('bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js', array('jquery'), '5.3.0', true);
   
    // カスタムJavaScript
    wp_enqueue_script('twelor-custom', get_template_directory_uri() . '/assets/js/custom.js', array('jquery'), '1.0.0', true);
}
add_action('wp_enqueue_scripts', 'twelor_scripts');

// デフォルトの管理メニューを削除
function twelor_remove_default_menu_items() {
    remove_menu_page('edit.php');           // 投稿
    remove_menu_page('edit-comments.php');  // コメント
}
add_action('admin_menu', 'twelor_remove_default_menu_items');

// タイトルプレイスホルダーのカスタマイズ
function twelor_change_title_placeholder($title, $post) {
    if ($post->post_type === 'gallery') {
        $title = 'ギャラリー名を入力';
    } elseif ($post->post_type === 'coupon') {
        $title = 'クーポン名称を入力';
    } elseif ($post->post_type === 'banner') {
        $title = 'バナー名を入力';
    } elseif ($post->post_type === 'home') {
        $title = 'SEOに適した画像タイトル入力(例：パラジェル専門店 twelor)';
    } elseif ($post->post_type === 'process_chart') {
        $title = '工程表のタイトルを入力';
    }
    return $title;
}
add_filter('enter_title_here', 'twelor_change_title_placeholder', 10, 2);

// Intuitive Custom Post Order プラグインのサポート
function twelor_enable_custom_post_order() {
    add_post_type_support('gallery', 'page-attributes');
    add_post_type_support('coupon', 'page-attributes');
    add_post_type_support('qa', 'page-attributes');
}
add_action('init', 'twelor_enable_custom_post_order');

// カスタム投稿タイプ: ギャラリー
function twelor_register_gallery_post_type() {
    $args = array(
        'public' => true,
        'label'  => 'ギャラリー',
        'labels' => array(
            'name' => 'ギャラリー',
            'singular_name' => 'ギャラリー',
            'add_new' => '新規追加',
            'add_new_item' => '新規ギャラリーを追加',
            'edit_item' => 'ギャラリーを編集',
        ),
        'supports' => array('title', 'thumbnail','page-attributes'),
        'menu_icon' => 'dashicons-format-gallery',
        'has_archive' => true,
        'rewrite' => array('slug' => 'gallery'),
        'hierarchical' => false,
        'show_in_menu' => true,
    );
    register_post_type('gallery', $args);
}
add_action('init', 'twelor_register_gallery_post_type');

// カスタム投稿タイプ: サブカテゴリー
function twelor_register_course_post_type() {
    $args = array(
        'public' => true,
        'label'  => 'サブカテゴリー',
        'labels' => array(
            'name' => 'サブカテゴリー',
            'singular_name' => 'サブカテゴリー',
            'add_new' => '新規追加',
            'add_new_item' => 'サブカテゴリーを追加',
            'edit_item' => 'サブカテゴリーを編集',
        ),
        'supports' => array('custom-fields'),
        'menu_icon' => 'dashicons-category',
        'has_archive' => true,
        'rewrite' => array('slug' => 'course'),
        'hierarchical' => false,
        'show_in_menu' => true,
    );
    register_post_type('course', $args);
}
add_action('init', 'twelor_register_course_post_type');

// サブカテゴリーを取得する関数
function twelor_get_course_choices($main_category) {
    $choices = array();
   
    $courses = get_posts(array(
        'post_type' => 'course',
        'posts_per_page' => -1,
        'post_status' => 'publish',
        'meta_query' => array(
            array(
                'key' => 'course_main_category',
                'value' => $main_category,
                'compare' => '='
            )
        ),
        'orderby' => 'menu_order',
        'order' => 'ASC'
    ));
   
    foreach ($courses as $course) {
        $course_name = get_field('course_name', $course->ID);
        $course_slug = get_field('course_slug', $course->ID);
        $choices[$course_slug] = $course_name;
    }
   
    return $choices;
}

// サブカテゴリー名を取得する関数
function twelor_get_sub_category_name($main_category, $sub_category) {
    $choices = twelor_get_course_choices($main_category);
    return isset($choices[$sub_category]) ? $choices[$sub_category] : $sub_category;
}

// サブカテゴリー表示名を取得
function twelor_get_sub_category_display_name_by_value($main_category, $sub_category) {
    if (is_array($sub_category)) {
        $names = array();
        foreach (twelor_normalize_gallery_sub_categories($sub_category) as $slug) {
            $name = twelor_get_sub_category_display_name_by_value($main_category, $slug);
            if ($name) {
                $names[] = $name;
            }
        }
        return implode(' / ', $names);
    }
     if ($sub_category === 'list') {
        return '一覧';
    }

    // フィルターを一時的に無効化
    global $wp_filter;
    $temp_filters = $wp_filter['pre_get_posts'] ?? null;
    if ($temp_filters) {
        $wp_filter['pre_get_posts'] = null;
    }
    
    $all_courses = get_posts(array(
        'post_type' => 'course',
        'posts_per_page' => -1,
        'post_status' => 'publish',
        'suppress_filters' => true,
        'meta_query' => array(
            array(
                'key' => 'course_main_category',
                'value' => $main_category,
                'compare' => '='
            )
        )
    ));
    
    // フィルターを復元
    if ($temp_filters) {
        $wp_filter['pre_get_posts'] = $temp_filters;
    }
    
    foreach ($all_courses as $course) {
        $course_name = get_field('course_name', $course->ID);
        $course_slug = get_field('course_slug', $course->ID);
        
        // 配列の場合は最初の要素を取得
        if (is_array($course_name)) {
            $course_name = !empty($course_name) ? $course_name[0] : '';
        }
        if (is_array($course_slug)) {
            $course_slug = !empty($course_slug) ? $course_slug[0] : '';
        }
        
        if ($course_slug === $sub_category) {
            return $course_name;
        }
    }
}

// メインカテゴリー名を取得する関数
function twelor_get_main_category_name($main_category) {
    $categories = array(
        'hand' => 'Hand Design',
        'foot' => 'Foot Design',
        'guest' => 'Guest Design',
        'arts-parts' => 'Arts & Parts'
    );
    return isset($categories[$main_category]) ? $categories[$main_category] : $main_category;
}


// カスタム投稿タイプ: クーポン
function twelor_register_coupon_post_type() {
    $args = array(
        'public' => true,
        'label'  => 'クーポン',
        'labels' => array(
            'name' => 'クーポン',
            'singular_name' => 'クーポン',
            'add_new' => '新規追加',
            'add_new_item' => '新規クーポンを追加',
            'edit_item' => 'クーポンを編集',
        ),
        'supports' => array('title', 'thumbnail', 'page-attributes'),
        'menu_icon' => 'dashicons-tickets-alt',
        'has_archive' => true,
        'rewrite' => array('slug' => 'coupons'),
    );
    register_post_type('coupon', $args);
}
add_action('init', 'twelor_register_coupon_post_type');

// カスタム投稿タイプ: バナー
function twelor_register_banner_post_type() {
    $args = array(
        'public' => true,
        'label'  => 'バナー',
        'labels' => array(
            'name' => 'バナー',
            'singular_name' => 'バナー',
            'add_new' => '新規追加',
            'add_new_item' => '新規バナーを追加',
            'edit_item' => 'バナーを編集',
        ),
        'supports' => array('title', 'thumbnail', 'custom-fields', 'page-attributes'),
        'menu_icon' => 'dashicons-images-alt2',
        'has_archive' => false,
        'rewrite' => array('slug' => 'banner'),
        'show_in_menu' => true,
        'hierarchical' => false,
    );
    register_post_type('banner', $args);
}
add_action('init', 'twelor_register_banner_post_type');

// バナーの取得用関数
function twelor_get_banner_posts() {
    $args = array(
        'post_type' => 'banner',
        'posts_per_page' => -1,
        'post_status' => 'publish',
        'orderby' => 'menu_order',
        'order' => 'ASC'
    );
    return get_posts($args);
}

// カスタム投稿タイプ: Q&A
function twelor_register_qa_post_type() {
    $args = array(
        'public' => true,
        'label'  => 'Q&A',
        'labels' => array(
            'name' => 'Q&A',
            'singular_name' => 'Q&A',
            'add_new' => '新規追加',
            'add_new_item' => '新規Q&Aを追加',
            'edit_item' => 'Q&Aを編集',
        ),
        'supports' => array('custom-fields'),
        'menu_icon' => 'dashicons-editor-help',
        'has_archive' => true,
        'rewrite' => array('slug' => 'qa'),
        'show_in_menu' => true,
    );
    register_post_type('qa', $args);
}
add_action('init', 'twelor_register_qa_post_type');

// カスタム投稿タイプ: ホーム画像
function twelor_register_home_image_post_type() {
    $args = array(
        'public' => true,
        'label'  => 'ホーム画像',
        'labels' => array(
            'name' => 'ホーム画像',
            'singular_name' => 'ホーム画像',
            'add_new' => '新規追加',
            'add_new_item' => '新規ホーム画像を追加',
            'edit_item' => 'ホーム画像を編集',
        ),
        'supports' => array('title', 'thumbnail'),
        'menu_icon' => 'dashicons-admin-home',
        'has_archive' => true,
        'rewrite' => array('slug' => 'home'),
        'show_in_menu' => true,
        'publicly_queryable' => false,
        'exclude_from_search' => true,
    );
    register_post_type('home', $args);
}
add_action('init', 'twelor_register_home_image_post_type');

// ホーム画像の登録を1つに制限
function twelor_limit_home_image_posts() {
    global $typenow, $pagenow;

    if($typenow === 'home' && $pagenow === 'post-new.php') {
        $existing_posts = get_posts(array(
            'post_type' => 'home',
            'posts_per_page' => 1,
            'post_status' => array('publish', 'draft', 'pending'),
        ));
       
        if(!empty($existing_posts)) {
           wp_die(
                'ホーム画像は既に登録されています。新しい画像を登録するには、既存のホーム画像を編集または削除してください。',
                'ホーム画像の制限',
                array('back_link' => true)
           );
        }
    }
}
add_action('admin_init', 'twelor_limit_home_image_posts');

// ホーム画像を取得する関数
function twelor_get_home_image() {
    $home_images = get_posts(array(
        'post_type' => 'home',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'date',
        'order' => 'DESC',
    ));
   
    if (!empty($home_images)) {
        return $home_images[0];
    }
    return null;
}

// カスタム投稿タイプ: 工程表
function twelor_register_process_chart_post_type() {
    $args = array(
        'public' => false, // 公開表示しない
        'publicly_queryable' => false, // 公開クエリ不可
        'show_ui' => true, // 管理画面に表示
        'show_in_menu' => true, // メニューに表示
        'label'  => '工程表',
        'labels' => array(
            'name' => '工程表',
            'singular_name' => '工程表',
            'add_new' => '新規追加',
            'add_new_item' => '新規工程表を追加',
            'edit_item' => '工程表を編集',
            'new_item' => '新しい工程表',
            'view_item' => '工程表を表示',
            'search_items' => '工程表を検索',
            'not_found' => '工程表が見つかりませんでした',
            'not_found_in_trash' => 'ゴミ箱に工程表はありません',
        ),
        'supports' => array('title'),
        'menu_icon' => 'dashicons-chart-line',
        'has_archive' => false, // アーカイブページなし
        'rewrite' => false, // リライトルールなし
        'hierarchical' => false,
    );
    register_post_type('process_chart', $args);
}
add_action('init', 'twelor_register_process_chart_post_type');

// ACFフィールドの登録
function twelor_register_acf_fields() {
    if (function_exists('acf_add_local_field_group')) {
        // ギャラリー用フィールド
        acf_add_local_field_group(array(
            'key' => 'group_gallery',
            'title' => 'ギャラリー設定',
            'fields' => array(
                array(
                    'key' => 'field_gallery_main_category',
                    'label' => 'メインカテゴリー',
                    'name' => 'gallery_main_category',
                    'type' => 'radio',
                    'required' => 1,
                    'choices' => array(
                        'hand' => 'Handデザイン',
                        'foot' => 'Footデザイン',
                        'guest' => 'Guestデザイン',
                        'arts-parts' => 'アートパーツ'
                    ),
                    'return_format' => 'value',
                    'layout' => 'vertical'
                ),
                array(
                    'key' => 'field_gallery_sub_category',
                    'label' => 'サブカテゴリー',
                    'name' => 'gallery_sub_category',
                    'type' => 'checkbox',
                    'instructions' => '複数選択できます。選択した各サブカテゴリーに表示されます。カテゴリーを削除すると、その選択だけが解除されます。',
                    'required' => 1,
                    'choices' => array(),
                    'return_format' => 'value',
                    'layout' => 'vertical',
                    // Guestデザインはサブカテゴリーを持たない（全件表示）。
                    // メインカテゴリーがguest以外のときだけ表示・必須にし、
                    // guest選択時は非表示にして必須バリデーションをスキップする。
                    'conditional_logic' => array(
                        array(
                            array(
                                'field' => 'field_gallery_main_category',
                                'operator' => '!=',
                                'value' => 'guest',
                            ),
                        ),
                    ),
                ),
                array(
                    'key' => 'field_gallery_is_bridal',
                    'label' => 'ブライダルデザイン',
                    'name' => 'gallery_is_bridal',
                    'type' => 'true_false',
                    'instructions' => 'ブライダルデザインとしても登録する場合はチェックしてください',
                    'required' => 0,
                    'default_value' => 0,
                    'ui' => 1,
                    'ui_on_text' => 'はい',
                    'ui_off_text' => 'いいえ',
                    'conditional_logic' => array(
                        array(
                            array(
                                'field' => 'field_gallery_main_category',
                                'operator' => '==',
                                'value' => 'hand',
                            ),
                        ),
                    ),
                ),
                array(
                    'key' => 'field_gallery_description',
                    'label' => '説明',
                    'name' => 'gallery_description',
                    'type' => 'textarea',
                    'instructions' => 'ギャラリーの説明を入力してください',
                    'required' => 1,
                ),
                array(
                    'key' => 'field_gallery_display_top',
                    'label' => 'トップページに表示',
                    'name' => 'gallery_display_top',
                    'type' => 'true_false',
                    'instructions' => 'トップページに表示する場合はチェックしてください',
                    'required' => 0,
                    'default_value' => 1,
                    'ui' => 1,
                    'ui_on_text' => '表示する',
                    'ui_off_text' => '表示しない'
                ),
                array(
                    'key' => 'field_gallery_display_gallery',
                    'label' => 'ギャラリーページに表示',
                    'name' => 'gallery_display_gallery',
                    'type' => 'true_false',
                    'instructions' => 'ギャラリーページに表示する場合はチェックしてください',
                    'required' => 0,
                    'default_value' => 1,
                    'ui' => 1,
                    'ui_on_text' => '表示する',
                    'ui_off_text' => '表示しない'
                ),
            ),
            'location' => array(
                array(
                    array(
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'gallery',
                    ),
                ),
            ),
        ));

        // サブカテゴリーフィールド
        acf_add_local_field_group(array(
            'key' => 'group_course',
            'title' => 'サブカテゴリー詳細',
            'fields' => array(
                array(
                    'key' => 'field_course_main_category',
                    'label' => 'メインカテゴリー',
                    'name' => 'course_main_category',
                    'type' => 'radio',
                    'required' => 1,
                    'choices' => array(
                        'hand' => 'Handデザイン',
                        'foot' => 'Footデザイン',
                        'arts-parts' => 'アートパーツ',
                    ),
                    'return_format' => 'value',
                    'layout' => 'vertical'
                ),
                array(
                    'key' => 'field_course',
                    'label' => 'サブカテゴリー名',
                    'name' => 'course_name',
                    'type' => 'text',
                    'instructions' => 'サブカテゴリー名を入力してください',
                    'required' => 1,
                    'placeholder' => '例: シンプル 定額,ニュアンスM 定額'
                ),
                array(
                    'key' => 'field_course_slug',
                    'label' => 'スラッグ',
                    'name' => 'course_slug',
                    'type' => 'text',
                    'required' => 1,
                    'instructions' => 'URLに使う半角英数字・ハイフンのみ',
                    'placeholder' => '例: simple,popular'
                ),
            ),
            'location' => array(
                array(
                    array(
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'course',
                    ),
                ),
            ),
            'menu_order' => 0,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
            'hide_on_screen' => '',
            'active' => true,
            'description' => '',
        ));


        // バナー用フィールド
        acf_add_local_field_group(array(
            'key' => 'group_banner',
            'title' => 'バナー詳細',
            'fields' => array(
                array(
                    'key' => 'field_banner_url',
                    'label' => 'URL',
                    'name' => 'banner_url',
                    'type' => 'text',
                    'required' => 1,
                    'instructions' => '例: https://twelor.jp/coupon/tanaka/',
                ),
            ),
            'location' => array(
                array(
                    array(
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'banner',
                    ),
                ),
            ),
            'menu_order' => 0,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
            'hide_on_screen' => '',
            'active' => true,
            'description' => '',
        ));

        acf_add_local_field_group(array(
            'key' => 'group_qa',
            'title' => 'Q&A詳細',
            'fields' => array(
                array(
                    'key' => 'field_qa_type',
                    'label' => '種別',
                    'name' => 'qa_type',
                    'type' => 'radio',
                    'choices' => array(
                        'service' => '施術について',
                        'reservation' => '予約について',
                        'other' => 'その他',
                    ),
                    'layout' => 'horizontal',
                    'required' => 1,
                ),
                array(
                    'key' => 'field_qa_question',
                    'label' => '質問',
                    'name' => 'qa_question',
                    'type' => 'textarea',
                    'required' => 1,
                ),
                array(
                    'key' => 'field_qa_answer',
                    'label' => '答え',
                    'name' => 'qa_answer',
                    'type' => 'textarea',
                    'required' => 1,
                ),
            ),
            'location' => array(
                array(
                    array(
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'qa',
                    ),
                ),
            ),
            'menu_order' => 0,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
            'hide_on_screen' => '',
            'active' => true,
            'description' => '',
        ));
       
        // クーポン用フィールド
        acf_add_local_field_group(array(
            'key' => 'group_coupon',
            'title' => 'クーポン詳細',
            'fields' => array(
                array(
                    'key' => 'field_coupon_price',
                    'label' => 'クーポン価格',
                    'name' => 'coupon_price',
                    'type' => 'text',
                    'required' => 1,
                    'instructions' => '例: 初回5510円/リピ6510円'
                ),
                array(
                    'key' => 'field_coupon_description',
                    'label' => '詳細',
                    'name' => 'coupon_description',
                    'type' => 'textarea',
                    'required' => 1,
                     'instructions' => '例: お色変更無料',
                ),
                array(
                    'key' => 'field_coupon_display_top',
                    'label' => 'トップページに表示',
                    'name' => 'coupon_display_top',
                    'type' => 'true_false',
                    'instructions' => 'トップページに表示する場合はチェックしてください',
                    'required' => 0,
                    'default_value' => 1,
                    'ui' => 1,
                    'ui_on_text' => '表示する',
                    'ui_off_text' => '表示しない'
                ),
                array(
                    'key' => 'field_coupon_display_coupon',
                    'label' => 'クーポンページに表示',
                    'name' => 'coupon_display_coupon',
                    'type' => 'true_false',
                    'instructions' => 'クーポンページに表示する場合はチェックしてください',
                    'required' => 0,
                    'default_value' => 1,
                    'ui' => 1,
                    'ui_on_text' => '表示する',
                    'ui_off_text' => '表示しない'
                ),
            ),
            'location' => array(
                array(
                    array(
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'coupon',
                    ),
                ),
            ),
            'menu_order' => 0,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
            'hide_on_screen' => '',
            'active' => true,
            'description' => '',
        ));

        // 工程表用フィールド
        acf_add_local_field_group(array(
            'key' => 'group_process_chart',
            'title' => '工程表詳細',
            'fields' => array(
                array(
                    'key' => 'field_process_image',
                    'label' => '工程表の画像',
                    'name' => 'process_image',
                    'type' => 'image',
                    'instructions' => '工程表の画像をアップロードしてください',
                    'required' => 0,
                    'return_format' => 'array',
                    'preview_size' => 'large',
                    'library' => 'all',
                ),
                array(
                    'key' => 'field_design_image',
                    'label' => 'デザインの画像',
                    'name' => 'design_image',
                    'type' => 'image',
                    'instructions' => 'デザインの画像をアップロードしてください',
                    'required' => 0,
                    'return_format' => 'array',
                    'preview_size' => 'large',
                    'library' => 'all',
                ),
            ),
            'location' => array(
                array(
                    array(
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'process_chart',
                    ),
                ),
            ),
            'menu_order' => 0,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
            'hide_on_screen' => '',
            'active' => true,
            'description' => '',
        ));
    }
}

add_action('acf/init', 'twelor_register_acf_fields');

// ACFフィールドの選択肢を動的に更新
function twelor_load_gallery_sub_category_choices($field) {
    if ($field['name'] === 'gallery_sub_category') {
        // 現在選択されているメインカテゴリーを取得
        $main_category = '';
       
        // 変更・保存時は、編集前の値より送信されたメインカテゴリーを優先する。
        if (isset($_POST['acf']['field_gallery_main_category']) && is_string($_POST['acf']['field_gallery_main_category'])) {
            $main_category = sanitize_text_field(wp_unslash($_POST['acf']['field_gallery_main_category']));
        } elseif (!empty($_GET['post'])) {
            $main_category = get_post_meta(absint($_GET['post']), 'gallery_main_category', true);
        }

        $multiple = !$main_category || $main_category === 'hand';
        $field['type'] = $multiple ? 'checkbox' : 'radio';
        $field['instructions'] = $multiple
            ? '複数選択できます。選択した各サブカテゴリーに表示されます。カテゴリーを削除すると、その選択だけが解除されます。'
            : 'サブカテゴリーを1つ選択してください。';
        $field = wp_parse_args($field, acf_get_field_type($field['type'])->defaults);

        // メインカテゴリーが選択されている場合、対応するサブカテゴリーを取得
        if ($main_category) {
            $sub_categories = twelor_get_course_choices($main_category);
            $field['choices'] = $sub_categories;
        } else {
            // デフォルトでHandデザインのサブカテゴリーを表示
            $field['choices'] = twelor_get_course_choices('hand');
        }
    }
    return $field;
}
add_filter('acf/load_field/name=gallery_sub_category', 'twelor_load_gallery_sub_category_choices');

// HANDだけ配列で保存し、それ以外は従来の単一値を維持する。
function twelor_save_gallery_sub_category_selection($value, $post_id, $field) {
    $main_category = get_post_meta($post_id, 'gallery_main_category', true);
    if (isset($_POST['acf']['field_gallery_main_category']) && is_string($_POST['acf']['field_gallery_main_category'])) {
        $main_category = sanitize_text_field(wp_unslash($_POST['acf']['field_gallery_main_category']));
    }
    $selected = twelor_normalize_gallery_sub_categories($value);
    return $main_category === 'hand' ? $selected : ($selected[0] ?? '');
}
add_filter('acf/update_value/name=gallery_sub_category', 'twelor_save_gallery_sub_category_selection', 20, 3);

// 旧形式（文字列）と複数選択（配列）を共通の形で扱う。
function twelor_normalize_gallery_sub_categories($value) {
    $values = is_array($value) ? $value : array($value);
    return array_values(array_unique(array_filter($values, function($slug) {
        return is_string($slug) && $slug !== '';
    })));
}

// 保存済みの単一値と、ACFチェックボックスのシリアライズ配列の両方を検索する。
function twelor_gallery_sub_category_meta_query($slug) {
    return array(
        'relation' => 'OR',
        array('key' => 'gallery_sub_category', 'value' => $slug, 'compare' => '='),
        array('key' => 'gallery_sub_category', 'value' => '"' . $slug . '"', 'compare' => 'LIKE'),
    );
}

// サブカテゴリー削除時、その選択だけを解除する（表示設定は変更しない）。
function twelor_clear_galleries_on_subcategory_delete($post_id) {
    if (get_post_type($post_id) !== 'course') return;
    
    $main_category = get_field('course_main_category', $post_id);
    $course_slug = get_field('course_slug', $post_id);
    
    if (!$main_category || !$course_slug) return;
    
    // 該当するサブカテゴリーを使用しているギャラリーを検索
    $galleries = get_posts(array(
        'post_type' => 'gallery',
        'posts_per_page' => -1,
        'post_status' => 'any',
        'meta_query' => array(
            'relation' => 'AND',
            array(
                'key' => 'gallery_main_category',
                'value' => $main_category,
                'compare' => '='
            ),
            twelor_gallery_sub_category_meta_query($course_slug)
        )
    ));
    
    // 他のサブカテゴリーの選択を残す。
    foreach ($galleries as $gallery) {
        $selected = twelor_normalize_gallery_sub_categories(get_post_meta($gallery->ID, 'gallery_sub_category', true));
        update_field('field_gallery_sub_category', array_values(array_diff($selected, array($course_slug))), $gallery->ID);
    }
}
add_action('before_delete_post', 'twelor_clear_galleries_on_subcategory_delete');
add_action('trashed_post', 'twelor_clear_galleries_on_subcategory_delete');

// 新規投稿の作成日時を保存
function twelor_save_creation_date($post_id, $post, $update) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    
    // 更新の場合はスキップ
    if ($update) return;
    
    // ギャラリーまたはクーポンの場合のみ処理
    $post_type = get_post_type($post_id);
    if (!in_array($post_type, ['gallery', 'coupon'])) return;
    
    // 現在の日時を保存（新規投稿時のみ）
    update_post_meta($post_id, '_creation_date', current_time('mysql'));
}
add_action('wp_insert_post', 'twelor_save_creation_date', 10, 3);

// Newタグを表示するかどうかを判定する関数
function twelor_should_show_new_tag($post_id) {
    $creation_date = get_post_meta($post_id, '_creation_date', true);
    if (empty($creation_date)) return false;
    
    $creation_timestamp = strtotime($creation_date);
    $current_timestamp = current_time('timestamp');
    $diff_in_days = ($current_timestamp - $creation_timestamp) / (60 * 60 * 24);
    
    return $diff_in_days <= 30; // 30日以内ならtrue
}

// Newタグのクラスを取得する関数
function twelor_get_new_tag_html() {
    return '<div class="new-tag-wrapper"><span class="new-tag">New</span></div>';
}

// ブログアーカイブの表示件数を変更
function twelor_blog_query_settings($query)
{
    if (!is_admin() && $query->is_main_query()) {
        if (is_post_type_archive('blog') || is_tax('blog_cat') || is_tax('blog_tag')) {
            $query->set('posts_per_page', 5);
        }
    }
}
add_action('pre_get_posts', 'twelor_blog_query_settings');

// 既存の投稿に作成日時を設定する関数
function twelor_set_creation_date_for_existing_posts() {
    $args = array(
        'post_type' => array('gallery', 'coupon'),
        'posts_per_page' => -1,
        'post_status' => 'publish',
        'meta_query' => array(
            array(
                'key' => '_creation_date',
                'compare' => 'NOT EXISTS'
            )
        )
    );
    
    $query = new WP_Query($args);
    
    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();
            $post_id = get_the_ID();
            $post_date = get_the_date('Y-m-d H:i:s', $post_id);
            update_post_meta($post_id, '_creation_date', $post_date);
        }
        wp_reset_postdata();
    }
}
// プラグインやテーマが有効化されたときに実行
add_action('after_switch_theme', 'twelor_set_creation_date_for_existing_posts');

// デフォルトのクエリでカスタムオーダーを使用
function twelor_set_default_gallery_order($query) {
    // 管理画面ではない場合のみ適用
    if (!is_admin() && $query->is_main_query()) {
        // ギャラリーのアーカイブページまたはカスタムクエリの場合
        if (is_post_type_archive('gallery') || $query->get('post_type') === 'gallery') {
            $query->set('orderby', 'menu_order');
            $query->set('order', 'ASC');
        }
        // クーポンの場合
        if (is_post_type_archive('coupon') || $query->get('post_type') === 'coupon') {
            $query->set('orderby', 'menu_order');
            $query->set('order', 'ASC');
        }
        // バナーの場合
        if (is_post_type_archive('banner') || $query->get('post_type') === 'banner') {
            $query->set('orderby', 'menu_order');
            $query->set('order', 'ASC');
        }
    }
}
add_action('pre_get_posts', 'twelor_set_default_gallery_order');

// 明示的な並び順指定がないときでも管理画面の投稿一覧でカスタムオーダーを適用
function twelor_admin_gallery_order($query) {
    if (is_admin() && $query->is_main_query()) {
        $post_type = $query->get('post_type');
       
        if (in_array($post_type, array('gallery', 'coupon', 'banner'))) {
            if (!$query->get('orderby')) {
                $query->set('orderby', 'menu_order');
                $query->set('order', 'ASC');
            }
        }
    }
}
add_action('pre_get_posts', 'twelor_admin_gallery_order');

// ギャラリーのメインカテゴリー,サブカテゴリー連動機能用JavaScript
function twelor_gallery_category_script() {
    if (get_post_type() !== 'gallery') return;
    ?>
    <script>
    jQuery(document).ready(function($) {
        const $subCategoryContainer = $('[data-key="field_gallery_sub_category"]');
        let requestVersion = 0;
        function updateSubCategories() {
            const version = ++requestVersion;
            const mainSelected = $('[name="acf[field_gallery_main_category]"]:checked').val();
            const multiple = mainSelected === 'hand';
            const $subCategories = $subCategoryContainer.find('input[type="checkbox"], input[type="radio"]');
            const $ul = $subCategoryContainer.find('ul.acf-checkbox-list, ul.acf-radio-list');
           
            if (mainSelected) {
                const currentlySelected = $subCategories.filter(':checked').map(function() {
                    return this.value;
                }).get();
               
                // AJAXでサブカテゴリーを取得
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'get_course_choices',
                        main_type: mainSelected,
                        nonce: '<?php echo wp_create_nonce("get_course_choices"); ?>'
                    },
                    success: function(response) {
                        if (response.success && version === requestVersion) {
                            // 既存の選択肢をクリア
                            $ul.empty();
                            $ul.toggleClass('acf-checkbox-list', multiple).toggleClass('acf-radio-list', !multiple);
                            $subCategoryContainer.find('.acf-label .description').text(multiple
                                ? '複数選択できます。選択した各サブカテゴリーに表示されます。カテゴリーを削除すると、その選択だけが解除されます。'
                                : 'サブカテゴリーを1つ選択してください。');
                            let selectedOne = false;
                            
                            // 新しい選択肢を追加
                            $.each(response.data, function(value, label) {
                                const $li = $('<li>');
                                const $label = $('<label>');
                                const checked = currentlySelected.includes(value) && (multiple || !selectedOne);
                                if (checked) selectedOne = true;
                                const $input = $('<input>', {
                                    type: multiple ? 'checkbox' : 'radio',
                                    name: 'acf[field_gallery_sub_category]' + (multiple ? '[]' : ''),
                                    value: value,
                                    checked: checked
                                });
                                
                                $label.append($input);
                                $label.append($('<span>').text(label));
                                $li.append($label);
                                $ul.append($li);
                            });
                            
                        }
                    }
                });
            } else {
                // メインカテゴリーが選択されていない場合、サブカテゴリーをクリア
                $ul.empty();
            }
        }

        // メインカテゴリーの変更時にサブカテゴリーを更新
        $('[name="acf[field_gallery_main_category]"]').on('change', updateSubCategories);

        // 初期選択はACFのサーバー描画を使い、既存の選択を維持する。
    });
    </script>
    <?php
}
add_action('admin_footer-post.php', 'twelor_gallery_category_script');
add_action('admin_footer-post-new.php', 'twelor_gallery_category_script');

# -------------------------------
# 管理画面一覧のカスタマイズ
# -------------------------------
// ギャラリー一覧のカラムをカスタマイズ
function twelor_add_gallery_columns($columns) {
    $new_columns = array();
    foreach ($columns as $key => $value) {
        if ($key === 'title') {
            $new_columns['thumbnail'] = '画像';
        }
        $new_columns[$key] = $value;
        if ($key === 'title') {
            $new_columns['menu_order'] = '表示順';
        }
    }
    $new_columns['display_settings'] = '表示設定';
    $new_columns['main_category'] = 'メインカテゴリー';
    $new_columns['sub_category'] = 'サブカテゴリー';
    $new_columns['bridal'] = 'ブライダル';
    $new_columns['description'] = '説明';
    if (isset($new_columns['date'])) {
        $date = $new_columns['date'];
        unset($new_columns['date']);
        $new_columns['date'] = $date;
    }
    return $new_columns;
}
add_filter('manage_gallery_posts_columns', 'twelor_add_gallery_columns');

// ギャラリー一覧のカラム内容を表示
function twelor_gallery_column_content($column_name, $post_id) {
    if ($column_name === 'thumbnail') {
        if (has_post_thumbnail($post_id)) {
            // ホバー拡大時にぼやけないよう large サイズを読み込む(表示サイズはCSSで60pxに調整)
            echo get_the_post_thumbnail($post_id, 'large');
        }
    } elseif ($column_name === 'menu_order') {
        $post = get_post($post_id);
        echo $post->menu_order;
    } elseif ($column_name === 'main_category') {
        $main_category = get_field('gallery_main_category', $post_id);
        $categories = array(
            'hand' => 'Handデザイン',
            'foot' => 'Footデザイン',
            'guest' => 'Guestデザイン',
            'arts-parts' => 'アートパーツ'
        );
        echo isset($categories[$main_category]) ? $categories[$main_category] : '';
    } elseif ($column_name === 'sub_category') {
        $main_category = get_field('gallery_main_category', $post_id);
        $sub_category = get_field('gallery_sub_category', $post_id);
        if ($main_category && $sub_category !== null) {
            echo esc_html(twelor_get_sub_category_display_name_by_value($main_category, $sub_category));
        }
    } elseif ($column_name === 'display_settings') {
        $display_top = get_field('gallery_display_top', $post_id);
        $display_gallery = get_field('gallery_display_gallery', $post_id);
        $display_text = array();
        if ($display_top) {
            $display_text[] = 'トップページ';
        }
        if ($display_gallery) {
            $display_text[] = 'ギャラリーページ';
        }
        echo implode(' / ', $display_text);
    } elseif ($column_name === 'bridal') {
        $is_bridal = get_field('gallery_is_bridal', $post_id);
        echo $is_bridal ? '✓' : '－';
    } elseif ($column_name === 'description') {
        echo get_field('gallery_description', $post_id);
    }
}
add_action('manage_gallery_posts_custom_column', 'twelor_gallery_column_content', 10, 2);

// サブカテゴリー一覧のカラムをカスタマイズ
function twelor_add_course_columns($columns) {
    unset($columns['title']);
    $new_columns = array();
    $new_columns['menu_order'] = '表示順';
    $new_columns['course_main_category'] = 'メインカテゴリー名';
    $new_columns['course_name'] = 'サブカテゴリー名';
    $new_columns['course_slug'] = 'スラッグ';
    if (isset($columns['date'])) {
        $date = $columns['date'];
        unset($columns['date']);
        $new_columns['date'] = $date;
    }
    return $new_columns;
}
add_filter('manage_course_posts_columns', 'twelor_add_course_columns');

// サブカテゴリー一覧のカラム内容を表示
function twelor_course_column_content($column_name, $post_id) {
    if ($column_name === 'menu_order') {
        $post = get_post($post_id);
        echo $post->menu_order;
    } elseif ($column_name === 'course_main_category') {
        $main_category = get_field('course_main_category', $post_id);
        $main_categories = array(
            'hand' => 'Handデザイン',
            'foot' => 'Footデザイン',
            'guest' => 'Guestデザイン',
            'arts-parts' => 'アートパーツ',
        );
        echo isset($main_categories[$main_category]) ? $main_categories[$main_category] : '';
    } elseif ($column_name === 'course_name') {
        echo get_field('course_name', $post_id);
    } elseif ($column_name === 'course_slug') {
        echo get_field('course_slug', $post_id);
    }
}
add_action('manage_course_posts_custom_column', 'twelor_course_column_content', 10, 2);

// クーポン一覧のカラムをカスタマイズ
function twelor_add_coupon_columns($columns) {
    $new_columns = array();
    foreach ($columns as $key => $value) {
        if ($key === 'title') {
            $new_columns['thumbnail'] = '画像';
        }
        $new_columns[$key] = $value;
        if ($key === 'title') {
            $new_columns['menu_order'] = '表示順';
        }
    }
    $new_columns['display_settings'] = '表示設定';
    $new_columns['price'] = 'クーポン価格';
    $new_columns['description'] = '説明文';
    if (isset($new_columns['date'])) {
        $date = $new_columns['date'];
        unset($new_columns['date']);
        $new_columns['date'] = $date;
    }
    return $new_columns;
}
add_filter('manage_coupon_posts_columns', 'twelor_add_coupon_columns');

// クーポン一覧のカラム内容を表示
function twelor_coupon_column_content($column_name, $post_id) {
    if ($column_name === 'thumbnail') {
        if (has_post_thumbnail($post_id)) {
            echo get_the_post_thumbnail($post_id, array(60, 60));
        }
    } elseif ($column_name === 'menu_order') {
        $post = get_post($post_id);
        echo $post->menu_order;
    } elseif ($column_name === 'price') {
        echo get_field('coupon_price', $post_id);
    } elseif ($column_name === 'description') {
        echo get_field('coupon_description', $post_id);
    } elseif ($column_name === 'display_settings') {
        $display_top = get_field('coupon_display_top', $post_id);
        $display_coupon = get_field('coupon_display_coupon', $post_id);
        $display_text = array();
        if ($display_top) {
            $display_text[] = 'トップページ';
        }
        if ($display_coupon) {
            $display_text[] = 'クーポンページ';
        }
        echo implode(' / ', $display_text);
    }
}
add_action('manage_coupon_posts_custom_column', 'twelor_coupon_column_content', 10, 2);

// バナー一覧のカラムをカスタマイズ
function twelor_add_banner_columns($columns) {
    $new_columns = array();
    $new_columns['thumbnail'] = '画像';
    $new_columns['title'] = 'バナー名';
    $new_columns['menu_order'] = '表示順';
    $new_columns['banner_url'] = 'URL';
    if (isset($columns['date'])) {
        $date = $columns['date'];
        unset($columns['date']);
        $new_columns['date'] = $date;
    }
    return $new_columns;
}
add_filter('manage_banner_posts_columns', 'twelor_add_banner_columns');

// バナー一覧のカラム内容を表示
function twelor_banner_column_content($column_name, $post_id) {
    if ($column_name === 'thumbnail') {
        if (has_post_thumbnail($post_id)) {
            echo get_the_post_thumbnail($post_id, array(60, 60));
        }
    } elseif ($column_name === 'menu_order') {
        $post = get_post($post_id);
        echo $post->menu_order;
    } elseif ($column_name === 'banner_url') {
        echo get_field('banner_url', $post_id);
    }
}
add_action('manage_banner_posts_custom_column', 'twelor_banner_column_content', 10, 2);

// Q&A一覧のカラムをカスタマイズ
function twelor_add_qa_columns($columns) {
    unset($columns['title']); // タイトルカラムを非表示
    $new_columns = array();
    $new_columns['type'] = '種別';
    $new_columns['question'] = '質問';
    $new_columns['answer'] = '答え';
    if (isset($columns['date'])) {
        $date = $columns['date'];
        unset($columns['date']);
        $new_columns['date'] = $date;
    }
    return $new_columns;
}
add_filter('manage_qa_posts_columns', 'twelor_add_qa_columns');

// Q&A一覧のカラム内容を表示
function twelor_qa_column_content($column_name, $post_id) {
    if ($column_name === 'menu_order') {
        $post = get_post($post_id);
        echo $post->menu_order;
    } elseif ($column_name === 'type') {
        $type_key = get_field('qa_type', $post_id);
        $types = array(
            'service' => '施術について',
            'reservation' => '予約について',
            'other' => 'その他',
        );
        echo isset($types[$type_key]) ? $types[$type_key] : '';
    } elseif ($column_name === 'question') {
        echo get_field('qa_question', $post_id);
    } elseif ($column_name === 'answer') {
        echo get_field('qa_answer', $post_id);
    }
}
add_action('manage_qa_posts_custom_column', 'twelor_qa_column_content', 10, 2);

// ホーム画像のカラムをカスタマイズ
function twelor_add_home_columns($columns) {
    $new_columns = array();
    $new_columns['thumbnail'] = 'ホーム画像';
    $new_columns['title'] = '画像名';
    if (isset($columns['date'])) {
        $date = $columns['date'];
        unset($columns['date']);
        $new_columns['date'] = $date;
    }
    return $new_columns;
}
add_filter('manage_home_posts_columns', 'twelor_add_home_columns');

// ホーム画像のカラム内容を表示
function twelor_home_column_content($column_name, $post_id) {
    if ($column_name === 'thumbnail') {
        if (has_post_thumbnail($post_id)) {
            echo get_the_post_thumbnail($post_id, array(60, 60));
        }
    }
}
add_action('manage_home_posts_custom_column', 'twelor_home_column_content', 10, 2);

// 工程表一覧のカラムをカスタマイズ
function twelor_add_process_chart_columns($columns) {
    $new_columns = array();
    $new_columns['title'] = 'タイトル';
    $new_columns['process_image'] = '工程表の画像';
    $new_columns['design_image'] = 'デザインの画像';
    if (isset($columns['date'])) {
        $date = $columns['date'];
        unset($columns['date']);
        $new_columns['date'] = $date;
    }
    return $new_columns;
}
add_filter('manage_process_chart_posts_columns', 'twelor_add_process_chart_columns');

// 工程表一覧のカラム内容を表示
function twelor_process_chart_column_content($column_name, $post_id) {
    if ($column_name === 'process_image') {
        $process_image = get_field('process_image', $post_id);
        if ($process_image) {
            $image_id = null;
            // 画像IDを取得
            if (is_numeric($process_image)) {
                $image_id = $process_image;
            } elseif (is_array($process_image) && isset($process_image['id'])) {
                $image_id = $process_image['id'];
            }
            
            // 既存のthumbnailサイズを使用（新しい画像サイズを生成しない）
            if ($image_id) {
                $image_url = wp_get_attachment_image_url($image_id, 'thumbnail');
                if ($image_url) {
                    echo '<img src="' . esc_url($image_url) . '" alt="工程表の画像" style="width: 100px; height: 100px; object-fit: cover;" />';
                } else {
                    echo '未設定';
                }
            } elseif (is_array($process_image) && isset($process_image['url'])) {
                // 画像IDがない場合は元のURLを使用
                echo '<img src="' . esc_url($process_image['url']) . '" alt="工程表の画像" style="width: 100px; height: 100px; object-fit: cover;" />';
            } elseif (is_string($process_image)) {
                echo '<img src="' . esc_url($process_image) . '" alt="工程表の画像" style="width: 100px; height: 100px; object-fit: cover;" />';
            } else {
                echo '未設定';
            }
        } else {
            echo '未設定';
        }
    } elseif ($column_name === 'design_image') {
        $design_image = get_field('design_image', $post_id);
        if ($design_image) {
            $image_id = null;
            // 画像IDを取得
            if (is_numeric($design_image)) {
                $image_id = $design_image;
            } elseif (is_array($design_image) && isset($design_image['id'])) {
                $image_id = $design_image['id'];
            }
            
            // 既存のthumbnailサイズを使用（新しい画像サイズを生成しない）
            if ($image_id) {
                $image_url = wp_get_attachment_image_url($image_id, 'thumbnail');
                if ($image_url) {
                    echo '<img src="' . esc_url($image_url) . '" alt="デザインの画像" style="width: 100px; height: 100px; object-fit: cover;" />';
                } else {
                    echo '未設定';
                }
            } elseif (is_array($design_image) && isset($design_image['url'])) {
                // 画像IDがない場合は元のURLを使用
                echo '<img src="' . esc_url($design_image['url']) . '" alt="デザインの画像" style="width: 100px; height: 100px; object-fit: cover;" />';
            } elseif (is_string($design_image)) {
                echo '<img src="' . esc_url($design_image) . '" alt="デザインの画像" style="width: 100px; height: 100px; object-fit: cover;" />';
            } else {
                echo '未設定';
            }
        } else {
            echo '未設定';
        }
    }
}
add_action('manage_process_chart_posts_custom_column', 'twelor_process_chart_column_content', 10, 2);

// Q&Aの表示順列をソート可能にする
function twelor_sortable_qa_columns($columns) {
    $columns['menu_order'] = 'menu_order';
    return $columns;
}
add_filter('manage_edit-qa_sortable_columns', 'twelor_sortable_qa_columns');

// クーポンの表示順列をソート可能にする
function twelor_sortable_columns($columns) {
    $columns['menu_order'] = 'menu_order';
    return $columns;
}
add_filter('manage_edit-coupon_sortable_columns', 'twelor_sortable_columns');

// ギャラリーの表示順列をソート可能にする
function twelor_sortable_gallery_columns($columns) {
    $columns['menu_order'] = 'menu_order';
    return $columns;
}
add_filter('manage_edit-gallery_sortable_columns', 'twelor_sortable_gallery_columns');

// サブカテゴリーの表示順列をソート可能にする
function twelor_sortable_course_columns($columns) {
    $columns['menu_order'] = 'menu_order';
    return $columns;
}
add_filter('manage_edit-course_sortable_columns', 'twelor_sortable_course_columns');

// バナーの表示順列をソート可能にする
function twelor_sortable_banner_columns($columns) {
    $columns['menu_order'] = 'menu_order';
    return $columns;
}
add_filter('manage_edit-banner_sortable_columns', 'twelor_sortable_banner_columns');

// 管理画面の一覧のスタイル調整
function twelor_admin_columns_style() {
    echo '<style>
        .column-thumbnail { width: 80px; }
        .column-thumbnail img {
            border-radius: 4px;
            width: 60px;
            height: 60px;
            object-fit: cover;
        }
        /* ギャラリー一覧では画像をホバーで拡大表示 */
        .post-type-gallery .column-thumbnail img {
            transition: transform 0.2s ease;
        }
        .post-type-gallery .column-thumbnail img:hover {
            position: relative;
            z-index: 100;
            transform: scale(6);
            transform-origin: left center;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.3);
        }
        .column-menu_order {
            width: 100px;
        }
        .column-main_category,
        .column-sub_category,
        .column-price,
        .column-bridal {
            width: 150px;
        }
        .column-display_settings {
            width: 200px;
        }
        .column-title,
        .column-period,
        .column-position,
        .column-description {
            width: 300px;
        }
        .ui-sortable tr {
            cursor: move;
        }
        .ui-sortable tr:hover {
            background-color: #f0f0f0;
        }
        .ui-sortable-helper {
            background-color: #fff !important;
            box-shadow: 0 2px 8px rgba(0,0,0,0.3);
        }
    </style>';
}
add_action('admin_head', 'twelor_admin_columns_style');

// 管理画面カスタムオーダー用のスタイル
function twelor_custom_order_admin_script() {
    global $post_type;

    // ギャラリー、クーポン、サブカテゴリー、バナーの一覧ページでのみ読み込み
    if (in_array($post_type, array('gallery', 'coupon', 'course', 'banner'))) {
        ?>
        <script>
        jQuery(document).ready(function($) {
            // ドラッグ&ドロップの視覚的フィードバックを改善
            $('.wp-list-table tbody').addClass('ui-sortable');
           
            // ソート後の処理を改善
            $('.wp-list-table tbody').on('sortstop', function(event, ui) {
                // ソート完了後に行の背景色をリセット
                setTimeout(function() {
                    $('.wp-list-table tbody tr').css('background-color', '');
                }, 100);
            });
        });
        </script>
        <?php
    }
}
add_action('admin_footer', 'twelor_custom_order_admin_script');

# -------------------------------
# バリデーション
# -------------------------------
// ACFプラグインが有効かチェック
function twelor_check_acf() {
    if (!function_exists('acf_add_local_field_group')) {
        add_action('admin_notices', 'twelor_acf_notice');
    }
}
add_action('admin_init', 'twelor_check_acf');

// ACF通知
function twelor_acf_notice() {
    ?>
    <div class="notice notice-warning is-dismissible">
        <p><?php _e('twelorテーマは Advanced Custom Fields プラグインが必要です。インストールして有効化してください。', 'twelor'); ?></p>
    </div>
    <?php
}

// リライトルール
function twelor_add_gallery_rewrite_rules() {
    // HAND定額コース
    add_rewrite_rule(
        'gallery_hand_design/([^/]+)/page/([0-9]+)/?$',
        'index.php?pagename=gallery-template&gallery_main_category=hand&gallery_sub_category=$matches[1]&paged=$matches[2]',
        'top'
    );
    add_rewrite_rule(
        'gallery_hand_design/([^/]+)/?$',
        'index.php?pagename=gallery-template&gallery_main_category=hand&gallery_sub_category=$matches[1]',
        'top'
    );

    // FOOT定額コース
    add_rewrite_rule(
        'gallery_foot_design/([^/]+)/page/([0-9]+)/?$',
        'index.php?pagename=gallery-template&gallery_main_category=foot&gallery_sub_category=$matches[1]&paged=$matches[2]',
        'top'
    );
    add_rewrite_rule(
        'gallery_foot_design/([^/]+)/?$',
        'index.php?pagename=gallery-template&gallery_main_category=foot&gallery_sub_category=$matches[1]',
        'top'
    );

    // GUESTギャラリー
    add_rewrite_rule(
        'gallery_guest_nail/([^/]+)/page/([0-9]+)/?$',
        'index.php?pagename=gallery-template&gallery_main_category=guest&gallery_sub_category=$matches[1]&paged=$matches[2]',
        'top'
    );
    add_rewrite_rule(
        'gallery_guest_nail/([^/]+)/?$',
        'index.php?pagename=gallery-template&gallery_main_category=guest&gallery_sub_category=$matches[1]',
        'top'
    );

    // アート・パーツ
    add_rewrite_rule(
        'gallery_arts_parts/([^/]+)/page/([0-9]+)/?$',
        'index.php?pagename=gallery-template&gallery_main_category=arts-parts&gallery_sub_category=$matches[1]&paged=$matches[2]',
        'top'
    );
    add_rewrite_rule(
        'gallery_arts_parts/([^/]+)/?$',
        'index.php?pagename=gallery-template&gallery_main_category=arts-parts&gallery_sub_category=$matches[1]',
        'top'
    );

    // クーポン
    add_rewrite_rule(
        'coupon/([^/]+)/page/([0-9]+)/?$',
        'index.php?pagename=coupon&nailist=$matches[1]&paged=$matches[2]',
        'top'
    );
    add_rewrite_rule(
        'coupon/([^/]+)/?$',
        'index.php?pagename=coupon&nailist=$matches[1]',
        'top'
    );
}
add_action('init', 'twelor_add_gallery_rewrite_rules');

// クエリ変数の追加
function twelor_add_gallery_query_vars($vars) {
    $vars[] = 'gallery_main_category';
    $vars[] = 'gallery_sub_category';
    $vars[] = 'nailist';
    $vars[] = 'paged';
    return $vars;
}
add_filter('query_vars', 'twelor_add_gallery_query_vars');

// リライトルールの更新
function twelor_flush_gallery_rewrite_rules() {
    twelor_add_gallery_rewrite_rules();
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'twelor_flush_gallery_rewrite_rules');

// 管理画面のギャラリー一覧にフィルターを追加
function twelor_add_gallery_filters() {
    global $typenow;
    if ($typenow === 'gallery') {
        // メインカテゴリーの選択肢
        $main_categories = array(
            'hand' => 'Handデザイン',
            'foot' => 'Footデザイン',
            'guest' => 'Guestデザイン',
            'arts-parts' => 'アートパーツ'
        );

        // 現在選択されている値を取得
        $current_main = isset($_GET['main_category']) ? $_GET['main_category'] : '';
        $current_sub = isset($_GET['sub_category']) ? $_GET['sub_category'] : '';

        // メインカテゴリーのドロップダウン
        echo '<select name="main_category" id="main-category-filter">';
        echo '<option value="">メインカテゴリーを選択</option>';
        foreach ($main_categories as $value => $label) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($value),
                selected($current_main, $value, false),
                esc_html($label)
            );
        }
        echo '</select>';

        // サブカテゴリーのドロップダウン
        echo '<select name="sub_category" id="sub-category-filter">';
        echo '<option value="">サブカテゴリーを選択</option>';
        if($current_main){
            $sub_categories = twelor_get_course_choices($current_main);
            foreach ($sub_categories as $value => $label) {
                if ($current_main === 'guest' && $value === 'list') {
                    continue;
                }
                printf(
                    '<option value="%s" %s>%s</option>',
                    esc_attr($value),
                    selected($current_sub, $value, false),
                    esc_html($label)
                );
            }
        }
        echo '</select>';

        // 現在選択されているメインカテゴリーをJavaScriptに渡す
        echo '<script>
        jQuery(document).ready(function($) {
            var currentMain = "' . esc_js($current_main) . '";
            if (currentMain) {
                $("#main-category-filter").trigger("change");
            }
        });
        </script>';
    }
}
add_action('restrict_manage_posts', 'twelor_add_gallery_filters');

// ギャラリーのフィルター条件を適用
function twelor_apply_gallery_filters($query) {
    global $pagenow, $typenow;
   
    if (is_admin() && $query->is_main_query() && $pagenow === 'edit.php' && $typenow === 'gallery') {
        $meta_query = array('relation' => 'AND');

        // メインカテゴリーのフィルター
        if (!empty($_GET['main_category'])) {
            $meta_query[] = array(
                'key' => 'gallery_main_category',
                'value' => $_GET['main_category'],
                'compare' => '='
            );
        }

        // サブカテゴリーのフィルター
        if (!empty($_GET['sub_category'])) {
            $meta_query[] = twelor_gallery_sub_category_meta_query(sanitize_text_field(wp_unslash($_GET['sub_category'])));
        }

        if (count($meta_query) > 1) {
            $query->set('meta_query', $meta_query);
        }
    }
}
add_action('pre_get_posts', 'twelor_apply_gallery_filters');

// 管理画面のサブカテゴリー一覧にフィルターを追加
function twelor_add_course_filters() {
    global $typenow;
    if ($typenow === 'course') {
        // メインカテゴリーの選択肢
        $main_categories = array(
            'hand' => 'Handデザイン',
            'foot' => 'Footデザイン',
            'arts-parts' => 'アートパーツ'
        );

        // 現在選択されている値を取得
        $current_main = isset($_GET['course_main_category_filter']) ? $_GET['course_main_category_filter'] : '';

        // メインカテゴリーのドロップダウン
        echo '<select name="course_main_category_filter">';
        echo '<option value="">メインカテゴリーで絞り込み</option>';
        foreach ($main_categories as $value => $label) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($value),
                selected($current_main, $value, false),
                esc_html($label)
            );
        }
        echo '</select>';
    }
}
add_action('restrict_manage_posts', 'twelor_add_course_filters');

// サブカテゴリーのフィルター条件を適用
function twelor_apply_course_filters($query) {
    global $pagenow, $typenow;
    if ($pagenow === 'edit.php' && $typenow === 'course' && is_admin() && $query->is_main_query()) {
        if (!empty($_GET['course_main_category_filter'])) {
            $meta_query = (array) $query->get('meta_query');
            if (empty($meta_query)) {
                $meta_query = array('relation' => 'AND');
            }
            $meta_query[] = array(
                'key' => 'course_main_category',
                'value' => $_GET['course_main_category_filter'],
                'compare' => '='
            );
            $query->set('meta_query', $meta_query);
        }
    }
}
add_action('pre_get_posts', 'twelor_apply_course_filters');

// フィルターのスタイルを追加
function twelor_admin_filters_style() {
    global $typenow;
    if ($typenow === 'gallery') {
        ?>
        <style>
            .tablenav select[name="main_category"],
            .tablenav select[name="sub_category"] {
                float: left;
                margin: 0 8px 0 0;
                padding: 0 24px 0 8px;
                min-width: 200px;
                height: 30px;
                line-height: 30px;
                font-size: 13px;
                color: #2c3338;
                border-color: #8c8f94;
                border-radius: 3px;
                background-color: #fff;
                background-repeat: no-repeat;
                background-position: right 5px center;
                background-size: 16px 16px;
            }
            .tablenav select[name="main_category"]:focus,
            .tablenav select[name="sub_category"]:focus {
                border-color: #2271b1;
                box-shadow: 0 0 0 1px #2271b1;
                outline: 2px solid transparent;
            }
            .tablenav select[name="main_category"]:hover,
            .tablenav select[name="sub_category"]:hover {
                border-color: #2271b1;
            }
            .tablenav select[name="main_category"] option,
            .tablenav select[name="sub_category"] option {
                padding: 4px 8px;
            }
        </style>
        <?php
    }
}
add_action('admin_head', 'twelor_admin_filters_style');

// トップページのギャラリー表示制御
function twelor_get_top_gallery_posts($limit = 9) {
    $args = array(
        'post_type' => 'gallery',
        'posts_per_page' => $limit,
        'meta_query' => array(
            'relation' => 'AND',
            array(
                'key' => 'gallery_display_top',
                'value' => '1',
                'compare' => '='
            )
        ),
        'orderby' => array(
            'menu_order' => 'ASC',
            'date' => 'DESC'
        )
    );
    return new WP_Query($args);
}

// ギャラリーページのギャラリー表示制御
function twelor_get_gallery_page_posts($main_category = '', $sub_category = '', $posts_per_page = 20, $paged = 1) {
    $meta_query = array('relation' => 'AND');
   
    // 表示設定の条件
    $meta_query[] = array(
        'key' => 'gallery_display_gallery',
        'value' => '1',
        'compare' => '='
    );
   
    // メインカテゴリーの条件
    if (!empty($main_category)) {
        $meta_query[] = array(
            'key' => 'gallery_main_category',
            'value' => $main_category,
            'compare' => '='
        );
    }
   
    // サブカテゴリーの条件（Guestと一覧は絞り込まず全件表示。bridalは専用の条件で絞り込む）
    if ($main_category !== 'guest' && !empty($sub_category) && $sub_category !== 'list' && $sub_category !== 'bridal') {
        $meta_query[] = twelor_gallery_sub_category_meta_query($sub_category);
    }

    // ブライダルデザインの条件
    if ($sub_category === 'bridal') {
        $meta_query[] = array(
            'key' => 'gallery_is_bridal',
            'value' => '1',
            'compare' => '='
        );
    }
   
    $args = array(
        'post_type' => 'gallery',
        'posts_per_page' => $posts_per_page,
        'paged' => $paged,
        'meta_query' => $meta_query,
        'orderby' => array(
            'menu_order' => 'ASC',
            'date' => 'DESC'
        )
    );
    
   
    return new WP_Query($args);
}

// トップページのクーポン表示制御
function twelor_get_top_coupon_posts($limit = 12) {
    $args = array(
        'post_type' => 'coupon',
        'posts_per_page' => $limit,
        'meta_query' => array(
            'relation' => 'AND',
            array(
                'key' => 'coupon_display_top',
                'value' => '1',
                'compare' => '='
            )
        ),
        'orderby' => array(
            'menu_order' => 'ASC',
            'date' => 'DESC'
        )
    );
    return new WP_Query($args);
}

// クーポンページのクーポン表示制御
function fascina_get_coupon_page_posts($posts_per_page = 9, $paged = 1) {
    $args = array(
        'post_type' => 'coupon',
        'posts_per_page' => $posts_per_page,
        'paged' => $paged,
        'meta_query' => array(
            array(
                'key' => 'coupon_display_coupon',
                'value' => '1',
                'compare' => '='
            )
        ),
        'orderby' => array(
            'menu_order' => 'ASC',
            'date' => 'DESC'
        )
    );
    return new WP_Query($args);
}

// クイック編集フィールドの追加
function twelor_add_quick_edit_fields($column_name, $post_type) {
    if (!in_array($post_type, ['gallery', 'coupon']) || $column_name !== 'display_settings') return;
   
    $post_type_label = $post_type === 'gallery' ? 'ギャラリー' : 'クーポン';
    $field_name = $post_type . '_display_settings';
    ?>
    <fieldset class="inline-edit-col-display">
        <div class="inline-edit-col">
            <label class="alignleft">
                <span class="title">表示設定</span>
                <span class="input-text-wrap">
                    <select name="<?php echo esc_attr($field_name); ?>">
                        <option value="both">両方に表示</option>
                        <option value="top">トップページのみ</option>
                        <option value="<?php echo esc_attr($post_type); ?>"><?php echo esc_html($post_type_label); ?>ページのみ</option>
                        <option value="none">両方非表示</option>
                    </select>
                </span>
            </label>
        </div>
    </fieldset>
    <?php
}
add_action('quick_edit_custom_box', 'twelor_add_quick_edit_fields', 10, 2);

// クイック編集用のJavaScript
function twelor_quick_edit_script() {
    global $post_type;
    if (!in_array($post_type, ['gallery', 'coupon'])) return;
   
    $post_type_label = $post_type === 'gallery' ? 'ギャラリー' : 'クーポン';
    $field_name = $post_type . '_display_settings';
    ?>
    <script>
    jQuery(document).ready(function($) {
        var $wp_inline_edit = inlineEditPost.edit;
       
        inlineEditPost.edit = function(id) {
            $wp_inline_edit.apply(this, arguments);
           
            var post_id = 0;
            if (typeof(id) == 'object') {
                post_id = parseInt(this.getId(id));
            }
           
            if (post_id > 0) {
                var $post_row = $('#post-' + post_id);
                var $edit_row = $('#edit-' + post_id);
               
                // 表示設定の値を取得
                var display_text = $post_row.find('.column-display_settings').text();
                var display_top = display_text.indexOf('トップページ') !== -1;
                var display_page = display_text.indexOf('<?php echo esc_js($post_type_label); ?>ページ') !== -1;
               
                // 表示設定の選択値を設定
                var display_value = 'both';
                if (display_top && !display_page) {
                    display_value = 'top';
                } else if (!display_top && display_page) {
                    display_value = '<?php echo esc_js($post_type); ?>';
                } else if (!display_top && !display_page) {
                    display_value = 'none';
                }
               
                $edit_row.find('select[name="<?php echo esc_js($field_name); ?>"]').val(display_value);
            }
        };
    });
    </script>
    <?php
}
add_action('admin_footer-edit.php', 'twelor_quick_edit_script');

// クイック編集の保存処理
function twelor_save_quick_edit($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
   
    $post_type = get_post_type($post_id);
    if (!in_array($post_type, ['gallery', 'coupon'])) return;

    $field_name = $post_type . '_display_settings';
    if (isset($_POST[$field_name])) {
        $display_settings = $_POST[$field_name];
       
        // トップページ表示設定
        $display_top = ($display_settings === 'both' || $display_settings === 'top') ? '1' : '0';
        update_field($post_type . '_display_top', $display_top, $post_id);
       
        // ページ表示設定
        $display_page = ($display_settings === 'both' || $display_settings === $post_type) ? '1' : '0';
        update_field($post_type . '_display_' . $post_type, $display_page, $post_id);
    }
}
add_action('save_post', 'twelor_save_quick_edit');

// クイック編集のスタイル調整
function twelor_quick_edit_style() {
    global $post_type;
    if (!in_array($post_type, ['gallery', 'coupon'])) return;
    ?>
    <style>
        .inline-edit-col-left .inline-edit-col,
        .inline-edit-col-display .inline-edit-col {
            margin: 0 0 0 10px;
        }
        .inline-edit-col-left .inline-edit-col select,
        .inline-edit-col-display .inline-edit-col select {
            width: 100%;
            max-width: 200px;
        }
        /* 順序,ステータスフィールドとスラッグ,日付,パスワードフィールド非表示 */
        .inline-edit-col-right,
        .inline-edit-col-left .inline-edit-col fieldset,
        .inline-edit-col-left .inline-edit-col div {
            display: none;
        }
    </style>
    <?php
}
add_action('admin_head', 'twelor_quick_edit_style');

// ギャラリー、クーポン、サブカテゴリー登録時にmenu_orderの自動設定
function twelor_auto_set_menu_order($data, $postarr) {
    if (!in_array($data['post_type'], array('gallery', 'coupon', 'course', 'banner', 'nailist'))) {
        return $data;
    }

    if ($data['post_status'] !== 'auto-draft' &&
        (!isset($postarr['menu_order']) || $postarr['menu_order'] == 0)) {

        global $wpdb;
        $min_order = $wpdb->get_var($wpdb->prepare(
            "SELECT MIN(menu_order) FROM {$wpdb->posts} WHERE post_type = %s AND post_status != 'trash' AND post_status != 'auto-draft'",
            $data['post_type']
        ));

        $data['menu_order'] = max(0, intval($min_order));
    }
   
    return $data;
}
add_filter('wp_insert_post_data', 'twelor_auto_set_menu_order', 10, 2);

// 新規登録、更新時の表示順フィールド削除
function twelor_hide_menu_order_field() {
    global $post_type;
    if (in_array($post_type, array('gallery', 'coupon', 'course', 'banner'))) {
        echo '<style>
            #pageparentdiv,
            #pageparentdiv .inside {
                display: none !important;
            }
        </style>';
    }
}
add_action('admin_head', 'twelor_hide_menu_order_field');

// 管理画面のギャラリー一覧でメインカテゴリーを選択時サブカテゴリーを動的に更新する処理
function twelor_admin_filters_script() {
    global $typenow;
    if ($typenow === 'gallery') {
        $current_main = isset($_GET['main_category']) ? $_GET['main_category'] : '';
        $current_sub = isset($_GET['sub_category']) ? $_GET['sub_category'] : '';
        ?>
        <script>
        jQuery(document).ready(function($) {
            var currentMain = '<?php echo esc_js($current_main); ?>';
            var currentSub = '<?php echo esc_js($current_sub); ?>';
            
            function updateSubCategories(mainCategory, selectedValue) {
                var $subCategorySelect = $('#sub-category-filter');
                
                if (mainCategory) {
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'get_course_choices',
                            main_type: mainCategory,
                            nonce: '<?php echo wp_create_nonce("get_course_choices"); ?>'
                        },
                        success: function(response) {
                            if (response.success) {
                                $subCategorySelect.html('<option value="">サブカテゴリーを選択</option>');
                                $.each(response.data, function(slug, name) {
                                    // Guestギャラリーの場合は「list」を除外
                                    if (mainCategory === 'guest' && slug === 'list') {
                                        return;
                                    }
                                    var selected = (selectedValue === slug) ? ' selected' : '';
                                    $subCategorySelect.append('<option value="' + slug + '"' + selected + '>' + name + '</option>');
                                });
                                $subCategorySelect.prop('disabled', false);
                            }
                        }
                    });
                } else {
                    $subCategorySelect.html('<option value="">サブカテゴリーを選択</option>').prop('disabled', true);
                }
            }

            // メインカテゴリー変更時の処理
            $('#main-category-filter').on('change', function() {
                var mainCategory = $(this).val();
                updateSubCategories(mainCategory, '');
            });

            // 初期表示時の処理
            if (currentMain) {
                updateSubCategories(currentMain, currentSub);
            }
        });
        </script>
        <?php
    }
}
add_action('admin_footer-edit.php', 'twelor_admin_filters_script');

// ACFが値を保存する前に、現在のスラッグを保持する。
function twelor_capture_course_slug_before_save($post_id) {
    if (get_post_type($post_id) === 'course') {
        update_post_meta($post_id, '_old_course_slug', get_post_meta($post_id, 'course_slug', true));
    }
}
add_action('acf/save_post', 'twelor_capture_course_slug_before_save', 5);

// ACFの保存後、変更されたスラッグだけを置換する。
function twelor_update_gallery_sub_categories_on_course_slug_change($post_id) {
    if (get_post_type($post_id) !== 'course') {
        return;
    }
    
    $old_slug = get_post_meta($post_id, '_old_course_slug', true);
    $new_slug = get_post_meta($post_id, 'course_slug', true);
    $main_category = get_post_meta($post_id, 'course_main_category', true);
    
    // スラッグが変更された場合のみ処理
    if ($old_slug && $new_slug && $old_slug !== $new_slug && $main_category) {
        // 古いスラッグを使用しているギャラリーを検索
        $galleries = get_posts(array(
            'post_type' => 'gallery',
            'posts_per_page' => -1,
            'post_status' => 'any',
            'meta_query' => array(
                'relation' => 'AND',
                array(
                    'key' => 'gallery_main_category',
                    'value' => $main_category,
                    'compare' => '='
                ),
                twelor_gallery_sub_category_meta_query($old_slug)
            )
        ));
        
        // ギャラリーのサブカテゴリーを新しいスラッグに更新
        foreach ($galleries as $gallery) {
            $selected = twelor_normalize_gallery_sub_categories(get_post_meta($gallery->ID, 'gallery_sub_category', true));
            $selected = array_map(function($slug) use ($old_slug, $new_slug) {
                return $slug === $old_slug ? $new_slug : $slug;
            }, $selected);
            update_field('field_gallery_sub_category', twelor_normalize_gallery_sub_categories($selected), $gallery->ID);
        }
    }
    
    // 新しいスラッグを保存
    update_post_meta($post_id, '_old_course_slug', $new_slug);
    
}
add_action('acf/save_post', 'twelor_update_gallery_sub_categories_on_course_slug_change', 20);

// AJAXハンドラー
function twelor_ajax_get_course_choices() {
    check_ajax_referer('get_course_choices', 'nonce');
   
    $main_type = sanitize_text_field($_POST['main_type']);
    $sub_categories = twelor_get_course_choices($main_type);
   
    wp_send_json_success($sub_categories);
}
add_action('wp_ajax_get_course_choices', 'twelor_ajax_get_course_choices');
