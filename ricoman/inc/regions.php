<?php
/**
 * Regional landing pages (targeted-ad microsites).
 *
 * Deploy marker: 2026-11-26 — force re-upload (region team rework was stale on live).
 *
 * Adds a shared `region` taxonomy to Projects and Team members so a single tag
 * drives regional marketing pages (e.g. /north-west-lighting-consultant/):
 *   - [ricoman_region_hero region="north-west"]     : big project-led hero.
 *   - [ricoman_region_intro region="north-west"]    : editable selling copy.
 *   - [ricoman_region_projects region="north-west"] : auto-grid of that region's projects.
 *   - [ricoman_region_agents region="north-west"]   : the local agent card(s),
 *       falling back to a default contact when a region has no team member yet.
 * A "Region · Landing page" pattern ties them together; set the region slug once
 * per page. Tag a project or team member with its region and it appears on the
 * matching page automatically. The taxonomy is admin-only (no /region/ archive) —
 * the public pages are ordinary Pages you build with the pattern, so you keep
 * full control of the URL, copy and SEO.
 *
 * @package Ricoman
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------------------
 * Taxonomy: region (Projects + Team). Admin-only tagging, no public archive.
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	$objects = array_values( array_filter( array( 'project', 'staff' ), 'post_type_exists' ) );
	register_taxonomy( 'region', $objects, array(
		'labels'            => array(
			'name'          => __( 'Regions', 'ricoman' ),
			'singular_name' => __( 'Region', 'ricoman' ),
			'menu_name'     => __( 'Regions', 'ricoman' ),
			'all_items'     => __( 'All regions', 'ricoman' ),
			'edit_item'     => __( 'Edit region', 'ricoman' ),
			'add_new_item'  => __( 'Add region', 'ricoman' ),
			'search_items'  => __( 'Search regions', 'ricoman' ),
		),
		'public'            => false,
		'show_ui'           => true,
		'show_admin_column' => true,
		'show_in_rest'      => true,
		'hierarchical'      => false,
		'rewrite'           => false,
	) );
}, 11 );

/**
 * The regions Ricoman sells into. Slug => display name. Filterable so the team
 * can add/rename in code, but they can also add terms in the admin (Projects →
 * Regions). Seeded create-only, so admin edits are never overwritten.
 */
function ricoman_regions_default() {
	return apply_filters( 'ricoman_regions_default', array(
		'north-west'       => 'North West',
		'north-east'       => 'North East',
		'midlands'         => 'Midlands',
		'london'           => 'London',
		'south'            => 'South',
		'wales'            => 'Wales',
		'scotland'         => 'Scotland',
		'northern-ireland' => 'Northern Ireland',
		'channel-islands'  => 'Channel Islands',
		'middle-east'      => 'Middle East',
	) );
}

// Seed the region terms once (create-only — never clobbers renamed/added terms).
add_action( 'admin_init', function () {
	// Bump this version when adding new default regions so existing sites pick up
	// the additions (create-only — term_exists guards the ones already there).
	if ( get_option( 'ricoman_regions_seeded_v2' ) ) {
		return;
	}
	if ( ! taxonomy_exists( 'region' ) ) {
		return;
	}
	foreach ( ricoman_regions_default() as $slug => $name ) {
		if ( ! term_exists( $slug, 'region' ) ) {
			wp_insert_term( $name, 'region', array( 'slug' => $slug ) );
		}
	}
	update_option( 'ricoman_regions_seeded_v2', '1' );
} );

/* ---------------------------------------------------------------------------
 * Helpers.
 * ------------------------------------------------------------------------- */

/** Resolve a region attribute (slug OR name) to a WP_Term, or null. */
function ricoman_region_term( $region ) {
	$region = trim( (string) $region );
	if ( '' === $region || ! taxonomy_exists( 'region' ) ) {
		return null;
	}
	$term = get_term_by( 'slug', sanitize_title( $region ), 'region' );
	if ( ! $term ) {
		$term = get_term_by( 'name', $region, 'region' );
	}
	return $term instanceof WP_Term ? $term : null;
}

