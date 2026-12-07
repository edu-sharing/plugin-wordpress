<?php

/**
 * eduSharingAutoloader
 *
 * makes the namespace EduSharingApiClient autoloadable
 * It contains the classes from the external ES API library
 *
 * @copyright  metaVentis GmbH — http://metaventis.com
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$mapping = [
    'EduSharingApiClient\AppAuthException'           => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/AppAuthException.php',
    'EduSharingApiClient\CurlHandler'                => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/CurlHandler.php',
    'EduSharingApiClient\CurlResult'                 => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/CurlResult.php',
    'EduSharingApiClient\DefaultCurlHandler'         => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/DefaultCurlHandler.php',
    'EduSharingApiClient\DisplayMode'                => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/DisplayMode.php',
    'EduSharingApiClient\EduSharingAuthHelper'       => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/EduSharingAuthHelper.php',
    'EduSharingApiClient\EduSharingHelper'           => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/EduSharingHelper.php',
    'EduSharingApiClient\EduSharingHelperAbstract'   => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/EduSharingHelperAbstract.php',
    'EduSharingApiClient\EduSharingHelperBase'       => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/EduSharingHelperBase.php',
    'EduSharingApiClient\EduSharingNodeHelper'       => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/EduSharingNodeHelper.php',
    'EduSharingApiClient\EduSharingNodeHelperConfig' => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/EduSharingNodeHelperConfig.php',
    'EduSharingApiClient\NodeDeletedException'       => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/NodeDeletedException.php',
    'EduSharingApiClient\UrlHandling'                => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/UrlHandling.php',
    'EduSharingApiClient\Usage'                      => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/Usage.php',
    'EduSharingApiClient\UsageDeletedException'      => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/UsageDeletedException.php',
    'EduSharingApiClient\MissingRightsException'     => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/MissingRightsException.php',
    'EduSharingApiClient\InvalidAppIdException'      => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/InvalidAppIdException.php',
    'EduSharingApiClient\SecuredNode'                => plugin_dir_path( __FILE__ ) . '/apiClient/src/EduSharing/SecuredNode.php',
    'EduSharingApiClient\PreviewSize'                => plugin_dir_path( __FILE__ ) . '/apiClient/src/EduSharing/PreviewSize.php',
    'EduSharingApiClient\AboutApiCacheHandler'        => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/AboutApiCacheHandler.php',
    'EduSharingApiClient\DefaultAboutApiCacheHandler' => plugin_dir_path( __FILE__ ) . 'apiClient/src/EduSharing/DefaultAboutApiCacheHandler.php',
];

spl_autoload_register(function ($class) use ($mapping) {
    isset($mapping[$class]) && require_once($mapping[$class]);
});
