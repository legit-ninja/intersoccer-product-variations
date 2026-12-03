<?php
/**
 * Enhanced Discount System for InterSoccer
 * Handles combo offers and sibling discounts for camps and courses with precise allocation
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('intersoccer_get_default_discount_rules')) {
    function intersoccer_get_default_discount_rules() {
        return [
            [
                'id' => 'camp-2nd-child',
                'name' => __('Camp Sibling Discount (2nd Child)', 'intersoccer-product-variations'),
                'type' => 'camp',
                'condition' => '2nd_child',
                'rate' => 20,
                'active' => true,
            ],
            [
                'id' => 'camp-3rd-plus-child',
                'name' => __('Camp Sibling Discount (3rd+ Child)', 'intersoccer-product-variations'),
                'type' => 'camp',
                'condition' => '3rd_plus_child',
                'rate' => 25,
                'active' => true,
            ],
            [
                'id' => 'course-2nd-child',
                'name' => __('Course Sibling Discount (2nd Child)', 'intersoccer-product-variations'),
                'type' => 'course',
                'condition' => '2nd_child',
                'rate' => 20,
                'active' => true,
            ],
            [
                'id' => 'course-3rd-plus-child',
                'name' => __('Course Sibling Discount (3rd+ Child)', 'intersoccer-product-variations'),
                'type' => 'course',
                'condition' => '3rd_plus_child',
                'rate' => 30,
                'active' => true,
            ],
            [
                'id' => 'course-same-season',
                'name' => __('Course Same Season Discount', 'intersoccer-product-variations'),
                'type' => 'course',
                'condition' => 'same_season_course',
                'rate' => 50,
                'active' => true,
            ],
            [
                'id' => 'tournament-2nd-child',
                'name' => __('Tournament Sibling Discount (2nd Child)', 'intersoccer-product-variations'),
                'type' => 'tournament',
                'condition' => '2nd_child',
                'rate' => 20,
                'active' => true,
            ],
            [
                'id' => 'tournament-3rd-plus-child',
                'name' => __('Tournament Sibling Discount (3rd+ Child)', 'intersoccer-product-variations'),
                'type' => 'tournament',
                'condition' => '3rd_plus_child',
                'rate' => 30,
                'active' => true,
            ],
            [
                'id' => 'camp-progressive-week-2',
                'name' => __('Camp Progressive Discount (Week 2)', 'intersoccer-product-variations'),
                'type' => 'camp',
                'condition' => 'progressive_week_2',
                'rate' => 10,
                'active' => true,
            ],
            [
                'id' => 'camp-progressive-week-3-plus',
                'name' => __('Camp Progressive Discount (Week 3+)', 'intersoccer-product-variations'),
                'type' => 'camp',
                'condition' => 'progressive_week_3_plus',
                'rate' => 20,
                'active' => true,
            ],
            [
                'id' => 'tournament-same-child-multiple-days',
                'name' => __('Tournament Same Child Multiple Days Discount', 'intersoccer-product-variations'),
                'type' => 'tournament',
                'condition' => 'same_child_multiple_days',
                'rate' => 33.33,
                'active' => true,
            ],
        ];
    }
}

if (!function_exists('intersoccer_normalize_discount_rules')) {
    function intersoccer_normalize_discount_rules($rules) {
        if (!is_array($rules)) {
            return [];
        }

        $allowed_types = ['general', 'camp', 'course', 'tournament', 'birthday'];
        $allowed_conditions = ['2nd_child', '3rd_plus_child', 'same_season_course', 'progressive_week_2', 'progressive_week_3_plus', 'same_child_multiple_days', 'none'];
        $normalized = [];

        foreach ($rules as $rule) {
            $id = isset($rule['id']) ? sanitize_key($rule['id']) : '';
            if (empty($id)) {
                $id = wp_generate_uuid4();
            }

            $name = isset($rule['name']) ? sanitize_text_field($rule['name']) : '';
            if ($name === '') {
                continue;
            }

            $type = isset($rule['type']) ? sanitize_key($rule['type']) : 'general';
            if (!in_array($type, $allowed_types, true)) {
                $type = 'general';
            }

            $condition = isset($rule['condition']) ? sanitize_key($rule['condition']) : 'none';
            if ($condition === '' || !in_array($condition, $allowed_conditions, true)) {
                $condition = 'none';
            }

            $rate = min(max(floatval($rule['rate'] ?? 0), 0), 100);
            $active = isset($rule['active']) ? (bool) $rule['active'] : true;

            $normalized[$id] = [
                'id' => $id,
                'name' => $name,
                'type' => $type,
                'condition' => $condition,
                'rate' => $rate,
                'active' => $active,
            ];
        }

        return $normalized;
    }
}

if (!function_exists('intersoccer_merge_default_discount_rules')) {
    function intersoccer_merge_default_discount_rules($rules) {
        $normalized = intersoccer_normalize_discount_rules($rules);
        $defaults = intersoccer_normalize_discount_rules(intersoccer_get_default_discount_rules());

        foreach ($defaults as $id => $default_rule) {
            if (!isset($normalized[$id])) {
                $normalized[$id] = $default_rule;
            }
        }

        return $normalized;
    }
}

/**
 * Canonical player key for discount ranking (prefer UUID, then legacy attendee/index).
 *
 * @param array|object $source Cart item array, extracted order item array, or WC order item
 * @return string|null
 */
function intersoccer_discount_player_key($source) {
    $player_id = null;
    $legacy = null;
    $pm_index = null;

    if (is_array($source)) {
        $player_id = $source['assigned_player_id'] ?? null;
        $legacy = $source['assigned_attendee'] ?? $source['assigned_player'] ?? null;
        // PM cart/checkout historically wrote only intersoccer_player_index (PM #38 removed the picker).
        // Fall back so sibling ranking still sees those lines when PV ATC keys are absent.
        if (array_key_exists('intersoccer_player_index', $source)) {
            $pm_index = $source['intersoccer_player_index'];
        } elseif (array_key_exists('Player Index', $source)) {
            $pm_index = $source['Player Index'];
        }
    } elseif (is_object($source) && method_exists($source, 'get_meta')) {
        $player_id = $source->get_meta('assigned_player_id');
        $legacy = $source->get_meta('assigned_attendee') ?: $source->get_meta('assigned_player');
        $pm_index = $source->get_meta('intersoccer_player_index');
        if ($pm_index === '' || $pm_index === null) {
            $pm_index = $source->get_meta('Player Index');
        }
    }

    if (!empty($player_id)) {
        return (string) $player_id;
    }
    if ($legacy !== null && $legacy !== '') {
        return (string) $legacy;
    }
    // Index 0 is a valid first-player slot (#79).
    if ($pm_index !== null && $pm_index !== '') {
        return (string) $pm_index;
    }
    if ($pm_index === 0 || $pm_index === '0') {
        return '0';
    }

    return null;
}

/**
 * Collect comparable player identity tokens (UUID, attendee name/index, canonical key).
 *
 * @param array|object|string|int|float|null $source Cart/order player fields, WC item, or bare key
 * @return array<int,string>
 */
function intersoccer_discount_player_identity_tokens($source) {
    $tokens = [];

    if ($source === null || $source === false) {
        return [];
    }

    if (is_string($source) || is_int($source) || is_float($source)) {
        $s = trim((string) $source);
        return $s !== '' ? [$s] : [];
    }

    if (is_array($source)) {
        foreach (['assigned_player_id', 'assigned_attendee', 'assigned_player', 'intersoccer_player_index', 'Player Index'] as $field) {
            if (!array_key_exists($field, $source)) {
                continue;
            }
            $value = $source[$field];
            if ($value === null || $value === '') {
                continue;
            }
            $tokens[] = trim((string) $value);
        }
        // Index 0 is a valid first-player slot.
        if (array_key_exists('intersoccer_player_index', $source) && ($source['intersoccer_player_index'] === 0 || $source['intersoccer_player_index'] === '0')) {
            $tokens[] = '0';
        } elseif (array_key_exists('assigned_player', $source) && ($source['assigned_player'] === 0 || $source['assigned_player'] === '0')) {
            $tokens[] = '0';
        }
    } elseif (is_object($source) && method_exists($source, 'get_meta')) {
        foreach (['assigned_player_id', 'assigned_attendee', 'assigned_player', 'intersoccer_player_index', 'Player Index'] as $field) {
            $value = $source->get_meta($field);
            if ($value === null || $value === '') {
                continue;
            }
            $tokens[] = trim((string) $value);
        }
    }

    $key = intersoccer_discount_player_key($source);
    if ($key !== null && $key !== '') {
        $tokens[] = $key;
    }

    $tokens = array_values(array_unique(array_filter($tokens, static function ($t) {
        return $t !== '';
    })));

    return $tokens;
}

/**
 * Whether two player references refer to the same attendee (UUID and/or legacy overlap).
 *
 * @param array|object|string|int|float|null $a
 * @param array|object|string|int|float|null $b
 * @return bool
 */
function intersoccer_discount_players_match($a, $b) {
    $tokens_a = intersoccer_discount_player_identity_tokens($a);
    $tokens_b = intersoccer_discount_player_identity_tokens($b);
    if ($tokens_a === [] || $tokens_b === []) {
        return false;
    }

    return count(array_intersect($tokens_a, $tokens_b)) > 0;
}

/**
 * Whether a camp booking type qualifies for sibling discounts (full-week only).
 *
 * @param string|null $booking_type Slug or display label from order/cart meta.
 * @return bool
 */
function intersoccer_discount_camp_booking_counts_for_sibling($booking_type) {
    if (!is_string($booking_type) || $booking_type === '') {
        return true;
    }
    if (function_exists('intersoccer_normalize_canonical_booking_type')) {
        $canonical = intersoccer_normalize_canonical_booking_type($booking_type);
        if ($canonical === 'full-week') {
            return true;
        }
        if ($canonical === 'single-days') {
            return false;
        }
    }
    if (function_exists('intersoccer_is_single_day_booking_type') && intersoccer_is_single_day_booking_type($booking_type)) {
        return false;
    }
    $normalized = function_exists('mb_strtolower') ? mb_strtolower(trim($booking_type), 'UTF-8') : strtolower(trim($booking_type));
    if ($normalized === 'full-week' || strpos($normalized, 'full-week') !== false) {
        return true;
    }
    if (strpos($normalized, 'full week') !== false) {
        return true;
    }
    if (strpos($normalized, 'ganze') !== false && strpos($normalized, 'woche') !== false) {
        return true;
    }
    return false;
}

/**
 * Line total for an order item (fallback to qty × unit price).
 *
 * @param WC_Order_Item_Product $item Order line item
 * @return float
 */
function intersoccer_discount_order_item_line_total($item) {
    if (method_exists($item, 'get_total')) {
        $total = floatval($item->get_total());
        if ($total > 0) {
            return $total;
        }
    }
    $qty = method_exists($item, 'get_quantity') ? max(1, intval($item->get_quantity())) : 1;
    $unit = method_exists($item, 'get_subtotal') ? floatval($item->get_subtotal()) / $qty : 0;
    return $unit * $qty;
}

/**
 * Lookback months for prior-order scans.
 *
 * Same-season matching is the primary window. When $season_scoped is true,
 * use a loose upper bound (24 months) so an older same-season order is not
 * dropped by the month setting. Month limit never excludes same-season rows
 * that still fall inside that bound.
 *
 * @param bool $season_scoped
 * @return int
 */
function intersoccer_discount_retroactive_lookback_months($season_scoped = false) {
    if ($season_scoped) {
        return 24;
    }
    $lookback_months = intval(get_option('intersoccer_retroactive_discount_lookback_months', 6));
    if ($lookback_months < 1) {
        $lookback_months = 6;
    }
    if ($lookback_months > 24) {
        $lookback_months = 24;
    }
    return $lookback_months;
}

/**
 * Get customer's previous orders with configurable lookback period
 *
 * @param int $customer_id Customer user ID
 * @param string|null $customer_email Customer email (fallback for guest orders)
 * @param int $lookback_months Number of months to look back (default: 6). 0 = no date filter.
 * @return array Array of WC_Order objects
 */
function intersoccer_get_customer_previous_orders($customer_id, $customer_email = null, $lookback_months = 6) {
    static $cache = [];
    $cache_key = $customer_id . '_' . ($customer_email ?? '') . '_' . $lookback_months;
    
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }
    
    $args = [
        // Include on-hold: COD (and similar) leave paid/awaiting bookings there; they still count for retroactive discounts.
        'status' => ['wc-completed', 'completed', 'wc-processing', 'processing', 'wc-on-hold', 'on-hold'],
        'limit' => -1,
        'return' => 'ids'
    ];
    
    // Add customer identification
    if ($customer_id > 0) {
        $args['customer_id'] = $customer_id;
    } elseif ($customer_email) {
        $args['billing_email'] = $customer_email;
    } else {
        $cache[$cache_key] = [];
        return [];
    }
    
    // Add date range filter (WC recognizes date_created, not date_after)
    if ($lookback_months > 0) {
        $date_after = date('Y-m-d', strtotime("-{$lookback_months} months"));
        $args['date_created'] = '>' . $date_after;
    }

    if (
        empty($GLOBALS['intersoccer_test_disable_discount_order_suppress_filters'])
        && intersoccer_discount_wpml_is_configured()
    ) {
        // WPML filters wc_get_orders by the current language; sibling lookback needs every language.
        $args['suppress_filters'] = true;
    }

    $order_ids = wc_get_orders($args);
    $orders = [];
    
    foreach ($order_ids as $order_id) {
        $order = wc_get_order($order_id);
        if ($order) {
            $orders[] = $order;
        }
    }
    
    $cache[$cache_key] = $orders;
    return $orders;
}

