<?php

require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_service.php');
require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_utility_functions.php');
require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_post_usages.php');

// The usages follow the saved post (es_sync_post_usages, classes/class_mod_edusharing_post_usages.php):
// there are no REST routes to create or delete them.

/**
 * Whether the current visitor may see the objects of the post given as `containerId`: the post is
 * public, or they may read it (e.g. the author's draft preview or a private post).
 */
function es_rest_can_view_container(WP_REST_Request $request): bool {
    $post = get_post((int)$request->get_param('containerId'));
    if (!$post || post_password_required($post)) {
        return false;
    }
    return is_post_publicly_viewable($post) || current_user_can('read_post', $post->ID);
}

/**
 * The usage of the block given by `containerId`, `resourceId` (and `nodeId`): as stored for the
 * post, never as given by the request.
 *
 * @throws Exception if the post holds no such block or usage
 */
function es_rest_usage(WP_REST_Request $request): EduSharingApiClient\Usage {
    $nodeId = (string)$request->get_param('nodeId');
    return (new mod_edusharing_post_usages())->usage_for(
        (int)$request->get_param('containerId'),
        (string)$request->get_param('resourceId'),
        $nodeId !== '' ? $nodeId : null
    );
}

add_action('rest_api_init', function () {
    register_rest_route( 'edusharing/v1', 'getTicket/',array(
        'methods'  => 'GET',
        'callback' => 'getTicket',
        'args' => array(),
        'permission_callback' => function () {
            return current_user_can( 'edit_posts' );
        },
    ));
});
function getTicket(WP_REST_Request $request) {
    // The ticket is only returned to the requesting editor; it is never persisted (see es_register_meta).
    $eduService = new class_mod_edusharing_service();
    try {
        $repoTicket = $eduService->get_ticket();
    } catch (Exception $exception) {
        error_log('Could not fetch ES Ticket: ' . $exception->getMessage());
        return '';
    }
    return $repoTicket;
}

add_action('rest_api_init', function () {
    register_rest_route( 'edusharing/v1', 'secured_node/',[
        'methods'  => 'GET',
        'callback' => 'edusharing_secured_node',
        'args' => [],
        'permission_callback' => 'es_rest_can_view_container',
    ]);
});
function edusharing_secured_node(WP_REST_Request $request) {
    $service = new class_mod_edusharing_service();
    try {
        // Signed by the block's usage: the visitor needs no rights on the object in the repository.
        $secured_node = $service->get_secured_node_by_usage(es_rest_usage($request));
        $returnArray = [
            'jwt' => $secured_node->jwt,
            'previewUrl' => $secured_node->previewUrl,
            'node' => $secured_node->node,
            'signature' => $secured_node->signature,
            'securedNode' => $secured_node->securedNode,
            'repoUrl' => rtrim((string)get_option('es_repo_url'), '/'),
            'renderingBaseUrl' => $service->get_rendering_2_url(),
            'signingAlgorithm' => $secured_node->signingAlgorithm,
        ];
        return rest_ensure_response( $returnArray);
    } catch (Throwable $throwable) {
        error_log('edu-sharing: secured node of ' . $request->get_param('nodeId') . ' for post '
            . $request->get_param('containerId') . ' failed: ' . $throwable->getMessage());
        // edu.js shows the message in the object's place.
        return new WP_Error(
            'edusharing_secured_node_failed',
            __( 'The given object could not be fetched. It might be deleted.', 'edusharing' ),
            [ 'status' => $throwable instanceof EduSharingApiClient\NodeDeletedException ? 404 : 500 ]
        );
    }
}
