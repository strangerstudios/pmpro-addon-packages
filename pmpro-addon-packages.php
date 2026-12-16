<?php
/**
 * Plugin Name: Paid Memberships Pro - Addon Packages
 * Plugin URI: https://www.paidmembershipspro.com/add-ons/pmpro-purchase-access-to-a-single-page/
 * Description: Sell members-only access to individual pages or posts, or sell a la carte items for a flat fee.
 * Version: 0.9.6
 * Author: Paid Memberships Pro
 * Author URI: https://www.paidmembershipspro.com
 * Text Domain: pmpro-addon-packages
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load the languages folder for translations.
 */
function pmproap_load_textdomain(){
	load_plugin_textdomain( 'pmpro-addon-packages', false, basename( dirname( __FILE__ ) ) . '/languages' ); 
}
add_action( 'init', 'pmproap_load_textdomain' );

$custom_dir = get_stylesheet_directory() . '/paid-memberships-pro/pmpro-addon-packages/';
$custom_file = $custom_dir . 'pmpro-addon-packages-shortcode.php';
if ( file_exists( $custom_file ) ) {
	require_once( $custom_file );
} else {
	require_once( dirname( __FILE__ ) . '/shortcodes/pmpro-addon-packages-shortcode.php' );
}

/**
 * Globals
 * add this to your wp-config.php to set an expiration on addon packages
 * define('PMPROAP_EXP_DAYS', 3);
 * expires in X days from purchase, 0 never expires
 */
/**
 * Add meta box to posts to set price and levels
 */
function pmproap_post_meta() {
	global $membership_levels, $post, $pmpro_currency_symbol;

	$pmproap_price = get_post_meta( $post->ID, '_pmproap_price', true );
?>
	<input type="hidden" name="pmproap_noncename" id="pmproap_noncename" value="<?php echo esc_attr( wp_create_nonce( plugin_basename( __FILE__ ) ) ); ?>" />
	<input type="hidden" name="quick_edit" value="true" />
	<?php if ( $pmproap_price && ! pmproap_isPostLocked( $post->ID ) ) { ?>
		<p><strong class="pmpro_red"><?php esc_html_e( 'Warning: This page is not locked down yet.', 'pmpro-addon-packages' ); ?></strong> <?php esc_html_e( 'You must select at least one membership level in the sidebar to the right to restrict access to this page. You can create a free membership level for this purpose if you need to.', 'pmpro-addon-packages' ); ?></p>
	<?php } elseif ( $pmproap_price ) { ?>
		<p><strong class="pmpro_green"><?php esc_html_e( 'This page is restricted.', 'pmpro-addon-packages' ); ?></strong> <?php printf( esc_html__( 'Members will have to pay %s to gain access to this page. To open access to all members, delete the price below then Save/Update this post.', 'pmpro-addon-packages' ), wp_kses_post( pmpro_formatPrice( pmproap_normalize_price( $pmproap_price ) ) ) ); ?></p>
	<?php } else { ?>
		<p><?php esc_html_e( 'To charge for access to this post, set a price below then Save/Update this post. Only members of the levels set in the "Require Membership" sidebar will be able to purchase access to this post.', 'pmpro-addon-packages' ); ?></p>
	<?php } ?>

	<div>
		<label><strong><?php esc_html_e( 'Price', 'pmpro-addon-packages' ); ?></strong></label>
		&nbsp;&nbsp;&nbsp; <?php echo wp_kses_post( $pmpro_currency_symbol ); ?><input type="text" id="pmproap_price" name="pmproap_price" value="<?php echo esc_attr( $pmproap_price ); ?>" />
	</div>
<?php
}

/**
 * Check whether the current user can set the Addon Package price for posts.
 *
 * @since 0.9.4
 *
 * @return bool
 */
function pmproap_current_user_can_edit_price() {
	/**
	 * Filter the capability needed to set the Addon Package price for posts.
	 * Users with manage_options can always set the price.
	 *
	 * @since 0.9.4
	 *
	 * @param string $capability The capability to check. Default 'pmpro_membershiplevels'.
	 */
	$capability = apply_filters( 'pmproap_edit_price_capability', 'pmpro_membershiplevels' );

	return current_user_can( $capability ) || current_user_can( 'manage_options' );
}

