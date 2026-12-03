<?php
/**
 * File: cart-calculations.php
 * Description: Handles cart-level calculations, session updates, and price modifications for InterSoccer WooCommerce.
 * Dependencies: WooCommerce, product-types.php, product-camps.php, product-course.php, discounts.php
 * Author: Jeremy Lee
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Day values posted from camp_days[] fields (becomes $_POST['camp_days'] in PHP).
 *
 * @return string[]
 */
function intersoccer_get_posted_camp_days($variation_id = 0) {
    if (!isset($_POST['camp_days']) || !is_array($_POST['camp_days'])) {
        return [];
    }
    if (function_exists('intersoccer_normalize_posted_camp_days')) {
        return intersoccer_normalize_posted_camp_days($_POST['camp_days'], $variation_id);
    }
    $out = [];
    foreach ($_POST['camp_days'] as $d) {
        $d = sanitize_text_field(wp_unslash((string) $d));
        if ($d !== '') {
            $out[] = $d;
        }
    }
    return $out;
}

/**
 * Resolve posted attendee value to intersoccer_players index (numeric or full-name match).
 *
 * @param int    $user_id Logged-in customer (0 when guest).
 * @param string $raw     Raw POST value.
 * @return int|string|null Canonical intersoccer_players key when resolvable (int for numeric keys).
 */
function intersoccer_resolve_player_index_from_posted_attendee_string($user_id, $raw) {
    $v = trim((string) $raw);
    if ($v === '') {
        return null;
    }

    $uid = (int) $user_id;
    if ($uid > 0 && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v)
        && function_exists('intersoccer_get_player_by_id')) {
        $by_id = intersoccer_get_player_by_id($uid, $v);
        if ($by_id !== null) {
            return $by_id['key'];
        }
    }

    if (preg_match('/^\d+$/', $v)) {
        $n = absint($v);
        $uid = (int) $user_id;
        if ($uid > 0 && function_exists('intersoccer_get_user_players') && function_exists('intersoccer_resolve_intersoccer_players_meta_key')) {
            $players = intersoccer_get_user_players($uid);
            if (is_array($players) && $players !== []) {
                $slot = intersoccer_resolve_intersoccer_players_meta_key($players, $n);
                if ($slot !== null) {
                    return is_int($slot) ? $slot : (is_string($slot) && ctype_digit((string) $slot) ? (int) $slot : $slot);
                }
            }
        }
        return $n;
    }
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !function_exists('intersoccer_get_user_players')) {
        return null;
    }
    $players = intersoccer_get_user_players($user_id);
    if (!is_array($players)) {
        return null;
    }
    $needle = strtolower(preg_replace('/\s+/u', ' ', $v));
    foreach ($players as $idx => $p) {
        if (!is_array($p)) {
            continue;
        }
        $full = trim(preg_replace('/\s+/u', ' ', ($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')));
        if ($full === '') {
            continue;
        }
        if (strtolower($full) === $needle) {
            return (int) $idx;
        }
    }
    return null;
}

if (!function_exists('intersoccer_resolve_attendee_product_id')) {
    /**
     * Resolve a product ID or WC_Product (including variations) to a parent product ID.
     *
     * Cart lines often pass $cart_item['data'] (a WC_Product_Variation). Casting that
     * object with (int) emits a PHP warning and yields a wrong ID.
     *
     * @param int|WC_Product|object $product Product ID or product object.
     * @return int Parent product ID, or 0 when unresolved.
     */
    function intersoccer_resolve_attendee_product_id($product) {
        if (is_object($product) && method_exists($product, 'get_id')) {
            $id = (int) $product->get_id();
            if (
                method_exists($product, 'is_type')
                && $product->is_type('variation')
                && method_exists($product, 'get_parent_id')
            ) {
                $parent_id = (int) $product->get_parent_id();
                if ($parent_id > 0) {
                    return $parent_id;
                }
            }
            // Variation without is_type(), or parent_id available: prefer parent when set.
            if (method_exists($product, 'get_parent_id')) {
                $parent_id = (int) $product->get_parent_id();
                if ($parent_id > 0) {
                    return $parent_id;
                }
            }
            return $id > 0 ? $id : 0;
        }

        if (is_numeric($product)) {
            return (int) $product;
        }

        return 0;
    }
}

if (!function_exists('intersoccer_product_requires_attendee')) {
    /**
     * Determine if a product requires an attendee (player) assignment at add-to-cart.
     *
     * The rule: camp, course, and birthday products all require attendee selection.
     * Also matches:
     * - Product attribute intersoccer-requires-attendee = yes
     * - Product category contains camp/course/birthday (term name or slug)
     * - Product name/slug contains camp/course
     *
     * @param int|WC_Product|object $product_id Parent product ID, or a WC_Product / variation.
     * @return bool True when an attendee must be assigned.
     */
    function intersoccer_product_requires_attendee($product_id) {
        $product_id = intersoccer_resolve_attendee_product_id($product_id);
        if ($product_id <= 0) {
            return false;
        }

        $product_type = intersoccer_get_product_type($product_id);
        if (in_array($product_type, ['camp', 'course', 'birthday'], true)) {
            return true;
        }

        $product = wc_get_product($product_id);
        if (!$product) {
            return false;
        }

        $attributes = $product->get_attributes();
        if (isset($attributes['pa_intersoccer-requires-attendee'])) {
            $attr = $attributes['pa_intersoccer-requires-attendee'];
            if ($attr instanceof WC_Product_Attribute) {
                $options = $attr->get_options();
                $term_ids = is_array($options) ? $options : [];
                foreach ($term_ids as $term_id) {
                    $term = get_term($term_id, 'pa_intersoccer-requires-attendee');
                    if ($term && !is_wp_error($term)) {
                        $slug = strtolower($term->slug);
                        if ($slug === 'yes' || $slug === 'oui' || $slug === 'ja' || $slug === '1' || $slug === 'true') {
                            return true;
                        }
                    }
                }
            }
        }

        $categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'all']);
        if (!is_wp_error($categories) && is_array($categories)) {
            foreach ($categories as $cat) {
                $hay = strtolower(($cat->slug ?? '') . ' ' . ($cat->name ?? ''));
                if (preg_match('/\b(camp|course|birthday)\b/i', $hay)) {
                    return true;
                }
            }
        }

        $title = strtolower($product->get_name());
        $slug = strtolower($product->get_slug());
        if (preg_match('/\b(camp|course)\b/i', $title) || preg_match('/\b(camp|course)\b/i', $slug)) {
            return true;
        }

        return (bool) apply_filters('intersoccer_product_requires_attendee', false, $product_id);
    }
}

if (!function_exists('intersoccer_has_posted_player_assignment')) {
    /**
     * Check if a valid player assignment was posted in the current add-to-cart request.
     *
     * @return bool True when a non-empty player index or ID was posted.
     */
    function intersoccer_has_posted_player_assignment() {
        foreach (['player_assignment', 'assigned_attendee', 'assigned_player_id'] as $field) {
            if (isset($_POST[$field])) {
                $val = trim((string) wp_unslash($_POST[$field]));
                // "0" is a valid first-player index in intersoccer_players; only empty means missing.
                if ($val !== '') {
                    return true;
                }
            }
        }
        return false;
    }
}

/**
 * Player index from the add-to-cart request (intersoccer_players array key).
 * Elementor uses player_assignment; variation-details.js syncs assigned_attendee (index or display name).
 *
 * @return int|string|null Canonical meta key when resolvable; null when not posted or not resolvable.
 */
function intersoccer_get_posted_player_assignment_index() {
    $uid = (int) get_current_user_id();
    if (isset($_POST['player_assignment']) && $_POST['player_assignment'] !== '' && $_POST['player_assignment'] !== null) {
        $resolved = intersoccer_resolve_player_index_from_posted_attendee_string($uid, (string) wp_unslash($_POST['player_assignment']));
        if ($resolved !== null) {
            return $resolved;
        }
    }
    if (isset($_POST['assigned_attendee']) && $_POST['assigned_attendee'] !== '' && $_POST['assigned_attendee'] !== null) {
        $resolved = intersoccer_resolve_player_index_from_posted_attendee_string($uid, (string) wp_unslash($_POST['assigned_attendee']));
        if ($resolved !== null) {
            return $resolved;
        }
    }
    return null;
}

/**
 * Stable player UUID from add-to-cart POST when provided.
 *
 * @return string Empty when not posted.
 */
function intersoccer_get_posted_assigned_player_id() {
    if (isset($_POST['assigned_player_id']) && $_POST['assigned_player_id'] !== '') {
        return sanitize_text_field(wp_unslash((string) $_POST['assigned_player_id']));
    }

    $uid = (int) get_current_user_id();
    foreach (['player_assignment', 'assigned_attendee'] as $field) {
        if (!isset($_POST[$field]) || $_POST[$field] === '') {
            continue;
        }
        $raw = trim((string) wp_unslash($_POST[$field]));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $raw)) {
            return sanitize_text_field($raw);
        }
        if ($uid > 0 && function_exists('intersoccer_get_player_by_id') && preg_match('/^\d+$/', $raw)) {
            $index = intersoccer_get_posted_player_assignment_index();
            if ($index !== null && function_exists('intersoccer_get_player_by_index')) {
                $row = intersoccer_get_player_by_index($uid, $index);
                if (is_array($row) && !empty($row['player_id'])) {
                    return (string) $row['player_id'];
                }
            }
        }
    }

    return '';
}

/**
 * Variable camp/course products must POST the full variation form (player, days, etc.).
 */
