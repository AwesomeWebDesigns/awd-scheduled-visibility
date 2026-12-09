<?php
/**
 * Plugin Name:       AWD Scheduled Visibility
 * Description:       Hide any element by class, ID or CSS selector during a date window. Beaver Builder and Themer modules matched by class or ID are removed server-side; everything else is hidden with CSS.
 * Version:           1.2.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            AWD Digital
 * Author URI:        https://awddigital.ca
 * License:           GPL-2.0-or-later
 * Text Domain:       awd-scheduled-visibility
 */

defined( 'ABSPATH' ) || exit;

define( 'AWD_SV_VERSION', '1.2.1' );
define( 'AWD_SV_OPTION', 'awd_sv_rules' );
define( 'AWD_SV_CRON', 'awd_sv_transition' );
define( 'AWD_SV_FILE', __FILE__ );
define( 'AWD_SV_DIR', plugin_dir_path( __FILE__ ) );

require_once AWD_SV_DIR . 'includes/awd-digital-menu.php';
require_once AWD_SV_DIR . 'includes/class-awd-sv-updater.php';
AWD_SV_Updater::init();

/* -------------------------------------------------------------------------
 * Rules: storage and evaluation
 * ---------------------------------------------------------------------- */

/**
 * All saved rules.
 *
 * Each rule: [
 *   'label'     => string,
 *   'selectors' => string[] (one CSS selector each, e.g. ".hide-me", "#hello-bar"),
 *   'start'     => 'Y-m-d H:i' or '' (hide from; empty = already started),
 *   'end'       => 'Y-m-d H:i' or '' (show again at; empty = hide indefinitely),
 *   'enabled'   => bool,
 *   'pages'     => int[] (only on these page IDs; empty = everywhere),
 *   'yearly'    => bool (repeat every year: only month, day and time count,
 *                  and the window may wrap past New Year, e.g. Aug 1 to Apr 1),
 * ]
 */
function awd_sv_get_rules() {
	$rules = get_option( AWD_SV_OPTION, array() );
	return is_array( $rules ) ? $rules : array();
}

/** Parse a stored or submitted date string in the site timezone. */
function awd_sv_parse_dt( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return null;
	}
	$value = str_replace( 'T', ' ', $value );
	$dt    = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', substr( $value, 0, 16 ), wp_timezone() );
	return $dt ?: null;
}

/** Current time in the site timezone. */
function awd_sv_now() {
	return new DateTimeImmutable( 'now', wp_timezone() );
}

/**
 * State of a rule: active | scheduled | expired | disabled | invalid.
 */
function awd_sv_rule_state( array $rule, DateTimeImmutable $now = null ) {
	$now   = $now ?: awd_sv_now();
	$start = awd_sv_parse_dt( $rule['start'] ?? '' );
	$end   = awd_sv_parse_dt( $rule['end'] ?? '' );

	if ( empty( $rule['selectors'] ) ) {
		return 'invalid';
	}
	if ( ! empty( $rule['yearly'] ) ) {
		if ( ! $start || ! $end ) {
			return 'invalid';
		}
		if ( empty( $rule['enabled'] ) ) {
			return 'disabled';
		}
		$n = $now->format( 'm-d H:i' );
		$s = $start->format( 'm-d H:i' );
		$e = $end->format( 'm-d H:i' );
		if ( $s === $e ) {
			return 'invalid';
		}
		$inside = $s < $e ? ( $n >= $s && $n < $e ) : ( $n >= $s || $n < $e );
		return $inside ? 'active' : 'waiting';
	}
	if ( $start && $end && $end <= $start ) {
		return 'invalid';
	}
	if ( empty( $rule['enabled'] ) ) {
		return 'disabled';
	}
	if ( $start && $now < $start ) {
		return 'scheduled';
	}
	if ( $end && $now >= $end ) {
		return 'expired';
	}
	return 'active';
}

/**
 * Whether a rule applies to the page being viewed. Rules with no pages
 * selected apply everywhere; otherwise only on the selected pages.
 */
function awd_sv_rule_matches_page( array $rule ) {
	$pages = array_filter( array_map( 'intval', (array) ( $rule['pages'] ?? array() ) ) );
	if ( empty( $pages ) ) {
		return true;
	}
	if ( ! is_singular() && ! is_front_page() ) {
		return false;
	}
	return in_array( (int) get_queried_object_id(), $pages, true );
}