/**
 * Extract course items from an order
 * 
 * @param WC_Order $order Order object
 * @return array Array of course items with parent_product_id, assigned_player, course_day
 */
function intersoccer_extract_course_items_from_order($order) {
    $course_items = [];
    
    foreach ($order->get_items() as $item_id => $item) {
        $product_id = $item->get_product_id();
        $variation_id = $item->get_variation_id();
        
        // Check if it's a course (parent fallback when variation type is empty)
        $product_type = intersoccer_discount_resolve_line_product_type($product_id, $variation_id);
        if ($product_type !== 'course') {
            continue;
        }
        
        // Get parent product ID
        $product = wc_get_product($variation_id ?: $product_id);
        if (!$product) {
            continue;
        }
        
        $parent_product_id = $product->get_parent_id();
        if (!$parent_product_id) {
            $parent_product_id = $product_id; // If no parent, use product_id itself
        }
        
        $assigned_player_id = $item->get_meta('assigned_player_id') ?: null;
        $assigned_player = $item->get_meta('assigned_attendee') ?: $item->get_meta('assigned_player');
        if (empty($assigned_player_id) && empty($assigned_player)) {
            continue;
        }
        
        // Get course day from variation attributes
        $course_day = '';
        if ($variation_id) {
            $variation = wc_get_product($variation_id);
            if ($variation) {
                $course_day = $variation->get_attribute('pa_course-day') ?: '';
            }
        }
        
        // Fallback to parent product attributes
        if (empty($course_day)) {
            $parent_product = wc_get_product($parent_product_id);
            if ($parent_product) {
                $course_day = $parent_product->get_attribute('pa_course-day') ?: '';
            }
        }

        $season = (string) ($item->get_meta('_intersoccer_discount_season_key') ?: '');
        if ($season === '') {
            $season_product_id = $variation_id ?: $product_id;
            $season = function_exists('intersoccer_discount_season_key')
                ? (string) intersoccer_discount_season_key($season_product_id)
                : (function_exists('intersoccer_get_product_season')
                    ? (string) (intersoccer_get_product_season($season_product_id) ?: '')
                    : '');
        }
        if ($season !== '' && function_exists('intersoccer_discount_normalize_season_key')) {
            $season = (string) intersoccer_discount_normalize_season_key($season);
        }
        
        $course_items[] = [
            'order_id' => $order->get_id(),
            'item_id' => $item_id,
            'product_id' => $product_id,
            'variation_id' => $variation_id,
            'parent_product_id' => $parent_product_id,
            'assigned_player' => $assigned_player,
            'assigned_player_id' => $assigned_player_id,
            'course_day' => $course_day,
            'season' => $season,
            'line_total' => intersoccer_discount_order_item_line_total($item),
            'quantity' => $item->get_quantity(),
            'order_date' => $order->get_date_created()->format('Y-m-d H:i:s')
        ];
    }
    
    return $course_items;
}

/**
 * Whether a product should be excluded from camp sibling prior-order baselines.
 *
 * Birthday products (typed or birthday-signal) never seed camp sibling/progressive ranking.
 * Optional $product_type / $has_birthday_signals allow unit tests without WC bootstrap.
 *
 * @param int         $product_id
 * @param string|null $product_type           Pre-resolved type or null to call intersoccer_get_product_type.
 * @param bool|null   $has_birthday_signals   Pre-resolved signals or null to detect.
 * @return bool True = skip (not a camp sibling baseline contributor).
 */
/**
 * Resolve product type for an order/cart line: try the variation, then the parent.
 *
 * Variations often lack `_intersoccer_product_type` (NULL) while the parent is typed
 * camp/course/tournament. Lookback extractors must not skip those lines.
 *
 * @param int $product_id   Parent product ID (WC order item product_id).
 * @param int $variation_id Variation ID or 0.
 * @return string|null
 */
function intersoccer_discount_resolve_line_product_type($product_id, $variation_id = 0) {
    if (!function_exists('intersoccer_get_product_type')) {
        return null;
    }

    $product_id = (int) $product_id;
    $variation_id = (int) $variation_id;

    if ($variation_id > 0) {
        $type = intersoccer_get_product_type($variation_id);
        if ($type !== null && $type !== '') {
            return $type;
        }
    }

    if ($product_id > 0 && $product_id !== $variation_id) {
        $type = intersoccer_get_product_type($product_id);
        if ($type !== null && $type !== '') {
            return $type;
        }
    }

    // Last resort: parent of the variation object.
    if ($variation_id > 0 && function_exists('wc_get_product')) {
        $product = wc_get_product($variation_id);
        if ($product && method_exists($product, 'get_parent_id')) {
            $parent_id = (int) $product->get_parent_id();
            if ($parent_id > 0) {
                $type = intersoccer_get_product_type($parent_id);
                if ($type !== null && $type !== '') {
                    return $type;
                }
            }
        }
    }

    return null;
}

function intersoccer_discount_exclude_product_from_camp_sibling_baseline($product_id, $product_type = null, $has_birthday_signals = null) {
    $product_id = (int) $product_id;
    if ($product_id <= 0) {
        return true;
    }

    if ($has_birthday_signals === null) {
        $has_birthday_signals = function_exists('intersoccer_product_has_birthday_signals')
            && intersoccer_product_has_birthday_signals($product_id);
    }
    if ($has_birthday_signals) {
        return true;
    }

    if ($product_type === null) {
        $product_type = function_exists('intersoccer_get_product_type')
            ? intersoccer_get_product_type($product_id)
            : null;
    }

    return $product_type === 'birthday' || $product_type !== 'camp';
}

/**
 * Extract camp items from an order
 * 
 * @param WC_Order $order Order object
 * @return array Array of camp items with parent_product_id, assigned_player, camp_terms, week_number
 */
function intersoccer_extract_camp_items_from_order($order) {
    $camp_items = [];
    
    foreach ($order->get_items() as $item_id => $item) {
        $product_id = $item->get_product_id();
        $variation_id = $item->get_variation_id();
        
        // Camps only — never seed sibling baselines from birthday (incl. mis-typed camp meta).
        // Prefer parent for type: variations often have NULL _intersoccer_product_type (Tess #62118/#62119).
        $resolve_id = $variation_id ?: $product_id;
        $line_type = intersoccer_discount_resolve_line_product_type($product_id, $variation_id);
        if (intersoccer_discount_exclude_product_from_camp_sibling_baseline($resolve_id, $line_type)) {
            continue;
        }
        
        // Get parent product ID
        $product = wc_get_product($variation_id ?: $product_id);
        if (!$product) {
            continue;
        }
        
        $parent_product_id = $product->get_parent_id();
        if (!$parent_product_id) {
            $parent_product_id = $product_id; // If no parent, use product_id itself
        }
        
        $assigned_player_id = $item->get_meta('assigned_player_id') ?: null;
        $assigned_player = $item->get_meta('assigned_attendee') ?: $item->get_meta('assigned_player');
        if (empty($assigned_player_id) && empty($assigned_player)) {
            continue;
        }
        
        // Get camp-terms from variation attributes
        $camp_terms = '';
        $booking_type = get_post_meta($variation_id ?: $product_id, 'attribute_pa_booking-type', true) ?: '';
        if ($variation_id) {
            $variation = wc_get_product($variation_id);
            if ($variation) {
                $camp_terms = $variation->get_attribute('pa_camp-terms') ?: '';
                if ($booking_type === '') {
                    $booking_type = $variation->get_attribute('pa_booking-type') ?: '';
                }
            }
        }
        
        // Fallback to parent product attributes
        if (empty($camp_terms)) {
            $parent_product = wc_get_product($parent_product_id);
            if ($parent_product) {
                $camp_terms = $parent_product->get_attribute('pa_camp-terms') ?: '';
            }
        }
        
        // Week index: prefer variation meta, fall back to deprecated camp-terms parse.
        $week_number = null;
        if ($variation_id && function_exists('intersoccer_get_camp_schedule')) {
            $schedule = intersoccer_get_camp_schedule((int) $variation_id, true);
            $week_number = $schedule['week'];
        }
        if ($week_number === null) {
            $week_number = intersoccer_parse_camp_week_from_terms($camp_terms);
        }
        
        $season = (string) ($item->get_meta('_intersoccer_discount_season_key') ?: '');
        if ($season === '') {
            $season_product_id = $variation_id ?: $product_id;
            $season = function_exists('intersoccer_discount_season_key')
                ? (string) intersoccer_discount_season_key($season_product_id)
                : (function_exists('intersoccer_get_product_season')
                    ? (string) (intersoccer_get_product_season($season_product_id) ?: '')
                    : '');
        }
        if ($season !== '' && function_exists('intersoccer_discount_normalize_season_key')) {
            $season = (string) intersoccer_discount_normalize_season_key($season);
        }
        // Order-item Season / attribute meta, then a legacy season word in the camp term.
        // New-style terms have no season word, so an empty season field stays empty.
        if ($season === '') {
            $season = intersoccer_resolve_camp_season_for_week_identity(array(
                (string) ($item->get_meta('Season') ?: ''),
                (string) ($item->get_meta('attribute_pa_program-season') ?: ''),
                (string) ($item->get_meta('pa_program-season') ?: ''),
            ), '');
            if ($season !== '' && function_exists('intersoccer_discount_normalize_season_key')) {
                $season = (string) intersoccer_discount_normalize_season_key($season);
            }
        }
        if ($season === '') {
            $season = intersoccer_legacy_season_token_from_camp_terms($camp_terms);
        }

        $camp_items[] = [
            'order_id' => $order->get_id(),
            'item_id' => $item_id,
            'product_id' => $product_id,
            'variation_id' => $variation_id,
            'parent_product_id' => $parent_product_id,
            'assigned_player' => $assigned_player,
            'assigned_player_id' => $assigned_player_id,
            'camp_terms' => $camp_terms,
            'booking_type' => $booking_type,
            'week_number' => $week_number,
            'week_identity' => intersoccer_discount_camp_week_identity($season, $week_number),
            'season' => $season,
            'line_total' => intersoccer_discount_order_item_line_total($item),
            'quantity' => $item->get_quantity(),
            'order_date' => $order->get_date_created()->format('Y-m-d H:i:s')
        ];
    }
    
    return $camp_items;
}

/**
 * Parse week number from camp-terms attribute
 *
 * @deprecated since 2.7.18 Remove in 2.9.0 or next major — prefer `_camp_week_index` variation meta.
 *
 * @param string $camp_terms Camp terms string (e.g., "summer-week-2-june-24-june-28-5-days")
 * @return int|null Week number or null if not found
 */
function intersoccer_parse_camp_week_from_terms($camp_terms) {
    if (empty($camp_terms)) {
        return null;
    }

    // Slug: summer-week-2-june-24-... or week-1-march-22-25-4-days[-camps]
    // Label: "Summer Week 2: July 1-5 (5 days)" or "Week 1: March 22-25 (4 days camps)"
    if (preg_match('/week[\s\-]+(\d+)/i', (string) $camp_terms, $matches)) {
        return intval($matches[1]);
    }

    return null;
}

/**
 * Season word baked into a legacy camp term, if any.
 *
 * Old slugs look like `summer-week-2-...` and old labels like `Summer Week 2: ...`.
 * New-style `week-1-...` / `Week 1: ...` terms have no season and return empty.
 *
 * @param string $camp_terms Camp term slug or label.
 * @return string
 */
function intersoccer_legacy_season_token_from_camp_terms($camp_terms) {
    $raw = trim((string) $camp_terms);
    if ($raw === '') {
        return '';
    }

    if (preg_match('/(?:week|woche|semaine)\s+\d+\s*:/iu', $raw, $label_match, PREG_OFFSET_CAPTURE)) {
        $prefix = trim(substr($raw, 0, (int) $label_match[0][1]));
        $prefix = trim($prefix, " \t:-");
        return $prefix;
    }

    if (preg_match('/(?:^|[\s])([\p{L}\p{N}]+)-(?:week|woche|semaine)-\d+\b/iu', $raw, $slug_match)) {
        $token = (string) $slug_match[1];
        if (!preg_match('/^(?:week|woche|semaine)$/iu', $token)) {
            return $token;
        }
    }

    return '';
}

/**
 * First non-empty season field, otherwise the legacy camp-term season word.
 *
 * Pass candidates in priority order: pa_program-season / discount season key,
 * then order-item Season and attribute meta. Camp-term text is used only when
 * every candidate is empty.
 *
 * @param array|string $season_candidates Season field value or list of values.
 * @param string       $camp_terms        Camp term slug or label.
 * @return string
 */
