<?php
/**
 * Plugin Name: InterSoccer Product Variations
 * Description: Enhanced WooCommerce product variations with dynamic pricing, AJAX updates, and Elementor integration for InterSoccer camps and courses.
 * Author: Jeremy Lee
 * Version: 2.12.5
 * License: GPL v2 or later
 * Text Domain: intersoccer-product-variations
 * Domain Path: /languages
 * Update URI: https://plugins.underdogunlimited.com
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_DIR . 'includes/pv-textdomain.php';

// Register strings for WPML translation on init to ensure WPML is loaded
add_action('init', function () {
    if (function_exists('icl_register_string')) {
        // Day names
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        foreach ($days as $day) {
            icl_register_string('intersoccer-product-variations', $day, $day);
        }

        // Other strings
        $strings = [
            '%d Weeks Remaining',
            '%d Day(s) Selected',
            'Late Pickup Type',
            'Single Day',
            'Full Week',
            'Select Late Pickup Days',
            'Late Pickup Cost:',
            'Course Start Date (MM-DD-YYYY)',
            'Total Weeks Duration',
            'Session Rate (CHF per day/session)',
            'Holiday/Skip Dates',
            'Remove',
            'Add Holiday Date',
            'Late Pick Up Options',
            'Enable Late Pick Up',
            'Allow customers to add late pick up options for this camp variation.',
            'Invalid nonce.',
            'Invalid product ID.',
            'Invalid variation ID.',
            'Variation not found.',
            'Session updated.',
            'You must be logged in.',
            'Missing parameters.',
            '%d%% Family Discount (%s Child)',
            '%d%% Combo Discount (%s Child)',
            '50% Same-Season Course Discount',
            'Assigned Attendee',
            'Booking details',
            'Days Selected',
            '%d of %d',
            'Sessions Remaining',
            'Start Date',
            'End Date',
            'Holidays',
            'Discount Applied',
            'Sessions Remaining:',
            'Camp',
            'Course',
            'Birthday',
            'Update Order Details',
            'You do not have permission to access this page.',
            'Update Processing Orders with Parent Attributes',
            'Select orders to update with new visible, non-variation parent product attributes for reporting and analytics. Use \"Remove Assigned Player\" to delete the unwanted assigned_player field from orders. Use \"Fix Incorrect Attributes\" to correct orders with unwanted attributes (e.g., all days of the week).',
            'Order ID',
            'Customer',
            'Date',
            'Total',
            'Remove Assigned Player Field',
            'Fix Incorrect Attributes (e.g., remove Days-of-week)',
            'Update Selected Orders',
            'No Processing orders found.',
            'Please select at least one order.',
            'Updating orders...',
            'Orders updated successfully!',
            'Error:',
            'An error occurred while updating orders.',
            'No orders selected.',
            'Orders updated successfully.',
            'Event Documents',
            'Document Name',
            'Choose File',
            'Download Limit',
            'Days Until Expiry',
            'Add Document',
            'Select PDF Document',
            'Use this file',
            'Please select at least one day for this single-day camp.',
            'Please <a href="%s">log in or register</a> to book this product.',
            'We could not complete this payment. Please go back to the product page and try again.',
            'This booking requires a variation; age could not be verified.',
            'The age group for this program could not be read. Please contact us or choose another session.',
            'The program start date could not be determined, so age cannot be verified. Please contact us or try another option.',
            'The selected attendee needs a valid date of birth. Update it under Manage Players: %s',
            'The selected attendee needs a valid date of birth. Please update it in your account before booking.',
            'The attendee date of birth is invalid or is after the program start date.',
            'This attendee is %1$d years old on the program start date, which is outside the allowed age range (%2$s) for this session.',
            'Age Restriction Settings',
            'Age Restrictions',
            'Enable age grace',
            'Months below minimum',
            'Months above maximum',
            'Half-day months above maximum',
            'Additional months above the listed maximum age for half-day camp variations only. Requires age grace to be enabled. Example: max age 5 with 96 months allows a child up to 13 years on the program start date.',
            'Strict missing start date',
            '%d%% Camp Combo Discount (Child %d)',
            '%d%% Course Multi-Child Discount (Child %d)',
            '50%% Same Season Course Discount (Child %d, %s)',
            'Discount Information',
            'Discounts Applied',
            'saved',
            '20% Sibling Discount Applied',
            'Second child camp discount',
            'You saved 20% on this camp because you have multiple children enrolled in camps.',
            '25% Multi-Child Discount Applied',
            'Third or additional child camp discount',
            'You saved 25% on this camp for your third (or additional) child enrolled in camps.',
            '20% Course Sibling Discount',
            'Second child course discount',
            'You saved 20% on this course because you have multiple children enrolled in courses.',
            '30% Multi-Child Course Discount',
            'Third or additional child course discount',
            'You saved 30% on this course for your third (or additional) child enrolled in courses.',
            '50% Same Season Course Discount',
            'Same child, multiple courses in same season',
            'You saved 50% on this course because your child is enrolled in multiple courses this season.',
            '%d%% Sibling Camp Discount',
            '%d%% Multi-Child Camp Discount',
            '%d%% Sibling Course Discount',
            '%d%% Multi-Child Course Discount',
            '50%% Same Season Course Discount (%s)',
            '%d%% Campaign Discount (%s)',
            'Campaign Offers',
            'Who is your child joining?',
            'Friend or sibling name',
            'Please enter who your child is joining.',
            'Guardian\'s email',
            'parent@example.com',
            'Please enter the other guardian\'s email address.',
            'Joining With',
            'Guardian email',
            'Campaign leads',
            'Child name',
            'Source order',
            'Existing customer',
            'Converted',
            'Download CSV',
            'No campaign leads yet.',
            'Manage Discounts',
            'InterSoccer Discounts',
            'Scan Orders missing data',
            'Find Order Issues',
            'Variation Health Checker',
            'Variation Health',
            'Bulk Repair Order Details',
            'Bulk Repair Order',
            'Name',
            'Type',
            'Condition',
            'Discount Rate (%)',
            'Active',
            'None',
            'Yes',
            'No',
            'Activate',
            'Deactivate',
            'Delete',
            'Add, edit, or delete discount rules for Camps, Courses, or other products. Rules apply automatically based on cart conditions (e.g., sibling bookings). For manual coupons, use <a href="',
            'Add New Discount',
            'General',
            '2nd Child',
            '3rd or Additional Child',
            'Same Season Course (Same Child)',
            'Saving...',
            'Discount saved successfully!',
            'An error occurred while saving the discount:',
            'Please select an action and at least one discount.',
            'Processing...',
            'Action completed successfully!',
            'An error occurred while processing the action:',
            'Manage Discounts & Messages',
            'Messages',
            '3rd+ Child',
            'Cart Message:',
            'Admin Description:',
            'Customer Note:',
            'Save All',
            'Name and discount rate are required.',
            'Discount saved.',
            'Invalid action or no discounts selected.',
            'Action completed.',
            'Order',
            'Items & Types',
            'Missing Fields Summary',
            'Risk Level',
            'Updated metadata for %d orders.',
            'Failed to update: %s',
            'Order Metadata Update Tool',
            'Find and update orders that are missing metadata fields needed for accurate rosters and reports.',
            'Order Statuses to Check',
            'Processing',
            'Completed',
            'On Hold',
            'Number of Orders to Scan',
            'Higher numbers may take longer to process but will find more orders with missing data.',
            'Find Orders Missing Metadata',
            'Note:',
            'This will scan your selected orders and show which ones are missing metadata fields like player details, seasons, activity types, etc.',
            'Orders Missing Metadata',
            'Update Progress',
            'Great! No orders found that need metadata updates.',
            'Scan Results',
            'Select All Low Risk',
            'Deselect All',
            'Export Analysis to CSV',
            'You have selected high-risk orders. These may have unexpected results. Continue?',
            'Product ID',
            'Variation ID',
            'Attributes',
            'Health Status',
            'Refresh Attributes',
            'No attributes',
            'Course end dates recalculated successfully.',
            'InterSoccer Variation Health Dashboard',
            'Use this dashboard to check and fix variation issues, such as recalculating course end dates.',
            'Recalculate Course End Dates',
            'Scan and check health of product variations. Use the filter to show only unhealthy ones.',
            'Show unhealthy variations only',
            'Filter',
            'Please select an action and at least one variation.',
            'Attributes refreshed successfully!',
            'An error occurred while refreshing attributes:',
            'Automated Order Metadata Update',
            'Automatically find and update orders missing metadata. This tool can process hundreds or thousands of orders efficiently.',
            '1. Configure Scan',
            'Order Statuses to Process',
            'Orders to Scan',
            'Higher numbers find more orders but take longer to scan initially.',
            'Processing Speed',
            'Conservative is safer for slower servers. Fast processes more orders per batch but may timeout.',
            '▶ Start Automated Update',
            '■ Stop Processing',
            '2. Processing Progress',
            '3. Results',
            '↓ Download Results Log',
            '↻ Process More Orders',
            'Late Pickup Type',
            'Single Day',
            'Full Week',
            'Select Late Pickup Days',
            'Late Pickup Cost:',
            'Monday',
            'Tuesday',
            'Wednesday',
            'Thursday',
            'Friday',
            'Please select at least one day for late pick up when choosing Single Day(s).',
            'Late Pickup Cost',
            'Full Week',
            'Late Pickup',
            'The number of selected days must match the quantity.',
            'Settings saved.',
            'Late Pick Up',
            'Late Pick Up Settings',
            '50%% Same Season Course Discount (%s)',
            '%d%% Multi-Child Course Discount',
            '%d%% Sibling Course Discount',
            '%d%% Multi-Child Camp Discount',
            '%d%% Sibling Camp Discount',
            'saved',
            'Discounts Applied',
            'Discount Information',
            '50%% Same Season Course Discount (Child %d, %s)',
            '%d%% Course Multi-Child Discount (Child %d)',
            '%d%% Camp Combo Discount (Child %d)',
            'Discount',
            'Assigned Attendee',
            'Allow customers to add late pick up options for this camp variation.',
            'Enable Late Pick Up',
            'Late Pick Up Options',
            'Session Rate (CHF per day/session)',
            'Please select at least one day for this single-day camp.',
            'You saved 50% on this course because your child is enrolled in multiple courses this season.',
            'Same child, multiple courses in same season',
            '50% Same Season Course Discount',
            'You saved 30% on this course for your third (or additional) child enrolled in courses.',
            'Third or additional child course discount',
            '30% Multi-Child Course Discount',
            'You saved 20% on this course because you have multiple children enrolled in courses.',
            'Second child course discount',
            '20% Course Sibling Discount',
            'You saved 25% on this camp for your third (or additional) child enrolled in camps.',
            'Third or additional child camp discount',
            '25% Multi-Child Discount Applied',
            'You saved 20% on this camp because you have multiple children enrolled in camps.',
            'Second child camp discount',
            '20% Sibling Discount Applied',
            '50% Same Season Course Discount',
            '%s Camp Sibling Discount',
            '%s Course Sibling Discount',
            'Camp Terms',
            'Note',
            'j F Y',
            'Birthday Party',
            'Tournament',
            'Unknown',
            'Single Day(s)',
            'Full Term',
            'Girls Only',
            'Summer',
            'Autumn',
            'Spring',
            'Winter',
            'Winter Courses',
            'Spring/Summer Courses',
            'Easter Camps',
            'Winter Camps',
            'Male',
            'Female',
            'Other',
            'Attendee Gender',
            '%d%% Camp Sibling Discount',
            '%d%% Course Sibling Discount',
            '%d%% Tournament Sibling Discount',
            '%d%% Camp Week 2 Discount',
            '%d%% Camp Week %d+ Discount',
            '%d%% Same Season Course Discount',
            '%d%% Tournament Multiple Days Discount',
            '%d%% Sibling Camp Discount',
            '%d%% Multi-Child Camp Discount',
            '%d%% Sibling Course Discount',
            '%d%% Multi-Child Course Discount',
            '%d%% Sibling Tournament Discount',
            '%d%% Multi-Child Tournament Discount',
            '%d%% Sibling Discount Applied',
            'Coach',
            'Organizer',
            'Manage Players',
            'Medical information: provided (view or update in My Account).',
            'Age at camp start: %d',
            'Age at course start: %d',
            'Birth year: %s',
            'Select Days',
            'Please select at least one day.',
            'Please select an attendee.',
            'Please resolve the error to continue.',
            'Request failed',
            'Booking data is still saving. Please wait a moment, then try Add to cart again.',
            '20% Tournament Sibling Discount',
            '30% Multi-Child Tournament Discount',
            'Select late pick up option (optional)',
            'No Late Pickup',
            'Single Days',
            'No late pick up selected',
            'Full Week (5 days): ',
            'Select at least one day',
            '%d day: ',
            'Invalid selection',
            '%1$s of %2$s',
            'Total Sessions',
            'Holidays (No Session)',
            'Remaining Sessions',
            'Late Pickup Days',
            'Late Pickup Cost',
            'Activity Type',
            'Attendee DOB',
            'Attendee Gender',
            'Camp Start Date',
            'Camp End Date',
            'Camp Times',
            'Canton/Region',
            'Canton / Region',
            'City',
            'Booking Type',
            'Discount Amount',
            'Booking details',
            'Assigned Attendee',
            'Sites InterSoccer',
            'InterSoccer Venues',
            'Medical Conditions',
            'Days Selected',
            'Season',
        ];

        foreach ($strings as $string) {
            icl_register_string('intersoccer-product-variations', $string, $string);
        }

        // Register attribute labels for translation
        $attribute_taxonomies = wc_get_attribute_taxonomies();
        foreach ($attribute_taxonomies as $tax) {
            icl_register_string('intersoccer-product-variations', $tax->attribute_name, $tax->attribute_label);
        }
    }
});

// Include plugin files
$includes = [
    'includes/logger.php',
    'includes/helpers.php', // Load early - provides cached player retrieval
    'includes/language-helpers.php',
    'includes/elementor-widgets.php',
    'includes/woocommerce/attribute-registry.php',
    'includes/woocommerce/attribute-sync.php',
    'includes/woocommerce/attribute-admin.php',
    'includes/woocommerce/order-meta-contract.php',
    'includes/woocommerce/repair-contract.php',
    'includes/woocommerce/advanced-tools-admin.php',
    'includes/woocommerce/order-season-label-repair.php',
    'includes/woocommerce/order-course-date-repair.php',
    'includes/woocommerce/attribute-enforcement.php',
    'includes/woocommerce/attribute-term-language-guard.php',
    'includes/woocommerce/admin-ui.php',
    'includes/woocommerce/wcml-order-screen-guard.php',
    'includes/woocommerce/pm-wpml-sync.php',
    'includes/woocommerce/admin-date-format.php',
    'includes/woocommerce/program-manager.php',
    'includes/woocommerce/product-types.php',
    'includes/woocommerce/product-course.php',
    'includes/woocommerce/product-camp.php',
    'includes/woocommerce/camp-schedule.php',
    'includes/woocommerce/camp-schedule-migrate.php',
    'includes/woocommerce/campaign-offers.php',
    'includes/woocommerce/campaign-offers-admin.php',
    'includes/woocommerce/campaign-checkout-field.php',
    'includes/woocommerce/campaign-leads.php',
    'includes/woocommerce/url-coupon.php',
    'includes/woocommerce/booking-return.php',
    'includes/woocommerce/discounts.php',
    'includes/woocommerce/cart-calculations.php',
    'includes/woocommerce/express-checkout-player-gate.php',
    'includes/woocommerce/time-format.php',
    'includes/woocommerce/checkout-calculations.php',
    'includes/woocommerce/age-group-verification.php',
    'includes/woocommerce/age-restriction-settings.php',
    'includes/woocommerce/girls-only-verification.php',
    'includes/woocommerce/discount-messages.php',
    'includes/admin-product-fields.php',
    'includes/ajax-handlers.php',
    'includes/woocommerce/late-pickup-settings.php',
    'includes/woocommerce/late-pickup.php',
];

foreach ($includes as $file) {
    if (file_exists(INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_DIR . $file)) {
        require_once INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_DIR . $file;
    } else {
        intersoccer_warning('InterSoccer: Failed to include ' . $file . ' - File not found');
    }
}

// Enqueue scripts and styles
add_action('wp_enqueue_scripts', function () {
    $nonce = wp_create_nonce('intersoccer_nonce');

    if (is_product()) {
        $player_assignment_strings = function_exists('intersoccer_get_player_assignment_strings')
            ? intersoccer_get_player_assignment_strings([
                'manage_players_url' => function_exists('intersoccer_pv_manage_players_url') ? intersoccer_pv_manage_players_url() : '',
            ])
            : [];

        wp_enqueue_script(
            'intersoccer-variation-details',
            INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_URL . 'js/variation-details.js',
            ['jquery'],
            '1.4.63', // Bumped for holiday white text color fix
            true
        );

        wp_localize_script(
            'intersoccer-variation-details',
            'intersoccerCheckout',
            [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => $nonce,
                'user_id' => get_current_user_id(),
                'server_time' => current_time('c'),
                'nonce_refresh_url' => admin_url('admin-ajax.php?action=intersoccer_refresh_nonce'),
                'manage_players_url' => function_exists('intersoccer_pv_manage_players_url') ? intersoccer_pv_manage_players_url() : '',
                'productPermalink' => (function_exists('intersoccer_pv_product_permalink') && function_exists('get_queried_object_id')) ? intersoccer_pv_product_permalink((int) get_queried_object_id()) : '',
                'returnCoupon' => function_exists('intersoccer_pv_session_coupon_code') ? intersoccer_pv_session_coupon_code() : '',
                'returnPreselect' => (function_exists('intersoccer_pv_return_preselect_value') && function_exists('get_queried_object_id')) ? intersoccer_pv_return_preselect_value((int) get_queried_object_id()) : '',
                'returnAttributes' => function_exists('intersoccer_pv_return_form_attribute_values') ? intersoccer_pv_return_form_attribute_values() : [],
                'returnCampDays' => (function_exists('intersoccer_pv_is_booking_return_request') && intersoccer_pv_is_booking_return_request() && function_exists('intersoccer_pv_request_camp_days')) ? intersoccer_pv_request_camp_days() : [],
                'i18n' => [
                    'start_date' => __('Start Date', 'intersoccer-product-variations'),
                    'end_date' => __('End Date', 'intersoccer-product-variations'),
                    'total_sessions' => __('Total Sessions', 'intersoccer-product-variations'),
                    'remaining_sessions' => __('Remaining Sessions', 'intersoccer-product-variations'),
                    /* translators: 1: remaining session count, 2: total session count */
                    'remaining_sessions_of_total' => __('%1$s of %2$s', 'intersoccer-product-variations'),
                    'holidays' => __('Holidays', 'intersoccer-product-variations'),
                    'holidays_no_session' => __('Holidays (No Session)', 'intersoccer-product-variations'),
                    'label_value_separator' => _x(':', 'label/value separator', 'intersoccer-product-variations'),
                    'player_assignment' => $player_assignment_strings,
                    'stash_wait_timeout' => __('Booking data is still saving. Please wait a moment, then try Add to cart again.', 'intersoccer-product-variations'),
                ],
            ]
        );
    }

    $on_checkout = function_exists('is_checkout') && is_checkout();
    $on_cart = function_exists('is_cart') && is_cart();
    $on_product = function_exists('is_product') && is_product();
    // Header mini-cart prints the same cart-meta markup on other pages once the cart has items.
    $on_cart_widget = function_exists('WC') && WC()->cart && method_exists(WC()->cart, 'is_empty') && !WC()->cart->is_empty();
    // A non-product page can still render the product form via a Woo shortcode or an Elementor add-to-cart widget.
    $on_embedded_product = false;
    if (!$on_product && function_exists('is_singular') && is_singular() && class_exists('WP_Post')) {
        $embedded_post = get_post();
        if ($embedded_post instanceof WP_Post) {
            $embedded_content = (string) $embedded_post->post_content;
            if ($embedded_content !== '' && function_exists('has_shortcode') && (
                has_shortcode($embedded_content, 'product_page')
                || has_shortcode($embedded_content, 'add_to_cart')
            )) {
                $on_embedded_product = true;
            }
            if (!$on_embedded_product) {
                $elementor_data = get_post_meta($embedded_post->ID, '_elementor_data', true);
                if (is_string($elementor_data) && strpos($elementor_data, 'woocommerce-product-add-to-cart') !== false) {
                    $on_embedded_product = true;
                }
            }
        }
    }
    if ($on_product || $on_cart || $on_checkout || $on_cart_widget || $on_embedded_product) {
        $styles_path = INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_DIR . 'css/styles.css';
        $styles_ver = '1.4.63';
        if (file_exists($styles_path)) {
            $styles_mtime = filemtime($styles_path);
            if ($styles_mtime) {
                $styles_ver = (string) $styles_mtime;
            }
        }
        wp_enqueue_style(
            'intersoccer-styles',
            INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_URL . 'css/styles.css',
            [],
            $styles_ver
        );
    }
    if ($on_product || $on_embedded_product) {
        $return_script = INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_DIR . 'js/booking-return.js';
        $return_ver = file_exists($return_script) ? (string) filemtime($return_script) : '1';
        wp_enqueue_script(
            'intersoccer-booking-return',
            INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_URL . 'js/booking-return.js',
            ['jquery'],
            $return_ver,
            true
        );
    }
    if ($on_checkout || $on_cart) {
        wp_enqueue_script(
            'intersoccer-campaign-checkout',
            INTERSOCCER_PRODUCT_VARIATIONS_PLUGIN_URL . 'js/campaign-checkout.js',
            ['jquery'],
            '2.9.28',
            true
        );
        wp_localize_script('intersoccer-campaign-checkout', 'intersoccerCampaignCheckout', [
            'groupCodes' => function_exists('intersoccer_campaign_group_codes_requiring_field')
                ? intersoccer_campaign_group_codes_requiring_field()
                : [],
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('intersoccer_campaign_joining'),
        ]);
    }
});