/**
 * The staff member(s) who cover a region. Falls back to a configured default
 * contact (option `ricoman_region_default_agent`, filter overridable), and
 * finally to the first published team member — so a page always shows someone.
 */
function ricoman_region_agent_ids( $term ) {
	$ids = array();
	if ( $term instanceof WP_Term ) {
		$ids = get_posts( array(
			'post_type'      => 'staff',
			'post_status'    => 'publish',
			'numberposts'    => 12,
			'orderby'        => 'menu_order title',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'tax_query'      => array( array( 'taxonomy' => 'region', 'terms' => $term->term_id ) ),
			'suppress_filters' => false,
		) );
		$ids = array_map( 'intval', (array) $ids );
		// The featured agent is the local rep, not a shared lighting designer or
		// technical team member — those appear separately in the side column.
		$ids = array_values( array_filter( $ids, function ( $id ) {
			return '1' !== (string) get_post_meta( $id, '_rms_designer', true )
				&& '1' !== (string) get_post_meta( $id, '_rms_technical', true );
		} ) );
	}
	if ( $ids ) {
		return $ids;
	}
	// Fallback 1: an explicit default contact.
	$default = (int) apply_filters( 'ricoman_region_default_agent', (int) get_option( 'ricoman_region_default_agent', 0 ), $term );
	if ( $default && 'staff' === get_post_type( $default ) && 'publish' === get_post_status( $default ) ) {
		return array( $default );
	}
	// Fallback 2: the first published team member, so the page is never empty.
	$first = get_posts( array( 'post_type' => 'staff', 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'menu_order title', 'order' => 'ASC', 'fields' => 'ids' ) );
	return $first ? array( (int) $first[0] ) : array();
}

/** Staff ticked with a given team-flag meta key (shared across region pages). */
function ricoman_staff_by_flag( $meta_key ) {
	$ids = get_posts( array(
		'post_type'      => 'staff',
		'post_status'    => 'publish',
		'numberposts'    => 24,
		'orderby'        => 'menu_order title',
		'order'          => 'ASC',
		'fields'         => 'ids',
		'meta_query'     => array( array( 'key' => $meta_key, 'value' => '1' ) ),
	) );
	return array_map( 'intval', (array) $ids );
}

/** The shared lighting design team (staff ticked "Lighting design team member"). */
function ricoman_lighting_designer_ids() {
	return ricoman_staff_by_flag( '_rms_designer' );
}

/** The shared technical team (staff ticked "Technical team member"). */
function ricoman_technical_team_ids() {
	return ricoman_staff_by_flag( '_rms_technical' );
}

/* ---------------------------------------------------------------------------
 * Shortcodes.
 * ------------------------------------------------------------------------- */

