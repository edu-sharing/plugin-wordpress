<?php declare(strict_types=1);

use EduSharingApiClient\EduSharingNodeHelper;
use EduSharingApiClient\SignatureHandler;

require_once(plugin_dir_path(__FILE__) . '/../eduSharingAutoloader.php');

class class_mod_edusharing_wp_signature_handler implements SignatureHandler
{
    private const ALGORITHM_TRANSIENT_KEY = 'edusharing_signing_algorithm';
    private const ALGORITHM_TRANSIENT_TTL = 15 * MINUTE_IN_SECONDS;

    private EduSharingNodeHelper $nodeHelper;

    public function __construct(EduSharingNodeHelper $nodeHelper) {
        $this->nodeHelper = $nodeHelper;
    }

    public function getAlgorithm(): string {
        $cached = get_transient(self::ALGORITHM_TRANSIENT_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        try {
            $about = $this->nodeHelper->base->getAbout();
            if (isset($about['defaultSignatureAlgorithm'])) {
                set_transient(self::ALGORITHM_TRANSIENT_KEY, $about['defaultSignatureAlgorithm'], self::ALGORITHM_TRANSIENT_TTL);
                return $about['defaultSignatureAlgorithm'];
            }
        } catch (Exception) {
            // Do nothing. Just use default
        }
        set_transient(self::ALGORITHM_TRANSIENT_KEY, $this->nodeHelper->base->defaultAlgorithm, self::ALGORITHM_TRANSIENT_TTL);
        return $this->nodeHelper->base->defaultAlgorithm;
    }
}