function intersoccer_resolve_camp_season_for_week_identity($season_candidates, $camp_terms = '') {
    if (!is_array($season_candidates)) {
        $season_candidates = array($season_candidates);
    }
    foreach ($season_candidates as $candidate) {
        $candidate = trim((string) $candidate);
        if ($candidate !== '') {
            return $candidate;
        }
    }
    return intersoccer_legacy_season_token_from_camp_terms($camp_terms);
}

/**
 * Discount week identity: season field + week number.
 *
 * The season is the resolved program season, not a season word parsed out of a
 * new-style camp term (those terms have none). Empty when the week is unknown.
 *
 * @param string    $season      Resolved season label or key.
 * @param int|null  $week_number Week index.
 * @return string
 */
function intersoccer_discount_camp_week_identity($season, $week_number) {
    if ($week_number === null || $week_number === '' || !is_numeric($week_number)) {
        return '';
    }
    $week = (int) $week_number;
    if ($week <= 0) {
        return '';
    }
    return strtolower(trim((string) $season)) . '|' . $week;
}

/**
 * Get previous courses by parent product and assigned player
 * 
 * @param int $customer_id Customer user ID
 * @param int $parent_product_id Parent product ID
 * @param array|string|int|float|null $player_ref Player identity (cart item array or legacy key)
 * @param int $lookback_months Number of months to look back (default: 6)
 * @return array Array of course items
 */
function intersoccer_get_previous_courses_by_parent($customer_id, $parent_product_id, $player_ref, $lookback_months = 6) {
    static $cache = [];
    $player_tokens = intersoccer_discount_player_identity_tokens($player_ref);
    $player_cache = $player_tokens
        ? implode('|', $player_tokens)
        : md5(function_exists('wp_json_encode') ? wp_json_encode($player_ref) : json_encode($player_ref));
    $cache_key = 'courses_' . $customer_id . '_' . $parent_product_id . '_' . $player_cache . '_' . $lookback_months;
    
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }
    
    $customer_email = null;
    if ($customer_id > 0) {
        $user = get_user_by('id', $customer_id);
        if ($user) {
            $customer_email = $user->user_email;
        }
    }
    
    $orders = intersoccer_get_customer_previous_orders($customer_id, $customer_email, $lookback_months);
    $matching_courses = [];
    
    foreach ($orders as $order) {
        $course_items = intersoccer_extract_course_items_from_order($order);
        foreach ($course_items as $course_item) {
            if ((int) $course_item['parent_product_id'] === (int) $parent_product_id &&
                intersoccer_discount_players_match($course_item, $player_ref)) {
                $matching_courses[] = $course_item;
            }
        }
    }
    
    $cache[$cache_key] = $matching_courses;
    return $matching_courses;
}

/**
 * Extract tournament items from an order
 * 
 * @param WC_Order $order Order object
 * @return array Array of tournament items with parent_product_id, assigned_player, tournament_day
 */
function intersoccer_extract_tournament_items_from_order($order) {
    $tournament_items = [];
    
    foreach ($order->get_items() as $item_id => $item) {
        $product_id = $item->get_product_id();
        $variation_id = $item->get_variation_id();
        
        // Check if it's a tournament (parent fallback when variation type is empty)
        $product_type = intersoccer_discount_resolve_line_product_type($product_id, $variation_id);
        if ($product_type !== 'tournament') {
            continue;
        }
        
        // Get parent product ID
        $product = wc_get_product($variation_id ?: $product_id);
        if (!$product) {
            continue;
        }
        
        $parent_product_id = $product->get_parent_id();
        if (!$parent_product_id) {
            $parent_product_id = $product_id; // If no parent, use product_id itself
        }
        
        $assigned_player_id = $item->get_meta('assigned_player_id') ?: null;
        $assigned_player = $item->get_meta('assigned_attendee') ?: $item->get_meta('assigned_player');
        if (empty($assigned_player_id) && empty($assigned_player)) {
            continue;
        }
        
        $tournament_items[] = [
            'order_id' => $order->get_id(),
            'item_id' => $item_id,
            'product_id' => $product_id,
            'variation_id' => $variation_id,
            'parent_product_id' => $parent_product_id,
            'assigned_player' => $assigned_player,
            'assigned_player_id' => $assigned_player_id,
            'line_total' => intersoccer_discount_order_item_line_total($item),
            'quantity' => $item->get_quantity(),
            'order_date' => $order->get_date_created()->format('Y-m-d H:i:s')
        ];
    }
    
    return $tournament_items;
}

/**
 * Get previous tournaments by parent product and assigned player
 * 
 * @param int $customer_id Customer user ID
 * @param int $parent_product_id Parent product ID
 * @param array|string|int|float|null $player_ref Player identity (cart item array or legacy key)
 * @param int $lookback_months Number of months to look back (default: 6)
 * @return array Array of tournament items
 */
function intersoccer_get_previous_tournaments_by_parent($customer_id, $parent_product_id, $player_ref, $lookback_months = 6) {
    static $cache = [];
    $player_tokens = intersoccer_discount_player_identity_tokens($player_ref);
    $player_cache = $player_tokens
        ? implode('|', $player_tokens)
        : md5(function_exists('wp_json_encode') ? wp_json_encode($player_ref) : json_encode($player_ref));
    $cache_key = 'tournaments_' . $customer_id . '_' . $parent_product_id . '_' . $player_cache . '_' . $lookback_months;
    
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }
    
    $customer_email = null;
    if ($customer_id > 0) {
        $user = get_user_by('id', $customer_id);
        if ($user) {
            $customer_email = $user->user_email;
        }
    }
    
    $orders = intersoccer_get_customer_previous_orders($customer_id, $customer_email, $lookback_months);
    $matching_tournaments = [];
    
    foreach ($orders as $order) {
        $tournament_items = intersoccer_extract_tournament_items_from_order($order);
        foreach ($tournament_items as $tournament_item) {
            if ((int) $tournament_item['parent_product_id'] === (int) $parent_product_id &&
                intersoccer_discount_players_match($tournament_item, $player_ref)) {
                $matching_tournaments[] = $tournament_item;
            }
        }
    }
    
    $cache[$cache_key] = $matching_tournaments;
    return $matching_tournaments;
}

/**
 * Same-child camp week position by booking order (not calendar week number).
 *
 * Only full-week prior bookings count. Position 1 = first qualifying booking
 * (no progressive rate); 2 = second-week rate; 3+ = third-plus rate.
 * Optional $earlier_cart_weeks counts earlier full-week lines already in this cart
 * for the same child and season.
 *
 * @param array $previous_camps Prior camp rows (same child + season)
 * @param int   $earlier_cart_weeks Earlier qualifying cart weeks for this child/season
 * @return int 1-based booking position for the current cart line
 */
function intersoccer_discount_same_child_week_position(array $previous_camps, $earlier_cart_weeks = 0) {
    $prior_full_week = 0;
    foreach ($previous_camps as $prev_camp) {
        $booking_type = $prev_camp['booking_type'] ?? '';
        if (!intersoccer_discount_camp_booking_counts_for_sibling($booking_type)) {
            continue;
        }
        $prior_full_week++;
    }
    return $prior_full_week + max(0, (int) $earlier_cart_weeks) + 1;
}

/**
 * Prior full-week camps for the same child and season (any venue / parent product).
 *
 * Skips lines whose season cannot be resolved and skips the same variation_id
 * as the current cart line (no double-count of duplicate orders).
 *
 * @param int                              $customer_id
 * @param array|string|int|float|null      $player_ref
 * @param string                           $season_key
 * @param int                              $lookback_months
 * @param int                              $exclude_variation_id
 * @param int                              $exclude_product_id   Parent product when variation_id is 0
 * @return array
 */
function intersoccer_get_previous_camps_same_child_season($customer_id, $player_ref, $season_key, $lookback_months = 6, $exclude_variation_id = 0, $exclude_product_id = 0) {
    static $cache = [];
    $season_key = (string) $season_key;
    if ($season_key === '') {
        return [];
    }
    if (function_exists('intersoccer_discount_normalize_season_key')) {
        $season_key = (string) intersoccer_discount_normalize_season_key($season_key);
    }
    // Same-season matching is the window; always use the 24-month season-scoped scan (#68/#66).
    if (function_exists('intersoccer_discount_retroactive_lookback_months')) {
        $lookback_months = intersoccer_discount_retroactive_lookback_months(true);
    } else {
        $lookback_months = 24;
    }
    $player_tokens = intersoccer_discount_player_identity_tokens($player_ref);
    $player_cache = $player_tokens
        ? implode('|', $player_tokens)
        : md5(function_exists('wp_json_encode') ? wp_json_encode($player_ref) : json_encode($player_ref));
    $exclude_canonical_booking_id = 0;
    if (function_exists('intersoccer_discount_wpml_canonical_camp_booking_id')) {
        $exclude_canonical_booking_id = intersoccer_discount_wpml_canonical_camp_booking_id(
            (int) $exclude_variation_id,
            (int) $exclude_product_id
        );
    } elseif ((int) $exclude_variation_id > 0) {
        $exclude_canonical_booking_id = (int) $exclude_variation_id;
    }

    $cache_key = 'camps_season_' . $customer_id . '_' . $season_key . '_' . $player_cache . '_' . $lookback_months . '_' . $exclude_canonical_booking_id;

    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $customer_email = null;
    if ($customer_id > 0) {
        $user = get_user_by('id', $customer_id);
        if ($user) {
            $customer_email = $user->user_email;
        }
    }

    $orders = intersoccer_get_customer_previous_orders($customer_id, $customer_email, $lookback_months);
    $matching_camps = [];

    foreach ($orders as $order) {
        $camp_items = intersoccer_extract_camp_items_from_order($order);
        foreach ($camp_items as $camp_item) {
            $item_season = isset($camp_item['season']) ? (string) $camp_item['season'] : '';
            if ($item_season !== '' && function_exists('intersoccer_discount_normalize_season_key')) {
                $item_season = (string) intersoccer_discount_normalize_season_key($item_season);
            }
            if ($item_season === '' || $item_season !== $season_key) {
                continue;
            }
            if (!intersoccer_discount_players_match($camp_item, $player_ref)) {
                continue;
            }
            if (!intersoccer_discount_camp_booking_counts_for_sibling($camp_item['booking_type'] ?? '')) {
                continue;
            }
            if ($exclude_canonical_booking_id > 0) {
                $item_canonical = function_exists('intersoccer_discount_wpml_canonical_camp_booking_id')
                    ? intersoccer_discount_wpml_canonical_camp_booking_id(
                        (int) ($camp_item['variation_id'] ?? 0),
                        (int) ($camp_item['product_id'] ?? 0)
                    )
                    : (int) ($camp_item['variation_id'] ?? 0);
                if ($item_canonical === $exclude_canonical_booking_id) {
                    continue;
                }
            }
            $matching_camps[] = $camp_item;
        }
    }

    $cache[$cache_key] = $matching_camps;
    return $matching_camps;
}

/**
 * Get previous camps by parent product and assigned player
 *
 * @param int $customer_id Customer user ID
 * @param int $parent_product_id Parent product ID
 * @param array|string|int|float|null $player_ref Player identity (cart item array or legacy key)
 * @param int $lookback_months Number of months to look back (default: 6)
 * @return array Array of camp items
 */
function intersoccer_get_previous_camps_by_parent($customer_id, $parent_product_id, $player_ref, $lookback_months = 6) {
    static $cache = [];
    $player_tokens = intersoccer_discount_player_identity_tokens($player_ref);
    $player_cache = $player_tokens
        ? implode('|', $player_tokens)
        : md5(function_exists('wp_json_encode') ? wp_json_encode($player_ref) : json_encode($player_ref));
    $cache_key = 'camps_' . $customer_id . '_' . $parent_product_id . '_' . $player_cache . '_' . $lookback_months;
    
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }
    
    $customer_email = null;
    if ($customer_id > 0) {
        $user = get_user_by('id', $customer_id);
        if ($user) {
            $customer_email = $user->user_email;
        }
    }
    
    $orders = intersoccer_get_customer_previous_orders($customer_id, $customer_email, $lookback_months);
    $matching_camps = [];
    
    foreach ($orders as $order) {
        $camp_items = intersoccer_extract_camp_items_from_order($order);
        foreach ($camp_items as $camp_item) {
            if ((int) $camp_item['parent_product_id'] === (int) $parent_product_id &&
                intersoccer_discount_players_match($camp_item, $player_ref)) {
                $matching_camps[] = $camp_item;
            }
        }
    }
    
    $cache[$cache_key] = $matching_camps;
    return $matching_camps;
}

/**
 * Whether the current shopper can be identified for prior-order sibling lookups.
 *
 * @param int $customer_id
 * @return bool
 */
function intersoccer_discount_customer_identifiable($customer_id) {
    if ($customer_id > 0) {
        return true;
    }
    if (function_exists('WC') && WC() && WC()->customer && WC()->customer->get_billing_email()) {
        return true;
    }
    return false;
}

