<?php

require_once(dirname(__FILE__).'/lib/cclib.php');
require_once("../../../wp-load.php");

$json_str = file_get_contents('php://input');
$json_obj = json_decode($json_str, true);

$useCase = $json_obj['useCase'];

if($useCase == 'setUsage'){
    $post_ID = $json_obj['post_id'];
    $postTitle = $json_obj['post_title'];
    $objectUrl = $json_obj['objectUrl'];
    $objectVersion = $json_obj['objectVersion'];
    $resourceId = $json_obj['resourceId'];
    $id = edusharing_add_instance($objectVersion, $objectUrl, $post_ID, $postTitle, $resourceId);
    if ( ! $id ) {
        throw new Exception('Error: set_usage');
    }
    echo 'Usage set for resourceId: '.$resourceId;
}elseif ($useCase == 'deleteUsage'){
    $post_ID = $json_obj['post_id'];
    $objectUrl = $json_obj['objectUrl'];
    $resourceId = $json_obj['resourceId'];
    edusharing_delete_instance($objectUrl, $post_ID, $resourceId);
    echo 'Usage deleted for resourceId: '.$resourceId;
}elseif ($useCase == 'getTicket'){
    $post_ID = $json_obj['post_id'];
    update_post_meta( $post_ID, 'es_repo_ticket', get_repo_ticket() );
    echo 'Ticket for: '.$post_ID;
}elseif ($useCase == 'export'){
    require_once( ABSPATH . 'wp-admin/includes/export.php' );

    $post_ID = $json_obj['post_id'];
    $postTitle = $json_obj['post_title'];
    $status = get_post_status($post_ID);

    wp_update_post(array(
        'ID'    =>  $post_ID,
        'post_status'   =>  'export'
    ));

    $args = array(
        'content'    => 'page',
        'author'     => false,
        'category'   => false,
        'start_date' => false,
        'end_date'   => false,
        'status'     => 'export',
    );

    flush();
    ob_start();
    export_wp( $args );
    $export_page = ob_get_contents();
    ob_end_clean();
    $filePath = dirname(__FILE__).'/page.wxr';
    file_put_contents( $filePath, $export_page );

    $data_array = array(
        "cm:name" => [$postTitle.'.wxr'],
    );
    $apiUrl = get_option('es_repo_url') . 'rest/node/v1/nodes/-home-/-inbox-/children?type=ccm%3Aio&renameIfExists=true';
    $node = callAPI('POST', $apiUrl, get_repo_ticket(), json_encode($data_array));
    $response = json_decode($node, true);
    error_log('Node-ID: ' . $response['node']['ref']['id']);

    $apiUrl = get_option('es_repo_url') . 'rest/node/v1/nodes/-home-/' . $response['node']['ref']['id'] . '/content?versionComment=MAIN_FILE_UPLOAD&mimetype=text/xml';
    $repoFile = callAPI3($apiUrl, get_repo_ticket(), $filePath);

    wp_update_post(array(
        'ID'    =>  $post_ID,
        'post_status'   =>  $status
    ));

    echo 'exported Page "'.$postTitle.'" to es_repo';
}else{
    echo 'Error: No useCase';
}
exit();