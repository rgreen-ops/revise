<?php
/**
 * Area finder — postcode → regional "/areas/" page lookup.
 *
 * A visitor types their postcode (full or just the first part). We read the
 * postcode AREA (the 1–2 leading letters, e.g. WA, LL, M) and send them to the
 * matching child page under /areas/ (their local region / rep), exactly like the
 * Stannah locations finder.
 *
 *  - Drop-in on the /areas/ page with the "Areas · Postcode finder" pattern,
 *    or the [ricoman_area_lookup] shortcode.
 *  - Destinations are auto-discovered: the published children of the /areas/
 *    page (commercial-lighting-north-west, …-london, …). No manual page linking.
 *  - The postcode-area → page map is editable at Ricoman → Area Finder.
 *  - No external service, nothing stored: the postcode is only matched against
 *    the map (client-side when JS is on, server-side 302 otherwise).
 *
 * Inert until the pattern/shortcode is placed AND the map is filled, so it is
 * safe on both staging and live.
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

/* ---------------------------------------------------------------------------
 * The postcode-area → page map.
 * ------------------------------------------------------------------------- */

/** Stored map: array( 'WA' => page_id, … ). */
function ricoman_area_map() {
	$m = get_option( 'ricoman_area_map', array() );
	return is_array( $m ) ? $m : array();
}

/** Normalise a postcode (or partial) to its AREA — the 1–2 leading letters. */
function ricoman_postcode_area( $pc ) {
	$pc = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $pc ) );
	if ( '' !== $pc && preg_match( '/^[A-Z]{1,2}/', $pc, $m ) ) {
		return $m[0];
	}
	return '';
}

/** Resolve a postcode (or area) to a destination page URL, or '' if no match. */
function ricoman_area_resolve_url( $input ) {
	$area = ricoman_postcode_area( $input );
	if ( '' === $area ) {
		return '';
	}
	$map = ricoman_area_map();
	if ( isset( $map[ $area ] ) ) {
		$url = get_permalink( (int) $map[ $area ] );
		return $url ? $url : '';
	}
	return '';
}

/* ---------------------------------------------------------------------------
 * No-JS safe server redirect: /areas/?rm_area=WA4 → the matching page.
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

	// area → url for instant client-side redirect (no reload when JS is on).
	$jsmap = array();
	foreach ( ricoman_area_map() as $area => $pid ) {
		$u = get_permalink( (int) $pid );
		if ( $u ) {
			$jsmap[ $area ] = $u;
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
			function area(v){ v=(v||'').toUpperCase().replace(/[^A-Z0-9]/g,''); var m=v.match(/^[A-Z]{1,2}/); return m?m[0]:''; }
			form && form.addEventListener('submit', function(e){
				var a = area( inp.value );
				if ( a && map[a] ) { e.preventDefault(); window.location.href = map[a]; }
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
 * Admin: Ricoman → Area Finder — edit the postcode-area → page map.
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

/** Resolve one import "destination" token to a destination page ID (0 if none). */
function ricoman_area_resolve_dest( $dest, $pages ) {
	$dest = trim( (string) $dest );
	if ( '' === $dest ) {
		return 0;
	}
	// Numeric → a page ID (only if it's one of our /areas/ children).
	if ( ctype_digit( $dest ) ) {
		$id = (int) $dest;
		foreach ( $pages as $p ) {
			if ( $p['id'] === $id ) {
				return $id;
			}
		}
		return 0;
	}
	$norm = strtolower( trim( $dest ) );
	$slug = preg_replace( '/[^a-z0-9]+/', '-', $norm );
	$slug = trim( $slug, '-' );
	foreach ( $pages as $p ) {
		if ( $slug === $p['region'] || $slug === $p['slug'] || 'commercial-lighting-' . $slug === $p['slug'] ) {
			return $p['id'];
		}
	}
	// Loose title contains (e.g. "North West page" → the North West page).
	foreach ( $pages as $p ) {
		$t = strtolower( $p['title'] );
		if ( false !== strpos( $t, $norm ) || false !== strpos( $norm, strtolower( $p['region'] ) ) ) {
			return $p['id'];
		}
	}
	return 0;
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
		// "AREA = destination" / "AREA: destination" / "AREA destination".
		if ( ! preg_match( '/^([A-Za-z]{1,2})\s*[:=,\t ]\s*(.+)$/', $line, $m ) ) {
			continue;
		}
		$area = strtoupper( $m[1] );
		$pid  = ricoman_area_resolve_dest( $m[2], $pages );
		if ( $pid ) {
			$map[ $area ] = $pid;
		}
	}

	update_option( 'ricoman_area_map', $map, false );
	wp_safe_redirect( add_query_arg( array( 'page' => 'ricoman-area-finder', 'saved' => count( $map ) ), admin_url( 'admin.php' ) ) );
	exit;
} );

function ricoman_area_finder_screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$pages = ricoman_area_pages();
	$map   = ricoman_area_map();

	// Pre-fill the editor as readable "AREA = region-slug" lines.
	$by_id = array();
	foreach ( $pages as $p ) {
		$by_id[ $p['id'] ] = $p;
	}
	$lines = array();
	ksort( $map );
	foreach ( $map as $area => $pid ) {
		$region = isset( $by_id[ $pid ] ) ? $by_id[ $pid ]['region'] : (string) $pid;
		$lines[] = $area . ' = ' . $region;
	}
	$editor = implode( "\n", $lines );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Area Finder', 'ricoman' ); ?></h1>
		<?php if ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php
				echo esc_html( sprintf( __( 'Saved — %d postcode areas mapped.', 'ricoman' ), (int) $_GET['saved'] ) );
			?></p></div>
		<?php endif; ?>

		<p><?php esc_html_e( 'Map UK postcode areas (the first letters of a postcode) to the /areas/ page each should open. One per line, e.g.:', 'ricoman' ); ?></p>
		<p><code>WA = north-west</code> &nbsp; <code>LL = wales</code> &nbsp; <code>EC = london</code> &nbsp; <code>BT = northern-ireland</code></p>

		<?php if ( ! $pages ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'No /areas/ child pages found yet. Create the regional pages under the /areas/ page first.', 'ricoman' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ricoman_area_map_save">
			<?php wp_nonce_field( 'ricoman_area_map' ); ?>
			<textarea name="rm_area_map" rows="18" style="width:100%;max-width:640px;font-family:monospace" placeholder="WA = north-west&#10;LL = wales&#10;EC = london"><?php echo esc_textarea( $editor ); ?></textarea>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save map', 'ricoman' ); ?></button></p>
		</form>

		<?php if ( $pages ) : ?>
			<h2><?php esc_html_e( 'Destination pages you can route to', 'ricoman' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Use the “key” on the right of each page in your map lines (or its page title).', 'ricoman' ); ?></p>
			<table class="widefat striped" style="max-width:720px">
				<thead><tr><th><?php esc_html_e( 'Page', 'ricoman' ); ?></th><th><?php esc_html_e( 'Key', 'ricoman' ); ?></th><th><?php esc_html_e( 'Mapped areas', 'ricoman' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $pages as $p ) :
					$areas = array();
					foreach ( $map as $a => $pid ) {
						if ( (int) $pid === $p['id'] ) {
							$areas[] = $a;
						}
					}
					sort( $areas );
					?>
					<tr>
						<td><a href="<?php echo esc_url( $p['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $p['title'] ); ?></a></td>
						<td><code><?php echo esc_html( $p['region'] ); ?></code></td>
						<td><?php echo $areas ? esc_html( implode( ', ', $areas ) ) : '<span style="color:#a00">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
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