add_filter(
    'woocommerce_product_supports',
    static function ($supports, $feature, $product) {
        if ($feature !== 'ajax_add_to_cart') {
            return $supports;
        }
        if (!$product instanceof WC_Product || !$product->is_type('variable')) {
            return $supports;
        }
        if (!function_exists('intersoccer_get_product_type')) {
            return $supports;
        }
        $ptype = intersoccer_get_product_type($product->get_id());
        if (in_array($ptype, ['camp', 'course'], true)) {
            return false;
        }
        return $supports;
    },
    10,
    3
);

/**
 * Add custom data from product form to cart item.
 */
add_filter('woocommerce_add_cart_item_data', 'intersoccer_add_custom_cart_item_data', 10, 3);
function intersoccer_add_custom_cart_item_data($cart_item_data, $product_id, $variation_id) {
    intersoccer_debug('Add cart item: product=' . $product_id . ', variation=' . $variation_id);

    $posted_player_id = intersoccer_get_posted_assigned_player_id();
    if ($posted_player_id !== '') {
        $cart_item_data['assigned_player_id'] = $posted_player_id;
        // Hash cart lines by posted UUID first so siblings never merge when resolution is delayed.
        $cart_item_data['unique_key'] = 'player_' . $posted_player_id;
    }

    // Assigned player (player_assignment or hidden assigned_attendee from variation-details.js)
    $posted_player_index = intersoccer_get_posted_player_assignment_index();
    if ($posted_player_index !== null) {
        $cart_item_data['assigned_player'] = $posted_player_index;
        $user_id = get_current_user_id();
        $player_details = intersoccer_get_player_details($user_id, $cart_item_data['assigned_player']);
        $cart_item_data['assigned_attendee'] = $player_details['name'];
        if (!empty($player_details['player_id'])) {
            $cart_item_data['assigned_player_id'] = $player_details['player_id'];
            if (empty($cart_item_data['unique_key'])) {
                $cart_item_data['unique_key'] = 'player_' . $player_details['player_id'];
            }
        }
    } elseif (!empty($cart_item_data['assigned_player_id']) && function_exists('intersoccer_get_player_by_id')) {
        // UUID posted without a resolvable index — still attach display name for cart meta / discounts.
        $by_id = intersoccer_get_player_by_id(get_current_user_id(), $cart_item_data['assigned_player_id']);
        if (is_array($by_id)) {
            $cart_item_data['assigned_attendee'] = trim(($by_id['first_name'] ?? '') . ' ' . ($by_id['last_name'] ?? ''));
            if (isset($by_id['key'])) {
                $cart_item_data['assigned_player'] = $by_id['key'];
            }
        }
    }

    // Apple Pay / Store API often omit player POST fields — recover from WC session stash (#64).
    if (
        empty($cart_item_data['assigned_player_id'])
        && (!isset($cart_item_data['assigned_player']) || $cart_item_data['assigned_player'] === '' || $cart_item_data['assigned_player'] === null)
        && function_exists('intersoccer_restore_stashed_player_into_post')
        && intersoccer_restore_stashed_player_into_post((int) $product_id)
    ) {
        $posted_player_id = intersoccer_get_posted_assigned_player_id();
        if ($posted_player_id !== '') {
            $cart_item_data['assigned_player_id'] = $posted_player_id;
            $cart_item_data['unique_key'] = 'player_' . $posted_player_id;
        }
        $posted_player_index = intersoccer_get_posted_player_assignment_index();
        if ($posted_player_index !== null) {
            $cart_item_data['assigned_player'] = $posted_player_index;
            $user_id = get_current_user_id();
            $player_details = intersoccer_get_player_details($user_id, $cart_item_data['assigned_player']);
            $cart_item_data['assigned_attendee'] = $player_details['name'];
            if (!empty($player_details['player_id'])) {
                $cart_item_data['assigned_player_id'] = $player_details['player_id'];
                if (empty($cart_item_data['unique_key'])) {
                    $cart_item_data['unique_key'] = 'player_' . $player_details['player_id'];
                }
            }
        } elseif (!empty($cart_item_data['assigned_player_id']) && function_exists('intersoccer_get_player_by_id')) {
            $by_id = intersoccer_get_player_by_id(get_current_user_id(), $cart_item_data['assigned_player_id']);
            if (is_array($by_id)) {
                $cart_item_data['assigned_attendee'] = trim(($by_id['first_name'] ?? '') . ' ' . ($by_id['last_name'] ?? ''));
                if (isset($by_id['key'])) {
                    $cart_item_data['assigned_player'] = $by_id['key'];
                }
            }
        }
    }

    // Camp days (express checkout may omit them: restore the days stashed for this variation).
    $posted_camp_days = intersoccer_get_posted_camp_days($variation_id);
    if (empty($posted_camp_days) && function_exists('intersoccer_restore_stashed_days_into_post')
        && intersoccer_restore_stashed_days_into_post((int) $product_id, (int) $variation_id)) {
        $posted_camp_days = intersoccer_get_posted_camp_days($variation_id);
    }
    if (!empty($posted_camp_days)) {
        $cart_item_data['camp_days'] = $posted_camp_days;
    }

    // Late pickup data (full-day camps only; half-day variations ignore posted late pickup)
    if (
        intersoccer_is_camp($product_id)
        && isset($_POST['late_pickup_type'])
        && (int) $variation_id > 0
        && function_exists('intersoccer_variation_allows_late_pickup')
        && intersoccer_variation_allows_late_pickup((int) $variation_id)
    ) {
        $cart_item_data['late_pickup_type'] = sanitize_text_field($_POST['late_pickup_type']);
        if ($cart_item_data['late_pickup_type'] === 'single-days' && isset($_POST['late_pickup_days']) && is_array($_POST['late_pickup_days'])) {
            $cart_item_data['late_pickup_days'] = array_map('sanitize_text_field', $_POST['late_pickup_days']);
        } else {
            $cart_item_data['late_pickup_days'] = [];
        }
        // Price is computed here, never from posted late_pickup_cost or base_price.
        // Five single days use the full-week rate, matching the product page.
        $per_day_cost = floatval(get_option('intersoccer_late_pickup_per_day', 25));
        $full_week_cost = floatval(get_option('intersoccer_late_pickup_full_week', 90));
        $late_pickup_day_count = count($cart_item_data['late_pickup_days']);
        if ($cart_item_data['late_pickup_type'] === 'full-week') {
            $late_pickup_cost = $full_week_cost;
        } elseif ($cart_item_data['late_pickup_type'] === 'single-days' && $late_pickup_day_count === 5) {
            $late_pickup_cost = $full_week_cost;
        } elseif ($cart_item_data['late_pickup_type'] === 'single-days') {
            $late_pickup_cost = $late_pickup_day_count * $per_day_cost;
        } else {
            $late_pickup_cost = 0;
        }
        $cart_item_data['late_pickup_cost'] = $late_pickup_cost;
    }

    // Validate base price server-side
    if (isset($cart_item_data['camp_days']) && intersoccer_is_camp($product_id)) {
        $cart_item_data['base_price'] = InterSoccer_Camp::calculate_price($product_id, $variation_id, $cart_item_data['camp_days']);
    } elseif (intersoccer_get_product_type($product_id) === 'course') {
        $cart_item_data['base_price'] = InterSoccer_Course::calculate_price($product_id, $variation_id);
    } else {
        $cart_item_data['base_price'] = floatval(wc_get_product($variation_id ?: $product_id)->get_price());
    }

    // Distinct attendees (and late-pickup / day configs) must not merge into one WC line.
    // WooCommerce hashes cart_item_data into the cart item key; a stable unique_key guarantees
    // siblings booking the same variation remain separate rows.
    if (empty($cart_item_data['unique_key'])) {
        if (!empty($cart_item_data['assigned_player_id'])) {
            $cart_item_data['unique_key'] = 'player_' . $cart_item_data['assigned_player_id'];
        } elseif (isset($cart_item_data['assigned_player']) && $cart_item_data['assigned_player'] !== '' && $cart_item_data['assigned_player'] !== null) {
            $cart_item_data['unique_key'] = 'player_idx_' . $cart_item_data['assigned_player'];
        }
    }

    return $cart_item_data;
}

/**
 * Track when items are actually added to cart
 */
add_action('woocommerce_add_to_cart', 'intersoccer_track_add_to_cart', 10, 6);
function intersoccer_track_add_to_cart($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data) {
    intersoccer_debug('Add to cart: product=' . $product_id . ', variation=' . $variation_id . ', qty=' . $quantity);
}

/**
 * Validate cart item before adding to cart.
 *
 * Server-side hard gate for:
 * 1. Attendee-required products: guests must log in; logged-in users must select a player.
 * 2. Single-day camps: at least one day must be selected.
 */