/**
 * Aggregate prior-order spend by child for sibling/multi-child ranking.
 *
 * @param int         $customer_id     Customer user ID
 * @param string      $product_type    camp|course (tournament sibling is same-cart only)
 * @param int         $lookback_months Lookback months
 * @param array|null  $season_filter   For courses: only include these seasons (null = all)
 * @return array player_key => spend_total
 */
function intersoccer_get_previous_sibling_child_totals($customer_id, $product_type, $lookback_months = 6, $season_filter = null) {
    static $cache = [];
    // Season key is the real window; months are only a loose scan bound (#68).
    if (is_array($season_filter) && !empty($season_filter)) {
        $lookback_months = intersoccer_discount_retroactive_lookback_months(true);
    }
    $season_key = is_array($season_filter) ? implode(',', $season_filter) : '';
    $cache_key = 'sibling_' . $product_type . '_' . $customer_id . '_' . $lookback_months . '_' . $season_key;

    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $customer_email = null;
    if ($customer_id > 0) {
        $user = get_user_by('id', $customer_id);
        if ($user) {
            $customer_email = $user->user_email;
        }
    } elseif (function_exists('WC') && WC() && WC()->customer && WC()->customer->get_billing_email()) {
        $customer_email = WC()->customer->get_billing_email();
    }

    if ($customer_id <= 0 && empty($customer_email)) {
        $cache[$cache_key] = [];
        return [];
    }

    $orders = intersoccer_get_customer_previous_orders($customer_id, $customer_email, $lookback_months);
    $totals = [];
    $season_filter_set = is_array($season_filter)
        ? array_map(
            static function ($season) {
                $season = (string) $season;
                if ($season !== '' && function_exists('intersoccer_discount_normalize_season_key')) {
                    return (string) intersoccer_discount_normalize_season_key($season);
                }
                return $season;
            },
            $season_filter
        )
        : null;

    foreach ($orders as $order) {
        if ($product_type === 'camp') {
            $items = intersoccer_extract_camp_items_from_order($order);
        } elseif ($product_type === 'course') {
            $items = intersoccer_extract_course_items_from_order($order);
        } elseif ($product_type === 'tournament') {
            $items = intersoccer_extract_tournament_items_from_order($order);
        } else {
            continue;
        }

        foreach ($items as $item) {
            if ($product_type === 'camp') {
                $booking_type = $item['booking_type'] ?? '';
                // Full-week only (empty treated as full-week, matching cart sibling rules)
                if (!intersoccer_discount_camp_booking_counts_for_sibling($booking_type)) {
                    continue;
                }
            }

            if (($product_type === 'course' || $product_type === 'camp') && $season_filter_set !== null) {
                $season = isset($item['season']) ? (string) $item['season'] : '';
                if ($season !== '' && function_exists('intersoccer_discount_normalize_season_key')) {
                    $season = (string) intersoccer_discount_normalize_season_key($season);
                }
                if ($season === '' || !in_array($season, $season_filter_set, true)) {
                    continue;
                }
            }

            $player_key = intersoccer_discount_player_key($item);
            if ($player_key === null) {
                continue;
            }

            $line_total = isset($item['line_total']) ? floatval($item['line_total']) : 0;
            if (!isset($totals[$player_key])) {
                $totals[$player_key] = 0;
            }
            $totals[$player_key] += $line_total;
        }
    }

    $cache[$cache_key] = $totals;
    return $totals;
}

/**
 * Merge cart child spend with prior-order sibling totals for ranking.
 *
 * Prior spend is matched onto cart identity keys when possible (name vs UUID).
 * prior_by_key lists merged keys that received earlier-order spend so ranking
 * does not treat a remapped returning child as brand new.
 *
 * @param array $cart_by_child Cart items keyed by player key
 * @param array $prior_totals  Prior spend keyed by player key
 * @return array{totals: array, cart_by_child: array, prior_by_key: array} Merged totals, cart map, and prior spend by merged key
 */
function intersoccer_merge_sibling_child_totals($cart_by_child, $prior_totals) {
    $cart_keyed = [];
    $totals = [];
    $prior_by_key = [];

    foreach ($cart_by_child as $legacy_key => $items) {
        $player_key = null;
        foreach ($items as $item) {
            $player_key = intersoccer_discount_player_key($item);
            if ($player_key !== null) {
                break;
            }
        }
        if ($player_key === null) {
            $player_key = (string) $legacy_key;
        }
        if (!isset($cart_keyed[$player_key])) {
            $cart_keyed[$player_key] = [];
        }
        $cart_keyed[$player_key] = array_merge($cart_keyed[$player_key], $items);
        $cart_spend = array_sum(array_map(function ($item) {
            return floatval($item['price']) * intval($item['quantity']);
        }, $items));
        if (!isset($totals[$player_key])) {
            $totals[$player_key] = 0;
        }
        $totals[$player_key] += $cart_spend;
    }

    if (is_array($prior_totals)) {
        foreach ($prior_totals as $player_key => $spend) {
            $matched_key = null;
            if (function_exists('intersoccer_discount_players_match')) {
                foreach ($cart_keyed as $existing_key => $items) {
                    if (intersoccer_discount_players_match($existing_key, $player_key)) {
                        $matched_key = $existing_key;
                        break;
                    }
                    foreach ($items as $item) {
                        if (intersoccer_discount_players_match($item, $player_key)) {
                            $matched_key = $existing_key;
                            break 2;
                        }
                    }
                }
                if ($matched_key === null) {
                    foreach (array_keys($totals) as $existing_key) {
                        if (intersoccer_discount_players_match($existing_key, $player_key)) {
                            $matched_key = $existing_key;
                            break;
                        }
                    }
                }
            }
            if ($matched_key === null) {
                $matched_key = (string) $player_key;
            }
            $spend = floatval($spend);
            if (!isset($totals[$matched_key])) {
                $totals[$matched_key] = 0;
            }
            $totals[$matched_key] += $spend;
            if (!isset($prior_by_key[$matched_key])) {
                $prior_by_key[$matched_key] = 0;
            }
            $prior_by_key[$matched_key] += $spend;
        }
    }

    return [
        'totals' => $totals,
        'cart_by_child' => $cart_keyed,
        'prior_by_key' => $prior_by_key,
    ];
}

/**
 * Rank children for sibling rates.
 *
 * Same-cart (no prior spend): highest spend first (unchanged).
 * Cross-order: children who already appear in earlier orders keep the early
 * ranks (sorted by spend among themselves). Children with no earlier bookings
 * are appended after them, sorted by spend. A child who was already first in
 * earlier orders stays first even when they are also in the cart.
 *
 * Pass prior_by_key from intersoccer_merge_sibling_child_totals() — not the
 * raw prior_totals map — so a name-keyed prior remapped onto a cart UUID still
 * counts as returning.
 *
 * @param array $child_totals  player_key => spend
 * @param array $cart_by_child Cart items by player key
 * @param array $prior_by_key  Merged keys that received earlier-order spend
 * @return array Ordered player keys (index 0 = no sibling rate)
 */
function intersoccer_rank_sibling_children_for_rates(array $child_totals, array $cart_by_child, array $prior_by_key = []) {
    if (empty($prior_by_key)) {
        arsort($child_totals);
        return array_keys($child_totals);
    }

    $had_prior = [];
    $new_in_cart = [];
    foreach ($child_totals as $key => $spend) {
        if (array_key_exists($key, $prior_by_key)) {
            // Rank prior kids by their prior spend so cart spend cannot reorder them.
            $had_prior[$key] = floatval($prior_by_key[$key]);
        } elseif (isset($cart_by_child[$key])) {
            $new_in_cart[$key] = $spend;
        } else {
            $had_prior[$key] = $spend;
        }
    }

    arsort($had_prior);
    arsort($new_in_cart);

    return array_merge(array_keys($had_prior), array_keys($new_in_cart));
}

/**
 * Apply sibling rate to cart lines for ranked children (cart lines only).
 *
 * @param WC_Cart $cart
 * @param array   $sorted_children Player keys highest spend first
 * @param array   $cart_by_child   Cart items by player key
 * @param float|null $rate_2nd
 * @param float|null $rate_3rd
 * @param string  $message_prefix  e.g. camp_multi_child_
 * @param string  $template        sprintf template with %s for percent
 * @param string  $debug_label
 * @return array player_key => applied percent (cart children only)
 */
function intersoccer_apply_sibling_rates_to_cart($cart, $sorted_children, $cart_by_child, $rate_2nd, $rate_3rd, $message_prefix, $template, $debug_label) {
    $applied = [];

    foreach ($sorted_children as $index => $child) {
        if (!isset($cart_by_child[$child])) {
            continue;
        }

        $percent = 0;
        if ($index == 1 && $rate_2nd !== null) {
            $percent = $rate_2nd;
        } elseif ($index >= 2 && $rate_3rd !== null) {
            $percent = $rate_3rd;
        }

        if ($percent <= 0) {
            continue;
        }

        $fallback = sprintf($template, $percent * 100);
        $message = intersoccer_get_discount_message($message_prefix . ($index + 1), 'cart_message', $fallback);

        foreach ($cart_by_child[$child] as $item) {
            $cart_key = $item['cart_key'];
            if (!isset($cart->cart_contents[$cart_key]['base_price'])) {
                continue;
            }
            $base_price = $cart->cart_contents[$cart_key]['base_price'];
            $discounted_price = $base_price * (1 - $percent);
            $cart->cart_contents[$cart_key]['data']->set_price($discounted_price);
            $cart->cart_contents[$cart_key]['discount_amount'] = $base_price - $discounted_price;
            $cart->cart_contents[$cart_key]['discount_note'] = $message;
            $cart->cart_contents[$cart_key]['intersoccer_sibling_percent'] = $percent;
            intersoccer_debug('InterSoccer: Applied ' . ($percent * 100) . '% ' . $debug_label . ' discount to item ' . $item['product_id'] . ' for child ' . $child);
        }

        $applied[$child] = $percent;
    }

    return $applied;
}

/**
 * Build cart context for precise discount allocation
 */
