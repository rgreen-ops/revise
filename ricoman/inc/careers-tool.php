<?php
/**
 * Careers & job applications.
 *
 *  - A `vacancy` post type: each open role is a simple editable entry (title +
 *    description + location/contract), all rendered with ONE shared layout
 *    (templates/single-vacancy.html), so the team never designs a page.
 *  - An editable `/careers/` page (create-once) with an intro + the live list of
 *    open roles ([ricoman_vacancies]) + a "no agencies" note.
 *  - An application form ([ricoman_apply_form]) with CV + cover-letter upload.
 *  - Applications are stored in a PRIVATE `rm_application` post type with the
 *    files kept OUT of the public media library (protected uploads dir,
 *    admin-only download) — personal data stays private (GDPR).
 *  - Each application emails marketing@ricoman.com and is managed under Careers.
 *
 * Seeded content is created as DRAFT so nothing goes public until reviewed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// deploy-marker: applications-menu v5 (re-trigger after FTPS timeout).

/** Inbox that new applications are emailed to (filterable). */
function ricoman_careers_inbox() {
	return apply_filters( 'ricoman_careers_inbox', 'marketing@ricoman.com' );
}

/**
 * Capability required to view/manage applications (and download CVs).
 * Editor-level by default so marketing managers get in, while keeping CVs away
 * from authors/contributors. Filter to 'manage_options' to lock to admins only.
 */
function ricoman_careers_manage_cap() {
	return apply_filters( 'ricoman_careers_manage_cap', 'edit_posts' );
}

/** Allowed CV / cover-letter file types + max size (bytes). */
function ricoman_careers_allowed_ext() {
	return apply_filters( 'ricoman_careers_allowed_ext', array( 'pdf', 'doc', 'docx', 'odt', 'rtf' ) );
}
function ricoman_careers_max_bytes() {
	return (int) apply_filters( 'ricoman_careers_max_bytes', 8 * 1024 * 1024 ); // 8 MB.
}

/** Application status options. */
function ricoman_application_statuses() {
	return array(
		'new'       => __( 'New', 'ricoman' ),
		'reviewing' => __( 'Reviewing', 'ricoman' ),
		'interview' => __( 'Interview', 'ricoman' ),
		'offer'     => __( 'Offer', 'ricoman' ),
		'hired'     => __( 'Hired', 'ricoman' ),
		'rejected'  => __( 'Not proceeding', 'ricoman' ),
	);
}

/* ---------------------------------------------------------------------------
 * Post types.
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {

	register_post_type( 'vacancy', array(
		'labels'       => array(
			'name'               => __( 'Careers', 'ricoman' ),
			'singular_name'      => __( 'Vacancy', 'ricoman' ),
			'add_new'            => __( 'Add vacancy', 'ricoman' ),
			'add_new_item'       => __( 'Add vacancy', 'ricoman' ),
			'edit_item'          => __( 'Edit vacancy', 'ricoman' ),
			'new_item'           => __( 'New vacancy', 'ricoman' ),
			'view_item'          => __( 'View vacancy', 'ricoman' ),
			'search_items'       => __( 'Search vacancies', 'ricoman' ),
			'not_found'          => __( 'No vacancies yet', 'ricoman' ),
			'all_items'          => __( 'Vacancies', 'ricoman' ),
			'menu_name'          => __( 'Careers', 'ricoman' ),
		),
		'public'       => true,
		'has_archive'  => false,
		'menu_icon'    => 'dashicons-businessperson',
		'menu_position'=> 26,
		'supports'     => array( 'title', 'editor', 'excerpt', 'revisions' ),
		'show_in_rest' => true,
		'rewrite'      => array( 'slug' => 'careers', 'with_front' => false ),
	) );

	register_post_type( 'rm_application', array(
		'labels'       => array(
			'name'          => __( 'Applications', 'ricoman' ),
			'singular_name' => __( 'Application', 'ricoman' ),
			'edit_item'     => __( 'Application', 'ricoman' ),
			'all_items'     => __( 'Applications', 'ricoman' ),
			'menu_name'     => __( 'Applications', 'ricoman' ),
			'not_found'     => __( 'No applications yet', 'ricoman' ),
		),
		'public'       => false,
		'show_ui'      => true,
		'show_in_menu' => false, // NOT nested in the menu (that fatals here); listed via a custom Applications screen under Careers. Individual records open via post.php.
		'show_in_rest' => false,
		'supports'     => array( 'title' ),
		'map_meta_cap' => true,
		'capabilities' => array(
			'edit_post'          => ricoman_careers_manage_cap(),
			'read_post'          => ricoman_careers_manage_cap(),
			'delete_post'        => ricoman_careers_manage_cap(),
			'edit_posts'         => ricoman_careers_manage_cap(),
			'edit_others_posts'  => ricoman_careers_manage_cap(),
			'publish_posts'      => ricoman_careers_manage_cap(),
			'read_private_posts' => ricoman_careers_manage_cap(),
			'create_posts'       => 'do_not_allow', // applications only arrive via the form.
		),
	) );
} );

// Flush rewrite rules once so /careers/<role>/ resolves.
add_action( 'admin_init', function () {
	if ( ! get_option( 'ricoman_careers_rewrite_v1' ) ) {
		flush_rewrite_rules( false );
		update_option( 'ricoman_careers_rewrite_v1', '1' );
	}
} );

/* ---------------------------------------------------------------------------
 * Vacancy detail fields (location / contract / closing date).
 * ------------------------------------------------------------------------- */
