<?php

if (!defined('ABSPATH')) {
    require_once dirname(__FILE__, 4) . '/wp-load.php';
}

header('Content-Type: application/javascript; charset=UTF-8');
header('Service-Worker-Allowed: /');
header('Cache-Control: no-cache, no-store, must-revalidate');

try {
    $repositoryurl = rtrim((string) get_option('es_repo_url'), '/');


    if (empty($repositoryurl)) {
        http_response_code(500);
        echo '// WordPress option "es_application_cc_gui_url" is not set.';
        exit;
    }

    // WordPress HTTP API instead of Moodle curl
    $response = wp_remote_get(
        $repositoryurl . '/web-components/rendering-service-amd/edu-service-worker.js',
        [
            'timeout'     => 15,
            'redirection' => 3,
        ]
    );

    if (is_wp_error($response)) {
        http_response_code(502);
        echo '// Failed to fetch service worker from remote server.';
        exit;
    }

    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);

    if ($code >= 200 && $code < 300) {
        header('Content-Length: ' . strlen($body));
        echo $body;
    } else {
        http_response_code(502);
        echo '// Failed to fetch service worker from remote server. HTTP Code: ' . $code;
    }

} catch (Throwable $e) {

    error_log('SW proxy error: ' . $e->getMessage());
    http_response_code(500);
    echo '// Internal server error';
}

exit;