add_filter('woocommerce_add_to_cart_validation', 'intersoccer_validate_cart_item', 10, 6);
function intersoccer_validate_cart_item($passed, $product_id, $quantity, $variation_id = null, $variations = null, $cart_item_data = null) {
    $product_type = intersoccer_get_product_type($product_id);
    $requires_attendee = intersoccer_product_requires_attendee($product_id);

    if ($requires_attendee) {
        $user_id = (int) get_current_user_id();

        if ($user_id <= 0) {
            $login_url = function_exists('wc_get_account_endpoint_url')
                ? wc_get_account_endpoint_url('dashboard')
                : wp_login_url();
            if (function_exists('intersoccer_pv_account_url_with_return')) {
                $login_url = intersoccer_pv_account_url_with_return(
                    $login_url,
                    (int) $product_id,
                    function_exists('intersoccer_pv_add_to_cart_return_selections')
                        ? intersoccer_pv_add_to_cart_return_selections($variations, (int) $quantity, (int) $variation_id)
                        : []
                );
            }
            $guest_notice = sprintf(
                /* translators: %s: login/register URL */
                __('Please <a href="%s">log in or register</a> to book this product.', 'intersoccer-product-variations'),
                esc_url($login_url)
            );
            $guest_notice = str_replace('<a href="', '<a class="intersoccer-booking-return-link" href="', $guest_notice);
            wc_add_notice($guest_notice, 'error');
            $passed = false;
            intersoccer_warning('Cart validation failed: guest attempted ATC on attendee-required product ' . $product_id);
        } else {
            // Validation runs before add_cart_item_data; restore stashed player into $_POST first (#64 / #71).
            if (!intersoccer_has_posted_player_assignment() && function_exists('intersoccer_restore_stashed_player_into_post')) {
                intersoccer_restore_stashed_player_into_post((int) $product_id);
            }
            if (!intersoccer_has_posted_player_assignment()) {
                // Block ATC without a player, but do not show a customer-facing
                // "please select a player/attendee" notice (master #79).
                $passed = false;
                intersoccer_warning('Cart validation failed: no player selected for attendee-required product ' . $product_id);
            }
        }
    }

    if (!intersoccer_is_camp($product_id)) {
        return $passed;
    }

    $booking_type = '';
    $vid = (int) $variation_id;
    if ($vid > 0) {
        foreach (['attribute_pa_booking-type', 'attribute_pa_booking_type', 'attribute_booking-type', 'attribute_booking_type'] as $meta_key) {
            $booking_type = (string) get_post_meta($vid, $meta_key, true);
            if ($booking_type !== '') {
                break;
            }
        }
    }
    if ($booking_type === '' && is_array($variations)) {
        $booking_type = (string) ($variations['attribute_pa_booking-type']
            ?? $variations['attribute_pa_booking_type']
            ?? $variations['attribute_booking-type']
            ?? $variations['attribute_booking_type']
            ?? '');
    }

    $is_single_day = function_exists('intersoccer_is_single_day_booking_type')
        ? intersoccer_is_single_day_booking_type($booking_type)
        : false;

    if ($is_single_day) {
        $camp_days = intersoccer_get_posted_camp_days($vid);
        // Express paths often omit camp_days[]; recover the days picked on the product page.
        if (empty($camp_days) && function_exists('intersoccer_restore_stashed_days_into_post')
            && intersoccer_restore_stashed_days_into_post((int) $product_id, $vid)) {
            $camp_days = intersoccer_get_posted_camp_days($vid);
        }

        if (empty($camp_days)) {
            wc_add_notice(__('Please select at least one day for this single-day camp.', 'intersoccer-product-variations'), 'error');
            $passed = false;

            intersoccer_warning('Cart validation failed: no camp days selected for product ' . $product_id);
        }
    }

    return $passed;
}

/**
 * Ensure correct redirect URL when validation fails
 * Only intervenes when there are validation errors - otherwise respects WooCommerce's redirect settings
 */
add_filter('woocommerce_add_to_cart_redirect', 'intersoccer_fix_add_to_cart_redirect', 10, 1);
function intersoccer_fix_add_to_cart_redirect($url) {
    // Only use stored URL if there are validation errors (validation failed)
    // This ensures we redirect back to the product page when validation fails
    if (function_exists('WC') && WC()->session && wc_notice_count('error') > 0) {
        $stored_url = WC()->session->get('intersoccer_redirect_url');
        if ($stored_url) {
            WC()->session->__unset('intersoccer_redirect_url');
            return $stored_url;
        }
        $product_id = isset($_REQUEST['add-to-cart']) ? absint($_REQUEST['add-to-cart']) : 0;
        if ($product_id > 0 && function_exists('intersoccer_pv_booking_return_url')) {
            $return_url = intersoccer_pv_booking_return_url(
                $product_id,
                function_exists('intersoccer_pv_add_to_cart_return_selections')
                    ? intersoccer_pv_add_to_cart_return_selections()
                    : []
            );
            if ($return_url !== '') {
                return $return_url;
            }
        }
    }

    return $url;
}

/**
 * Fix redirect when validation fails (WooCommerce uses wp_get_referer)
 * Also fixes malformed referer URLs that might cause redirect issues
 */
add_filter('wp_get_referer', 'intersoccer_fix_validation_fail_redirect', 10, 1);
function intersoccer_fix_validation_fail_redirect($referer) {
    // Only fix referer if we're in an add-to-cart context
    if (!isset($_POST['add-to-cart'])) {
        return $referer;
    }

    $product_id = absint($_POST['add-to-cart']);
    if (!$product_id) {
        return $referer;
    }
    
    $product_url = '';
    if (function_exists('intersoccer_pv_booking_return_url')) {
        $product_url = intersoccer_pv_booking_return_url(
            $product_id,
            function_exists('intersoccer_pv_add_to_cart_return_selections')
                ? intersoccer_pv_add_to_cart_return_selections()
                : []
        );
    }
    if ($product_url === '' && function_exists('get_permalink')) {
        $permalink = get_permalink($product_id);
        $product_url = is_string($permalink) ? $permalink : '';
    }
    if (!$product_url) {
        return $referer;
    }

    // Check if referer is malformed (contains search params, empty params, etc.)
    $is_malformed = false;
    if (empty($referer)) {
        $is_malformed = true;
    } elseif (strpos($referer, '?post_types=') !== false ||
              strpos($referer, '?s=') !== false || 
              strpos($referer, '?zc_gad=') !== false ||
              preg_match('/\?[^=]*=$/', $referer)) { // Empty query params
        $is_malformed = true;
    }

    // Fix referer if it's malformed or if we have validation errors
    if ($is_malformed || wc_notice_count('error') > 0) {
        return $product_url;
    }

    return $referer;
}

/**
 * Camp day-count / course weeks-remaining note (not cleared by discount recalculation).
 */
function intersoccer_compute_cart_item_info_note(array $cart_item) {
    $product_id = $cart_item['product_id'] ?? 0;
    $variation_id = $cart_item['variation_id'] ?? 0;
    $product_type = intersoccer_get_product_type($product_id);

    if ($product_type === 'camp') {
        return InterSoccer_Camp::calculate_discount_note($variation_id, $cart_item['camp_days'] ?? []);
    }
    if ($product_type === 'course') {
        $total_weeks = (int) intersoccer_get_course_meta($variation_id, '_course_total_weeks', 0);
        $remaining_sessions = InterSoccer_Course::calculate_remaining_sessions($variation_id, $total_weeks);

        return InterSoccer_Course::calculate_discount_note($variation_id, $remaining_sessions);
    }

    return '';
}

/**
 * Add derived data to cart item
 */
add_filter('woocommerce_add_cart_item', 'intersoccer_add_derived_cart_item_data', 10, 1);
function intersoccer_add_derived_cart_item_data($cart_item) {
    $product_id = $cart_item['product_id'];
    $variation_id = $cart_item['variation_id'];
    $product_type = intersoccer_get_product_type($product_id);

    $calculated_price = isset($cart_item['base_price']) ? floatval($cart_item['base_price']) : 0;
    if ($product_type === 'camp' && isset($cart_item['late_pickup_cost'])) {
        $calculated_price += floatval($cart_item['late_pickup_cost']);
    }
    $cart_item['data']->set_price($calculated_price);
    $cart_item['base_price'] = $calculated_price;

    if ($product_type === 'camp' || $product_type === 'course') {
        $cart_item['intersoccer_info_note'] = intersoccer_compute_cart_item_info_note($cart_item);
        if ($product_type === 'course') {
            $total_weeks = (int) intersoccer_get_course_meta($variation_id, '_course_total_weeks', 0);
            $cart_item['remaining_sessions'] = InterSoccer_Course::calculate_remaining_sessions($variation_id, $total_weeks);
        }
    }

    return $cart_item;
}

/**
 * Backfill info note when loading legacy session carts (pre-deploy had no intersoccer_info_note).
 */
add_filter('woocommerce_get_cart_item_from_session', 'intersoccer_restore_cart_item_info_note_from_session', 10, 3);
function intersoccer_restore_cart_item_info_note_from_session($cart_item, $values, $cart_item_key) {
    if (!empty($cart_item['intersoccer_info_note'])) {
        return $cart_item;
    }

    $product_type = intersoccer_get_product_type($cart_item['product_id'] ?? 0);
    if ($product_type !== 'camp' && $product_type !== 'course') {
        return $cart_item;
    }

    $note = intersoccer_compute_cart_item_info_note($cart_item);
    if ($note !== '') {
        $cart_item['intersoccer_info_note'] = $note;
    }

    return $cart_item;
}

/**
 * Display custom metadata in cart.
 */
