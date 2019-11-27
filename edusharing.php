<?php

/**
 * Plugin Name: Edusharing
 * Description: Adds a Edusharing-Block to the Gutenberg-Editor
 * Version:     1.0
 * Author:      metaVentis GmbH
 * Author URI:  http://metaventis.com
 * Text Domain: edusharing
 * Domain Path: /languages
 * License:     GNU GPL v3 or later
 * License URI: http://www.gnu.org/copyleft/gpl.html
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once(dirname(__FILE__).'/lib/cclib.php');
require_once(dirname(__FILE__).'/lib/RenderParameter.php');
require_once(dirname(__FILE__).'/optionsPage.php');
//require_once(dirname(__FILE__).'/restApi.php');

$post_ID = Null;
$postTitle = Null;

wp_register_script( 'edu', plugins_url('/edu.js', __FILE__), array('jquery'));
wp_enqueue_script( 'edu' );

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
}
add_action( 'init', 'es_block_init' );

//load translations
function edusharing_load_plugin_textdomain() {
    load_plugin_textdomain( 'edusharing', FALSE, basename( dirname( __FILE__ ) ) . '/languages/' );
}
add_action( 'plugins_loaded', 'edusharing_load_plugin_textdomain' );

function es_set_script_translations()
{
    wp_set_script_translations( 'es-edusharing-block', 'edusharing', plugin_dir_path( __FILE__ ) . 'languages' );
}
add_action('init', 'es_set_script_translations');

function es_block_styles_enqueue()
{
    wp_enqueue_style(
        'es-block-styles-example-style', // Handle.
        plugins_url('/css/style.css', __FILE__), // style.css: This file styles the block.
        array(),
        filemtime(plugin_dir_path(__FILE__) . '/css/style.css') // filemtime — Gets file modification time.
    );
}
add_action('enqueue_block_assets', 'es_block_styles_enqueue');

function es_admin_style() {
    wp_enqueue_style('es_admin_css', plugins_url('/css/admin.css', __FILE__));
}
add_action('admin_enqueue_scripts', 'es_admin_style');

// register custom meta tag field
function es_register_meta() {
    global $post_ID;
    global $postTitle;

    register_meta( 'post', 'es_repo_domain', array(
        'show_in_rest' => true,
        'single' => true,
        'type' => 'string',
    ) );
    register_meta( 'post', 'es_repo_ticket', array(
        'show_in_rest' => true,
        'single' => true,
        'type' => 'string',
    ) );
    register_meta( 'post', 'es_plugin_url', array(
        'show_in_rest' => true,
        'single' => true,
        'type' => 'string',
    ) );

    $post_ID = get_the_ID();
    $postTitle = get_the_title();

    update_post_meta( get_the_ID(), 'es_repo_domain', get_option('es_repo_url') );
    update_post_meta( get_the_ID(), 'es_repo_ticket', get_repo_ticket() );
    update_post_meta( get_the_ID(), 'es_plugin_url', plugins_url() );
}
add_action( 'rest_api_init', 'es_register_meta' );

//render frontend
function es_render_callback($attributes)
{
    $post_ID = get_the_ID();
    $nodeID = $attributes['nodeID'];
    $objectUrl = $attributes['objectUrl'];
    $objectVersion = $attributes['objectVersion'];
    $displayMode = 'inline';
    $objectTitle = $attributes['objectTitle'];
    $mimeType = $attributes['mimeType'];
    $mediaType = $attributes['mediaType'];
    $objectHeight = $attributes['objectHeight'];
    $objectWidth = $attributes['objectWidth'];
    $objectCaption = $attributes['objectCaption'];
    $resourceId = $attributes['resourceId'];
    $align = $attributes['align'];

    //check for data then generate the inline-html
    if ($nodeID){
        $url = edusharing_get_redirect_url($objectUrl, $displayMode, $post_ID, $objectVersion, $resourceId);
        $url .=  '&height=' . urlencode($objectHeight) . '&width=' . urlencode($objectWidth);

        $inline = '<div class="eduContainer" data-type="esObject" data-url="' . get_site_url() .
            '/wp-content/plugins/edusharing/proxy.php?URL=' . urlencode($url) . '&resId=' .
            $nodeID . '&title=' . urlencode($objectTitle) . '&repoURL=' . urlencode(get_option('es_repo_url')) .
            '&mimetype=' . urlencode($mimeType) .
            '&mediatype=' . urlencode($mediaType) .
            '&caption=' . urlencode($objectCaption) .
            '&width=' . urlencode($objectWidth) .
            '"><div class="edusharing_spinner_inner"><div class="edusharing_spinner1"></div></div>' .
            '<div class="edusharing_spinner_inner"><div class="edusharing_spinner2"></div></div>'.
            '<div class="edusharing_spinner_inner"><div class="edusharing_spinner3"></div></div>'.
            'edu sharing object</div>';

        if($mediaType == 'link' || $mediaType == 'file-pdf'){
            return '<div class="eduObject">
                <div class="esLink '.$align.'">'.$inline.'</div>
            </div>';
        }
        return '<div class="eduObject">
                <div class="'.$align.'">'.$inline.'</div>
            </div>';
    }
    return false;
}

//if page or post is deleted permanently, delete the usage of each edusharing-object
function delete_usage_on_post_delete($postid){
    //check if post is autosafe
    if(!wp_is_post_autosave( $postid )){
        $blocks = parse_blocks(get_post($postid)->post_content);
        foreach ($blocks as $block) {
            if ('es/edusharing-block' === $block['blockName']) {
                $objectUrl = $block['attrs']['objectUrl'];
                $resourceId = $block['attrs']['resourceId'];
                edusharing_delete_instance($objectUrl, $postid, $resourceId);
            }
        }
    }
    return;
}
add_action('before_delete_post', 'delete_usage_on_post_delete');


/**
 * Add 'export' post status.
 */