// Register activation hook
register_activation_hook(__FILE__, function () {
    intersoccer_info('InterSoccer: Plugin activated');
});

// Register deactivation hook
register_deactivation_hook(__FILE__, function () {
    intersoccer_info('InterSoccer: Plugin deactivated');
});

// AJAX handler for nonce refresh
add_action('wp_ajax_intersoccer_refresh_nonce', 'intersoccer_refresh_nonce');
add_action('wp_ajax_nopriv_intersoccer_refresh_nonce', 'intersoccer_refresh_nonce');
function intersoccer_refresh_nonce() {
    if (ob_get_length()) {
        ob_clean();
    }
    $nonce = wp_create_nonce('intersoccer_nonce');
    wp_send_json_success(['nonce' => $nonce]);
}

// Manage Players endpoint, coach/organizer roles: owned by Player Management plugin

// Increase AJAX variation threshold
add_filter('woocommerce_ajax_variation_threshold', function ($qty, $product) {
    return 500;
}, 10, 2);

// Show variation price
add_filter('woocommerce_show_variation_price', function () {
    return true;
});

// Found Variation Show Start and End dates
add_filter('woocommerce_available_variation', function($data, $product, $variation) {
    $product_type = intersoccer_get_product_type($variation->get_parent_id() ?: $variation->get_id());
    if ($product_type === 'course') {
        $variation_id = $variation->get_id();
        $course_start_date = intersoccer_get_course_meta($variation_id, '_course_start_date', '');
        $start_fields = intersoccer_pv_course_customer_date_fields($course_start_date);
        $data['course_start_date'] = $start_fields['iso'];
        $data['course_start_date_display'] = $start_fields['display'];
        $end_date = get_post_meta($variation_id, '_end_date', true);
        $total_weeks = (int) intersoccer_get_course_meta($variation_id, '_course_total_weeks', 0);
        $holidays = intersoccer_get_course_meta($variation_id, '_course_holiday_dates', []);
        $parent_id = $variation->get_parent_id() ?: $variation_id;

        // Missing or invalid stored end date: calculate from this variation's course day.
        // Do not write the result back onto the variation or any order.
        if (!$end_date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date) || !strtotime($end_date)) {
            $end_date = function_exists('intersoccer_storefront_course_end_date')
                ? intersoccer_storefront_course_end_date($variation_id, $parent_id, $end_date, $course_start_date, $total_weeks, $holidays)
                : '';
            if ($end_date !== '') {
                intersoccer_debug('InterSoccer: Calculated end_date for variation ' . $variation_id . ': ' . $end_date);
            } else {
                intersoccer_warning('InterSoccer: Cannot calculate end_date for variation ' . $variation_id . ': missing start_date or total_weeks');
            }
        }
        $end_fields = intersoccer_pv_course_customer_date_fields($end_date);
        $data['end_date'] = $end_fields['iso'];
        $data['end_date_display'] = $end_fields['display'];

        $holiday_lists = intersoccer_pv_course_holiday_customer_date_lists(is_array($holidays) ? $holidays : []);
        $data['course_holiday_dates'] = $holiday_lists['isos'];
        $data['course_holiday_dates_display'] = $holiday_lists['displays'];
        $data['remaining_sessions'] = calculate_remaining_sessions($variation_id, $total_weeks);
        intersoccer_debug('Variation ' . $variation_id . ' data: start=' . $data['course_start_date'] . ', end=' . $data['end_date'] . ', sessions=' . $data['remaining_sessions']);
    }
    return $data;
}, 10, 3);