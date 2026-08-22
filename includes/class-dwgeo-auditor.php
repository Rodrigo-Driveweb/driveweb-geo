<?php
/**
 * GEO-readiness auditor.
 *
 * Scores a post/page against evidence-based Generative Engine Optimization
 * signals. The signals here are the ones with published correlation to being
 * cited by AI answer engines (answer-first structure, valid schema, freshness,
 * server-rendered content, FAQ blocks, sourced statistics) — NOT hype metrics.
 *
 * @package DriveWeb_GEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs the GEO audit and produces a 0-100 score with actionable advice.
 */
class DWGEO_Auditor {

	/**
	 * Weight of each check. Must sum to 100.
	 *
	 * @var array<string,int>
	 */
	private $weights = array(
		'answer_first'    => 20,
		'schema'          => 20,
		'headings'        => 15,
		'freshness'       => 15,
		'server_rendered' => 10,
		'faq'             => 10,
		'sourced_data'    => 10,
	);

	/**
	 * Audit a single post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{score:int,grade:string,checks:array,recommendations:array,post_id:int}|WP_Error
	 */
	public function audit_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'dwgeo_no_post', __( 'Post not found.', 'driveweb-geo' ) );
		}

		// Rendered content (WordPress filters applied) — always available.
		$rendered = apply_filters( 'the_content', $post->post_content );
		$plain    = trim( wp_strip_all_tags( $rendered ) );

		// Try to fetch the actually-served HTML (truest signal). Falls back
		// gracefully to the rendered content when a loopback request fails.
		$served_html = $this->fetch_served_html( $post_id );

		$checks = array();

		$checks['answer_first']    = $this->check_answer_first( $plain );
		$checks['schema']          = $this->check_schema( $served_html, $rendered );
		$checks['headings']        = $this->check_headings( $rendered );
		$checks['freshness']       = $this->check_freshness( $post );
		$checks['server_rendered'] = $this->check_server_rendered( $served_html, $plain );
		$checks['faq']             = $this->check_faq( $rendered, $served_html );
		$checks['sourced_data']    = $this->check_sourced_data( $rendered, $plain );

		// Weighted score.
		$score = 0.0;
		foreach ( $checks as $id => $check ) {
			$weight = isset( $this->weights[ $id ] ) ? $this->weights[ $id ] : 0;
			$score += ( $check['ratio'] * $weight );
		}
		$score = (int) round( $score );
		$score = max( 0, min( 100, $score ) );

		// Recommendations = messages of every non-passing check.
		$recommendations = array();
		foreach ( $checks as $check ) {
			if ( 'pass' !== $check['status'] && ! empty( $check['advice'] ) ) {
				$recommendations[] = array(
					'label'  => $check['label'],
					'status' => $check['status'],
					'advice' => $check['advice'],
				);
			}
		}

		return array(
			'post_id'         => (int) $post_id,
			'score'           => $score,
			'grade'           => $this->grade( $score ),
			'checks'          => $checks,
			'recommendations' => $recommendations,
			'served'          => ( '' !== $served_html ),
		);
	}

	/**
	 * (a) Answer-first: is there a concise, direct answer near the top?
	 *
	 * @param string $plain Plain-text content.
	 * @return array
	 */
	private function check_answer_first( $plain ) {
		$label = __( 'Answer-first opening', 'driveweb-geo' );

		if ( '' === $plain ) {
			return $this->result( $label, 'fail', 0.0, __( 'The content is empty — there is nothing for an AI engine to quote.', 'driveweb-geo' ) );
		}

		// First "paragraph" = text up to the first double break, else first 400 chars.
		$first = preg_split( '/\n{2,}/', $plain );
		$first = isset( $first[0] ) ? trim( $first[0] ) : '';
		if ( '' === $first ) {
			$first = mb_substr( $plain, 0, 400 );
		}

		$words = str_word_count( wp_strip_all_tags( $first ) );

		// The sweet spot: a self-contained 40-320 char / 15-55 word lead sentence.
		$chars = mb_strlen( $first );

		if ( $words >= 15 && $words <= 60 && $chars >= 40 && $chars <= 360 ) {
			return $this->result( $label, 'pass', 1.0, '' );
		}

		if ( $words < 15 || $chars < 40 ) {
			return $this->result(
				$label,
				'warn',
				0.4,
				__( 'Open with a direct, self-contained answer of ~1-3 sentences. The current opening is too short to be quoted on its own.', 'driveweb-geo' )
			);
		}

		// Too long / buried lead.
		return $this->result(
			$label,
			'warn',
			0.5,
			__( 'Lead with a concise 1-3 sentence answer to the page\'s core question, then expand. The current opening is long, so the key answer is buried.', 'driveweb-geo' )
		);
	}

	/**
	 * (b) Schema: valid JSON-LD present (Article / FAQPage / LocalBusiness).
	 *
	 * @param string $served_html Served page HTML (may be empty).
	 * @param string $rendered    Rendered content fallback.
	 * @return array
	 */
	private function check_schema( $served_html, $rendered ) {
		$label  = __( 'JSON-LD structured data', 'driveweb-geo' );
		$haystack = '' !== $served_html ? $served_html : $rendered;

		$blocks = $this->extract_jsonld( $haystack );

		if ( empty( $blocks ) ) {
			return $this->result(
				$label,
				'fail',
				0.0,
				__( 'No JSON-LD found. Add Article schema (and FAQPage if the page answers questions). Use the "Generate schema" tab of this plugin.', 'driveweb-geo' )
			);
		}

		$types    = array();
		$invalid  = 0;
		foreach ( $blocks as $block ) {
			$data = json_decode( $block, true );
			if ( null === $data && JSON_ERROR_NONE !== json_last_error() ) {
				$invalid++;
				continue;
			}
			$types = array_merge( $types, $this->collect_types( $data ) );
		}
		$types = array_unique( array_map( 'strtolower', $types ) );

		if ( $invalid > 0 && empty( $types ) ) {
			return $this->result(
				$label,
				'fail',
				0.0,
				__( 'JSON-LD is present but malformed (invalid JSON). Fix or regenerate it — invalid schema is ignored by search and AI engines.', 'driveweb-geo' )
			);
		}

		$wanted = array( 'article', 'newsarticle', 'blogposting', 'faqpage', 'localbusiness', 'organization', 'webpage' );
		$has_relevant = (bool) array_intersect( $types, $wanted );

		if ( $has_relevant ) {
			return $this->result( $label, 'pass', 1.0, '' );
		}

		return $this->result(
			$label,
			'warn',
			0.5,
			/* translators: %s: list of detected schema types */
			sprintf( __( 'Structured data exists (%s) but no Article/FAQPage/LocalBusiness type. Add the type that matches this page.', 'driveweb-geo' ), implode( ', ', $types ) )
		);
	}

	/**
	 * (c) Headings: exactly one H1, and H2s that read as questions.
	 *
	 * @param string $rendered Rendered content.
	 * @return array
	 */
	private function check_headings( $rendered ) {
		$label = __( 'Heading structure', 'driveweb-geo' );

		$doc = $this->load_dom( $rendered );
		if ( ! $doc ) {
			return $this->result( $label, 'warn', 0.5, __( 'Could not parse headings. Ensure the content uses real H1-H3 tags.', 'driveweb-geo' ) );
		}

		// The theme usually renders the post title as the page H1, so a single
		// in-content H1 is fine; multiple in-content H1s are the real problem.
		$h1 = $doc->getElementsByTagName( 'h1' )->length;
		$h2_nodes = $doc->getElementsByTagName( 'h2' );
		$h2_count = $h2_nodes->length;

		$question_h2 = 0;
		foreach ( $h2_nodes as $node ) {
			if ( $this->looks_like_question( $node->textContent ) ) {
				$question_h2++;
			}
		}

		$notes = array();
		$ratio = 1.0;

		if ( $h1 > 1 ) {
			$ratio -= 0.4;
			$notes[] = __( 'There is more than one H1 in the content — keep a single H1 (the page title).', 'driveweb-geo' );
		}

		if ( 0 === $h2_count ) {
			$ratio -= 0.4;
			$notes[] = __( 'Add H2 sub-headings — AI engines lift answers from clearly-labelled sections.', 'driveweb-geo' );
		} elseif ( 0 === $question_h2 ) {
			$ratio -= 0.3;
			$notes[] = __( 'Phrase at least one H2 as the question a user would ask (e.g. "How much does X cost?"). Question headings match AI query intent.', 'driveweb-geo' );
		}

		$ratio = max( 0.0, $ratio );
		if ( $ratio >= 1.0 ) {
			return $this->result( $label, 'pass', 1.0, '' );
		}
		$status = $ratio <= 0.4 ? 'fail' : 'warn';
		return $this->result( $label, $status, $ratio, implode( ' ', $notes ) );
	}

	/**
	 * (d) Freshness: recently modified content is cited far more often.
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	private function check_freshness( $post ) {
		$label    = __( 'Content freshness', 'driveweb-geo' );
		$modified = get_post_modified_time( 'U', true, $post );
		$age_days = ( time() - (int) $modified ) / DAY_IN_SECONDS;

		if ( $age_days <= 90 ) {
			return $this->result( $label, 'pass', 1.0, '' );
		}
		if ( $age_days <= 365 ) {
			return $this->result(
				$label,
				'warn',
				0.5,
				/* translators: %d: age of content in days */
				sprintf( __( 'Last updated %d days ago. Refresh and re-date the content — most AI-cited pages were updated within the last 30 days.', 'driveweb-geo' ), (int) $age_days )
			);
		}
		return $this->result(
			$label,
			'fail',
			0.0,
			/* translators: %d: age of content in days */
			sprintf( __( 'Not updated in %d days. Stale pages are rarely cited. Review facts, update figures, and republish.', 'driveweb-geo' ), (int) $age_days )
		);
	}

	/**
	 * (e) Server-rendered: the answer text must exist in the served HTML,
	 *     not be injected by JavaScript (AI crawlers do not run JS).
	 *
	 * @param string $served_html Served HTML (may be empty when loopback failed).
	 * @param string $plain       Plain rendered text.
	 * @return array
	 */
	private function check_server_rendered( $served_html, $plain ) {
		$label = __( 'Server-rendered content', 'driveweb-geo' );

		if ( '' === $served_html ) {
			return $this->result(
				$label,
				'warn',
				0.6,
				__( 'Could not fetch the live page to confirm server-side rendering. Verify the main content appears in "View source" (not injected by JS).', 'driveweb-geo' )
			);
		}

		// Sample a distinctive slice of the body text and look for it in HTML.
		$sample = trim( mb_substr( $plain, 0, 120 ) );
		$sample = preg_replace( '/\s+/u', ' ', $sample );
		if ( '' === $sample ) {
			return $this->result( $label, 'warn', 0.5, __( 'No text to verify.', 'driveweb-geo' ) );
		}

		$served_text = preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $served_html ) );

		if ( false !== mb_stripos( $served_text, $sample ) ) {
			return $this->result( $label, 'pass', 1.0, '' );
		}

		return $this->result(
			$label,
			'fail',
			0.0,
			__( 'The main content was not found in the raw served HTML — it may be rendered by JavaScript. AI crawlers do not run JS; render the content server-side.', 'driveweb-geo' )
		);
	}

	/**
	 * (f) FAQ present (FAQ heading pattern or FAQPage schema).
	 *
	 * @param string $rendered    Rendered content.
	 * @param string $served_html Served HTML.
	 * @return array
	 */
	private function check_faq( $rendered, $served_html ) {
		$label    = __( 'FAQ section', 'driveweb-geo' );
		$haystack = $rendered . ' ' . $served_html;

		$has_faq_schema = false;
		foreach ( $this->extract_jsonld( $served_html ? $served_html : $rendered ) as $block ) {
			$data = json_decode( $block, true );
			if ( in_array( 'faqpage', array_map( 'strtolower', $this->collect_types( $data ) ), true ) ) {
				$has_faq_schema = true;
				break;
			}
		}

		$doc = $this->load_dom( $rendered );
		$question_headings = 0;
		if ( $doc ) {
			foreach ( array( 'h2', 'h3' ) as $tag ) {
				foreach ( $doc->getElementsByTagName( $tag ) as $node ) {
					if ( $this->looks_like_question( $node->textContent ) ) {
						$question_headings++;
					}
				}
			}
		}

		$has_faq_word = (bool) preg_match( '/\b(faq|perguntas frequentes|frequently asked)\b/iu', $haystack );

		if ( $has_faq_schema && $question_headings >= 1 ) {
			return $this->result( $label, 'pass', 1.0, '' );
		}
		if ( $question_headings >= 2 || ( $has_faq_word && $question_headings >= 1 ) ) {
			return $this->result(
				$label,
				'warn',
				0.6,
				__( 'A Q&A structure exists but has no FAQPage schema. Add FAQPage JSON-LD so engines can extract each question/answer pair.', 'driveweb-geo' )
			);
		}
		return $this->result(
			$label,
			'fail',
			0.0,
			__( 'No FAQ section detected. Add a short FAQ (3-5 real questions with concise answers) plus FAQPage schema — one of the strongest AI-citation formats.', 'driveweb-geo' )
		);
	}

	/**
	 * (g) Sourced data: statistics/figures backed by a cited source.
	 *
	 * @param string $rendered Rendered content.
	 * @param string $plain    Plain text.
	 * @return array
	 */
	private function check_sourced_data( $rendered, $plain ) {
		$label = __( 'Sourced statistics', 'driveweb-geo' );

		// Numbers / percentages / currency = data signals.
		$has_stats = (bool) preg_match( '/(\d+([.,]\d+)?\s?%|\b\d{2,}\b|[€$£]\s?\d)/u', $plain );

		// Citations: outbound links, <cite>, or "source/fonte/according to" wording.
		$has_link   = (bool) preg_match( '/<a\s[^>]*href=/i', $rendered );
		$has_cite   = ( false !== stripos( $rendered, '<cite' ) );
		$has_source = (bool) preg_match( '/\b(source|fonte|according to|segundo|de acordo com)\b/iu', $plain );

		$has_citation = $has_link || $has_cite || $has_source;

		if ( ! $has_stats ) {
			return $this->result(
				$label,
				'warn',
				0.4,
				__( 'Add original data or concrete figures (numbers, %, prices). Pages with statistics are cited far more by AI engines.', 'driveweb-geo' )
			);
		}
		if ( $has_stats && $has_citation ) {
			return $this->result( $label, 'pass', 1.0, '' );
		}
		return $this->result(
			$label,
			'warn',
			0.5,
			__( 'Statistics are present but unsourced. Attribute each figure to a named source (with a link) — cited data wins AI trust.', 'driveweb-geo' )
		);
	}

	// -------------------------------------------------------------------------
	// Helpers.
	// -------------------------------------------------------------------------

	/**
	 * Build a single check result row.
	 *
	 * @param string $label  Human label.
	 * @param string $status pass|warn|fail.
	 * @param float  $ratio  0..1 contribution.
	 * @param string $advice Actionable advice (empty when pass).
	 * @return array
	 */
	private function result( $label, $status, $ratio, $advice ) {
		return array(
			'label'  => $label,
			'status' => $status,
			'ratio'  => (float) $ratio,
			'advice' => $advice,
		);
	}

	/**
	 * Map a numeric score to a letter grade.
	 *
	 * @param int $score 0-100.
	 * @return string
	 */
	private function grade( $score ) {
		if ( $score >= 90 ) {
			return 'A';
		}
		if ( $score >= 75 ) {
			return 'B';
		}
		if ( $score >= 60 ) {
			return 'C';
		}
		if ( $score >= 40 ) {
			return 'D';
		}
		return 'F';
	}

	/**
	 * Fetch the served HTML of a post via a loopback request.
	 *
	 * @param int $post_id Post ID.
	 * @return string HTML or '' on failure.
	 */
	private function fetch_served_html( $post_id ) {
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return '';
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => false,
				'user-agent'  => 'DriveWeb-GEO/' . DWGEO_VERSION . ' (+https://driveweb.pt)',
				'headers'     => array( 'Accept' => 'text/html' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Extract the raw JSON strings from every JSON-LD script block.
	 *
	 * @param string $html HTML to scan.
	 * @return string[] Array of raw JSON strings.
	 */
	private function extract_jsonld( $html ) {
		if ( '' === trim( (string) $html ) ) {
			return array();
		}
		$blocks = array();
		if ( preg_match_all( '#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m ) ) {
			foreach ( $m[1] as $raw ) {
				$raw = trim( $raw );
				if ( '' !== $raw ) {
					$blocks[] = $raw;
				}
			}
		}
		return $blocks;
	}

	/**
	 * Collect every @type value from a decoded JSON-LD structure (recursive).
	 *
	 * @param mixed $data Decoded JSON-LD.
	 * @return string[]
	 */
	private function collect_types( $data ) {
		$types = array();
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				if ( '@type' === $key ) {
					$types = array_merge( $types, (array) $value );
				} elseif ( is_array( $value ) ) {
					$types = array_merge( $types, $this->collect_types( $value ) );
				}
			}
		}
		return $types;
	}

	/**
	 * Load rendered HTML into a DOMDocument, suppressing HTML5 warnings.
	 *
	 * @param string $html HTML fragment.
	 * @return DOMDocument|false
	 */
	private function load_dom( $html ) {
		if ( '' === trim( (string) $html ) ) {
			return false;
		}
		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		// Force UTF-8 handling for the fragment.
		$loaded = $doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		return $loaded ? $doc : false;
	}

	/**
	 * Heuristic: does a heading read as a question?
	 *
	 * @param string $text Heading text.
	 * @return bool
	 */
	private function looks_like_question( $text ) {
		$text = trim( wp_strip_all_tags( $text ) );
		if ( '' === $text ) {
			return false;
		}
		if ( false !== mb_strpos( $text, '?' ) ) {
			return true;
		}
		// Interrogative openers (EN + PT).
		return (bool) preg_match(
			'/^(how|what|why|when|where|who|which|is|are|can|does|do|should|will|como|o que|porque|por que|quando|onde|quem|qual|quais|quanto|quantos|quantas|será|posso|devo)\b/iu',
			$text
		);
	}
}