function intersoccer_build_cart_context($cart_items) {
    $context = array(
        'camps_by_child' => array(),
        'courses_by_child' => array(),
        'tournaments_by_child' => array(),
        'camps_by_season_child' => array(),
        'courses_by_season_child' => array(),
        'all_items' => array(),
        'previous_courses' => array(),     // Previous course purchases by parent_product_id and assigned_player
        'previous_camps' => array(),       // Previous camp purchases by parent_product_id and assigned_player
        'previous_tournaments' => array()  // Previous tournament purchases by parent_product_id and assigned_player
    );
    
    // Get customer information for previous order queries
    $customer_id = get_current_user_id();
    $customer_email = null;
    if ($customer_id > 0) {
        $user = get_user_by('id', $customer_id);
        if ($user) {
            $customer_email = $user->user_email;
        }
    } else {
        // Try to get email from cart/session for guest checkout
        if (WC()->customer && WC()->customer->get_billing_email()) {
            $customer_email = WC()->customer->get_billing_email();
        }
    }
    
    // Absolute scan window. Season-scoped paths widen to 24 months separately (#68).
    $lookback_months = intersoccer_discount_retroactive_lookback_months(false);
    $lookback_months_season = intersoccer_discount_retroactive_lookback_months(true);
    
    // Build cart items context
    foreach ($cart_items as $cart_item_key => $cart_item) {
        $product_id = $cart_item['product_id'];
        $variation_id = $cart_item['variation_id'] ?? 0;
        $assigned_player = $cart_item['assigned_attendee'] ?? $cart_item['assigned_player'] ?? null;
        $assigned_player_id = $cart_item['assigned_player_id'] ?? null;
        $pm_player_index = $cart_item['intersoccer_player_index'] ?? $cart_item['Player Index'] ?? null;
        $product_type = intersoccer_get_product_type($product_id);
        $price = floatval($cart_item['data']->get_price());
        
        // Get parent product ID
        $product = wc_get_product($variation_id ?: $product_id);
        $parent_product_id = null;
        if ($product) {
            $parent_product_id = $product->get_parent_id();
            if (!$parent_product_id) {
                $parent_product_id = $product_id; // If no parent, use product_id itself
            }
        }
        
        $item_data = array(
            'cart_key' => $cart_item_key,
            'product_id' => $product_id,
            'variation_id' => $variation_id,
            'parent_product_id' => $parent_product_id,
            'assigned_player' => $assigned_player,
            'assigned_player_id' => $assigned_player_id,
            'intersoccer_player_index' => $pm_player_index,
            'product_type' => $product_type,
            'price' => $price,
            'quantity' => $cart_item['quantity']
        );

        $player_key = intersoccer_discount_player_key($item_data);
        
        $context['all_items'][] = $item_data;
        
        if ($player_key !== null) {
            if ($product_type === 'camp') {
                // Full-week only — shared normalizer (locales / alternate spellings)
                $booking_type = get_post_meta($variation_id ?: $product_id, 'attribute_pa_booking-type', true);
                if (intersoccer_discount_camp_booking_counts_for_sibling($booking_type)) {
                    $item_data['season'] = function_exists('intersoccer_discount_season_key')
                        ? intersoccer_discount_season_key($variation_id ?: $product_id)
                        : (function_exists('intersoccer_get_product_season')
                            ? intersoccer_get_product_season($product_id)
                            : '');
                    if (!isset($context['camps_by_child'][$player_key])) {
                        $context['camps_by_child'][$player_key] = array();
                    }
                    $context['camps_by_child'][$player_key][] = $item_data;

                    $camp_season = isset($item_data['season']) ? (string) $item_data['season'] : '';
                    if ($camp_season !== '') {
                        if (!isset($context['camps_by_season_child'][$camp_season][$player_key])) {
                            $context['camps_by_season_child'][$camp_season][$player_key] = array();
                        }
                        $context['camps_by_season_child'][$camp_season][$player_key][] = $item_data;
                    }
                }
            } elseif ($product_type === 'course') {
                $season = function_exists('intersoccer_discount_season_key')
                    ? intersoccer_discount_season_key($product_id)
                    : intersoccer_get_product_season($product_id);
                $item_data['season'] = $season;
                
                if (!isset($context['courses_by_child'][$player_key])) {
                    $context['courses_by_child'][$player_key] = array();
                }
                $context['courses_by_child'][$player_key][] = $item_data;
                
                // Group by season|year for same-season discounts (evergreen-safe)
                if (!isset($context['courses_by_season_child'][$season][$player_key])) {
                    $context['courses_by_season_child'][$season][$player_key] = array();
                }
                $context['courses_by_season_child'][$season][$player_key][] = $item_data;
            } elseif ($product_type === 'tournament') {
                if (!isset($context['tournaments_by_child'][$player_key])) {
                    $context['tournaments_by_child'][$player_key] = array();
                }
                $context['tournaments_by_child'][$player_key][] = $item_data;
            }
        }
    }
    
    // Load previous order data if customer is identified and retroactive discounts are enabled
    $enable_retroactive_courses = get_option('intersoccer_enable_retroactive_course_discounts', true);
    $enable_retroactive_camps = get_option('intersoccer_enable_retroactive_camp_discounts', true);
    $enable_retroactive_tournaments = true; // Always enabled for tournaments
    
    if (($enable_retroactive_courses || $enable_retroactive_camps || $enable_retroactive_tournaments) && ($customer_id > 0 || $customer_email)) {
        // Collect unique parent_product_id and assigned_player combinations from cart
        $course_combinations = array();
        $camp_combinations = array();
        $tournament_combinations = array();
        
        foreach ($context['all_items'] as $item) {
            $player_key = intersoccer_discount_player_key($item);
            if ($player_key && $item['parent_product_id']) {
                if ($item['product_type'] === 'course' && $enable_retroactive_courses) {
                    $key = $item['parent_product_id'] . '_' . $player_key;
                    if (!isset($course_combinations[$key])) {
                        $course_combinations[$key] = array(
                            'parent_product_id' => $item['parent_product_id'],
                            'player_ref' => $item
                        );
                    }
                } elseif ($item['product_type'] === 'camp' && $enable_retroactive_camps) {
                    $key = $item['parent_product_id'] . '_' . $player_key;
                    if (!isset($camp_combinations[$key])) {
                        $camp_combinations[$key] = array(
                            'parent_product_id' => $item['parent_product_id'],
                            'player_ref' => $item
                        );
                    }
                } elseif ($item['product_type'] === 'tournament' && $enable_retroactive_tournaments) {
                    $key = $item['parent_product_id'] . '_' . $player_key;
                    if (!isset($tournament_combinations[$key])) {
                        $tournament_combinations[$key] = array(
                            'parent_product_id' => $item['parent_product_id'],
                            'player_ref' => $item
                        );
                    }
                }
            }
        }
        
        // Query previous courses
        if (!empty($course_combinations) && $enable_retroactive_courses) {
            foreach ($course_combinations as $key => $combo) {
                $previous_courses = intersoccer_get_previous_courses_by_parent(
                    $customer_id,
                    $combo['parent_product_id'],
                    $combo['player_ref'],
                    $lookback_months_season
                );
                if (!empty($previous_courses)) {
                    $context['previous_courses'][$key] = $previous_courses;
                }
            }
        }
        
        // Query previous camps
        if (!empty($camp_combinations) && $enable_retroactive_camps) {
            foreach ($camp_combinations as $key => $combo) {
                $previous_camps = intersoccer_get_previous_camps_by_parent(
                    $customer_id,
                    $combo['parent_product_id'],
                    $combo['player_ref'],
                    $lookback_months_season
                );
                if (!empty($previous_camps)) {
                    $context['previous_camps'][$key] = $previous_camps;
                }
            }
        }
        
        // Query previous tournaments
        if (!empty($tournament_combinations) && $enable_retroactive_tournaments) {
            foreach ($tournament_combinations as $key => $combo) {
                $previous_tournaments = intersoccer_get_previous_tournaments_by_parent(
                    $customer_id,
                    $combo['parent_product_id'],
                    $combo['player_ref'],
                    $lookback_months
                );
                if (!empty($previous_tournaments)) {
                    $context['previous_tournaments'][$key] = $previous_tournaments;
                }
            }
        }
    }
    
    intersoccer_debug("InterSoccer Precise: Built cart context with " . count($context['all_items']) . " items, " . 
              count($context['camps_by_child']) . " children with camps, " . 
              count($context['courses_by_child']) . " children with courses, " . 
              count($context['tournaments_by_child']) . " children with tournaments, " .
              count($context['previous_courses']) . " previous course groups, " .
              count($context['previous_camps']) . " previous camp groups, " .
              count($context['previous_tournaments']) . " previous tournament groups");
    
    return $context;
}

/**
 * Determine precise discount type with better logic
 */
function intersoccer_determine_precise_discount_type($fee_name) {
    $fee_name_lower = strtolower($fee_name);
    
    // Camp discounts
    if (strpos($fee_name_lower, 'camp') !== false) {
        if (strpos($fee_name_lower, 'sibling') !== false || strpos($fee_name_lower, 'multi-child') !== false) {
            return 'camp_sibling';
        }
        return 'camp_other';
    }
    
    // Course discounts
    if (strpos($fee_name_lower, 'course') !== false) {
        if (strpos($fee_name_lower, 'same season') !== false) {
            return 'course_same_season';
        }
        if (strpos($fee_name_lower, 'sibling') !== false || strpos($fee_name_lower, 'multi-child') !== false) {
            return 'course_multi_child';
        }
        return 'course_other';
    }
    
    // Tournament discounts
    if (strpos($fee_name_lower, 'tournament') !== false) {
        if (strpos($fee_name_lower, 'sibling') !== false || strpos($fee_name_lower, 'multi-child') !== false) {
            return 'tournament_multi_child';
        }
        return 'tournament_other';
    }
    
    // Percentage-based discounts
    if (preg_match('/(\d+)%/', $fee_name)) {
        return 'percentage_discount';
    }
    
    return 'other';
}

/**
 * Allocate combo discount to specific items based on discount rules
 */
function intersoccer_allocate_combo_discount($combo_discount, $cart_context, $order) {
    $allocations = array();
    
    switch ($combo_discount['type']) {
        case 'camp_sibling':
            $allocations = intersoccer_allocate_camp_sibling_discount($combo_discount, $cart_context, $order);
            break;
            
        case 'course_multi_child':
            $allocations = intersoccer_allocate_course_multi_child_discount($combo_discount, $cart_context, $order);
            break;
            
        case 'course_same_season':
            $allocations = intersoccer_allocate_course_same_season_discount($combo_discount, $cart_context, $order);
            break;
            
        case 'tournament_multi_child':
            $allocations = intersoccer_allocate_tournament_multi_child_discount($combo_discount, $cart_context, $order);
            break;
            
        default:
            // For other discount types, try to distribute proportionally
            $allocations = intersoccer_allocate_proportional_discount($combo_discount, $order);
            break;
    }
    
    return $allocations;
}

/**
 * Fetch and map discount rules from database.
 *
 * @return array Mapped rates by type and condition.
 */
function intersoccer_get_discount_rates() {
    $rules_option = get_option('intersoccer_discount_rules', []);

    $merged = intersoccer_merge_default_discount_rules($rules_option);
    if ($merged !== $rules_option) {
        update_option('intersoccer_discount_rules', $merged);
    }
    $rules_option = $merged;
 
    $rates = [
        'camp' => [],
        'course' => [],
        'tournament' => []
    ];
    
    // Track which types have rules in the database (regardless of active status)
    $has_rules = [
        'camp' => false,
        'course' => false,
        'tournament' => false
    ];

    foreach ($rules_option as $rule) {
        $type = $rule['type'] ?? 'general';
        $condition = $rule['condition'] ?? 'none';
        
        // Track if rules exist for this type
        if (in_array($type, ['camp', 'course', 'tournament']) && $condition !== 'none') {
            $has_rules[$type] = true;
        }
        
        // Only add to rates if rule is active
        if (!isset($rule['active']) || !$rule['active']) {
            continue;
        }
        
        $rate = floatval($rule['rate'] ?? 0) / 100;

        if (in_array($type, ['camp', 'course', 'tournament']) && $condition !== 'none') {
            $rates[$type][$condition] = $rate;
        }
    }

    // Add default rates ONLY if no rules exist in database for that type
    // If rules exist but are disabled, don't use defaults
    if (!$has_rules['camp'] && empty($rates['camp'])) {
        $rates['camp'] = [
            '2nd_child' => 0.20,
            '3rd_plus_child' => 0.25
        ];
    }
    
    if (!$has_rules['course'] && empty($rates['course'])) {
        $rates['course'] = [
            '2nd_child' => 0.20,
            '3rd_plus_child' => 0.30,
            'same_season_course' => 0.50
        ];
    }
    
    if (!$has_rules['tournament'] && empty($rates['tournament'])) {
        $rates['tournament'] = [
            '2nd_child' => 0.20,
            '3rd_plus_child' => 0.30
        ];
    }

    return $rates;
}

/**
 * Clear cart fees before recalculation to prevent duplication
 */
add_action('woocommerce_before_calculate_totals', function($cart) {
    if (is_admin() && !defined('DOING_AJAX')) {
        return;
    }
    
    static $fees_cleared = false;
    if (!$fees_cleared) {
        $fees_cleared = true;
    }
}, 5);

if (!function_exists('intersoccer_combo_discounts_skipped_for_coupons')) {
    /**
     * Sibling, same-season, and progressive-week rates must not run.
     *
     * An applied URL coupon always skips those rates. A coupon typed into the
     * cart follows intersoccer_disable_sibling_discount_with_coupons (default off).
     * Campaign-offer codes stay on that option and are not treated as URL coupons
     * unless they were applied from a URL.
     *
     * @param object|null $cart
     * @return bool
     */
    function intersoccer_combo_discounts_skipped_for_coupons($cart) {
        if (function_exists('intersoccer_cart_has_applied_url_coupon') && intersoccer_cart_has_applied_url_coupon($cart)) {
            return true;
        }

        $disable_with_coupons = get_option('intersoccer_disable_sibling_discount_with_coupons', false);
        if (!$disable_with_coupons || !is_object($cart) || !($cart instanceof WC_Cart)) {
            return false;
        }

        $has_coupons = function_exists('intersoccer_cart_has_non_campaign_coupons')
            ? intersoccer_cart_has_non_campaign_coupons($cart)
            : !empty($cart->get_applied_coupons());

        return (bool) $has_coupons;
    }
}

/**
 * Apply InterSoccer discounts to cart
 */
add_action('woocommerce_before_calculate_totals', 'intersoccer_apply_combo_discounts_to_items', 20);