add_filter('woocommerce_get_item_data', 'intersoccer_display_cart_item_metadata', 20, 2);
function intersoccer_display_cart_item_metadata($item_data, $cart_item) {
    $product_id = $cart_item['product_id'];
    $product_type = intersoccer_get_product_type($product_id);

    if ($product_type && in_array($product_type, ['camp', 'course', 'birthday', 'tournament'])) {
        // Assigned Attendee
        if (isset($cart_item['assigned_attendee']) && !empty($cart_item['assigned_attendee'])) {
            $item_data[] = [
                'key' => __('Assigned Attendee', 'intersoccer-product-variations'),
                'value' => esc_html($cart_item['assigned_attendee']),
                'display' => '<span class="intersoccer-cart-meta">' . esc_html($cart_item['assigned_attendee']) . '</span>'
            ];
        }

        // Days Selected (for single-day camps)
        if ($product_type === 'camp' && isset($cart_item['camp_days']) && is_array($cart_item['camp_days']) && !empty($cart_item['camp_days'])) {
            $day_labels = array_map(static function ($day) {
                return function_exists('intersoccer_pv_translate_order_meta_token_for_display')
                    ? intersoccer_pv_translate_order_meta_token_for_display((string) $day)
                    : (string) $day;
            }, $cart_item['camp_days']);
            $days_display = implode(', ', $day_labels);
            $item_data[] = [
                'key' => __('Days Selected', 'intersoccer-product-variations'),
                'value' => $days_display,
                'display' => '<span class="intersoccer-cart-meta">' . esc_html($days_display) . '</span>',
            ];
        }

        // Camp day-count / course weeks-remaining (not cleared by discount recalculation).
        if (!empty($cart_item['intersoccer_info_note'])) {
            $info_note = $cart_item['intersoccer_info_note'];
            $item_data[] = [
                'key' => __('Booking details', 'intersoccer-product-variations'),
                'value' => esc_html($info_note),
                'display' => '<span class="intersoccer-cart-meta intersoccer-info">' . esc_html($info_note) . '</span>',
            ];
        }

        // Discount Note
        if (isset($cart_item['discount_note']) && !empty($cart_item['discount_note'])) {
            $discount_display = function_exists('intersoccer_translate_stored_discount_label_for_display')
                ? intersoccer_translate_stored_discount_label_for_display($cart_item['discount_note'])
                : $cart_item['discount_note'];
            $item_data[] = [
                'key' => __('Discount', 'intersoccer-product-variations'),
                'value' => esc_html($discount_display),
                'display' => '<span class="intersoccer-cart-meta intersoccer-discount">' . esc_html($discount_display) . '</span>'
            ];
        }

        // Late Pickup Details
        if ($product_type === 'camp' && isset($cart_item['late_pickup_type']) && $cart_item['late_pickup_type'] !== 'none') {
            if ($cart_item['late_pickup_type'] === 'full-week') {
                $late_value = __('Full Week', 'intersoccer-product-variations');
            } else {
                $late_days = is_array($cart_item['late_pickup_days'] ?? null) ? $cart_item['late_pickup_days'] : [];
                $late_value = implode(', ', array_map(static function ($day) {
                    return function_exists('intersoccer_pv_translate_order_meta_token_for_display')
                        ? intersoccer_pv_translate_order_meta_token_for_display((string) $day)
                        : (string) $day;
                }, $late_days));
            }
            $item_data[] = [
                'key' => __('Late Pickup', 'intersoccer-product-variations'),
                'value' => $late_value,
                'display' => '<span class="intersoccer-cart-meta">' . esc_html($late_value) . '</span>',
            ];
            $item_data[] = [
                'key' => __('Late Pickup Cost', 'intersoccer-product-variations'),
                'value' => wc_price($cart_item['late_pickup_cost']),
                'display' => '<span class="intersoccer-cart-meta">' . wp_kses_post(wc_price($cart_item['late_pickup_cost'])) . '</span>'
            ];
        }
    }

    return $item_data;
}

/**
 * Calculate price based on product type (delegates to type-specific classes).
 *
 * @param int $product_id Product ID.
 * @param int $variation_id Variation ID.
 * @param array $camp_days Selected camp days (for camps).
 * @param int|null $remaining_weeks Remaining weeks (unused, calculated internally for courses).
 * @return float Calculated price.
 */
function intersoccer_calculate_price($product_id, $variation_id, $camp_days = [], $remaining_weeks = null) {
    $product_type = InterSoccer_Product_Types::get_product_type($product_id);

    if ($product_type === 'camp') {
        return InterSoccer_Camp::calculate_price($product_id, $variation_id, $camp_days);
    } elseif ($product_type === 'course') {
        return InterSoccer_Course::calculate_price($product_id, $variation_id, $remaining_weeks);
    }
    $product = wc_get_product($variation_id ?: $product_id);
    return $product ? floatval($product->get_price()) : 0;
}

/**
 * Clear variation price cache when course data is updated
 */
add_action('updated_post_meta', 'intersoccer_clear_variation_cache_on_course_update', 10, 4);
function intersoccer_clear_variation_cache_on_course_update($meta_id, $post_id, $meta_key, $meta_value) {
    if (in_array($meta_key, ['_course_start_date', '_course_total_weeks', '_course_holiday_dates', '_course_weekly_discount', '_course_lock_full_price'])) {
        $product = wc_get_product($post_id);
        if ($product && $product->is_type('variation')) {
            $parent_id = $product->get_parent_id();
            if ($parent_id) {
                wp_cache_delete('wc_var_prices_' . $parent_id, 'wc_var_prices');
            }
        }
    }
}

/**
 * Modify variation prices for frontend display (avoids session during rendering).
 */
add_filter('woocommerce_variation_prices', 'intersoccer_modify_variation_prices', 999, 3);
function intersoccer_modify_variation_prices($prices, $product, $for_display) {
    $product_id = $product->get_id();
    $product_type = InterSoccer_Product_Types::get_product_type($product_id);

    // Only modify prices for courses
    if ($product_type !== 'course') {
        return $prices;
    }

    // Calculate prorated price for each variation directly (no session dependency)
    foreach ($prices['price'] as $variation_id => $price) {
        $prorated_price = InterSoccer_Course::calculate_price($product_id, $variation_id);
        
        $prices['price'][$variation_id] = $prorated_price;
        $prices['regular_price'][$variation_id] = $prorated_price;
        $prices['sale_price'][$variation_id] = $prorated_price;
    }

    return $prices;
}

/**
 * Modify price HTML to reflect selected days
 */
add_filter('woocommerce_get_price_html', 'intersoccer_modify_price_html', 10, 2);
function intersoccer_modify_price_html($price_html, $product) {
    // Only modify for variable products that are camps
    if (!$product->is_type('variable') || !intersoccer_is_camp($product->get_id())) {
        return $price_html;
    }

    // Check if WooCommerce session is available (not available in admin)
    if (!WC()->session) {
        return $price_html;
    }

    return $price_html;
}

/**
 * Fix woocommerce_get_variation_price callback signature (course ranges use woocommerce_variation_prices).
 */
add_filter('woocommerce_get_variation_price', 'intersoccer_modify_variation_price', 10, 4);
function intersoccer_modify_variation_price($price, $product, $min_or_max, $for_display) {
    return $price;
}

/**
 * Modify variation price HTML specifically for courses
 * Calculates prorated price directly without session dependency
 */
add_filter('woocommerce_variation_price_html', 'intersoccer_modify_variation_price_html', 10, 4);
function intersoccer_modify_variation_price_html($price_html, $variation, $product) {
    $product_type = InterSoccer_Product_Types::get_product_type($product->get_id());

    // Only modify for course products
    if ($product_type !== 'course') {
        return $price_html;
    }

    // Calculate prorated price directly
    $prorated_price = InterSoccer_Course::calculate_price($product->get_id(), $variation->get_id());
    
    // Return formatted HTML with <span class="price"> wrapper to match WooCommerce structure
    return '<span class="price">' . wc_price($prorated_price) . '</span>';
}

/**
 * Modify variation data to include prorated course price
 * Similar to camp price flicker fix - inject correct price into variation data
 */
add_filter('woocommerce_available_variation', 'intersoccer_inject_course_prorated_price', 10, 3);
function intersoccer_inject_course_prorated_price($variation_data, $product, $variation) {
    $product_id = $product->get_id();
    $product_type = intersoccer_get_product_type($product_id);
    
    // Only modify for course products
    if ($product_type !== 'course') {
        return $variation_data;
    }
    
    $variation_id = $variation->get_id();
    
    // Calculate prorated price
    $prorated_price = InterSoccer_Course::calculate_price($product_id, $variation_id);
    
    // Inject prorated price into variation data
    // This ensures WooCommerce displays the correct price immediately
    $variation_data['display_price'] = $prorated_price;
    $variation_data['display_regular_price'] = $prorated_price;
    $variation_data['display_sale_price'] = $prorated_price;
    $variation_data['price'] = $prorated_price;
    
    // Update the price HTML to match
    $variation_data['price_html'] = '<span class="price">' . wc_price($prorated_price) . '</span>';

    // Tell the product-page script this price is final so it is not scaled again.
    $variation_data['intersoccer_lock_full_price'] = function_exists('intersoccer_course_price_is_locked')
        && intersoccer_course_price_is_locked($variation_id);
    
    // PERFORMANCE OPTIMIZATION: Inject course info directly into variation data
    // This eliminates the need for a separate AJAX call
    $start_date = get_post_meta($variation_id, '_course_start_date', true);
    $total_weeks = (int) get_post_meta($variation_id, '_course_total_weeks', true);
    $holidays = get_post_meta($variation_id, '_course_holiday_dates', true);
    
    if (!is_array($holidays)) {
        $holidays = [];
    }
    
    // Calculate end date and remaining sessions
    $end_date = '';
    $remaining_sessions = 0;
    if (class_exists('InterSoccer_Course') && $start_date && $total_weeks) {
        $end_date = InterSoccer_Course::calculate_end_date($variation_id, $total_weeks);
        $remaining_sessions = InterSoccer_Course::calculate_remaining_sessions($variation_id, $total_weeks);
    }
    
    // Inject course info into variation data
    $course_info = [
        'is_course' => true,
        'total_weeks' => $total_weeks,
        'remaining_sessions' => $remaining_sessions,
    ];
    intersoccer_pv_merge_course_date_response_fields($course_info, $start_date, $end_date, $holidays);
    $variation_data['course_info'] = $course_info;
    
    return $variation_data;
}

/**
 * AJAX handler for dynamic price calculation.
 * NOTE: This handler is DEPRECATED - the active handler is in includes/ajax-handlers.php
 * Keeping this commented out to avoid duplicate handler conflicts.
 */
