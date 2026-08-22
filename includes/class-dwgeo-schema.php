<?php
/**
 * Schema (JSON-LD) generator.
 *
 * Builds correct Article and FAQPage JSON-LD from a post. Generation is
 * deterministic and dependency-free; the FAQ is derived from question-style
 * H2/H3 headings and the paragraph that follows each one.
 *
 * @package DriveWeb_GEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Produces and (optionally) injects JSON-LD for a post.
 */
class DWGEO_Schema {

	/**
	 * Meta key holding the "inject schema on front-end" flag.
	 */
	const META_ENABLED = '_dwgeo_schema_enabled';

	/**
	 * Register the front-end output hook.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_head', array( $this, 'maybe_output_schema' ), 20 );
	}

	/**
	 * Build the combined @graph JSON-LD for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error Associative array ready for wp_json_encode.
	 */
	public function build( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'dwgeo_no_post', __( 'Post not found.', 'driveweb-geo' ) );
		}

		$graph   = array();
		$graph[] = $this->build_article( $post );

		$faq = $this->build_faqpage( $post );
		if ( null !== $faq ) {
			$graph[] = $faq;
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Build the Article node.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private function build_article( $post ) {
		$permalink = get_permalink( $post );
		$excerpt   = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 40, '' );
		$author    = get_the_author_meta( 'display_name', $post->post_author );

		$node = array(
			'@type'            => 'Article',
			'@id'              => $permalink . '#article',
			'headline'         => wp_strip_all_tags( get_the_title( $post ) ),
			'description'      => wp_strip_all_tags( $excerpt ),
			'datePublished'    => get_post_time( 'c', true, $post ),
			'dateModified'     => get_post_modified_time( 'c', true, $post ),
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => $permalink,
			),
			'author'           => array(
				'@type' => 'Person',
				'name'  => $author ? $author : get_bloginfo( 'name' ),
			),
			'publisher'        => array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
				'url'   => home_url( '/' ),
			),
		);

		// Featured image, when present.
		$thumb_id = get_post_thumbnail_id( $post );
		if ( $thumb_id ) {
			$src = wp_get_attachment_image_src( $thumb_id, 'full' );
			if ( $src ) {
				$node['image'] = array(
					'@type'  => 'ImageObject',
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
				);
			}
		}

		// Publisher logo, when a site icon exists.
		$icon = get_site_icon_url();
		if ( $icon ) {
			$node['publisher']['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $icon,
			);
		}

		return $node;
	}

	/**
	 * Build a FAQPage node from question-style headings, or null when none.
	 *
	 * @param WP_Post $post Post.
	 * @return array|null
	 */
	private function build_faqpage( $post ) {
		$pairs = $this->extract_qa_pairs( $post->post_content );
		if ( empty( $pairs ) ) {
			return null;
		}

		$entities = array();
		foreach ( $pairs as $pair ) {
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $pair['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $pair['a'],
				),
			);
		}

		return array(
			'@type'      => 'FAQPage',
			'@id'        => get_permalink( $post ) . '#faq',
			'mainEntity' => $entities,
		);
	}

	/**
	 * Extract question/answer pairs from content: a question-style H2/H3
	 * heading followed by the next paragraph of text.
	 *
	 * @param string $content Raw post content.
	 * @return array<int,array{q:string,a:string}>
	 */
	public function extract_qa_pairs( $content ) {
		$rendered = apply_filters( 'the_content', $content );
		if ( '' === trim( $rendered ) ) {
			return array();
		}

		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $rendered );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$pairs = array();
		$xpath = new DOMXPath( $doc );
		$nodes = $xpath->query( '//h2 | //h3' );
		if ( ! $nodes ) {
			return array();
		}

		foreach ( $nodes as $heading ) {
			$q = trim( wp_strip_all_tags( $heading->textContent ) );
			if ( '' === $q || ! $this->is_question( $q ) ) {
				continue;
			}

			// Gather sibling text until the next heading.
			$answer = '';
			$node   = $heading->nextSibling;
			while ( $node ) {
				if ( XML_ELEMENT_NODE === $node->nodeType && preg_match( '/^h[1-6]$/i', $node->nodeName ) ) {
					break;
				}
				$text = trim( wp_strip_all_tags( $node->textContent ) );
				if ( '' !== $text ) {
					$answer .= ( '' === $answer ? '' : ' ' ) . $text;
				}
				$node = $node->nextSibling;
			}

			$answer = trim( preg_replace( '/\s+/u', ' ', $answer ) );
			if ( '' !== $answer ) {
				$pairs[] = array(
					'q' => $q,
					'a' => $answer,
				);
			}
		}

		return $pairs;
	}

	/**
	 * Question detection (mirrors the auditor heuristic).
	 *
	 * @param string $text Heading text.
	 * @return bool
	 */
	private function is_question( $text ) {
		if ( false !== mb_strpos( $text, '?' ) ) {
			return true;
		}
		return (bool) preg_match(
			'/^(how|what|why|when|where|who|which|is|are|can|does|do|should|will|como|o que|porque|por que|quando|onde|quem|qual|quais|quanto|quantos|quantas|será|posso|devo)\b/iu',
			$text
		);
	}

	/**
	 * Encode a schema array to a pretty, safe JSON-LD string.
	 *
	 * @param array $schema Schema array.
	 * @return string
	 */
	public function to_json( $schema ) {
		return wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	}

	/**
	 * Output the JSON-LD in <head> when enabled for the singular post.
	 *
	 * @return void
	 */
	public function maybe_output_schema() {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id || ! get_post_meta( $post_id, self::META_ENABLED, true ) ) {
			return;
		}

		$schema = $this->build( $post_id );
		if ( is_wp_error( $schema ) ) {
			return;
		}

		$json = $this->to_json( $schema );
		// The JSON is generated from our own encoder; still guard the closing tag.
		echo "\n<!-- DriveWeb GEO schema -->\n";
		echo '<script type="application/ld+json">' . str_replace( '</', '<\/', $json ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Turn front-end schema injection on/off for a post.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $enabled Enable flag.
	 * @return void
	 */
	public function set_enabled( $post_id, $enabled ) {
		if ( $enabled ) {
			update_post_meta( $post_id, self::META_ENABLED, 1 );
		} else {
			delete_post_meta( $post_id, self::META_ENABLED );
		}
	}
}
