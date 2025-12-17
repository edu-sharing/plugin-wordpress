<?php declare(strict_types=1);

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
}