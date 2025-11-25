<?php
/**
 * Admin Interface for Data Machine Migration
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Admin_Interface {

    public function __construct() {
        add_action('admin_menu', [$this, 'add_migration_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('wp_ajax_data_machine_migration_run', [$this, 'handle_migration_ajax']);
    }

    /**
     * Add migration menu under Tools
     */
    public function add_migration_menu() {
        add_management_page(
            __('Data Machine Migration', 'datamachine-migration'),
            __('Data Machine Migration', 'datamachine-migration'),
            'manage_options',
            'datamachine-migration',
            [$this, 'render_migration_page']
        );
    }

    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_scripts($hook) {
        if ($hook !== 'tools_page_datamachine-migration') {
            return;
        }

        wp_enqueue_style(
            'datamachine-migration-admin',
            DATAMACHINE_MIGRATION_URL . 'assets/css/admin.css',
            [],
            filemtime(DATAMACHINE_MIGRATION_PATH . 'assets/css/admin.css')
        );

        wp_enqueue_script(
            'datamachine-migration-admin',
            DATAMACHINE_MIGRATION_URL . 'assets/js/admin.js',
            ['jquery'],
            filemtime(DATAMACHINE_MIGRATION_PATH . 'assets/js/admin.js'),
            true
        );

        wp_localize_script('datamachine-migration-admin', 'dataMachineMigration', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('data_machine_migration_nonce'),
            'strings' => [
                'running' => __('Running migration...', 'datamachine-migration'),
                'completed' => __('Migration completed successfully!', 'datamachine-migration'),
                'error' => __('Migration failed. Check logs for details.', 'datamachine-migration'),
                'confirm' => __('Are you sure you want to run this migration step? This action cannot be undone.', 'datamachine-migration'),
            ]
        ]);
    }

    /**
     * Render the migration page
     */
    public function render_migration_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        $migration_status = get_option('data_machine_migration_status', []);
        $current_step = isset($_GET['step']) ? sanitize_text_field($_GET['step']) : 'overview';

        ?>
        <div class="wrap">
            <h1><?php _e('Data Machine Migration', 'datamachine-migration'); ?></h1>

            <div class="datamachine-migration-container">
                <div class="datamachine-migration-sidebar">
                    <ul class="datamachine-migration-steps">
                        <li class="<?php echo $current_step === 'overview' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=overview'); ?>">
                                <?php _e('Migration Overview', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'database' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=database'); ?>">
                                <?php _e('Database Tables', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'flow_structure' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=flow_structure'); ?>">
                                <?php _e('Flow Structure', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'meta' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=meta'); ?>">
                                <?php _e('Meta Keys', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'options' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=options'); ?>">
                                <?php _e('Options', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'site_options' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=site_options'); ?>">
                                <?php _e('Site Options', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'settings' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=settings'); ?>">
                                <?php _e('Settings', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'transients' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=transients'); ?>">
                                <?php _e('Transients', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'post_types' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=post_types'); ?>">
                                <?php _e('Post Types', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'blocks' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=blocks'); ?>">
                                <?php _e('Block Content', 'datamachine-migration'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_step === 'validate' ? 'active' : ''; ?>">
                            <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=validate'); ?>">
                                <?php _e('Validation', 'datamachine-migration'); ?>
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="datamachine-migration-content">
                    <?php $this->render_step_content($current_step, $migration_status); ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render content for current step
     */
    private function render_step_content($step, $status) {
        switch ($step) {
            case 'overview':
                $this->render_overview($status);
                break;
            case 'database':
                $this->render_database_step($status);
                break;
            case 'flow_structure':
                $this->render_flow_structure_step($status);
                break;
            case 'meta':
                $this->render_meta_step($status);
                break;
            case 'options':
                $this->render_options_step($status);
                break;
            case 'site_options':
                $this->render_site_options_step($status);
                break;
            case 'settings':
                $this->render_settings_step($status);
                break;
            case 'transients':
                $this->render_transients_step($status);
                break;
            case 'post_types':
                $this->render_post_types_step($status);
                break;
            case 'blocks':
                $this->render_blocks_step($status);
                break;
            case 'validate':
                $this->render_validation_step($status);
                break;
            default:
                $this->render_overview($status);
        }
    }

    /**
     * Render overview step
     */
    private function render_overview($status) {
        $completed_steps = isset($status['steps_completed']) ? $status['steps_completed'] : [];
        $is_completed = isset($status['migration_completed']) && $status['migration_completed'];

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Migration Overview', 'datamachine-migration'); ?></h2>

            <div class="datamachine-migration-status">
                <div class="status-indicator <?php echo $is_completed ? 'completed' : 'pending'; ?>">
                    <?php echo $is_completed ? __('Migration Completed', 'datamachine-migration') : __('Migration Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <div class="migration-progress">
                <h3><?php _e('Migration Steps', 'datamachine-migration'); ?></h3>
                <ul class="migration-steps-list">
                    <li class="<?php echo in_array('database', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Database Tables', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('database', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('flow_structure', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Flow Structure', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('flow_structure', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('meta', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Meta Keys', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('meta', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('options', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Options', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('options', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('site_options', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Site Options', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('site_options', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('settings', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Settings Migration', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('settings', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('transients', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Transients', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('transients', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('post_types', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Post Types', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('post_types', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('blocks', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Block Content', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('blocks', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                    <li class="<?php echo in_array('validation', $completed_steps) ? 'completed' : 'pending'; ?>">
                        <span class="step-name"><?php _e('Validation', 'datamachine-migration'); ?></span>
                        <span class="step-status"><?php echo in_array('validation', $completed_steps) ? '✓' : '○'; ?></span>
                    </li>
                </ul>
            </div>

            <div class="migration-actions">
                <p><?php _e('Run migration steps in order. Each step will validate before proceeding.', 'datamachine-migration'); ?></p>

                <?php if (!$is_completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=database'); ?>" class="button button-primary">
                        <?php _e('Start Migration', 'datamachine-migration'); ?>
                    </a>
                <?php else: ?>
                    <div class="notice notice-success">
                        <p><?php _e('Migration completed successfully! You can now safely remove this plugin.', 'datamachine-migration'); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render database migration step
     */
    private function render_database_step($status) {
        $completed = in_array('database', $status['steps_completed'] ?? []);

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Database Table Migration', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Rename database tables from dm_ to datamachine_ prefixes.', 'datamachine-migration'); ?></p>
                <ul>
                    <li><code>wp_dm_pipelines</code> → <code>wp_datamachine_pipelines</code></li>
                    <li><code>wp_dm_flows</code> → <code>wp_datamachine_flows</code></li>
                    <li><code>wp_dm_jobs</code> → <code>wp_datamachine_jobs</code></li>
                    <li><code>wp_dm_processed_items</code> → <code>wp_datamachine_processed_items</code></li>
                </ul>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <?php if (!$completed): ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-database-migration">
                        <?php _e('Run Database Migration', 'datamachine-migration'); ?>
                    </button>
                    <div id="database-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating tables...', 'datamachine-migration'); ?></div>
                    </div>
                </div>
            <?php else: ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-database-migration">
                        <?php _e('Run Database Migration Again', 'datamachine-migration'); ?>
                    </button>
                    <p class="description"><?php _e('This step has been completed. You can run it again if needed.', 'datamachine-migration'); ?></p>
                    <div id="database-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating tables...', 'datamachine-migration'); ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=overview'); ?>" class="button">
                    <?php _e('← Back to Overview', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=flow_structure'); ?>" class="button button-primary">
                        <?php _e('Next: Flow Structure →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render flow structure migration step
     */
    private function render_flow_structure_step($status) {
        $completed = in_array('flow_structure', $status['steps_completed'] ?? []);

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Flow Structure Migration', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Flatten flow handler configuration from nested to flat structure.', 'datamachine-migration'); ?></p>
                <div class="structure-comparison">
                    <div class="old-structure">
                        <h4><?php _e('OLD Nested Structure:', 'datamachine-migration'); ?></h4>
                        <pre><code>{
  "handler": {
    "handler_slug": "twitter",
    "settings": {
      "twitter": {...}
    }
  }
}</code></pre>
                    </div>
                    <div class="new-structure">
                        <h4><?php _e('NEW Flat Structure:', 'datamachine-migration'); ?></h4>
                        <pre><code>{
  "handler_slug": "twitter",
  "handler_config": {...}
}</code></pre>
                    </div>
                </div>
                <p><?php _e('This step must run before database table migration and transforms existing flow configurations to the new flat format.', 'datamachine-migration'); ?></p>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <?php if (!$completed): ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-flow-structure-migration">
                        <?php _e('Run Flow Structure Migration', 'datamachine-migration'); ?>
                    </button>
                    <div id="flow-structure-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating flow structures...', 'datamachine-migration'); ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=database'); ?>" class="button">
                    <?php _e('← Back: Database', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=meta'); ?>" class="button button-primary">
                        <?php _e('Next: Meta Keys →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render meta migration step
     */
    private function render_meta_step($status) {
        $completed = in_array('meta', $status['steps_completed'] ?? []);

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Meta Keys Migration', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Update post meta and user meta keys from dm_ to datamachine_ prefixes.', 'datamachine-migration'); ?></p>
                <p><?php _e('This process handles serialized data and processes records in batches to avoid timeouts.', 'datamachine-migration'); ?></p>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <?php if (!$completed): ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-meta-migration">
                        <?php _e('Run Meta Migration', 'datamachine-migration'); ?>
                    </button>
                    <div id="meta-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating meta keys...', 'datamachine-migration'); ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=flow_structure'); ?>" class="button">
                    <?php _e('← Back: Flow Structure', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=options'); ?>" class="button button-primary">
                        <?php _e('Next: Options →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render options migration step
     */
    private function render_options_step($status) {
        $completed = in_array('options', $status['steps_completed'] ?? []);

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Options Migration', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Update WordPress options containing dm_ prefixes or serialized data with old prefixes.', 'datamachine-migration'); ?></p>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <?php if (!$completed): ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-options-migration">
                        <?php _e('Run Options Migration', 'datamachine-migration'); ?>
                    </button>
                    <div id="options-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating options...', 'datamachine-migration'); ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=meta'); ?>" class="button">
                    <?php _e('← Back: Meta Keys', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=settings'); ?>" class="button button-primary">
                        <?php _e('Next: Settings →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render site options migration step
     */
    private function render_site_options_step($status) {
        $completed = in_array('site_options', $status['steps_completed'] ?? []);

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Site Options Migration', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Update WordPress site options (wp_sitemeta) containing dm_ prefixes. Critical for multisite installations where AI provider API keys are stored.', 'datamachine-migration'); ?></p>
                <?php if (!is_multisite()): ?>
                    <div class="notice notice-info">
                        <p><?php _e('This step is only applicable for multisite installations.', 'datamachine-migration'); ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <?php if (!$completed && is_multisite()): ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-site-options-migration">
                        <?php _e('Run Site Options Migration', 'datamachine-migration'); ?>
                    </button>
                    <div id="site-options-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating site options...', 'datamachine-migration'); ?></div>
                    </div>
                </div>
            <?php elseif (!is_multisite()): ?>
                <div class="step-actions">
                    <p><?php _e('Skipping site options migration - not a multisite installation.', 'datamachine-migration'); ?></p>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=settings'); ?>" class="button button-primary">
                        <?php _e('Continue to Settings →', 'datamachine-migration'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=options'); ?>" class="button">
                    <?php _e('← Back: Options', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed || !is_multisite()): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=settings'); ?>" class="button button-primary">
                        <?php _e('Next: Settings →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render settings migration step
     */
    private function render_settings_step($status) {
        $completed = in_array('settings', $status['steps_completed'] ?? []);
        ?>
        <div class="wrap">
            <h1><?php _e('Step 4: Settings Migration', 'datamachine-migration'); ?></h1>

            <?php if ($completed): ?>
                <div class="notice notice-success">
                    <p><?php _e('✓ Settings migration completed successfully.', 'datamachine-migration'); ?></p>
                </div>
            <?php endif; ?>

            <div class="migration-step-content">
                <h2><?php _e('Data Machine Settings Option', 'datamachine-migration'); ?></h2>
                <p><?php _e('Migrate the data_machine_settings WordPress option to datamachine_settings.', 'datamachine-migration'); ?></p>

                <p><?php _e('This step will:', 'datamachine-migration'); ?></p>
                <ul>
                    <li><?php _e('Copy data_machine_settings → datamachine_settings', 'datamachine-migration'); ?></li>
                    <li><?php _e('Preserve all existing settings data', 'datamachine-migration'); ?></li>
                    <li><?php _e('Remove the old data_machine_settings option', 'datamachine-migration'); ?></li>
                </ul>

                <?php if (!$completed): ?>
                    <button type="button" class="button button-primary" id="run-settings-migration">
                        <?php _e('Run Settings Migration', 'datamachine-migration'); ?>
                    </button>
                    <div id="settings-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating settings...', 'datamachine-migration'); ?></div>
                    </div>
                    <div id="settings-results" class="migration-results" style="display: none;"></div>
                <?php else: ?>
                    <p class="description"><?php _e('Settings migration has been completed.', 'datamachine-migration'); ?></p>
                <?php endif; ?>
            </div>

            <div class="migration-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=options'); ?>" class="button">
                    <?php _e('← Previous: Options', 'datamachine-migration'); ?>
                </a>
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=transients'); ?>" class="button button-primary">
                    <?php _e('Next: Transients →', 'datamachine-migration'); ?>
                </a>
            </div>
        </div>
        <?php
    }

    /**
     * Render transients migration step
     */
    private function render_transients_step($status) {
        $completed = in_array('transients', $status['steps_completed'] ?? []);

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Transients Migration', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Update WordPress transients from dm_ to datamachine_ prefixes.', 'datamachine-migration'); ?></p>
                <ul>
                    <li><code>dm_multisite_site_context</code> → <code>datamachine_multisite_site_context</code></li>
                </ul>
                <p><?php _e('This step handles extension-specific transients that need migration.', 'datamachine-migration'); ?></p>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <?php if (!$completed): ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-transients-migration">
                        <?php _e('Run Transients Migration', 'datamachine-migration'); ?>
                    </button>
                    <div id="transients-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating transients...', 'datamachine-migration'); ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=settings'); ?>" class="button">
                    <?php _e('← Back: Settings', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=post_types'); ?>" class="button button-primary">
                        <?php _e('Next: Post Types →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render post types migration step
     */
    private function render_post_types_step($status) {
        $completed = in_array('post_types', $status['steps_completed'] ?? []);

        // Get post type counts
        $migrator = new Post_Type_Migrator();
        $counts = $migrator->get_migration_counts();
        $mappings = $migrator->get_post_type_mappings();

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Post Type Migration', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Update custom post types from dm_ to datamachine_ prefixes in the wp_posts table.', 'datamachine-migration'); ?></p>
                <ul>
                    <?php foreach ($mappings as $old_type => $new_type): ?>
                        <li>
                            <code><?php echo esc_html($old_type); ?></code> → <code><?php echo esc_html($new_type); ?></code>
                            <?php if (isset($counts[$old_type])): ?>
                                <span class="count">(<?php echo number_format($counts[$old_type]); ?> posts)</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <?php if (!$completed): ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-post_types-migration">
                        <?php _e('Run Post Type Migration', 'datamachine-migration'); ?>
                    </button>
                    <div id="post_types-progress" class="migration-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%"></div>
                        </div>
                        <div class="progress-text"><?php _e('Migrating post types...', 'datamachine-migration'); ?></div>
                    </div>
                    <div id="post_types-results" class="migration-results" style="display: none;"></div>
                </div>
            <?php endif; ?>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=transients'); ?>" class="button">
                    <?php _e('← Back: Transients', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=blocks'); ?>" class="button button-primary">
                        <?php _e('Next: Block Content →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render blocks migration step
     */
    private function render_blocks_step($status) {
        $completed = in_array('blocks', $status['steps_completed'] ?? []);

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Block Content Migration', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Update Gutenberg block references in post content and reusable blocks.', 'datamachine-migration'); ?></p>
                <p><?php _e('This ensures existing posts with Data Machine blocks continue to work after the block names are changed.', 'datamachine-migration'); ?></p>
                <ul>
                    <li><code>dm-events/event-details</code> → <code>datamachine-events/event-details</code></li>
                    <li><code>dm-events/calendar</code> → <code>datamachine-events/calendar</code></li>
                    <li><code>dm-recipes/recipe-schema</code> → <code>datamachine-recipes/recipe-schema</code></li>
                </ul>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

             <div class="step-actions">
                 <button type="button" class="button button-primary" id="run-blocks-migration">
                     <?php echo $completed ? __('Run Block Content Migration Again', 'datamachine-migration') : __('Run Block Content Migration', 'datamachine-migration'); ?>
                 </button>
                 <?php if ($completed): ?>
                     <p class="description"><?php _e('This step has been completed. You can run it again if needed.', 'datamachine-migration'); ?></p>
                 <?php endif; ?>
                 <div id="blocks-progress" class="migration-progress" style="display: none;">
                     <div class="progress-bar">
                         <div class="progress-fill" style="width: 0%"></div>
                     </div>
                     <div class="progress-text"><?php _e('Migrating block content...', 'datamachine-migration'); ?></div>
                 </div>
             </div>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=post_types'); ?>" class="button">
                    <?php _e('← Back: Post Types', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=validate'); ?>" class="button button-primary">
                        <?php _e('Next: Validation →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render validation step
     */
    private function render_validation_step($status) {
        $completed = in_array('validation', $status['steps_completed'] ?? []);

        ?>
        <div class="datamachine-migration-step">
            <h2><?php _e('Migration Validation', 'datamachine-migration'); ?></h2>

            <div class="step-description">
                <p><?php _e('Validate that all migrations completed successfully and data integrity is maintained.', 'datamachine-migration'); ?></p>
            </div>

            <div class="step-status">
                <div class="status-indicator <?php echo $completed ? 'completed' : 'pending'; ?>">
                    <?php echo $completed ? __('Completed', 'datamachine-migration') : __('Pending', 'datamachine-migration'); ?>
                </div>
            </div>

            <?php if (!$completed): ?>
                <div class="step-actions">
                    <button type="button" class="button button-primary" id="run-validation">
                        <?php _e('Run Validation', 'datamachine-migration'); ?>
                    </button>
                    <div id="validation-results" class="validation-results" style="display: none;">
                        <div class="validation-output"></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="step-navigation">
                <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=blocks'); ?>" class="button">
                    <?php _e('← Back: Block Content', 'datamachine-migration'); ?>
                </a>
                <?php if ($completed): ?>
                    <a href="<?php echo admin_url('tools.php?page=datamachine-migration&step=overview'); ?>" class="button button-primary">
                        <?php _e('Finish Migration →', 'datamachine-migration'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Handle AJAX migration requests
     */
    public function handle_migration_ajax() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'data_machine_migration_nonce')) {
            wp_send_json_error(['message' => __('Security check failed.', 'datamachine-migration')]);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'datamachine-migration')]);
        }

        $step = sanitize_text_field($_POST['step'] ?? '');

        try {
            switch ($step) {
                case 'database':
                    $migrator = new Database_Migrator();
                    $result = $migrator->migrate_tables();
                    break;
                case 'flow_structure':
                    $migrator = new FlowStructureMigrator();
                    $result = $migrator->migrate();
                    break;
                case 'meta':
                    $migrator = new Meta_Migrator();
                    $result = $migrator->migrate_meta_keys();
                    break;
                case 'options':
                    $migrator = new Options_Migrator();
                    $result = $migrator->migrate_options();
                    break;
                case 'settings':
                    $migrator = new Settings_Migrator();
                    $result = $migrator->migrate_settings();
                    break;
                case 'transients':
                    $migrator = new Transient_Migrator();
                    $result = $migrator->migrate_transients();
                    break;
                case 'post_types':
                    $migrator = new Post_Type_Migrator();
                    $result = $migrator->migrate_post_types();
                    break;
                case 'blocks':
                    $migrator = new Block_Migrator();
                    $result = $migrator->migrate_block_content();
                    break;
                case 'site_options':
                    $migrator = new Site_Options_Migrator();
                    $result = $migrator->migrate_site_options();
                    break;
                case 'validate':
                    $validator = new Validation();
                    $result = $validator->validate_migration();
                    break;
                default:
                    wp_send_json_error(['message' => __('Invalid migration step.', 'datamachine-migration')]);
                    return;
            }

            // Update migration status
            $status = get_option('data_machine_migration_status', []);
            $status['steps_completed'] = array_unique(array_merge($status['steps_completed'] ?? [], [$step]));

            if ($step === 'validate' && $result['success']) {
                $status['migration_completed'] = true;
                $status['completed_at'] = current_time('mysql');
            }

            update_option('data_machine_migration_status', $status);

            wp_send_json_success($result);

        } catch (\Exception $e) {
            wp_send_json_error([
                'message' => __('Migration failed: ', 'datamachine-migration') . $e->getMessage()
            ]);
        }
    }
}