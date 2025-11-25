<?php
/**
 * Settings Migration Handler
 *
 * Migrates data_machine_settings → datamachine_settings WordPress option
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Settings_Migrator {

    /**
     * Run settings migration
     */
    public function migrate_settings() {
        $results = [
            'success' => true,
            'setting_migrated' => false,
            'errors' => []
        ];

        try {
            // Check if old settings option exists
            $old_settings = get_option('data_machine_settings', null);

            if ($old_settings === null) {
                // No old settings to migrate
                error_log("Data Machine Migration: No data_machine_settings option found - nothing to migrate");
                return $results;
            }

            // Check if new settings option already exists
            $new_settings_exists = get_option('datamachine_settings', null);

            if ($new_settings_exists !== null) {
                // New option already exists - update it with old data and delete old
                error_log("Data Machine Migration: datamachine_settings already exists - updating with data_machine_settings data");
                $update_result = update_option('datamachine_settings', $old_settings);

                if ($update_result || get_option('datamachine_settings') === $old_settings) {
                    delete_option('data_machine_settings');
                    $results['setting_migrated'] = true;
                    error_log("Data Machine Migration: Successfully migrated data_machine_settings → datamachine_settings (updated existing)");
                } else {
                    $results['success'] = false;
                    $results['errors'][] = __('Failed to update existing datamachine_settings option', 'datamachine-migration');
                }
            } else {
                // New option doesn't exist - create it
                $add_result = add_option('datamachine_settings', $old_settings, '', 'yes');

                if ($add_result) {
                    delete_option('data_machine_settings');
                    $results['setting_migrated'] = true;
                    error_log("Data Machine Migration: Successfully migrated data_machine_settings → datamachine_settings (created new)");
                } else {
                    $results['success'] = false;
                    $results['errors'][] = __('Failed to create datamachine_settings option', 'datamachine-migration');
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Settings migration error: ' . $e->getMessage();
            error_log("Data Machine Migration ERROR: Settings migration failed: " . $e->getMessage());
        }

        return $results;
    }

    /**
     * Rollback settings migration
     */
    public function rollback_settings() {
        $results = [
            'success' => true,
            'setting_rolled_back' => false,
            'errors' => []
        ];

        try {
            // Check if new settings option exists
            $new_settings = get_option('datamachine_settings', null);

            if ($new_settings === null) {
                // No new settings to rollback
                error_log("Data Machine Migration: No datamachine_settings option found - nothing to rollback");
                return $results;
            }

            // Check if old settings option already exists
            $old_settings_exists = get_option('data_machine_settings', null);

            if ($old_settings_exists !== null) {
                // Old option already exists - update it and delete new
                $update_result = update_option('data_machine_settings', $new_settings);

                if ($update_result || get_option('data_machine_settings') === $new_settings) {
                    delete_option('datamachine_settings');
                    $results['setting_rolled_back'] = true;
                    error_log("Data Machine Migration: Successfully rolled back datamachine_settings → data_machine_settings (updated existing)");
                } else {
                    $results['success'] = false;
                    $results['errors'][] = __('Failed to update existing data_machine_settings option', 'datamachine-migration');
                }
            } else {
                // Old option doesn't exist - create it
                $add_result = add_option('data_machine_settings', $new_settings, '', 'yes');

                if ($add_result) {
                    delete_option('datamachine_settings');
                    $results['setting_rolled_back'] = true;
                    error_log("Data Machine Migration: Successfully rolled back datamachine_settings → data_machine_settings (created old)");
                } else {
                    $results['success'] = false;
                    $results['errors'][] = __('Failed to create data_machine_settings option', 'datamachine-migration');
                }
            }

        } catch (\Exception $e) {
            $results['success'] = false;
            $results['errors'][] = 'Settings rollback error: ' . $e->getMessage();
            error_log("Data Machine Migration ERROR: Settings rollback failed: " . $e->getMessage());
        }

        return $results;
    }
}
