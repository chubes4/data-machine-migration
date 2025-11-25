<?php
/**
 * Meta Keys Migration Handler
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Meta_Migrator {

    private $batch_size = 100;

    /**
     * Run meta keys migration
     */
    public function migrate_meta_keys() {
        $results = [
            'success' => true,
            'post_meta_processed' => 0,
            'user_meta_processed' => 0,
            'errors' => []
        ];

        try {
            // Migrate post meta
            $post_meta_result = $this->migrate_post_meta();
            $results['post_meta_processed'] = $post_meta_result['processed'];
            if (!$post_meta_result['success']) {
                $results['success'] = false;
                $results['errors'] = array_merge($results['errors'], $post_meta_result['errors']);
            }

            // Migrate user meta
            $user_meta_result = $this->migrate_user_meta();
            $results['user_meta_processed'] = $user_meta_result['processed'];
            if (!$user_meta_result['success']) {
                $results['success'] = false;
                $results['errors'] = array_merge($results['errors'], $user_meta_result['errors']);
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = $e->getMessage();
            error_log("Data Machine Migration ERROR: Meta migration failed: " . $e->getMessage());
        }

        return $results;
    }

    /**
     * Migrate post meta keys
     */
    private function migrate_post_meta() {
        global $wpdb;

        $results = [
            'success' => true,
            'processed' => 0,
            'errors' => []
        ];

        $offset = 0;
        $has_more = true;

        while ($has_more) {
            try {
                // Get batch of meta records with dm_ prefixes
                $meta_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT meta_id, meta_key, meta_value
                     FROM {$wpdb->postmeta}
                     WHERE meta_key LIKE %s
                     LIMIT %d OFFSET %d",
                    'dm_%', $this->batch_size, $offset
                ));

                if (empty($meta_rows)) {
                    $has_more = false;
                    break;
                }

                foreach ($meta_rows as $row) {
                    $new_key = str_replace('dm_', 'datamachine_', $row->meta_key);

                    // Handle serialized data
                    $meta_value = $this->process_serialized_value($row->meta_value);

                    // Update the meta key and value
                    $updated = $wpdb->update(
                        $wpdb->postmeta,
                        [
                            'meta_key' => $new_key,
                            'meta_value' => $meta_value
                        ],
                        ['meta_id' => $row->meta_id]
                    );

                    if ($updated === false) {
                        $results['errors'][] = sprintf(__('Failed to update post meta ID %d', 'datamachine-migration'), $row->meta_id);
                        $results['success'] = false;
                    } else {
                        $results['processed']++;
                    }
                }

                $offset += $this->batch_size;

                // Prevent infinite loops
                if ($offset > 100000) { // Safety limit
                    $results['errors'][] = __('Safety limit reached during post meta migration', 'datamachine-migration');
                    $results['success'] = false;
                    break;
                }

            } catch (\Exception $e) {
                $results['success'] = false;
                $results['errors'][] = 'Post meta migration error: ' . $e->getMessage();
                break;
            }
        }

        error_log("Data Machine Migration: Post meta migration completed: {$results['processed']} records processed");
        return $results;
    }

    /**
     * Migrate user meta keys
     */
    private function migrate_user_meta() {
        global $wpdb;

        $results = [
            'success' => true,
            'processed' => 0,
            'errors' => []
        ];

        try {
            // User meta is typically smaller, so we can do it in one query
            $update_result = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->usermeta}
                 SET meta_key = REPLACE(meta_key, %s, %s)
                 WHERE meta_key LIKE %s",
                'dm_', 'datamachine_', 'dm_%'
            ));

            if ($update_result === false) {
                $results['success'] = false;
                $results['errors'][] = __('Failed to update user meta keys', 'datamachine-migration');
            } else {
                $results['processed'] = $update_result;
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'User meta migration error: ' . $e->getMessage();
        }

        error_log("Data Machine Migration: User meta migration completed: {$results['processed']} records processed");
        return $results;
    }

    /**
     * Process serialized meta values to update nested dm_ references
     */
    private function process_serialized_value($value) {
        $unserialized = maybe_unserialize($value);

        // Handle arrays and objects
        if (is_array($unserialized) || is_object($unserialized)) {
            $processed = $this->recursive_key_replace($unserialized, 'dm_', 'datamachine_');
            return maybe_serialize($processed);
        }

        // Handle string values containing dm_ prefix
        if (is_string($unserialized) && strpos($unserialized, 'dm_') !== false) {
            return str_replace('dm_', 'datamachine_', $unserialized);
        }

        // Return unchanged for other scalar types
        return $value;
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
                }

                $result[$new_key] = $value;
            }
            return $result;
        } elseif (is_object($data)) {
            $result = clone $data;
            foreach ($data as $key => $value) {
                if (is_string($key) && strpos($key, $old_prefix) === 0) {
                    $new_key = str_replace($old_prefix, $new_prefix, $key);
                    unset($result->$key);
                    $result->$new_key = $value;
                }

                // Recursively process values
                if (is_array($value) || is_object($value)) {
                    $result->$key = $this->recursive_key_replace($value, $old_prefix, $new_prefix);
                }
            }
            return $result;
        }

        return $data;
    }

    /**
     * Rollback meta key changes
     */
    public function rollback_meta_keys() {
        global $wpdb;

        $results = [
            'success' => true,
            'post_meta_rolled_back' => 0,
            'user_meta_rolled_back' => 0,
            'errors' => []
        ];

        try {
            // Rollback post meta
            $post_meta_result = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->postmeta}
                 SET meta_key = REPLACE(meta_key, %s, %s)
                 WHERE meta_key LIKE %s",
                'datamachine_', 'dm_', 'datamachine_%'
            ));

            if ($post_meta_result === false) {
                $results['success'] = false;
                $results['errors'][] = __('Failed to rollback post meta keys', 'datamachine-migration');
            } else {
                $results['post_meta_rolled_back'] = $post_meta_result;
            }

            // Rollback user meta
            $user_meta_result = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->usermeta}
                 SET meta_key = REPLACE(meta_key, %s, %s)
                 WHERE meta_key LIKE %s",
                'datamachine_', 'dm_', 'datamachine_%'
            ));

            if ($user_meta_result === false) {
                $results['success'] = false;
                $results['errors'][] = __('Failed to rollback user meta keys', 'datamachine-migration');
            } else {
                $results['user_meta_rolled_back'] = $user_meta_result;
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Meta rollback error: ' . $e->getMessage();
        }

        error_log("Data Machine Migration: Meta rollback completed: {$results['post_meta_rolled_back']} post meta, {$results['user_meta_rolled_back']} user meta");
        return $results;
    }


}