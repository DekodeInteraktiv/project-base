<?php
/**
 * Benchmark: ways to change block markup in a render_block or the_content filter.
 *
 * @package ProjectBase
 */

declare( strict_types = 1 );

namespace ProjectBase\Benchmarks;

use PhpBench\Attributes as Bench;

/**
 * Adds a class and an attribute to every image, using three different techniques.
 *
 * The numbers are per call. A render_block callback runs once per block, so multiply
 * by the number of blocks on a page to get its cost per request.
 */
#[Bench\BeforeMethods( 'set_up' )]
#[Bench\ParamProviders( 'provide_markup' )]
#[Bench\Revs( 1000 )]
#[Bench\Iterations( 10 )]
#[Bench\OutputTimeUnit( 'microseconds', precision: 2 )]
#[Bench\Assert( 'mode(variant.time.avg) < 1 millisecond' )]
#[Bench\Groups( [ 'cpu' ] )]
class Render_Block_Filter_Bench {

	/**
	 * Rendered markup the techniques run on.
	 *
	 * @var string
	 */
	private string $html = '';

	/**
	 * Render the markup, and check that every technique changes it in the same way.
	 *
	 * @param array $params Benchmark parameters.
	 * @return void
	 * @throws \RuntimeException When the techniques disagree.
	 */
	public function set_up( array $params ): void {
		$image     = '<!-- wp:image {"id":1,"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://example.com/photo-1024x683.jpg" alt="A photo" class="wp-image-1"/><figcaption class="wp-element-caption">A caption with a <a href="https://example.com/">link</a>.</figcaption></figure><!-- /wp:image -->';
		$paragraph = '<!-- wp:paragraph --><p>Lorem ipsum dolor sit amet, <strong>consectetur</strong> adipiscing elit, sed do <a href="https://example.com/">eiusmod tempor</a> incididunt ut labore et dolore magna aliqua.</p><!-- /wp:paragraph -->';

		$this->html = \do_blocks( \str_repeat( \str_repeat( $paragraph, $params['paragraphs'] ) . $image, $params['images'] ) );

		$results = [
			$this->with_tag_processor( $this->html ),
			$this->with_preg_replace( $this->html ),
			$this->with_html_document( $this->html ),
		];

		foreach ( $results as $result ) {
			if ( \substr_count( $result, 'class="wp-image-1 has-credit"' ) !== $params['images'] || \substr_count( $result, 'data-credit="Photographer"' ) !== $params['images'] ) {
				throw new \RuntimeException( \esc_html( 'A technique did not produce the expected markup: ' . $result ) );
			}
		}
	}

	/**
	 * Markup sizes: what a render_block_core/image callback gets, and what a the_content callback gets.
	 *
	 * @return \Generator
	 */
	public function provide_markup(): \Generator {
		yield 'image block' => [
			'paragraphs' => 0,
			'images'     => 1,
		];
		yield 'post content' => [
			'paragraphs' => 5,
			'images'     => 4,
		];
	}

	/**
	 * WP_HTML_Tag_Processor.
	 *
	 * @return void
	 */
	public function bench_tag_processor(): void {
		$this->with_tag_processor( $this->html );
	}

	/**
	 * A regular expression.
	 *
	 * @return void
	 */
	public function bench_preg_replace(): void {
		$this->with_preg_replace( $this->html );
	}

	/**
	 * Dom\HTMLDocument, the HTML5 parser in PHP 8.4 and later.
	 *
	 * @return void
	 */
	public function bench_html_document(): void {
		$this->with_html_document( $this->html );
	}

	/**
	 * Change the images with WP_HTML_Tag_Processor.
	 *
	 * @param string $html Block markup.
	 * @return string
	 */
	private function with_tag_processor( string $html ): string {
		$processor = new \WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag( 'img' ) ) {
			$processor->add_class( 'has-credit' );
			$processor->set_attribute( 'data-credit', 'Photographer' );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Change the images with a regular expression.
	 * Only correct while every image has a class attribute and no ">" inside an attribute value.
	 *
	 * @param string $html Block markup.
	 * @return string
	 */
	private function with_preg_replace( string $html ): string {
		return (string) \preg_replace( '/<img([^>]*?)class="([^"]*)"/', '<img$1class="$2 has-credit" data-credit="Photographer"', $html );
	}

	/**
	 * Change the images with Dom\HTMLDocument.
	 *
	 * @param string $html Block markup.
	 * @return string
	 */
	private function with_html_document( string $html ): string {
		$document = \Dom\HTMLDocument::createFromString( '<body>' . $html, LIBXML_NOERROR );

		foreach ( $document->querySelectorAll( 'img' ) as $image ) {
			$image->setAttribute( 'class', $image->getAttribute( 'class' ) . ' has-credit' );
			$image->setAttribute( 'data-credit', 'Photographer' );
		}

		return $document->body->innerHTML;
	}
}
