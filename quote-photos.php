<?php
/**
 * Private photos attached to quote requests.
 *
 * Files live outside the web root, so no URL reaches them directly. The only way out is
 * nl_send_photo(), which checks the capability on every request.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NL_PHOTO_MAX_FILES = 3;
const NL_PHOTO_MAX_BYTES = 5 * 1024 * 1024;
const NL_PHOTO_TYPES     = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );

function nl_photo_dir() {
	// ABSPATH is the web root (app/public in Local); its parent is not served.
	return defined( 'NL_PRIVATE_DIR' ) ? NL_PRIVATE_DIR : dirname( untrailingslashit( ABSPATH ) ) . '/northline-private';
}

/** Returns array( $photos, $errors ). Nothing is written to disk here. */
function nl_check_photos() {
	$files  = $_FILES['nl_photos'] ?? null;
	$photos = array();
	$errors = array();
	if ( ! $files || ! is_array( $files['error'] ?? null ) ) {
		return array( $photos, $errors );
	}
	$chosen = array_filter( $files['error'], function ( $error ) {
		return UPLOAD_ERR_NO_FILE !== $error;
	} );
	if ( count( $chosen ) > NL_PHOTO_MAX_FILES ) {
		return array( array(), array( 'Attach no more than 3 photos.' ) );
	}
	foreach ( $chosen as $i => $error ) {
		$label = sanitize_file_name( (string) $files['name'][ $i ] );
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			$errors[] = "$label is larger than 5 MB.";
			continue;
		}
		$tmp = (string) $files['tmp_name'][ $i ];
		if ( UPLOAD_ERR_OK !== $error || ! is_uploaded_file( $tmp ) ) {
			$errors[] = "$label did not upload completely. Attach it again.";
			continue;
		}
		if ( filesize( $tmp ) > NL_PHOTO_MAX_BYTES ) {
			$errors[] = "$label is larger than 5 MB.";
			continue;
		}
		// Trust the content, not the browser's type: MIME sniffing, a readable image header and a matching extension.
		$mime      = (string) ( new finfo( FILEINFO_MIME_TYPE ) )->file( $tmp );
		$extension = strtolower( pathinfo( (string) $files['name'][ $i ], PATHINFO_EXTENSION ) );
		if ( ! isset( NL_PHOTO_TYPES[ $mime ] ) || ! in_array( $extension, array( 'jpg', 'jpeg', 'png', 'webp' ), true ) || ! @getimagesize( $tmp ) ) {
			$errors[] = "$label is not a supported photo. Use JPG, PNG, or WebP.";
			continue;
		}
		$photos[] = array( 'tmp' => $tmp, 'mime' => $mime );
	}
	return array( $photos, $errors );
}

/** Moves checked uploads into private storage. All or nothing: returns null and removes partial files on failure. */
function nl_store_photos( array $photos ) {
	$stored = array();
	if ( $photos && ! wp_mkdir_p( nl_photo_dir() ) ) {
		return null;
	}
	foreach ( $photos as $photo ) {
		$name = wp_generate_password( 32, false ) . '.' . NL_PHOTO_TYPES[ $photo['mime'] ];
		if ( ! move_uploaded_file( $photo['tmp'], nl_photo_dir() . '/' . $name ) ) {
			nl_delete_photos( $stored );
			return null;
		}
		$stored[] = array( 'file' => $name, 'mime' => $photo['mime'] );
	}
	return $stored;
}

function nl_delete_photos( array $stored ) {
	foreach ( $stored as $photo ) {
		wp_delete_file( nl_photo_dir() . '/' . basename( $photo['file'] ) );
	}
}

function nl_request_photos( $post_id ) {
	$photos = get_post_meta( $post_id, '_nl_photos', true );
	return is_array( $photos ) ? $photos : array();
}

// Permanently deleting a request removes its files. Moving it to Trash keeps them, so it can be restored.
add_action( 'before_delete_post', function ( $post_id ) {
	if ( 'quote_request' === get_post_type( $post_id ) ) {
		nl_delete_photos( nl_request_photos( $post_id ) );
	}
} );

/* ---------- Access ---------- */

function nl_photo_url( $post_id, $index ) {
	return add_query_arg( array( 'action' => 'nl_photo', 'request' => (int) $post_id, 'n' => (int) $index ), admin_url( 'admin-post.php' ) );
}

function nl_send_photo() {
	$id = isset( $_GET['request'] ) ? absint( $_GET['request'] ) : 0;
	$n  = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
	nocache_headers();
	// Capability first, so the answer does not reveal whether a request or photo exists.
	if ( ! $id || ! current_user_can( 'edit_post', $id ) || 'quote_request' !== get_post_type( $id ) ) {
		wp_die( 'You do not have access to this photo.', 'Access denied', array( 'response' => 403 ) );
	}
	$photo = nl_request_photos( $id )[ $n ] ?? null;
	$path  = $photo ? nl_photo_dir() . '/' . basename( $photo['file'] ) : '';
	if ( ! $photo || ! isset( NL_PHOTO_TYPES[ $photo['mime'] ] ) || ! is_file( $path ) ) {
		wp_die( 'Photo not found.', 'Not found', array( 'response' => 404 ) );
	}
	header( 'Content-Type: ' . $photo['mime'] );
	header( 'Content-Length: ' . filesize( $path ) );
	header( 'Content-Disposition: inline; filename="request-' . $id . '-photo-' . ( $n + 1 ) . '.' . NL_PHOTO_TYPES[ $photo['mime'] ] . '"' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: private, no-store' );
	readfile( $path );
	exit;
}
add_action( 'admin_post_nl_photo', 'nl_send_photo' );
add_action( 'admin_post_nopriv_nl_photo', 'nl_send_photo' ); // Signed-out visitors get the same 403.

add_action( 'add_meta_boxes_quote_request', function () {
	add_meta_box( 'nl-photos', 'Photos of the current space', function ( $post ) {
		$photos = nl_request_photos( $post->ID );
		if ( ! $photos ) {
			echo '<p>No photos were attached.</p>';
			return;
		}
		echo '<p>Select a photo to open it in a new tab.</p><p style="display:flex;flex-wrap:wrap;gap:12px">';
		foreach ( array_keys( $photos ) as $n ) {
			printf(
				'<a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="Photo %2$d" style="display:block;width:180px;height:135px;object-fit:cover;border:1px solid #c3c4c7"></a>',
				esc_url( nl_photo_url( $post->ID, $n ) ),
				(int) $n + 1
			);
		}
		echo '</p>';
	}, 'quote_request', 'normal', 'high' );
} );
