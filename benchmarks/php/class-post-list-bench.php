<?php
/**
 * Benchmark: a dynamic block that lists posts.
 *
 * @package ProjectBase
 */

declare( strict_types = 1 );

namespace ProjectBase\Benchmarks;

use PhpBench\Attributes as Bench;

/**
 * Measures a post list on a cold object cache, where the database queries are what you pay for.
 *
 * Every subject flushes the object cache first, so each revolution queries the database the
 * way an uncached request does. Database timings move by 10-15% between identical runs:
 * only trust differences well above that.
 */
#[Bench\BeforeMethods( 'set_up' )]
#[Bench\AfterMethods( 'tear_down' )]
#[Bench\ParamProviders( 'provide_post_counts' )]
#[Bench\Revs( 20 )]
#[Bench\Iterations( 10 )]
#[Bench\OutputTimeUnit( 'milliseconds', precision: 2 )]
#[Bench\Groups( [ 'db' ] )]
class Post_List_Bench {

	/**
	 * Term ID of the category the posts are in.
	 *
	 * @var int
	 */
	private int $category = 0;

	/**
	 * Create the posts, each with a featured image.
	 *
	 * @param array $params Benchmark parameters.
	 * @return void
	 */
	public function set_up( array $params ): void {
		global $wpdb;

		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->category = \wp_insert_term( 'Benchmark', 'category' )['term_id'];

		for ( $i = 0; $i < $params['posts']; $i++ ) {
			$post_id  = \wp_insert_post(
				[
					'post_title'    => "Benchmark post $i",
					'post_status'   => 'publish',
					'post_category' => [ $this->category ],
				]
			);
			$image_id = \wp_insert_attachment( [ 'post_mime_type' => 'image/jpeg' ], "benchmark-$i.jpg", $post_id );
			\wp_update_attachment_metadata(
				$image_id,
				[
					'width'  => 1600,
					'height' => 1067,
					'file'   => "benchmark-$i.jpg",
					'sizes'  => [],
				]
			);
			\set_post_thumbnail( $post_id, $image_id );
		}
	}

	/**
	 * Discard everything the benchmark wrote.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		global $wpdb;

		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Number of posts in the list.
	 *
	 * @return \Generator
	 */
	public function provide_post_counts(): \Generator {
		yield '6 posts' => [ 'posts' => 6 ];
		yield '24 posts' => [ 'posts' => 24 ];
	}

	/**
	 * A registered dynamic block, end to end. Replace the block with your own.
	 *
	 * @param array $params Benchmark parameters.
	 * @return void
	 */
	public function bench_block( array $params ): void {
		\wp_cache_flush();

		\render_block(
			[
				'blockName'    => 'core/latest-posts',
				'attrs'        => [
					'postsToShow'          => $params['posts'],
					'categories'           => [ [ 'id' => $this->category ] ],
					'displayFeaturedImage' => true,
				],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);
	}

	/**
	 * A hand-written loop that leaves each featured image to be loaded on its own.
	 *
	 * @param array $params Benchmark parameters.
	 * @return void
	 */
	public function bench_loop( array $params ): void {
		\wp_cache_flush();

		$this->render_items( $this->query( $params['posts'] ) );
	}

	/**
	 * The same loop, with the featured images loaded in one go first.
	 *
	 * @param array $params Benchmark parameters.
	 * @return void
	 */
	public function bench_loop_primed( array $params ): void {
		\wp_cache_flush();

		$query = $this->query( $params['posts'] );
		\update_post_thumbnail_cache( $query );
		$this->render_items( $query );
	}

	/**
	 * Query the posts.
	 *
	 * @param int $posts Number of posts.
	 * @return \WP_Query
	 * @throws \RuntimeException When the query does not find the posts.
	 */
	private function query( int $posts ): \WP_Query {
		$query = new \WP_Query(
			[
				'post_type'           => 'post',
				'posts_per_page'      => $posts,
				'cat'                 => $this->category,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			]
		);

		if ( $query->post_count !== $posts ) {
			throw new \RuntimeException( \esc_html( "Expected $posts posts, found {$query->post_count}." ) );
		}

		return $query;
	}

	/**
	 * Render the posts as teasers.
	 *
	 * @param \WP_Query $query Query with the posts.
	 * @return string
	 */
	private function render_items( \WP_Query $query ): string {
		$items = '';

		foreach ( $query->posts as $post ) {
			$items .= \sprintf(
				'<li><a href="%s">%s%s</a></li>',
				\esc_url( \get_permalink( $post ) ),
				\get_the_post_thumbnail( $post, 'medium' ),
				\esc_html( \get_the_title( $post ) )
			);
		}

		return '<ul>' . $items . '</ul>';
	}
}
