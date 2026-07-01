<?php declare(strict_types=1);

use EduSharingApiClient\CurlHandler;
use EduSharingApiClient\CurlResult;

class mod_edusharing_wp_curl_handler extends CurlHandler
{
    public function handleCurlRequest(string $url, array $curlOptions): CurlResult {
        $this->method = self::METHOD_GET;
        $wpHttp = _wp_http_get_object();
        $result = $wpHttp->request($url, $this->getWpOptions($curlOptions));
        $info = is_array($result) ? $result['response'] : ["error" => $result->get_error_message()];
        $info['http_code']    = $info['code'] ?? 0;
        $info['content_type'] = is_array($result) ? wp_remote_retrieve_header($result, 'content-type') : '';
        return new CurlResult(
            is_array($result) ? $result['body'] : "",
            is_array($result) ? 0 : (int)$result->get_error_code(),
            $info
        );
    }

    private function getWpOptions(array $eduOptions): array {
        $allConstants = null;
        $wpOptions    = [];
        foreach ($eduOptions as $key => $value) {
            if (is_int($key)) {
                if ($allConstants === null) {
                    $allConstants = get_defined_constants(true)['curl'];
                }
                $key = array_search($key, $allConstants, true);
                if ($key === false) {
                    continue;
                }
            }
            if ($key === 'CURLOPT_HTTPHEADER') {
                $wpOptions['headers'] = $this->map_headers($value);
            } else if ($key === 'CURLOPT_POSTFIELDS') {
                $wpOptions['body'] = $value;
            } else if ($key === 'CURLOPT_POST' && $value === 1) {
                $this->method = static::METHOD_POST;
            } else if ($key === 'CURLOPT_CUSTOMREQUEST' && $value === 'DELETE') {
                $this->method = static::METHOD_DELETE;
            }
        }
        $wpOptions['method'] = strtoupper($this->method);
        return $wpOptions;
    }

    private function map_headers(array $eduHeaders): array {
        $wpHeaders = [];
        foreach ($eduHeaders as $eduHeader) {
            [$name, $value] = explode(': ', $eduHeader);
            $wpHeaders[$name] = $value;
        }
        return $wpHeaders;
    }
}
