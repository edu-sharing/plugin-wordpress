<?php declare(strict_types=1);

use EduSharingApiClient\AppAuthException;
use EduSharingApiClient\EduSharingAuthHelper;
use EduSharingApiClient\EduSharingNodeHelper;
use EduSharingApiClient\EduSharingHelperBase;
use EduSharingApiClient\EduSharingNodeHelperConfig;
use EduSharingApiClient\MissingRightsException;
use EduSharingApiClient\UrlHandling;
use EduSharingApiClient\Usage;
use EduSharingApiClient\UsageDeletedException;
use EduSharingApiClient\DisplayMode;
use EduSharingApiClient\NodeDeletedException;

require_once(plugin_dir_path(__FILE__) . '/../eduSharingAutoloader.php');
require_once(plugin_dir_path(__FILE__) . 'class_mod_edusharing_wp_curl_handler.php');
require_once(plugin_dir_path(__FILE__) . 'class_mod_edusharing_utility_functions.php');

class class_mod_edusharing_service
{
    /**
     * @var EduSharingAuthHelper
     */
    private EduSharingAuthHelper $authhelper;
    /**
     * @var EduSharingNodeHelper
     */
    private EduSharingNodeHelper $nodehelper;
    /**
     * @var mod_edusharing_utility_functions
     */
    private mod_edusharing_utility_functions $utils;

    /**
     * @throws Exception
     */
    public function __construct() {
        $this->utils = new mod_edusharing_utility_functions();
        $baseHelper  = new EduSharingHelperBase(
            baseUrl   : get_option('es_repo_url'),
            privateKey: get_option('es_privateKey'),
            appId     : get_option('es_appID')
        );

        $baseHelper->registerCurlHandler(new mod_edusharing_wp_curl_handler());
        $this->authhelper = new EduSharingAuthHelper($baseHelper);
        $nonce = wp_create_nonce( 'wp_rest' );
        $nodeconfig       = new EduSharingNodeHelperConfig(
            new UrlHandling(
                true,
                "/wp-json/edusharing/v1/redirect?_wpnonce=" . $nonce
            )
        );
        $this->nodehelper = new EduSharingNodeHelper($baseHelper, $nodeconfig);
    }

    /**
     * @throws Exception
     */
    public function test_connection(): void {
        $this->authhelper->base->verifyCompatibility();
    }

    /**
     * @throws AppAuthException
     * @throws Exception
     */
    public function get_ticket($user=null): string {
        if($user == null) {
            $user = wp_get_current_user();
        }
        if (isset($user->edusharing_userticket)) {
            if (isset($user->edusharing_userticketvalidationts) && time() - $user->edusharing_userticketvalidationts < 10) {
                return $user->edusharing_userticket;
            }
            $ticketinfo = $this->authhelper->getTicketAuthenticationInfo($user->edusharing_userticket);
            if ($ticketinfo['statusCode'] === 'OK') {
                $user->edusharing_userticketvalidationts = time();

                return $user->edusharing_userticket;
            }
        }
        return $this->authhelper->getTicketForUser($this->utils->get_auth_key($user));
    }

    /**
     * @throws AppAuthException
     * @throws Exception
     */
    public function delete_instance(string $objectUrl, string $containerId, string $resourceId): void {
        $usageData              = new stdClass();
        $usageData->ticket      = $this->get_ticket();
        $usageData->nodeId      = $this->utils->get_object_id_from_url($objectUrl);
        $usageData->containerId = $containerId;
        $usageData->resourceId  = $resourceId;
        $usageData->usageId     = $this->get_usage_id($usageData);
        $this->delete_usage($usageData->usageId, $usageData->nodeId);
    }

    /**
     * @throws Exception
     */
    public function delete_usage(string $usageID, string $nodeId): void {
        try {
            $this->nodehelper->deleteUsage($nodeId, $usageID);
        } catch (UsageDeletedException $usagedeletedexception) {
            error_log('Error deleting usage: ' . $usagedeletedexception->getMessage());
        }
    }

    /**
     * @throws Exception
     */
    private function get_usage_id(stdClass $usagedata): string {
        $usageid = $this->nodehelper->getUsageIdByParameters($usagedata->ticket,
            $usagedata->nodeId,
            $usagedata->containerId,
            $usagedata->resourceId
        );
        $usageid === null && throw new Exception('No usage found: ' . json_encode($usagedata));
        return $usageid;
    }

    /**
     * Function create_usage
     *
     * @param string $containerId
     * @param string $resourceId
     * @param string $nodeId
     * @param string $nodeVersion
     * @param string|null $ticket
     * @return Usage
     * @throws AppAuthException
     * @throws JsonException
     * @throws MissingRightsException
     */
    public function create_usage(string $containerId, string $resourceId, string $nodeId, string $nodeVersion, ?string $ticket = null): Usage {
        return $this->nodehelper->createUsage(
            !empty($ticket) ? $ticket : $this->get_ticket(),
            $containerId,
            $resourceId,
            $nodeId,
            $nodeVersion
        );
    }

    /**
     * @throws NodeDeletedException
     * @throws UsageDeletedException
     * @throws JsonException
     */
    public function get_node_by_usage(Usage $usage, array $renderparams): array {
        return $this->nodehelper->getNodeByUsage(
            $usage,
            DisplayMode::INLINE,
            $renderparams,
            $this->utils->get_auth_key()
        );
    }

    /**
     * @throws NodeDeletedException
     * @throws UsageDeletedException
     * @throws JsonException
     */
    public function get_usage_redirect_url(Usage $usage, array $params): string {
        return $this->nodehelper->getRedirectUrl('content', $usage, $params, $this->utils->get_auth_key());
    }
}