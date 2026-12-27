<?php
/**
 * Benchmark: block rendering of the theme templates and template parts.
 *
 * @package ProjectBase
 */

declare( strict_types = 1 );

namespace ProjectBase\Benchmarks;

use PhpBench\Attributes as Bench;

/**
 * Measures what the theme templates cost to render with every active plugin and filter in place.
 *
 * Covers the blocks only: no WordPress bootstrap, wp_head() or wp_footer(). The object cache
 * is warm, so this is processing time, not database time. Tag a run on main and compare a
 * branch against it to see what a new block, pattern or render_block filter added.
 */
#[Bench\BeforeMethods( 'set_up' )]
#[Bench\AfterMethods( 'tear_down' )]
#[Bench\Revs( 10 )]
#[Bench\Iterations( 10 )]
#[Bench\OutputTimeUnit( 'milliseconds', precision: 2 )]
#[Bench\Groups( [ 'cpu' ] )]
class Template_Render_Bench {

	private const POSTS = 10;

	/**
	 * Create the posts, run the main query and resolve the template.
	 *
	 * @param array $params Benchmark parameters.
	 * @return void
	 * @throws \RuntimeException When the template does not show the expected text.
	 */
	public function set_up( array $params ): void {
		global $wpdb, $wp_query, $_wp_current_template_content, $_wp_current_template_id;

		// Rendering writes to the database, e.g. the navigation block creates a fallback menu.
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		for ( $i = 0; $i < self::POSTS; $i++ ) {
			$post_id  = \wp_insert_post(
				[
					'post_title'   => "Benchmark post $i",
					'post_name'    => "benchmark-post-$i",
					'post_status'  => 'publish',
					'post_date'    => \gmdate( 'Y-m-d H:i:s', \time() - $i * HOUR_IN_SECONDS ),
					'post_excerpt' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.',
					'post_content' => \str_repeat(
						'<!-- wp:heading --><h2 class="wp-block-heading">Benchmark heading</h2><!-- /wp:heading -->
						<!-- wp:paragraph --><p>Lorem ipsum dolor sit amet, <a href="https://example.com/">consectetur</a> adipiscing elit.</p><!-- /wp:paragraph -->
						<!-- wp:columns --><div class="wp-block-columns">
						<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Sed do eiusmod tempor.</p><!-- /wp:paragraph --></div><!-- /wp:column -->
						<!-- wp:column --><div class="wp-block-column"><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.com/">Read more</a></div><!-- /wp:button --></div><!-- /wp:buttons --></div><!-- /wp:column -->
						</div><!-- /wp:columns -->',
						8
					),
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

		$wp_query->query( $params['query'] ?? [] );

		if ( isset( $params['template'] ) ) {
			$template                     = \get_block_template( \get_stylesheet() . '//' . $params['template'] );
			$_wp_current_template_content = $template->content;
			$_wp_current_template_id      = $template->id;

			if ( ! \str_contains( \get_the_block_template_html(), $params['expect'] ) ) {
				throw new \RuntimeException( \esc_html( "The {$params['template']} template did not render \"{$params['expect']}\"." ) );
			}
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
	 * Templates, the main query each is rendered for, and a text the output must contain.
	 *
	 * @return \Generator
	 */
	public function provide_templates(): \Generator {
		yield 'index' => [
			'template' => 'index',
			'query'    => [ 'post_type' => 'post' ],
			'expect'   => 'Benchmark post 0',
		];
		yield 'singular' => [
			'template' => 'singular',
			'query'    => [ 'name' => 'benchmark-post-0' ],
			'expect'   => 'Benchmark heading',
		];
	}

	/**
	 * Template parts.
	 *
	 * @return \Generator
	 */
	public function provide_template_parts(): \Generator {
		yield 'header' => [ 'slug' => 'header' ];
		yield 'footer' => [ 'slug' => 'footer' ];
	}

	/**
	 * A whole template, as the template canvas renders it.
	 *
	 * @return void
	 */
	#[Bench\ParamProviders( 'provide_templates' )]
	public function bench_template(): void {
		\get_the_block_template_html();
	}

	/**
	 * One template part, to see where the time in a template goes.
	 *
	 * @param array $params Benchmark parameters.
	 * @return void
	 */
	#[Bench\ParamProviders( 'provide_template_parts' )]
	public function bench_template_part( array $params ): void {
		\do_blocks( '<!-- wp:template-part {"slug":"' . $params['slug'] . '"} /-->' );
	}
}