function intersoccer_apply_combo_discounts_to_items($cart) {
    if (is_admin() && !defined('DOING_AJAX')) {
        return;
    }
    if (did_action('woocommerce_before_calculate_totals') >= 2) {
        return;  // Prevent loops
    }

    // Reset all items to base price
    foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
        if (isset($cart_item['base_price'])) {
            if (function_exists('intersoccer_locked_course_cart_item_price')) {
                $locked_price = intersoccer_locked_course_cart_item_price($cart_item);
                if ($locked_price !== false) {
                    $cart_item['base_price'] = $locked_price;
                    $cart->cart_contents[$cart_item_key]['base_price'] = $locked_price;
                }
            }
            $cart_item['data']->set_price((float) $cart_item['base_price']);
            $cart->cart_contents[$cart_item_key]['discount_note'] = '';
            $cart->cart_contents[$cart_item_key]['discount_amount'] = 0;
            unset($cart->cart_contents[$cart_item_key]['intersoccer_sibling_percent']);
            unset($cart->cart_contents[$cart_item_key]['intersoccer_campaign_percent']);
            unset($cart->cart_contents[$cart_item_key]['intersoccer_campaign_code']);
        }
    }

    // Check if sibling discounts should be disabled when coupons are applied.
    // Campaign offer codes are PV sources (max+cap), not a reason to skip InterSoccer discounts.
    // An applied URL coupon skips these rates whatever intersoccer_disable_sibling_discount_with_coupons says.
    $skip_combo_discounts = intersoccer_combo_discounts_skipped_for_coupons($cart);
    if ($skip_combo_discounts && defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('InterSoccer: Sibling discounts disabled - non-campaign coupons detected');
    }

    $context = intersoccer_build_cart_context($cart->get_cart());
    
    // Get active discount rates (only includes active rules)
    $discount_rates = intersoccer_get_discount_rates();

    // Apply Camp Multi-Child and progressive-week discounts (skipped for an applied URL coupon, or when the coupon option is on)
    if (!$skip_combo_discounts) {
        // Check if camp sibling discounts are enabled
        $camp_2nd_rate = $discount_rates['camp']['2nd_child'] ?? null;
        $camp_3rd_rate = $discount_rates['camp']['3rd_plus_child'] ?? null;
        
        if ($camp_2nd_rate !== null || $camp_3rd_rate !== null) {
            $enable_retroactive_siblings = get_option('intersoccer_enable_retroactive_sibling_discounts', true);
            $customer_id = get_current_user_id();
            $lookback_months = intersoccer_discount_retroactive_lookback_months(true);

            // Same-season only: never rank Summer against Autumn in one cart (#65 follow-up).
            $camps_by_season = $context['camps_by_season_child'] ?? [];
            if (empty($camps_by_season) && !empty($context['camps_by_child'])) {
                foreach ($context['camps_by_child'] as $player_key => $items) {
                    foreach ($items as $item) {
                        $season = '';
                        if (!empty($item['season'])) {
                            $season = (string) $item['season'];
                        } elseif (!empty($item['product_id']) && function_exists('intersoccer_discount_season_key')) {
                            $season_product_id = !empty($item['variation_id']) ? $item['variation_id'] : $item['product_id'];
                            $season = (string) intersoccer_discount_season_key($season_product_id);
                        } elseif (!empty($item['product_id']) && function_exists('intersoccer_get_product_season')) {
                            $season = (string) intersoccer_get_product_season($item['product_id']);
                        }
                        if ($season === '') {
                            continue;
                        }
                        if (!isset($camps_by_season[$season][$player_key])) {
                            $camps_by_season[$season][$player_key] = [];
                        }
                        $camps_by_season[$season][$player_key][] = $item;
                    }
                }
            }

            $template = intersoccer_translate_string('%s%% Camp Sibling Discount', 'intersoccer-product-variations', '%s%% Camp Sibling Discount');
            foreach ($camps_by_season as $season => $season_children) {
                $prior_totals = [];
                if ($enable_retroactive_siblings && intersoccer_discount_customer_identifiable($customer_id)) {
                    $prior_totals = intersoccer_get_previous_sibling_child_totals(
                        $customer_id,
                        'camp',
                        $lookback_months,
                        [(string) $season]
                    );
                }

                $merged = intersoccer_merge_sibling_child_totals($season_children, $prior_totals);
                $child_totals = $merged['totals'];
                $camp_children = $merged['cart_by_child'];

                if (count($child_totals) < 2) {
                    continue;
                }

                $sorted_children = intersoccer_rank_sibling_children_for_rates($child_totals, $camp_children, $merged['prior_by_key'] ?? []);
                intersoccer_apply_sibling_rates_to_cart(
                    $cart,
                    $sorted_children,
                    $camp_children,
                    $camp_2nd_rate,
                    $camp_3rd_rate,
                    'camp_multi_child_',
                    $template,
                    'camp'
                );
            }
        } else {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                intersoccer_debug('InterSoccer: Camp sibling discounts are disabled in settings');
            }
        }
        
        // Apply Retroactive Progressive Camp Discounts (max with sibling %)
        $enable_retroactive_camps = get_option('intersoccer_enable_retroactive_camp_discounts', true);
        $camp_week_2_rate = $discount_rates['camp']['progressive_week_2'] ?? null;
        $camp_week_3_plus_rate = $discount_rates['camp']['progressive_week_3_plus'] ?? null;
        
        if ($enable_retroactive_camps && ($camp_week_2_rate !== null || $camp_week_3_plus_rate !== null)) {
            $customer_id = get_current_user_id();
            $lookback_months = intersoccer_discount_retroactive_lookback_months(true);

            // Group cart full-week camps by child|season; process in cart order within each group.
            $groups = [];
            $group_order = [];
            foreach ($context['camps_by_child'] as $assigned_player => $camp_items) {
                foreach ($camp_items as $item) {
                    $season = isset($item['season']) ? (string) $item['season'] : '';
                    if ($season === '' && !empty($item['product_id']) && function_exists('intersoccer_discount_season_key')) {
                        $season_product_id = !empty($item['variation_id']) ? $item['variation_id'] : $item['product_id'];
                        $season = (string) intersoccer_discount_season_key($season_product_id);
                    }
                    if ($season === '') {
                        continue; // Unresolved season does not count toward second-week rates.
                    }
                    $player_key = intersoccer_discount_player_key($item);
                    if ($player_key === null) {
                        $player_key = (string) $assigned_player;
                    }
                    $group_key = $player_key . '|' . $season;
                    if (!isset($groups[$group_key])) {
                        $groups[$group_key] = [
                            'player_key' => $player_key,
                            'season' => $season,
                            'items' => [],
                        ];
                        $group_order[] = $group_key;
                    }
                    $groups[$group_key]['items'][] = $item;
                }
            }

            foreach ($group_order as $group_key) {
                $group = $groups[$group_key];
                $earlier_cart_weeks = 0;
                foreach ($group['items'] as $item) {
                    $variation_id = (int) ($item['variation_id'] ?? 0);
                    $product_id = (int) ($item['product_id'] ?? 0);
                    $previous_camps = intersoccer_get_previous_camps_same_child_season(
                        $customer_id,
                        $item,
                        $group['season'],
                        $lookback_months,
                        $variation_id,
                        $product_id
                    );

                    $week_position = intersoccer_discount_same_child_week_position($previous_camps, $earlier_cart_weeks);
                    $earlier_cart_weeks++;

                    $percent = 0;
                    if ($week_position === 2 && $camp_week_2_rate !== null) {
                        $percent = $camp_week_2_rate;
                    } elseif ($week_position >= 3 && $camp_week_3_plus_rate !== null) {
                        $percent = $camp_week_3_plus_rate;
                    }

                    if ($percent <= 0) {
                        continue;
                    }

                    $cart_key = $item['cart_key'];
                    if (!isset($cart->cart_contents[$cart_key]['base_price'])) {
                        continue;
                    }
                    $sibling_percent = floatval($cart->cart_contents[$cart_key]['intersoccer_sibling_percent'] ?? 0);
                    if ($percent <= $sibling_percent) {
                        continue;
                    }

                    $base_price = $cart->cart_contents[$cart_key]['base_price'];
                    $discounted_price = $base_price * (1 - $percent);
                    $cart->cart_contents[$cart_key]['data']->set_price($discounted_price);
                    $cart->cart_contents[$cart_key]['discount_amount'] = $base_price - $discounted_price;

                    if ($week_position === 2) {
                        $discount_label = sprintf(__('%d%% Camp Week 2 Discount', 'intersoccer-product-variations'), $percent * 100);
                        $message = intersoccer_get_discount_message('camp_progressive_week_2', 'cart_message', $discount_label);
                    } else {
                        $discount_label = sprintf(__('%d%% Camp Week %d+ Discount', 'intersoccer-product-variations'), $percent * 100, $week_position);
                        $message = intersoccer_get_discount_message('camp_progressive_week_3_plus', 'cart_message', $discount_label);
                    }

                    $cart->cart_contents[$cart_key]['discount_note'] = $message;
                    intersoccer_debug('InterSoccer: Applied progressive camp discount ' . ($percent * 100) . '% (position ' . $week_position . ') for item ' . $item['product_id'] . ' season ' . $group['season'] . ' child ' . $group['player_key']);
                }
            }
        }
    } // End camp multi-child discount check

    // Similar logic for Course Multi-Child
    // Skipped for an applied URL coupon, or when the coupon option is on
    if (!$skip_combo_discounts) {
        // Check if course sibling discounts are enabled
        $course_2nd_rate = $discount_rates['course']['2nd_child'] ?? null;
        $course_3rd_rate = $discount_rates['course']['3rd_plus_child'] ?? null;
        
        if ($course_2nd_rate !== null || $course_3rd_rate !== null) {
            $course_children = $context['courses_by_child'];
            $prior_totals = [];
            $enable_retroactive_siblings = get_option('intersoccer_enable_retroactive_sibling_discounts', true);
            $customer_id = get_current_user_id();
            $lookback_months = intersoccer_discount_retroactive_lookback_months(true);

            $season_filter = [];
            foreach ($course_children as $items) {
                foreach ($items as $item) {
                    if (!empty($item['season'])) {
                        $season_filter[] = (string) $item['season'];
                    } elseif (!empty($item['product_id']) && function_exists('intersoccer_discount_season_key')) {
                        $season_filter[] = (string) intersoccer_discount_season_key($item['product_id']);
                    } elseif (!empty($item['product_id']) && function_exists('intersoccer_get_product_season')) {
                        $season_filter[] = (string) intersoccer_get_product_season($item['product_id']);
                    }
                }
            }
            $season_filter = array_values(array_unique(array_filter($season_filter)));

            if ($enable_retroactive_siblings && intersoccer_discount_customer_identifiable($customer_id)) {
                $prior_totals = intersoccer_get_previous_sibling_child_totals(
                    $customer_id,
                    'course',
                    $lookback_months,
                    !empty($season_filter) ? $season_filter : null
                );
            }

            $merged = intersoccer_merge_sibling_child_totals($course_children, $prior_totals);
            $child_totals = $merged['totals'];
            $course_children = $merged['cart_by_child'];

            if (count($child_totals) >= 2) {
                $sorted_children = intersoccer_rank_sibling_children_for_rates($child_totals, $course_children, $merged['prior_by_key'] ?? []);
                $template = intersoccer_translate_string('%s%% Course Sibling Discount', 'intersoccer-product-variations', '%s%% Course Sibling Discount');
                intersoccer_apply_sibling_rates_to_cart(
                    $cart,
                    $sorted_children,
                    $course_children,
                    $course_2nd_rate,
                    $course_3rd_rate,
                    'course_multi_child_',
                    $template,
                    'course sibling'
                );
            }
        } else {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                intersoccer_debug('InterSoccer: Course sibling discounts are disabled in settings');
            }
        }
    } // End course multi-child discount check

    // Course Same-Season Same-Child (skipped for an applied URL coupon, or when the coupon option is on)
    if (!$skip_combo_discounts) {
        // Check if same-season discount is enabled
        $same_season_rate = $discount_rates['course']['same_season_course'] ?? null;
        
        if ($same_season_rate !== null) {
            $enable_retroactive = get_option('intersoccer_enable_retroactive_course_discounts', true);
            
            foreach ($context['courses_by_season_child'] as $season => $children) {
                foreach ($children as $child => $items) {
                    // Verify all items are for the same attendee
                    $assigned_players = array_unique(array_filter(array_column($items, 'assigned_player')));
                    if (count($assigned_players) !== 1) {
                        if (defined('WP_DEBUG') && WP_DEBUG) {
                            intersoccer_debug('InterSoccer: Skipping same-season discount - items have different assigned players: ' . implode(', ', $assigned_players));
                        }
                        continue;
                    }
                    
                    // Verify the assigned_player is not null/empty
                    $assigned_player = reset($assigned_players);
                    if (empty($assigned_player)) {
                        if (defined('WP_DEBUG') && WP_DEBUG) {
                            intersoccer_debug('InterSoccer: Skipping same-season discount - assigned_player is empty');
                        }
                        continue;
                    }
                    
                    // Case 1: Multiple courses in cart for same child/season - apply discount to 2nd+ items
                    if (count($items) >= 2) {
                        // Sort items by base price ASC (cheap first full, expensive discount)
                        usort($items, function($a, $b) { return $a['price'] <=> $b['price']; });
                        // Locked full-price courses never receive this discount, but they still count
                        // as a first course so an unlocked later course can still be reduced.
                        $item = function_exists('intersoccer_same_season_discount_recipient')
                            ? intersoccer_same_season_discount_recipient($items)
                            : $items[1];
                        if (!$item) {
                            continue;
                        }
                        $percent = $same_season_rate;  // Use rate from active rule
                        $cart_key = $item['cart_key'];
                        if (!isset($cart->cart_contents[$cart_key]['base_price'])) {
                            continue;
                        }
                        $base_price = $cart->cart_contents[$cart_key]['base_price'];
                        $discounted_price = $base_price * (1 - $percent);
                        $cart->cart_contents[$cart_key]['data']->set_price($discounted_price);
                        $cart->cart_contents[$cart_key]['discount_amount'] = $base_price - $discounted_price;
                        $discount_label = sprintf(__('%d%% Same Season Course Discount', 'intersoccer-product-variations'), $percent * 100);
                        $cart->cart_contents[$cart_key]['discount_note'] = intersoccer_get_discount_message('course_same_season', 'cart_message', $discount_label);
                        intersoccer_debug('InterSoccer: Applied ' . ($percent * 100) . '% same-season discount to item ' . $item['product_id'] . ' for attendee ' . $assigned_player);
                    }
                    // Case 2: Only 1 course in cart, but check previous orders for retroactive discount
                    elseif (count($items) === 1 && $enable_retroactive) {
                        $item = $items[0];
                        if (function_exists('intersoccer_course_cart_line_is_full_price_locked')
                            && intersoccer_course_cart_line_is_full_price_locked($item)) {
                            continue;
                        }
                        $parent_product_id = $item['parent_product_id'] ?? null;
                        
                        if (!$parent_product_id) {
                            continue;
                        }
                        
                        // Get current course day
                        $variation_id = $item['variation_id'] ?? 0;
                        $product = wc_get_product($variation_id ?: $item['product_id']);
                        $current_course_day = '';
                        if ($product) {
                            $current_course_day = $product->get_attribute('pa_course-day') ?: '';
                            if (empty($current_course_day) && $product->get_parent_id()) {
                                $parent = wc_get_product($product->get_parent_id());
                                if ($parent) {
                                    $current_course_day = $parent->get_attribute('pa_course-day') ?: '';
                                }
                            }
                        }
                        
                        // Check previous orders for same parent product and same assigned player
                        $customer_id = get_current_user_id();
                        $lookback_months = intersoccer_discount_retroactive_lookback_months(true);
                        $previous_courses = intersoccer_get_previous_courses_by_parent(
                            $customer_id,
                            $parent_product_id,
                            $item,
                            $lookback_months
                        );
                        
                        // Check if there's a previous course with a different day
                        $has_different_day_course = false;
                        foreach ($previous_courses as $prev_course) {
                            if (!empty($prev_course['course_day']) && 
                                !empty($current_course_day) && 
                                strtolower($prev_course['course_day']) !== strtolower($current_course_day)) {
                                $has_different_day_course = true;
                                break;
                            }
                        }
                        
                        // Apply discount if previous course with different day found
                        if ($has_different_day_course) {
                            $percent = $same_season_rate;
                            $cart_key = $item['cart_key'];
                            if (!isset($cart->cart_contents[$cart_key]['base_price'])) {
                                continue;
                            }
                            $base_price = $cart->cart_contents[$cart_key]['base_price'];
                            $discounted_price = $base_price * (1 - $percent);
                            $cart->cart_contents[$cart_key]['data']->set_price($discounted_price);
                            $cart->cart_contents[$cart_key]['discount_amount'] = $base_price - $discounted_price;
                            $discount_label = sprintf(__('%d%% Same Season Course Discount', 'intersoccer-product-variations'), $percent * 100);
                            $cart->cart_contents[$cart_key]['discount_note'] = intersoccer_get_discount_message('course_same_season', 'cart_message', $discount_label);
                            intersoccer_debug('InterSoccer: Applied retroactive ' . ($percent * 100) . '% same-season discount to item ' . $item['product_id'] . ' for attendee ' . $assigned_player . ' (previous order found)');
                        }
                    }
                }
            }
        } else {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                intersoccer_debug('InterSoccer: Same-season course discount is disabled in settings');
            }
        }
    } // End same-season discount check

    // Apply Tournament Multi-Child Discounts
    // Skipped for an applied URL coupon, or when the coupon option is on
    if (!$skip_combo_discounts) {
        // Check if tournament sibling discounts are enabled
        $tournament_2nd_rate = $discount_rates['tournament']['2nd_child'] ?? null;
        $tournament_3rd_rate = $discount_rates['tournament']['3rd_plus_child'] ?? null;
        
        if ($tournament_2nd_rate !== null || $tournament_3rd_rate !== null) {
            $tournament_children = $context['tournaments_by_child'];
            // Retroactive sibling ranking applies to camps and courses only; tournament sibling is same-cart.
            $merged = intersoccer_merge_sibling_child_totals($tournament_children, []);
            $child_totals = $merged['totals'];
            $tournament_children = $merged['cart_by_child'];

            if (count($child_totals) >= 2) {
                arsort($child_totals);
                $sorted_children = array_keys($child_totals);
                $template = intersoccer_translate_string('%s%% Tournament Sibling Discount', 'intersoccer-product-variations', '%s%% Tournament Sibling Discount');
                intersoccer_apply_sibling_rates_to_cart(
                    $cart,
                    $sorted_children,
                    $tournament_children,
                    $tournament_2nd_rate,
                    $tournament_3rd_rate,
                    'tournament_multi_child_',
                    $template,
                    'tournament'
                );
            }
        } else {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                intersoccer_debug('InterSoccer: Tournament sibling discounts are disabled in settings');
            }
        }
        
        // Apply Tournament Same-Child Multiple Days Discount
        $tournament_same_child_rate = $discount_rates['tournament']['same_child_multiple_days'] ?? null;
        
        if ($tournament_same_child_rate !== null) {
            $customer_id = get_current_user_id();
            $lookback_months = intersoccer_discount_retroactive_lookback_months(true);
            
            // Group tournaments by assigned player and parent product
            $tournaments_by_player_parent = array();
            foreach ($context['tournaments_by_child'] as $assigned_player => $tournament_items) {
                foreach ($tournament_items as $item) {
                    $parent_product_id = $item['parent_product_id'] ?? null;
                    if (!$parent_product_id) {
                        continue;
                    }
                    
                    $key = $parent_product_id . '_' . $assigned_player;
                    if (!isset($tournaments_by_player_parent[$key])) {
                        $tournaments_by_player_parent[$key] = array(
                            'parent_product_id' => $parent_product_id,
                            'assigned_player' => $assigned_player,
                            'cart_items' => array()
                        );
                    }
                    $tournaments_by_player_parent[$key]['cart_items'][] = $item;
                }
            }
            
            // Process each group
            foreach ($tournaments_by_player_parent as $key => $group) {
                $parent_product_id = $group['parent_product_id'];
                $assigned_player = $group['assigned_player'];
                $cart_items = $group['cart_items'];
                
                // Get previous tournaments for this combination (prefer full cart item for UUID+legacy)
                $player_ref = !empty($cart_items) ? $cart_items[0] : $assigned_player;
                $previous_tournaments = intersoccer_get_previous_tournaments_by_parent(
                    $customer_id,
                    $parent_product_id,
                    $player_ref,
                    $lookback_months
                );
                
                // Count total tournament days (previous + current cart)
                $total_days = count($previous_tournaments) + count($cart_items);

                // Apply discount to 2nd+ days in current cart
                if ($total_days >= 2) {
                    // Sort cart items by price (ascending) to discount cheaper items
                    usort($cart_items, function($a, $b) { return $a['price'] <=> $b['price']; });
                    
                    // Determine how many items in cart should get discount
                    $previous_count = count($previous_tournaments);
                    
                    foreach ($cart_items as $index => $item) {
                        $day_position = $previous_count + $index + 1; // 1-based position
                        
                        // Apply discount to 2nd+ days
                        if ($day_position >= 2) {
                            $percent = $tournament_same_child_rate;
                            $cart_key = $item['cart_key'];
                            if (!isset($cart->cart_contents[$cart_key]['base_price'])) {
                                continue;
                            }
                            $base_price = $cart->cart_contents[$cart_key]['base_price'];
                            $discounted_price = $base_price * (1 - $percent);

                            $cart->cart_contents[$cart_key]['data']->set_price($discounted_price);
                            $cart->cart_contents[$cart_key]['discount_amount'] = $base_price - $discounted_price;
                            
                            $discount_label = sprintf(__('%d%% Tournament Multiple Days Discount', 'intersoccer-product-variations'), $percent * 100);
                            $message = intersoccer_get_discount_message('tournament_same_child_multiple_days', 'cart_message', $discount_label);
                            $cart->cart_contents[$cart_key]['discount_note'] = $message;
                            
                            intersoccer_debug('InterSoccer: Applied tournament same-child discount ' . ($percent * 100) . '% to day ' . $day_position . ' for item ' . $item['product_id'] . ' for attendee ' . $assigned_player);
                        }
                    }
                }
            }
        } else {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                intersoccer_debug('InterSoccer: Tournament same-child multiple days discount is disabled in settings');
            }
        }
    } // End tournament multi-child discount check
}