/** Project-led hero for a region. [ricoman_region_hero region="north-west" title="…" hook="…"] */
add_shortcode( 'ricoman_region_hero', function ( $atts ) {
	$atts = shortcode_atts( array( 'region' => '', 'title' => '', 'hook' => '', 'image' => '' ), $atts, 'ricoman_region_hero' );
	$term = ricoman_region_term( $atts['region'] );
	$name = $term ? $term->name : ( $atts['title'] ? $atts['title'] : 'the UK' );

	$img = '';
	// 1) Explicit image attribute (a media URL or an attachment ID).
	$iv = trim( (string) $atts['image'] );
	if ( '' !== $iv ) {
		$img = is_numeric( $iv ) ? (string) wp_get_attachment_image_url( (int) $iv, 'full' ) : $iv;
	}
	// 2) The page's own Featured image — the easiest way for the team to set it.
	if ( ! $img ) {
		$pid = get_the_ID();
		if ( $pid && has_post_thumbnail( $pid ) ) {
			$img = (string) get_the_post_thumbnail_url( $pid, 'full' );
		}
	}
	// 3) A project photo from this region.
	if ( ! $img && $term ) {
		$q = new WP_Query( array(
			'post_type'      => 'project',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
			'tax_query'      => array( array( 'taxonomy' => 'region', 'terms' => $term->term_id ) ),
		) );
		if ( $q->posts && function_exists( 'ricoman_project_img' ) ) {
			$img = ricoman_project_img( (int) $q->posts[0] );
		}
	}
	// 4) Theme default.
	if ( ! $img ) {
		$img = get_theme_file_uri( 'assets/images/office1.webp' );
	}

	$title = $atts['title'] ? $atts['title'] : sprintf( 'Your lighting partner in %s', $name );
	$hook  = $atts['hook'] ? $atts['hook'] : sprintf( 'UK-manufactured LED lighting, specified and supported by your local team in %s. See recent %s projects and talk to the person who covers your area.', $name, strtolower( $name ) );

	return '<div class="rm-sechero" style="background-image:url(' . esc_url( $img ) . ')">'
		. '<span class="rm-sechero-scrim" aria-hidden="true"></span>'
		. '<div class="rm-pp-wrap rm-sechero-in">'
		. '<p class="rm-eyebrow rm-sechero-eyebrow">' . esc_html( $name ) . '</p>'
		. '<h2 class="rm-sechero-title">' . esc_html( $title ) . '</h2>'
		. '<p class="rm-sechero-hook">' . esc_html( $hook ) . '</p>'
		. '<div class="rm-sechero-cta"><a class="btn btn-solid" href="#agent">Talk to your local team</a> '
		. '<a class="btn btn-line" href="#projects">See the projects ↓</a></div>'
		. '</div></div>';
} );

/** Editable region selling copy — region description, else a useful default. [ricoman_region_intro region="…"] */
add_shortcode( 'ricoman_region_intro', function ( $atts ) {
	$atts = shortcode_atts( array( 'region' => '' ), $atts, 'ricoman_region_intro' );
	$term = ricoman_region_term( $atts['region'] );
	$name = $term ? $term->name : 'your region';
	$desc = $term ? trim( (string) term_description( $term ) ) : '';
	if ( '' === $desc ) {
		$desc = '<p>' . esc_html( sprintf( 'Ricoman supplies specifiers, contractors and end users across %s. As a UK manufacturer we design, make and deliver complete LED lighting schemes — photometrically specified, held in UK stock on short lead times, and backed by a 5-year warranty.', $name ) ) . '</p>'
			. '<p>' . esc_html( sprintf( 'Browse our recent %s projects below, or speak to the team who look after your area — they can spec a scheme, arrange samples and support you from design to delivery.', strtolower( $name ) ) ) . '</p>';
	}
	return '<div class="rm-section rm-sectorintro"><div class="rm-pp-wrap rm-sectorintro-in">'
		. '<div class="rm-sector-desc">' . wp_kses_post( $desc ) . '</div>'
		. '</div></div>';
} );

/** Projects tagged with a region, rendered with the same carousel cards as the
 *  "Projects by our lighting design team" showcase. [ricoman_region_projects region="north-west" limit="12" heading="…"] */
