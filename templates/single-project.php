<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
while ( have_posts() ) :
	the_post();
	?>
	<main id="content" class="nl-page">
		<p><a href="<?php echo esc_url( get_post_type_archive_link( 'project' ) ); ?>">All projects</a></p>
		<h1><?php the_title(); ?></h1>
		<p><?php echo esc_html( nl_meta_line( get_the_ID() ) ); ?></p>
		<div class="nl-compare">
			<?php
			foreach ( array( 'before_image' => 'Before', 'after_image' => 'After' ) as $nl_field => $nl_label ) {
				$nl_photo = nl_photo( get_the_ID(), $nl_field, $nl_label );
				if ( $nl_photo ) {
					echo '<figure>' . $nl_photo . '<figcaption>' . esc_html( $nl_label ) . '</figcaption></figure>'; // phpcs:ignore
				}
			}
			?>
		</div>
		<div class="nl-text"><?php the_content(); ?></div>
		<p><a class="nl-cta" href="<?php echo esc_url( home_url( '/request-a-quote/' ) ); ?>">Request a Quote</a></p>
	</main>
	<?php
endwhile;
get_footer();
