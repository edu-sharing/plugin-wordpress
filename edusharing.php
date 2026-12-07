<?php

/**
 * Plugin Name: Edusharing
 * Description: Adds a Edusharing-Block to the Gutenberg-Editor
 * Version:     2.1.4
 * Author:      metaVentis GmbH
 * Author URI:  http://metaventis.com
 * Requires at least: 6.6
 * Requires PHP: 8.3
 * Text Domain: edusharing
 * Domain Path: /languages
 * License:     GNU GPL v3 or later
 * License URI: http://www.gnu.org/copyleft/gpl.html
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once(dirname(__FILE__).'/lib/RenderParameter.php');
require_once(dirname(__FILE__).'/optionsPage.php');
require_once(dirname(__FILE__).'/import_metadata_page.php');
require_once(dirname(__FILE__).'/proxy-api.php');
require_once(dirname(__FILE__).'/block-api.php');
require_once(plugin_dir_path(__FILE__) . '/classes/class_mod_edusharing_service.php');
require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_utility_functions.php');
require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_post_usages.php');
require_once(plugin_dir_path(__FILE__) . 'eduSharingAutoloader.php');

$post_ID = Null;
$postTitle = Null;

function custom_scripts() {
    $repoUrl = rtrim(get_option('es_repo_url'), '/');
    wp_register_script('es-rendering-service-env', '', [], null, false);

    $repoUrlJs = wp_json_encode($repoUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $inlineEnv = "window.__env = window.__env || {};\n"
        . "window.__env.EDU_SHARING_API_URL = {$repoUrlJs} + '/rest';\n"
        . "window.__EDUSHARING_PUBLIC_PATH__ = {$repoUrlJs} + '/web-components/rendering-service/';\n";

    wp_add_inline_script('es-rendering-service-env', $inlineEnv, 'before');
    wp_enqueue_script('es-rendering-service-env');

    wp_register_script( 'edu', plugins_url('/edu.js', __FILE__), array('jquery'), filemtime(plugin_dir_path(__FILE__) . 'edu.js'));
    wp_enqueue_script( 'edu' );
}
add_action('wp_enqueue_scripts', 'custom_scripts');

/**
 * Enqueue the block's assets for the editor.
 *
 * wp-blocks:  The registerBlockType() function to register blocks.
 * wp-element: The wp.element.createElement() function to create elements.
 * wp-i18n:    The __() function for internationalization.
 *
 * @since 1.0.0
 */
function es_block_init() {
    $asset_file = plugin_dir_path(__FILE__) . 'build/index.asset.php';
    $asset = file_exists($asset_file)
        ? include $asset_file
        : array(
            'dependencies' => array(),
            'version'      => filemtime(plugin_dir_path(__FILE__) . 'build/index.js'),
        );
    wp_register_script(
        'es-edusharing-block',
        plugins_url('/build/index.js', __FILE__),
        array( 'wp-editor', 'wp-blocks', 'wp-i18n', 'wp-element', 'wp-components' ),
        filemtime(plugin_dir_path(__FILE__) . '/build/index.js')
    );

    register_block_type( 'es/edusharing-block', array(
        'render_callback' => 'es_render_callback',
        'editor_script' => 'es-edusharing-block'
    ) );

    register_block_type( 'es/edusharing-widget', array(
        'render_callback' => 'es_widget_render_callback',
        'editor_script' => 'es-edusharing-block'
    ) );
}
add_action( 'init', 'es_block_init' );

//load translations
function edusharing_load_plugin_textdomain() {
    load_plugin_textdomain( 'edusharing', FALSE, basename( dirname( __FILE__ ) ) . '/languages/' );
}
add_action( 'plugins_loaded', 'edusharing_load_plugin_textdomain' );

function es_set_script_translations() {
    wp_set_script_translations( 'es-edusharing-block', 'edusharing', plugin_dir_path( __FILE__ ) . 'languages' );
}
add_action('init', 'es_set_script_translations');

function es_block_styles_enqueue() {
    $service = new class_mod_edusharing_service();
    if (!$service->has_rendering_2()) {
        wp_enqueue_style(
            'es-block-styles-example-style', // Handle.
            plugins_url('/css/style.css', __FILE__), // style.css: This file styles the block.
            array(),
            filemtime(plugin_dir_path(__FILE__) . '/css/style.css') // filemtime — Gets file modification time.
        );
    }
}
add_action('enqueue_block_assets', 'es_block_styles_enqueue');

function es_admin_style() {
    wp_enqueue_style('es_admin_css', plugins_url('/css/admin.css', __FILE__));
}
add_action('admin_enqueue_scripts', 'es_admin_style');

// register custom meta tag field
function es_register_meta() {
    register_meta( 'post', 'es_repo_domain', array(
        'show_in_rest' => true,
        'single' => true,
        'type' => 'string',
    ) );
    // The repository ticket is deliberately NOT registered as post meta: REST-exposed meta is
    // readable by anyone for published posts, and the ticket is a login session for the repository.
    register_meta( 'post', 'es_plugin_url', array(
        'show_in_rest' => true,
        'single' => true,
        'type' => 'string',
    ) );
}
add_action( 'rest_api_init', 'es_register_meta' );

