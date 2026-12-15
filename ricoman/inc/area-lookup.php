<?php
/**
 * Area finder — postcode → regional "/areas/" page lookup.
 *
 * A visitor types their postcode (full or just the first part). We read the
 * postcode, and send them to the matching child page under /areas/ (their local
 * region / rep), exactly like the Stannah locations finder.
 *
 * Matching is two-level, most-specific-first:
 *   1. the OUTWARD code / district (e.g. CH5, SY20, S40, SK13) — for the handful
 *      of districts that belong to a different region than their area;
 *   2. the postcode AREA (the 1–2 leading letters, e.g. WA, LL, M) — the default.
 *
 *  - Drop-in on the /areas/ page with the "Areas · Postcode finder" pattern,
 *    or the [ricoman_area_lookup] shortcode.
 *  - Destinations are auto-discovered: the published children of the /areas/
 *    page (commercial-lighting-north-west, …-london, …). No manual page linking.
 *  - The map is seeded in code (ricoman_area_map_defaults) so it works on deploy,
 *    and is fully editable at Ricoman → Area Finder (a saved map overrides the
 *    seed). No external service, nothing stored about the visitor.
 *
 * Inert until the pattern/shortcode is placed AND the /areas/ pages exist, so it
 * is safe on both staging and live.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------------------
 * Destinations: the published children of the /areas/ page.
 * ------------------------------------------------------------------------- */

/** ID of the /areas/ parent page (0 if it doesn't exist). */
function ricoman_area_parent_id() {
	$p = get_page_by_path( apply_filters( 'ricoman_area_parent_path', 'areas' ) );
	return $p ? (int) $p->ID : 0;
}

/**
 * The region pages a postcode can route to = published children of /areas/.
 * Each: id, title, url, slug, region (slug with the common prefix stripped).
 */
function ricoman_area_pages() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$cache  = array();
	$parent = ricoman_area_parent_id();
	if ( $parent ) {
		$kids = get_pages( array(
			'parent'      => $parent,
			'post_status' => 'publish',
			'sort_column' => 'menu_order,post_title',
			'sort_order'  => 'ASC',
		) );
		foreach ( (array) $kids as $k ) {
			$cache[] = array(
				'id'     => (int) $k->ID,
				'title'  => get_the_title( $k ),
				'url'    => get_permalink( $k ),
				'slug'   => $k->post_name,
				'region' => preg_replace( '/^commercial-lighting-/', '', $k->post_name ),
			);
		}
	}
	return $cache;
}

/** A /areas/ page by its region key (e.g. 'north-west'), or null. */
function ricoman_area_page_by_region( $region ) {
	foreach ( ricoman_area_pages() as $p ) {
		if ( $p['region'] === $region ) {
			return $p;
		}
	}
	return null;
}

/* ---------------------------------------------------------------------------
 * The map: postcode token (AREA letters or OUTWARD code) → region key.
 * ------------------------------------------------------------------------- */

/**
 * Seeded default map (token => region key). A token is either a postcode AREA
 * (1–2 letters) or a specific OUTWARD code (letters+digits) that overrides its
 * area. Districts are checked before areas, so the overrides win.
 * Supplied by Ricoman, 2026-12-15. Editable at Ricoman → Area Finder.
 */
