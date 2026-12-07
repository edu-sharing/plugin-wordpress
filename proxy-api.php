<?php

/**
 * Proxy script for ajax based rendering
 *
 * @package filter_edusharing
 * @copyright metaVentis GmbH — http://metaventis.com
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use EduSharingApiClient\Usage;

require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_service.php');
require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_utility_functions.php');
require_once(plugin_dir_path(__FILE__) . 'eduSharingAutoloader.php');

add_action('rest_api_init', function () {
    register_rest_route( 'edusharing/v1', 'proxy/',array(
        'methods'  => 'GET',
        'callback' => 'edusharing_proxy',
        'args' => array(),
        // block-api.php: the post is public, or the visitor may read it.
        'permission_callback' => 'es_rest_can_view_container',
    ));
    register_rest_route( 'edusharing/v1', 'redirect/',array(
        'methods'  => 'GET',
        'callback' => 'edusharing_redirect',
        'args' => array(),
        // block-api.php: the post is public, or the visitor may read it.
        'permission_callback' => 'es_rest_can_view_container',
    ));
    register_rest_route( 'edusharing/v1', 'preview/',[
        'methods'  => 'GET',
        'callback' => 'edusharing_preview',
        'args' => [],
        // block-api.php: the post is public, or the visitor may read it.
        'permission_callback' => 'es_rest_can_view_container',
    ]);
});

function edusharing_redirect(WP_REST_Request $request) {
    $service = new class_mod_edusharing_service();
    try {
        $usage = es_rest_usage($request);
        wp_redirect($service->get_usage_redirect_url($usage, $request->get_params()));
        // prevent wp from breaking the redirect process
        exit();
    } catch (Throwable $exception) {
        error_log($exception->getMessage());
        return new WP_Error('edusharing_redirect_failed', __( 'The given object could not be fetched. It might be deleted.', 'edusharing' ), ['status' => 404]);
    }
}

function edusharing_proxy(WP_REST_Request $request) {
    $service = new class_mod_edusharing_service();
    $renderparams = [
        'width' => $request->get_param('width'),
        'height' => $request->get_param('height'),
        'maxItems' => $request->get_param('maxItems'),
        'sortBy' => $request->get_param('sortBy'),
        'sortAscending' => $request->get_param('sortAscending'),
        'view' => $request->get_param('view')
    ];
    try {
        $result = $service->get_node_by_usage(es_rest_usage($request), $renderparams);
    } catch (Throwable $exception) {
        error_log($exception->getMessage());
        return __( 'The given object could not be fetched. It might be deleted.', 'edusharing' );
    }
    return $result['detailsSnippet'];
}

function edusharing_preview(WP_REST_Request $request) {
    $service = new class_mod_edusharing_service();
    try {
        $preview = $service->get_preview_image(es_rest_usage($request));
    } catch (Throwable $exception) {
        error_log($exception->getMessage());
        return new WP_Error('edusharing_preview_failed', 'No preview', ['status' => 404]);
    }
    // The response is served from the WordPress origin: only pass on an image type, never e.g.
    // text/html from the repository, and keep an SVG opened directly from running scripts.
    $contentType = strtolower(trim(explode(';', (string)($preview->info['content_type'] ?? ''))[0]));
    if (!preg_match('#^image/[a-z0-9.+-]+$#', $contentType)) {
        error_log('edu-sharing: preview of ' . $request->get_param('nodeId') . ' has no image type: ' . $contentType);
        return new WP_Error('edusharing_preview_failed', 'No preview', ['status' => 404]);
    }
    // The body is raw image bytes, so it must bypass the REST server's JSON
    // serialization. Send headers and echo the binary directly, then exit.
    if (!headers_sent()) {
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . strlen($preview->content));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox");
    }
    echo $preview->content;
    exit();
}

/**
 * Class for ajax based rendering
 *
 * @copyright metaVentis GmbH — http://metaventis.com
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class filter_edusharing_edurender {

    /**
     * Get rendered object via curl
     *
     * @param string $url
     * @return string
     * @throws Exception
     */
    public function filter_edusharing_get_render_html($url) {
        $inline = "";
        try {
            $inline = wp_remote_retrieve_body( wp_remote_get( $url ) );
            if($inline === false) {
                trigger_error('no inline content!', E_USER_WARNING);
            }
        } catch (Exception $e) {
            trigger_error($e->getMessage(), E_USER_WARNING);
        }
        return $inline;
    }
}
