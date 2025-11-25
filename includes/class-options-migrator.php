<?php
/**
 * Options Migration Handler
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Options_Migrator {

    /**
     * Run options migration
     */
    public function migrate_options() {
        global $wpdb;

        $results = [
            'success' => true,
            'options_processed' => 0,
            'errors' => []
        ];

        try {
            // Find options that need migration
            $options_to_migrate = $this->find_options_to_migrate();

            foreach ($options_to_migrate as $option) {
                $success = $this->migrate_single_option($option);
                if ($success) {
                    $results['options_processed']++;
                } else {
                    $results['success'] = false;
                    $results['errors'][] = sprintf(__('Failed to migrate option: %s', 'datamachine-migration'), $option->option_name);
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Options migration error: ' . $e->getMessage();
            error_log("Data Machine Migration ERROR: Options migration failed: " . $e->getMessage());
        }

        error_log("Data Machine Migration: Options migration completed: {$results['options_processed']} options processed");
        return $results;
    }

    /**
     * Find options that contain dm_ references
     */
    private function find_options_to_migrate() {
        global $wpdb;

        // ONLY find options where the option NAME starts with dm_
        // Do NOT search option values - too many false positives!
        $options = $wpdb->get_results(
            "SELECT option_name, option_value
             FROM {$wpdb->options}
             WHERE option_name LIKE 'dm_%'
             AND option_name NOT LIKE '_transient%'"
        );

        return $options;
    }

    /**
     * Migrate a single option
     */
    private function migrate_single_option($option) {
        try {
            $new_name = str_replace('dm_', 'datamachine_', $option->option_name);

            // Unserialize once to get actual data
            $unserialized = maybe_unserialize($option->option_value);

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
            if ($new_name !== $option->option_name) {
                // Name changed, need to add new and delete old
                $add_result = add_option($new_name, $processed);
                if ($add_result) {
                    delete_option($option->option_name);
                } else {
                    // Option already exists, update it instead
                    $update_result = update_option($new_name, $processed);
                    if ($update_result) {
                        delete_option($option->option_name);
                    } else {
                        return false;
                    }
                }
            } else {
                // Only value changed, just update
                $update_result = update_option($new_name, $processed);
                if (!$update_result) {
                    return false;
                }
            }

            error_log("Data Machine Migration: Migrated option: {$option->option_name} → {$new_name}");
            return true;

        } catch (\Exception $e) {
            error_log("Data Machine Migration ERROR: Failed to migrate option {$option->option_name}: " . $e->getMessage());
            return false;
        }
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
     * Rollback options changes
     */
    public function rollback_options() {
        global $wpdb;

        $results = [
            'success' => true,
            'options_rolled_back' => 0,
            'errors' => []
        ];

        try {
            // Find options with datamachine_ that need to be rolled back
            $options = $wpdb->get_results(
                "SELECT option_name, option_value
                 FROM {$wpdb->options}
                 WHERE option_name LIKE 'datamachine_%'"
            );

            foreach ($options as $option) {
                $old_name = str_replace('datamachine_', 'dm_', $option->option_name);

                // Process the option value for rollback
                $old_value = $this->process_option_value_rollback($option->option_value);

                // Add old option and delete new
                $add_result = add_option($old_name, $old_value);
                if ($add_result) {
                    delete_option($option->option_name);
                    $results['options_rolled_back']++;
                } else {
                    $results['errors'][] = sprintf(__('Failed to rollback option: %s', 'datamachine-migration'), $option->option_name);
                    $results['success'] = false;
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Options rollback error: ' . $e->getMessage();
        }

        error_log("Data Machine Migration: Options rollback completed: {$results['options_rolled_back']} options rolled back");
        return $results;
    }

    /**
     * Process option value for rollback (datamachine_ → dm_)
     */
    private function process_option_value_rollback($value) {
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