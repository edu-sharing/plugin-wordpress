<?php declare(strict_types=1);

use EduSharingApiClient\Usage;

require_once(plugin_dir_path(__FILE__) . 'class_mod_edusharing_service.php');
require_once(plugin_dir_path(__FILE__) . 'class_mod_edusharing_utility_functions.php');

/**
 * The repository usages of the edu-sharing blocks of a post.
 *
 * A post holds one usage per block (container = post ID, resource = the block's resourceId). The
 * usages follow the saved post, not the editor: they are created and deleted when the post is
 * saved (sync) or deleted permanently (delete_all). Their IDs are kept in the protected post meta
 * `_es_usages`, so the website can show the objects through their usages, signed by the app,
 * whoever looks at the post.
 *
 * Posts saved with earlier plugin versions have usages but no stored IDs ("legacy" usages). Their
 * IDs are looked up in the repository when they are first needed and stored then; creating a
 * usage that exists returns the existing one, so the first save keeps it as well.
 */
class mod_edusharing_post_usages
{
    /** Protected post meta (leading underscore): never shown in the REST API or the custom fields. */
    public const META_KEY = '_es_usages';

    private ?class_mod_edusharing_service $service = null;
    private mod_edusharing_utility_functions $utils;

    public function __construct() {
        $this->utils = new mod_edusharing_utility_functions();
    }

    /**
     * The edu-sharing blocks of a post's content, nested ones included.
     *
     * @return array<string, array{nodeId: string, version: string}> by resourceId
     */
    public function blocks_of(string $content): array {
        $found = [];
        if ($content !== '' && has_block('es/edusharing-block', $content)) {
            $this->collect(parse_blocks($content), $found);
        }
        return $found;
    }

    private function collect(array $blocks, array &$found): void {
        foreach ($blocks as $block) {
            if (($block['blockName'] ?? '') === 'es/edusharing-block') {
                $attrs      = $block['attrs'] ?? [];
                $resourceId = (string)($attrs['resourceId'] ?? '');
                $nodeId     = $this->node_id_of($attrs);
                if ($resourceId !== '' && $nodeId !== '') {
                    $found[$resourceId] = [
                        'nodeId'  => $nodeId,
                        'version' => (string)($attrs['objectVersion'] ?? ''),
                    ];
                }
            }
            if (!empty($block['innerBlocks'])) {
                $this->collect($block['innerBlocks'], $found);
            }
        }
    }

    /** The block's node ID, or '' if it has none, or none of the form of a node ID. */
    private function node_id_of(array $attrs): string {
        $nodeId = '';
        if (!empty($attrs['objectUrl'])) {
            $nodeId = $this->utils->get_object_id_from_url((string)$attrs['objectUrl']);
        }
        if ($nodeId === '') {
            $nodeId = (string)($attrs['nodeID'] ?? '');
        }
        return mod_edusharing_utility_functions::is_valid_node_id($nodeId) ? $nodeId : '';
    }

    /**
     * @return array<string, array{nodeId: string, version: string, usageId: string}> by resourceId
     */
    public function stored(int $postId): array {
        $stored = get_post_meta($postId, self::META_KEY, true);
        return is_array($stored) ? $stored : [];
    }

    private function store(int $postId, array $usages): void {
        if ($usages === []) {
            delete_post_meta($postId, self::META_KEY);
        } else {
            update_post_meta($postId, self::META_KEY, $usages);
        }
    }

    /**
     * Brings the usages in line with the saved post: creates the usages of new blocks as the user
     * who saves (who needs the publish right on the object), and deletes those of removed blocks.
     */
    public function sync(WP_Post $post, ?WP_Post $postBefore = null): void {
        $blocks = $this->blocks_of((string)$post->post_content);
        $stored = $this->stored($post->ID);
        $before = $postBefore ? $this->blocks_of((string)$postBefore->post_content) : [];
        if ($blocks === [] && $stored === [] && $before === []) {
            return;
        }
        $changed = false;
        $known   = $stored;

        // Removed blocks, or blocks now pointing to another object or version.
        foreach ($stored as $resourceId => $usage) {
            $block = $blocks[$resourceId] ?? null;
            if ($block !== null && $block['nodeId'] === $usage['nodeId'] && $block['version'] === $usage['version']) {
                continue;
            }
            $this->delete_usage($usage['nodeId'], $usage['usageId']);
            unset($stored[$resourceId]);
            $changed = true;
        }
        // Legacy blocks removed in this save: their usages have no stored ID.
        foreach ($before as $resourceId => $block) {
            if (!isset($blocks[$resourceId]) && !isset($known[$resourceId])) {
                $usageId = $this->look_up_legacy_usage_id($post, (string)$resourceId, $block['nodeId']);
                if ($usageId !== null) {
                    $this->delete_usage($block['nodeId'], $usageId);
                }
            }
        }

        // New blocks, and legacy blocks: creating a usage that exists returns the existing one.
        $missing = array_diff_key($blocks, $stored);
        if ($missing !== []) {
            $ticket = $this->ticket_for_saving($post);
            foreach ($missing as $resourceId => $block) {
                try {
                    $usage = $this->service()->create_usage(
                        containerId: (string)$post->ID,
                        resourceId : (string)$resourceId,
                        nodeId     : $block['nodeId'],
                        nodeVersion: $block['version'],
                        ticket     : $ticket,
                        postTitle  : get_the_title($post)
                    );
                    $stored[$resourceId] = $block + ['usageId' => $usage->usageId];
                    $changed = true;
                } catch (Throwable $exception) {
                    // E.g. no publish right on the object. The block stays; the website shows a
                    // notice, or a legacy usage, until a save by someone who may create it.
                    error_log('edu-sharing: usage of ' . $block['nodeId'] . ' for post ' . $post->ID
                        . ' not created: ' . $exception->getMessage());
                }
            }
        }

        if ($changed) {
            $this->store($post->ID, $stored);
        }
    }