function ricoman_area_map_defaults() {
	$map = array();
	$set = function ( $region, $tokens ) use ( &$map ) {
		foreach ( preg_split( '/\s+/', trim( (string) $tokens ) ) as $t ) {
			if ( '' !== $t ) {
				$map[ strtoupper( $t ) ] = $region;
			}
		}
	};

	/* --- Postcode AREAS (letters). Whole city areas (E, N, W, B, L, M, G) are
	 * mapped as a whole so e.g. E17 also routes; S is whole too, with district
	 * overrides below. --- */
	$set( 'channel-islands', 'GY JE' );
	$set( 'northern-ireland', 'BT' );
	$set( 'london', 'E N W EC NW SE SW WC BR CR DA EN HA IG KT RM SM TW UB' );
	$set( 'midlands', 'B CV DE DY HR LE LN NG NN ST SY TF WR WS WV' );
	$set( 'north-east', 'S BD DH DL DN HD HG HU HX LS NE SR TS WF YO' );
	$set( 'north-west', 'L M BB BL CA CH CW FY LA OL PR SK WA WN' );
	$set( 'scotland', 'G AB DD DG EH FK HS IV KA KW KY ML PA PH TD ZE' );
	$set( 'south', 'AL BA BH BN BS CM CT DT EX GL GU HP LU ME MK OX PL PO RG RH SG SL SN SO SP SS TA TN TQ TR WD' );
	$set( 'wales', 'CF LD LL NP SA' );

	/* --- "Closest area" for codes not in any region (East Anglia + Isle of Man).
	 * Best-guess, awaiting confirmation. --- */
	$set( 'north-west', 'IM' );                 // Isle of Man
	$set( 'south', 'CB CO IP NR' );             // Cambridge, Colchester, Ipswich, Norwich
	$set( 'midlands', 'PE' );                   // Peterborough (borderline Midlands/South)

	/* --- District OVERRIDES (more specific than the area above). --- */
	$set( 'wales', 'CH5 CH6 CH7 CH8 SY15 SY16 SY17 SY18 SY19 SY20 SY21 SY22 SY23 SY24 SY25' );
	$set( 'midlands', 'S18 S40 S41 S42 S43 S44 S45 S80 S81 SK13 SK17 SK22 SK23' );

	return apply_filters( 'ricoman_area_map_defaults', $map );
}

/** Live map: a saved (non-empty) option wins, else the seeded default. */
function ricoman_area_map() {
	$opt = get_option( 'ricoman_area_map', null );
	if ( is_array( $opt ) && ! empty( $opt ) ) {
		return $opt;
	}
	return ricoman_area_map_defaults();
}

/* ---------------------------------------------------------------------------
 * Parsing a typed postcode.
 * ------------------------------------------------------------------------- */

/** The AREA — the 1–2 leading letters (e.g. "WA", "LL", "M"), or ''. */
function ricoman_postcode_area( $pc ) {
	$pc = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $pc ) );
	if ( '' !== $pc && preg_match( '/^[A-Z]{1,2}/', $pc, $m ) ) {
		return $m[0];
	}
	return '';
}

/** The OUTWARD code (e.g. "CH5", "SY20", "WA4", "SW1A"), or '' if none. */
function ricoman_postcode_outward( $pc ) {
	$pc = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $pc ) );
	// outward = area + district; optionally followed by the 3-char inward code.
	if ( preg_match( '/^([A-Z]{1,2}[0-9][A-Z0-9]?)(?:[0-9][A-Z]{2})?$/', $pc, $m ) ) {
		return $m[1];
	}
	return '';
}

/** Resolve a typed postcode to a destination page URL, or '' if no match. */
function ricoman_area_resolve_url( $input ) {
	$map  = ricoman_area_map();
	$out  = ricoman_postcode_outward( $input );
	$area = ricoman_postcode_area( $input );
	// Outward without any trailing letter (e.g. "SW1A" → "SW1"); our overrides
	// are letters+digits only.
	$out_ld = $out;
	if ( '' !== $out && preg_match( '/^([A-Z]{1,2}[0-9]{1,2})/', $out, $mm ) ) {
		$out_ld = $mm[1];
	}
	foreach ( array( $out, $out_ld, $area ) as $key ) {
		if ( '' !== $key && isset( $map[ $key ] ) ) {
			$p = ricoman_area_page_by_region( $map[ $key ] );
			if ( $p ) {
				return $p['url'];
			}
		}
	}
	return '';
}

/* ---------------------------------------------------------------------------
 * No-JS safe server redirect: /areas/?rm_area=CH5 → the matching page.
 * (The /areas/ page has a query string here, so the page cache is bypassed.)
 * ------------------------------------------------------------------------- */
