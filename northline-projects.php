<?php
/**
 * Plugin Name: Northline Projects
 * Description: Projects catalog with ACF fields and filters, the site header, and a test quote form.
 * Version: 0.2.0
 * Requires Plugins: advanced-custom-fields
 * Text Domain: northline
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NL_STATUSES = array( 'planned' => 'Planned', 'in-progress' => 'In progress', 'completed' => 'Completed' );
const NL_SERVICES = array( 'kitchen' => 'Kitchen renovation', 'bathroom' => 'Bathroom renovation', 'whole-home' => 'Whole-home renovation' );

/* ---------- Data ---------- */

// https://developer.wordpress.org/reference/functions/register_post_type/
function nl_register_types() {
	register_post_type( 'project', array(
		'labels'      => array( 'name' => 'Projects', 'singular_name' => 'Project', 'add_new_item' => 'Add project', 'edit_item' => 'Edit project' ),
		'public'      => true,
		'has_archive' => 'projects',
		'rewrite'     => array( 'slug' => 'projects', 'with_front' => false ),
		'menu_icon'   => 'dashicons-admin-home',
		'supports'    => array( 'title', 'editor' ),
	) );

	// Submitted requests hold personal data: admin-only, never public, not in REST.
	register_post_type( 'quote_request', array(
		'labels'          => array( 'name' => 'Quote requests', 'singular_name' => 'Quote request' ),
		'public'          => false,
		'show_ui'         => true,
		'menu_icon'       => 'dashicons-email',
		'supports'        => array( 'title', 'editor' ),
		'capability_type' => 'post',
		'map_meta_cap'    => true,
		'capabilities'    => array_fill_keys( array( 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'delete_private_posts' ), 'manage_options' ) + array( 'create_posts' => 'do_not_allow' ),
	) );
}
add_action( 'init', 'nl_register_types' );

register_activation_hook( __FILE__, function () {
	nl_register_types();
	flush_rewrite_rules();
} );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

// https://www.advancedcustomfields.com/resources/register-fields-via-php/
add_action( 'acf/include_fields', function () {
	$field = function ( $name, $label, $type, $extra = array() ) {
		return array( 'key' => "field_nl_$name", 'name' => $name, 'label' => $label, 'type' => $type ) + $extra;
	};
	$image = array( 'return_format' => 'id', 'mime_types' => 'jpg,jpeg,png,webp' );
	acf_add_local_field_group( array(
		'key'      => 'group_nl_project',
		'title'    => 'Project details',
		'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'project' ) ) ),
		'fields'   => array(
			$field( 'district', 'District', 'text', array( 'required' => 1, 'maxlength' => 60, 'instructions' => 'Use the same spelling for the same district: it becomes a filter option.' ) ),
			$field( 'project_status', 'Status', 'select', array( 'required' => 1, 'choices' => NL_STATUSES, 'default_value' => 'planned' ) ),
			$field( 'before_image', 'Before photo', 'image', $image ),
			$field( 'after_image', 'After photo', 'image', $image ),
		),
	) );
} );

/* ---------- Catalog ---------- */

function nl_query_arg( $key ) {
	return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
}

add_action( 'pre_get_posts', function ( $query ) {
	if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( 'project' ) ) {
		return;
	}
	$meta = array();
	if ( '' !== nl_query_arg( 'district' ) ) {
		$meta[] = array( 'key' => 'district', 'value' => nl_query_arg( 'district' ) );
	}
	if ( isset( NL_STATUSES[ nl_query_arg( 'status' ) ] ) ) {
		$meta[] = array( 'key' => 'project_status', 'value' => nl_query_arg( 'status' ) );
	}
	$query->set( 'meta_query', $meta );
	$query->set( 'posts_per_page', 12 );
} );

function nl_districts() {
	global $wpdb;
	return $wpdb->get_col( "SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
		WHERE m.meta_key = 'district' AND m.meta_value <> '' AND p.post_type = 'project' AND p.post_status = 'publish' ORDER BY m.meta_value" );
}

function nl_photo( $post_id, $field, $label ) {
	$id = (int) get_post_meta( $post_id, $field, true );
	if ( ! $id ) {
		return '';
	}
	return wp_get_attachment_image( $id, 'large', false, array( 'alt' => $label . ': ' . get_the_title( $post_id ) ) );
}

function nl_meta_line( $post_id ) {
	$status = get_post_meta( $post_id, 'project_status', true );
	return implode( ', ', array_filter( array( get_post_meta( $post_id, 'district', true ), NL_STATUSES[ $status ] ?? '' ) ) );
}

function nl_card( $post_id, $heading = 'h2' ) {
	$photo = nl_photo( $post_id, 'after_image', 'After' ) ?: nl_photo( $post_id, 'before_image', 'Before' );
	printf(
		'<li class="nl-card"><a href="%s">%s<%s>%s</%s><p>%s</p></a></li>',
		esc_url( get_permalink( $post_id ) ),
		$photo ?: '<span class="nl-nophoto">No photo yet</span>', // phpcs:ignore -- built by wp_get_attachment_image().
		tag_escape( $heading ),
		esc_html( get_the_title( $post_id ) ),
		tag_escape( $heading ),
		esc_html( nl_meta_line( $post_id ) )
	);
}

add_shortcode( 'northline_selected_projects', function () {
	$ids = get_posts( array( 'post_type' => 'project', 'numberposts' => 3, 'fields' => 'ids' ) );
	ob_start();
	if ( $ids ) {
		echo '<ul class="nl-grid">';
		foreach ( $ids as $id ) {
			nl_card( $id, 'h3' );
		}
		echo '</ul>';
	} else {
		echo '<p>No projects published yet.</p>';
	}
	return ob_get_clean();
} );

add_filter( 'template_include', function ( $template ) {
	if ( is_post_type_archive( 'project' ) ) {
		return __DIR__ . '/templates/archive-project.php';
	}
	return is_singular( 'project' ) ? __DIR__ . '/templates/single-project.php' : $template;
} );

/* ---------- Header and styles ---------- */

// Replace the theme header with one that matches the approved preview. Menu: Appearance > Menus ("Header").
add_filter( 'hello_elementor_header_footer', '__return_false' );

add_action( 'wp_body_open', function () {
	?>
	<header class="nl-header">
		<a class="nl-name" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>
		<button class="nl-menu" type="button" popovertarget="nl-nav">Menu</button>
		<nav id="nl-nav" popover aria-label="Main">
			<?php wp_nav_menu( array( 'theme_location' => 'menu-1', 'container' => false, 'fallback_cb' => false, 'depth' => 1 ) ); ?>
		</nav>
	</header>
	<?php
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'northline', plugins_url( 'assets/northline.css', __FILE__ ), array(), (string) filemtime( __DIR__ . '/assets/northline.css' ) );
}, 100 );

require __DIR__ . '/quote-photos.php';
require __DIR__ . '/quote-form.php';