function wpdocs_custom_post_status(){
    register_post_status( 'export' );
}
//add_action( 'init', 'wpdocs_custom_post_status' );


function custom_upload_filter( $file ){

    //error_log('file-type: '.$file{'type'});die();

    $upload = get_option('es_upload_option');
    if (!empty($upload)) {

        $data_array = array(
            "cm:name" => [$file['name']],
        );
        $apiUrl = get_option('es_repo_url') . 'rest/node/v1/nodes/-home-/-inbox-/children?type=ccm%3Aio&renameIfExists=true';
        $node = callAPI('POST', $apiUrl, get_repo_ticket(), json_encode($data_array));
        $response = json_decode($node, true);
        //error_log('Node-ID: ' . $response['node']['ref']['id']);

        $apiUrl = get_option('es_repo_url') . 'rest/node/v1/nodes/-home-/' . $response['node']['ref']['id'] . '/content?versionComment=MAIN_FILE_UPLOAD&mimetype=' . $file['type'];
        $repoFile = callAPI2($apiUrl, get_repo_ticket(), $file);

    }

    return $file;
}
//add_filter('wp_handle_upload_prefilter', 'custom_upload_filter' );


function es_save_link_to_repo( $post_id, $post, $update ) {

    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || $update == 1 )  {
        return;
    }

    $post_title = get_the_title( $post_id );
    $post_url = get_permalink( $post_id );

    $data_array = array();
    $groupIdUrl = 'https://'.get_option('es_repo_domain') . '/edu-sharing/rest/organization/v1/organizations/-home-/GROUP_ORG_'.$_SERVER['isMemberOf'];
    $response = callAPI('GET', $groupIdUrl, get_repo_ticket(), json_encode($data_array));
    $group = json_decode($response, true);
    $groupID = $group[sharedFolder][id];
    //$groupID = 'c2666c88-a7bd-4ee5-bee4-bcd5558ed3d8';

    $apiUrl = 'https://'.get_option('es_repo_domain') . '/edu-sharing/rest/node/v1/nodes/-home-/'.$groupID.'/children?type=ccm%3Aio&renameIfExists=false';
    $data_array = array(
        "cm:name" => ['WP: '.$post_title],
        "ccm:wwwurl" => [$post_url],
    );
    $node = callAPI('POST', $apiUrl, get_repo_ticket(), json_encode($data_array));
    $response = json_decode($node, true);
    //error_log('save Link: '.$response);
    return;
}
add_action( 'save_post', 'es_save_link_to_repo', 10, 3 );