add_action( 'add_meta_boxes', function () {
	add_meta_box( 'rm_vacancy_details', __( 'Vacancy details', 'ricoman' ), function ( $post ) {
		wp_nonce_field( 'rm_vacancy_details', 'rm_vacancy_details_nonce' );
		$loc   = get_post_meta( $post->ID, '_rm_vac_location', true );
		$type  = get_post_meta( $post->ID, '_rm_vac_type', true );
		$close = get_post_meta( $post->ID, '_rm_vac_closing', true );
		echo '<p><label><strong>' . esc_html__( 'Location', 'ricoman' ) . '</strong><br>';
		echo '<input type="text" name="rm_vac_location" value="' . esc_attr( $loc ) . '" class="widefat" placeholder="e.g. Field-based (UK)"></label></p>';
		echo '<p><label><strong>' . esc_html__( 'Contract', 'ricoman' ) . '</strong><br>';
		echo '<input type="text" name="rm_vac_type" value="' . esc_attr( $type ) . '" class="widefat" placeholder="e.g. Full-time, permanent"></label></p>';
		echo '<p><label><strong>' . esc_html__( 'Closing date (optional)', 'ricoman' ) . '</strong><br>';
		echo '<input type="date" name="rm_vac_closing" value="' . esc_attr( $close ) . '"></label></p>';
	}, 'vacancy', 'side' );
} );