// add_action('wp_ajax_intersoccer_calculate_dynamic_price', 'intersoccer_calculate_dynamic_price_callback');
// add_action('wp_ajax_nopriv_intersoccer_calculate_dynamic_price', 'intersoccer_calculate_dynamic_price_callback');
function intersoccer_calculate_dynamic_price_callback_DEPRECATED() {
    check_ajax_referer('intersoccer_nonce', 'nonce');

    $product_id = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
    $variation_id = isset($_POST['variation_id']) ? (int) $_POST['variation_id'] : 0;
    $camp_days = isset($_POST['camp_days']) ? (array) $_POST['camp_days'] : [];
    $remaining_weeks = isset($_POST['remaining_weeks']) && is_numeric($_POST['remaining_weeks']) ? (int) $_POST['remaining_weeks'] : null;

    $price = intersoccer_calculate_price($product_id, $variation_id, $camp_days, $remaining_weeks);
    wp_send_json_success(['price' => wc_price($price)]);
}

/**
 * Add custom JavaScript for dynamic price updates.
 */
add_action('woocommerce_single_product_summary', 'intersoccer_add_price_update_script', 35);
function intersoccer_add_price_update_script() {
    if (!is_product()) return;
    $product_id = get_the_ID();
    $nonce = wp_create_nonce('intersoccer_nonce');
    ?>
    <style>
        .intersoccer-loading {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .intersoccer-price-loading {
            animation: pulse 1.5s ease-in-out infinite;
        }
        .intersoccer-button-loading {
            animation: spin 1s linear infinite;
            display: inline-block;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
    <script>
        jQuery(document).ready(function($) {
            var debugEnabled = <?php echo defined('WP_DEBUG') && WP_DEBUG ? 'true' : 'false'; ?>;
            var currentVariationId = null;
            var currentVariation = null;
            var isCalculatingPrice = false;
            var priceUpdateTimeout = null;

            function showPriceLoading() {
                // Add loading indicator to price elements
                $('.woocommerce-Price-amount.amount, .price .woocommerce-Price-amount').each(function() {
                    if (!$(this).find('.intersoccer-price-loading').length) {
                        $(this).append('<span class="intersoccer-price-loading" style="margin-left: 8px; font-size: 0.8em; color: #666;">(updating...)</span>');
                    }
                });

                // Disable add to cart buttons
                $('.single_add_to_cart_button, .add_to_cart_button, button[type="submit"]').prop('disabled', true).addClass('intersoccer-loading');

                // Add loading class to buttons for styling
                $('.single_add_to_cart_button, .add_to_cart_button, button[type="submit"]').each(function() {
                    if (!$(this).find('.intersoccer-button-loading').length) {
                        $(this).append('<span class="intersoccer-button-loading" style="margin-left: 8px;">⟳</span>');
                    }
                });
            }

            function hidePriceLoading() {
                // Remove loading indicators
                $('.intersoccer-price-loading').remove();
                $('.intersoccer-button-loading').remove();

                // Re-enable add to cart buttons
                $('.single_add_to_cart_button, .add_to_cart_button, button[type="submit"]').prop('disabled', false).removeClass('intersoccer-loading');
            }

            function updateCampPrice() {
                console.log('InterSoccer: updateCampPrice called');
                if (!currentVariation) {
                    console.log('InterSoccer: No variation selected for price update');
                    // Reset price display
                    $('.woocommerce-Price-amount.amount, .price .woocommerce-Price-amount').html('<?php echo wp_kses_post(wc_price(0)); ?>');
                    $('.camp-cost .intersoccer-camp-price').html('<?php echo wp_kses_post(wc_price(0)); ?>');
                    $('#intersoccer_base_price').val('0.00');
                    hidePriceLoading();
                    if (typeof updateTotalCost === 'function') {
                        updateTotalCost();
                    }
                    return;
                }

                // Prevent multiple simultaneous requests
                if (isCalculatingPrice) {
                    console.log('InterSoccer: Price calculation already in progress, skipping');
                    return;
                }

                isCalculatingPrice = true;
                showPriceLoading();

                var bookingType = currentVariation.attributes.attribute_pa_booking_type || '';
                var campDays = $('input[name="camp_days_temp[]"]:checked').map(function() {
                    return $(this).val();
                }).get();

                console.log('InterSoccer: updateCampPrice - bookingType:', bookingType, 'campDays:', campDays);

                // Fetch price from server
                console.log('InterSoccer: Making AJAX call for camp price - Variation ID:', currentVariationId, 'Camp Days:', campDays);
                $.ajax({
                    url: '<?php echo admin_url('admin-ajax.php'); ?>',
                    type: 'POST',
                    data: {
                        action: 'intersoccer_calculate_camp_price',
                        nonce: '<?php echo esc_js($nonce); ?>',
                        variation_id: currentVariationId,
                        camp_days: campDays
                    },
                    success: function(response) {
                        console.log('InterSoccer: AJAX response received:', response);
                        isCalculatingPrice = false;
                        if (response.success) {
                            var campCost = parseFloat(response.data.raw_price).toFixed(2);
                            console.log('InterSoccer: Updating price display to:', campCost, 'formatted:', response.data.price);
                            
                            // Try multiple selectors to find the actual price element
                            var priceSelectors = [
                                '.woocommerce-Price-amount.amount',
                                '.price .woocommerce-Price-amount',
                                '.woocommerce-variation-price .woocommerce-Price-amount',
                                '.single-product .price .woocommerce-Price-amount',
                                '.woocommerce-variation-price .price .woocommerce-Price-amount',
                                '.price .amount',
                                '.woocommerce-Price-amount'
                            ];
                            
                            var updated = false;
                            priceSelectors.forEach(function(selector) {
                                if ($(selector).length > 0) {
                                    $(selector).html(response.data.price);
                                    console.log('InterSoccer: Updated price using selector:', selector);
                                    updated = true;
                                }
                            });
                            
                            if (!updated) {
                                console.log('InterSoccer: No price elements found to update. Available price elements:');
                                $('.woocommerce-Price-amount, .price, .amount').each(function() {
                                    console.log('  Found element:', $(this).prop('tagName'), $(this).attr('class'), 'text:', $(this).text(), 'html:', $(this).html());
                                });
                                // Also check for any element containing price-like text
                                $('*').each(function() {
                                    var text = $(this).text();
                                    if (text && text.match && text.match(/CHF|\$|€|£/)) {
                                        console.log('  Potential price element:', $(this).prop('tagName'), $(this).attr('class'), $(this).attr('id'), 'text:', text);
                                    }
                                });
                            }
                            
                            // Also update any camp-cost element if it exists
                            $('.camp-cost .intersoccer-camp-price').html(response.data.price);
                            $('#intersoccer_base_price').val(campCost);
                            
                            // Trigger custom event for late pickup to update total
                            $(document).trigger('intersoccer_price_updated');
                            
                            // Try to refresh WooCommerce variation price display
                            if (typeof wc_ajax_object !== 'undefined' && wc_ajax_object.ajax_url) {
                                // Trigger WooCommerce's variation price update
                                $(document).trigger('woocommerce_variation_has_changed');
                                
                                // Also try to update the variation form
                                $('form.variations_form').trigger('check_variations');
                            }
                            
                            // Force refresh of price display
                            setTimeout(function() {
                                // Try to find and update the price container
                                var $priceContainer = $('.woocommerce-variation-price, .price');
                                if ($priceContainer.length > 0) {
                                    // Trigger WooCommerce's price update
                                    $('form.variations_form').trigger('found_variation', [currentVariation]);
                                }
                            }, 200);

                            // Try to update WooCommerce's variation data
                            if (typeof wc_variation_form !== 'undefined' && window.wc_variation_form) {
                                // Find the current variation in WooCommerce's data
                                var variationForm = $('form.variations_form').data('wc_variation_form');
                                if (variationForm && variationForm.variationData && variationForm.variationData[currentVariationId]) {
                                    variationForm.variationData[currentVariationId].display_price = campCost;
                                    variationForm.variationData[currentVariationId].display_regular_price = campCost;
                                    console.log('InterSoccer: Updated WooCommerce variation data display_price to:', campCost);
                                    
                                    // Trigger WooCommerce to update the price display
                                    $('form.variations_form').trigger('found_variation', [currentVariation]);
                                }
                            }
                            hidePriceLoading();
                        } else {
                            console.error('InterSoccer: AJAX price fetch failed:', response.data);
                            hidePriceLoading();
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('InterSoccer: AJAX error:', status, error, xhr.responseText);
                        isCalculatingPrice = false;
                        hidePriceLoading();
                    }
                });

                // Store selected days in session for price HTML filter (non-blocking)
                (function () {
                    var stashDaysDeferred = $.Deferred();
                    if (typeof window.intersoccerPvRegisterPendingProductPageStashDeferred === 'function') {
                        window.intersoccerPvRegisterPendingProductPageStashDeferred(stashDaysDeferred);
                    }
                    setTimeout(function() {
                        var stashXhr = $.ajax({
                            url: '<?php echo admin_url('admin-ajax.php'); ?>',
                            type: 'POST',
                            data: {
                                action: 'intersoccer_store_selected_days',
                                nonce: '<?php echo esc_js($nonce); ?>',
                                product_id: <?php echo intval($product_id); ?>,
                                variation_id: currentVariationId,
                                camp_days: campDays
                            },
                            success: function(storeResponse) {
                                console.log('InterSoccer: Days stored in session:', storeResponse);
                            },
                            error: function(xhr, status, error) {
                                console.error('InterSoccer: Failed to store days in session:', status, error);
                            }
                        });
                        if (typeof window.intersoccerPvTrackProductPageStashAjax === 'function') {
                            window.intersoccerPvTrackProductPageStashAjax(stashXhr);
                        }
                        stashXhr.always(function () {
                            stashDaysDeferred.resolve();
                        });
                    }, 100);
                })();

                // Update hidden inputs for camp days
                $('input.intersoccer-camp-day-input').remove();
                campDays.forEach(function(day) {
                    $('form.cart').append('<input type="hidden" name="camp_days[]" value="' + day + '" class="intersoccer-camp-day-input">');
                });
            }

            // On variation found - with debouncing
            var debouncedVariationUpdate = debounce(function(variation) {
                currentVariationId = variation.variation_id;
                currentVariation = variation;
                if (debugEnabled) {
                    console.log('InterSoccer: Variation found (debounced), id: ' + currentVariationId + ', booking_type: ' + (variation.attributes.attribute_pa_booking_type || 'none'));
                }

                // Show/hide day selection based on booking type (hyphen + underscore keys; DE/WPML slugs)
                var attrs = variation.attributes || {};
                var bookingType = attrs.attribute_pa_booking_type || attrs['attribute_pa_booking-type'] || attrs.attribute_booking_type || attrs['attribute_booking-type'] || '';
                function intersoccerIsSingleDayBookingTypeCart(bt) {
                    if (bt == null || bt === '') return false;
                    var b = String(bt).toLowerCase();
                    if (b === 'full-week' || b.indexOf('full-week') !== -1) return false;
                    if (b.indexOf('ganze') !== -1 && b.indexOf('woche') !== -1) return false;
                    if (b === 'single-days' || b === 'à la journée' || b === 'a-la-journee') return true;
                    if (b === 'tag' || /^(?:1[-_])?ein[-_]?tag$/.test(b) || /^nur[-_]?tag$/.test(b)) return true;
                    return b.indexOf('single') !== -1 || b.indexOf('journée') !== -1 || b.indexOf('journee') !== -1
                        || b.indexOf('einzel') !== -1 || b.indexOf('ein-tag') !== -1 || b.indexOf('eintag') !== -1 || b.indexOf('1-tag') !== -1
                        || b.indexOf('taeglich') !== -1 || b.indexOf('täglich') !== -1 || b.indexOf('nur-tag') !== -1
                        || b.indexOf('pro-tag') !== -1 || b.indexOf('pro_tag') !== -1
                        || b.indexOf('pro tag') !== -1 || b.indexOf('tagesbuchung') !== -1 || b.indexOf('tages-buchung') !== -1;
                }
                var isSingleDayBooking = intersoccerIsSingleDayBookingTypeCart(bookingType);

                console.log('InterSoccer: isSingleDayBooking check:', isSingleDayBooking, 'for booking type:', bookingType);

                if (isSingleDayBooking) {
                    $('.intersoccer-day-selection').show();
                    console.log('InterSoccer: Calling updateCampPrice for single-day booking');
                    updateCampPrice();
                } else {
                    $('.intersoccer-day-selection').hide();
                    $('input[name="camp_days_temp[]"]').prop('checked', false);
                    // Remove hidden inputs when not single-days
                    $('input.intersoccer-camp-day-input').remove();
                    // Clear session data for non-single-day bookings
                    clearSessionData();
                    hidePriceLoading();

                    // Check if this is a course product and update price if needed
                    checkAndUpdateCoursePrice(variation);
                }
            }, 300);

            $('form.cart').on('found_variation', function(event, variation) {
                debouncedVariationUpdate(variation);
            });

            // Update on camp day checkbox change - with debouncing
            // NOTE: Disabled this handler to prevent duplicate price updates
            // elementor-widgets.php handles day checkbox changes for single-day camps
            // This handler was causing race conditions and price doubling (CHF 960 instead of CHF 480)
            /*
            var debounceCampUpdate = debounce(updateCampPrice, 500);
            $('form.cart').on('change', 'input[name="camp_days_temp[]"]', function() {
                console.log('InterSoccer: Day checkbox changed event fired');
                // Immediately update hidden inputs to ensure they're posted with cart addition
                $('input.intersoccer-camp-day-input').remove();
                var campDays = $('input[name="camp_days_temp[]"]:checked').map(function() {
                    return $(this).val();
                }).get();
                console.log('InterSoccer: Selected camp days:', campDays);
                if (campDays.length === 0) {
                    console.log('InterSoccer: No days selected, clearing session data');
                    clearSessionData();
                }
                campDays.forEach(function(day) {
                    $('form.cart').append('<input type="hidden" name="camp_days[]" value="' + day + '" class="intersoccer-camp-day-input">');
                });
                if (debugEnabled) {
                    console.log('InterSoccer: Camp day checkbox changed, updated hidden inputs immediately');
                }
                debounceCampUpdate();
            });
            */

            function debounce(func, wait) {
                var timeout;
                return function() {
                    var context = this, args = arguments;
                    clearTimeout(timeout);
                    timeout = setTimeout(function() {
                        func.apply(context, args);
                    }, wait);
                };
            }

            function checkAndUpdateCoursePrice(variation) {
                // Flat-price course: the server price is final, never scale it by remaining sessions.
                if (variation && variation.intersoccer_lock_full_price) {
                    console.log('InterSoccer: Course price is locked to the full course price, skipping late-start scaling');
                    return;
                }
                console.log('InterSoccer: Checking if course price needs updating for variation:', variation);

                // Check if course info is displayed (indicates this is a course with session data)
                if ($('.intersoccer-course-info').length > 0) {
                    console.log('InterSoccer: Course info found, checking price display');

                    // Get course data from the displayed info
                    var courseInfoText = $('.intersoccer-course-info').text();
                    var remainingMatch = courseInfoText.match(/Remaining Sessions: (\d+) of (\d+)/);

                    if (remainingMatch) {
                        var remainingSessions = parseInt(remainingMatch[1]);
                        var totalSessions = parseInt(remainingMatch[2]);

                        console.log('InterSoccer: Course data from display - remaining:', remainingSessions, 'total:', totalSessions);

                        // Calculate prorated price
                        var basePrice = parseFloat(variation.display_price || variation.price || 0);
                        if (basePrice > 0 && totalSessions > 0 && remainingSessions > 0) {
                            var proratedPrice = (basePrice / totalSessions) * remainingSessions;
                            var formattedPrice = 'CHF ' + proratedPrice.toFixed(2);

                            console.log('InterSoccer: Calculated prorated price - base:', basePrice, 'prorated:', proratedPrice, 'formatted:', formattedPrice);

                            // Update price display
                            var priceSelectors = [
                                '.woocommerce-Price-amount.amount',
                                '.price .woocommerce-Price-amount',
                                '.woocommerce-variation-price .woocommerce-Price-amount',
                                '.single-product .price .woocommerce-Price-amount',
                                '.woocommerce-variation-price .price .woocommerce-Price-amount',
                                '.price .amount',
                                '.woocommerce-Price-amount'
                            ];

                            var updated = false;
                            priceSelectors.forEach(function(selector) {
                                if ($(selector).length > 0) {
                                    var currentText = $(selector).text();
                                    if (currentText !== formattedPrice) {
                                        $(selector).html('<span class="woocommerce-Price-currencySymbol">CHF</span>' + proratedPrice.toFixed(2));
                                        console.log('InterSoccer: Updated course price using selector:', selector, 'from:', currentText, 'to:', formattedPrice);
                                        updated = true;
                                    }
                                }
                            });

                            if (!updated) {
                                console.log('InterSoccer: No price elements found to update for course');
                            }
                        } else {
                            console.log('InterSoccer: Invalid data for course price calculation - base:', basePrice, 'total:', totalSessions, 'remaining:', remainingSessions);
                        }
                    } else {
                        console.log('InterSoccer: Could not parse course info from display');
                    }
                } else {
                    console.log('InterSoccer: No course info displayed, not a course product');
                }
            }

            function clearSessionData() {
                console.log('InterSoccer: Clearing session data for product ' + <?php echo $product_id; ?>);
                $.ajax({
                    url: '<?php echo admin_url('admin-ajax.php'); ?>',
                    type: 'POST',
                    data: {
                        action: 'intersoccer_clear_session_data',
                        nonce: '<?php echo esc_js($nonce); ?>',
                        product_id: <?php echo $product_id; ?>
                    },
                    success: function(response) {
                        console.log('InterSoccer: Session data cleared');
                    },
                    error: function(xhr, status, error) {
                        console.error('InterSoccer: Failed to clear session data:', status, error);
                    }
                });
            }
        });
    </script>
    <?php
}

/**
 * AJAX handler to update session data.
 */
add_action('wp_ajax_intersoccer_calculate_camp_price', 'intersoccer_calculate_camp_price_callback');
add_action('wp_ajax_nopriv_intersoccer_calculate_camp_price', 'intersoccer_calculate_camp_price_callback');
function intersoccer_calculate_camp_price_callback() {
    check_ajax_referer('intersoccer_nonce', 'nonce');

    $variation_id = isset($_POST['variation_id']) ? intval($_POST['variation_id']) : 0;
    $raw_camp_days = isset($_POST['camp_days']) && is_array($_POST['camp_days']) ? $_POST['camp_days'] : [];
    $camp_days = function_exists('intersoccer_normalize_posted_camp_days')
        ? intersoccer_normalize_posted_camp_days($raw_camp_days, $variation_id)
        : array_map('sanitize_text_field', $raw_camp_days);

    intersoccer_debug('InterSoccer: Processing AJAX request - Variation ID: ' . $variation_id . ', Camp days: ' . json_encode($camp_days));

    if (!$variation_id) {
        intersoccer_warning('InterSoccer: Invalid variation ID in AJAX request');
        wp_send_json_error(['message' => 'Invalid variation ID']);
        wp_die();
    }

    // Check if this is a single-day camp booking
    $booking_type = get_post_meta($variation_id, 'attribute_pa_booking-type', true);
    $is_single_day = function_exists('intersoccer_is_single_day_booking_type')
        ? intersoccer_is_single_day_booking_type($booking_type)
        : false;
    
    if ($is_single_day && empty($camp_days)) {
        wp_send_json_error(['message' => 'No camp days selected']);
        wp_die();
    }

    $price = InterSoccer_Camp::calculate_price(0, $variation_id, $camp_days);

    intersoccer_debug('InterSoccer: Calculated price: ' . $price . ' for ' . count($camp_days) . ' days');

    // Store selected days in session for price HTML filters
    if ($is_single_day && !empty($camp_days)) {
        $product_id = wp_get_post_parent_id($variation_id);
        if ($product_id) {
            WC()->session->set('intersoccer_selected_days_' . $product_id, $camp_days);
            WC()->session->set('intersoccer_current_variation_' . $product_id, $variation_id);
            intersoccer_schedule_wc_session_volatile_refresh_before_save();
            intersoccer_debug('InterSoccer: Stored ' . count($camp_days) . ' selected days in session for product ' . $product_id);
        }
    } elseif ($is_single_day && empty($camp_days)) {
        // Clear session data when no days are selected
        $product_id = wp_get_post_parent_id($variation_id);
        if ($product_id) {
            WC()->session->set('intersoccer_selected_days_' . $product_id, null);
            WC()->session->set('intersoccer_current_variation_' . $product_id, null);
            intersoccer_schedule_wc_session_volatile_refresh_before_save();
            intersoccer_debug('InterSoccer: Cleared session data for product ' . $product_id . ' (no days selected)');
        }
    }

    if (defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('InterSoccer: AJAX camp price calculated - Variation ID: ' . $variation_id . ', Days: ' . count($camp_days) . ', Price: ' . $price);
    }

    // Return properly formatted price HTML with WooCommerce structure to maintain CSS styling
    wp_send_json_success([
        'price' => '<span class="price">' . wc_price($price) . '</span>',
        'raw_price' => $price
    ]);
    wp_die();
}

/**
 * AJAX handler to clear session data.
 */
add_action('wp_ajax_intersoccer_clear_session_data', 'intersoccer_clear_session_data_callback');
add_action('wp_ajax_nopriv_intersoccer_clear_session_data', 'intersoccer_clear_session_data_callback');
function intersoccer_clear_session_data_callback() {
    check_ajax_referer('intersoccer_nonce', 'nonce');

    $product_id = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;

    if ($product_id) {
        // Ensure session is initialized
        if (function_exists('WC') && WC()->session) {
            WC()->session->set('intersoccer_selected_days_' . $product_id, []);
            WC()->session->set('intersoccer_remaining_weeks_' . $product_id, null);
            intersoccer_schedule_wc_session_volatile_refresh_before_save();
            intersoccer_debug('InterSoccer: Session data cleared for product ' . $product_id);
            wp_send_json_success(['message' => 'Session data cleared']);
        } else {
            intersoccer_warning('InterSoccer: WooCommerce session not available during intersoccer_clear_session_data_callback');
            wp_send_json_error(['message' => 'Session not available']);
        }
    } else {
        wp_send_json_error(['message' => 'Invalid product ID']);
        wp_die();
    }
}

/**
 * AJAX handler to store selected days in session.
 */
add_action('wp_ajax_intersoccer_store_selected_days', 'intersoccer_store_selected_days_callback');
add_action('wp_ajax_nopriv_intersoccer_store_selected_days', 'intersoccer_store_selected_days_callback');
function intersoccer_store_selected_days_callback() {
    check_ajax_referer('intersoccer_nonce', 'nonce');

    $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
    $variation_id = isset($_POST['variation_id']) ? intval($_POST['variation_id']) : 0;
    $raw_camp_days = isset($_POST['camp_days']) && is_array($_POST['camp_days']) ? $_POST['camp_days'] : [];
    $camp_days = function_exists('intersoccer_normalize_posted_camp_days')
        ? intersoccer_normalize_posted_camp_days($raw_camp_days, $variation_id)
        : array_map('sanitize_text_field', $raw_camp_days);

    if ($product_id && function_exists('WC') && WC()->session) {
        WC()->session->set('intersoccer_selected_days_' . $product_id, $camp_days);
        WC()->session->set('intersoccer_current_variation_' . $product_id, $variation_id);
        // Express checkout stash (user-bound, expires, tied to the variation). No days clears it.
        if (function_exists('intersoccer_stash_selected_days')) {
            intersoccer_stash_selected_days($product_id, $variation_id, $camp_days);
        }
        intersoccer_schedule_wc_session_volatile_refresh_before_save();
        intersoccer_debug('InterSoccer: Stored selected days in session for product ' . $product_id . ': ' . json_encode($camp_days));
        wp_send_json_success(['message' => 'Days stored', 'days' => $camp_days]);
    } else {
        wp_send_json_error(['message' => 'Session not available']);
    }
}



/**
 * WooCommerce session keys that must not be overwritten by stale in-memory copies
 * when product-page stash AJAX runs (player / camp-days fire-and-forget).
 *
 * @return string[]
 */
function intersoccer_wc_session_volatile_keys_for_product_page_ajax() {
    $keys = [
        'cart',
        'cart_totals',
        'cart_hash',
        'applied_coupons',
        'coupon_discount_totals',
        'coupon_discount_tax_totals',
        'removed_cart_contents',
        'order_awaiting_payment',
        'intersoccer_points_to_redeem',
    ];

    /**
     * @param string[] $keys
     */
    return apply_filters('intersoccer_wc_session_volatile_keys', $keys);
}

/**
 * Drop the WooCommerce session row from the object cache so get_session() reads the DB.
 *
 * @param string|int $customer_id
 * @return void
 */
function intersoccer_wc_session_store_cache_delete_row($customer_id) {
    if ($customer_id === '' || $customer_id === null || $customer_id === false) {
        return;
    }
    if (!defined('WC_SESSION_CACHE_GROUP') || !function_exists('wp_cache_delete')) {
        return;
    }
    if (!class_exists('WC_Cache_Helper')) {
        return;
    }
    $prefix = WC_Cache_Helper::get_cache_prefix(WC_SESSION_CACHE_GROUP);
    wp_cache_delete($prefix . $customer_id, WC_SESSION_CACHE_GROUP);
}

/**
 * Whether volatile session refresh must not run (add-to-cart, cart/checkout, Store API).
 *
 * @return bool
 */
function intersoccer_pv_wc_session_volatile_refresh_is_blocked() {
    if (!empty($_REQUEST['add-to-cart'])) {
        return true;
    }
    if (function_exists('did_action') && did_action('woocommerce_add_to_cart') > 0) {
        return true;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return true;
    }
    if (!empty($_REQUEST['wc-ajax'])) {
        $wc_ajax = function_exists('wc_clean') ? wc_clean(wp_unslash((string) $_REQUEST['wc-ajax'])) : sanitize_text_field(wp_unslash((string) $_REQUEST['wc-ajax']));
        $blocked = ['update_order_review', 'checkout', 'get_refreshed_fragments', 'add_to_cart', 'remove_from_cart', 'apply_coupon', 'remove_coupon'];
        if (in_array($wc_ajax, $blocked, true)) {
            return true;
        }
    }
    return (bool) apply_filters('intersoccer_pv_block_wc_session_volatile_refresh', false);
}

/**
 * @param string $key Session key name.
 * @param mixed  $value Decoded value from get_session().
 * @return bool
 */
function intersoccer_pv_wc_session_volatile_decoded_value_is_valid($key, $value) {
    if ($key === 'cart' || $key === 'applied_coupons' || $key === 'removed_cart_contents') {
        return is_array($value);
    }
    if ($key === 'coupon_discount_totals' || $key === 'coupon_discount_tax_totals' || $key === 'cart_totals') {
        return is_array($value);
    }
    return true;
}

/**
 * Re-read volatile session keys from the DB row before this request saves the session.
 *
 * Product-page stash handlers load the session (and cart) at request start. A overlapping
 * add-to-cart can commit a newer cart while stash AJAX is still in flight; without this
 * merge, shutdown would write the stale cart back. Drops the request-start object-cache
 * copy first (WC_Session_Handler::get_session uses wp_cache_get before the DB).
 *
 * get_session() returns the stored row: each value is still a per-key serialized string
 * (see WC_Abstract_Session::get / ::set). Decode with maybe_unserialize before set().
 *
 * @return void
 */
function intersoccer_refresh_wc_session_volatile_from_store() {
    if (intersoccer_pv_wc_session_volatile_refresh_is_blocked()) {
        return;
    }
    if (!function_exists('WC') || !WC() || !WC()->session) {
        return;
    }
    $session = WC()->session;
    if (!method_exists($session, 'get_customer_id') || !method_exists($session, 'get_session')) {
        return;
    }
    $customer_id = $session->get_customer_id();
    if ($customer_id === '' || $customer_id === null || $customer_id === false) {
        return;
    }
    $skip_cache_delete = apply_filters('intersoccer_skip_wc_session_cache_delete_for_refresh', false);
    if (!$skip_cache_delete) {
        intersoccer_wc_session_store_cache_delete_row($customer_id);
    }
    $fresh = $session->get_session($customer_id);
    if (!is_array($fresh) || $fresh === []) {
        return;
    }
    foreach (intersoccer_wc_session_volatile_keys_for_product_page_ajax() as $key) {
        if (!array_key_exists($key, $fresh)) {
            continue;
        }
        $decoded = maybe_unserialize($fresh[$key]);
        if (!intersoccer_pv_wc_session_volatile_decoded_value_is_valid($key, $decoded)) {
            continue;
        }
        $session->set($key, $decoded);
    }
}

/**
 * Schedule a one-time shutdown merge immediately before WC_Session_Handler::save_data (priority 20).
 *
 * Only called from product-page stash AJAX callbacks — not add-to-cart or checkout.
 *
 * @return void
 */
function intersoccer_schedule_wc_session_volatile_refresh_before_save() {
    if (intersoccer_pv_wc_session_volatile_refresh_is_blocked()) {
        return;
    }
    if (!empty($GLOBALS['intersoccer_wc_session_volatile_refresh_scheduled'])) {
        return;
    }
    $GLOBALS['intersoccer_wc_session_volatile_refresh_scheduled'] = true;
    if (!function_exists('add_action')) {
        intersoccer_refresh_wc_session_volatile_from_store();
        unset($GLOBALS['intersoccer_wc_session_volatile_refresh_scheduled']);
        return;
    }
    add_action('shutdown', 'intersoccer_refresh_wc_session_volatile_from_store', 18);
}

/**
 * Session key for the last player chosen on a product page (Apple Pay / Store API).
 *
 * @param int $product_id
 * @return string
 */
function intersoccer_selected_player_session_key($product_id) {
    return 'intersoccer_selected_player_' . absint($product_id);
}

/**
 * Stash TTL in seconds (45 minutes).
 *
 * @return int
 */
function intersoccer_selected_player_stash_ttl() {
    $minute = defined('MINUTE_IN_SECONDS') ? MINUTE_IN_SECONDS : 60;
    return 45 * $minute;
}

/**
 * Whether a player ID belongs to the current user.
 *
 * @param string $player_id
 * @param int    $user_id
 * @return bool
 */
function intersoccer_selected_player_belongs_to_user($player_id, $user_id) {
    $player_id = sanitize_text_field((string) $player_id);
    $user_id = (int) $user_id;
    if ($player_id === '' || $user_id <= 0 || !function_exists('intersoccer_get_player_by_id')) {
        return false;
    }
    $row = intersoccer_get_player_by_id($user_id, $player_id);
    return is_array($row) && !empty($row);
}

/**
 * Stash the selected player for a product so express checkout can recover it.
 *
 * @param int   $product_id
 * @param array $payload {player_index?: mixed, player_id?: string}
 * @return bool
 */
function intersoccer_stash_selected_player($product_id, array $payload) {
    if (!function_exists('WC') || !WC() || !WC()->session) {
        return false;
    }
    $product_id = absint($product_id);
    if ($product_id <= 0) {
        return false;
    }

    $player_id = isset($payload['player_id']) ? sanitize_text_field((string) $payload['player_id']) : '';
    $player_index = $payload['player_index'] ?? null;
    $user_id = (int) get_current_user_id();

    if ($player_id !== '') {
        if ($user_id <= 0 || !intersoccer_selected_player_belongs_to_user($player_id, $user_id)) {
            return false;
        }
    } elseif ($player_index !== null && $player_index !== '' && $user_id > 0 && function_exists('intersoccer_get_player_by_index')) {
        $row = intersoccer_get_player_by_index($user_id, $player_index);
        if (!is_array($row) || empty($row)) {
            return false;
        }
        if (!empty($row['player_id'])) {
            $player_id = sanitize_text_field((string) $row['player_id']);
        }
    } else {
        return false;
    }

    $clean = [
        'player_index' => $player_index,
        'player_id' => $player_id,
        'user_id' => $user_id,
        'stashed_at' => time(),
    ];
    WC()->session->set(intersoccer_selected_player_session_key($product_id), $clean);
    return true;
}

/**
 * Clear a product's stashed player.
 *
 * @param int $product_id
 * @return void
 */
function intersoccer_clear_stashed_selected_player($product_id) {
    if (!function_exists('WC') || !WC() || !WC()->session) {
        return;
    }
    $key = intersoccer_selected_player_session_key($product_id);
    if (method_exists(WC()->session, '__unset')) {
        WC()->session->__unset($key);
    } else {
        WC()->session->set($key, null);
    }
}

/**
 * @param int $product_id
 * @return array|null
 */
function intersoccer_get_stashed_selected_player($product_id) {
    if (!function_exists('WC') || !WC() || !WC()->session) {
        return null;
    }
    $data = WC()->session->get(intersoccer_selected_player_session_key($product_id));
    if (!is_array($data)) {
        return null;
    }

    $stashed_at = isset($data['stashed_at']) ? (int) $data['stashed_at'] : 0;
    if ($stashed_at > 0 && (time() - $stashed_at) > intersoccer_selected_player_stash_ttl()) {
        intersoccer_clear_stashed_selected_player($product_id);
        return null;
    }

    $user_id = (int) get_current_user_id();
    $player_id = isset($data['player_id']) ? sanitize_text_field((string) $data['player_id']) : '';
    if ($player_id !== '') {
        if ($user_id <= 0 || !intersoccer_selected_player_belongs_to_user($player_id, $user_id)) {
            intersoccer_clear_stashed_selected_player($product_id);
            return null;
        }
    } elseif ($user_id > 0 && isset($data['player_index']) && $data['player_index'] !== '' && $data['player_index'] !== null
        && function_exists('intersoccer_get_player_by_index')) {
        $row = intersoccer_get_player_by_index($user_id, $data['player_index']);
        if (!is_array($row) || empty($row)) {
            intersoccer_clear_stashed_selected_player($product_id);
            return null;
        }
    }

    return $data;
}

/**
 * Copy a valid stash into $_POST so validation and add_cart_item_data see the player.
 *
 * @param int $product_id
 * @return bool True when $_POST was populated from stash.
 */
function intersoccer_restore_stashed_player_into_post($product_id) {
    if (!function_exists('intersoccer_get_stashed_selected_player')) {
        return false;
    }
    $stashed = intersoccer_get_stashed_selected_player((int) $product_id);
    if (!is_array($stashed)) {
        return false;
    }
    $restored = false;
    if (!empty($stashed['player_id'])) {
        $_POST['assigned_player_id'] = $stashed['player_id'];
        $restored = true;
    }
    if (isset($stashed['player_index']) && $stashed['player_index'] !== '' && $stashed['player_index'] !== null) {
        $_POST['player_assignment'] = $stashed['player_index'];
        $restored = true;
    }
    return $restored;
}

add_action('wp_ajax_intersoccer_store_selected_player', 'intersoccer_store_selected_player_callback');
add_action('wp_ajax_nopriv_intersoccer_store_selected_player', 'intersoccer_store_selected_player_callback');
function intersoccer_store_selected_player_callback() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!$nonce || !wp_verify_nonce($nonce, 'intersoccer_nonce')) {
        wp_send_json_error(['message' => 'Invalid nonce'], 403);
    }
    $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $player_index = array_key_exists('player_index', $_POST) ? wp_unslash($_POST['player_index']) : null;
    $player_id = isset($_POST['player_id']) ? sanitize_text_field(wp_unslash((string) $_POST['player_id'])) : '';
    if ($product_id <= 0) {
        wp_send_json_error(['message' => 'Missing product_id']);
    }
    // Shopper cleared the player: forget the stash so express checkout cannot reuse an old choice.
    $index_empty = ($player_index === null || trim((string) $player_index) === '');
    if ($index_empty && $player_id === '') {
        intersoccer_clear_stashed_selected_player($product_id);
        intersoccer_schedule_wc_session_volatile_refresh_before_save();
        wp_send_json_success(['message' => 'Player cleared', 'product_id' => $product_id, 'cleared' => true]);
    }
    $ok = intersoccer_stash_selected_player($product_id, [
        'player_index' => $player_index,
        'player_id' => $player_id,
    ]);
    if (!$ok) {
        wp_send_json_error(['message' => 'Unable to store player for this account']);
    }
    intersoccer_schedule_wc_session_volatile_refresh_before_save();
    wp_send_json_success(['message' => 'Player stored', 'product_id' => $product_id]);
}

/**
 * Whether a cart line for camp/course/birthday has an assigned player.
 *
 * @param array $cart_item
 * @return bool
 */
function intersoccer_cart_item_has_assigned_player(array $cart_item) {
    if (!empty($cart_item['assigned_player_id'])) {
        return true;
    }
    if (isset($cart_item['assigned_player']) && $cart_item['assigned_player'] !== '' && $cart_item['assigned_player'] !== null) {
        return true;
    }
    if (!empty($cart_item['assigned_attendee'])) {
        return true;
    }
    return false;
}

/**
 * Clear stash after a successful add-to-cart for that product.
 */
add_action('woocommerce_add_to_cart', 'intersoccer_clear_stashed_player_after_add', 20, 6);
function intersoccer_clear_stashed_player_after_add($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data) {
    intersoccer_clear_stashed_selected_player((int) $product_id);
}


require_once dirname(__FILE__) . '/session-cart-safe-save.php';

intersoccer_debug('InterSoccer: Loaded cart-calculations.php');
// function intersoccer_apply_combo_discounts_to_items($cart) {
//     intersoccer_debug('InterSoccer: Starting cart calculation for ' . count($cart->get_cart()) . ' items');

//     foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
//         $product_id = $cart_item['product_id'];
//         $variation_id = $cart_item['variation_id'] ?? 0;
//         $camp_days = $cart_item['camp_days'] ?? [];
//         $quantity = $cart_item['quantity'];

//         intersoccer_debug("InterSoccer: Processing cart item {$cart_item_key} - Product: {$product_id}, Variation: {$variation_id}, Camp days: " . json_encode($camp_days) . ", Quantity: {$quantity}");

//         if (intersoccer_is_camp($product_id)) {
//             $price = intersoccer_calculate_price($product_id, $variation_id, $camp_days, null);
//             intersoccer_debug("InterSoccer: Calculated price for camp: {$price}");

//             $cart_item['data']->set_price($price);
//             $cart_item['base_price'] = $price;
//         }
//     }
// }