add_action( 'template_redirect', function () {
	if ( ! isset( $_GET['rm_area'] ) ) {
		return;
	}
	$url = ricoman_area_resolve_url( wp_unslash( $_GET['rm_area'] ) );
	if ( '' !== $url ) {
		wp_safe_redirect( $url, 302 );
		exit;
	}
	// No match → fall through; the shortcode shows a "not found" note + picker.
}, 5 );

/* ---------------------------------------------------------------------------
 * Breadcrumbs on /areas/ and its sub-pages (Home › Areas › …), auto-added so
 * the regional pages read like the Stannah locations pages without hand-editing.
 * ------------------------------------------------------------------------- */

/** Is the current page the /areas/ page or a descendant of it? */
function ricoman_area_is_area_page() {
	if ( ! is_page() ) {
		return false;
	}
	$id     = get_queried_object_id();
	$parent = ricoman_area_parent_id();
	if ( ! $id || ! $parent ) {
		return false;
	}
	return $id === $parent || in_array( $parent, get_post_ancestors( $id ), true );
}

/** Home › [ancestors…] › current — same markup/classes as the theme breadcrumbs. */
function ricoman_area_breadcrumbs_html() {
	$id = get_queried_object_id();
	if ( ! $id ) {
		return '';
	}
	$crumbs = array( array( 'label' => __( 'Home', 'ricoman' ), 'url' => home_url( '/' ) ) );
	foreach ( array_reverse( get_post_ancestors( $id ) ) as $aid ) {
		$crumbs[] = array( 'label' => get_the_title( $aid ), 'url' => get_permalink( $aid ) );
	}
	$crumbs[] = array( 'label' => get_the_title( $id ), 'url' => '' );

	$items = array();
	$last  = count( $crumbs ) - 1;
	foreach ( $crumbs as $i => $c ) {
		$items[] = ( $i === $last || '' === $c['url'] )
			? '<span aria-current="page">' . esc_html( $c['label'] ) . '</span>'
			: '<a href="' . esc_url( $c['url'] ) . '">' . esc_html( $c['label'] ) . '</a>';
	}
	return '<nav class="ricoman-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'ricoman' ) . '">'
		. implode( '<span class="sep" aria-hidden="true"> / </span>', $items )
		. '</nav>';
}

// Prepend the breadcrumb to the page content on /areas/ + descendants.
add_filter( 'the_content', function ( $content ) {
	if ( is_admin() || ! in_the_loop() || ! is_main_query() || ! ricoman_area_is_area_page() ) {
		return $content;
	}
	$bc = ricoman_area_breadcrumbs_html();
	if ( '' === $bc ) {
		return $content;
	}
	return '<div class="rm-pp-crumb" style="margin:0 0 1.2em">' . $bc . '</div>' . $content;
}, 9 );

/* ---------------------------------------------------------------------------
 * [ricoman_area_lookup] — the postcode box.
 * ------------------------------------------------------------------------- */