add_shortcode( 'ricoman_region_projects', function ( $atts ) {
	$atts = shortcode_atts( array( 'region' => '', 'limit' => 12, 'heading' => '' ), $atts, 'ricoman_region_projects' );
	$term = ricoman_region_term( $atts['region'] );
	if ( ! $term ) {
		// In the editor, help the team; on the front end, stay silent.
		return is_admin() ? '<p><em>Set a valid region slug on this block.</em></p>' : '';
	}
	$ids = get_posts( array(
		'post_type'      => 'project',
		'post_status'    => 'publish',
		'posts_per_page' => max( 1, (int) $atts['limit'] ),
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
		'tax_query'      => array( array( 'taxonomy' => 'region', 'terms' => $term->term_id ) ),
	) );
	if ( ! $ids ) {
		return '';
	}
	$heading = '' !== $atts['heading'] ? $atts['heading'] : sprintf( '%s projects', $term->name );

	// Reuse the projects showcase so the cards + carousel match the rest of the
	// site exactly; no "Explore all projects" link on a regional page.
	if ( function_exists( 'ricoman_projects_showcase_sc' ) ) {
		return '<div id="projects">' . ricoman_projects_showcase_sc( array(
			'ids'        => implode( ',', array_map( 'intval', $ids ) ),
			'heading'    => $heading,
			'link'       => '',
			'link_label' => '',
		) ) . '</div>';
	}

	// Fallback (showcase unavailable): a simple card grid.
	$cards = '';
	foreach ( $ids as $pid ) {
		$img   = function_exists( 'ricoman_project_img' ) ? ricoman_project_img( (int) $pid ) : get_the_post_thumbnail_url( (int) $pid, 'large' );
		$style = $img ? ' style="background-image:url(' . esc_url( $img ) . ')"' : '';
		$cards .= '<a class="rm-projcard" href="' . esc_url( get_permalink( (int) $pid ) ) . '"' . $style . '><span class="rm-projcard-ov">'
			. '<span class="rm-eyebrow">' . esc_html__( 'Project', 'ricoman' ) . '</span>'
			. '<span class="rm-projcard-t">' . esc_html( get_the_title( (int) $pid ) ) . '</span>'
			. '</span></a>';
	}
	return '<div class="rm-section" id="projects"><div class="rm-pp-wrap">'
		. '<h2 class="rm-shead">' . esc_html( $heading ) . '</h2>'
		. '<div class="rm-projgrid rm-prodgrid">' . $cards . '</div></div></div>';
} );

