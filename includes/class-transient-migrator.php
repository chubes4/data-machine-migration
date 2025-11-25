<?php
/**
 * Transient Migration Handler
 *
 * Migrates WordPress transients from dm_ to datamachine_ prefixes.
 * Handles extension-specific transients that need migration.
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Transient_Migrator {

    /**
     * Known transient key mappings for extensions
     */
    private $transient_mappings = [
        'dm_multisite_site_context' => 'datamachine_multisite_site_context',
        // Add other extension transients here as needed
    ];

    /**
     * Run transient migration
     */
    public function migrate_transients() {
        $results = [
            'success' => true,
            'transients_migrated' => 0,
            'errors' => []
        ];

        try {
            foreach ($this->transient_mappings as $old_key => $new_key) {
                $migration_result = $this->migrate_transient($old_key, $new_key);

                if ($migration_result['success']) {
                    if ($migration_result['migrated']) {
                        $results['transients_migrated']++;
                    }
                } else {
                    $results['success'] = false;
                    $results['errors'] = array_merge($results['errors'], $migration_result['errors']);
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Transient migration failed: ' . $e->getMessage();
            error_log("Data Machine Migration ERROR: Transient migration failed: " . $e->getMessage());
        }

        error_log("Data Machine Migration: Transient migration completed: {$results['transients_migrated']} transients migrated");
        return $results;
    }

    /**
     * Migrate a single transient key
     */
    private function migrate_transient($old_key, $new_key) {
        $results = [
            'success' => true,
            'migrated' => false,
            'errors' => []
        ];

        try {
            // Check if old transient exists
            $old_value = get_transient($old_key);

            if ($old_value === false) {
                // Old transient doesn't exist, nothing to migrate
                return $results;
            }

            // Check if new transient already exists
            $new_value = get_transient($new_key);
            if ($new_value !== false) {
                $results['errors'][] = "New transient '{$new_key}' already exists, skipping migration";
                return $results;
            }

            // Migrate the transient
            $set_result = set_transient($new_key, $old_value, 0); // 0 = never expire

            if ($set_result) {
                // Successfully migrated, now delete old transient
                delete_transient($old_key);
                $results['migrated'] = true;
                error_log("Data Machine Migration: Migrated transient '{$old_key}' to '{$new_key}'");
            } else {
                $results['success'] = false;
                $results['errors'][] = "Failed to set new transient '{$new_key}'";
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = "Error migrating transient '{$old_key}': " . $e->getMessage();
        }

        return $results;
    }

    /**
     * Rollback transient migration
     */
    public function rollback_transients() {
        $results = [
            'success' => true,
            'transients_rolled_back' => 0,
            'errors' => []
        ];

        try {
            // Reverse the mappings
            $reverse_mappings = array_flip($this->transient_mappings);

            foreach ($reverse_mappings as $new_key => $old_key) {
                $rollback_result = $this->rollback_transient($new_key, $old_key);

                if ($rollback_result['success']) {
                    if ($rollback_result['rolled_back']) {
                        $results['transients_rolled_back']++;
                    }
                } else {
                    $results['success'] = false;
                    $results['errors'] = array_merge($results['errors'], $rollback_result['errors']);
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Transient rollback failed: ' . $e->getMessage();
        }

        error_log("Data Machine Migration: Transient rollback completed: {$results['transients_rolled_back']} transients rolled back");
        return $results;
    }

    /**
     * Rollback a single transient
     */
    private function rollback_transient($new_key, $old_key) {
        $results = [
            'success' => true,
            'rolled_back' => false,
            'errors' => []
        ];

        try {
            // Check if new transient exists
            $new_value = get_transient($new_key);

            if ($new_value === false) {
                // New transient doesn't exist, nothing to rollback
                return $results;
            }

            // Check if old transient already exists
            $old_value = get_transient($old_key);
            if ($old_value !== false) {
                $results['errors'][] = "Old transient '{$old_key}' already exists, skipping rollback";
                return $results;
            }

            // Rollback the transient
            $set_result = set_transient($old_key, $new_value, 0); // 0 = never expire

            if ($set_result) {
                // Successfully rolled back, now delete new transient
                delete_transient($new_key);
                $results['rolled_back'] = true;
                error_log("Data Machine Migration: Rolled back transient '{$new_key}' to '{$old_key}'");
            } else {
                $results['success'] = false;
                $results['errors'][] = "Failed to set old transient '{$old_key}'";
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = "Error rolling back transient '{$new_key}': " . $e->getMessage();
        }

        return $results;
    }
}