add_shortcode( 'ricoman_area_lookup', function ( $atts ) {
	$atts = shortcode_atts( array(
		'heading'     => 'Find your local area',
		'intro'       => 'Enter your postcode to go straight to your regional team.',
		'placeholder' => 'e.g. WA4 or LL57',
		'button'      => 'Find my area',
	), $atts, 'ricoman_area_lookup' );

	$pages = ricoman_area_pages();
	$tried = isset( $_GET['rm_area'] ) ? sanitize_text_field( wp_unslash( $_GET['rm_area'] ) ) : '';
	// We only RENDER (rather than redirect) when a submitted value didn't match.
	$nomatch = ( '' !== trim( $tried ) );

	// token → url for instant client-side redirect (no reload when JS is on).
	$jsmap = array();
	foreach ( ricoman_area_map() as $token => $region ) {
		$p = ricoman_area_page_by_region( $region );
		if ( $p ) {
			$jsmap[ $token ] = $p['url'];
		}
	}

	// Print the small stylesheet once per request.
	static $css_done = false;
	$css = '';
	if ( ! $css_done ) {
		$css_done = true;
		$css = '<style id="rm-areafinder-css">'
			. '.rm-areafinder{max-width:620px;margin:0 auto}'
			. '.rm-areafinder-h{margin:0 0 .35em}'
			. '.rm-areafinder-intro{margin:0 0 1.1em;color:var(--muted,#5b6068)}'
			. '.rm-areafinder-form{display:flex;flex-wrap:wrap;gap:12px;align-items:stretch}'
			. '.rm-areafinder-form input{flex:1 1 220px;min-width:0;padding:14px 16px;border:1px solid #b9b7b2;border-radius:10px;font:inherit;background:#fff}'
			. '.rm-areafinder-form input:focus{outline:0;border-color:var(--blue,#004899);box-shadow:0 0 0 3px rgba(0,72,153,.15)}'
			. '.rm-areafinder-form .btn{flex:0 0 auto;white-space:nowrap}'
			. '.rm-areafinder-msg{flex:1 1 100%;margin:.2em 0 0;color:#b32d2e;font-size:.95rem}'
			. '.rm-areafinder-list{margin:1em 0 0;font-size:.95rem}'
			. '.rm-areafinder-list summary{cursor:pointer;color:var(--blue,#004899);font-weight:600}'
			. '.rm-areafinder-list ul{columns:2;gap:24px;margin:.8em 0 0;padding:0;list-style:none}'
			. '.rm-areafinder-list li{margin:0 0 .45em;break-inside:avoid}'
			. '@media(max-width:480px){.rm-areafinder-list ul{columns:1}}'
			. '</style>';
	}

	ob_start();
	?>
	<div class="rm-areafinder">
		<?php if ( '' !== $atts['heading'] ) : ?><h2 class="rm-areafinder-h"><?php echo esc_html( $atts['heading'] ); ?></h2><?php endif; ?>
		<?php if ( '' !== $atts['intro'] ) : ?><p class="rm-areafinder-intro"><?php echo esc_html( $atts['intro'] ); ?></p><?php endif; ?>
		<form class="rm-areafinder-form" method="get" action="">
			<label class="screen-reader-text" for="rm-area-in"><?php esc_html_e( 'Your postcode', 'ricoman' ); ?></label>
			<input type="text" id="rm-area-in" name="rm_area" value="<?php echo esc_attr( $tried ); ?>" placeholder="<?php echo esc_attr( $atts['placeholder'] ); ?>" autocomplete="postal-code" required>
			<button type="submit" class="btn btn-blue"><?php echo esc_html( $atts['button'] ); ?></button>
			<p class="rm-areafinder-msg" role="status"<?php echo $nomatch ? '' : ' hidden'; ?>><?php
				echo $nomatch ? esc_html( sprintf(
					/* translators: %s: the postcode the visitor typed. */
					__( 'Sorry, we couldn\'t match “%s”. Pick your area below, or contact us.', 'ricoman' ),
					$tried
				) ) : '';
			?></p>
		</form>
		<?php if ( $pages ) : ?>
		<details class="rm-areafinder-list"<?php echo $nomatch ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Or choose your area', 'ricoman' ); ?></summary>
			<ul>
				<?php foreach ( $pages as $p ) : ?>
					<li><a href="<?php echo esc_url( $p['url'] ); ?>"><?php echo esc_html( $p['title'] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</details>
		<?php endif; ?>
		<script>
		(function(){
			var root = document.currentScript.closest('.rm-areafinder');
			if ( ! root ) { return; }
			var map  = <?php echo wp_json_encode( $jsmap ); ?>;
			var form = root.querySelector('.rm-areafinder-form');
			var inp  = root.querySelector('#rm-area-in');
			function norm(v){ return (v||'').toUpperCase().replace(/[^A-Z0-9]/g,''); }
			function outward(v){ var m=norm(v).match(/^([A-Z]{1,2}[0-9][A-Z0-9]?)(?:[0-9][A-Z]{2})?$/); return m?m[1]:''; }
			function area(v){ var m=norm(v).match(/^[A-Z]{1,2}/); return m?m[0]:''; }
			form && form.addEventListener('submit', function(e){
				var o = outward(inp.value), oLD = o, a = area(inp.value), url = '';
				var m2 = o.match(/^([A-Z]{1,2}[0-9]{1,2})/); if ( m2 ) { oLD = m2[1]; }
				[o, oLD, a].forEach(function(k){ if ( ! url && k && map[k] ) { url = map[k]; } });
				if ( url ) { e.preventDefault(); window.location.href = url; }
				// else let it submit; the server resolves or shows the note.
			});
		})();
		</script>
	</div>
	<?php
	return $css . ob_get_clean();
} );

/* ---------------------------------------------------------------------------
 * Pattern: "Areas · Postcode finder" (drop onto the /areas/ page).
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}
	register_block_pattern( 'ricoman/areas-postcode-finder', array(
		'title'       => __( 'Areas · Postcode finder', 'ricoman' ),
		'description' => __( 'Postcode box that sends visitors to their regional /areas/ page.', 'ricoman' ),
		'categories'  => array( 'ricoman-page' ),
		'content'     => '<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}},"color":{"background":"#f6f5f2"}},"layout":{"type":"constrained"}} -->'
			. '<div class="wp-block-group alignfull has-background" style="background-color:#f6f5f2;padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">'
			. '<!-- wp:shortcode -->[ricoman_area_lookup]<!-- /wp:shortcode -->'
			. '</div><!-- /wp:group -->',
	) );
} );

/* ---------------------------------------------------------------------------
 * Admin: Ricoman → Area Finder — edit the token → region map.
 * ------------------------------------------------------------------------- */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'ricoman-hub',
		__( 'Area Finder', 'ricoman' ),
		__( 'Area Finder', 'ricoman' ),
		'manage_options',
		'ricoman-area-finder',
		'ricoman_area_finder_screen'
	);
}, 30 );