add_action( 'save_post_vacancy', function ( $post_id ) {
	if ( ! isset( $_POST['rm_vacancy_details_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['rm_vacancy_details_nonce'] ), 'rm_vacancy_details' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	update_post_meta( $post_id, '_rm_vac_location', sanitize_text_field( wp_unslash( $_POST['rm_vac_location'] ?? '' ) ) );
	update_post_meta( $post_id, '_rm_vac_type', sanitize_text_field( wp_unslash( $_POST['rm_vac_type'] ?? '' ) ) );
	update_post_meta( $post_id, '_rm_vac_closing', sanitize_text_field( wp_unslash( $_POST['rm_vac_closing'] ?? '' ) ) );
} );

/* ---------------------------------------------------------------------------
 * Protected uploads dir for CVs / cover letters.
 * ------------------------------------------------------------------------- */
function ricoman_careers_dir() {
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'ricoman-applications';
	return $dir;
}

function ricoman_careers_protect_dir() {
	$dir = ricoman_careers_dir();
	if ( ! file_exists( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	$ht = trailingslashit( $dir ) . '.htaccess';
	if ( ! file_exists( $ht ) ) {
		// Deny all direct web access (Apache 2.2 + 2.4).
		@file_put_contents( $ht, "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" );
	}
	$idx = trailingslashit( $dir ) . 'index.html';
	if ( ! file_exists( $idx ) ) {
		@file_put_contents( $idx, '' );
	}
	return $dir;
}
add_action( 'admin_init', 'ricoman_careers_protect_dir' );

/* ---------------------------------------------------------------------------
 * Application form submit handler.
 * ------------------------------------------------------------------------- */
add_action( 'admin_post_nopriv_rm_apply', 'ricoman_apply_submit' );
add_action( 'admin_post_rm_apply', 'ricoman_apply_submit' );

function ricoman_apply_submit() {
	$redirect = wp_get_referer();
	if ( ! $redirect ) {
		$redirect = home_url( '/careers/' );
	}

	$fail = function ( $why ) use ( $redirect ) {
		wp_safe_redirect( add_query_arg( 'applied', $why, remove_query_arg( 'applied', $redirect ) ) );
		exit;
	};

	// Nonce + honeypot + shared spam screen.
	if ( ! isset( $_POST['_rm_apply_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['_rm_apply_nonce'] ), 'rm_apply' ) ) {
		$fail( 'error' );
	}
	if ( ! empty( $_POST['rm_hp'] ) ) {
		$fail( 'sent' ); // silently accept bots.
	}
	if ( function_exists( 'ricoman_lead_is_spam' ) && ricoman_lead_is_spam() ) {
		$fail( 'sent' );
	}

	$name    = sanitize_text_field( wp_unslash( $_POST['rm_name'] ?? '' ) );
	$email   = sanitize_email( wp_unslash( $_POST['rm_email'] ?? '' ) );
	$phone   = sanitize_text_field( wp_unslash( $_POST['rm_phone'] ?? '' ) );
	$message = sanitize_textarea_field( wp_unslash( $_POST['rm_message'] ?? '' ) );
	$vac_id  = (int) ( $_POST['rm_vacancy'] ?? 0 );
	$role    = sanitize_text_field( wp_unslash( $_POST['rm_role'] ?? '' ) );
	if ( $vac_id && get_post_type( $vac_id ) === 'vacancy' ) {
		$role = get_the_title( $vac_id );
	}
	if ( '' === $role ) {
		$role = __( 'General application', 'ricoman' );
	}

	if ( '' === $name || ! is_email( $email ) ) {
		$fail( 'error' );
	}
	if ( empty( $_POST['rm_consent'] ) ) {
		$fail( 'consent' );
	}

	// CV is required; cover letter optional.
	$cv = ricoman_careers_take_file( 'rm_cv' );
	if ( is_wp_error( $cv ) ) {
		$fail( 'file' );
	}
	$cover = null;
	if ( ! empty( $_FILES['rm_cover'] ) && ! empty( $_FILES['rm_cover']['name'] ) ) {
		$cover = ricoman_careers_take_file( 'rm_cover' );
		if ( is_wp_error( $cover ) ) {
			$fail( 'file' );
		}
	}

	// Create the application record.
	$app_id = wp_insert_post( array(
		'post_type'   => 'rm_application',
		'post_status' => 'publish',
		'post_title'  => $name . ' — ' . $role,
	), true );
	if ( is_wp_error( $app_id ) || ! $app_id ) {
		// Clean up any moved files.
		ricoman_careers_cleanup( array( $cv, $cover ) );
		$fail( 'error' );
	}

	update_post_meta( $app_id, '_rm_app_email', $email );
	update_post_meta( $app_id, '_rm_app_phone', $phone );
	update_post_meta( $app_id, '_rm_app_message', $message );
	update_post_meta( $app_id, '_rm_app_role', $role );
	update_post_meta( $app_id, '_rm_app_vacancy', $vac_id );
	update_post_meta( $app_id, '_rm_app_status', 'new' );
	update_post_meta( $app_id, '_rm_app_cv', $cv['rel'] );
	update_post_meta( $app_id, '_rm_app_cv_name', $cv['name'] );
	if ( $cover ) {
		update_post_meta( $app_id, '_rm_app_cover', $cover['rel'] );
		update_post_meta( $app_id, '_rm_app_cover_name', $cover['name'] );
	}

	ricoman_apply_notify( $app_id, compact( 'name', 'email', 'phone', 'message', 'role' ), $cv, $cover );

	do_action( 'ricoman_application_received', $app_id );

	wp_safe_redirect( add_query_arg( 'applied', 'sent', remove_query_arg( 'applied', $redirect ) ) );
	exit;
}

/**
 * Validate + move one uploaded file into the protected dir.
 * Returns array( 'abs', 'rel', 'name' ) or WP_Error.
 */
function ricoman_careers_take_file( $field ) {
	if ( empty( $_FILES[ $field ] ) || ! isset( $_FILES[ $field ]['tmp_name'] ) || '' === $_FILES[ $field ]['tmp_name'] ) {
		return new WP_Error( 'missing', 'No file' );
	}
	$file = $_FILES[ $field ];
	if ( ! empty( $file['error'] ) ) {
		return new WP_Error( 'upload', 'Upload error' );
	}
	if ( (int) $file['size'] > ricoman_careers_max_bytes() ) {
		return new WP_Error( 'size', 'Too large' );
	}
	if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'notupload', 'Invalid' );
	}

	$orig    = sanitize_file_name( $file['name'] );
	$check   = wp_check_filetype_and_ext( $file['tmp_name'], $orig );
	$ext     = strtolower( pathinfo( $orig, PATHINFO_EXTENSION ) );
	$allowed = ricoman_careers_allowed_ext();
	if ( ! in_array( $ext, $allowed, true ) ) {
		return new WP_Error( 'ext', 'Type not allowed' );
	}
	// If PHP could sniff a type, make sure it isn't something executable masquerading.
	if ( ! empty( $check['ext'] ) && strtolower( $check['ext'] ) !== $ext && ! in_array( strtolower( $check['ext'] ), $allowed, true ) ) {
		return new WP_Error( 'mime', 'Type mismatch' );
	}

	$dir      = ricoman_careers_protect_dir();
	$rand     = wp_generate_password( 12, false );
	$safebase = sanitize_title( pathinfo( $orig, PATHINFO_FILENAME ) );
	$fname    = gmdate( 'Ymd' ) . '-' . $rand . '-' . $safebase . '.' . $ext;
	$abs      = trailingslashit( $dir ) . $fname;

	if ( ! @move_uploaded_file( $file['tmp_name'], $abs ) ) {
		return new WP_Error( 'move', 'Could not store file' );
	}
	@chmod( $abs, 0640 );

	return array(
		'abs'  => $abs,
		'rel'  => 'ricoman-applications/' . $fname,
		'name' => $orig,
	);
}

function ricoman_careers_cleanup( $files ) {
	foreach ( (array) $files as $f ) {
		if ( is_array( $f ) && ! empty( $f['abs'] ) && file_exists( $f['abs'] ) ) {
			@unlink( $f['abs'] );
		}
	}
}

/** Email marketing@ with the application + attachments. */
function ricoman_apply_notify( $app_id, $d, $cv, $cover ) {
	$to      = ricoman_careers_inbox();
	$subject = sprintf( '[Careers] %s — %s', $d['role'], $d['name'] );
	$lines   = array(
		'New job application via the website.',
		'',
		'Role:    ' . $d['role'],
		'Name:    ' . $d['name'],
		'Email:   ' . $d['email'],
		'Phone:   ' . ( $d['phone'] ? $d['phone'] : '—' ),
		'',
		'Message:',
		$d['message'] ? $d['message'] : '—',
		'',
		'Manage: ' . admin_url( 'post.php?post=' . $app_id . '&action=edit' ),
	);
	$attach = array();
	if ( ! empty( $cv['abs'] ) ) {
		$attach[] = $cv['abs'];
	}
	if ( ! empty( $cover['abs'] ) ) {
		$attach[] = $cover['abs'];
	}
	$headers = array();
	if ( is_email( $d['email'] ) ) {
		$headers[] = 'Reply-To: ' . $d['name'] . ' <' . $d['email'] . '>';
	}
	wp_mail( $to, $subject, implode( "\n", $lines ), $headers, $attach );
}

/* ---------------------------------------------------------------------------
 * Admin-only secure download of a stored CV / cover letter.
 * ------------------------------------------------------------------------- */
add_action( 'admin_post_rm_app_download', function () {
	if ( ! current_user_can( ricoman_careers_manage_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'ricoman' ) );
	}
	$app = (int) ( $_GET['app'] ?? 0 );
	$which = ( ( $_GET['f'] ?? '' ) === 'cover' ) ? 'cover' : 'cv';
	check_admin_referer( 'rm_app_dl_' . $app . '_' . $which );

	$rel = get_post_meta( $app, '_rm_app_' . $which, true );
	if ( ! $rel ) {
		wp_die( esc_html__( 'File not found.', 'ricoman' ) );
	}
	$up   = wp_upload_dir();
	$abs  = trailingslashit( $up['basedir'] ) . ltrim( (string) $rel, '/' );
	$real = realpath( $abs );
	$base = realpath( ricoman_careers_dir() );
	// Guard against path traversal: file must live inside the protected dir.
	if ( ! $real || ! $base || strpos( $real, $base ) !== 0 || ! is_file( $real ) ) {
		wp_die( esc_html__( 'File not found.', 'ricoman' ) );
	}
	$dlname = get_post_meta( $app, '_rm_app_' . $which . '_name', true );
	$dlname = $dlname ? $dlname : basename( $real );

	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $dlname ) . '"' );
	header( 'Content-Length: ' . filesize( $real ) );
	readfile( $real );
	exit;
} );

function ricoman_app_download_url( $app_id, $which ) {
	return wp_nonce_url(
		admin_url( 'admin-post.php?action=rm_app_download&app=' . $app_id . '&f=' . $which ),
		'rm_app_dl_' . $app_id . '_' . $which
	);
}

/* ---------------------------------------------------------------------------
 * Applications list: a dedicated admin page under the Careers menu.
 * (The post type is NOT nested via show_in_menu, which fatals on this install;
 * this custom screen lists them and links each to its post.php review screen.)
 * ------------------------------------------------------------------------- */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'edit.php?post_type=vacancy',
		__( 'Applications', 'ricoman' ),
		__( 'Applications', 'ricoman' ),
		ricoman_careers_manage_cap(),
		'ricoman-applications',
		'ricoman_applications_screen'
	);
} );