/**
 * Attach same-season discount notes after cart items have been priced.
 * This runs only in the front-end cart/checkout flow because WooCommerce
 * triggers woocommerce_before_calculate_totals while building the cart.
 */
add_action('woocommerce_before_calculate_totals', 'intersoccer_attach_same_season_discount_note', 25);

function intersoccer_attach_same_season_discount_note($cart) {
    if (is_admin() && !defined('DOING_AJAX')) {
        return;
    }

    if (!$cart instanceof WC_Cart || $cart->is_empty()) {
        return;
    }

    // Check if same-season discount is enabled in settings
    $discount_rates = intersoccer_get_discount_rates();
    $same_season_rate = $discount_rates['course']['same_season_course'] ?? null;
    if ($same_season_rate === null) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_debug('InterSoccer: Same-season discount note not attached - discount is disabled in settings');
        }
        return;
    }

    // Same gate as combo rates: an applied URL coupon always skips; typed coupons follow the option.
    if (intersoccer_combo_discounts_skipped_for_coupons($cart)) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_debug('InterSoccer: Same-season discount note disabled - non-campaign coupons detected');
        }
        return;
    }

    // Group by season AND assigned attendee (must be same attendee for same season)
    $season_attendee_groups = [];
    foreach ($cart->get_cart() as $cart_key => $cart_item) {
        $product_type = intersoccer_get_product_type($cart_item['product_id']);
        if ($product_type !== 'course') {
            continue;
        }

        $assigned_player = $cart_item['assigned_attendee'] ?? $cart_item['assigned_player'] ?? null;
        if (empty($assigned_player)) {
            // Skip items without assigned attendee
            continue;
        }

        $variation_id = $cart_item['variation_id'] ?: $cart_item['product_id'];
        $season_product_id = !empty($cart_item['product_id']) ? (int) $cart_item['product_id'] : (int) $variation_id;
        $season = function_exists('intersoccer_discount_season_key')
            ? intersoccer_discount_season_key($season_product_id)
            : (get_post_meta($variation_id, 'attribute_pa_program-season', true) ?: 'unknown');
        if ($season === '' || $season === null) {
            $season = 'unknown';
        }
        
        // Group by season|year AND attendee
        $group_key = $season . '_' . $assigned_player;
        if (!isset($season_attendee_groups[$group_key])) {
            $season_attendee_groups[$group_key] = [
                'season' => $season,
                'attendee' => $assigned_player,
                'items' => []
            ];
        }
        
        $price = 0.0;
        if (isset($cart_item['base_price']) && $cart_item['base_price'] !== '' && $cart_item['base_price'] !== null) {
            $price = (float) $cart_item['base_price'];
        } elseif (isset($cart_item['data']) && is_object($cart_item['data']) && method_exists($cart_item['data'], 'get_price')) {
            $price = (float) $cart_item['data']->get_price();
        }

        $season_attendee_groups[$group_key]['items'][] = [
            'cart_key' => $cart_key,
            'variation_id' => $variation_id,
            'price' => $price,
        ];
    }

    foreach ($season_attendee_groups as $group) {
        $items = $group['items'];
        if (count($items) < 2) {
            continue;
        }

        // Verify all items have the same assigned attendee (double-check)
        $attendees = array_unique(array_filter(array_map(function($item) use ($cart) {
            $cart_item = $cart->cart_contents[$item['cart_key']] ?? null;
            if (!$cart_item) return null;
            return $cart_item['assigned_attendee'] ?? $cart_item['assigned_player'] ?? null;
        }, $items)));
        
        if (count($attendees) !== 1) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                intersoccer_debug('InterSoccer: Skipping same-season discount note - items have different assigned attendees: ' . implode(', ', $attendees));
            }
            continue;
        }

        // Use the same price order as the totals callback (base_price, else
        // the current price, cheap first). Then only annotate the line that
        // actually received the same-season discount.
        usort($items, function($a, $b) { return $a['price'] <=> $b['price']; });
        $target = function_exists('intersoccer_same_season_discount_recipient')
            ? intersoccer_same_season_discount_recipient($items)
            : $items[1];
        if (!$target || empty($target['cart_key']) || !isset($cart->cart_contents[$target['cart_key']])) {
            continue;
        }
        $target_row = $cart->cart_contents[$target['cart_key']];
        if ((float) ($target_row['discount_amount'] ?? 0) <= 0) {
            continue;
        }
        $discount_label = sprintf(__('%d%% Same Season Course Discount', 'intersoccer-product-variations'), $same_season_rate * 100);
        $message = intersoccer_get_discount_message(
            'course_same_season',
            'cart_message',
            $discount_label
        );

        $cart->cart_contents[$target['cart_key']]['discount_note'] = $message;
        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_debug('InterSoccer: Attached same-season discount note to cart item ' . $target['variation_id'] . ' for attendee ' . $group['attendee']);
        }
    }
}
/**
 * Apply camp combo discounts for multiple children
 * 20% discount on 2nd camp, 25% on 3rd and additional camps
 * ONLY applies to full-week bookings, not single-day camps
 */
