<?php

/**
 * Serves the repository's service worker for the rendering service from the WordPress origin
 * (a service worker must come from the origin it controls). It is registered for the whole site
 * (scope `/`): it has to see the rendering service's requests of every page that shows objects.
 *
 * Because it runs for the whole site, it is only fetched over https when the site uses https (a
 * file fetched over http could have been changed on the way), only JavaScript is passed on, and
 * the file is cached, so that visitors do not each cause a request to the repository.
 */

if (!defined('ABSPATH')) {
    require_once dirname(__FILE__, 4) . '/wp-load.php';
}

header('Content-Type: application/javascript; charset=UTF-8');
header('Service-Worker-Allowed: /');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Content-Type-Options: nosniff');

const ES_SERVICE_WORKER_CACHE_SECONDS = HOUR_IN_SECONDS;
// A failed fetch is remembered briefly, so that a slow or unreachable repository is not asked
// again by every visitor.
const ES_SERVICE_WORKER_FAILURE_SECONDS = MINUTE_IN_SECONDS;

/**
 * @return array{status: int, body: string}
 */
function es_fetch_service_worker(string $repositoryurl): array {
    $response = wp_remote_get(
        $repositoryurl . '/web-components/rendering-service/edu-service-worker.js',
        [
            'timeout'     => 15,
            'redirection' => 3,
        ]
    );
    if (is_wp_error($response)) {
        return ['status' => 502, 'body' => '// Failed to fetch service worker from remote server.'];
    }
    $code = (int)wp_remote_retrieve_response_code($response);
    if ($code < 200 || $code >= 300) {
        return ['status' => 502, 'body' => '// Failed to fetch service worker from remote server. HTTP Code: ' . $code];
    }
    $type = strtolower((string)wp_remote_retrieve_header($response, 'content-type'));
    if (!preg_match('#^(text|application)/(x-)?(javascript|ecmascript)\b#', $type)) {
        return ['status' => 502, 'body' => '// The remote server did not answer with JavaScript.'];
    }
    return ['status' => 200, 'body' => wp_remote_retrieve_body($response)];
}

try {
    $repositoryurl = rtrim((string) get_option('es_repo_url'), '/');

    if (empty($repositoryurl)) {
        http_response_code(500);
        echo '// WordPress option "es_repo_url" is not set.';
        exit;
    }

    if (wp_parse_url(home_url(), PHP_URL_SCHEME) === 'https' && wp_parse_url($repositoryurl, PHP_URL_SCHEME) !== 'https') {
        http_response_code(502);
        echo '// The repository URL must use https, as the website does.';
        exit;
    }

    $cachekey = 'es_service_worker_' . md5($repositoryurl);
    $result   = get_transient($cachekey);
    if (!is_array($result) || !isset($result['status'], $result['body'])) {
        $result = es_fetch_service_worker($repositoryurl);
        set_transient(
            $cachekey,
            $result,
            $result['status'] === 200 ? ES_SERVICE_WORKER_CACHE_SECONDS : ES_SERVICE_WORKER_FAILURE_SECONDS
        );
    }

    http_response_code((int)$result['status']);
    if ($result['status'] === 200) {
        header('Content-Length: ' . strlen($result['body']));
    }
    echo $result['body'];

} catch (Throwable $e) {

    error_log('SW proxy error: ' . $e->getMessage());
    http_response_code(500);
    echo '// Internal server error';
}

exit;