/** Resolve one import "destination" token to a region key (e.g. 'north-west'), or ''. */
function ricoman_area_resolve_dest( $dest, $pages ) {
	$dest = trim( (string) $dest );
	if ( '' === $dest ) {
		return '';
	}
	$norm = strtolower( $dest );
	$slug = trim( preg_replace( '/[^a-z0-9]+/', '-', $norm ), '-' );
	foreach ( $pages as $p ) {
		if ( $slug === $p['region'] || $slug === $p['slug'] || 'commercial-lighting-' . $slug === $p['slug'] ) {
			return $p['region'];
		}
	}
	// Loose title contains (e.g. "North West page" → north-west).
	foreach ( $pages as $p ) {
		if ( false !== strpos( strtolower( $p['title'] ), $norm ) || false !== strpos( $norm, strtolower( $p['region'] ) ) ) {
			return $p['region'];
		}
	}
	return '';
}

add_action( 'admin_post_ricoman_area_map_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'ricoman' ) );
	}
	check_admin_referer( 'ricoman_area_map' );

	$pages = ricoman_area_pages();
	$raw   = isset( $_POST['rm_area_map'] ) ? wp_unslash( $_POST['rm_area_map'] ) : '';
	$map   = array();

	foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		// "TOKEN = destination" — TOKEN is an area (letters) or outward code (letters+digits).
		if ( ! preg_match( '/^([A-Za-z]{1,2}[0-9]{0,2})\s*[:=,\t ]\s*(.+)$/', $line, $m ) ) {
			continue;
		}
		$token  = strtoupper( $m[1] );
		$region = ricoman_area_resolve_dest( $m[2], $pages );
		if ( '' !== $region ) {
			$map[ $token ] = $region;
		}
	}

	update_option( 'ricoman_area_map', $map, false );
	wp_safe_redirect( add_query_arg( array( 'page' => 'ricoman-area-finder', 'saved' => count( $map ) ), admin_url( 'admin.php' ) ) );
	exit;
} );