/** Local agent card(s) for a region, with a default-contact fallback. [ricoman_region_agents region="…" heading="…"] */
add_shortcode( 'ricoman_region_agents', function ( $atts ) {
	$atts = shortcode_atts( array( 'region' => '', 'heading' => '', 'fields' => 'photo,name,title,email,phone,blurb' ), $atts, 'ricoman_region_agents' );
	$term = ricoman_region_term( $atts['region'] );
	$ids  = ricoman_region_agent_ids( $term );
	if ( ! $ids || ! function_exists( 'ricoman_staff_card' ) ) {
		return '';
	}
	$name    = $term ? $term->name : '';
	$heading = '' !== $atts['heading'] ? $atts['heading'] : ( $name ? sprintf( 'Your %s team', $name ) : 'Talk to our team' );

	// Up to 3 local agents. One = big featured layout; 2–3 = smaller stacked rows.
	$agents = array_slice( array_map( 'intval', $ids ), 0, 3 );
	$single = ( 1 === count( $agents ) );

	// Side column groups (minus any agent, so no duplicates).
	$not_agent = function ( $id ) use ( $agents ) { return ! in_array( (int) $id, $agents, true ); };
	$designers = array_values( array_filter( ricoman_lighting_designer_ids(), $not_agent ) );
	$technical = array_values( array_filter( ricoman_technical_team_ids(), $not_agent ) );

	// One agent block (photo + name/title/bio/contact). Compact = trimmed bio.
	$agent_block = function ( $id, $compact ) {
		$link  = get_permalink( $id );
		$aname = get_the_title( $id );
		$role  = (string) get_post_meta( $id, '_rms_role', true );
		$photo = has_post_thumbnail( $id ) ? get_the_post_thumbnail_url( $id, 'large' ) : '';
		$bio   = trim( (string) get_post_field( 'post_content', $id ) );
		$email = (string) get_post_meta( $id, '_rms_email', true );
		$phone = (string) get_post_meta( $id, '_rms_phone', true );

		$ph = '<div class="rm-rt-photo">' . ( $photo ? '<a href="' . esc_url( $link ) . '"><span class="rm-rt-photo-img" style="background-image:url(' . esc_url( $photo ) . ')" role="img" aria-label="' . esc_attr( $aname ) . '"></span></a>' : '' ) . '</div>';

		$info  = '<div class="rm-rt-info"><h3 class="rm-rt-name"><a href="' . esc_url( $link ) . '">' . esc_html( $aname ) . '</a></h3>';
		if ( '' !== $role ) {
			$info .= '<p class="rm-rt-role">' . esc_html( $role ) . '</p>';
		}
		if ( '' !== $bio ) {
			$info .= $compact
				? '<p class="rm-rt-bio">' . esc_html( wp_trim_words( wp_strip_all_tags( $bio ), 32, '…' ) ) . '</p>'
				: '<div class="rm-rt-bio">' . wp_kses_post( wpautop( $bio ) ) . '</div>';
		}
		if ( '' !== $email || '' !== $phone ) {
			$info .= '<p class="rm-rt-contact">';
			if ( '' !== $email ) {
				$info .= '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
			}
			if ( '' !== $phone ) {
				$info .= '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
			}
			$info .= '</p>';
		}
		$info .= '</div>';
		return '<div class="rm-rt-agent">' . $ph . $info . '</div>';
	};

	$agents_html = '';
	foreach ( $agents as $aid ) {
		$agents_html .= $agent_block( $aid, ! $single );
	}
	$agents_col = '<div class="rm-rt-agents ' . ( $single ? 'rm-rt-agents--single' : 'rm-rt-agents--multi' ) . '">' . $agents_html . '</div>';

	// Side column — a small member list, reused for each group (designers, technical).
	$group = function ( $label, $members_ids ) {
		if ( ! $members_ids ) {
			return '';
		}
		$members = '';
		foreach ( $members_ids as $mid ) {
			$mlink  = get_permalink( $mid );
			$mname  = get_the_title( $mid );
			$mrole  = (string) get_post_meta( $mid, '_rms_role', true );
			$mphoto = has_post_thumbnail( $mid ) ? get_the_post_thumbnail_url( $mid, 'medium' ) : '';
			$ph     = '<span class="rm-rt-m-ph"' . ( $mphoto ? ' style="background-image:url(' . esc_url( $mphoto ) . ')"' : '' ) . ' aria-hidden="true"></span>';
			$members .= '<li class="rm-rt-member"><a href="' . esc_url( $mlink ) . '">' . $ph . '</a><span class="rm-rt-m-meta"><a class="rm-rt-m-name" href="' . esc_url( $mlink ) . '">' . esc_html( $mname ) . '</a>' . ( '' !== $mrole ? '<span class="rm-rt-m-role">' . esc_html( $mrole ) . '</span>' : '' ) . '</span></li>';
		}
		return '<p class="rm-rt-team-h">' . esc_html( $label ) . '</p><ul class="rm-rt-team-list">' . $members . '</ul>';
	};
	$team_inner = $group( __( 'Working alongside', 'ricoman' ), $designers )
		. $group( __( 'Your technical team', 'ricoman' ), $technical );
	$team_col   = '' !== $team_inner ? '<div class="rm-rt-team">' . $team_inner . '</div>' : '';

	$grid_cls = $team_col ? 'rm-region-team-grid' : 'rm-region-team-grid rm-region-team-grid--noteam';

	// Use the projects-showcase wrapper so this section's left edge lines up with
	// the projects row above it.
	return '<div class="rm-section rm-projshow rm-region-team" id="agent">'
		. '<div class="rm-projshow-head"><h2 class="rm-projshow-title">' . esc_html( $heading ) . '</h2></div>'
		. '<div class="' . esc_attr( $grid_cls ) . '">' . $agents_col . $team_col . '</div>'
		. '</div>';
} );

/** Region contact form — the same enquiry form as the contact page, with a
 *  region heading and the lead tagged to the region. [ricoman_region_contact region="north-west" heading="…" intro="…"] */