// One-time cleanup: versions before 2.1.4 stored the editor's repository ticket in post meta,
// where it was publicly readable via the REST API. Remove all stored tickets.
function es_upgrade_remove_stored_tickets() {
    if ( version_compare( (string) get_option( 'es_db_version', '0' ), '2.1.4', '<' ) ) {
        delete_post_meta_by_key( 'es_repo_ticket' );
        update_option( 'es_db_version', '2.1.4' );
    }
}
add_action( 'init', 'es_upgrade_remove_stored_tickets' );

function fill_post_meta($post_ID, $post) {
    update_post_meta( $post_ID, 'es_repo_domain', get_option('es_repo_url') );
    update_post_meta( $post_ID, 'es_plugin_url', plugins_url() );
}
add_action( 'wp_insert_post', 'fill_post_meta', 10, 3 );

function es_widget_render_callback($attributes) {
    $html = isset($attributes['html']) ? trim((string) $attributes['html']) : '';
    if ($html === '') {
        return '';
    }
    $repoUrl = rtrim(get_option('es_repo_url'), '/');

    $widgetPolyfills = $repoUrl . '/web-components/app/polyfills.js';
    wp_register_script_module('es-widget-polyfills', $widgetPolyfills, [], null);
    wp_enqueue_script_module('es-widget-polyfills');

    $widgetMain = $repoUrl . '/web-components/app/main.js';
    wp_register_script_module('es-widget-main', $widgetMain, [], null);
    wp_enqueue_script_module('es-widget-main');

    $widgetCss = $repoUrl . '/web-components/app/styles.css';
    wp_enqueue_style(
        'es-widget-styles',
        $widgetCss,
        [],
        null
    );

    $allowed = [
        'edu-sharing-generic-widget' => [
            'context-node-id'    => true,
            'widget-type'        => true,
            'config-overwrite'   => true,
            'node-id'            => true,
            'propagated-node-id' => true,
            'search-text'        => true
        ],
    ];

    $allowed = apply_filters('es_widget_allowed_html', $allowed);

    return wp_kses($html, $allowed);
}

/**
 * What the website shows in place of an object it cannot show (deleted in the repository, no
 * usage, repository unreachable, ...): the rest of the post stays intact.
 */
function es_object_notice(): string {
    return '<div class="eduObject"><div class="eduNotice">'
        . esc_html__( 'The given object could not be fetched. It might be deleted.', 'edusharing' )
        . '</div></div>';
}

/**
 * The object as a figure with the block's alignment (the theme's align classes) and its caption.
 * The width is the object's, so that a floated or centred object keeps its caption below it.
 */
function es_object_figure(string $object, array $attributes, string $align): string {
    static $styled = false;
    if (!$styled) {
        // :where() keeps the browser's figure margins off without outweighing the theme's
        // alignment rules (e.g. .aligncenter's auto margins).
        wp_register_style('es-object-figure', false, [], null);
        wp_enqueue_style('es-object-figure');
        wp_add_inline_style('es-object-figure', ':where(figure.eduObject){margin-left:0;margin-right:0;max-width:100%;}');
        $styled = true;
    }
    $classes = ['eduObject', 'wp-block-es-edusharing-block'];
    if ($align !== '') {
        $classes[] = 'align' . $align;
    }
    $width = (int)($attributes['objectWidth'] ?? 0);
    $style = $width > 0 && !in_array($align, ['wide', 'full'], true) ? ' style="width:' . $width . 'px"' : '';
    $caption = trim((string)($attributes['objectCaption'] ?? ''));
    $figcaption = $caption === ''
        ? ''
        : '<figcaption class="wp-element-caption eduCaption">' . nl2br(esc_html($caption)) . '</figcaption>';
    return '<figure class="' . esc_attr(implode(' ', $classes)) . '"' . $style . '>' . $object . $figcaption . '</figure>';
}

//render frontend
function es_render_callback($attributes) {
    // Any error here would end the whole page (and the editor's REST responses, which render the
    // post as well) with a fatal error: show a notice in the object's place instead.
    try {
        return es_render_object($attributes);
    } catch (Throwable $throwable) {
        error_log('edu-sharing: object ' . ($attributes['nodeID'] ?? '?') . ' of post ' . get_the_ID()
            . ' not shown: ' . $throwable->getMessage());
        return es_object_notice();
    }
}