/** Selectors of every rule active right now on this page (cached per request). */
function awd_sv_active_selectors() {
	static $selectors = null;
	if ( null !== $selectors ) {
		return $selectors;
	}
	$selectors = array();
	$now       = awd_sv_now();
	foreach ( awd_sv_get_rules() as $rule ) {
		if ( 'active' === awd_sv_rule_state( $rule, $now ) && awd_sv_rule_matches_page( $rule ) ) {
			$selectors = array_merge( $selectors, (array) $rule['selectors'] );
		}
	}
	$selectors = array_values( array_unique( $selectors ) );
	return $selectors;
}

/**
 * Simple ".class" and "#id" selectors, split out so Beaver Builder nodes
 * can be removed server-side.
 */
function awd_sv_active_bb_targets() {
	static $targets = null;
	if ( null !== $targets ) {
		return $targets;
	}
	$targets = array( 'classes' => array(), 'ids' => array() );
	foreach ( awd_sv_active_selectors() as $sel ) {
		if ( preg_match( '/^\.([A-Za-z0-9_-]+)$/', $sel, $m ) ) {
			$targets['classes'][ $m[1] ] = true;
		} elseif ( preg_match( '/^#([A-Za-z0-9_-]+)$/', $sel, $m ) ) {
			$targets['ids'][ $m[1] ] = true;
		}
	}
	return $targets;
}

/** True while the Beaver Builder editor is open, so hidden items stay editable. */
function awd_sv_builder_active() {
	return class_exists( 'FLBuilderModel' ) && FLBuilderModel::is_builder_active();
}

/* -------------------------------------------------------------------------
 * Front end
 * ---------------------------------------------------------------------- */

/**
 * Beaver Builder / Themer: drop matching rows, columns and modules from the
 * HTML entirely (matches the module's Class field, its ID field, or its
 * default fl-node-xxxx ID).
 */
add_filter( 'fl_builder_is_node_visible', function ( $is_visible, $node ) {
	if ( ! $is_visible || awd_sv_builder_active() ) {
		return $is_visible;
	}

	$targets = awd_sv_active_bb_targets();
	if ( empty( $targets['classes'] ) && empty( $targets['ids'] ) ) {
		return $is_visible;
	}

	$settings = isset( $node->settings ) ? $node->settings : null;

	if ( $settings && ! empty( $settings->class ) ) {
		foreach ( preg_split( '/\s+/', trim( $settings->class ) ) as $class ) {
			if ( isset( $targets['classes'][ $class ] ) ) {
				return false;
			}
		}
	}

	if ( $settings && ! empty( $settings->id ) && isset( $targets['ids'][ $settings->id ] ) ) {
		return false;
	}

	if ( ! empty( $node->node ) && isset( $targets['ids'][ 'fl-node-' . $node->node ] ) ) {
		return false;
	}

	return $is_visible;
}, 10, 2 );

/**
 * Everything else (non-Beaver elements, complex selectors): CSS fallback.
 */
add_action( 'wp_head', function () {
	if ( awd_sv_builder_active() ) {
		return;
	}
	$selectors = awd_sv_active_selectors();
	if ( empty( $selectors ) ) {
		return;
	}
	echo "<style id=\"awd-scheduled-visibility\">\n" . implode( ",\n", $selectors ) . " { display: none !important; }\n</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- selectors are sanitized on save.
}, 99 );

/* -------------------------------------------------------------------------
 * Cache purging at each start / end time
 * ---------------------------------------------------------------------- */

/** Schedule one WP-Cron event per future start/end time. */
function awd_sv_reschedule() {
	wp_clear_scheduled_hook( AWD_SV_CRON );

	$times = array();
	foreach ( awd_sv_get_rules() as $rule ) {
		if ( empty( $rule['enabled'] ) ) {
			continue;
		}
		foreach ( array( 'start', 'end' ) as $key ) {
			$dt = awd_sv_parse_dt( $rule[ $key ] ?? '' );
			if ( ! $dt ) {
				continue;
			}
			if ( ! empty( $rule['yearly'] ) ) {
				$dt = awd_sv_next_yearly( $dt );
			}
			if ( $dt && $dt->getTimestamp() > time() ) {
				$times[ $dt->getTimestamp() ] = true;
			}
		}
	}

	foreach ( array_keys( $times ) as $ts ) {
		// Fire a few seconds after the boundary so the new state is in effect.
		wp_schedule_single_event( $ts + 5, AWD_SV_CRON, array( $ts ) );
	}
}