function pmproap_post_save( $post_id ) {
	global $wpdb;

	if ( empty( $post_id ) ) {
		return false;
	}

	if ( empty( $_POST['quick_edit'] ) || empty( $_POST['pmproap_noncename'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pmproap_noncename'] ) ), plugin_basename( __FILE__ ) ) ) {
		return $post_id;
	}

	/**
	 * Verify if this is an auto save routine. If it is our form has not been submitted, so we dont want to do anything
	 */
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return $post_id;
	}

	// Check permissions
	if ( ! current_user_can( 'edit_post', $post_id ) || ! pmproap_current_user_can_edit_price() ) {
		return $post_id;
	}

	// OK, we're authenticated: we need to find and save the data
	if ( isset( $_POST['pmproap_price'] ) ) {
		$mydata = pmproap_normalize_price( sanitize_text_field( $_POST['pmproap_price'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Saved with update_post_meta(), which unslashes.
		update_post_meta( $post_id, '_pmproap_price', $mydata );
		return $mydata;
	}

	return $post_id;
}
add_action( 'save_post', 'pmproap_post_save' );

/**
 * @since v0.7 - Supports Custom Post Type (CPT) posts as add-on package/posts
 */
function pmproap_post_meta_wrapper() {
	if ( ! pmproap_current_user_can_edit_price() ) {
		return;
	}

	$post_types = apply_filters( 'pmproap_supported_post_types', array( 'page', 'post' ) );

	// get extra post types from PMPro CPT, if available
	if ( function_exists( 'pmprocpt_getCPTs' ) ) {
		$post_types = array_merge( $post_types, pmprocpt_getCPTs() );
	}

	foreach ( $post_types as $type ) {
		add_meta_box( 'pmproap_post_meta', __( 'PMPro Addon Package Settings', 'pmpro-addon-packages' ), 'pmproap_post_meta', $type, 'normal' );
	}
}
add_action( 'admin_menu', 'pmproap_post_meta_wrapper' );

/**
 * These functions are used to add a member to a post or check if a member has been added to a post.
 */
function pmproap_addMemberToPost( $user_id, $post_id ) {
	$user_posts = get_user_meta( $user_id, '_pmproap_posts', true );
	$post_users = get_post_meta( $post_id, '_pmproap_users', true );

	// add the post to the user
	if ( is_array( $user_posts ) ) {
		if ( ! in_array( $post_id, $user_posts ) ) {
			$user_posts[] = $post_id;
		}
	} else {
		$user_posts = array( $post_id );
	}

	// add the user to the post
	if ( is_array( $post_users ) ) {
		if ( ! in_array( $user_id, $post_users ) ) {
			$post_users[] = $user_id;
		}
	} else {
		$post_users = array( $user_id );
	}

	// save the meta
	update_user_meta( $user_id, '_pmproap_posts', $user_posts );
	update_post_meta( $post_id, '_pmproap_users', $post_users );

	// Trigger that user has been added.
	do_action( 'pmproap_action_add_to_package', $user_id, $post_id );
}

/**
 * Turn an Addon Package price into a plain number so it isn't cut off at the comma when charged.
 * Also used when reading prices saved before commas were normalized on save.
 *
 * @param string $price The price as typed or stored.
 * @return string The price with only digits and a period decimal separator.
 */
function pmproap_normalize_price( $price ) {
	$price = preg_replace( '/[^0-9.,]/', '', (string) $price );

	if ( preg_match( '/^\d{1,3}(,\d{3})+(\.\d+)?$/', $price ) ) {
		// Comma thousands separator: 1,000 or 1,000.50.
		$price = str_replace( ',', '', $price );
	} elseif ( preg_match( '/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $price ) ) {
		// Period thousands separator with comma decimal: 1.000,50.
		$price = str_replace( array( '.', ',' ), array( '', '.' ), $price );
	} elseif ( preg_match( '/^\d+,\d{1,2}$/', $price ) ) {
		// Comma decimal separator: 9,99.
		$price = str_replace( ',', '.', $price );
	}

	return $price;
}

/**
 * Returns true if this post is locked to at least one membership level and has a pmproap_price.
 *
 * @param  int $post_id ID of the post to check if locked.
 * @return bool         Returns true if locked, false if not.
 */
function pmproap_isPostLocked( $post_id ) {
	global $wpdb, $pmpro_page_levels;

	$pmproap_price = get_post_meta( $post_id, '_pmproap_price', true );

	// has a price?
	if ( empty( $pmproap_price ) ) {
		return false;
	}

	// has a membership level
	if ( empty( $pmpro_page_levels[ $post_id ] ) ) {
		$pmpro_page_levels[ $post_id ] = $wpdb->get_col( $wpdb->prepare( "SELECT membership_id FROM {$wpdb->pmpro_memberships_pages} WHERE page_id = %d", $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- PMPro custom table.
	}

	if ( ! empty( $pmpro_page_levels[ $post_id ] ) ) {
		return true;
	}

	// No levels on the post itself, so check for levels on its terms, matching core pmpro_has_membership_access().
	static $term_locked = array();
	if ( isset( $term_locked[ $post_id ] ) ) {
		return $term_locked[ $post_id ];
	}
	$term_locked[ $post_id ] = false;

	if ( function_exists( 'pmpro_get_restrictable_taxonomies' ) ) {
		// PMPro 3.8.1+: any restrictable taxonomy registered for this post type.
		$taxonomies = array_intersect( pmpro_get_restrictable_taxonomies(), get_object_taxonomies( get_post_type( $post_id ) ) );
	} else {
		// Older PMPro: only categories and tags on posts.
		$taxonomies = 'post' === get_post_type( $post_id ) ? array( 'category', 'post_tag' ) : array();
	}
	if ( empty( $taxonomies ) ) {
		return false;
	}

	$term_ids = wp_get_object_terms( $post_id, array_values( $taxonomies ), array( 'fields' => 'ids' ) );
	if ( empty( $term_ids ) || is_wp_error( $term_ids ) ) {
		return false;
	}

	$term_levels = $wpdb->get_col( "SELECT mc.membership_id FROM {$wpdb->pmpro_memberships_categories} mc INNER JOIN {$wpdb->pmpro_membership_levels} m ON mc.membership_id = m.id WHERE mc.category_id IN (" . implode( ',', array_map( 'intval', $term_ids ) ) . ')' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- PMPro custom tables. Term IDs are intval()'d.

	$term_locked[ $post_id ] = ! empty( $term_levels );
	return $term_locked[ $post_id ];
}

/**
 * Returns true if the post ID is a published Addon Package that can be purchased.
 *
 * @param  int $post_id ID of the post to check.
 * @return bool         Returns true if the post is a valid Addon Package, false if not.
 */
function pmproap_is_valid_package( $post_id ) {
	$post_id = intval( $post_id );
	if ( empty( $post_id ) ) {
		return false;
	}

	$ap_post = get_post( $post_id );
	if ( empty( $ap_post ) || 'publish' !== $ap_post->post_status ) {
		return false;
	}

	return pmproap_isPostLocked( $post_id );
}

/**
 * Returns true if a user has access to a page.
 *
 * @param  int $user_id  ID of the user to check.
 * @param  int $post_id  ID of the post to check.
 * @return bool          Returns true if the user has access to the post, false if not.
 */
function pmproap_hasAccess( $user_id, $post_id ) {
	// does this user have a level giving them access to everything?
	$all_access_levels = apply_filters( 'pmproap_all_access_levels', array(), $user_id, $post_id );
	if ( ! empty( $all_access_levels ) && pmpro_hasMembershipLevel( $all_access_levels, $user_id ) ) {
		return true;    // user has one of the all access levels
	}

	// check for expiration date. Packages without a stored date (e.g. bought before PMPROAP_EXP_DAYS was set) don't expire.
	if ( defined( 'PMPROAP_EXP_DAYS' ) && PMPROAP_EXP_DAYS ) {
		$exp_date = get_user_meta( $user_id, 'pmproap_post_id_' . $post_id . '_exp_date', true );
		if ( ! empty( $exp_date ) && strtotime( 'now' ) >= $exp_date ) {
			pmproap_removeMemberFromPost( $user_id, $post_id );
			delete_user_meta( $user_id, 'pmproap_post_id_' . $post_id . '_exp_date' );
			return false;
		}
	}

	// check if the user has access to the post
	$post_users = get_post_meta( $post_id, '_pmproap_users', true );
	if ( is_array( $post_users ) && in_array( $user_id, $post_users ) ) {
		return true;
	} else {
		return false;        // unless everyone has access
	}
}
/**
 * [pmproap_removeMemberFromPost description]
 *
 * @param  int $user_id ID of user to remove from post.
 * @param  int $post_id ID of post to remove user from.
 */
function pmproap_removeMemberFromPost( $user_id, $post_id ) {
	$user_posts = get_user_meta( $user_id, '_pmproap_posts', true );
	$post_users = get_post_meta( $post_id, '_pmproap_users', true );

	// remove the post from the user
	if ( is_array( $user_posts ) ) {
		if ( ( $key = array_search( $post_id, $user_posts ) ) !== false ) {
			unset( $user_posts[ $key ] );
		}
	}

	// remove the user from the post
	if ( is_array( $post_users ) ) {
		if ( ( $key = array_search( $user_id, $post_users ) ) !== false ) {
			unset( $post_users[ $key ] );
		}
	}

	// save the meta
	update_user_meta( $user_id, '_pmproap_posts', $user_posts );
	update_post_meta( $post_id, '_pmproap_users', $post_users );

	// Trigger that user has been removed.
	do_action( 'pmproap_action_remove_from_package', $user_id, $post_id );
}

/**
 * Filter pmpro_has_membership_access based on addon access.
 */
function pmproap_pmpro_has_membership_access_filter( $hasaccess, $mypost, $myuser, $post_membership_levels ) {
	// If the user doesn't have access already, we won't change that. So only check if they already have access.
	if ( $hasaccess ) {
		// is this post locked down via an addon?
		if ( pmproap_isPostLocked( $mypost->ID ) ) {
			// okay check if the user has access
			if ( pmproap_hasAccess( $myuser->ID, $mypost->ID ) ) {
				$hasaccess = true;
			} else {
				$hasaccess = false;
			}
		}
	}

	return $hasaccess;
}

add_filter( 'pmpro_has_membership_access_filter', 'pmproap_pmpro_has_membership_access_filter', 10, 4 );

/**
 * Filter the header message for the no access message.
 *
 * @since 0.1
 *
 * @param string $header The header message for the no access message.
 * @return string The filtered header message for the no access message.
 */
function pmproap_no_access_message_header( $header ) {
	global $current_user, $post;

	// We are running PMPro v3.1+, so make sure that deprecated filters don't run later.
	remove_filter( 'pmpro_non_member_text_filter', 'pmproap_pmpro_text_filter' );
	remove_filter( 'pmpro_not_logged_in_text_filter', 'pmproap_pmpro_text_filter' );

	// Check if the post is locked and the user doesn't have access.
	if ( ! empty( $post ) && pmproap_isPostLocked( $post->ID ) && ! pmproap_hasAccess( $current_user->ID, $post->ID ) ) {
		$header = __( 'Purchase Required', 'pmpro-addon-packages' );
	}

	return $header;
}
add_filter( 'pmpro_no_access_message_header', 'pmproap_no_access_message_header' ); // PMPro v3.1+.

/**
 * Filter the message for users without access.
 *
 * @param string $text The message for users without access.
 * @return string The filtered message for users without access.
 */
function pmproap_pmpro_text_filter( $text ) {
	global $current_user, $post;

	if ( ! empty( $post ) ) {
		if ( pmproap_isPostLocked( $post->ID ) && ! pmproap_hasAccess( $current_user->ID, $post->ID ) ) {
			// which level to use for checkout link?
			$text_level_id = pmproap_getLevelIDForCheckoutLink( $post->ID, $current_user->ID );

			if ( empty( $text_level_id ) ) {
				$text = '<p>' . __( 'You must first purchase a membership level before purchasing this content. ', 'pmpro-addon-packages' ) . '</p>';
				$text .= '<p><a class="' . pmpro_get_element_class( 'pmpro_btn' ) . '" href="' . pmpro_url( 'levels' ) . '">' . __( 'Choose a Membership Level', 'pmpro-addon-packages' ) . '</a></p>';
			} else {
				// what's the price
				$pmproap_price = pmproap_normalize_price( get_post_meta( $post->ID, '_pmproap_price', true ) );

				// check for all access levels
				$all_access_levels = apply_filters( 'pmproap_all_access_levels', array(), $current_user->ID, $post->ID );

				// update text
				if ( ! empty( $all_access_levels ) ) {
					$level_names = array();
					foreach ( $all_access_levels as $level_id ) {
						$level = pmpro_getLevel( $level_id );
						$level_names[] = $level->name;
					}

					$text = '<p>' . sprintf( __( 'This content requires that you purchase additional access. The price is %1$s or free for our %2$s members.', 'pmpro-addon-packages' ), pmpro_formatPrice( $pmproap_price ), pmpro_implodeToEnglish( $level_names ) ) . '</p>';
					$text .= '<p><a class="' . pmpro_get_element_class( 'pmpro_btn' ) . '" href="' . pmpro_url( 'checkout', '?level=' . $text_level_id . '&ap=' . $post->ID ) . '">' . sprintf( __( 'Purchase this Content (%s)', 'pmpro-addon-packages' ), pmpro_formatPrice( $pmproap_price ) ) . '</a> <a class="' . pmpro_get_element_class( 'pmpro_btn' ) . '" href="' . pmpro_url( 'levels' ) . '">' . __( 'Choose a Membership Level', 'pmpro-addon-packages' ) . '</a></p>';
				} else {
					$text = '<p>' . sprintf( __( 'This content requires that you purchase additional access. The price is %s.', 'pmpro-addon-packages' ), pmpro_formatPrice( $pmproap_price ) ) . '</p>';
					$text .= '<p><a class="' . pmpro_get_element_class( 'pmpro_btn' ) . '" href="' . pmpro_url( 'checkout', '?level=' . $text_level_id . '&ap=' . $post->ID ) . '">' . __( 'Click Here to Check Out', 'pmpro-addon-packages' ) . '</a></p>';
				}
			}
		}
	}

	return $text;
}
add_filter( 'pmpro_no_access_message_body', 'pmproap_pmpro_text_filter' ); // PMPro v3.1+.
add_filter( 'pmpro_non_member_text_filter', 'pmproap_pmpro_text_filter' ); // Pre-PMPro v3.1.
add_filter( 'pmpro_not_logged_in_text_filter', 'pmproap_pmpro_text_filter' ); // Pre-PMPro v3.1.

/**
 * Figure out which PMPro level ID to use for the checkout link for an addon page.
 */
function pmproap_getLevelIDForCheckoutLink( $post_id = null, $user_id = null ) {
	global $current_user, $post;

	// default to current user
	if ( empty( $user_id ) && ! empty( $current_user ) && ! empty( $current_user->ID ) ) {
		$user_id = $current_user->ID;
	}

	// default to current post
	if ( empty( $post_id ) && ! empty( $post ) && ! empty( $post->ID ) ) {
		$post_id = $post->ID;
	}

	// no post, we bail
	if ( empty( $post_id ) ) {
		return false;
	}

	// no user id? make sure it's null
	if ( empty( $user_id ) ) {
		$user_id = null;
	}

	// use current level or offer a free level checkout
	$has_access = pmpro_has_membership_access( $post_id, $user_id, true );
	$post_levels = $has_access[1];

	// make sure membership_level obj is populated
	if ( is_user_logged_in() ) {
		$current_user->membership_level = pmpro_getMembershipLevelForUser( $current_user->ID );
		$current_user->membership_levels = pmpro_getMembershipLevelsForUser( $current_user->ID );
	}

	$text_level_id = null;
	if ( ! empty( $current_user->membership_levels ) ) {
		// Find the first of the user's levels that is required for this post and still allows signups.
		foreach ( $current_user->membership_levels as $level ) {
			if ( empty( $level->allow_signups ) || ! in_array( $level->id, $post_levels ) ) {
				continue;
			}
			$text_level_id = $level->id;
			break;
		}
	}

	// Didn't find a level id to use yet? Find a free level to checkout with.
	if ( empty( $text_level_id ) && ! empty( $post_levels ) ) {
		foreach ( $post_levels as $post_level_id ) {
			$post_level = pmpro_getLevel( $post_level_id );
			if ( ! empty( $post_level->allow_signups ) && pmpro_isLevelFree( $post_level ) ) {
				$text_level_id = $post_level->id;
				break;
			}
		}
	}

	/**
	 * Filter the text_level_id
	 *
	 * @since .7.4
	 * @var  int   $text_level_id ID of level to default to when checking out for an addon package.
	 * @var  int   $post_id       ID of the post for the addon package.
	 * @var  int   $user_id       ID of the user checking out.
	 * @var  array $post_levels   Array of level ids with access to this post.
	 */
	$text_level_id = apply_filters( 'pmproap_text_level_id', $text_level_id, $post_id, $user_id, $post_levels );

	// didn't find a level id to use yet? return false and user's will be linked to the levels page.
	if ( empty( $text_level_id ) ) {
		$text_level_id = false;
	}

	return $text_level_id;
}

/**
 * Ensure that addon package is not lost if user
 * clicks login button on checkout page
 *
 * @param  string $redirect_link after login.
 * @return string
 */
function pmproap_checkout_login_redirect( $redirect_link ) {
	if ( ! empty( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; carries the post ID through the login redirect.
		$redirect_link .= '&ap=' . intval( $_REQUEST['ap'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; see above.
	}
	return $redirect_link;
}
add_filter( 'pmpro_checkout_login_redirect', 'pmproap_checkout_login_redirect' );

/**
 * When checkout is loaded with ap but no level, use the same level
 * that the checkout link on the addon package would use.
 * Falls back to core's default level when no qualifying level is found.
 *
 * @param int $level_id The default level ID for checkout.
 * @return int
 */
function pmproap_pmpro_default_level( $level_id ) {
	if ( empty( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; picks the default checkout level.
		return $level_id;
	}

	$ap = intval( $_REQUEST['ap'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; see above.
	if ( ! pmproap_isPostLocked( $ap ) ) {
		return $level_id;
	}

	$ap_level_id = pmproap_getLevelIDForCheckoutLink( $ap, get_current_user_id() );
	if ( ! empty( $ap_level_id ) ) {
		$level_id = $ap_level_id;
	}

	return $level_id;
}
add_filter( 'pmpro_default_level', 'pmproap_pmpro_default_level' );

/**
 * Add ap to PayPal Express return url parameters
 */
function pmproap_pmpro_paypal_express_return_url_parameters( $params ) {
	if ( ! empty( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; builds the PayPal Express return URL.
		$params['ap'] = isset( $_REQUEST['ap'] ) ? intval( $_REQUEST['ap'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; see above.
	}
	return $params;
}
add_filter( 'pmpro_paypal_express_return_url_parameters', 'pmproap_pmpro_paypal_express_return_url_parameters' );

/**
 * Give the user access to the page after PayPal Standard or CCBill Order Success.
 * Updated to support other gateways, not just PayPal Standard (Keeping the function name as-is for any backwards compatibilty or customizations that were done).
 */
function pmproap_pmpro_updated_order_paypal( $order ) {

	$gateways = apply_filters( 'pmproap_supported_offsite_gateways', array( 'paypalstandard', 'ccbill' ) );

	// Cast it to an array in case it was filtered as a string.
	if ( ! is_array( $gateways ) ) {
		$gateways = array( $gateways );
	}

	if ( ( $order->status == 'success' ) && in_array( $order->gateway, $gateways ) && ( strpos( $order->notes, 'Addon Package:' ) !== false ) ) {
		// Only give access once per order. Later saves of the same order shouldn't re-add removed access or reset its expiration.
		if ( get_pmpro_membership_order_meta( $order->id, 'pmproap_access_granted', true ) ) {
			return;
		}

		preg_match( '/Addon Package:(.*)\(#(\d+)\)/', $order->notes, $matches );
		$pmproap_ap = empty( $matches[2] ) ? 0 : $matches[2];
		if ( ! empty( $pmproap_ap ) ) {
			pmproap_addMemberToPost( $order->user_id, $pmproap_ap );
			update_pmpro_membership_order_meta( $order->id, 'pmproap_access_granted', $pmproap_ap );
		}
	}
}
add_action( 'pmpro_added_order', 'pmproap_pmpro_updated_order_paypal' );
add_action( 'pmpro_updated_order', 'pmproap_pmpro_updated_order_paypal' );

/**
 * Tweak the checkout page when ap is passed in.
 * update the level cost
 */
function pmproap_pmpro_checkout_level( $level ) {
	global $current_user;

	if ( ! isset( $level->id ) ) {
		return $level;
	}

	// are we purchasing a post?
	if ( isset( $_REQUEST['ap'] ) && ! empty( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; adjusts the displayed checkout level.
		$ap = intval( $_REQUEST['ap'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; see above.
		$ap_post = get_post( $ap );
		$pmproap_price = pmproap_normalize_price( get_post_meta( $ap, '_pmproap_price', true ) );

		if ( ! empty( $pmproap_price ) && pmproap_is_valid_package( $ap ) ) {
			if ( pmpro_hasMembershipLevel( $level->id ) ) {
				// already have the membership, so price is just the ap price
				$level->initial_payment = $pmproap_price;

				// zero the rest out
				$level->billing_amount = 0;
				$level->cycle_number = 0;
				$level->trial_amount = 0;
				$level->trial_limit = 0;

				// unset expiration period and number
				$level->expiration_period = null;
				$level->expiration_number = null;

				// Remember that this price doesn't include the membership, in case it ends before payment is completed.
				$level->pmproap_package_only = true;
			} else {
				// add the ap price to the membership
				$level->initial_payment = $level->initial_payment + $pmproap_price;
			}

			// update the name
			if ( pmpro_hasMembershipLevel( $level->id ) ) {
				$level->name = $ap_post->post_title;
			} else {
				$level->name .= sprintf( __( ' + access to %s', 'pmpro-addon-packages' ), $ap_post->post_title );
			}
		} else {
			// woah, they passed a post id that isn't locked down
		}
	}

	return $level;
}
add_filter( 'pmpro_checkout_level', 'pmproap_pmpro_checkout_level' );

/**
 * Stop checkout if the ap passed in is not a valid Addon Package.
 *
 * @param  bool $continue Whether the checkout should continue.
 * @return bool           Whether the checkout should continue.
 */
function pmproap_pmpro_checkout_checks( $continue ) {
	if ( $continue && ! empty( $_REQUEST['ap'] ) && ! pmproap_is_valid_package( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Runs during checkout; PMPro core verifies the checkout nonce. Value is cast with intval() in pmproap_is_valid_package().
		pmpro_setMessage( __( 'The content you are trying to purchase is not available.', 'pmpro-addon-packages' ), 'pmpro_error' );
		$continue = false;
	}

	// The checkout level must be one of the package's required levels, or the member pays but can't view the content.
	if ( $continue && ! empty( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
		$checkout_level = pmpro_getLevelAtCheckout();
		if ( empty( $checkout_level->id ) || ! pmproap_package_requires_level( $_REQUEST['ap'], $checkout_level->id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above. Value is cast with intval() in pmproap_package_requires_level().
			pmpro_setMessage( __( 'The content you are trying to purchase is not available for this membership level.', 'pmpro-addon-packages' ), 'pmpro_error' );
			$continue = false;
		}
	}

	return $continue;
}
add_filter( 'pmpro_checkout_checks', 'pmproap_pmpro_checkout_checks' );

/**
 * Check whether a level is one of an Addon Package's required levels (including category levels).
 *
 * @param int $ap       The Addon Package post ID.
 * @param int $level_id The level ID to check.
 * @return bool True if the level gives access to the package once purchased.
 */
function pmproap_package_requires_level( $ap, $level_id ) {
	if ( ! intval( $ap ) ) {
		return false;
	}

	$has_access  = pmpro_has_membership_access( intval( $ap ), null, true );
	$post_levels = empty( $has_access[1] ) ? array() : array_map( 'intval', $has_access[1] );
	return in_array( (int) $level_id, $post_levels, true );
}

/**
 * Show the same errors when the checkout page first loads, before the user enters any details.
 * On submit, pmproap_pmpro_checkout_checks() sets the error and stops checkout.
 *
 * @param object|null $level The checkout level. Passed by PMPro 3.4+.
 */
function pmproap_pmpro_checkout_preheader_invalid_package( $level = null ) {
	if ( pmpro_was_checkout_form_submitted() || empty( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.
		return;
	}

	// PMPro versions before 3.4 don't pass the level to this hook.
	if ( empty( $level->id ) ) {
		$level = pmpro_getLevelAtCheckout();
	}

	if ( ! pmproap_is_valid_package( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only notice. Value is cast with intval() in pmproap_is_valid_package().
		pmpro_setMessage( __( 'The content you are trying to purchase is not available.', 'pmpro-addon-packages' ), 'pmpro_error' );
	} elseif ( ! empty( $level->id ) && ! pmproap_package_requires_level( $_REQUEST['ap'], $level->id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only notice. Value is cast with intval() in pmproap_package_requires_level().
		pmpro_setMessage( __( 'The content you are trying to purchase is not available for this membership level.', 'pmpro-addon-packages' ), 'pmpro_error' );
	}
}
add_action( 'pmpro_checkout_preheader', 'pmproap_pmpro_checkout_preheader_invalid_package' );

/**
 * Helper function to get the addon package price at checkout.
 *
 * @since 0.1
 */
function pmproap_get_addon_price_at_checkout() {
	// Not cached: a request can complete more than one checkout. The post meta lookup is cached by WordPress.

	// Default price to 0.
	$price = 0;

	// Get the price for the addon package if there is one set.
	if ( isset( $_REQUEST['ap'] ) && ! empty( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only price lookup.
		$ap            = intval( $_REQUEST['ap'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only price lookup.
		$pmproap_price = pmproap_normalize_price( get_post_meta( $ap, '_pmproap_price', true ) );
		if ( ! empty( $pmproap_price ) && pmproap_is_valid_package( $ap ) ) {
			$price = $pmproap_price;
		}
	}

	return $price;
}

if ( ! function_exists( 'pmproap_pmpro_cancel_previous_subscriptions' ) ) {
	/**
	 * Don't unsubscribe to the old level after checkout.
	 *
	 * @since 0.1
	 *
	 * @param bool $cancel Whether to cancel the previous subscription.
	 */
	function pmproap_pmpro_cancel_previous_subscriptions( $cancel ) {
		global $pmproap_package_only_checkout;

		// Only keep the subscription when buying a package for a level the member already had.
		if ( ! empty( $pmproap_package_only_checkout ) ) {
			return false;
		} else {
			return $cancel;
		}
	}
}
add_filter( 'pmpro_cancel_previous_subscriptions', 'pmproap_pmpro_cancel_previous_subscriptions' );

/**
 * Before checkout changes memberships, remember if this is a package-only purchase:
 * a priced package for a level the purchaser already holds.
 *
 * This can't be decided inside pmpro_cancel_previous_subscriptions: by then core has already
 * marked the held level's row "changed". Uses the checkout's user, so webhooks work too.
 *
 * @since 0.9.4
 *
 * @param int    $user_id The user checking out.
 * @param object $morder  The checkout order.
 */
function pmproap_pmpro_checkout_before_change_membership_level( $user_id, $morder ) {
	global $pmproap_package_only_checkout, $pmproap_membership_ended_checkout;
	$pmproap_package_only_checkout     = null;
	$pmproap_membership_ended_checkout = null;

	$user_id  = (int) $user_id;
	$level_id = empty( $morder->membership_id ) ? 0 : (int) $morder->membership_id;
	if ( $user_id < 1 || $level_id < 1 ) {
		return;
	}

	// Use the purchaser's active memberships, not an access check that other Add Ons may filter.
	$levels    = pmpro_getMembershipLevelsForUser( $user_id );
	$has_level = ! empty( $levels ) && in_array( $level_id, array_map( 'intval', wp_list_pluck( $levels, 'id' ) ), true );
	if ( $has_level && ! empty( pmproap_get_addon_price_at_checkout() ) ) {
		$pmproap_package_only_checkout = array(
			'user_id'  => $user_id,
			'level_id' => $level_id,
		);
	} elseif ( ! $has_level && ! empty( $morder->membership_level->pmproap_package_only ) ) {
		// They had the level when they started this checkout, but it ended before the payment was completed.
		$pmproap_membership_ended_checkout = array(
			'user_id'  => $user_id,
			'level_id' => $level_id,
		);
	}
}
add_action( 'pmpro_checkout_before_change_membership_level', 'pmproap_pmpro_checkout_before_change_membership_level', 1, 2 );

/**
 * Forget the package-only decision once the checkout's own membership change is done.
 * Other membership changes in the same request (e.g. made by another Add On) don't count.
 *
 * @since 0.9.4
 *
 * @param int $level_id The level the user was changed to.
 * @param int $user_id  The user whose membership changed.
 */
function pmproap_clear_package_only_checkout( $level_id, $user_id ) {
	global $pmproap_package_only_checkout, $pmproap_membership_ended_checkout;
	if ( ! empty( $pmproap_package_only_checkout )
		&& (int) $user_id === $pmproap_package_only_checkout['user_id']
		&& (int) $level_id === $pmproap_package_only_checkout['level_id'] ) {
		$pmproap_package_only_checkout = null;
	}
	if ( ! empty( $pmproap_membership_ended_checkout )
		&& (int) $user_id === $pmproap_membership_ended_checkout['user_id']
		&& (int) $level_id === $pmproap_membership_ended_checkout['level_id'] ) {
		$pmproap_membership_ended_checkout = null;
	}
}
add_action( 'pmpro_after_change_membership_level', 'pmproap_clear_package_only_checkout', 1, 2 );

/**
 * Also forget it after the checkout, in case the level change didn't report it.
 *
 * @since 0.9.4
 *
 * @param int    $user_id The user who checked out.
 * @param object $morder  The checkout order.
 */
function pmproap_pmpro_after_checkout_clear_package_only( $user_id, $morder = null ) {
	pmproap_clear_package_only_checkout( empty( $morder->membership_id ) ? 0 : $morder->membership_id, $user_id );
}
add_action( 'pmpro_after_checkout', 'pmproap_pmpro_after_checkout_clear_package_only', 1, 2 );

/**
 * If the membership ended before a package-only payment was completed, don't give the membership back.
 * Core always adds the checkout level, so end it right away. The purchaser still gets the package.
 *
 * The expiration job removes the level. Cancelling it during checkout would run the cancellation hooks before
 * other code hears that the level was added, and the confirmation page needs the purchaser to have the level.
 *
 * @since 0.9.6
 *
 * @param string $enddate The end date.
 * @return string The end date.
 */
function pmproap_pmpro_checkout_end_date_membership_ended( $enddate ) {
	global $pmproap_membership_ended_checkout;
	return empty( $pmproap_membership_ended_checkout ) ? $enddate : current_time( 'mysql' );
}
add_filter( 'pmpro_checkout_end_date', 'pmproap_pmpro_checkout_end_date_membership_ended', 20 );

/**
 * In that same case, keep any other level that the purchaser has changed to since.
 * Only applies until pmproap_clear_package_only_checkout() runs, after the checkout's own membership change.
 *
 * @since 0.9.6
 *
 * @param bool $deactivate Whether to deactivate the purchaser's old levels.
 * @return bool Whether to deactivate the purchaser's old levels.
 */
function pmproap_pmpro_deactivate_old_levels_membership_ended( $deactivate ) {
	global $pmproap_membership_ended_checkout;
	return empty( $pmproap_membership_ended_checkout ) ? $deactivate : false;
}
add_filter( 'pmpro_deactivate_old_levels', 'pmproap_pmpro_deactivate_old_levels_membership_ended' );

if ( ! function_exists( 'pmproap_pmpro_checkout_end_date' ) ) {
	/**
	 * Keep current enddate.
	 *
	 * @since 0.1
	 *
	 * @param string $enddate The end date.
	 * @param int    $user_id The user ID.
	 *
	 * @return string The end date.
	 */
	function pmproap_pmpro_checkout_end_date( $enddate, $user_id, $pmpro_level, $startdate ) {
		$user_level = pmpro_getSpecificMembershipLevelForUser( $user_id, $pmpro_level->id );
		if ( ! empty( pmproap_get_addon_price_at_checkout() ) && ! empty( $user_level ) && ! empty( $user_level->enddate ) && $user_level->enddate != '0000-00-00 00:00:00' ) {
			return date_i18n( 'Y-m-d H:i:s', $user_level->enddate );
		} else {
			return $enddate;
		}
	}
}
add_filter( 'pmpro_checkout_end_date', 'pmproap_pmpro_checkout_end_date', 10, 4 );


if ( ! function_exists( 'pmproap_pmpro_show_discount_code' ) ) {
	/**
	 * Don't show the discount code field.
	 *
	 * @since 0.1
	 *
	 * @param bool $show Whether to show the discount code field.
	 * @return bool Whether to show the discount code field.
	 */
	function pmproap_pmpro_show_discount_code( $show ) {
		if ( ! empty( pmproap_get_addon_price_at_checkout() ) ) {
			return false;
		} else {
			return $show;
		}
	}
}
add_filter( 'pmpro_show_discount_code', 'pmproap_pmpro_show_discount_code' );

if ( ! function_exists( 'pmproap_pmpro_checkout_boxes' ) ) {
	/**
	 * Add hidden input to carry ap value.
	 *
	 * @since 0.1
	 */
	function pmproap_pmpro_checkout_boxes() {
		if ( ! empty( pmproap_get_addon_price_at_checkout() ) ) {
			?>
			<input type="hidden" name="ap" value="<?php echo esc_attr( intval( $_REQUEST['ap'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Read-only; only reached when pmproap_get_addon_price_at_checkout() found a non-empty ap. ?>"/>
			<?php
		}
	}
}
add_action( 'pmpro_checkout_boxes', 'pmproap_pmpro_checkout_boxes' );

if ( ! function_exists( 'pmproap_pmpro_after_checkout' ) ) {
	/**
	 * Give the user access to the page after checkout.
	 *
	 * @since 0.1
	 *
	 * @param int $user_id The user ID.
	 */
	function pmproap_pmpro_after_checkout( $user_id ) {
		global $pmproap_ap;
		if ( ! empty( $_SESSION['ap'] ) ) {
			$pmproap_ap = intval( $_SESSION['ap'] );
			unset( $_SESSION['ap'] );
		} elseif ( ! empty( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Runs on pmpro_after_checkout; PMPro core verifies the checkout nonce before this fires.
			$pmproap_ap = intval( $_REQUEST['ap'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
		}

		if ( ! empty( $pmproap_ap ) && pmproap_is_valid_package( $pmproap_ap ) ) {
			pmproap_addMemberToPost( $user_id, $pmproap_ap );
		} else {
			// Keep an invalid ap out of the confirmation URL.
			$pmproap_ap = null;
		}
	}
}
add_action( 'pmpro_after_checkout', 'pmproap_pmpro_after_checkout' );

if ( ! function_exists( 'pmproap_pmpro_confirmation_url' ) ) {
	/**
	 * Update the confirmation url.
	 *
	 * @since 0.1
	 *
	 * @param string $url The confirmation url.
	 * @return string The confirmation url.
	 */
	function pmproap_pmpro_confirmation_url( $url ) {
		global $pmproap_ap;
		if ( ! empty( $pmproap_ap ) ) {
			$url = add_query_arg( 'ap', $pmproap_ap, $url );
		}
		return $url;
	}
}
add_filter( 'pmpro_confirmation_url', 'pmproap_pmpro_confirmation_url', 10, 3 );

/**
 * Remove level description if checking out for level you already have.
 *
 * @param  object $level Level object to be filtered.
 * @return object $level The filtered level object.
 */
function pmproap_pmpro_checkout_level_have_it( $level ) {
	global $pmpro_pages;
	// Bail if level object or level description is empty.
	if ( empty( $level ) || empty( $level->description ) ) {
		return $level;
	}

	// only checkout page, with ap passed in, and have the level checking out for
	if ( ! empty( $pmpro_pages['checkout'] ) && is_page( $pmpro_pages['checkout'] ) &&
		! empty( $_REQUEST['ap'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display check.
		pmpro_hasMembershipLevel( $level->id )
	) {
		$level->description = '';
	}

	return $level;
}

add_filter( 'pmpro_checkout_level', 'pmproap_pmpro_checkout_level_have_it' );

/**
 * Remove "membership level" from name if the user already has a level.
 *
 * @param  string $translated_text Translated text.
 * @param  string $text            Original text.
 * @param  string $domain          Text domain.
 * @return string                  Filtered text.
 */
function pmproap_gettext_you_have_selected( $translated_text, $text, $domain ) {
	global $pmpro_pages;
	// only checkout page, with ap passed in, and "you have selected..." string, and have the level checking out for
	if ( ! empty( $pmpro_pages['checkout'] ) && is_page( $pmpro_pages['checkout'] ) &&
		! empty( $_REQUEST['ap'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display check.
		$domain == 'paid-memberships-pro' &&
		strpos( $text, 'have selected' ) !== false ) {
		// Get the level being purchased.
		$checkout_level = pmpro_getLevelAtCheckout();
		if ( ! empty( $checkout_level ) && pmpro_hasMembershipLevel( $checkout_level->id ) ) {
			$translated_text = str_replace( __( ' membership level', 'pmpro-addon-packages' ), '', $translated_text );
			$translated_text = str_replace( __( 'You have selected the', 'pmpro-addon-packages' ), __( 'You are purchasing additional access to:', 'pmpro-addon-packages' ), $translated_text );
		}
	}
	return $translated_text;
}

add_filter( 'gettext', 'pmproap_gettext_you_have_selected', 10, 3 );

/**
 * Remove "for membership" from cost text
 *
 * @param  string $text  Level cost text.
 * @param  object $level Level object to build text from.
 * @return string        Filtered text.
 */
function pmproap_pmpro_level_cost_text( $text, $level ) {
	global $pmpro_pages;
	// only checkout page, with ap passed in, and have the level checking out for
	if ( ! empty( $pmpro_pages['checkout'] ) && is_page( $pmpro_pages['checkout'] ) &&
		! empty( $_REQUEST['ap'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display check.
		pmpro_hasMembershipLevel( $level->id ) ) {
		$text = str_replace( __( 'The price for membership', 'pmpro-addon-packages' ), __( 'The price', 'pmpro-addon-packages' ), $text );
		$text = str_replace( __( ' now', 'pmpro-addon-packages' ), '', $text );
	}

	return $text;
}

add_filter( 'pmpro_level_cost_text', 'pmproap_pmpro_level_cost_text', 10, 2 );

/**
 * Add info on addon to notes section of order.
 */
function pmproap_pmpro_added_order( $order ) {
	global $pmpro_pages;

	if ( ! empty( $pmpro_pages['checkout'] ) && is_page( $pmpro_pages['checkout'] ) && ! empty( $_REQUEST['ap'] ) && pmproap_is_valid_package( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Runs on pmpro_added_order during checkout; PMPro core verifies the checkout nonce. Value is cast with intval() in pmproap_is_valid_package().
		global $wpdb;
		$post = get_post( intval( $_REQUEST['ap'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
		$order->notes .= 'Addon Package: ' . $post->post_title . ' (#' . $post->ID . ")\n";
		$sqlQuery = $wpdb->prepare(
			"UPDATE {$wpdb->pmpro_membership_orders} SET notes = %s WHERE id = %d LIMIT 1",
			$order->notes,
			$order->id
		);
		$wpdb->query( $sqlQuery ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; PMPro custom table.
	}

	return $order;
}

add_filter( 'pmpro_added_order', 'pmproap_pmpro_added_order' );

/**
 * Insert Addon Package column to Orders CSV export.
 *
 * @since 0.6
 */
function pmproap_pmpro_orders_csv_extra_columns( $columns ) {
	$columns['addon_package'] = 'pmproap_csv_addon_package';
	return $columns;
}
add_filter( 'pmpro_orders_csv_extra_columns', 'pmproap_pmpro_orders_csv_extra_columns' );

/**
 * Update the confirmation page to have a link to the purchased page.
 */
function pmproap_pmpro_confirmation_message( $message ) {
	if ( ! empty( $_REQUEST['ap'] ) && pmproap_is_valid_package( $_REQUEST['ap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only confirmation message. Value is cast with intval() in pmproap_is_valid_package().
		$ap = intval( $_REQUEST['ap'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation message.
		$ap_post = get_post( $ap );

		$message .= '<p class="pmproap_confirmation">' . sprintf( __( 'Continue on to %s.', 'pmpro-addon-packages' ), '<a href="' . esc_url( get_permalink( $ap_post->ID ) ) . '">' . esc_html( $ap_post->post_title ) . '</a>' ) . '</p>';
	}
	return $message;
}

add_filter( 'pmpro_confirmation_message', 'pmproap_pmpro_confirmation_message' );

/**
 * Show purchased posts on the account page
 */
function pmproap_pmpro_member_links_top() {
	global $current_user;
	$user_id = $current_user->ID;

	$post_ids = get_user_meta( $user_id, '_pmproap_posts', true );
	if ( is_array( $post_ids ) ) {
		foreach ( $post_ids as $post_id ) {
			$apost = get_post( $post_id );
			
			// In case the post is deleted, trashed, drafted, etc. Just skip it.
			if ( empty( $apost ) || $apost->post_status != 'publish' ) {
				continue;
			}
			?>
			<li class="<?php echo esc_attr( pmpro_get_element_class( 'pmpro_list_item' ) ); ?>">
				<a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo wp_kses_post( $apost->post_title ); ?></a>
				<?php
					// Get the expiration date for the Addon Package.
					$pmproap_ap_exp_date = get_user_meta( $user_id, 'pmproap_post_id_' . $post_id . '_exp_date', true );

					if ( ! empty( $pmproap_ap_exp_date ) ) {
						printf( esc_html__( '(Access expires on %s)', 'pmpro-addon-packages' ), esc_html( date_i18n( get_option( 'date_format' ), $pmproap_ap_exp_date ) ) );
					}
				?>
			</li>
			<?php
		}
	}
}
add_action( 'pmpro_member_links_top', 'pmproap_pmpro_member_links_top' );

/**
 * Show purchased post on the order.
 *
 * @since 0.1
 *
 * @param  string $pmpro_order_single_meta The order meta.
 * @param  object $pmpro_order             The order object.
 * @return string                          The filtered order meta.
 */
function pmproap_pmpro_order_single_meta( $pmpro_order_single_meta, $pmpro_order ) {
	// If the invoice is empty, return the order meta.
	if ( empty( $pmpro_order ) ) {
		return $pmpro_order_single_meta;
	}

	// Get the Addon Package post ID from the order notes.
	$pmpro_order_notes = $pmpro_order->notes;

	// If the notes are empty, return the order meta.
	if ( empty( $pmpro_order_notes ) ) {
		return $pmpro_order_single_meta;
	}

	// Get the Addon Package post ID from the order notes.
	preg_match( '/Addon Package:(.*)\(#(\d+)\)/', $pmpro_order_notes, $matches );
	if ( empty( $matches[2] ) ) {
		return $pmpro_order_single_meta;
	}
	$pmproap_ap_id = $matches[2];

	// Show the Addon Package on the order if it is published.
	$apost = get_post( $pmproap_ap_id );
	if ( empty( $apost ) || $apost->post_status != 'publish' ) {
		return $pmpro_order_single_meta;
	}

	// Return if this user no longer has access to the Addon Package.
	if ( ! pmproap_hasAccess( $pmpro_order->user_id, $pmproap_ap_id ) ) {
		return $pmpro_order_single_meta;
	}

	$pmpro_order_single_meta['addon_package']['label'] = esc_html__( 'Additional Access', 'pmpro-addon-packages' );
	$pmpro_order_single_meta['addon_package']['value'] = '<a href="' . get_permalink( $pmproap_ap_id ) . '">' . $apost->post_title . '</a>';

	// Get the expiration date for the Addon Package.
	$pmproap_ap_exp_date = get_user_meta( $pmpro_order->user_id, 'pmproap_post_id_' . $pmproap_ap_id . '_exp_date', true );

	if ( ! empty( $pmproap_ap_exp_date ) ) {
		$pmpro_order_single_meta['addon_package']['value'] .= '<br />' . sprintf( __( 'Expires on %s', 'pmpro-addon-packages' ), esc_html( date_i18n( get_option( 'date_format' ), $pmproap_ap_exp_date ) ) );
	}

	return $pmpro_order_single_meta;
}
add_action( 'pmpro_order_single_meta', 'pmproap_pmpro_order_single_meta', 10, 2 );

/**
 * Show the purchased pages for each user on the edit user/profile  page of the admin
 */
function pmproap_profile_fields( $user_id ) {
	if ( is_object( $user_id ) ) {
		$user_id = $user_id->ID;
	}

	if ( ! current_user_can( 'administrator' ) ) {
		return false;
	}
?>
<h2><?php esc_html_e( 'Purchased Addon Packages', 'pmpro-addon-packages' ); ?></h2>
<table class="form-table">
	<?php
		$user_posts = get_user_meta( $user_id, '_pmproap_posts', true );
	if ( ! empty( $user_posts ) ) {
		foreach ( $user_posts as $upost_id ) {
			?>
			<tr>
			<th></th>
			<td>
				<?php
					$upost = get_post( $upost_id );
					
					// Show dummy info if the post was deleted/missing.
					if ( empty( $upost ) ) {
						$upost = new stdClass();
						$upost->ID = $upost_id;
						$upost->post_title = sprintf( __( '[Deleted Post with ID#%s]', 'pmpro-addon-packages' ), $upost_id );
					}
					?>
						<span id="pmproap_remove_span_<?php echo esc_attr( $upost->ID ); ?>">
						<a target="_blank" href="<?php echo esc_attr( get_permalink( $upost->ID ) ); ?>"><?php echo wp_kses_post( $upost->post_title ); ?></a>
						&nbsp; <a style="color: red;" id="pmproap_remove_<?php echo esc_attr( $upost->ID ); ?>" class="pmproap_remove" href="javascript:void(0);"><?php esc_html_e( 'remove', 'pmpro-addon-packages' ); ?></a>
						</span>
										</td>
			</tr>
			<?php
		}
	}
	?>
	<tr>
		<th><?php esc_html_e( 'Give this User a Package', 'pmpro-addon-packages' ); ?></th>
		<td>
			<input type="text" id="new_pmproap_posts_1" name="new_pmproap_posts[]" size="10" value="" /> <small><?php esc_html_e( 'Enter a post/page ID', 'pmpro-addon-packages' ); ?></small>
		</td>
	</tr>
	<tr id="pmproap_add_tr">
		<th></th>
		<td>
			<a id="pmproap_add" href="javascript:void(0);"><?php esc_html_e( '+ Add Another', 'pmpro-addon-packages' ); ?></a>
		</td>
	</tr>
</table>
<input type="hidden" id="remove_pmproap_posts" name="remove_pmproap_posts" value="" />
<?php wp_nonce_field( 'pmproap_profile_fields_update', 'pmproap_profile_fields_nonce', false ); ?>
<script>
	var npmproap_adds = 1;
	jQuery(function() {
		//too add another text input for a new package
		jQuery('#pmproap_add').click(function() {
			npmproap_adds++;
			jQuery('#pmproap_add_tr').before('<tr><th></th><td><input type="text" id="new_pmproap_posts_' + npmproap_adds + '" name="new_pmproap_posts[]" size="10" value="" /> <small><?php esc_html_e( 'Enter a post/page ID', 'pmpro-addon-packages' ); ?></small></td></tr>');
		});

			//removing a package
			jQuery('.pmproap_remove').click(function () {
				var thispost = jQuery(this);
				var thisid = thispost.attr('id').replace('pmproap_remove_', '');

				//strike through the post
				jQuery('#pmproap_remove_span_' + thisid).css('text-decoration', 'line-through');

				//add id to remove list
				jQuery('#remove_pmproap_posts').val(jQuery('#remove_pmproap_posts').val() + thisid + ',');
			});
		});
	</script>
	<?php
}
/**
 * Add or remove user from packages when updating via the edit user page in the dashboard.
 */
function pmproap_profile_fields_update() {
	if ( isset( $_REQUEST['new_pmproap_posts'] ) || isset( $_REQUEST['remove_pmproap_posts'] ) ) {
		// Only users who can see the package fields can save them.
		if ( ! current_user_can( 'administrator' ) ) {
			return false;
		}

		// Check the nonce output with the package fields.
		if ( ! isset( $_REQUEST['pmproap_profile_fields_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['pmproap_profile_fields_nonce'] ) ), 'pmproap_profile_fields_update' ) ) {
			return false;
		}

		// get the user id
		global $wpdb, $current_user, $user_ID;
		wp_get_current_user();

		if ( ! empty( $_REQUEST['user_id'] ) ) {
			$user_ID = intval( $_REQUEST['user_id'] );
		}

		if ( ! current_user_can( 'edit_user', $user_ID ) ) {
			return false;
		}

		// adding
		if ( is_array( $_REQUEST['new_pmproap_posts'] ) ) {
			foreach ( $_REQUEST['new_pmproap_posts'] as $post_id ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is cast with intval() below.
				$post_id = intval( $post_id );
				if ( ! empty( $post_id ) ) {
					pmproap_addMemberToPost( $user_ID, $post_id );
				}
			}
		}

		// remove
		if ( ! empty( $_REQUEST['remove_pmproap_posts'] ) ) {
			// convert to array
			$post_ids = explode( ',', sanitize_text_field( wp_unslash( $_REQUEST['remove_pmproap_posts'] ) ) );
			foreach ( $post_ids as $post_id ) {
				$post_id = intval( $post_id );
				if ( ! empty( $post_id ) ) {
					pmproap_removeMemberFromPost( $user_ID, $post_id );
				}
			}
		}
	}
}

add_action( 'show_user_profile', 'pmproap_profile_fields' );
add_action( 'edit_user_profile', 'pmproap_profile_fields' );
add_action( 'profile_update', 'pmproap_profile_fields_update' );

/**
 * Add expiration date to user meta when a user is added to a package.
 *
 * @param  int $user_id ID of user being added to a package.
 * @param  int $post_id ID of the post/package the user is being added to.
 */
function pmproap_add_exp_date( $user_id, $post_id ) {
	if ( defined( 'PMPROAP_EXP_DAYS' ) && PMPROAP_EXP_DAYS > 0 ) {
		$expdate = strtotime( '+' . PMPROAP_EXP_DAYS . ' days' );
		update_user_meta( $user_id, 'pmproap_post_id_' . $post_id . '_exp_date', $expdate );
	}
}

add_action( 'pmproap_action_add_to_package', 'pmproap_add_exp_date', 10, 2 );
/**
 * Remove expiration date in user meta when a user is removed from a package.
 *
 * @param  int $user_id ID of user being removed from a package.
 * @param  int $post_id ID of the post/package the user is being removed from.
 */
function pmproap_remove_exp_date( $user_id, $post_id ) {
	if ( get_user_meta( $user_id, 'pmproap_post_id_' . $post_id . '_exp_date' ) ) {
		delete_user_meta( $user_id, 'pmproap_post_id_' . $post_id . '_exp_date' );
	}
}

add_action( 'pmproap_action_remove_from_package', 'pmproap_remove_exp_date', 10, 2 );

/**
 * Function to print Addon Package to Orders CSV export.
 *
 * @param $order MemberOrder.
 *
 * @since 0.5.2
 */
function pmproap_csv_addon_package( $order ) {
	$ap = preg_match( '/Addon Package: (.*\))/', $order->notes, $matches );
	if ( ! empty( $ap ) ) {
		return $matches[1];
	} else {
		return '';
	}
}

/**
 * Function to add links to the plugin row meta.
 */
function pmproap_plugin_row_meta( $links, $file ) {
	if ( strpos( $file, 'pmpro-addon-packages.php' ) !== false ) {
		$new_links = array(
			'<a href="' . esc_url( 'http://www.paidmembershipspro.com/add-ons/plus-add-ons/pmpro-purchase-access-to-a-single-page/' ) . '" title="' . esc_attr( __( 'View Documentation', 'pmpro-addon-packages' ) ) . '">' . __( 'Docs', 'pmpro-addon-packages' ) . '</a>',
			'<a href="' . esc_url( 'http://paidmembershipspro.com/support/' ) . '" title="' . esc_attr( __( 'Visit Customer Support Forum', 'pmpro-addon-packages' ) ) . '">' . __( 'Support', 'pmpro-addon-packages' ) . '</a>',
		);
		$links = array_merge( $links, $new_links );
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'pmproap_plugin_row_meta', 10, 2 );
