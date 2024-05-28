<?php declare(strict_types=1);

use EduSharingApiClient\AppAuthException;
use EduSharingApiClient\EduSharingAuthHelper;
use EduSharingApiClient\EduSharingNodeHelper;
use EduSharingApiClient\EduSharingHelperBase;
use EduSharingApiClient\UsageDeletedException;

require_once(plugin_dir_path(__FILE__) . '/eduSharingAutoloader.php');
require_once(plugin_dir_path(__FILE__) . '/classes/class_mod_edusharing_wp_curl_handler.php');
require_once(plugin_dir_path(__FILE__) . '/classes/class_mod_edusharing_utility_functions');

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
        $baseHelper = new EduSharingHelperBase(
            baseUrl: get_option('es_repo_url'),
            privateKey: get_option('es_privateKey'),
            appId:  get_option('es_appID')
        );
        $baseHelper->registerCurlHandler(new mod_edusharing_wp_curl_handler());
        $this->authhelper = new EduSharingAuthHelper($baseHelper);
    }

    /**
     * @throws AppAuthException
     */
    public function get_ticket(): string {
        global $USER;
        if (isset($USER->edusharing_userticket)) {
            if (isset($USER->edusharing_userticketvalidationts) && time() - $USER->edusharing_userticketvalidationts < 10) {
                return $USER->edusharing_userticket;
            }
            $ticketinfo = $this->authhelper->getTicketAuthenticationInfo($USER->edusharing_userticket);
            if ($ticketinfo['statusCode'] === 'OK') {
                $USER->edusharing_userticketvalidationts = time();

                return $USER->edusharing_userticket;
            }
        }
        return $this->authhelper->getTicketForUser($this->utils->get_auth_key());
    }

    public function add_instance(): void {

    }

    /**
     * @throws AppAuthException
     * @throws Exception
     */
    public function delete_instance(string $objectUrl, string $containerId, string $resourceId): void {
        $usageData = new stdClass();
        $usageData->ticket = $this->get_ticket();
        $usageData->nodeId = $this->utils->get_object_id_from_url($objectUrl);
        $usageData->containerId = $containerId;
        $usageData->resourceId = $resourceId;
        $usageData->usageId = $this->get_usage_id($usageData);
        $this->delete_usage($usageData);
    }

    /**
     * @throws Exception
     */
    public function delete_usage(stdClass $usageData): void {
        !isset($usagedata->usageId) && throw new Exception('No usage id provided, deletion cannot be performed');
        try {
            $this->nodehelper->deleteUsage($usagedata->nodeId, $usagedata->usageId);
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


}