    /**
     * Deletes all usages of a post that is deleted permanently, legacy ones included.
     */
    public function delete_all(WP_Post $post): void {
        $stored = $this->stored($post->ID);
        foreach ($stored as $usage) {
            $this->delete_usage($usage['nodeId'], $usage['usageId']);
        }
        foreach ($this->blocks_of((string)$post->post_content) as $resourceId => $block) {
            if (isset($stored[$resourceId])) {
                continue;
            }
            $usageId = $this->look_up_legacy_usage_id($post, (string)$resourceId, $block['nodeId']);
            if ($usageId !== null) {
                $this->delete_usage($block['nodeId'], $usageId);
            }
        }
        delete_post_meta($post->ID, self::META_KEY);
    }

    /**
     * The usage of a block, for showing its object: from the stored IDs, or for a legacy block
     * looked up in the repository (and stored for the next time).
     *
     * @param string|null $nodeId if given (e.g. by a request), the block must show this node
     * @throws Exception if the post holds no usage for the block
     */
    public function usage_for(int $postId, string $resourceId, ?string $nodeId = null): Usage {
        $stored = $this->stored($postId);
        $usage  = $stored[$resourceId] ?? null;
        if ($usage !== null && $nodeId !== null && $usage['nodeId'] !== $nodeId) {
            $usage = null;
        }
        if ($usage === null) {
            $post  = get_post($postId);
            $block = $post ? ($this->blocks_of((string)$post->post_content)[$resourceId] ?? null) : null;
            if ($block === null || ($nodeId !== null && $block['nodeId'] !== $nodeId)) {
                throw new Exception('post ' . $postId . ' has no edu-sharing block ' . $resourceId . ' for node ' . $nodeId);
            }
            $usageId = $this->look_up_legacy_usage_id($post, $resourceId, $block['nodeId']);
            if ($usageId === null) {
                throw new Exception('no usage of node ' . $block['nodeId'] . ' for post ' . $postId . ', resource ' . $resourceId);
            }
            $usage = $block + ['usageId' => $usageId];
            $stored[$resourceId] = $usage;
            $this->store($postId, $stored);
        }
        return new Usage($usage['nodeId'], $usage['version'], (string)$postId, $resourceId, $usage['usageId']);
    }

    /**
     * The ID of a usage made by an earlier plugin version, which did not store it. Only users
     * with rights on the object see its usages, so the lookup tries the post's author, then the
     * current user (the only one earlier versions used).
     */
    private function look_up_legacy_usage_id(WP_Post $post, string $resourceId, string $nodeId): ?string {
        $users = [];
        $author = get_userdata((int)$post->post_author);
        if ($author) {
            $users[$author->ID] = $author;
        }
        $current = wp_get_current_user();
        if ($current->exists()) {
            $users[$current->ID] = $current;
        }
        foreach ($users as $user) {
            try {
                $usageData              = new stdClass();
                $usageData->ticket      = $this->service()->get_ticket($user);
                $usageData->nodeId      = $nodeId;
                $usageData->containerId = (string)$post->ID;
                $usageData->resourceId  = $resourceId;
                return $this->service()->get_usage_id($usageData);
            } catch (Throwable $exception) {
                // Not visible for this user, or not there at all.
            }
        }
        return null;
    }

    private function ticket_for_saving(WP_Post $post): string {
        $user = wp_get_current_user();
        if (!$user->exists()) {
            // E.g. a scheduled publication: no one is logged in.
            $user = get_userdata((int)$post->post_author);
        }
        try {
            return $user ? $this->service()->get_ticket($user) : '';
        } catch (Throwable $exception) {
            error_log('edu-sharing: no ticket to create usages for post ' . $post->ID . ': ' . $exception->getMessage());
            return '';
        }
    }

    /** Signed by the app: needs no user, and any of the app's usages may be deleted. */
    private function delete_usage(string $nodeId, string $usageId): void {
        try {
            $this->service()->delete_usage($usageId, $nodeId);
        } catch (Throwable $exception) {
            error_log('edu-sharing: usage ' . $usageId . ' of ' . $nodeId . ' not deleted: ' . $exception->getMessage());
        }
    }

    private function service(): class_mod_edusharing_service {
        return $this->service ??= new class_mod_edusharing_service();
    }
}