/** Next time a yearly boundary (month, day, time) comes round, from now. */
function awd_sv_next_yearly( DateTimeImmutable $dt ) {
	$now = awd_sv_now();
	for ( $year = (int) $now->format( 'Y' ); $year <= (int) $now->format( 'Y' ) + 4; $year++ ) {
		$candidate = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $year . '-' . $dt->format( 'm-d H:i' ), wp_timezone() );
		// Feb 29 rolls to Mar 1 in non-leap years, which is fine for a boundary.
		if ( $candidate && $candidate > $now ) {
			return $candidate;
		}
	}
	return null;
}

/** Purge common page caches. Add more with the awd_sv_purge_cache action. */
function awd_sv_purge_caches() {
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain(); // WP Rocket
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all(); // W3 Total Cache
	}
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache(); // WP Super Cache
	}
	if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
		sg_cachepress_purge_cache(); // SiteGround Optimizer
	}
	if ( class_exists( 'autoptimizeCache' ) ) {
		autoptimizeCache::clearall(); // Autoptimize
	}
	do_action( 'litespeed_purge_all' );     // LiteSpeed Cache
	do_action( 'breeze_clear_all_cache' );  // Breeze (Cloudways)
	do_action( 'awd_sv_purge_cache' );      // Custom (e.g. Cloudflare API purge)
}

add_action( AWD_SV_CRON, 'awd_sv_purge_caches' );
add_action( AWD_SV_CRON, 'awd_sv_reschedule', 20 ); // Queue the next yearly boundaries.

register_activation_hook( __FILE__, 'awd_sv_reschedule' );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( AWD_SV_CRON );
} );

/* -------------------------------------------------------------------------
 * Admin: Settings > AWD Visibility
 * ---------------------------------------------------------------------- */

add_action( 'admin_menu', function () {
	add_submenu_page(
		AWD_DIGITAL_MENU,
		__( 'AWD Scheduled Visibility', 'awd-scheduled-visibility' ),
		__( 'Scheduled Visibility', 'awd-scheduled-visibility' ),
		'manage_options',
		'awd-scheduled-visibility',
		'awd_sv_render_page'
	);
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=awd-scheduled-visibility' ) ) . '">' . esc_html__( 'Settings', 'awd-scheduled-visibility' ) . '</a>' );
	return $links;
} );

/** Clean one selector: strip anything that could break out of the CSS rule. */
function awd_sv_clean_selector( $sel ) {
	$sel = wp_strip_all_tags( (string) $sel );
	$sel = str_replace( array( '{', '}', ';', '<', '\\', '@', '/*', '*/' ), '', $sel );
	$sel = trim( preg_replace( '/\s+/', ' ', $sel ) );
	$sel = rtrim( $sel, ', ' );
	return $sel;
}

/** Save handler. */
add_action( 'admin_post_awd_sv_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'awd-scheduled-visibility' ) );
	}
	check_admin_referer( 'awd_sv_save' );

	$redirect = admin_url( 'admin.php?page=awd-scheduled-visibility' );

	if ( isset( $_POST['awd_sv_purge_now'] ) ) {
		awd_sv_purge_caches();
		wp_safe_redirect( add_query_arg( 'awd_sv_msg', 'purged', $redirect ) );
		exit;
	}

	$raw   = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized below.
	$rules = array();

	foreach ( $raw as $row ) {
		$selectors = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) ( $row['selectors'] ?? '' ) ) as $line ) {
			$clean = awd_sv_clean_selector( $line );
			if ( '' !== $clean ) {
				$selectors[] = $clean;
			}
		}

		$label = sanitize_text_field( $row['label'] ?? '' );
		$start = awd_sv_parse_dt( $row['start'] ?? '' );
		$end   = awd_sv_parse_dt( $row['end'] ?? '' );

		// Skip completely empty rows.
		if ( empty( $selectors ) && '' === $label && ! $start && ! $end ) {
			continue;
		}

		$rules[] = array(
			'label'     => $label,
			'selectors' => $selectors,
			'start'     => $start ? $start->format( 'Y-m-d H:i' ) : '',
			'end'       => $end ? $end->format( 'Y-m-d H:i' ) : '',
			'enabled'   => ! empty( $row['enabled'] ),
			'yearly'    => ! empty( $row['yearly'] ),
			'pages'     => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $row['pages'] ?? array() ) ) ) ) ),
		);
	}

	update_option( AWD_SV_OPTION, $rules, true );
	awd_sv_reschedule();
	awd_sv_purge_caches(); // A change may affect what's visible right now.

	wp_safe_redirect( add_query_arg( 'awd_sv_msg', 'saved', $redirect ) );
	exit;
} );