function es_render_object($attributes) {
    if (empty($attributes['nodeID'])) {
        // A block without an object yet.
        return false;
    }
    if (!mod_edusharing_utility_functions::is_valid_node_id((string)$attributes['nodeID'])) {
        throw new Exception('invalid node ID');
    }
    $service = new class_mod_edusharing_service();
    $has_rendering2 = $service->has_rendering_2();
    $post_ID = get_the_ID();
    $mediaType = $attributes['mediaType'] ?? '';
    $align = $attributes['align'] ?? '';
    // Block attributes are user-controlled (Contributors can write them): only allow known values.
    $align = in_array($align, ['left', 'right', 'center', 'wide', 'full'], true) ? $align : '';
    //check for data then generate the inline-html
    if ($attributes['nodeID']){
        // Ensure that user exists in repository.
        if (is_user_logged_in() && !$has_rendering2) {
            try {
                $eduService = new class_mod_edusharing_service();
                $ticket = $eduService->get_ticket();
            } catch (Exception $exception) {
                error_log($exception->getMessage());
                return false;
            }
        }
        if ($has_rendering2) {
            $repoUrl = rtrim(get_option('es_repo_url'), '/');
            $moduleSrc = $repoUrl . '/web-components/rendering-service/main.js';
            wp_register_script_module('es-rendering-service', $moduleSrc, [], null);
            wp_enqueue_script_module('es-rendering-service');
            $remoteCss = $repoUrl . '/web-components/rendering-service/styles.css';
            wp_enqueue_style(
                'es-rendering-service-styles',
                $remoteCss,
                array(),
                null
            );
            $utils = new mod_edusharing_utility_functions();
            return es_object_figure($utils->get_rendering2_content($attributes), $attributes, $align);
        }
        $nonce = wp_create_nonce( 'wp_rest' );
        $dataUrl = get_site_url() . '/wp-json/edusharing/v1/proxy/';
        $dataUrl .= '?_wpnonce=' . $nonce;
        $dataUrl .= '&width=' . urlencode($attributes['objectWidth']);
        $dataUrl .= '&height=' . urlencode($attributes['objectHeight']);
        $dataUrl .= '&nodeId=' . urlencode($attributes['nodeID']);
        $dataUrl .= '&nodeVersion=' . urlencode($attributes['objectVersion']);
        $dataUrl .= '&resourceId=' . urlencode($attributes['resourceId']);
        $dataUrl .= '&containerId=' . urlencode(get_the_ID());
        // only relevant for saved search
        if ($mediaType == 'saved_search') {
            $dataUrl .= '&maxItems=' . urlencode($attributes['maxItems']);
            $dataUrl .= '&sortBy=' . urlencode($attributes['sortBy']);
            $dataUrl .= '&sortAscending=' . urlencode('false');
            $dataUrl .= '&view=' . urlencode($attributes['view']);
        }
        $inline = '<div class="eduContainer" data-type="esObject" data-url="' . esc_attr($dataUrl) . '">' .
            '<div class="edusharing_spinner_inner"><div class="edusharing_spinner1"></div></div>' .
            '<div class="edusharing_spinner_inner"><div class="edusharing_spinner2"></div></div>'.
            '<div class="edusharing_spinner_inner"><div class="edusharing_spinner3"></div></div>'.
            'edu sharing object</div>';

        if($mediaType == 'link' || $mediaType == 'file-pdf'){
            return '<div class="eduObject">
                <div class="esLink '.esc_attr($align).'">'.$inline.'</div>
            </div>';
        }
        return '<div class="eduObject">
                <div class="'.esc_attr($align).'">'.$inline.'</div>
            </div>';
    }
    return false;
}

//if page or post is deleted permanently, delete the usage of each edusharing-object
function delete_usage_on_post_delete($postid){
    //check if post is autosafe
    if(!wp_is_post_autosave( $postid ) && !wp_is_post_revision( $postid )){
        $post = get_post($postid);
        if ($post) {
            try {
                (new mod_edusharing_post_usages())->delete_all($post);
            } catch (Throwable $throwable) {
                error_log('edu-sharing: usages of post ' . $postid . ' not deleted: ' . $throwable->getMessage());
            }
        }
    }
}

add_action('before_delete_post', 'delete_usage_on_post_delete');

/**
 * The usages follow the saved post: created for new blocks and deleted for removed ones when the
 * post is saved, not when an object is chosen or a block leaves the editor. Revisions and
 * autosaves keep no usages; a post in the trash keeps its usages, so that it can be restored.
 */
function es_sync_post_usages($post_id, $post, $update, $post_before) {
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
        return;
    }
    if (in_array($post->post_status, ['auto-draft', 'trash', 'inherit'], true)) {
        return;
    }
    try {
        (new mod_edusharing_post_usages())->sync($post, $post_before instanceof WP_Post ? $post_before : null);
    } catch (Throwable $throwable) {
        error_log('edu-sharing: usages of post ' . $post_id . ' not updated: ' . $throwable->getMessage());
    }
}
add_action('wp_after_insert_post', 'es_sync_post_usages', 10, 4);

// output for edu-sharing metadata
function add_edusharing_metadata_feed() {
    add_feed( 'edusharing_metadata', 'edusharing_metadata' );
}
add_action( 'init', 'add_edusharing_metadata_feed' );

function edusharing_metadata() {
    $metadata = createXmlMetadata();
    header('Content-type: text/xml');
    print(html_entity_decode($metadata));
}