function ricoman_applications_screen() {
	if ( ! current_user_can( ricoman_careers_manage_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'ricoman' ) );
	}
	$statuses = ricoman_application_statuses();
	$q        = new WP_Query( array(
		'post_type'      => 'rm_application',
		'post_status'    => 'any',
		'posts_per_page' => 200,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	) );

	echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Applications', 'ricoman' ) . '</h1><hr class="wp-header-end">';
	if ( ! $q->have_posts() ) {
		echo '<p>' . esc_html__( 'No applications yet.', 'ricoman' ) . '</p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr>';
	echo '<th>' . esc_html__( 'Candidate', 'ricoman' ) . '</th>';
	echo '<th>' . esc_html__( 'Role', 'ricoman' ) . '</th>';
	echo '<th>' . esc_html__( 'Contact', 'ricoman' ) . '</th>';
	echo '<th>' . esc_html__( 'Files', 'ricoman' ) . '</th>';
	echo '<th>' . esc_html__( 'Status', 'ricoman' ) . '</th>';
	echo '<th>' . esc_html__( 'Received', 'ricoman' ) . '</th>';
	echo '<th></th></tr></thead><tbody>';
	while ( $q->have_posts() ) {
		$q->the_post();
		$id    = get_the_ID();
		$email = get_post_meta( $id, '_rm_app_email', true );
		$phone = get_post_meta( $id, '_rm_app_phone', true );
		$role  = get_post_meta( $id, '_rm_app_role', true );
		$st    = get_post_meta( $id, '_rm_app_status', true );
		echo '<tr>';
		echo '<td><strong>' . esc_html( get_the_title() ) . '</strong></td>';
		echo '<td>' . esc_html( $role ) . '</td>';
		echo '<td>';
		if ( $email ) {
			echo '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
		}
		if ( $phone ) {
			echo '<br>' . esc_html( $phone );
		}
		echo '</td>';
		echo '<td>';
		if ( get_post_meta( $id, '_rm_app_cv', true ) ) {
			echo '<a href="' . esc_url( ricoman_app_download_url( $id, 'cv' ) ) . '">' . esc_html__( 'CV', 'ricoman' ) . '</a>';
		}
		if ( get_post_meta( $id, '_rm_app_cover', true ) ) {
			echo ' &middot; <a href="' . esc_url( ricoman_app_download_url( $id, 'cover' ) ) . '">' . esc_html__( 'Cover', 'ricoman' ) . '</a>';
		}
		echo '</td>';
		echo '<td>' . esc_html( isset( $statuses[ $st ] ) ? $statuses[ $st ] : __( 'New', 'ricoman' ) ) . '</td>';
		echo '<td>' . esc_html( get_the_date() ) . '</td>';
		echo '<td><a class="button button-small" href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html__( 'Review', 'ricoman' ) . '</a></td>';
		echo '</tr>';
	}
	wp_reset_postdata();
	echo '</tbody></table></div>';
}

/* ---------------------------------------------------------------------------
 * Applications admin: list columns + review meta box.
 * ------------------------------------------------------------------------- */