/**
 * Pages that can be picked in a rule (cached per request).
 * Post types can be extended with the awd_sv_post_types filter.
 */
function awd_sv_page_options() {
	static $options = null;
	if ( null !== $options ) {
		return $options;
	}
	$options = array();
	$posts   = get_posts(
		array(
			'post_type'        => apply_filters( 'awd_sv_post_types', array( 'page' ) ),
			'post_status'      => array( 'publish', 'private', 'draft', 'future' ),
			'posts_per_page'   => 2000,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => false,
		)
	);
	foreach ( $posts as $post ) {
		$title = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'awd-scheduled-visibility' );
		if ( 'publish' !== $post->post_status ) {
			$title .= ' (' . $post->post_status . ')';
		}
		$options[ $post->ID ] = array(
			'title' => $title,
			'slug'  => $post->post_name,
		);
	}
	return $options;
}

/** Render the page picker for one rule. */
function awd_sv_render_page_picker( $name, array $selected ) {
	$selected = array_map( 'intval', $selected );
	$options  = awd_sv_page_options();

	// Selected pages first, then the rest alphabetically.
	$ordered = array();
	foreach ( $selected as $id ) {
		if ( isset( $options[ $id ] ) ) {
			$ordered[ $id ] = $options[ $id ];
		}
	}
	$ordered += $options;
	?>
	<div class="awd-sv-pages">
		<input type="search" class="widefat awd-sv-pages-filter" placeholder="<?php esc_attr_e( 'Filter pages...', 'awd-scheduled-visibility' ); ?>">
		<div class="awd-sv-pages-list">
			<?php foreach ( $ordered as $id => $page ) : ?>
				<label data-search="<?php echo esc_attr( strtolower( $page['title'] . ' ' . $page['slug'] . ' ' . $id ) ); ?>">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[pages][]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( (int) $id, $selected, true ) ); ?>>
					<?php echo esc_html( $page['title'] ); ?> <span class="awd-sv-pages-id">#<?php echo esc_html( $id ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<p class="awd-sv-pages-count description"></p>
	</div>
	<?php
}

