<?php declare(strict_types=1);

use EduSharingApiClient\EduSharingNodeHelper;
use EduSharingApiClient\SignatureHandler;

require_once(plugin_dir_path(__FILE__) . '/../eduSharingAutoloader.php');

class class_mod_edusharing_wp_signature_handler implements SignatureHandler
{
    private EduSharingNodeHelper $nodeHelper;

    public function __construct(EduSharingNodeHelper $nodeHelper) {
        $this->nodeHelper = $nodeHelper;
    }

    public function getAlgorithm(): string {
        if (!session_id() && !headers_sent()) {
            session_start();
        }
        if (isset($_SESSION['signing_algorithm'])) {
            return $_SESSION['signing_algorithm'];
        }
        try {
            $about = $this->nodeHelper->base->getAbout();
            if (isset($about['defaultSignatureAlgorithm'])) {
                $_SESSION['signing_algorithm'] = $about['defaultSignatureAlgorithm'];
                return $about['defaultSignatureAlgorithm'];
            }
        } catch (Exception) {
            // Do nothing. Just use default
        }
        $_SESSION['signing_algorithm'] = $this->nodeHelper->base->defaultAlgorithm;
        return $this->nodeHelper->base->defaultAlgorithm;
    }
}
