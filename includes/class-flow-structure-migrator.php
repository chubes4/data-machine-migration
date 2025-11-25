<?php
/**
 * Flow Structure Migrator
 *
 * Flattens flow handler structure from nested to flat format:
 * OLD: handler: { handler_slug: 'twitter', settings: { twitter: {...} } }
 * NEW: handler_slug: 'twitter', handler_config: {...}
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

if (!defined('ABSPATH')) {
    exit;
}

class FlowStructureMigrator {

    /**
     * Migrate all flows to use flat handler structure.
     *
     * @return array Migration results with statistics
     */
    public function migrate() {
        global $wpdb;

        $results = [
            'flows_processed' => 0,
            'flows_migrated' => 0,
            'steps_migrated' => 0,
            'errors' => []
        ];

        // Get all flows
        $flows_table = $wpdb->prefix . 'datamachine_flows';
        $flows = $wpdb->get_results("SELECT flow_id, flow_name, flow_config FROM {$flows_table}", ARRAY_A);

        if (empty($flows)) {
            $results['message'] = 'No flows found to migrate';
            return $results;
        }

        foreach ($flows as $flow) {
            $results['flows_processed']++;

            $flow_id = $flow['flow_id'];
            $flow_config = json_decode($flow['flow_config'], true);

            if (empty($flow_config)) {
                continue;
            }

            $migrated = false;
            $steps_migrated_in_flow = 0;

            foreach ($flow_config as $step_id => &$step) {
                // Check if step has old nested structure
                if (isset($step['handler']['handler_slug'])) {
                    $handler_slug = $step['handler']['handler_slug'];
                    $handler_settings = $step['handler']['settings'][$handler_slug] ?? [];

                    // Flatten structure
                    $step['handler_slug'] = $handler_slug;
                    $step['handler_config'] = $handler_settings;

                    // Preserve enabled flag if it exists
                    if (isset($step['handler']['enabled'])) {
                        $step['enabled'] = $step['handler']['enabled'];
                    }

                    // Remove old nested structure
                    unset($step['handler']);

                    $migrated = true;
                    $steps_migrated_in_flow++;
                    $results['steps_migrated']++;
                }
            }

            // Save migrated flow config
            if ($migrated) {
                $updated = $wpdb->update(
                    $flows_table,
                    ['flow_config' => wp_json_encode($flow_config)],
                    ['flow_id' => $flow_id],
                    ['%s'],
                    ['%d']
                );

                if ($updated === false) {
                    $results['errors'][] = "Failed to update flow {$flow_id}: {$wpdb->last_error}";
                } else {
                    $results['flows_migrated']++;

                    error_log(sprintf(
                        'Flow Structure Migration: Migrated flow %d (%s) - %d steps updated',
                        $flow_id,
                        $flow['flow_name'],
                        $steps_migrated_in_flow
                    ));
                }
            }
        }

        $results['message'] = sprintf(
            'Flow structure migration complete. Processed %d flows, migrated %d flows with %d total steps updated.',
            $results['flows_processed'],
            $results['flows_migrated'],
            $results['steps_migrated']
        );

        error_log('Flow Structure Migration: ' . $results['message']);

        return $results;
    }

    /**
     * Validate migrated flows.
     *
     * @return array Validation results
     */
    public function validate() {
        global $wpdb;

        $results = [
            'valid' => true,
            'flows_checked' => 0,
            'errors' => []
        ];

        // Get all flows
        $flows_table = $wpdb->prefix . 'datamachine_flows';
        $flows = $wpdb->get_results("SELECT flow_id, flow_name, flow_config FROM {$flows_table}", ARRAY_A);

        foreach ($flows as $flow) {
            $results['flows_checked']++;

            $flow_config = json_decode($flow['flow_config'], true);

            if (empty($flow_config)) {
                continue;
            }

            foreach ($flow_config as $step_id => $step) {
                // Check for old nested structure
                if (isset($step['handler']['handler_slug']) || isset($step['handler']['settings'])) {
                    $results['valid'] = false;
                    $results['errors'][] = sprintf(
                        'Flow %d (%s) step %s still has old nested structure',
                        $flow['flow_id'],
                        $flow['flow_name'],
                        $step_id
                    );
                }

                // Check that flat structure exists for non-AI steps
                if (($step['step_type'] ?? '') !== 'ai') {
                    if (!isset($step['handler_slug'])) {
                        $results['valid'] = false;
                        $results['errors'][] = sprintf(
                            'Flow %d (%s) step %s missing handler_slug',
                            $flow['flow_id'],
                            $flow['flow_name'],
                            $step_id
                        );
                    }
                }
            }
        }

        if ($results['valid']) {
            $results['message'] = sprintf(
                'All %d flows validated successfully - flat structure confirmed',
                $results['flows_checked']
            );
        } else {
            $results['message'] = sprintf(
                'Validation failed: %d errors found across %d flows',
                count($results['errors']),
                $results['flows_checked']
            );
        }

        error_log('Flow Structure Validation: ' . $results['message']);

        return $results;
    }
}
