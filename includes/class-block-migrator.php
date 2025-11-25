<?php
/**
 * Block Content Migration Handler
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Block_Migrator {

    private $block_mappings = [
        'dm-events/event-details' => 'datamachine-events/event-details',
        'dm-events/calendar' => 'datamachine-events/calendar',
        'dm-recipes/recipe-schema' => 'datamachine-recipes/recipe-schema'
    ];

    private $batch_size = 50;

    /**
     * Run complete block content migration
     */
    public function migrate_block_content() {
        $results = [
            'success' => true,
            'posts_updated' => 0,
            'reusable_blocks_updated' => 0,
            'errors' => []
        ];

        try {
            // Migrate regular post content
            $post_results = $this->migrate_post_blocks();
            $results['posts_updated'] = $post_results['updated'];

            // Migrate reusable blocks
            $reusable_results = $this->migrate_reusable_blocks();
            $results['reusable_blocks_updated'] = $reusable_results['updated'];

            if (!$post_results['success'] || !$reusable_results['success']) {
                $results['success'] = false;
                $results['errors'] = array_merge(
                    $post_results['errors'],
                    $reusable_results['errors']
                );
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Block migration failed: ' . $e->getMessage();
            error_log('Data Machine Migration ERROR: Block migration failed: ' . $e->getMessage());
        }

        error_log("Data Machine Migration: Block migration completed: {$results['posts_updated']} posts, {$results['reusable_blocks_updated']} reusable blocks");
        return $results;
    }

    /**
     * Update block references in regular post content
     */
    private function migrate_post_blocks() {
        global $wpdb;

        $results = [
            'success' => true,
            'updated' => 0,
            'errors' => []
        ];

        $offset = 0;
        $has_more = true;

        while ($has_more) {
            try {
                // Find posts containing old block references
                 // Note: Query includes ALL post types to catch blocks embedded anywhere
                 $posts = $wpdb->get_results($wpdb->prepare(
                     "SELECT ID, post_content FROM {$wpdb->posts}
                      WHERE post_type NOT IN ('revision', 'auto-draft', 'trash')
                      AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s)
                      LIMIT %d OFFSET %d",
                     '%dm-events/%', '%dm-recipes/%', '%dm-structured-data/%',
                     $this->batch_size, $offset
                 ));

                if (empty($posts)) {
                    $has_more = false;
                    break;
                }

                foreach ($posts as $post) {
                    $updated_content = $this->update_block_references($post->post_content);

                    if ($updated_content !== $post->post_content) {
                        $update_result = wp_update_post([
                            'ID' => $post->ID,
                            'post_content' => $updated_content
                        ], true);

                        if (is_wp_error($update_result)) {
                            $results['errors'][] = "Failed to update post {$post->ID}: " . $update_result->get_error_message();
                            $results['success'] = false;
                        } else {
                            $results['updated']++;
                        }
                    }
                }

                $offset += $this->batch_size;

                // Prevent infinite loops
                if ($offset > 100000) { // Safety limit
                    $results['errors'][] = 'Safety limit reached during post block migration';
                    $results['success'] = false;
                    break;
                }

            } catch (\Exception $e) {
                $results['success'] = false;
                $results['errors'][] = 'Post block migration error: ' . $e->getMessage();
                break;
            }
        }

        return $results;
    }

    /**
     * Update block references in reusable blocks
     */
    private function migrate_reusable_blocks() {
        global $wpdb;

        $results = [
            'success' => true,
            'updated' => 0,
            'errors' => []
        ];

        try {
            // Find reusable blocks with old references
            $reusable_blocks = $wpdb->get_results(
                "SELECT ID, post_content FROM {$wpdb->posts}
                 WHERE post_type = 'wp_block'
                 AND (post_content LIKE '%dm-events/%'
                      OR post_content LIKE '%dm-recipes/%'
                      OR post_content LIKE '%dm-structured-data/%')"
            );

            foreach ($reusable_blocks as $block) {
                $updated_content = $this->update_block_references($block->post_content);

                if ($updated_content !== $block->post_content) {
                    $update_result = wp_update_post([
                        'ID' => $block->ID,
                        'post_content' => $updated_content
                    ], true);

                    if (is_wp_error($update_result)) {
                        $results['errors'][] = "Failed to update reusable block {$block->ID}: " . $update_result->get_error_message();
                        $results['success'] = false;
                    } else {
                        $results['updated']++;
                    }
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Reusable block migration error: ' . $e->getMessage();
        }

        return $results;
    }

    /**
     * Update block references in content
     */
    private function update_block_references($content) {
        $updated_content = $content;

        foreach ($this->block_mappings as $old_block => $new_block) {
            // Update block opening comments
            $updated_content = str_replace(
                "<!-- wp:{$old_block} ",
                "<!-- wp:{$new_block} ",
                $updated_content
            );

            // Update block closing comments
            $updated_content = str_replace(
                "<!-- /wp:{$old_block} -->",
                "<!-- /wp:{$new_block} -->",
                $updated_content
            );

            // Update any other references (like in block attributes or class names)
            $updated_content = str_replace($old_block, $new_block, $updated_content);
        }

        return $updated_content;
    }

    /**
     * Rollback block reference changes
     */
    public function rollback_block_content() {
        global $wpdb;

        $results = [
            'success' => true,
            'posts_rolled_back' => 0,
            'reusable_blocks_rolled_back' => 0,
            'errors' => []
        ];

        // Reverse the mappings
        $reverse_mappings = array_flip($this->block_mappings);

        try {
            // Rollback post content
            $offset = 0;
            $has_more = true;

            while ($has_more) {
                $posts = $wpdb->get_results($wpdb->prepare(
                     "SELECT ID, post_content FROM {$wpdb->posts}
                      WHERE post_type NOT IN ('revision', 'auto-draft', 'trash')
                      AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s)
                      LIMIT %d OFFSET %d",
                     '%datamachine-events/%', '%datamachine-recipes/%', '%datamachine-structured-data/%',
                     $this->batch_size, $offset
                 ));

                if (empty($posts)) {
                    $has_more = false;
                    break;
                }

                foreach ($posts as $post) {
                    $rolled_back_content = $this->rollback_block_references($post->post_content);

                    if ($rolled_back_content !== $post->post_content) {
                        $update_result = wp_update_post([
                            'ID' => $post->ID,
                            'post_content' => $rolled_back_content
                        ], true);

                        if (is_wp_error($update_result)) {
                            $results['errors'][] = "Failed to rollback post {$post->ID}: " . $update_result->get_error_message();
                            $results['success'] = false;
                        } else {
                            $results['posts_rolled_back']++;
                        }
                    }
                }

                $offset += $this->batch_size;
            }

            // Rollback reusable blocks
            $reusable_blocks = $wpdb->get_results(
                "SELECT ID, post_content FROM {$wpdb->posts}
                 WHERE post_type = 'wp_block'
                 AND (post_content LIKE '%datamachine-events/%'
                      OR post_content LIKE '%datamachine-recipes/%'
                      OR post_content LIKE '%datamachine-structured-data/%')"
            );

            foreach ($reusable_blocks as $block) {
                $rolled_back_content = $this->rollback_block_references($block->post_content);

                if ($rolled_back_content !== $block->post_content) {
                    $update_result = wp_update_post([
                        'ID' => $block->ID,
                        'post_content' => $rolled_back_content
                    ], true);

                    if (is_wp_error($update_result)) {
                        $results['errors'][] = "Failed to rollback reusable block {$block->ID}: " . $update_result->get_error_message();
                        $results['success'] = false;
                    } else {
                        $results['reusable_blocks_rolled_back']++;
                    }
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Block rollback error: ' . $e->getMessage();
        }

        error_log("Data Machine Migration: Block rollback completed: {$results['posts_rolled_back']} posts, {$results['reusable_blocks_rolled_back']} reusable blocks");
        return $results;
    }

    /**
     * Rollback block references (reverse of migration)
     */
    private function rollback_block_references($content) {
        $rolled_back_content = $content;

        // Reverse the mappings
        $reverse_mappings = array_flip($this->block_mappings);

        foreach ($reverse_mappings as $new_block => $old_block) {
            // Rollback block opening comments
            $rolled_back_content = str_replace(
                "<!-- wp:{$new_block} ",
                "<!-- wp:{$old_block} ",
                $rolled_back_content
            );

            // Rollback block closing comments
            $rolled_back_content = str_replace(
                "<!-- /wp:{$new_block} -->",
                "<!-- /wp:{$old_block} -->",
                $rolled_back_content
            );

            // Rollback any other references
            $rolled_back_content = str_replace($new_block, $old_block, $rolled_back_content);
        }

        return $rolled_back_content;
    }
}