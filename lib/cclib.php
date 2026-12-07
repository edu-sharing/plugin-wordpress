<?php

/**
 * Handle some webservice functions
 *
 * @package    mod_edusharing
 * @copyright  metaVentis GmbH — http://metaventis.com
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(plugin_dir_path(__FILE__) . '/../classes/class_mod_edusharing_utility_functions.php');
require_once(plugin_dir_path(__FILE__) . '/../classes/class_mod_edusharing_service.php');


function edusharing_import_metadata($metadataurl){
    try {

        $xml = new DOMDocument();
        libxml_use_internal_errors(true);

        $properties = wp_remote_retrieve_body( wp_remote_get( $metadataurl ) );

        // loadXML('') throws a ValueError on PHP 8, so check for an empty body first.
        if ($properties === '' || $xml->loadXML($properties) == false) {
            echo ('<p style="background: #FF8170">could not load ' . esc_html($metadataurl) .
                    ' please check url') . "<br></p>";
            echo get_form();
            return false;
        }

        $xml->preserveWhiteSpace = false;
        $xml->formatOutput = true;
        $entrys = $xml->getElementsByTagName('entry');
        foreach ($entrys as $entry) {
            if ($entry->getAttribute('key') === 'host') {
                // The repository's own host. es_repo_host is WordPress's address, which the
                // registration sends to the repository as this app's host.
                continue;
            }
            $optionKey = 'es_repo_' . $entry->getAttribute('key');
            if (get_option($optionKey) === false) {
                // Not defined as an option; we don't need this value.
                continue;
            }
            if ($entry->getAttribute('key') == 'usagewebservice_wsdl'){
                $repoUrl = esc_url_raw(substr_replace($entry->nodeValue, '', -20), ['http', 'https']);
                if ($repoUrl !== '') {
                    update_option('es_repo_url', $repoUrl);
                }
            }
            $value = $entry->nodeValue;
            if ($optionKey === 'es_repo_url') {
                $value = esc_url_raw($value, ['http', 'https']);
                if ($value === '') {
                    continue;
                }
            }
            update_option($optionKey, $value);
        }
        echo '<h3 class="edu_success">Import successful. Please reload your settings page.</h3>';
        return true;
    } catch (Throwable $e) {
        echo '<h3 class="edu_error">' . esc_html($e->getMessage()) . '</h3>';
        return false;
    }
}

function createXmlMetadata(){
    $xml = new SimpleXMLElement(
        '<?xml version="1.0" encoding="utf-8" ?><!DOCTYPE properties SYSTEM "http://java.sun.com/dtd/properties.dtd"><properties></properties>');

    $entry = $xml->addChild('entry', get_option('es_appID'));
    $entry->addAttribute('key', 'appid');
    $entry = $xml->addChild('entry', 'CMS');
    $entry->addAttribute('key', 'type');
    $entry = $xml->addChild('entry', 'wordpress');
    $entry->addAttribute('key', 'subtype');
    $entry = $xml->addChild('entry', get_site_url());
    $entry->addAttribute('key', 'domain');
    $entry = $xml->addChild('entry', get_option('es_repo_host'));
    $entry->addAttribute('key', 'host');
    $entry = $xml->addChild('entry', 'true');
    $entry->addAttribute('key', 'trustedclient');
    $entry = $xml->addChild('entry', 'moodle:course/update');
    $entry->addAttribute('key', 'hasTeachingPermission');
    $entry = $xml->addChild('entry', get_option('es_publicKey'));
    $entry->addAttribute('key', 'public_key');
    $entry = $xml->addChild('entry', get_bloginfo('name'));
    $entry->addAttribute('key', 'appcaption');

    return html_entity_decode($xml->asXML());
}

function createApiBody($data, $delimiter){
    $body = '--' . $delimiter . "\r\n";
    $body .= 'Content-Disposition: form-data; name="' . 'xml' . '"';
    $body .= '; filename="metadata.xml"' . "\r\n";
    $body .= 'Content-Type: text/xml' ."\r\n\r\n";
    $body .= $data."\r\n";
    $body .= "--" . $delimiter . "--\r\n";

    return $body;
}

function registerWithRepo($repoUrl, $auth, $data=NULL){

    $url = $repoUrl.'rest/authentication/v1/validateSession';
    $args = array(
        'headers' => array(
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Basic ' . $auth
        )
    );
    $response = wp_remote_get( $url, $args );
    $http_code = wp_remote_retrieve_response_code( $response );
    $answer     = wp_remote_retrieve_body( $response );

    if(json_decode($answer)->isAdmin == false){
        error_log('Given user / password was not accepted as admin: ' . $answer );
        return 'Given user / password was not accepted as admin: ' . $answer;
    }

    $urlXML = $repoUrl.'rest/admin/v1/applications/xml';
    $delimiter = '-------------'.uniqid();
    $body = createApiBody( $data, $delimiter);
    $args = array(
        'method'      => 'PUT',
        'body'        => $body,
        'timeout'     => '5',
        'redirection' => '5',
        'httpversion' => '1.0',
        'blocking'    => true,
        'headers'     => array(
            'Content-Type' => 'multipart/form-data; boundary=' . $delimiter,
            'Content-Length' => strlen($body),
            'Accept' => 'application/json',
            'Authorization' => 'Basic ' . $auth
        ),
        'cookies'     => array(),
    );

    $response = wp_remote_post( $urlXML, $args );
    $http_code = wp_remote_retrieve_response_code( $response );
    $answer     = wp_remote_retrieve_body( $response );

    if ($http_code >= 300) {
        error_log('edusharing: registerWithRepo failed with '.$http_code);
    }

    return $answer;
}
function get_repo_ticket($user = null){
    // Authenticate to assure requesting user exists in home-repository.
    try {
        $service = new class_mod_edusharing_service();
        return $service->get_ticket($user);
    } catch (Exception $exception) {
        trigger_error($exception->getMessage(), E_USER_WARNING);
        return false;
    }
}