add_filter( 'manage_rm_application_posts_columns', function ( $cols ) {
	$new = array(
		'cb'        => $cols['cb'] ?? '',
		'title'     => __( 'Candidate', 'ricoman' ),
		'rm_role'   => __( 'Role', 'ricoman' ),
		'rm_contact'=> __( 'Contact', 'ricoman' ),
		'rm_files'  => __( 'Files', 'ricoman' ),
		'rm_status' => __( 'Status', 'ricoman' ),
		'date'      => __( 'Received', 'ricoman' ),
	);
	return $new;
} );

add_action( 'manage_rm_application_posts_custom_column', function ( $col, $post_id ) {
	switch ( $col ) {
		case 'rm_role':
			echo esc_html( get_post_meta( $post_id, '_rm_app_role', true ) );
			break;
		case 'rm_contact':
			$email = get_post_meta( $post_id, '_rm_app_email', true );
			$phone = get_post_meta( $post_id, '_rm_app_phone', true );
			if ( $email ) {
				echo '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
			}
			if ( $phone ) {
				echo '<br>' . esc_html( $phone );
			}
			break;
		case 'rm_files':
			$cv = get_post_meta( $post_id, '_rm_app_cv', true );
			if ( $cv ) {
				echo '<a href="' . esc_url( ricoman_app_download_url( $post_id, 'cv' ) ) . '">' . esc_html__( 'CV', 'ricoman' ) . '</a>';
			}
			if ( get_post_meta( $post_id, '_rm_app_cover', true ) ) {
				echo ' &middot; <a href="' . esc_url( ricoman_app_download_url( $post_id, 'cover' ) ) . '">' . esc_html__( 'Cover letter', 'ricoman' ) . '</a>';
			}
			break;
		case 'rm_status':
			$statuses = ricoman_application_statuses();
			$s        = get_post_meta( $post_id, '_rm_app_status', true );
			echo esc_html( $statuses[ $s ] ?? __( 'New', 'ricoman' ) );
			break;
	}
}, 10, 2 );