/** Render one editable row. */
function awd_sv_render_row( $i, array $rule = array() ) {
	$rule  = wp_parse_args( $rule, array( 'label' => '', 'selectors' => array(), 'start' => '', 'end' => '', 'enabled' => true, 'pages' => array(), 'yearly' => false ) );
	$start = awd_sv_parse_dt( $rule['start'] );
	$end   = awd_sv_parse_dt( $rule['end'] );
	$blank = '' === $rule['label'] && empty( $rule['selectors'] ) && '' === $rule['start'] && '' === $rule['end'];
	$state = ( '__INDEX__' === $i || $blank ) ? '' : awd_sv_rule_state( $rule );

	$labels = array(
		'active'    => __( 'Hidden now', 'awd-scheduled-visibility' ),
		'scheduled' => __( 'Scheduled', 'awd-scheduled-visibility' ),
		'expired'   => __( 'Expired (visible)', 'awd-scheduled-visibility' ),
		'disabled'  => __( 'Disabled', 'awd-scheduled-visibility' ),
		'invalid'   => __( 'Check dates/selectors', 'awd-scheduled-visibility' ),
		'waiting'   => __( 'Visible now (yearly)', 'awd-scheduled-visibility' ),
	);
	$name = 'rules[' . $i . ']';
	?>
	<tr class="awd-sv-row">
		<td><input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $rule['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Holiday phone number', 'awd-scheduled-visibility' ); ?>"></td>
		<td><textarea class="widefat code" rows="3" name="<?php echo esc_attr( $name ); ?>[selectors]" placeholder=".my-class&#10;#my-id"><?php echo esc_textarea( implode( "\n", (array) $rule['selectors'] ) ); ?></textarea></td>
		<td><?php awd_sv_render_page_picker( $name, (array) $rule['pages'] ); ?></td>
		<td><input type="datetime-local" name="<?php echo esc_attr( $name ); ?>[start]" value="<?php echo esc_attr( $start ? $start->format( 'Y-m-d\TH:i' ) : '' ); ?>"></td>
		<td><input type="datetime-local" name="<?php echo esc_attr( $name ); ?>[end]" value="<?php echo esc_attr( $end ? $end->format( 'Y-m-d\TH:i' ) : '' ); ?>">
			<label class="awd-sv-yearly"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[yearly]" value="1" <?php checked( ! empty( $rule['yearly'] ) ); ?>> <?php esc_html_e( 'Repeat every year', 'awd-scheduled-visibility' ); ?></label>
		</td>
		<td style="text-align:center"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( ! empty( $rule['enabled'] ) ); ?>></td>
		<td><?php if ( $state ) : ?><span class="awd-sv-state awd-sv-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $labels[ $state ] ); ?></span><?php endif; ?></td>
		<td><button type="button" class="button-link-delete awd-sv-remove" aria-label="<?php esc_attr_e( 'Remove rule', 'awd-scheduled-visibility' ); ?>">&times;</button></td>
	</tr>
	<?php
}

