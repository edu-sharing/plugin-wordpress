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
        'permission_callback' => function (WP_REST_Request $request) {
            return 'publish' === get_post_status( $request->get_param('containerId') );
        }
    ));
    register_rest_route( 'edusharing/v1', 'redirect/',array(
        'methods'  => 'GET',
        'callback' => 'edusharing_redirect',
        'args' => array(),
        'permission_callback' => function (WP_REST_Request $request) {
            return 'publish' === get_post_status( $request->get_param('containerId') );
        }
    ));
    register_rest_route( 'edusharing/v1', 'preview/',[
        'methods'  => 'GET',
        'callback' => 'edusharing_preview',
        'args' => [],
        'permission_callback' => function (WP_REST_Request $request) {
            return 'publish' === get_post_status( $request->get_param('containerId') );
        }
    ]);
});

function edusharing_redirect(WP_REST_Request $request) {
    $service = new class_mod_edusharing_service();
    $usage = new Usage(
        $request->get_param('nodeId'),
        $request->get_param('nodeVersion'),
        $request->get_param('containerId'),
        $request->get_param('resourceId'),
        $request->get_param('usageId')
    );
    try {
        wp_redirect($service->get_usage_redirect_url($usage, $request->get_params()));
        // prevent wp from breaking the redirect process
        exit();
    } catch (Exception $exception) {
        error_log($exception->getMessage());
    }
}

function edusharing_proxy(WP_REST_Request $request) {
    $service = new class_mod_edusharing_service();
    $usage = new Usage(
        $request->get_param('nodeId'),
        $request->get_param('nodeVersion'),
        $request->get_param('containerId'),
        $request->get_param('resourceId'),
        ''
    );
    $renderparams = [
        'width' => $request->get_param('width'),
        'height' => $request->get_param('height'),
        'maxItems' => $request->get_param('maxItems'),
        'sortBy' => $request->get_param('sortBy'),
        'sortAscending' => $request->get_param('sortAscending'),
        'view' => $request->get_param('view')
    ];
    try {
        $result = $service->get_node_by_usage($usage, $renderparams);
    } catch (Exception $exception) {
        error_log($exception->getMessage());
        return __( 'The given object could not be fetched. It might be deleted.', 'edusharing' );
    }
    return $result['detailsSnippet'];
}

function edusharing_preview(WP_REST_Request $request) {
    $service = new class_mod_edusharing_service();
    $usage = new Usage(
        nodeId     : $request->get_param('nodeId'),
        nodeVersion: $request->get_param('version'),
        containerId: $request->get_param('containerId'),
        resourceId : $request->get_param('resourceId'),
        usageId    : $request->get_param('usageId')
    );
    $preview = $service->get_preview_image($usage);
    // The body is raw image bytes, so it must bypass the REST server's JSON
    // serialization. Send headers and echo the binary directly, then exit.
    if (!headers_sent()) {
        header('Content-Type: ' . $preview->info['content_type']);
        header('Content-Length: ' . strlen($preview->content));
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
