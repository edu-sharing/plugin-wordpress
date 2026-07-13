<?php declare(strict_types=1);

use EduSharingApiClient\AboutApiCacheHandler;
use EduSharingApiClient\EduSharingNodeHelper;

require_once(plugin_dir_path(__FILE__) . '/../eduSharingAutoloader.php');

class class_mod_edusharing_wp_about_api_cache_handler implements AboutApiCacheHandler
{
    private const ABOUT_TRANSIENT_KEY = 'edusharing_about';
    private const ABOUT_TRANSIENT_TTL = HOUR_IN_SECONDS;

    private EduSharingNodeHelper $nodeHelper;

    public function __construct(EduSharingNodeHelper $nodeHelper) {
        $this->nodeHelper = $nodeHelper;
    }

    /**
     * Returns the repository /rest/_about response, cached at application level.
     *
     * On a cache miss (or after the TTL expires) the live /rest/_about endpoint
     * is queried once and the result is stored for subsequent calls.
     *
     * @return array
     * @throws JsonException
     */
    public function getAboutApiCache(): array {
        $cached = get_transient(self::ABOUT_TRANSIENT_KEY);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }
        $about = $this->nodeHelper->base->getAbout();
        set_transient(self::ABOUT_TRANSIENT_KEY, $about, self::ABOUT_TRANSIENT_TTL);
        return $about;
    }
}
