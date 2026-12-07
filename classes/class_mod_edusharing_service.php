<?php declare(strict_types=1);

use EduSharingApiClient\AppAuthException;
use EduSharingApiClient\CurlResult;
use EduSharingApiClient\EduSharingAuthHelper;
use EduSharingApiClient\EduSharingNodeHelper;
use EduSharingApiClient\EduSharingHelperBase;
use EduSharingApiClient\EduSharingNodeHelperConfig;
use EduSharingApiClient\MissingRightsException;
use EduSharingApiClient\SecuredNode;
use EduSharingApiClient\UrlHandling;
use EduSharingApiClient\Usage;
use EduSharingApiClient\UsageDeletedException;
use EduSharingApiClient\DisplayMode;
use EduSharingApiClient\NodeDeletedException;

require_once(plugin_dir_path(__FILE__) . '/../eduSharingAutoloader.php');
require_once(plugin_dir_path(__FILE__) . 'class_mod_edusharing_wp_curl_handler.php');
require_once(plugin_dir_path(__FILE__) . 'class_mod_edusharing_utility_functions.php');
require_once(plugin_dir_path(__FILE__) . 'class_mod_edusharing_wp_about_api_cache_handler.php');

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
        $baseHelper->registerAboutApiCacheHandler(new class_mod_edusharing_wp_about_api_cache_handler($this->nodehelper));
    }

    /**
     * @throws Exception
     */
    public function test_connection(): void {
        $this->authhelper->base->verifyCompatibility();
        $this->get_ticket();
    }

    /**
     * @throws AppAuthException
     * @throws Exception
     */
    public function get_ticket($user=null): string {
        if($user == null) {
            if (is_user_logged_in()) {
                $user = wp_get_current_user();
            } else if (!empty(get_option('es_guest_option'))) {
                return $this->authhelper->getTicketForUser($this->utils->get_auth_key(get_option('es_guest_id', 'esguest')));
            } else {
                return '';
            }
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
    public function get_usage_id(stdClass $usagedata): string {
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
     * @param string|null $postTitle
     * @return Usage
     * @throws AppAuthException
     * @throws JsonException
     */
    public function create_usage(string $containerId, string $resourceId, string $nodeId, string $nodeVersion, ?string $ticket = null, ?string $postTitle = null): Usage {
        return $this->nodehelper->createUsage(
            !empty($ticket) ? $ticket : $this->get_ticket(),
            $containerId,
            $resourceId,
            $nodeId,
            $nodeVersion,
            $postTitle
        );
    }

    /**
     * @throws NodeDeletedException
     * @throws UsageDeletedException
     * @throws JsonException
     */
    public function get_node_by_usage(Usage $usage, array $renderparams): array {
        return $this->as_viewer(fn(?string $userId) => $this->nodehelper->getNodeByUsage(
            $usage,
            DisplayMode::INLINE,
            $renderparams,
            $userId
        ));
    }

    /**
     * @throws NodeDeletedException
     * @throws UsageDeletedException
     * @throws JsonException
     */
    public function get_usage_redirect_url(Usage $usage, array $params): string {
        return $this->as_viewer(fn(?string $userId) => $this->nodehelper->getRedirectUrl('content', $usage, $params, $userId));
    }

    /**
     * Makes a usage-signed request for the current user, or without a user if the repository
     * does not know the user. The usage grants access to its object; the user only adds their own
     * rights. Most WordPress users have no account in the repository (only those who opened its
     * search get one), and for them the repository answers 404, as for a deleted object: the
     * request is then repeated without a user, which a deleted object answers with 404 as well.
     *
     * @template T
     * @param callable(?string): T $request
     * @return T
     * @throws NodeDeletedException if the object is deleted
     */
    private function as_viewer(callable $request): mixed {
        try {
            return $request($this->utils->get_auth_key());
        } catch (NodeDeletedException $exception) {
            return $request(null);
        }
    }

    /**
     * @return string
     * @throws JsonException
     * @throws Exception
     */
    public function get_rendering_2_url(): string {
        $about = $this->nodehelper->base->getAboutCached();
        if (isset($about['renderingService2']['url'])) {
            return $about['renderingService2']['url'];
        }
        throw new Exception('Rendering Service 2 is not configured');
    }

    /**
     * @return bool
     */
    public function has_rendering_2(): bool {
        try {
            $this->get_rendering_2_url();
            return true;
        } catch (Exception) {
            return false;
        }
    }

    /**
     * @throws JsonException
     * @throws AppAuthException
     */
    public function get_secured_node(
        string $node_id,
        string $resource_id,
        string $version,
        string $container_id,
        string $usage_id
    ): SecuredNode {
        $securednode = $this->nodehelper->getSecuredNode(
            ticket: $this->get_ticket(),
            nodeId: $node_id,
            repoId: get_option('es_repo_appid'),
            version: $version
        );
        $securednode->previewUrl = '/wp-json/edusharing/v1/preview/?nodeId=' . $node_id . '&version=' . $version . '&resourceId=' . $resource_id . '&containerId=' . $container_id . '&usageId=' . $usage_id;
        return $securednode;
    }

    /**
     * The secured node for rendering service 2, signed by the usage: the usage grants access to
     * the object, whoever views it (the WordPress side checks that they may see the post).
     *
     * @throws NodeDeletedException
     * @throws JsonException
     * @throws Exception
     */
    public function get_secured_node_by_usage(Usage $usage): SecuredNode {
        $securednode = $this->as_viewer(fn(?string $userId) => $this->nodehelper->getSecuredNodeByUsage($usage, $userId));
        $securednode->previewUrl = '/wp-json/edusharing/v1/preview/?nodeId=' . rawurlencode($usage->nodeId)
            . '&version=' . rawurlencode((string)$usage->nodeVersion)
            . '&resourceId=' . rawurlencode($usage->resourceId)
            . '&containerId=' . rawurlencode($usage->containerId);
        return $securednode;
    }

    public function get_preview_image(Usage $usage): CurlResult {
        return $this->nodehelper->getPreview($usage);
    }

    /**
     * Function get_signing_algorithm
     *
     * @return string
     */
    public function get_signing_algorithm(): string {
        return $this->nodehelper->base->getAlgorithm();
    }
}
