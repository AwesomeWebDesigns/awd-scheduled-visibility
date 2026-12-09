<?php
/**
 * AWD Digital admin menu (shared).
 *
 * Every AWD Digital plugin ships this same file. The first one loaded sets it up:
 * an "AWD Digital" menu right below the theme menu (AWD Theme / Astra), with each
 * AWD plugin's pages listed under it, Overview first and the rest alphabetically.
 *
 * In a plugin:
 *   require_once __DIR__ . '/includes/awd-digital-menu.php';
 *   add_submenu_page( AWD_DIGITAL_MENU, 'Title', 'Menu title', 'cap', 'slug', 'callback' );
 *   register_post_type( ..., array( 'show_in_menu' => AWD_DIGITAL_MENU ) );
 *
 * Plugins without their own page can still appear on the Overview by adding
 * their main file to the awd_digital_menu_plugins filter.
 *
 * Keep this file identical in every plugin.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'AWD_DIGITAL_MENU' ) ) {

	define( 'AWD_DIGITAL_MENU', 'awd-digital' );

	/** AWD mark, painted in the admin colour scheme by WordPress. */
	function awd_digital_menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 772 772"><path fill="black" fill-rule="evenodd" clip-rule="evenodd" d="M386 772C599.182 772 772 599.182 772 386C772 172.818 599.182 0 386 0C172.818 0 0 172.818 0 386C0 599.182 172.818 772 386 772ZM261.713 343.886L261.675 343.968C222.417 426.994 183.159 510.019 143.902 592.952H244.847C276.627 528.739 308.407 464.434 340.187 400.128C371.965 335.827 403.742 271.527 435.52 207.32L379.44 95C340.197 177.9 300.955 260.893 261.713 343.886ZM436.673 404.075C452.906 370.745 469.139 337.415 485.467 304.085C509.301 352.229 533.042 400.374 556.782 448.518C580.523 496.663 604.264 544.807 628.098 592.952H519.248C513.054 578.693 506.767 564.527 500.48 550.362C494.193 536.196 487.906 522.031 481.713 507.773H386L387.877 504.069C404.205 470.738 420.439 437.406 436.673 404.075Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/** Register the parent menu and its Overview page. */
	function awd_digital_menu_register() {
		// Plugins can add a count (e.g. pending approvals) to the parent menu badge.
		$count = (int) apply_filters( 'awd_digital_menu_count', 0 );
		$title = 'AWD Digital' . ( $count ? ' <span class="awaiting-mod">' . $count . '</span>' : '' );

		add_menu_page( 'AWD Digital', $title, 'edit_posts', AWD_DIGITAL_MENU, 'awd_digital_menu_render', awd_digital_menu_icon(), 3 );
		add_submenu_page( AWD_DIGITAL_MENU, 'AWD Digital', 'Overview', 'edit_posts', AWD_DIGITAL_MENU, 'awd_digital_menu_render' );
	}
	add_action( 'admin_menu', 'awd_digital_menu_register', 9 );

	/** Overview first, then the plugins' pages alphabetically. */
	function awd_digital_menu_sort() {
		global $submenu;
		if ( empty( $submenu[ AWD_DIGITAL_MENU ] ) ) {
			return;
		}
		$first = array();
		$rest  = array();
		foreach ( $submenu[ AWD_DIGITAL_MENU ] as $item ) {
			if ( AWD_DIGITAL_MENU === $item[2] ) {
				$first[] = $item;
			} else {
				$rest[] = $item;
			}
		}
		usort(
			$rest,
			function ( $a, $b ) {
				return strcasecmp( wp_strip_all_tags( $a[0] ), wp_strip_all_tags( $b[0] ) );
			}
		);
		$submenu[ AWD_DIGITAL_MENU ] = array_merge( $first, $rest ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}
	add_action( 'admin_menu', 'awd_digital_menu_sort', 999 );

	/** Place the menu right below the theme menu (AWD Theme / Astra), or below Dashboard. */
	add_filter( 'custom_menu_order', '__return_true' );
	add_filter(
		'menu_order',
		function ( $order ) {
			$index = array_search( AWD_DIGITAL_MENU, $order, true );
			if ( false === $index ) {
				return $order;
			}
			array_splice( $order, $index, 1 );

			$after = null;
			foreach ( (array) apply_filters( 'awd_digital_menu_after', array( 'awd20theme', 'astra', 'index.php' ) ) as $slug ) {
				if ( in_array( $slug, $order, true ) ) {
					$after = $slug;
					break;
				}
			}
			$position = null === $after ? 0 : array_search( $after, $order, true ) + 1;
			array_splice( $order, $position, 0, array( AWD_DIGITAL_MENU ) );
			return $order;
		},
		999
	);

	/** Overview: the AWD Digital plugins on this site and their pages. */
	function awd_digital_menu_render() {
		global $submenu;

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$extra   = (array) apply_filters( 'awd_digital_menu_plugins', array() );
		$plugins = array();
		foreach ( get_plugins() as $file => $data ) {
			$ours = preg_match( '/AWD Digital|Awesome Web Designs/i', $data['Author'] ) || in_array( $file, $extra, true );
			if ( $ours && is_plugin_active( $file ) ) {
				$plugins[ $file ] = $data;
			}
		}
		uasort(
			$plugins,
			function ( $a, $b ) {
				return strcasecmp( $a['Name'], $b['Name'] );
			}
		);

		$pages = array();
		foreach ( (array) ( $submenu[ AWD_DIGITAL_MENU ] ?? array() ) as $item ) {
			if ( AWD_DIGITAL_MENU !== $item[2] && current_user_can( $item[1] ) ) {
				$url     = false !== strpos( $item[2], '.php' ) ? admin_url( $item[2] ) : admin_url( 'admin.php?page=' . $item[2] );
				$pages[] = '<a href="' . esc_url( $url ) . '">' . esc_html( wp_strip_all_tags( $item[0] ) ) . '</a>';
			}
		}
		?>
		<div class="wrap">
			<h1>AWD Digital</h1>
			<p>Plugins built for this site by <a href="https://awddigital.ca" target="_blank" rel="noopener">AWD Digital</a>. Questions or changes: <a href="mailto:info@awddigital.ca">info@awddigital.ca</a>.</p>
			<?php if ( $pages ) : ?>
				<p><strong>Pages:</strong> <?php echo implode( ' &middot; ', $pages ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>Plugin</th><th>Version</th><th>Description</th></tr></thead>
				<tbody>
				<?php foreach ( $plugins as $data ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $data['Name'] ); ?></strong></td>
						<td><?php echo esc_html( $data['Version'] ); ?></td>
						<td><?php echo esc_html( wp_strip_all_tags( $data['Description'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
