<?php
/**
 * Test quote form: [northline_quote_form]. Requests are stored for the administrator; nothing is emailed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NL_LIMIT = 10; // Saved requests per IP per 10 minutes.

add_action( 'template_redirect', function () {
	if ( is_page( 'request-a-quote' ) && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ! $_POST && (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0 ) {
		$GLOBALS['nl_form'] = array( 'errors' => array( 'The upload was too large. Attach up to 3 photos of 5 MB each.' ), 'data' => array() );
		return;
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['nl_quote'] ) || ! is_array( $_POST['nl_quote'] ) ) {
		return;
	}
	$raw = wp_unslash( $_POST['nl_quote'] );
	$get = function ( $key ) use ( $raw ) {
		return isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? trim( $raw[ $key ] ) : '';
	};
	$data = array(
		'name'    => sanitize_text_field( $get( 'name' ) ),
		'email'   => sanitize_email( $get( 'email' ) ),
		'phone'   => sanitize_text_field( $get( 'phone' ) ),
		'service' => sanitize_key( $get( 'service' ) ),
		'message' => sanitize_textarea_field( $get( 'message' ) ),
		'consent' => '1' === $get( 'consent' ),
	);

	$errors = array();
	// https://developer.wordpress.org/apis/security/nonces/
	if ( ! isset( $_POST['nl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nl_nonce'] ), 'nl_quote' ) ) {
		$errors[] = 'The form expired. Send it again.';
	}
	if ( '' === $data['name'] || mb_strlen( $data['name'] ) > 100 ) {
		$errors[] = 'Enter your name, up to 100 characters.';
	}
	if ( ! is_email( $data['email'] ) || $data['email'] !== $get( 'email' ) ) {
		$errors[] = 'Enter a valid email address.';
	}
	if ( mb_strlen( $data['phone'] ) > 30 ) {
		$errors[] = 'Keep the phone number under 30 characters.';
	}
	if ( ! isset( NL_SERVICES[ $data['service'] ] ) ) {
		$errors[] = 'Choose a service.';
	}
	if ( '' === $data['message'] || mb_strlen( $data['message'] ) > 2000 ) {
		$errors[] = 'Describe the job, up to 2000 characters.';
	}
	if ( ! $data['consent'] ) {
		$errors[] = 'Tick the box so we can store your request.';
	}

	list( $photos, $photo_errors ) = nl_check_photos();
	$errors = array_merge( $errors, $photo_errors );

	$bucket = 'nl_rate_' . wp_hash( $_SERVER['REMOTE_ADDR'] ?? '' );
	$count  = (int) get_transient( $bucket );
	if ( ! $errors && $count >= NL_LIMIT ) {
		$errors[] = 'Too many requests. Try again in 10 minutes.';
	}

	// Honeypot: people never see this field. Bots get the same redirect, nothing is stored.
	$is_bot = '' !== $get( 'website' );

	if ( ! $errors && ! $is_bot ) {
		// Files first, record second: a failure at either step leaves neither behind.
		$stored = nl_store_photos( $photos );
		$id     = null === $stored ? 0 : wp_insert_post( wp_slash( array(
			'post_type'    => 'quote_request',
			'post_status'  => 'private',
			'post_title'   => $data['name'] . ', ' . NL_SERVICES[ $data['service'] ],
			'post_content' => "Email: {$data['email']}\nPhone: {$data['phone']}\nService: " . NL_SERVICES[ $data['service'] ] . "\nConsent to store: yes\nPhotos: " . count( $stored ) . "\n\n" . esc_html( $data['message'] ),
		) ) );
		if ( $id && $stored && ! add_post_meta( $id, '_nl_photos', $stored, true ) ) {
			wp_delete_post( $id, true );
			$id = 0;
		}
		if ( ! $id ) {
			nl_delete_photos( (array) $stored );
			$errors[] = 'The request could not be saved. Try again.';
		} else {
			set_transient( $bucket, $count + 1, 10 * MINUTE_IN_SECONDS );
		}
	}

	if ( $errors ) {
		$GLOBALS['nl_form'] = array( 'errors' => $errors, 'data' => $data );
		return;
	}
	wp_safe_redirect( add_query_arg( 'sent', '1', get_permalink() ), 303 );
	exit;
} );

add_shortcode( 'northline_quote_form', function () {
	if ( isset( $_GET['sent'] ) ) {
		return '<div class="nl-done" role="status"><h2>Test request received</h2><p>Your request was saved on this local test site. No email was sent and no quote will follow.</p><p><a href="' . esc_url( home_url( '/projects/' ) ) . '">View Projects</a></p></div>';
	}
	$data    = $GLOBALS['nl_form']['data'] ?? array();
	$errors  = $GLOBALS['nl_form']['errors'] ?? array();
	$value   = function ( $key ) use ( $data ) {
		return esc_attr( $data[ $key ] ?? '' );
	};
	$service = $data['service'] ?? ( isset( $_GET['service'] ) && is_string( $_GET['service'] ) ? sanitize_key( $_GET['service'] ) : '' );

	ob_start();
	if ( $errors ) {
		if ( ! empty( $_FILES['nl_photos']['name'][0] ) ) {
			$errors[] = 'Nothing was saved. Choose your photos again before sending.';
		}
		echo '<ul class="nl-errors" role="alert">';
		foreach ( $errors as $error ) {
			echo '<li>' . esc_html( $error ) . '</li>';
		}
		echo '</ul>';
	}
	?>
	<form class="nl-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( get_permalink() ); ?>">
		<p>Test form: requests stay on this local site.</p>
		<?php wp_nonce_field( 'nl_quote', 'nl_nonce' ); ?>
		<label>Name <input name="nl_quote[name]" autocomplete="name" maxlength="100" required value="<?php echo $value( 'name' ); // phpcs:ignore ?>"></label>
		<label>Email <input type="email" name="nl_quote[email]" autocomplete="email" required value="<?php echo $value( 'email' ); // phpcs:ignore ?>"></label>
		<label>Phone (optional) <input type="tel" name="nl_quote[phone]" autocomplete="tel" maxlength="30" value="<?php echo $value( 'phone' ); // phpcs:ignore ?>"></label>
		<label>Service
			<select name="nl_quote[service]" required>
				<option value="">Choose a service</option>
				<?php foreach ( NL_SERVICES as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $service, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label>About the job <textarea name="nl_quote[message]" rows="5" maxlength="2000" required><?php echo esc_textarea( $data['message'] ?? '' ); ?></textarea></label>
		<label>Photos of your current space (optional)
			<input type="file" name="nl_photos[]" multiple accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" aria-describedby="nl-photos-hint">
		</label>
		<p id="nl-photos-hint" class="nl-hint">Up to 3 photos. JPG, PNG, or WebP, 5 MB per file.</p>
		<label class="nl-check"><input type="checkbox" name="nl_quote[consent]" value="1" required <?php checked( ! empty( $data['consent'] ) ); ?>> Store my details to answer this request.</label>
		<label class="nl-hp" aria-hidden="true">Website <input name="nl_quote[website]" tabindex="-1" autocomplete="off"></label>
		<button type="submit">Send test request</button>
	</form>
	<?php
	return ob_get_clean();
} );
