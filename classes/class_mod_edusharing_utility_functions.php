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

        if (empty($user->ID)) {
            return get_option('es_guest_id') ?: 'esguest';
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

    /**
     * Whether a node ID (from block attributes, which Contributors can write) has the form of an
     * edu-sharing node ID. It is put into the paths of the repository's REST URLs, so it must not
     * hold `/`, `.`, `?`, `#`, `%` or whitespace.
     */
    public static function is_valid_node_id(string $nodeId): bool {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,127}$/D', $nodeId) === 1;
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
     * The container edu.js turns into the render component. The object is shown through the
     * block's usage, not as the visitor (who may have no rights on it in the repository, or no
     * repository account at all).
     *
     * @throws Exception if the post holds no usage for the block
     */
    public function get_rendering2_content($attributes): string {
        require_once(plugin_dir_path(__FILE__) . 'class_mod_edusharing_post_usages.php');
        $usage = (new mod_edusharing_post_usages())->usage_for(
            (int)get_the_ID(),
            (string)$attributes['resourceId']
        );
        $usage_id = $usage->usageId;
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
