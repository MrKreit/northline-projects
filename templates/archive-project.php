<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
$nl_district = nl_query_arg( 'district' );
$nl_status   = nl_query_arg( 'status' );
$nl_url      = get_post_type_archive_link( 'project' );
?>
<main id="content" class="nl-page">
	<h1>Projects</h1>
	<form class="nl-filters" method="get" action="<?php echo esc_url( $nl_url ); ?>">
		<label>District
			<select name="district">
				<option value="">All districts</option>
				<?php foreach ( nl_districts() as $nl_option ) : ?>
					<option value="<?php echo esc_attr( $nl_option ); ?>" <?php selected( $nl_district, $nl_option ); ?>><?php echo esc_html( $nl_option ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label>Status
			<select name="status">
				<option value="">All statuses</option>
				<?php foreach ( NL_STATUSES as $nl_key => $nl_label ) : ?>
					<option value="<?php echo esc_attr( $nl_key ); ?>" <?php selected( $nl_status, $nl_key ); ?>><?php echo esc_html( $nl_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<button type="submit">Apply filters</button>
		<a href="<?php echo esc_url( $nl_url ); ?>">Clear</a>
	</form>
	<?php if ( have_posts() ) : ?>
		<ul class="nl-grid">
			<?php
			while ( have_posts() ) {
				the_post();
				nl_card( get_the_ID() );
			}
			?>
		</ul>
		<?php the_posts_pagination(); ?>
	<?php else : ?>
		<p>No projects match these filters.</p>
	<?php endif; ?>
</main>
<?php
get_footer();