/** Settings page. */
function awd_sv_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$rules = awd_sv_get_rules();
	$msg   = isset( $_GET['awd_sv_msg'] ) ? sanitize_key( $_GET['awd_sv_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'AWD Scheduled Visibility', 'awd-scheduled-visibility' ); ?></h1>

		<?php if ( 'saved' === $msg ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Rules saved and caches purged.', 'awd-scheduled-visibility' ); ?></p></div>
		<?php elseif ( 'purged' === $msg ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Caches purged.', 'awd-scheduled-visibility' ); ?></p></div>
		<?php endif; ?>

		<p>
			<?php
			printf(
				/* translators: 1: current site time, 2: timezone */
				esc_html__( 'Site time: %1$s (%2$s). All dates below use this timezone.', 'awd-scheduled-visibility' ),
				'<strong>' . esc_html( awd_sv_now()->format( 'M j, Y g:i a' ) ) . '</strong>',
				esc_html( wp_timezone_string() )
			);
			?>
		</p>
		<p class="description">
			<?php esc_html_e( 'One selector per line: .class-name, #element-id, or any CSS selector. In Beaver Builder, put the class in Advanced > HTML Element > Class (or the ID in the ID field); simple .class and #id selectors remove the module from the page HTML, everything else is hidden with CSS. Pick pages to limit a rule to those pages only; leave Pages empty to apply it on the whole site. Leave "Hide from" empty to start immediately, and "Show again at" empty to hide indefinitely. "Repeat every year" ignores the year and repeats the window annually; it may run past New Year (e.g. hide from Aug 1 to Apr 1 to show something only from April to July). Hidden items stay visible while the Beaver Builder editor is open.', 'awd-scheduled-visibility' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="awd_sv_save">
			<?php wp_nonce_field( 'awd_sv_save' ); ?>

			<table class="widefat striped awd-sv-table">
				<thead>
					<tr>
						<th style="width:14%"><?php esc_html_e( 'Label', 'awd-scheduled-visibility' ); ?></th>
						<th style="width:20%"><?php esc_html_e( 'Classes / IDs / selectors', 'awd-scheduled-visibility' ); ?></th>
						<th style="width:22%"><?php esc_html_e( 'Pages (empty = whole site)', 'awd-scheduled-visibility' ); ?></th>
						<th><?php esc_html_e( 'Hide from', 'awd-scheduled-visibility' ); ?></th>
						<th><?php esc_html_e( 'Show again at', 'awd-scheduled-visibility' ); ?></th>
						<th style="width:6%;text-align:center"><?php esc_html_e( 'On', 'awd-scheduled-visibility' ); ?></th>
						<th style="width:11%"><?php esc_html_e( 'Status', 'awd-scheduled-visibility' ); ?></th>
						<th style="width:3%"></th>
					</tr>
				</thead>
				<tbody id="awd-sv-rows">
					<?php
					foreach ( $rules as $i => $rule ) {
						awd_sv_render_row( (int) $i, $rule );
					}
					if ( empty( $rules ) ) {
						awd_sv_render_row( 0 );
					}
					?>
				</tbody>
			</table>

			<template id="awd-sv-template"><?php awd_sv_render_row( '__INDEX__' ); ?></template>

			<p>
				<button type="button" class="button" id="awd-sv-add"><?php esc_html_e( '+ Add rule', 'awd-scheduled-visibility' ); ?></button>
			</p>
			<p class="submit">
				<?php submit_button( __( 'Save rules', 'awd-scheduled-visibility' ), 'primary', 'submit', false ); ?>
				&nbsp;
				<?php submit_button( __( 'Purge caches now', 'awd-scheduled-visibility' ), 'secondary', 'awd_sv_purge_now', false ); ?>
			</p>
		</form>
	</div>

	<style>
		.awd-sv-table td { vertical-align: top; }
		.awd-sv-state { display:inline-block; padding:2px 8px; border-radius:10px; font-size:12px; background:#f0f0f1; }
		.awd-sv-active { background:#fcf0f1; color:#8a2424; }
		.awd-sv-scheduled { background:#fcf9e8; color:#6b5300; }
		.awd-sv-expired { background:#edfaef; color:#1e6a2c; }
		.awd-sv-waiting { background:#edfaef; color:#1e6a2c; }
		.awd-sv-yearly { display:block; margin-top:6px; }
		.awd-sv-invalid { background:#d63638; color:#fff; }
		.awd-sv-remove { font-size:20px; line-height:1; text-decoration:none; }
		.awd-sv-pages-list { max-height:150px; overflow-y:auto; border:1px solid #c3c4c7; border-top:0; background:#fff; padding:4px 6px; }
		.awd-sv-pages-list label { display:block; padding:2px 0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
		.awd-sv-pages-id { color:#787c82; font-size:11px; }
		.awd-sv-pages-count { margin:4px 0 0; }
	</style>
	<script>
	( function () {
		var tbody = document.getElementById( 'awd-sv-rows' );
		var tpl   = document.getElementById( 'awd-sv-template' );
		var next  = tbody.querySelectorAll( 'tr' ).length + 1000;

		function updateCount( picker ) {
			var n   = picker.querySelectorAll( 'input[type=checkbox]:checked' ).length;
			var out = picker.querySelector( '.awd-sv-pages-count' );
			out.textContent = n ? n + ' page' + ( 1 === n ? '' : 's' ) + ' selected' : 'Whole site';
		}

		function initPickers( root ) {
			root.querySelectorAll( '.awd-sv-pages' ).forEach( updateCount );
		}

		document.getElementById( 'awd-sv-add' ).addEventListener( 'click', function () {
			tbody.insertAdjacentHTML( 'beforeend', tpl.innerHTML.replace( /__INDEX__/g, String( next++ ) ) );
			initPickers( tbody.lastElementChild );
		} );

		tbody.addEventListener( 'input', function ( e ) {
			if ( ! e.target.classList.contains( 'awd-sv-pages-filter' ) ) {
				return;
			}
			var q = e.target.value.trim().toLowerCase();
			e.target.closest( '.awd-sv-pages' ).querySelectorAll( 'label' ).forEach( function ( label ) {
				label.style.display = ! q || label.dataset.search.indexOf( q ) !== -1 ? '' : 'none';
			} );
		} );

		tbody.addEventListener( 'change', function ( e ) {
			if ( e.target.matches( '.awd-sv-pages input[type=checkbox]' ) ) {
				updateCount( e.target.closest( '.awd-sv-pages' ) );
			}
		} );

		initPickers( tbody );

		tbody.addEventListener( 'click', function ( e ) {
			if ( e.target.classList.contains( 'awd-sv-remove' ) ) {
				e.target.closest( 'tr' ).remove();
			}
		} );
	} )();
	</script>
	<?php
}