function intersoccer_apply_camp_combo_discounts($camps_by_child) {
    $rates = intersoccer_get_discount_rates()['camp'];
    $second_child_rate = $rates['2nd_child'] ?? 0.20;
    $third_plus_rate = $rates['3rd_plus_child'] ?? 0.25;
    
    $all_camps = [];
    
    // Flatten all camps across children
    foreach ($camps_by_child as $child_id => $camps) {
        foreach ($camps as $camp) {
            $camp['child_id'] = $child_id;
            $all_camps[] = $camp;
        }
    }
    
    if (count($all_camps) < 2) {
        return;
    }
    
    // Sort by price (descending) to apply discounts to cheaper items
    usort($all_camps, function($a, $b) {
        return $b['price'] <=> $a['price'];
    });
    
    for ($i = 1; $i < count($all_camps); $i++) {
        $camp = $all_camps[$i];
        $discount_percentage = ($i === 1) ? ($second_child_rate * 100) : ($third_plus_rate * 100);
        $discount_rate = ($i === 1) ? $second_child_rate : $third_plus_rate;
        $discount_amount = $camp['price'] * $discount_rate;
        
        // Enhanced discount label with discount type info
        if ($i === 1) {
            $discount_label = sprintf(__('%d%% Sibling Camp Discount', 'intersoccer-product-variations'), $discount_percentage);
        } else {
            $discount_label = sprintf(__('%d%% Multi-Child Camp Discount', 'intersoccer-product-variations'), $discount_percentage);
        }
        
        WC()->cart->add_fee($discount_label, -$discount_amount);
        
        intersoccer_debug(sprintf(
            'InterSoccer: Applied %s: -CHF %.2f (Child %d)',
            $discount_label,
            $discount_amount,
            $camp['child_id'] + 1
        ));
    }
}

/**
 * Apply course combo discounts for multiple children
 * 20% discount for 2nd child, 30% for 3rd and additional children
 */
function intersoccer_apply_course_combo_discounts($courses_by_child) {
    $rates = intersoccer_get_discount_rates()['course'];
    $second_child_rate = $rates['2nd_child'] ?? 0.20;
    $third_plus_rate = $rates['3rd_plus_child'] ?? 0.30;
    
    $children_with_courses = array_keys($courses_by_child);
    
    if (count($children_with_courses) < 2) {
        return;
    }
    
    // Sort children by total course value (descending)
    $children_totals = [];
    foreach ($courses_by_child as $child_id => $courses) {
        $total = array_sum(array_column($courses, 'price'));
        $children_totals[$child_id] = $total;
    }
    arsort($children_totals);
    
    $sorted_children = array_keys($children_totals);
    
    for ($i = 1; $i < count($sorted_children); $i++) {
        $child_id = $sorted_children[$i];
        $discount_percentage = ($i === 1) ? ($second_child_rate * 100) : ($third_plus_rate * 100);
        $discount_rate = ($i === 1) ? $second_child_rate : $third_plus_rate;
        
        foreach ($courses_by_child[$child_id] as $course) {
            $discount_amount = $course['price'] * $discount_rate;
            
            // Enhanced discount label
            if ($i === 1) {
                $discount_label = sprintf(__('%d%% Sibling Course Discount', 'intersoccer-product-variations'), $discount_percentage);
            } else {
                $discount_label = sprintf(__('%d%% Multi-Child Course Discount', 'intersoccer-product-variations'), $discount_percentage);
            }
            
            WC()->cart->add_fee($discount_label, -$discount_amount);
            
            intersoccer_debug(sprintf(
                'InterSoccer: Applied %s: -CHF %.2f (Child %d)',
                $discount_label,
                $discount_amount,
                $child_id + 1
            ));
        }
    }
}

/**
 * Apply tournament combo discounts for multiple children
 * 20% discount for 2nd child, 30% for 3rd and additional children
 */
function intersoccer_apply_tournament_combo_discounts($tournaments_by_child) {
    $rates = intersoccer_get_discount_rates()['tournament'];
    $second_child_rate = $rates['2nd_child'] ?? 0.20;
    $third_plus_rate = $rates['3rd_plus_child'] ?? 0.30;
    
    $children_with_tournaments = array_keys($tournaments_by_child);
    
    if (count($children_with_tournaments) < 2) {
        return;
    }
    
    // Sort children by total tournament value (descending)
    $children_totals = [];
    foreach ($tournaments_by_child as $child_id => $tournaments) {
        $total = array_sum(array_column($tournaments, 'price'));
        $children_totals[$child_id] = $total;
    }
    arsort($children_totals);
    
    $sorted_children = array_keys($children_totals);
    
    for ($i = 1; $i < count($sorted_children); $i++) {
        $child_id = $sorted_children[$i];
        $discount_percentage = ($i === 1) ? ($second_child_rate * 100) : ($third_plus_rate * 100);
        $discount_rate = ($i === 1) ? $second_child_rate : $third_plus_rate;
        
        foreach ($tournaments_by_child[$child_id] as $tournament) {
            $discount_amount = $tournament['price'] * $discount_rate;
            
            // Enhanced discount label
            if ($i === 1) {
                $discount_label = sprintf(__('%d%% Sibling Tournament Discount', 'intersoccer-product-variations'), $discount_percentage);
            } else {
                $discount_label = sprintf(__('%d%% Multi-Child Tournament Discount', 'intersoccer-product-variations'), $discount_percentage);
            }
            
            WC()->cart->add_fee($discount_label, -$discount_amount);
            
            intersoccer_debug(sprintf(
                'InterSoccer: Applied %s: -CHF %.2f (Child %d)',
                $discount_label,
                $discount_amount,
                $child_id + 1
            ));
        }
    }
}

/**
 * Apply same-season course discounts (same child, multiple courses)
 * 50% discount for 2nd course in the same season
 */
function intersoccer_apply_same_season_course_discounts($courses_by_season_child) {
    $rates = intersoccer_get_discount_rates()['course'];
    $combo_rate = $rates['same_season_course'] ?? 0.50;
    
    foreach ($courses_by_season_child as $season => $children_courses) {
        foreach ($children_courses as $child_id => $courses) {
            if (count($courses) < 2) {
                continue;
            }
            
            // Sort by price (descending) to apply discount to cheaper course
            usort($courses, function($a, $b) {
                return $b['price'] <=> $a['price'];
            });
            
            // Apply 50% discount to 2nd course (and any additional courses)
            for ($i = 1; $i < count($courses); $i++) {
                $course = $courses[$i];
                if (function_exists('intersoccer_course_cart_line_is_full_price_locked')
                    && intersoccer_course_cart_line_is_full_price_locked($course)) {
                    continue;
                }
                $discount_amount = $course['price'] * $combo_rate;
                
                // Enhanced discount label
                $discount_label = sprintf(
                    __('50%% Same Season Course Discount (%s)', 'intersoccer-product-variations'),
                    $season
                );
                
                WC()->cart->add_fee($discount_label, -$discount_amount);
                
                intersoccer_debug(sprintf(
                    'InterSoccer: Applied %s: -CHF %.2f (Child %d)',
                    $discount_label,
                    $discount_amount,
                    $child_id + 1
                ));
            }
        }
    }
}

/**
 * Determine discount type from fee name
 */
function intersoccer_determine_discount_type($fee_name) {
    $fee_name_lower = strtolower($fee_name);
    
    if (strpos($fee_name_lower, 'camp') !== false && (strpos($fee_name_lower, 'sibling') !== false || strpos($fee_name_lower, 'multi-child') !== false)) {
        return 'camp_sibling';
    } elseif (strpos($fee_name_lower, 'course') !== false && (strpos($fee_name_lower, 'sibling') !== false || strpos($fee_name_lower, 'multi-child') !== false)) {
        return 'course_multi_child';
    } elseif (strpos($fee_name_lower, 'same season') !== false) {
        return 'course_same_season';
    } elseif (strpos($fee_name_lower, 'coupon') !== false) {
        return 'coupon';
    }
    
    return 'other';
}

/**
 * Allocate discounts to order items for precise reporting
 */
function intersoccer_allocate_discounts_to_order_items($order_id, $order, $all_discounts) {
    if (empty($all_discounts)) {
        return;
    }
    
    $order_items = $order->get_items();
    $total_subtotal = 0;
    
    // Calculate total subtotal for proportional allocation
    foreach ($order_items as $item) {
        $total_subtotal += floatval($item->get_subtotal());
    }
    
    if ($total_subtotal <= 0) {
        return;
    }
    
    // Allocate discounts to items
    foreach ($order_items as $item_id => $item) {
        $item_subtotal = floatval($item->get_subtotal());
        $item_discounts = [];
        $total_item_discount = 0;
        
        foreach ($all_discounts as $discount) {
            // For reporting purposes, allocate proportionally
            // This will be enhanced for precise allocation in future updates
            $allocated_amount = ($item_subtotal / $total_subtotal) * $discount['amount'];
            
            if ($allocated_amount > 0.01) { // Only allocate if > 1 cent
                $item_discounts[] = [
                    'name' => $discount['name'],
                    'type' => $discount['type'],
                    'amount' => round($allocated_amount, 2),
                    'allocation_method' => 'proportional_reporting'
                ];
                $total_item_discount += $allocated_amount;
            }
        }
        
        // Store item-level discount data for reporting
        if (!empty($item_discounts)) {
            wc_update_order_item_meta($item_id, '_intersoccer_item_discounts', $item_discounts);
            wc_update_order_item_meta($item_id, '_intersoccer_total_item_discount', round($total_item_discount, 2));
        }
    }
}

/**
 * Add discount information to cart item data for display
 */
add_filter('woocommerce_get_item_data', function($item_data, $cart_item) {
    // Get applicable discounts for this item
    $product_id = $cart_item['product_id'];
    $product_type = intersoccer_get_product_type($product_id);
    $assigned_player = isset($cart_item['assigned_attendee']) ? $cart_item['assigned_attendee'] : null;
    
    if ($assigned_player === null || !$product_type) {
        return $item_data;
    }
    
    // Check what discounts might apply to this item
    $potential_discounts = [];
    $cart_items = WC()->cart->get_cart();
    
    if ($product_type === 'camp') {
        $camps_for_analysis = [];
        foreach ($cart_items as $item) {
            if (intersoccer_get_product_type($item['product_id']) === 'camp' && isset($item['assigned_attendee'])) {
                $variation_id = $item['variation_id'] ?? 0;
                $booking_type = get_post_meta($variation_id ?: $item['product_id'], 'attribute_pa_booking-type', true);
                
                if ($booking_type === 'full-week' || empty($booking_type)) {
                    $camps_for_analysis[] = $item;
                }
            }
        }
        
        if (count($camps_for_analysis) >= 2) {
            $potential_discounts[] = 'Sibling Camp Discount';
        }
    } elseif ($product_type === 'course') {
        $courses_for_analysis = [];
        $same_child_courses = [];
        
        foreach ($cart_items as $item) {
            if (intersoccer_get_product_type($item['product_id']) === 'course' && isset($item['assigned_attendee'])) {
                $courses_for_analysis[] = $item;
                
                if ($item['assigned_attendee'] === $assigned_player) {
                    $same_child_courses[] = $item;
                }
            }
        }
        
        // Check for multi-child discount
        $unique_children = array_unique(array_column($courses_for_analysis, 'assigned_attendee'));
        if (count($unique_children) >= 2) {
            $potential_discounts[] = 'Multi-Child Course Discount';
        }
        
        // Check for same-season discount
        if (count($same_child_courses) >= 2) {
            $potential_discounts[] = 'Same Season Course Discount';
        }
    }
    
    // if (!empty($potential_discounts)) {
    //     $item_data[] = [
    //         'key' => __('Potential Discounts', 'intersoccer-product-variations'),
    //         'value' => implode(', ', $potential_discounts),
    //         'display' => '<small style="color: #0073aa; font-style: italic;">' . implode(', ', $potential_discounts) . '</small>'
    //     ];
    // }
    
    return $item_data;
}, 10, 2);

/**
 * Clear discount session when cart contents change
 */
add_action('woocommerce_cart_item_removed', function() {
    intersoccer_clear_discount_session();
});

add_action('woocommerce_add_to_cart', function() {
    intersoccer_clear_discount_session();
});

add_action('woocommerce_cart_item_restored', function() {
    intersoccer_clear_discount_session();
});

/**
 * Helper function to clear discount session data
 */
function intersoccer_clear_discount_session() {
    if (WC()->session) {
        // Clear all intersoccer fee session data
        $session_data = WC()->session->get_session_data();
        foreach ($session_data as $key => $value) {
            if (strpos($key, 'intersoccer_fees_applied_') === 0) {
                WC()->session->__unset($key);
                intersoccer_debug('InterSoccer: Cleared discount session: ' . $key);
            }
        }
    }
}

?>