<?php
/**
 * Post Type Migration Handler
 *
 * Migrates custom post types from dm_ to datamachine_ prefixes in wp_posts table.
 *
 * @package DataMachineMigration
 */

namespace DataMachineMigration;

class Post_Type_Migrator {

	private $batch_size = 100;

	/**
	 * Known post type mappings for Data Machine ecosystem
	 */
	private $post_type_mappings = [
		'dm_events' => 'datamachine_events',
	];

	/**
	 * Run post type migration
	 */
	public function migrate_post_types() {
		$results = [
			'success'           => true,
			'post_types_migrated' => [],
			'posts_processed'   => 0,
			'errors'            => []
		];

		try {
			foreach ( $this->post_type_mappings as $old_type => $new_type ) {
				$migration_result = $this->migrate_post_type( $old_type, $new_type );

				if ( $migration_result['success'] ) {
					$results['post_types_migrated'][] = [
						'old' => $old_type,
						'new' => $new_type,
						'count' => $migration_result['count']
					];
					$results['posts_processed'] += $migration_result['count'];
				} else {
					$results['success'] = false;
					$results['errors'] = array_merge( $results['errors'], $migration_result['errors'] );
				}
			}

		} catch ( \Exception $e ) {
			$results['success'] = false;
			$results['errors'][] = $e->getMessage();
			error_log( "Data Machine Migration ERROR: Post type migration failed: " . $e->getMessage() );
		}

		return $results;
	}

	/**
	 * Migrate a single post type
	 */
	private function migrate_post_type( $old_type, $new_type ) {
		global $wpdb;

		$results = [
			'success' => true,
			'count'   => 0,
			'errors'  => []
		];

		try {
			// Get count of posts to migrate
			$count = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s",
				$old_type
			) );

			if ( $count === null ) {
				throw new \Exception( sprintf( __( 'Failed to count posts for post type: %s', 'datamachine-migration' ), $old_type ) );
			}

			if ( $count == 0 ) {
				error_log( "Data Machine Migration: No posts found for post type '{$old_type}'" );
				return $results;
			}

			// Update post type in batches
			$offset = 0;
			$has_more = true;
			$total_updated = 0;

			while ( $has_more ) {
				// Get batch of post IDs
				$post_ids = $wpdb->get_col( $wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					 WHERE post_type = %s
					 LIMIT %d OFFSET %d",
					$old_type, $this->batch_size, $offset
				) );

				if ( empty( $post_ids ) ) {
					$has_more = false;
					break;
				}

				// Update post types for this batch
				$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
				$updated = $wpdb->query( $wpdb->prepare(
					"UPDATE {$wpdb->posts}
					 SET post_type = %s
					 WHERE ID IN ($placeholders)",
					array_merge( [ $new_type ], $post_ids )
				) );

				if ( $updated === false ) {
					$results['errors'][] = sprintf(
						__( 'Failed to update post types for batch at offset %d', 'datamachine-migration' ),
						$offset
					);
					$results['success'] = false;
					break;
				} else {
					$total_updated += $updated;
				}

				$offset += $this->batch_size;

				// Safety limit
				if ( $offset > 100000 ) {
					$results['errors'][] = __( 'Safety limit reached during post type migration', 'datamachine-migration' );
					$results['success'] = false;
					break;
				}
			}

			$results['count'] = $total_updated;

			// Verify migration
			$remaining = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s",
				$old_type
			) );

			if ( $remaining > 0 ) {
				$results['errors'][] = sprintf(
					__( 'Post type migration incomplete: %d posts still have old type "%s"', 'datamachine-migration' ),
					$remaining,
					$old_type
				);
				$results['success'] = false;
			}

			error_log( "Data Machine Migration: Post type '{$old_type}' → '{$new_type}': {$total_updated} posts migrated" );

		} catch ( \Exception $e ) {
			$results['success'] = false;
			$results['errors'][] = 'Post type migration error: ' . $e->getMessage();
			error_log( "Data Machine Migration ERROR: Failed to migrate post type '{$old_type}': " . $e->getMessage() );
		}

		return $results;
	}

	/**
	 * Rollback post type changes
	 */
	public function rollback_post_types() {
		global $wpdb;

		$results = [
			'success'             => true,
			'post_types_rolled_back' => [],
			'posts_processed'     => 0,
			'errors'              => []
		];

		try {
			// Reverse the mappings for rollback
			foreach ( $this->post_type_mappings as $old_type => $new_type ) {
				$rollback_result = $this->migrate_post_type( $new_type, $old_type );

				if ( $rollback_result['success'] ) {
					$results['post_types_rolled_back'][] = [
						'from' => $new_type,
						'to'   => $old_type,
						'count' => $rollback_result['count']
					];
					$results['posts_processed'] += $rollback_result['count'];
				} else {
					$results['success'] = false;
					$results['errors'] = array_merge( $results['errors'], $rollback_result['errors'] );
				}
			}

		} catch ( \Exception $e ) {
			$results['success'] = false;
			$results['errors'][] = $e->getMessage();
			error_log( "Data Machine Migration ERROR: Post type rollback failed: " . $e->getMessage() );
		}

		error_log( "Data Machine Migration: Post type rollback completed: {$results['posts_processed']} posts rolled back" );
		return $results;
	}

	/**
	 * Get list of post types that will be migrated
	 */
	public function get_post_type_mappings() {
		return $this->post_type_mappings;
	}

	/**
	 * Get count of posts for each post type that will be migrated
	 */
	public function get_migration_counts() {
		global $wpdb;

		$counts = [];

		foreach ( $this->post_type_mappings as $old_type => $new_type ) {
			$count = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s",
				$old_type
			) );

			$counts[ $old_type ] = $count !== null ? (int) $count : 0;
		}

		return $counts;
	}

}
