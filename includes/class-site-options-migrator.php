<?php
/**
 * Site Options Migration Handler
 *
 * Handles migration of WordPress site options (wp_sitemeta) from dm_ to datamachine_ prefixes.
 * Critical for multisite installations where AI provider keys are stored as site options.
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Site_Options_Migrator {

    /**
     * Run site options migration
     */
    public function migrate_site_options() {
        global $wpdb;

        $results = [
            'success' => true,
            'site_options_processed' => 0,
            'errors' => []
        ];

        try {
            // Find site options that need migration
            $site_options_to_migrate = $this->find_site_options_to_migrate();

            foreach ($site_options_to_migrate as $option) {
                $success = $this->migrate_single_site_option($option);
                if ($success) {
                    $results['site_options_processed']++;
                } else {
                    $results['success'] = false;
                    $results['errors'][] = sprintf(__('Failed to migrate site option: %s', 'datamachine-migration'), $option->meta_key);
                }
            }

            // Handle AI HTTP Client library options specifically
            $ai_options_migrated = $this->migrate_ai_library_options();
            if ($ai_options_migrated > 0) {
                $results['site_options_processed'] += $ai_options_migrated;
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Site options migration error: ' . $e->getMessage();
            error_log("Data Machine Migration ERROR: Site options migration failed: " . $e->getMessage());
        }

        error_log("Data Machine Migration: Site options migration completed: {$results['site_options_processed']} site options processed");
        return $results;
    }

    /**
     * Find site options that contain dm_ references
     */
    private function find_site_options_to_migrate() {
        global $wpdb;

        // Find site options where the meta_key starts with dm_
        $site_options = $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, meta_value
             FROM {$wpdb->sitemeta}
             WHERE meta_key LIKE %s",
            'dm_%'
        ));

        return $site_options;
    }

    /**
     * Migrate a single site option
     */
    private function migrate_single_site_option($option) {
        try {
            $new_key = str_replace('dm_', 'datamachine_', $option->meta_key);

            // Unserialize once to get actual data
            $unserialized = maybe_unserialize($option->meta_value);

            // Process based on data type
            if (is_array($unserialized) || is_object($unserialized)) {
                // Recursively replace dm_ with datamachine_ in arrays/objects
                $processed = $this->recursive_key_replace($unserialized, 'dm_', 'datamachine_');
            } elseif (is_string($unserialized) && strpos($unserialized, 'dm_') !== false) {
                // Handle string values containing dm_ prefix
                $processed = str_replace('dm_', 'datamachine_', $unserialized);
            } else {
                // Leave other types unchanged
                $processed = $unserialized;
            }

            // Pass unserialized data - WordPress handles serialization automatically
            if ($new_key !== $option->meta_key) {
                // Key changed, need to add new and delete old
                $add_result = add_site_option($new_key, $processed);
                if ($add_result) {
                    delete_site_option($option->meta_key);
                } else {
                    // Option already exists, update it instead
                    $update_result = update_site_option($new_key, $processed);
                    if ($update_result) {
                        delete_site_option($option->meta_key);
                    } else {
                        return false;
                    }
                }
            } else {
                // Only value changed, just update
                $update_result = update_site_option($new_key, $processed);
                if (!$update_result) {
                    return false;
                }
            }

            error_log("Data Machine Migration: Migrated site option: {$option->meta_key} → {$new_key}");
            return true;

        } catch (\Exception $e) {
            error_log("Data Machine Migration ERROR: Failed to migrate site option {$option->meta_key}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Handle AI HTTP Client library options migration
     * The library uses site options in multisite for API keys
     */
    private function migrate_ai_library_options() {
        $migrated = 0;

        try {
            // Check for old AI library option names that might need migration
            $old_option_names = [
                'ai_http_shared_api_keys',  // v1.x format
                'dm_ai_http_shared_api_keys',  // if it existed with dm_ prefix
            ];

            foreach ($old_option_names as $old_name) {
                $old_value = get_site_option($old_name, false);
                if ($old_value !== false) {
                    // Migrate to current format
                    $current_name = 'chubes_ai_http_shared_api_keys';
                    $current_value = get_site_option($current_name, []);

                    // Merge old keys with current keys
                    if (is_array($old_value) && is_array($current_value)) {
                        $merged_keys = array_merge($current_value, $old_value);
                        $update_result = update_site_option($current_name, $merged_keys);
                        if ($update_result) {
                            // Delete old option after successful migration
                            delete_site_option($old_name);
                            $migrated++;
                            error_log("Data Machine Migration: Migrated AI library site option: {$old_name} → {$current_name}");
                        }
                    }
                }
            }

            // Also check for any dm_ prefixed AI options
            $dm_ai_options = [
                'dm_chubes_ai_http_shared_api_keys',
                'dm_ai_provider_keys',
            ];

            foreach ($dm_ai_options as $dm_option) {
                $dm_value = get_site_option($dm_option, false);
                if ($dm_value !== false) {
                    $current_name = 'chubes_ai_http_shared_api_keys';
                    $current_value = get_site_option($current_name, []);

                    if (is_array($dm_value) && is_array($current_value)) {
                        $merged_keys = array_merge($current_value, $dm_value);
                        $update_result = update_site_option($current_name, $merged_keys);
                        if ($update_result) {
                            delete_site_option($dm_option);
                            $migrated++;
                            error_log("Data Machine Migration: Migrated DM AI site option: {$dm_option} → {$current_name}");
                        }
                    }
                }
            }

        } catch (\Exception $e) {
            error_log("Data Machine Migration ERROR: AI library options migration failed: " . $e->getMessage());
        }

        return $migrated;
    }

    /**
     * Recursively replace keys in arrays/objects
     */
    private function recursive_key_replace($data, $old_prefix, $new_prefix) {
        if (is_array($data)) {
            $result = [];
            foreach ($data as $key => $value) {
                // Replace keys that start with old prefix
                if (is_string($key) && strpos($key, $old_prefix) === 0) {
                    $new_key = str_replace($old_prefix, $new_prefix, $key);
                } else {
                    $new_key = $key;
                }

                // Recursively process values
                if (is_array($value) || is_object($value)) {
                    $value = $this->recursive_key_replace($value, $old_prefix, $new_prefix);
                } elseif (is_string($value) && strpos($value, $old_prefix) !== false) {
                    // Also replace dm_ in string values
                    $value = str_replace($old_prefix, $new_prefix, $value);
                }

                $result[$new_key] = $value;
            }
            return $result;
        } elseif (is_object($data)) {
            $result = clone $data;
            $properties = get_object_vars($data);

            foreach ($properties as $key => $value) {
                if (is_string($key) && strpos($key, $old_prefix) === 0) {
                    $new_key = str_replace($old_prefix, $new_prefix, $key);
                    unset($result->$key);
                    $result->$new_key = $value;
                }

                // Recursively process values
                if (is_array($value) || is_object($value)) {
                    $result->$key = $this->recursive_key_replace($value, $old_prefix, $new_prefix);
                } elseif (is_string($value) && strpos($value, $old_prefix) !== false) {
                    // Also replace dm_ in string values
                    $result->$key = str_replace($old_prefix, $new_prefix, $value);
                }
            }
            return $result;
        }

        return $data;
    }

    /**
     * Rollback site options changes
     */
    public function rollback_site_options() {
        global $wpdb;

        $results = [
            'success' => true,
            'site_options_rolled_back' => 0,
            'errors' => []
        ];

        try {
            // Find site options with datamachine_ that need to be rolled back
            $site_options = $wpdb->get_results($wpdb->prepare(
                "SELECT meta_key, meta_value
                 FROM {$wpdb->sitemeta}
                 WHERE meta_key LIKE %s",
                'datamachine_%'
            ));

            foreach ($site_options as $option) {
                $old_key = str_replace('datamachine_', 'dm_', $option->meta_key);

                // Process the option value for rollback
                $old_value = $this->process_site_option_value_rollback($option->meta_value);

                // Add old option and delete new
                $add_result = add_site_option($old_key, $old_value);
                if ($add_result) {
                    delete_site_option($option->meta_key);
                    $results['site_options_rolled_back']++;
                } else {
                    $results['errors'][] = sprintf(__('Failed to rollback site option: %s', 'datamachine-migration'), $option->meta_key);
                    $results['success'] = false;
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Site options rollback error: ' . $e->getMessage();
        }

        error_log("Data Machine Migration: Site options rollback completed: {$results['site_options_rolled_back']} site options rolled back");
        return $results;
    }

    /**
     * Process site option value for rollback (datamachine_ → dm_)
     */
    private function process_site_option_value_rollback($value) {
        $unserialized = maybe_unserialize($value);

        if (!is_array($unserialized) && !is_object($unserialized)) {
            if (is_string($value) && strpos($value, 'datamachine_') !== false) {
                return str_replace('datamachine_', 'dm_', $value);
            }
            return $value;
        }

        $processed = $this->recursive_key_replace($unserialized, 'datamachine_', 'dm_');
        return maybe_serialize($processed);
    }
}