add_shortcode( 'ricoman_region_contact', function ( $atts ) {
	$atts = shortcode_atts( array( 'region' => '', 'heading' => '', 'intro' => '' ), $atts, 'ricoman_region_contact' );
	if ( ! function_exists( 'ricoman_lead_form' ) ) {
		return '';
	}
	$term    = ricoman_region_term( $atts['region'] );
	$name    = $term ? $term->name : '';
	$heading = '' !== $atts['heading'] ? $atts['heading'] : ( $name ? sprintf( 'Have a project in the %s?', $name ) : 'Have a project on the board?' );
	$intro   = '' !== $atts['intro'] ? $atts['intro'] : ( $name
		? sprintf( 'Tell us about your project and your local %s team will get back to you — with advice, samples or a fully specified scheme.', $name )
		: 'Tell us about your project and our team will be in touch to help.' );
	$source  = $name ? sprintf( '%s landing page', $name ) : 'Region landing page';
	$form    = ricoman_lead_form( array( 'title' => '', 'source' => $source, 'area' => ( $term ? $term->slug : '' ) ) );

	return '<div class="rm-section rm-region-contact" id="enquire"><div class="rm-pp-wrap rm-region-contact-in">'
		. '<div class="rm-region-contact-copy">'
		. '<h2 class="rm-projshow-title">' . esc_html( $heading ) . '</h2>'
		. '<p class="rm-region-contact-intro">' . esc_html( $intro ) . '</p>'
		. '</div>'
		. '<div class="rm-region-contact-form">' . $form . '</div>'
		. '</div></div>';
} );

/** Layout for the region contact band (form CSS is loaded site-wide already). */
add_action( 'wp_head', function () {
	echo '<style id="rm-regions-css">'
		. '.rm-region-contact-in{display:grid;grid-template-columns:1fr 1.1fr;gap:clamp(28px,5vw,64px);align-items:start}'
		. '.rm-region-contact-copy .rm-projshow-title{margin:0 0 .5em}'
		. '.rm-region-contact-intro{color:var(--muted);max-width:44ch}'
		. '@media(max-width:820px){.rm-region-contact-in{grid-template-columns:1fr;gap:22px}}'
		. '.rm-staff-blurb{font-size:.85rem;line-height:1.4;color:var(--muted);margin:.5em 0 0}'
		. '</style>';
} );

/**
 * Save the customer-selected area (from a region contact form) on the lead, and
 * surface it in the Leads list Location column so the team can route it. Runs
 * after the country autofill (priority 5) so the chosen region wins. The main
 * lead handler has already verified the nonce before this fires.
 */
