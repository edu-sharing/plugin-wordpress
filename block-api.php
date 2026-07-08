<?php

require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_service.php');
require_once(plugin_dir_path(__FILE__) . 'classes/class_mod_edusharing_utility_functions.php');

add_action('rest_api_init', function () {
    register_rest_route( 'edusharing/v1', 'setUsage/',array(
        'methods'  => 'GET',
        'callback' => 'setUsage',
        'args' => array(),
        'permission_callback' => function () {
            return current_user_can( 'edit_posts' );
        },
    ));
});
function setUsage(WP_REST_Request $request) {
    $post_ID = $request->get_param( 'post_id' );
    $objectUrl = $request->get_param( 'objectUrl' );
    $objectVersion = $request->get_param( 'objectVersion' );
    $resourceId = $request->get_param( 'resourceId' );
    $postTitle = $request->get_param( 'postTitle' );
    if ( empty( $postTitle ) ) {
        $postTitle = get_the_title( $post_ID );
    }

    $eduService = new class_mod_edusharing_service();
    $utils = new mod_edusharing_utility_functions();
    try {
        $eduService->create_usage(
            containerId: $post_ID,
            resourceId: $resourceId,
            nodeId: $utils->get_object_id_from_url($objectUrl),
            nodeVersion: $objectVersion,
            postTitle: $postTitle
        );
    } catch (Exception $exception) {
        error_log($exception->getMessage());
    }

    return 'test';
}

add_action('rest_api_init', function () {
    register_rest_route( 'edusharing/v1', 'deleteUsage/',array(
        'methods'  => 'GET',
        'callback' => 'deleteUsage',
        'args' => array(),
        'permission_callback' => function () {
            return current_user_can( 'edit_posts' );
        },
    ));
});
function deleteUsage(WP_REST_Request $request) {
    $post_ID = $request->get_param( 'post_id' );
    $objectUrl = $request->get_param( 'objectUrl' );
    $resourceId = $request->get_param( 'resourceId' );

    $eduService = new class_mod_edusharing_service();
    try {
        $eduService->delete_instance($objectUrl, $post_ID, $resourceId);
    } catch (Exception $exception) {
        return 'Usage could not be deleted for resourceId: '. $resourceId . '. Error: ' . $exception->getMessage();
    }
    return 'Usage deleted for resourceId: '.$resourceId;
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
    $post_ID = $request->get_param( 'post_id' );
    $eduService = new class_mod_edusharing_service();
    try {
        $repoTicket = $eduService->get_ticket();
    } catch (Exception $exception) {
        error_log('Could not fetch ES Ticket: ' . $exception->getMessage());
        error_log(print_r($exception, true));
        return '';
    }
    update_post_meta( $post_ID, 'es_repo_ticket', $repoTicket );
    return $repoTicket;
}

add_action('rest_api_init', function () {
    register_rest_route( 'edusharing/v1', 'secured_node/',[
        'methods'  => 'GET',
        'callback' => 'edusharing_secured_node',
        'args' => [],
        'permission_callback' => function (WP_REST_Request $request) {
            return 'publish' === get_post_status( $request->get_param('containerId') );
        }
    ]);
});
function edusharing_secured_node(WP_REST_Request $request) {
    $service = new class_mod_edusharing_service();
    try {
        $secured_node = $service->get_secured_node(
            $request->get_param('nodeId'),
            $request->get_param('resourceId'),
            $request->get_param('version'),
            $request->get_param('containerId'),
            $request->get_param('usageId')
        );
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
    } catch (Exception $exception) {
        return new WP_Error(
            'edusharing_secured_node_failed',
            $exception->getMessage(),
            [ 'status' => 500 ]
        );
    }
}