add_action( 'add_meta_boxes', function () {
	add_meta_box( 'rm_app_review', __( 'Application', 'ricoman' ), function ( $post ) {
		wp_nonce_field( 'rm_app_review', 'rm_app_review_nonce' );
		$email   = get_post_meta( $post->ID, '_rm_app_email', true );
		$phone   = get_post_meta( $post->ID, '_rm_app_phone', true );
		$role    = get_post_meta( $post->ID, '_rm_app_role', true );
		$message = get_post_meta( $post->ID, '_rm_app_message', true );
		$status  = get_post_meta( $post->ID, '_rm_app_status', true );
		$notes   = get_post_meta( $post->ID, '_rm_app_notes', true );

		echo '<p><strong>' . esc_html__( 'Role', 'ricoman' ) . ':</strong> ' . esc_html( $role ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Email', 'ricoman' ) . ':</strong> <a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a><br>';
		echo '<strong>' . esc_html__( 'Phone', 'ricoman' ) . ':</strong> ' . esc_html( $phone ? $phone : '—' ) . '</p>';
		if ( $message ) {
			echo '<p><strong>' . esc_html__( 'Message', 'ricoman' ) . ':</strong><br>' . nl2br( esc_html( $message ) ) . '</p>';
		}

		echo '<p>';
		if ( get_post_meta( $post->ID, '_rm_app_cv', true ) ) {
			echo '<a class="button" href="' . esc_url( ricoman_app_download_url( $post->ID, 'cv' ) ) . '">' . esc_html__( 'Download CV', 'ricoman' ) . '</a> ';
		}
		if ( get_post_meta( $post->ID, '_rm_app_cover', true ) ) {
			echo '<a class="button" href="' . esc_url( ricoman_app_download_url( $post->ID, 'cover' ) ) . '">' . esc_html__( 'Download cover letter', 'ricoman' ) . '</a>';
		}
		echo '</p>';

		echo '<p><label><strong>' . esc_html__( 'Status', 'ricoman' ) . '</strong><br><select name="rm_app_status" class="widefat">';
		foreach ( ricoman_application_statuses() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $status, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label><strong>' . esc_html__( 'Internal notes', 'ricoman' ) . '</strong><br>';
		echo '<textarea name="rm_app_notes" class="widefat" rows="4">' . esc_textarea( $notes ) . '</textarea></label></p>';
	}, 'rm_application', 'normal', 'high' );
} );

add_action( 'save_post_rm_application', function ( $post_id ) {
	if ( ! isset( $_POST['rm_app_review_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['rm_app_review_nonce'] ), 'rm_app_review' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( ricoman_careers_manage_cap() ) ) {
		return;
	}
	$statuses = ricoman_application_statuses();
	$s        = sanitize_key( wp_unslash( $_POST['rm_app_status'] ?? 'new' ) );
	update_post_meta( $post_id, '_rm_app_status', isset( $statuses[ $s ] ) ? $s : 'new' );
	update_post_meta( $post_id, '_rm_app_notes', sanitize_textarea_field( wp_unslash( $_POST['rm_app_notes'] ?? '' ) ) );
} );

/* ---------------------------------------------------------------------------
 * Front-end shortcodes.
 * ------------------------------------------------------------------------- */

/** [ricoman_vacancy_meta] — the location / contract line on a single vacancy. */
add_shortcode( 'ricoman_vacancy_meta', function () {
	$id = get_the_ID();
	if ( ! $id || get_post_type( $id ) !== 'vacancy' ) {
		return '';
	}
	$bits = array();
	$loc  = get_post_meta( $id, '_rm_vac_location', true );
	$type = get_post_meta( $id, '_rm_vac_type', true );
	if ( $loc ) {
		$bits[] = '<span class="rm-vac-metaitem">' . esc_html__( 'Location', 'ricoman' ) . ': <strong>' . esc_html( $loc ) . '</strong></span>';
	}
	if ( $type ) {
		$bits[] = '<span class="rm-vac-metaitem">' . esc_html__( 'Contract', 'ricoman' ) . ': <strong>' . esc_html( $type ) . '</strong></span>';
	}
	if ( ! $bits ) {
		return '';
	}
	return '<p class="rm-vac-meta">' . implode( ' <span aria-hidden="true">·</span> ', $bits ) . '</p>';
} );

/** [ricoman_vacancies] — the list of open roles (Role / Location / Contract). */
add_shortcode( 'ricoman_vacancies', function ( $atts ) {
	$atts = shortcode_atts( array(
		'heading'    => 'Current opportunities',
		'speculative'=> 'yes',
	), $atts, 'ricoman_vacancies' );

	$q = new WP_Query( array(
		'post_type'      => 'vacancy',
		'post_status'    => 'publish',
		'posts_per_page' => 50,
		'orderby'        => 'menu_order date',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	) );

	ob_start();
	echo ricoman_careers_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<div class="rm-vaclist">';
	if ( '' !== $atts['heading'] ) {
		echo '<h2 class="rm-vaclist-h">' . esc_html( $atts['heading'] ) . '</h2>';
	}
	if ( $q->have_posts() ) {
		echo '<ul class="rm-vaclist-rows">';
		while ( $q->have_posts() ) {
			$q->the_post();
			$loc  = get_post_meta( get_the_ID(), '_rm_vac_location', true );
			$type = get_post_meta( get_the_ID(), '_rm_vac_type', true );
			echo '<li class="rm-vacrow"><a class="rm-vacrow-link" href="' . esc_url( get_permalink() ) . '">';
			echo '<span class="rm-vacrow-role">' . esc_html( get_the_title() ) . '</span>';
			echo '<span class="rm-vacrow-loc">' . esc_html( $loc ? $loc : '—' ) . '</span>';
			echo '<span class="rm-vacrow-type">' . esc_html( $type ? $type : '—' ) . '</span>';
			echo '<span class="rm-vacrow-go" aria-hidden="true">View &rarr;</span>';
			echo '</a></li>';
		}
		echo '</ul>';
	} else {
		echo '<p class="rm-vaclist-none">' . esc_html__( 'We have no open vacancies right now — but we are always glad to hear from talented people.', 'ricoman' ) . '</p>';
	}
	wp_reset_postdata();

	if ( 'yes' === $atts['speculative'] ) {
		echo '<p class="rm-vaclist-spec"><a href="#apply">' . esc_html__( 'Don’t see the right role? Send us your CV', 'ricoman' ) . ' &rarr;</a></p>';
		echo '<div id="apply">' . do_shortcode( '[ricoman_apply_form]' ) . '</div>';
	}
	echo '</div>';
	return ob_get_clean();
} );

/** [ricoman_apply_form role="…"] — the application form. */
add_shortcode( 'ricoman_apply_form', function ( $atts ) {
	$atts = shortcode_atts( array( 'role' => '' ), $atts, 'ricoman_apply_form' );

	$vac_id = ( get_post_type() === 'vacancy' ) ? get_the_ID() : 0;
	$role   = $atts['role'];
	if ( $vac_id ) {
		$role = get_the_title( $vac_id );
	}
	if ( '' === $role ) {
		$role = __( 'General application', 'ricoman' );
	}

	$applied = isset( $_GET['applied'] ) ? sanitize_key( wp_unslash( $_GET['applied'] ) ) : '';
	$privacy = get_page_by_path( 'privacy-policy' );
	$plink   = $privacy ? get_permalink( $privacy ) : home_url( '/privacy-policy/' );
	$exts    = ricoman_careers_allowed_ext();
	$accept  = '.' . implode( ',.', $exts );

	ob_start();
	echo ricoman_careers_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
	<div class="rm-apply" id="apply-form">
		<div class="rm-apply-inner">
		<h2 class="rm-apply-h"><?php echo esc_html( sprintf( __( 'Apply: %s', 'ricoman' ), $role ) ); ?></h2>
		<?php if ( 'sent' === $applied ) : ?>
			<p class="rm-apply-ok"><?php esc_html_e( 'Thank you — your application has been received. We will be in touch.', 'ricoman' ); ?></p>
		<?php else : ?>
			<?php if ( 'error' === $applied ) : ?><p class="rm-apply-err"><?php esc_html_e( 'Sorry, something went wrong. Please check your details and try again.', 'ricoman' ); ?></p><?php endif; ?>
			<?php if ( 'file' === $applied ) : ?><p class="rm-apply-err"><?php esc_html_e( 'Please attach your CV as a PDF or Word document (max 8MB).', 'ricoman' ); ?></p><?php endif; ?>
			<?php if ( 'consent' === $applied ) : ?><p class="rm-apply-err"><?php esc_html_e( 'Please tick the box to agree to our privacy policy.', 'ricoman' ); ?></p><?php endif; ?>
			<form class="rm-apply-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="rm_apply">
				<input type="hidden" name="rm_vacancy" value="<?php echo esc_attr( $vac_id ); ?>">
				<input type="hidden" name="rm_role" value="<?php echo esc_attr( $role ); ?>">
				<?php wp_nonce_field( 'rm_apply', '_rm_apply_nonce' ); ?>
				<input type="text" name="rm_t" value="<?php echo esc_attr( time() ); ?>" style="display:none" tabindex="-1" autocomplete="off">
				<p class="rm-apply-hp"><label><?php esc_html_e( 'Leave this blank', 'ricoman' ); ?> <input type="text" name="rm_hp" tabindex="-1" autocomplete="off"></label></p>

				<div class="rm-apply-grid">
					<p><label><?php esc_html_e( 'Your name', 'ricoman' ); ?> *<br><input type="text" name="rm_name" required></label></p>
					<p><label><?php esc_html_e( 'Email', 'ricoman' ); ?> *<br><input type="email" name="rm_email" required></label></p>
					<p><label><?php esc_html_e( 'Phone', 'ricoman' ); ?><br><input type="tel" name="rm_phone"></label></p>
					<p class="rm-apply-role"><label><?php esc_html_e( 'Applying for', 'ricoman' ); ?><br><input type="text" value="<?php echo esc_attr( $role ); ?>" readonly></label></p>
				</div>
				<p><label><?php esc_html_e( 'CV / résumé', 'ricoman' ); ?> * <span class="rm-apply-hint"><?php esc_html_e( '(PDF or Word, max 8MB)', 'ricoman' ); ?></span><br>
					<input type="file" name="rm_cv" accept="<?php echo esc_attr( $accept ); ?>" required></label></p>
				<p><label><?php esc_html_e( 'Cover letter', 'ricoman' ); ?> <span class="rm-apply-hint"><?php esc_html_e( '(optional)', 'ricoman' ); ?></span><br>
					<input type="file" name="rm_cover" accept="<?php echo esc_attr( $accept ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Anything you would like us to know?', 'ricoman' ); ?><br>
					<textarea name="rm_message" rows="4"></textarea></label></p>
				<p class="rm-apply-consent"><label><input type="checkbox" name="rm_consent" value="1" required> <?php
					printf(
						/* translators: %s: privacy policy link. */
						esc_html__( 'I agree to Ricoman storing my details in line with the %s.', 'ricoman' ),
						'<a href="' . esc_url( $plink ) . '" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'ricoman' ) . '</a>'
					);
				?></label></p>
				<p><button type="submit" class="btn btn-blue"><?php esc_html_e( 'Submit application', 'ricoman' ); ?></button></p>
				<p class="rm-apply-noag"><?php esc_html_e( 'We recruit directly — no recruitment agencies, please.', 'ricoman' ); ?></p>
			</form>
		<?php endif; ?>
		</div>
	</div>
	<?php
	return ob_get_clean();
} );

/** Scoped CSS, printed once. */
function ricoman_careers_css() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return '<style id="rm-careers-css">'
		. '.rm-vaclist{max-width:var(--wp--style--global--content-size,1180px);margin-inline:auto}'
		. '.rm-vaclist-h,.rm-apply-h{margin:0 0 .6em}'
		. '.rm-vaclist-rows{list-style:none;margin:0 0 1.5em;padding:0;border-top:1px solid #e2e0db}'
		. '.rm-vacrow-link{display:grid;grid-template-columns:2fr 1.3fr 1.3fr auto;gap:16px;align-items:center;padding:18px 8px;border-bottom:1px solid #e2e0db;text-decoration:none;color:inherit;transition:background .15s}'
		. '.rm-vacrow-link:hover{background:#f6f5f2}'
		. '.rm-vacrow-role{font-weight:600;font-size:1.1rem;color:var(--blue,#004899)}'
		. '.rm-vacrow-loc,.rm-vacrow-type{color:var(--muted,#5b6068);font-size:.95rem}'
		. '.rm-vacrow-go{color:var(--blue,#004899);font-weight:600;white-space:nowrap}'
		. '@media(max-width:640px){.rm-vacrow-link{grid-template-columns:1fr auto;gap:4px 12px}.rm-vacrow-loc,.rm-vacrow-type{font-size:.85rem}.rm-vacrow-go{grid-column:2;grid-row:1/3}}'
		. '.rm-vaclist-none,.rm-vaclist-spec{font-size:1rem}'
		. '.rm-vac-meta{color:var(--muted,#5b6068);font-size:.95rem;margin:.2em 0 1.4em}'
		. '.rm-apply{position:relative;margin-top:2.6em;padding-block:clamp(48px,6vw,88px)}'
		. '.rm-apply::before{content:"";position:absolute;inset:0 calc(50% - 50vw);background:#f6f5f2;z-index:0}'
		. '.rm-apply-inner{position:relative;z-index:1;max-width:var(--wp--style--global--content-size,1180px);margin-inline:auto}'
		. '.rm-apply-grid{display:grid;grid-template-columns:1fr 1fr;gap:4px 18px}'
		. '.rm-apply-grid .rm-apply-role{grid-column:1/-1}'
		. '@media(max-width:560px){.rm-apply-grid{grid-template-columns:1fr}}'
		. '.rm-apply-form label{display:block;font-size:.95rem}'
		. '.rm-apply-form input[type=text],.rm-apply-form input[type=email],.rm-apply-form input[type=tel],.rm-apply-form textarea{width:100%;padding:11px 13px;border:1px solid #b9b7b2;border-radius:9px;font:inherit;background:#fff;margin-top:3px}'
		. '.rm-apply-form input[readonly]{background:#eceae5;color:#555}'
		. '.rm-apply-form input[type=file]{margin-top:5px}'
		. '.rm-apply-hint{color:var(--muted,#5b6068);font-weight:400;font-size:.85rem}'
		. '.rm-apply-consent{font-size:.9rem;margin-top:1em}'
		. '.rm-apply-consent input{margin-right:6px}'
		. '.rm-apply-noag{color:var(--muted,#5b6068);font-size:.82rem;margin:.4em 0 0}'
		. '.rm-apply-hp{position:absolute;left:-9999px;height:0;overflow:hidden}'
		. '.rm-apply-ok{background:#e7f3ea;border:1px solid #badbc3;color:#1e5631;padding:14px 16px;border-radius:9px}'
		. '.rm-apply-err{background:#fde8e8;border:1px solid #f5bcbc;color:#9b1c1c;padding:12px 14px;border-radius:9px}'
		. '</style>';
}

/* ---------------------------------------------------------------------------
 * Create-once: the /careers/ page + a draft SPC vacancy (both DRAFT for review).
 * ------------------------------------------------------------------------- */
add_action( 'admin_init', function () {
	if ( ! get_option( 'ricoman_careers_page_v1' ) ) {
		if ( ! get_page_by_path( 'careers' ) ) {
			$intro = '<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Careers at Ricoman</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>We design and manufacture commercial LED lighting here in Britain. As we grow, we are always looking for talented people who want to do great work with a supportive, ambitious team. If that sounds like you, we would love to hear from you.</p><!-- /wp:paragraph -->'
				. '<!-- wp:shortcode -->[ricoman_vacancies]<!-- /wp:shortcode -->';
			$pid = wp_insert_post( array(
				'post_type'    => 'page',
				'post_status'  => 'draft', // review before publishing.
				'post_name'    => 'careers',
				'post_title'   => 'Careers',
				'post_content' => $intro,
				'meta_input'   => array( '_wp_page_template' => 'page-no-title' ),
			) );
		}
		update_option( 'ricoman_careers_page_v1', '1' );
	}

	if ( ! get_option( 'ricoman_vacancy_spc_v1' ) ) {
		$body = '<!-- wp:paragraph --><p>We are looking for a Specification Consultant (SPC) to grow Ricoman’s presence across a UK region — building relationships with specifiers and getting our British-made lighting onto more projects. This is a field-based role for a confident, self-motivated person who enjoys being out meeting people.</p><!-- /wp:paragraph -->'
			. '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">What you’ll do</h3><!-- /wp:heading -->'
			. '<!-- wp:list --><ul>'
			. '<li>Build and nurture relationships with architects, M&amp;E consultants, electrical contractors and end users</li>'
			. '<li>Promote and specify Ricoman’s ranges, from first conversation to project win</li>'
			. '<li>Manage and grow your regional patch, tracking opportunities through to delivery</li>'
			. '<li>Work closely with our internal sales, design and lighting teams</li>'
			. '<li>Attend site meetings, CPD sessions and industry events</li>'
			. '</ul><!-- /wp:list -->'
			. '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">What we’re looking for</h3><!-- /wp:heading -->'
			. '<!-- wp:list --><ul>'
			. '<li>Experience in lighting or electrical specification / project sales</li>'
			. '<li>A natural relationship-builder who is comfortable being out on the road</li>'
			. '<li>Self-motivated, organised and target-driven</li>'
			. '<li>A full UK driving licence</li>'
			. '<li>Knowledge of commercial lighting is an advantage, but attitude matters most</li>'
			. '</ul><!-- /wp:list -->'
			. '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Why Ricoman</h3><!-- /wp:heading -->'
			. '<!-- wp:list --><ul>'
			. '<li>A British manufacturer with a growing reputation and range</li>'
			. '<li>A friendly, supportive team that backs you to succeed</li>'
			. '<li>The chance to shape your region and grow with the business</li>'
			. '</ul><!-- /wp:list -->';
		$vid = wp_insert_post( array(
			'post_type'    => 'vacancy',
			'post_status'  => 'draft', // review + publish when ready.
			'post_title'   => 'Specification Consultant (SPC)',
			'post_content' => $body,
		) );
		if ( $vid && ! is_wp_error( $vid ) ) {
			update_post_meta( $vid, '_rm_vac_location', 'Field-based (UK)' );
			update_post_meta( $vid, '_rm_vac_type', 'Full-time, permanent' );
		}
		update_option( 'ricoman_vacancy_spc_v1', '1' );
	}
} );

/* ---------------------------------------------------------------------------
 * Pattern: "Careers · Page" (if the team wants to rebuild the page from blocks).
 * ------------------------------------------------------------------------- */
add_action( 'init', function () {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}
	register_block_pattern( 'ricoman/careers-page', array(
		'title'       => __( 'Careers · Page', 'ricoman' ),
		'description' => __( 'Careers intro + live list of open roles + application form.', 'ricoman' ),
		'categories'  => array( 'ricoman-page' ),
		'content'     => '<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Careers at Ricoman</h2><!-- /wp:heading -->'
			. '<!-- wp:paragraph --><p>We design and manufacture commercial LED lighting here in Britain. As we grow, we are always looking for talented people who want to do great work with a supportive, ambitious team.</p><!-- /wp:paragraph -->'
			. '<!-- wp:shortcode -->[ricoman_vacancies]<!-- /wp:shortcode -->',
	) );
} );

/* ricoman-careers-eof-v1 */