add_action( 'ricoman_lead_captured', function ( $lead_id, $data ) {
	if ( ! $lead_id || ! isset( $_POST['lead_area'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return;
	}
	$slug = sanitize_title( wp_unslash( $_POST['lead_area'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( '' === $slug ) {
		return;
	}
	$map  = function_exists( 'ricoman_regions_default' ) ? ricoman_regions_default() : array();
	$name = isset( $map[ $slug ] ) ? $map[ $slug ] : ( 'other' === $slug ? __( 'Elsewhere / not sure', 'ricoman' ) : ucwords( str_replace( '-', ' ', $slug ) ) );
	update_post_meta( (int) $lead_id, '_lead_region', $name );
	if ( 'other' !== $slug ) {
		update_post_meta( (int) $lead_id, '_lead_location', $name );
	}
}, 20, 2 );

/* ---------------------------------------------------------------------------
 * Insertable landing-page pattern.
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}
	$slug = 'north-west';
	$defaults = ricoman_regions_default();
	if ( $defaults ) {
		$slug = key( $defaults );
	}
	$hero_img = esc_url( get_theme_file_uri( 'assets/images/office1.webp' ) );

	// A NATIVE, fully-editable Cover banner — same block, style and buttons as the
	// About/home banners, so the team edit the image/text/buttons inline exactly
	// like every other page (rather than a bespoke hero). Sits flush under the
	// header when the page uses the "No title" template.
	$hero = '<!-- wp:cover {"url":"' . $hero_img . '","dimRatio":60,"overlayColor":"ink","minHeight":72,"minHeightUnit":"vh","contentPosition":"bottom left","align":"full","textColor":"base"} -->'
		. '<div class="wp-block-cover alignfull has-base-color has-text-color has-custom-content-position is-position-bottom-left" style="min-height:72vh">'
		. '<span aria-hidden="true" class="wp-block-cover__background has-ink-background-color has-background-dim-60 has-background-dim"></span>'
		. '<img class="wp-block-cover__image-background" alt="" src="' . $hero_img . '" data-object-fit="cover"/>'
		. '<div class="wp-block-cover__inner-container">'
		. '<!-- wp:paragraph {"className":"rm-eyebrow","textColor":"base"} --><p class="rm-eyebrow has-base-color has-text-color">North West</p><!-- /wp:paragraph -->'
		. '<!-- wp:heading {"level":1,"fontSize":"huge"} --><h1 class="wp-block-heading has-huge-font-size">Your lighting partner in the North West</h1><!-- /wp:heading -->'
		. '<!-- wp:paragraph --><p>UK-manufactured LED lighting, specified and supported by your local team. See recent projects in the region and talk to the person who covers your area.</p><!-- /wp:paragraph -->'
		. '<!-- wp:buttons --><div class="wp-block-buttons">'
		. '<!-- wp:button {"className":"is-style-outline-light"} --><div class="wp-block-button is-style-outline-light"><a class="wp-block-button__link wp-element-button" href="#agent">Talk to your local team</a></div><!-- /wp:button -->'
		. '<!-- wp:button {"className":"is-style-outline-light"} --><div class="wp-block-button is-style-outline-light"><a class="wp-block-button__link wp-element-button" href="#projects">See the projects</a></div><!-- /wp:button -->'
		. '</div><!-- /wp:buttons -->'
		. '</div></div><!-- /wp:cover -->';

	// Editable intro copy (native blocks, full-width section like the About page).
	$intro = '<!-- wp:group {"align":"full","className":"rm-section","layout":{"type":"constrained"}} --><div class="wp-block-group alignfull rm-section">'
		. '<!-- wp:heading {"level":2,"className":"rm-shead"} --><h2 class="wp-block-heading rm-shead">Local lighting expertise, UK-made</h2><!-- /wp:heading -->'
		. '<!-- wp:paragraph {"textColor":"muted"} --><p class="has-muted-color has-text-color">Ricoman supplies specifiers, contractors and end users across the region. As a UK manufacturer we design, make and deliver complete LED lighting schemes — photometrically specified, held in UK stock on short lead times, and backed by a 5-year warranty.</p><!-- /wp:paragraph -->'
		. '</div><!-- /wp:group -->';

	// The dynamic pieces stay as shortcodes, each wrapped full-width so the section
	// backgrounds run edge-to-edge (inner rm-pp-wrap keeps text constrained).
	$full = function ( $shortcode ) {
		return '<!-- wp:group {"align":"full","layout":{"type":"default"}} --><div class="wp-block-group alignfull">'
			. '<!-- wp:shortcode -->' . $shortcode . '<!-- /wp:shortcode -->'
			. '</div><!-- /wp:group -->';
	};

	$content  = $hero;
	$content .= "\n\n" . $intro;
	$content .= "\n\n" . $full( '[ricoman_sector_trust]' );
	$content .= "\n\n" . $full( '[ricoman_region_projects region="' . esc_attr( $slug ) . '"]' );
	$content .= "\n\n" . $full( '[ricoman_region_agents region="' . esc_attr( $slug ) . '"]' );
	$content .= "\n\n" . $full( '[ricoman_region_contact region="' . esc_attr( $slug ) . '"]' );

	register_block_pattern( 'ricoman/region-landing', array(
		'title'       => __( 'Region · Landing page', 'ricoman' ),
		'description' => __( 'A regional ad landing page: an editable banner (image, text, buttons), intro, trust bar, that region’s projects, the local team (each member shows a short blurb from their bio), and a contact form (set the region slug in the shortcode blocks, e.g. region="north-west"). The full-bleed, no-title layout is applied automatically.', 'ricoman' ),
		'categories'  => array( 'ricoman-page' ),
		'content'     => $content,
	) );

	// Standalone local-team block (drop it back in if it gets removed).
	register_block_pattern( 'ricoman/region-team', array(
		'title'       => __( 'Region · Local team', 'ricoman' ),
		'description' => __( 'The local team for the region (each member shows a short blurb from their bio). Set the region slug in the shortcode block.', 'ricoman' ),
		'categories'  => array( 'ricoman-page' ),
		'content'     => $full( '[ricoman_region_agents region="' . esc_attr( $slug ) . '"]' ),
	) );

	// Standalone contact form so it can be dropped onto an existing region page.
	register_block_pattern( 'ricoman/region-contact', array(
		'title'       => __( 'Region · Contact form', 'ricoman' ),
		'description' => __( 'The contact-page enquiry form with a region heading (“Have a project in the …?”); leads are tagged to the region. Set the region slug in the shortcode block.', 'ricoman' ),
		'categories'  => array( 'ricoman-page' ),
		'content'     => $full( '[ricoman_region_contact region="' . esc_attr( $slug ) . '"]' ),
	) );
}, 13 );

/* ---------------------------------------------------------------------------
 * Region landing pages render on the full-bleed, no-title template
 * automatically, so nobody has to pick a template. A page counts as a region
 * landing page when it uses the region projects/agents blocks.
 * ------------------------------------------------------------------------- */

/** Does this page content use the region landing blocks? */
function ricoman_content_is_region_landing( $content ) {
	$content = (string) $content;
	return ( false !== strpos( $content, '[ricoman_region_projects' )
		|| false !== strpos( $content, '[ricoman_region_agents' ) );
}

/** Apply the "Page, Full-bleed (no title)" template to a region page (only when
 *  the author hasn't deliberately chosen a different template). */
function ricoman_maybe_set_region_template( $pid ) {
	$pid = (int) $pid;
	if ( ! $pid || 'page' !== get_post_type( $pid ) ) {
		return;
	}
	if ( ! apply_filters( 'ricoman_region_auto_template', true, $pid ) ) {
		return;
	}
	if ( ! ricoman_content_is_region_landing( get_post_field( 'post_content', $pid ) ) ) {
		return;
	}
	$cur = (string) get_post_meta( $pid, '_wp_page_template', true );
	if ( '' === $cur || 'default' === $cur ) {
		update_post_meta( $pid, '_wp_page_template', 'page-plain' );
	}
}

// Block-editor saves land via the REST API — run AFTER the template field is
// written so we only fill it when the author left it on the default.
add_action( 'rest_after_insert_page', function ( $post ) {
	if ( $post instanceof WP_Post ) {
		ricoman_maybe_set_region_template( $post->ID );
	}
}, 20 );

// Catch classic / programmatic saves too.
add_action( 'save_post_page', function ( $pid, $post ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $pid ) ) {
		return;
	}
	ricoman_maybe_set_region_template( $pid );
}, 99, 2 );

// One-time sweep so any EXISTING region pages get the template without a re-save.
add_action( 'admin_init', function () {
	if ( get_option( 'ricoman_region_tpl_v1' ) ) {
		return;
	}
	$ids = get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => 500, 'fields' => 'ids' ) );
	foreach ( (array) $ids as $pid ) {
		ricoman_maybe_set_region_template( $pid );
	}
	update_option( 'ricoman_region_tpl_v1', '1' );
} );
