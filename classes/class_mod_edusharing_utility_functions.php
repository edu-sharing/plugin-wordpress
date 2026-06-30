<?php declare(strict_types=1);

require_once(plugin_dir_path(__FILE__) . '/../eduSharingAutoloader.php');

use EduSharingApiClient\AppAuthException;

class mod_edusharing_utility_functions
{
    public function get_auth_key($user = null): string {
        global $SESSION;
        if($user == null) {
            $user = wp_get_current_user();
        }

        // Set by external sso script.
        if (!empty($SESSION -> edusharing_sso)) {
            $eduauthparamnameuserid = $user->ID;
            return $SESSION -> edusharing_sso[$eduauthparamnameuserid];
        }

        if (!empty(get_option('es_guest_option')) || empty($user->ID)) {
            return get_option('es_guest_id', 'esguest');
        }

        $eduauthkey = get_option('es_auth_key');
        if ($eduauthkey == 'id') {
            return $user->user_login;
        }
        if ($eduauthkey == 'idnumber') {
            return (string)$user->ID;
        }
        if ($eduauthkey == 'email') {
            return $user->user_email;
        }

        return $user->user_login;
    }

    public function get_object_id_from_url(string $url): string {
        $objectid = parse_url($url, PHP_URL_PATH);
        if ($objectid === false) {
            error_log('error_get_object_id_from_url', E_USER_WARNING);
            return '';
        }

        return str_replace('/', '', $objectid);
    }

    /**
     * @throws AppAuthException
     * @throws Exception
     */
    public function get_rendering2_content($attributes): string {
        $service = new class_mod_edusharing_service();
        $usage_data = new stdClass();
        $usage_data->ticket      = $service->get_ticket();
        $usage_data->nodeId      = $attributes['nodeID'];
        $usage_data->containerId = (string)get_the_ID();
        $usage_data->resourceId  = (string)$attributes['resourceId'];
        $usage_id = $service->get_usage_id(
            $usage_data
        );
        $node_id = urlencode($attributes['nodeID']);
        $nonce = wp_create_nonce( 'wp_rest' );
        return '<div class="eduContainer" data-type="esObject" data-node="' . $node_id .
            '" data-width="' . urlencode((string)$attributes['objectWidth']) .
            '" data-height="' . urlencode((string)$attributes['objectHeight']) .
            '" data-container="' . urlencode((string)get_the_ID()) .
            '" data-version="' . urlencode((string)($attributes['objectVersion'] ?? '')) .
            '" data-resource="' . urlencode((string)$attributes['resourceId']) .
            '" data-usage="' . urlencode($usage_id) .
            '" data-rs2="' . urlencode("true") .
            '" data-nonce="' . urlencode($nonce) .
            '">' .
            '<div class="edusharing_spinner_inner"><div class="edusharing_spinner1"></div></div>' .
            '<div class="edusharing_spinner_inner"><div class="edusharing_spinner2"></div></div>' .
            '<div class="edusharing_spinner_inner"><div class="edusharing_spinner3"></div></div>' .
            'edu sharing object</div>';
    }
}
