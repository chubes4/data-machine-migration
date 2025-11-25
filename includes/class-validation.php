<?php
/**
 * Migration Validation Handler
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Validation {

    private $expected_tables = [
        'datamachine_pipelines',
        'datamachine_flows',
        'datamachine_jobs',
        'datamachine_processed_items'
    ];

    /**
     * Run comprehensive migration validation
     */
    public function validate_migration() {
        $results = [
            'success' => true,
            'checks' => [],
            'errors' => [],
            'warnings' => []
        ];

        // Check database tables
        $table_check = $this->validate_tables();
        $results['checks']['tables'] = $table_check;
        if (!$table_check['success']) {
            $results['success'] = false;
            $results['errors'] = array_merge($results['errors'], $table_check['errors']);
        }

        // Check meta keys
        $meta_check = $this->validate_meta_keys();
        $results['checks']['meta'] = $meta_check;
        if (!$meta_check['success']) {
            $results['success'] = false;
            $results['errors'] = array_merge($results['errors'], $meta_check['errors']);
        }

        // Check options
        $options_check = $this->validate_options();
        $results['checks']['options'] = $options_check;
        if (!$options_check['success']) {
            $results['success'] = false;
            $results['errors'] = array_merge($results['errors'], $options_check['errors']);
        }

        // Check site options (multisite)
        $site_options_check = $this->validate_site_options();
        $results['checks']['site_options'] = $site_options_check;
        if (!$site_options_check['success']) {
            $results['success'] = false;
            $results['errors'] = array_merge($results['errors'], $site_options_check['errors']);
        }

        // Check post types
        $post_types_check = $this->validate_post_types();
        $results['checks']['post_types'] = $post_types_check;
        if (!$post_types_check['success']) {
            $results['success'] = false;
            $results['errors'] = array_merge($results['errors'], $post_types_check['errors']);
        }

        // Check block content
        $blocks_check = $this->validate_blocks();
        $results['checks']['blocks'] = $blocks_check;
        if (!$blocks_check['success']) {
            $results['success'] = false;
            $results['errors'] = array_merge($results['errors'], $blocks_check['errors']);
        }

        // Check for old prefixes (should be none)
        $old_prefix_check = $this->check_old_prefixes();
        $results['checks']['old_prefixes'] = $old_prefix_check;
        if (!$old_prefix_check['success']) {
            $results['success'] = false;
            $results['errors'] = array_merge($results['errors'], $old_prefix_check['errors']);
        }

        // Performance check
        $performance_check = $this->validate_performance();
        $results['checks']['performance'] = $performance_check;
        if (!empty($performance_check['warnings'])) {
            $results['warnings'] = array_merge($results['warnings'], $performance_check['warnings']);
        }

        error_log("Data Machine Migration: Validation " . ($results['success'] ? 'PASSED' : 'FAILED'));
        return $results;
    }

    /**
     * Validate database tables exist and are accessible
     */
    private function validate_tables() {
        global $wpdb;

        $results = [
            'success' => true,
            'tables_found' => [],
            'errors' => []
        ];

        foreach ($this->expected_tables as $table_name) {
            $full_table_name = $wpdb->prefix . $table_name;

            try {
                // Check if table exists
                $table_exists = $wpdb->get_var($wpdb->prepare(
                    "SHOW TABLES LIKE %s",
                    $full_table_name
                ));

                if ($table_exists !== $full_table_name) {
                    $results['success'] = false;
                    $results['errors'][] = sprintf(__('Table %s does not exist', 'datamachine-migration'), $full_table_name);
                    continue;
                }

                // Try a simple query to ensure table is accessible
                $count = $wpdb->get_var("SELECT COUNT(*) FROM `{$full_table_name}`");
                if ($count === null && $wpdb->last_error) {
                    $results['success'] = false;
                    $results['errors'][] = sprintf(__('Cannot query table %s: %s', 'datamachine-migration'), $full_table_name, $wpdb->last_error);
                } else {
                    $results['tables_found'][] = $table_name;
                }

            } catch (\Exception $e) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('Error validating table %s: %s', 'datamachine-migration'), $full_table_name, $e->getMessage());
            }
        }

        return $results;
    }

    /**
     * Validate meta keys have been migrated
     */
    private function validate_meta_keys() {
        global $wpdb;

        $results = [
            'success' => true,
            'post_meta_checked' => 0,
            'user_meta_checked' => 0,
            'errors' => []
        ];

        try {
            // Check for any remaining dm_ post meta keys
            $old_post_meta = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
                'dm_%'
            ));

            if ($old_post_meta > 0) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('%d post meta keys still have old dm_ prefix', 'datamachine-migration'), $old_post_meta);
            }

            // Check for new datamachine_ post meta keys
            $new_post_meta = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
                'datamachine_%'
            ));

            $results['post_meta_checked'] = $new_post_meta;

            // Check user meta
            $old_user_meta = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
                'dm_%'
            ));

            if ($old_user_meta > 0) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('%d user meta keys still have old dm_ prefix', 'datamachine-migration'), $old_user_meta);
            }

            $new_user_meta = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
                'datamachine_%'
            ));

            $results['user_meta_checked'] = $new_user_meta;

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Meta validation error: ' . $e->getMessage();
        }

        return $results;
    }

    /**
     * Validate options have been migrated
     */
    private function validate_options() {
        global $wpdb;

        $results = [
            'success' => true,
            'options_checked' => 0,
            'errors' => []
        ];

        try {
            // Check for any remaining dm_ option names
            $old_options = $wpdb->get_results($wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options}
                 WHERE option_name LIKE %s AND option_name NOT LIKE %s",
                'dm_%', '_transient%'
            ));

            if (!empty($old_options)) {
                $results['success'] = false;
                $option_names = array_column($old_options, 'option_name');
                $results['errors'][] = sprintf(__('Options still have old dm_ prefix: %s', 'datamachine-migration'), implode(', ', $option_names));
            }

            // Count new datamachine_ options
            $new_options_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
                'datamachine_%'
            ));

            $results['options_checked'] = $new_options_count;

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Options validation error: ' . $e->getMessage();
        }

        return $results;
    }

    /**
     * Validate site options have been migrated (multisite)
     */
    private function validate_site_options() {
        global $wpdb;

        $results = [
            'success' => true,
            'site_options_checked' => 0,
            'errors' => []
        ];

        // Only validate site options in multisite
        if (!is_multisite()) {
            $results['site_options_checked'] = 0;
            return $results;
        }

        try {
            // Check for any remaining dm_ site option names
            $old_site_options = $wpdb->get_results($wpdb->prepare(
                "SELECT meta_key FROM {$wpdb->sitemeta}
                 WHERE meta_key LIKE %s",
                'dm_%'
            ));

            if (!empty($old_site_options)) {
                $results['success'] = false;
                $option_names = array_column($old_site_options, 'meta_key');
                $results['errors'][] = sprintf(__('Site options still have old dm_ prefix: %s', 'datamachine-migration'), implode(', ', $option_names));
            }

            // Count new datamachine_ site options
            $new_site_options_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
                'datamachine_%'
            ));

            $results['site_options_checked'] = $new_site_options_count;

            // Check for AI HTTP Client library options
            $ai_option_exists = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->sitemeta} WHERE meta_key = %s",
                'chubes_ai_http_shared_api_keys'
            ));

            if ($ai_option_exists == 0) {
                $results['warnings'][] = __('AI HTTP Client library API keys option not found in site options', 'datamachine-migration');
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Site options validation error: ' . $e->getMessage();
        }

        return $results;
    }

    /**
     * Validate post types have been migrated
     */
    private function validate_post_types() {
        global $wpdb;

        $results = [
            'success' => true,
            'post_types_checked' => [],
            'errors' => []
        ];

        try {
            // Check for old dm_events post type
            $old_events = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s",
                'dm_events'
            ));

            if ($old_events > 0) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('%d posts still have old post type "dm_events"', 'datamachine-migration'), $old_events);
            }

            // Check for new datamachine_events post type
            $new_events = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s",
                'datamachine_events'
            ));

            $results['post_types_checked']['datamachine_events'] = $new_events;

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Post type validation error: ' . $e->getMessage();
        }

        return $results;
    }

    /**
     * Check for any remaining old prefixes
     */
    private function check_old_prefixes() {
        global $wpdb;

        $results = [
            'success' => true,
            'remaining_old_prefixes' => [],
            'errors' => []
        ];

        try {
            // Check tables
            $old_tables = [];
            foreach (['dm_pipelines', 'dm_flows', 'dm_jobs', 'dm_processed_items'] as $table) {
                $full_table = $wpdb->prefix . $table;
                if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $full_table)) === $full_table) {
                    $old_tables[] = $full_table;
                }
            }

            if (!empty($old_tables)) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('Old tables still exist: %s', 'datamachine-migration'), implode(', ', $old_tables));
            }

            // Check for old post types
            $old_post_types = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s",
                'dm_events'
            ));

            if ($old_post_types > 0) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('%d posts still have old post type "dm_events"', 'datamachine-migration'), $old_post_types);
            }

        // Check for any dm_ references in option values
        $options_with_old_prefix = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options}
             WHERE option_value LIKE %s AND option_name NOT LIKE %s",
            '%dm_%', '_transient%'
        ));

        if ($options_with_old_prefix > 0) {
            $results['success'] = false;
            $results['errors'][] = sprintf(__('%d options still contain dm_ references in values', 'datamachine-migration'), $options_with_old_prefix);
        }

        // Check for old block references in post content
        // Note: Only check datamachine_events since post types are migrated before validation
        $posts_with_old_blocks = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts}
             WHERE post_content LIKE %s AND post_type IN ('post', 'page', 'datamachine_events')",
            '%dm-events/%'
        ));

        if ($posts_with_old_blocks > 0) {
            $results['success'] = false;
            $results['errors'][] = sprintf(__('%d posts still contain old dm-events block references', 'datamachine-migration'), $posts_with_old_blocks);
        }

        // Check reusable blocks
        $reusable_blocks_with_old = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts}
             WHERE post_type = 'wp_block'
             AND (post_content LIKE '%dm-events/%' OR post_content LIKE '%dm-recipes/%')"
        );

        if ($reusable_blocks_with_old > 0) {
            $results['success'] = false;
            $results['errors'][] = sprintf(__('%d reusable blocks still contain old block references', 'datamachine-migration'), $reusable_blocks_with_old);
        }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Old prefix check error: ' . $e->getMessage();
        }

        return $results;
    }

    /**
     * Validate performance and basic functionality
     */
    private function validate_performance() {
        global $wpdb;

        $results = [
            'success' => true,
            'warnings' => []
        ];

        try {
            // Check table sizes
            foreach ($this->expected_tables as $table) {
                $full_table = $wpdb->prefix . $table;
                $count = $wpdb->get_var("SELECT COUNT(*) FROM `{$full_table}`");

                if ($count > 10000) {
                    $results['warnings'][] = sprintf(__('Table %s has %d rows - consider performance impact', 'datamachine-migration'), $full_table, $count);
                }
            }

            // Check for any database errors
            if (!empty($wpdb->last_error)) {
                $results['warnings'][] = __('Database errors detected during validation: ', 'datamachine-migration') . $wpdb->last_error;
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['warnings'][] = 'Performance validation error: ' . $e->getMessage();
        }

        return $results;
    }

    /**
     * Validate block content has been migrated
     */
    private function validate_blocks() {
        global $wpdb;

        $results = [
            'success' => true,
            'posts_checked' => 0,
            'reusable_blocks_checked' => 0,
            'errors' => []
        ];

        try {
            // Check for any remaining old block references in posts
            // Note: Only check datamachine_events since post types are migrated before validation
            $old_block_posts = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts}
                 WHERE post_content LIKE %s AND post_type IN ('post', 'page', 'datamachine_events')",
                '%dm-events/%'
            ));

            $results['posts_checked'] = $old_block_posts;

            if ($old_block_posts > 0) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('%d posts still contain old dm-events block references', 'datamachine-migration'), $old_block_posts);
            }

            // Check for old block references in recipes
            $old_recipe_posts = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts}
                 WHERE post_content LIKE %s AND post_type IN ('post', 'page')",
                '%dm-recipes/%'
            ));

            if ($old_recipe_posts > 0) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('%d posts still contain old dm-recipes block references', 'datamachine-migration'), $old_recipe_posts);
            }

            // Check reusable blocks
            $old_reusable_blocks = $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->posts}
                 WHERE post_type = 'wp_block'
                 AND (post_content LIKE '%dm-events/%' OR post_content LIKE '%dm-recipes/%')"
            );

            $results['reusable_blocks_checked'] = $old_reusable_blocks;

            if ($old_reusable_blocks > 0) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('%d reusable blocks still contain old block references', 'datamachine-migration'), $old_reusable_blocks);
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Block validation error: ' . $e->getMessage();
        }

        return $results;
    }


}