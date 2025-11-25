/**
 * Data Machine Migration Admin JavaScript
 */

(function($) {
    'use strict';

    const DataMachineMigration = {
        init: function() {
            this.bindEvents();
        },

        bindEvents: function() {
            // Database migration
            $('#run-database-migration').on('click', this.runDatabaseMigration.bind(this));

            // Flow structure migration
            $('#run-flow-structure-migration').on('click', this.runFlowStructureMigration.bind(this));

            // Meta migration
            $('#run-meta-migration').on('click', this.runMetaMigration.bind(this));

            // Options migration
            $('#run-options-migration').on('click', this.runOptionsMigration.bind(this));

            // Site options migration
            $('#run-site-options-migration').on('click', this.runSiteOptionsMigration.bind(this));

            // Settings migration
            $('#run-settings-migration').on('click', this.runSettingsMigration.bind(this));

            // Transients migration
            $('#run-transients-migration').on('click', this.runTransientsMigration.bind(this));

            // Post types migration (note: button ID has underscore)
            $('#run-post_types-migration').on('click', this.runPostTypesMigration.bind(this));

            // Block migration
            $('#run-blocks-migration').on('click', this.runBlocksMigration.bind(this));

            // Validation
            $('#run-validation').on('click', this.runValidation.bind(this));
        },

        runDatabaseMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('database', dataMachineMigration.strings.running);
        },

        runFlowStructureMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('flow_structure', dataMachineMigration.strings.running);
        },

        runMetaMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('meta', dataMachineMigration.strings.running);
        },

        runOptionsMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('options', dataMachineMigration.strings.running);
        },

        runSiteOptionsMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('site_options', dataMachineMigration.strings.running);
        },

        runSettingsMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('settings', dataMachineMigration.strings.running);
        },

        runTransientsMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('transients', dataMachineMigration.strings.running);
        },

        runPostTypesMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('post_types', dataMachineMigration.strings.running);
        },

        runBlocksMigration: function(e) {
            e.preventDefault();
            this.runMigrationStep('blocks', dataMachineMigration.strings.running);
        },

        runValidation: function(e) {
            e.preventDefault();
            this.runMigrationStep('validate', 'Running validation...');
        },

        runMigrationStep: function(step, runningMessage) {
            const $button = $(`#run-${step}-migration, #run-${step}`);
            const $progress = $(`#${step}-progress`);
            const $results = $(`#${step}-results`);

            // Show confirmation
            if (!confirm(dataMachineMigration.strings.confirm)) {
                return;
            }

            // Disable button and show loading
            $button.addClass('loading').prop('disabled', true);
            $progress.show();
            $results.hide();

            // Start progress
            this.updateProgress($progress, 10, runningMessage);

            // Make AJAX request
            $.ajax({
                url: dataMachineMigration.ajax_url,
                type: 'POST',
                data: {
                    action: 'data_machine_migration_run',
                    step: step,
                    nonce: dataMachineMigration.nonce
                },
                success: (response) => {
                    this.updateProgress($progress, 100, 'Completed!');

                    if (response.success) {
                        this.showSuccess($results, response.data);
                        // Reload page to update status
                        setTimeout(() => {
                            window.location.reload();
                        }, 2000);
                    } else {
                        this.showError($results, response.data || dataMachineMigration.strings.error);
                    }
                },
                error: (xhr, status, error) => {
                    this.updateProgress($progress, 100, 'Failed!');
                    this.showError($results, dataMachineMigration.strings.error + ': ' + error);
                },
                complete: () => {
                    $button.removeClass('loading').prop('disabled', false);
                }
            });
        },

        updateProgress: function($progress, percentage, message) {
            const $fill = $progress.find('.progress-fill');
            const $text = $progress.find('.progress-text');

            $fill.css('width', percentage + '%');
            $text.text(message);
        },

        showSuccess: function($container, data) {
            let message = '<div class="success-message">' + dataMachineMigration.strings.completed + '</div>';

            if (data) {
                message += '<div class="validation-output">';

                if (data.tables_renamed) {
                    message += 'Tables renamed: ' + data.tables_renamed.length + '\n';
                    data.tables_renamed.forEach(table => {
                        message += '• ' + table.old + ' → ' + table.new + '\n';
                    });
                }

                if (data.post_meta_processed !== undefined) {
                    message += 'Post meta processed: ' + data.post_meta_processed + '\n';
                }

                if (data.user_meta_processed !== undefined) {
                    message += 'User meta processed: ' + data.user_meta_processed + '\n';
                }

                if (data.options_processed !== undefined) {
                    message += 'Options processed: ' + data.options_processed + '\n';
                }

                if (data.posts_processed !== undefined) {
                    message += 'Posts processed: ' + data.posts_processed + '\n';
                    if (data.post_types_migrated) {
                        data.post_types_migrated.forEach(pt => {
                            message += '• ' + pt.old + ' → ' + pt.new + ' (' + pt.count + ' posts)\n';
                        });
                    }
                }

                message += '</div>';
            }

            $container.html(message).show();
        },

        showError: function($container, error) {
            let message = '<div class="error-message">' + error + '</div>';

            if (typeof error === 'object' && error.errors) {
                message += '<div class="validation-output">';
                error.errors.forEach(err => {
                    message += '• ' + err + '\n';
                });
                message += '</div>';
            }

            $container.html(message).show();
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        DataMachineMigration.init();
    });

})(jQuery);