/** Reset to the seeded default map. */
add_action( 'admin_post_ricoman_area_map_reset', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'ricoman' ) );
	}
	check_admin_referer( 'ricoman_area_map_reset' );
	delete_option( 'ricoman_area_map' );
	wp_safe_redirect( add_query_arg( array( 'page' => 'ricoman-area-finder', 'reset' => 1 ), admin_url( 'admin.php' ) ) );
	exit;
} );

function ricoman_area_finder_screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$pages = ricoman_area_pages();
	$map   = ricoman_area_map();

	// Pre-fill the editor as readable "TOKEN = region" lines.
	ksort( $map );
	$lines = array();
	foreach ( $map as $token => $region ) {
		$lines[] = $token . ' = ' . $region;
	}
	$editor = implode( "\n", $lines );
	$saved  = get_option( 'ricoman_area_map', null );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Area Finder', 'ricoman' ); ?></h1>
		<?php if ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php
				echo esc_html( sprintf( __( 'Saved — %d postcodes mapped.', 'ricoman' ), (int) $_GET['saved'] ) );
			?></p></div>
		<?php elseif ( isset( $_GET['reset'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Reset to the default map.', 'ricoman' ); ?></p></div>
		<?php endif; ?>

		<p><?php
			echo is_array( $saved ) && ! empty( $saved )
				? esc_html__( 'Using your saved map.', 'ricoman' )
				: esc_html__( 'Using the built-in default map (not yet edited).', 'ricoman' );
		?></p>

		<p><?php esc_html_e( 'One per line, “postcode = region”. Use a postcode AREA (letters, e.g. WA) or a specific OUTWARD code (letters+digits, e.g. CH5) to override just that district. Districts win over areas.', 'ricoman' ); ?></p>
		<p><code>WA = north-west</code> &nbsp; <code>LL = wales</code> &nbsp; <code>CH5 = wales</code> &nbsp; <code>S40 = midlands</code></p>

		<?php if ( ! $pages ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'No /areas/ child pages found here yet, so routing has nowhere to send people. Create the regional pages under /areas/ first (or this will start working once they exist).', 'ricoman' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ricoman_area_map_save">
			<?php wp_nonce_field( 'ricoman_area_map' ); ?>
			<textarea name="rm_area_map" rows="20" style="width:100%;max-width:640px;font-family:monospace"><?php echo esc_textarea( $editor ); ?></textarea>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save map', 'ricoman' ); ?></button>
			</p>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Reset to the default map? Your edits will be lost.', 'ricoman' ) ); ?>');">
			<input type="hidden" name="action" value="ricoman_area_map_reset">
			<?php wp_nonce_field( 'ricoman_area_map_reset' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Reset to default', 'ricoman' ); ?></button>
		</form>

		<?php if ( $pages ) : ?>
			<h2><?php esc_html_e( 'Destination pages (region keys)', 'ricoman' ); ?></h2>
			<table class="widefat striped" style="max-width:760px">
				<thead><tr><th><?php esc_html_e( 'Page', 'ricoman' ); ?></th><th><?php esc_html_e( 'Key', 'ricoman' ); ?></th><th><?php esc_html_e( 'Postcodes routed here', 'ricoman' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $pages as $p ) :
					$tokens = array();
					foreach ( $map as $t => $region ) {
						if ( $region === $p['region'] ) {
							$tokens[] = $t;
						}
					}
					sort( $tokens );
					?>
					<tr>
						<td><a href="<?php echo esc_url( $p['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $p['title'] ); ?></a></td>
						<td><code><?php echo esc_html( $p['region'] ); ?></code></td>
						<td><?php echo $tokens ? esc_html( implode( ', ', $tokens ) ) : '—'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Add the box to a page', 'ricoman' ); ?></h2>
		<p><?php
			echo wp_kses_post( __( 'Insert the <strong>＋ → Patterns → Ricoman — Page → “Areas · Postcode finder”</strong> pattern onto the /areas/ page, or add the <code>[ricoman_area_lookup]</code> shortcode anywhere.', 'ricoman' ) );
		?></p>
	</div>
	<?php
}
