<?php
/**
 * Database Table Migration Handler
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Database_Migrator {

    private $table_renames = [
        'dm_processed_items' => 'datamachine_processed_items',
        'dm_jobs' => 'datamachine_jobs',
        'dm_flows' => 'datamachine_flows',
        'dm_pipelines' => 'datamachine_pipelines'
    ];

    /**
     * Run database table migration
     */
    public function migrate_tables() {
        global $wpdb;

        $results = [
            'success' => true,
            'tables_renamed' => [],
            'errors' => []
        ];

        // Execute renames in dependency order (child tables first)
        foreach ($this->table_renames as $old_name => $new_name) {
            $old_table = $wpdb->prefix . $old_name;
            $new_table = $wpdb->prefix . $new_name;

            try {
                // Check if old table exists
                $old_table_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $old_table)) === $old_table);
                $new_table_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $new_table)) === $new_table);

                if (!$old_table_exists) {
                    $results['errors'][] = sprintf(__('Table %s does not exist, skipping.', 'datamachine-migration'), $old_table);
                    continue;
                }

                // Handle case where both tables exist
                if ($new_table_exists) {
                    $old_row_count = $wpdb->get_var("SELECT COUNT(*) FROM `{$old_table}`");
                    $new_row_count = $wpdb->get_var("SELECT COUNT(*) FROM `{$new_table}`");

                    // If new table is empty and old table has data, drop new table and rename old
                    if ($new_row_count == 0 && $old_row_count > 0) {
                        $wpdb->query("DROP TABLE `{$new_table}`");
                        if ($wpdb->last_error) {
                            $results['errors'][] = sprintf(__('Failed to drop empty table %s: %s', 'datamachine-migration'), $new_table, $wpdb->last_error);
                            continue;
                        }
                        error_log("Data Machine Migration: Dropped empty table {$new_table} to allow rename");
                        $new_table_exists = false;
                    }
                    // If both tables have data, this is a conflict
                    elseif ($old_row_count > 0 && $new_row_count > 0) {
                        $results['errors'][] = sprintf(__('Both tables exist with data: %s (%d rows) and %s (%d rows). Manual intervention required.', 'datamachine-migration'), $old_table, $old_row_count, $new_table, $new_row_count);
                        continue;
                    }
                    // If old table is empty and new table has data, migration already done
                    elseif ($old_row_count == 0 && $new_row_count > 0) {
                        $results['errors'][] = sprintf(__('Migration appears already completed: %s is empty, %s has %d rows.', 'datamachine-migration'), $old_table, $new_table, $new_row_count);
                        continue;
                    }
                }

                // If new table still exists at this point, skip
                if ($new_table_exists) {
                    continue;
                }

                // Get row count before rename for validation
                $old_row_count = $wpdb->get_var("SELECT COUNT(*) FROM `{$old_table}`");

                // Execute rename
                $rename_sql = "RENAME TABLE `{$old_table}` TO `{$new_table}`";
                $wpdb->query($rename_sql);

                if ($wpdb->last_error) {
                    throw new \Exception($wpdb->last_error);
                }

                // Validate row count after rename
                $new_row_count = $wpdb->get_var("SELECT COUNT(*) FROM `{$new_table}`");
                if ($old_row_count !== $new_row_count) {
                    $results['errors'][] = sprintf(__('Row count mismatch for %s: expected %d, got %d', 'datamachine-migration'), $new_table, $old_row_count, $new_row_count);
                    $results['success'] = false;
                }

                $results['tables_renamed'][] = [
                    'old' => $old_table,
                    'new' => $new_table,
                    'row_count' => $new_row_count
                ];

                error_log("Data Machine Migration: Renamed table {$old_table} to {$new_table} ({$new_row_count} rows)");

            } catch (\Exception $e) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('Failed to rename %s: %s', 'datamachine-migration'), $old_table, $e->getMessage());
                error_log("Data Machine Migration ERROR: Failed to rename {$old_table}: " . $e->getMessage());
            }
        }

        // Validate foreign key relationships after renames
        if ($results['success']) {
            $validation_result = $this->validate_foreign_keys();
            if (!$validation_result['success']) {
                $results['success'] = false;
                $results['errors'] = array_merge($results['errors'], $validation_result['errors']);
            }
        }

        return $results;
    }

    /**
     * Validate foreign key relationships after table renames
     */
    private function validate_foreign_keys() {
        global $wpdb;

        $results = [
            'success' => true,
            'errors' => []
        ];

        // Check if tables exist with new names
        foreach ($this->table_renames as $old_name => $new_name) {
            $table = $wpdb->prefix . $new_name;
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) !== $table) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('Table %s was not created successfully.', 'datamachine-migration'), $table);
            }
        }

        return $results;
    }

    /**
     * Rollback table renames (if possible)
     */
    public function rollback_tables() {
        global $wpdb;

        $results = [
            'success' => true,
            'tables_rolled_back' => [],
            'errors' => []
        ];

        // Reverse the renames
        foreach (array_reverse($this->table_renames) as $old_name => $new_name) {
            $old_table = $wpdb->prefix . $old_name;
            $new_table = $wpdb->prefix . $new_name;

            try {
                // Check if new table exists
                if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $new_table)) !== $new_table) {
                    $results['errors'][] = sprintf(__('Table %s does not exist, cannot rollback.', 'datamachine-migration'), $new_table);
                    continue;
                }

                // Check if old table already exists
                if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $old_table)) === $old_table) {
                    $results['errors'][] = sprintf(__('Original table %s still exists.', 'datamachine-migration'), $old_table);
                    continue;
                }

                // Execute reverse rename
                $rename_sql = "RENAME TABLE `{$new_table}` TO `{$old_table}`";
                $wpdb->query($rename_sql);

                if ($wpdb->last_error) {
                    throw new \Exception($wpdb->last_error);
                }

                $results['tables_rolled_back'][] = [
                    'from' => $new_table,
                    'to' => $old_table
                ];

                error_log("Data Machine Migration: Rolled back table {$new_table} to {$old_table}");

            } catch (\Exception $e) {
                $results['success'] = false;
                $results['errors'][] = sprintf(__('Failed to rollback %s: %s', 'datamachine-migration'), $new_table, $e->getMessage());
                error_log("Data Machine Migration ERROR: Failed to rollback {$new_table}: " . $e->getMessage());
            }
        }

        return $results;
    }


}