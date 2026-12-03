<?php

/**
 * Admin Product Fields
 * Purpose: Adds custom fields for Course metadata in WooCommerce product admin.
 */

defined('ABSPATH') or die('No script kiddies please!');

if (!function_exists('intersoccer_admin_parse_date')) {
    $intersoccer_admin_date_format = __DIR__ . '/woocommerce/admin-date-format.php';
    if (file_exists($intersoccer_admin_date_format)) {
        require_once $intersoccer_admin_date_format;
    }
}

function calculate_course_end_date($variation_id, $start_date, $total_weeks, $holidays, $course_days) {
    if (empty($start_date) || $total_weeks < 1 || empty($course_days)) return ''; // Invalid, log error

    $start = new DateTime($start_date);
    $end = clone $start;
    $sessions_counted = 0;
    $holiday_set = array_flip($holidays);

    while ($sessions_counted < $total_weeks) {
        $end->add(new DateInterval('P1D')); // Day-by-day to check each potential session
        $day_name = $end->format('l');
        if (in_array($day_name, $course_days) && !isset($holiday_set[$end->format('Y-m-d')])) {
            $sessions_counted++;
        }
    }

    return $end->format('Y-m-d'); // Return YYYY-MM-DD
}

// Add custom fields to variation settings
add_action('woocommerce_variation_options_pricing', 'intersoccer_add_course_variation_fields', 10, 3);
function intersoccer_add_course_variation_fields($loop, $variation_data, $variation)
{
    $variation_id = $variation->ID;
    
    $product = wc_get_product($variation_id);
    if (!$product) {
        return;
    }

    // Get variation attributes
    $attributes = $product->get_attributes();

    // Check if pa_activity-type is set to 'course'
    $is_course = false;
    if (isset($attributes['pa_activity-type'])) {
        $term = get_term_by('slug', $attributes['pa_activity-type'], 'pa_activity-type');
        if ($term && $term->slug === 'course') {
            $is_course = true;
        }
    }

    // Fallback: Check parent product attributes
    if (!$is_course) {
        $parent_product = wc_get_product($product->get_parent_id());
        if ($parent_product) {
            $parent_attributes = $parent_product->get_attributes();
            if (isset($parent_attributes['pa_activity-type'])) {
                $term = get_term_by('id', $parent_attributes['pa_activity-type']['options'][0], 'pa_activity-type');
                if ($term && $term->slug === 'course') {
                    $is_course = true;
                }
            }
        }
    }

    if (!$is_course) {
        return;
    }

    $stored_start = get_post_meta($variation_id, '_course_start_date', true);
    woocommerce_wp_text_input([
        'id' => '_course_start_date[' . $loop . ']',
        'label' => __('Course Start Date (DD/MM/YYYY)', 'intersoccer-product-variations'),
        'value' => function_exists('intersoccer_admin_format_date') ? intersoccer_admin_format_date($stored_start) : $stored_start,
        'wrapper_class' => 'form-row form-row-full',
        'class' => 'intersoccer-admin-date',
        'type' => 'text',
        'placeholder' => function_exists('intersoccer_admin_date_placeholder') ? intersoccer_admin_date_placeholder() : 'DD/MM/YYYY',
        'description' => __('Use day/month/year, for example 06/03/2027 for 6 March 2027.', 'intersoccer-product-variations'),
        'desc_tip' => true,
        'custom_attributes' => ['autocomplete' => 'off'],
    ]);

    woocommerce_wp_text_input([
        'id' => '_course_total_weeks[' . $loop . ']',
        'label' => __('Total Sessions', 'intersoccer-player-management'),
        'description' => __('Number of sessions the customer will participate in (holidays will extend the end date)', 'intersoccer-player-management'),
        'desc_tip' => true,
        'value' => get_post_meta($variation_id, '_course_total_weeks', true),
        'wrapper_class' => 'form-row form-row-first',
        'type' => 'number',
        'custom_attributes' => ['min' => 1],
    ]);

    woocommerce_wp_text_input([
        'id' => '_course_weekly_discount[' . $loop . ']',
        'label' => __('Session Rate (CHF per day/session)', 'intersoccer-product-variations'),
        'value' => get_post_meta($variation_id, '_course_weekly_discount', true),
        'wrapper_class' => 'form-row form-row-last',
        'type' => 'number',
        'custom_attributes' => ['step' => '0.01', 'min' => 0],
    ]);

    woocommerce_wp_checkbox([
        'id' => '_course_lock_full_price[' . $loop . ']',
        'label' => __('Charge the full course price (do not reduce the price for a late start)', 'intersoccer-product-variations'),
        'description' => __('When ticked, customers pay the full course price even after the course has started. Session Rate is ignored, and the same-season discount is not applied to this course. Saved on the French and German copies too.', 'intersoccer-product-variations'),
        'desc_tip' => true,
        'value' => (function_exists('intersoccer_course_price_is_locked') ? intersoccer_course_price_is_locked($variation_id) : get_post_meta($variation_id, '_course_lock_full_price', true) === 'yes') ? 'yes' : 'no',
        'cbvalue' => 'yes',
        'wrapper_class' => 'form-row form-row-full',
    ]);

    echo '<p class="form-row form-row-full intersoccer-lock-full-price-warning" style="margin: 0 0 12px; padding: 8px 10px; border-left: 4px solid #dba617; background: #fcf9e8;">';
    echo esc_html__('Warning: when this is ticked, the course ignores late-start price reductions and does not get the same-season discount. A course with 0 sessions left is still charged in full.', 'intersoccer-product-variations');
    echo '</p>';

    // Holiday dates repeater
    $holiday_dates = get_post_meta($variation_id, '_course_holiday_dates', true) ?: [];
    ?>
    <div class="form-row form-row-full">
        <label><?php esc_html_e('Holiday/Skip Dates (DD/MM/YYYY)', 'intersoccer-product-variations'); ?></label>
        <div id="intersoccer-holiday-dates-container-<?php echo esc_attr($loop); ?>">
            <?php foreach ($holiday_dates as $index => $date) : ?>
                <div class="intersoccer-holiday-row" style="margin-bottom: 10px;">
                    <input type="text" class="intersoccer-admin-date" name="intersoccer_holiday_dates[<?php echo esc_attr($loop); ?>][<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr(function_exists('intersoccer_admin_format_date') ? intersoccer_admin_format_date($date) : $date); ?>" placeholder="<?php echo esc_attr(function_exists('intersoccer_admin_date_placeholder') ? intersoccer_admin_date_placeholder() : 'DD/MM/YYYY'); ?>" autocomplete="off" style="margin-right: 10px;">
                    <button type="button" class="button intersoccer-remove-holiday" data-variation-loop="<?php echo esc_attr($loop); ?>"><?php esc_html_e('Remove', 'intersoccer-product-variations'); ?></button>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="button intersoccer-add-holiday" data-variation-loop="<?php echo esc_attr($loop); ?>"><?php esc_html_e('Add Holiday Date', 'intersoccer-product-variations'); ?></button>
        <input type="hidden" name="intersoccer_holiday_dates_present[<?php echo esc_attr($loop); ?>]" value="1" />
    </div>
    <script>
        jQuery(document).ready(function($) {
            // Initialize holiday index per variation
            var holidayIndices = {};
            holidayIndices[<?php echo esc_js($loop); ?>] = <?php echo count($holiday_dates); ?>;

            // Add holiday date for specific variation
            $('.intersoccer-add-holiday[data-variation-loop="<?php echo esc_js($loop); ?>"]').on('click', function() {
                var loop = $(this).data('variation-loop');
                var index = holidayIndices[loop] || 0;
                $('#intersoccer-holiday-dates-container-' + loop).append(`
                    <div class="intersoccer-holiday-row" style="margin-bottom: 10px;">
                        <input type="text" class="intersoccer-admin-date" name="intersoccer_holiday_dates[${loop}][${index}]" placeholder="DD/MM/YYYY" autocomplete="off" style="margin-right: 10px;">
                        <button type="button" class="button intersoccer-remove-holiday" data-variation-loop="${loop}"><?php esc_html_e('Remove', 'intersoccer-product-variations'); ?></button>
                    </div>
                `);
                holidayIndices[loop] = index + 1;
                if (window.InterSoccerAdminDate && typeof window.InterSoccerAdminDate.initInputs === 'function') {
                    window.InterSoccerAdminDate.initInputs('#intersoccer-holiday-dates-container-' + loop);
                }
            });

            // Remove holiday date for specific variation
            $(document).on('click', '.intersoccer-remove-holiday[data-variation-loop="<?php echo esc_js($loop); ?>"]', function() {
                $(this).closest('.intersoccer-holiday-row').remove();
            });
        });
    </script>
    <?php
}


/**
 * Course end date for one variation.
 * Reads attribute_pa_course-day on the variation and counts the start date as a session.
 * Does not update orders.
 *
 * @param int    $variation_id
 * @param int    $parent_id
 * @param string $start_date
 * @param int    $total_weeks
 * @param array  $holiday_dates
 * @return string Y-m-d, or empty when the date cannot be calculated.
 */
function intersoccer_validated_course_start_date($start_date) {
    if (function_exists('intersoccer_admin_parse_date')) {
        return intersoccer_admin_parse_date($start_date);
    }
    if (!is_string($start_date)) {
        return '';
    }
    $start_date = trim($start_date);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) && strtotime($start_date)) {
        return $start_date;
    }
    return '';
}

function intersoccer_end_date_for_course_variation($variation_id, $parent_id, $start_date, $total_weeks, $holiday_dates) {
    if (!class_exists('InterSoccer_Course_Schedule_Calculator') || !class_exists('InterSoccer_Course_Context')) {
        return '';
    }
    if (!is_array($holiday_dates)) {
        $holiday_dates = [];
    }
    $start_date = intersoccer_validated_course_start_date($start_date);
    if ($start_date === '') {
        return '';
    }
    $context = new InterSoccer_Course_Context(
        (int) $parent_id,
        (int) $variation_id,
        (int) $variation_id,
        0.0,
        max(0, (int) $total_weeks),
        0.0,
        $start_date,
        array_values($holiday_dates)
    );
    $end_date = (new InterSoccer_Course_Schedule_Calculator())->calculate_end_date($context);
    return $end_date ? (string) $end_date : '';
}

/**
 * Keep a previously stored end date when the calculator cannot produce one.
 * Does not rewrite orders.
 *
 * @param int    $variation_id
 * @param string $calculated
 * @return string
 */
function intersoccer_course_end_date_to_store($variation_id, $calculated) {
    if (is_string($calculated) && $calculated !== '') {
        return $calculated;
    }
    $existing = get_post_meta($variation_id, '_end_date', true);
    if (function_exists('intersoccer_warning')) {
        intersoccer_warning('Course end date could not be calculated for variation ' . (int) $variation_id . '. Keeping the existing end date.');
    }
    return is_string($existing) ? $existing : '';
}

/**
 * Storefront end date when the saved value is missing or not a real date.
 * Uses this variation's course day. Does not write variation meta or orders.
 *
 * @param int          $variation_id
 * @param int          $parent_id
 * @param mixed        $stored_end
 * @param mixed        $start_date
 * @param int          $total_weeks
 * @param mixed        $holidays
 * @return string Y-m-d, or empty when it cannot be calculated.
 */
function intersoccer_storefront_course_end_date($variation_id, $parent_id, $stored_end, $start_date, $total_weeks, $holidays) {
    if (is_string($stored_end) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $stored_end) && strtotime($stored_end)) {
        return $stored_end;
    }
    if (!function_exists('intersoccer_end_date_for_course_variation')) {
        return '';
    }
    if (!is_array($holidays)) {
        $holidays = [];
    }
    return intersoccer_end_date_for_course_variation(
        (int) $variation_id,
        (int) $parent_id,
        is_string($start_date) ? $start_date : '',
        (int) $total_weeks,
        $holidays
    );
}

/**
 * Sessions from the start date through the end date, using the variation course day.
 *
 * @param int    $variation_id
 * @param int    $parent_id
 * @param string $start_date
 * @param array  $holiday_dates
 * @param string $end_date
 * @return int|null Null when the span cannot be counted.
 */
function intersoccer_count_course_sessions_through($variation_id, $parent_id, $start_date, $holiday_dates, $end_date) {
    if (!class_exists('InterSoccer_Course_Schedule_Calculator') || !class_exists('InterSoccer_Course_Context')) {
        return null;
    }
    if (!is_array($holiday_dates)) {
        $holiday_dates = [];
    }
    $start_date = intersoccer_validated_course_start_date($start_date);
    $end_date = intersoccer_validated_course_start_date($end_date);
    if ($start_date === '' || $end_date === '') {
        return null;
    }
    $context = new InterSoccer_Course_Context(
        (int) $parent_id,
        (int) $variation_id,
        (int) $variation_id,
        0.0,
        1,
        0.0,
        $start_date,
        array_values($holiday_dates)
    );
    $course_day = (new InterSoccer_Course_Schedule_Calculator())->get_course_day($context);
    if (!$course_day) {
        return null;
    }
    $holiday_set = array_flip($holiday_dates);
    try {
        $current = new DateTime($start_date);
        $end = new DateTime($end_date);
    } catch (Exception $e) {
        return null;
    }
    if ($end < $current) {
        return 0;
    }
    $sessions = 0;
    $guard = 0;
    while ($current <= $end && $guard < 4000) {
        $day = $current->format('Y-m-d');
        if ((int) $current->format('N') === (int) $course_day && !isset($holiday_set[$day])) {
            $sessions++;
        }
        $current->add(new DateInterval('P1D'));
        $guard++;
    }
    return $sessions;
}


function intersoccer_course_holiday_section_was_posted($loop) {
    $loop = (int) $loop;
    if (isset($_POST["intersoccer_holiday_dates"][$loop]) && is_array($_POST["intersoccer_holiday_dates"][$loop])) {
        return true;
    }
    return isset($_POST["intersoccer_holiday_dates_present"])
        && is_array($_POST["intersoccer_holiday_dates_present"])
        && isset($_POST["intersoccer_holiday_dates_present"][$loop]);
}

function intersoccer_course_holiday_previous_for_index($stored_dates, $index) {
    if (!is_array($stored_dates)) {
        return '';
    }
    if (!array_key_exists($index, $stored_dates) && is_numeric($index)) {
        $index = (int) $index;
    }
    if (!array_key_exists($index, $stored_dates)) {
        return '';
    }
    $raw = $stored_dates[$index];
    if (function_exists('intersoccer_admin_parse_date')) {
        return intersoccer_admin_parse_date($raw);
    }
    $raw = is_string($raw) ? trim($raw) : '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) && strtotime($raw)) {
        return $raw;
    }
    return '';
}

function intersoccer_parse_posted_course_holiday_dates($loop, $stored_dates = []) {
    $loop = (int) $loop;
    $holiday_dates = [];
    $stored_dates = is_array($stored_dates) ? array_values($stored_dates) : [];
    if (!isset($_POST["intersoccer_holiday_dates"][$loop]) || !is_array($_POST["intersoccer_holiday_dates"][$loop])) {
        return $holiday_dates;
    }
    foreach ($_POST["intersoccer_holiday_dates"][$loop] as $index => $date) {
        $sanitized_date = sanitize_text_field($date);
        if (function_exists('intersoccer_admin_parse_date_result')) {
            $parsed = intersoccer_admin_parse_date_result($sanitized_date);
            if ($parsed['ok']) {
                $holiday_dates[] = $parsed['ymd'];
            } elseif ($parsed['invalid']) {
                if (function_exists('intersoccer_admin_date_flag_error')) {
                    intersoccer_admin_date_flag_error(sprintf(
                        /* translators: %s is the date the admin typed. */
                        __('Holiday date "%s" is not a valid day/month/year date. Use DD/MM/YYYY (for example 06/03/2027 for 6 March). That date was not saved.', 'intersoccer-product-variations'),
                        $parsed['input']
                    ));
                }
                $previous = intersoccer_course_holiday_previous_for_index($stored_dates, $index);
                if ($previous !== '') {
                    $holiday_dates[] = $previous;
                }
            }
            continue;
        }
        if (preg_match("/^\d{4}-\d{2}-\d{2}$/", $sanitized_date) && strtotime($sanitized_date)) {
            $holiday_dates[] = $sanitized_date;
        } elseif ($sanitized_date !== '') {
            $previous = intersoccer_course_holiday_previous_for_index($stored_dates, $index);
            if ($previous !== '') {
                $holiday_dates[] = $previous;
            }
        }
    }
    return array_values(array_unique($holiday_dates));
}

function intersoccer_save_course_holiday_dates($variation_id, $loop) {
    $variation_id = (int) $variation_id;
    $stored = get_post_meta($variation_id, "_course_holiday_dates", true);
    $stored = is_array($stored) ? array_values($stored) : [];
    if (!intersoccer_course_holiday_section_was_posted($loop)) {
        return $stored;
    }
    $holiday_dates = intersoccer_parse_posted_course_holiday_dates($loop, $stored);
    update_post_meta($variation_id, "_course_holiday_dates", $holiday_dates);
    return $holiday_dates;
}

// Save custom fields
add_action('woocommerce_save_product_variation', 'intersoccer_save_course_variation_fields', 10, 2);
function intersoccer_save_course_variation_fields($variation_id, $loop)
{
    $product = wc_get_product($variation_id);
    if (!$product) {
        return;
    }

    $attributes = $product->get_attributes();
    $is_course = false;
    if (isset($attributes['pa_activity-type'])) {
        $term = get_term_by('slug', $attributes['pa_activity-type'], 'pa_activity-type');
        if ($term && $term->slug === 'course') {
            $is_course = true;
        }
    }

    if (!$is_course) {
        $parent_product = wc_get_product($product->get_parent_id());
        if ($parent_product) {
            $parent_attributes = $parent_product->get_attributes();
            if (isset($parent_attributes['pa_activity-type'])) {
                $term = get_term_by('id', $parent_attributes['pa_activity-type']['options'][0], 'pa_activity-type');
                if ($term && $term->slug === 'course') {
                    $is_course = true;
                }
            }
        }
    }

    if (!$is_course) {
        return;
    }

    $start_date = intersoccer_validated_course_start_date((string) get_post_meta($variation_id, '_course_start_date', true));
    if (isset($_POST['_course_start_date'][$loop])) {
        $posted_raw = sanitize_text_field($_POST['_course_start_date'][$loop]);
        if (function_exists('intersoccer_admin_parse_date_result')) {
            $posted = intersoccer_admin_parse_date_result($posted_raw);
            if ($posted['ok']) {
                $start_date = $posted['ymd'];
                update_post_meta($variation_id, '_course_start_date', $start_date);
            } elseif ($posted['invalid'] && function_exists('intersoccer_admin_date_flag_error')) {
                intersoccer_admin_date_flag_error(sprintf(
                    /* translators: %s is the date the admin typed. */
                    __('Course start date "%s" is not a valid day/month/year date. Use DD/MM/YYYY (for example 06/03/2027 for 6 March). The saved start date was not changed.', 'intersoccer-product-variations'),
                    $posted['input']
                ));
            }
        } else {
            $posted_start = intersoccer_validated_course_start_date($posted_raw);
            if ($posted_start !== '') {
                $start_date = $posted_start;
                update_post_meta($variation_id, '_course_start_date', $start_date);
            }
        }
    }

    if (isset($_POST['_course_total_weeks'][$loop])) {
        $total_weeks = absint($_POST['_course_total_weeks'][$loop]);
        update_post_meta($variation_id, '_course_total_weeks', $total_weeks);
    }

    if (isset($_POST['_course_weekly_discount'][$loop])) {
        $weekly_discount = floatval($_POST['_course_weekly_discount'][$loop]);                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            update_post_meta($variation_id, '_course_weekly_discount', $weekly_discount);
    }

    // The variation form always posts a checkbox state: ticked sends 'yes', unticked sends nothing.
    // Only write when the field was on the form (the course section posts the weeks field with it),
    // so API or quick-edit saves that omit the whole course block leave the flag alone.
    if (isset($_POST['_course_total_weeks'][$loop]) || isset($_POST['_course_start_date'][$loop])) {
        $lock_posted = isset($_POST['_course_lock_full_price'][$loop]) && $_POST['_course_lock_full_price'][$loop] === 'yes';
        update_post_meta($variation_id, '_course_lock_full_price', $lock_posted ? 'yes' : 'no');
    }

    // A hidden present flag, or a posted holiday_dates array, is an explicit update.
    // Saves that omit both leave the stored holiday dates in place.
    $holiday_dates = intersoccer_save_course_holiday_dates($variation_id, $loop);

    // Use this variation's course day and include the start date. Parent day terms and
    // calculate_course_end_date() skip the start day and can pick the wrong weekday.
    $parent_id = (int) wp_get_post_parent_id($variation_id);
    $start_for_end = intersoccer_validated_course_start_date(isset($start_date) ? $start_date : '');
    $weeks_for_end = isset($total_weeks) ? (int) $total_weeks : (int) get_post_meta($variation_id, '_course_total_weeks', true);
    $calculated_end = intersoccer_end_date_for_course_variation($variation_id, $parent_id, $start_for_end, $weeks_for_end, $holiday_dates);
    $end_date = intersoccer_course_end_date_to_store($variation_id, $calculated_end);
    if ($calculated_end !== '' && $weeks_for_end > 0) {
        $sessions_covered = intersoccer_count_course_sessions_through($variation_id, $parent_id, $start_for_end, $holiday_dates, $calculated_end);
        if ($sessions_covered !== null && $sessions_covered < $weeks_for_end && function_exists('intersoccer_warning')) {
            intersoccer_warning('Course end date for variation ' . (int) $variation_id . ' covers ' . $sessions_covered . ' of ' . $weeks_for_end . ' sessions. The schedule search stopped before every session was counted.');
        }
    }
    update_post_meta($variation_id, '_end_date', $end_date);

    // IMPORTANT: We do NOT automatically set the Regular Price here
    // The Regular Price is a static price manually set by the admin
    // The session rate is ONLY used for frontend calculation after the course starts
    // Clear variation and parent price transients so a first-time lock tick is visible
    if (function_exists('intersoccer_clear_course_variation_price_transients')) {
        intersoccer_clear_course_variation_price_transients($variation_id);
    } else {
        wc_delete_product_transients($variation_id);
        $parent_id = (int) wp_get_post_parent_id($variation_id);
        if ($parent_id) {
            wc_delete_product_transients($parent_id);
        }
    }

    // Sync course metadata to WPML translations
    intersoccer_sync_course_metadata_to_translations($variation_id, $start_date, $total_weeks, $holiday_dates, $weekly_discount, $end_date);
}

/**
 * Weekday number for a course-day attribute value.
 *
 * Uses intersoccer_camp_day_number(), which reads intersoccer_weekday_slug_map()
 * (monday/lundi/montag, mercredi, dienstag, and the same extra slugs as the
 * schedule calculator). Unknown or empty values return 0.
 *
 * @param mixed $course_day
 * @return int 1 (Monday) through 7 (Sunday), or 0.
 */
function intersoccer_course_schedule_day_number($course_day) {
    if (is_array($course_day)) {
        $course_day = reset($course_day);
    }
    if (!is_scalar($course_day)) {
        return 0;
    }
    if (function_exists('intersoccer_camp_day_number')) {
        return (int) intersoccer_camp_day_number($course_day);
    }
    if (!function_exists('intersoccer_weekday_slug_map')) {
        return 0;
    }
    $key = strtolower(trim((string) $course_day));
    if ($key === '') {
        return 0;
    }
    $map = intersoccer_weekday_slug_map();
    return isset($map[$key]) ? (int) $map[$key] : 0;
}

/**
 * @param mixed $value
 * @return string Y-m-d, or empty when the value is missing or not a real date.
 */
function intersoccer_course_schedule_ymd($value) {
    if (!is_string($value) && !is_numeric($value)) {
        return '';
    }
    $value = trim((string) $value);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
        return '';
    }
    if (!checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return '';
    }
    return $value;
}

/**
 * @param string $ymd Validated Y-m-d.
 * @return int
 */
function intersoccer_course_schedule_iso_weekday($ymd) {
    $dt = DateTime::createFromFormat('!Y-m-d', $ymd);
    if (!$dt instanceof DateTime || $dt->format('Y-m-d') !== $ymd) {
        return 0;
    }
    $errors = DateTime::getLastErrors();
    if (is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
        return 0;
    }
    return (int) $dt->format('N');
}

/**
 * @param string $ymd
 * @return string DD/MM/YYYY, or empty.
 */
function intersoccer_course_schedule_display_date($ymd) {
    if (function_exists('intersoccer_admin_format_date')) {
        $shown = intersoccer_admin_format_date($ymd);
        if (is_string($shown) && $shown !== '') {
            return $shown;
        }
    }
    $dt = DateTime::createFromFormat('!Y-m-d', $ymd);
    return ($dt instanceof DateTime) ? $dt->format('d/m/Y') : '';
}

/**
 * English weekday name, passed through gettext so FR/DE catalogs can translate it.
 *
 * @param int $day_number
 * @return string
 */
function intersoccer_course_schedule_weekday_label($day_number) {
    $day_number = (int) $day_number;
    $english = '';
    if (function_exists('intersoccer_canonical_weekday_labels')) {
        $labels = intersoccer_canonical_weekday_labels();
        if (isset($labels[$day_number])) {
            $english = (string) $labels[$day_number];
        }
    }
    if ($english === '' && function_exists('intersoccer_weekday_slug_map')) {
        foreach (intersoccer_weekday_slug_map() as $slug => $number) {
            if ((int) $number === $day_number) {
                $english = ucfirst((string) $slug);
                break;
            }
        }
    }
    if ($english === '') {
        return '';
    }
    $label = __($english, 'intersoccer-product-variations');
    $locale = '';
    if (function_exists('determine_locale')) {
        $locale = (string) determine_locale();
    } elseif (function_exists('get_locale')) {
        $locale = (string) get_locale();
    }
    $locale = strtolower(str_replace('-', '_', $locale));
    if ($label !== '' && strncmp($locale, 'fr', 2) === 0) {
        $label = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
    }
    return $label;
}

/**
 * Non-blocking schedule warnings for one course variation.
 *
 * The range end is the stored _end_date (what the save handler just wrote).
 * preview_end_date() is not used: it can disagree when the save keeps a previous
 * end date because a new one could not be calculated. This function does not
 * read or write posts, terms, or end dates.
 *
 * Holidays are the stored _course_holiday_dates list of Y-m-d strings.
 * Empty, unparseable, or unknown-day inputs produce no warning.
 *
 * @param string $variation_label Variation id or label.
 * @param mixed  $course_day      attribute_pa_course-day slug or name.
 * @param mixed  $start_date      Stored _course_start_date.
 * @param mixed  $end_date        Stored _end_date.
 * @param mixed  $holidays        Stored holiday list.
 * @return array<int,string> Zero or one warning.
 */
function intersoccer_course_schedule_warnings($variation_label, $course_day, $start_date, $end_date, $holidays) {
    $label = trim((string) $variation_label);
    $day_number = intersoccer_course_schedule_day_number($course_day);
    $weekday = ($day_number >= 1 && $day_number <= 7) ? intersoccer_course_schedule_weekday_label($day_number) : '';
    if ($label === '' || $weekday === '') {
        return [];
    }

    $start = intersoccer_course_schedule_ymd($start_date);
    $end = intersoccer_course_schedule_ymd($end_date);
    $start_shown = $start !== '' ? intersoccer_course_schedule_display_date($start) : '';
    $end_shown = $end !== '' ? intersoccer_course_schedule_display_date($end) : '';
    $range_known = $start_shown !== '' && $end_shown !== '' && $start <= $end;
    $start_bad = $start_shown !== '' && intersoccer_course_schedule_iso_weekday($start) !== $day_number;

    $bad_holidays = [];
    if (is_array($holidays)) {
        foreach ($holidays as $holiday) {
            if (!is_string($holiday) && !is_numeric($holiday)) {
                continue;
            }
            $ymd = intersoccer_course_schedule_ymd($holiday);
            if ($ymd === '') {
                continue;
            }
            $outside = $range_known && ($ymd < $start || $ymd > $end);
            $wrong_day = intersoccer_course_schedule_iso_weekday($ymd) !== $day_number;
            if (!$outside && !$wrong_day) {
                continue;
            }
            $shown = intersoccer_course_schedule_display_date($ymd);
            if ($shown !== '' && !in_array($shown, $bad_holidays, true)) {
                $bad_holidays[] = $shown;
            }
        }
    }

    $chunks = [];
    if ($start_bad) {
        $chunks[] = sprintf(
            /* translators: 1: start date DD/MM/YYYY, 2: weekday name */
            __('The start date %1$s does not fall on a %2$s', 'intersoccer-product-variations'),
            $start_shown,
            $weekday
        );
    }
    if ($bad_holidays !== []) {
        $list = implode(', ', $bad_holidays);
        if ($range_known) {
            $chunks[] = sprintf(
                /* translators: 1: weekday name, 2: start date DD/MM/YYYY, 3: end date DD/MM/YYYY, 4: holiday dates */
                __('These holiday dates do not fall on a %1$s or fall outside %2$s to %3$s: %4$s', 'intersoccer-product-variations'),
                $weekday,
                $start_shown,
                $end_shown,
                $list
            );
        } else {
            $chunks[] = sprintf(
                /* translators: 1: weekday name, 2: holiday dates */
                __('These holiday dates do not fall on a %1$s: %2$s', 'intersoccer-product-variations'),
                $weekday,
                $list
            );
        }
    }
    if ($chunks === []) {
        return [];
    }

    return [sprintf(
        /* translators: 1: variation id or label, 2: what is wrong with the schedule */
        __('Course variation %1$s: %2$s.', 'intersoccer-product-variations'),
        $label,
        implode('. ', $chunks)
    )];
}

/**
 * Warnings for one variation from the meta already stored. Reads only.
 *
 * The course day and dates decide. Activity type is not checked, so a camp
 * with no course day and no start date stays quiet.
 *
 * @param int $variation_id
 * @return array<int,string>
 */
function intersoccer_stored_course_schedule_warning_messages($variation_id) {
    $variation_id = (int) $variation_id;
    if ($variation_id <= 0 || !function_exists('get_post_meta')) {
        return [];
    }
    return intersoccer_course_schedule_warnings(
        (string) $variation_id,
        get_post_meta($variation_id, 'attribute_pa_course-day', true),
        get_post_meta($variation_id, '_course_start_date', true),
        get_post_meta($variation_id, '_end_date', true),
        get_post_meta($variation_id, '_course_holiday_dates', true)
    );
}

/**
 * Queue a warning after a course variation save. Does not change the save result.
 *
 * @param int $variation_id
 * @param int $loop
 * @return void
 */
function intersoccer_flag_course_schedule_warnings($variation_id, $loop) {
    unset($loop);
    $messages = intersoccer_stored_course_schedule_warning_messages($variation_id);
    if ($messages === []) {
        return;
    }
    if (!isset($GLOBALS['intersoccer_course_schedule_warnings']) || !is_array($GLOBALS['intersoccer_course_schedule_warnings'])) {
        $GLOBALS['intersoccer_course_schedule_warnings'] = [];
    }
    foreach ($messages as $message) {
        $GLOBALS['intersoccer_course_schedule_warnings'][] = $message;
    }
}
add_action('woocommerce_save_product_variation', 'intersoccer_flag_course_schedule_warnings', 20, 2);

/**
 * @return array<int,string>
 */
function intersoccer_take_course_schedule_warnings() {
    $messages = $GLOBALS['intersoccer_course_schedule_warnings'] ?? [];
    $GLOBALS['intersoccer_course_schedule_warnings'] = [];
    if (!is_array($messages)) {
        return [];
    }
    $out = [];
    foreach ($messages as $message) {
        if (is_string($message) && $message !== '') {
            $out[] = $message;
        }
    }
    return $out;
}

/**
 * Variation saves from the product editor are admin-ajax
 * (WC_AJAX::save_variations). That response is inserted above the variation
 * list. WooCommerce prints WC_Admin_Meta_Boxes errors as div.error and, on
 * shutdown, stores them in the woocommerce_meta_box_errors option. This
 * warning is a notice-warning in the AJAX body instead, so the save is not
 * reported as failed and nothing is written.
 *
 * @param int $product_id
 * @return void
 */
function intersoccer_echo_course_schedule_warnings($product_id) {
    unset($product_id);
    if (function_exists('wp_doing_ajax') && !wp_doing_ajax()) {
        return;
    }
    intersoccer_echo_course_schedule_warning_markup(
        intersoccer_take_course_schedule_warnings(),
        'intersoccer-course-schedule-warning'
    );
}
add_action('woocommerce_ajax_save_product_variations', 'intersoccer_echo_course_schedule_warnings');

/**
 * Same notice markup as the variation AJAX save, with its own element id so a
 * page-load notice and the AJAX notice are not the same node.
 *
 * @param array<int,string> $messages
 * @param string            $element_id
 * @return void
 */
function intersoccer_echo_course_schedule_warning_markup(array $messages, $element_id) {
    if ($messages === [] || (string) $element_id === '') {
        return;
    }
    echo '<div class="notice notice-warning" id="' . esc_attr((string) $element_id) . '">';
    foreach ($messages as $message) {
        if (!is_string($message) || $message === '') {
            continue;
        }
        echo '<p>' . esc_html($message) . '</p>';
    }
    echo '</div>';
}

/**
 * Read-only warning on the product edit screen, from stored variation meta.
 *
 * Shown on page load (including after Update) for a user who can edit that
 * product. No query argument, transient, option, or other write. One
 * update_meta_cache() call fills the in-memory post meta cache for the
 * child variations. At most ten variations that have a warning are listed.
 *
 * @return void
 */
function intersoccer_admin_notice_stored_course_schedule_warnings() {
    if (!function_exists('get_current_screen')) {
        return;
    }
    $screen = get_current_screen();
    if (!is_object($screen)) {
        return;
    }
    $base = isset($screen->base) ? (string) $screen->base : '';
    $post_type = isset($screen->post_type) ? (string) $screen->post_type : '';
    if ($base !== 'post' || $post_type !== 'product') {
        return;
    }

    $product_id = 0;
    global $post;
    if (is_object($post) && isset($post->ID)) {
        $product_id = (int) $post->ID;
    }
    if ($product_id <= 0 && function_exists('get_the_ID')) {
        $product_id = (int) get_the_ID();
    }
    if ($product_id <= 0) {
        return;
    }
    if (!function_exists('current_user_can') || !current_user_can('edit_post', $product_id)) {
        return;
    }
    if (!function_exists('wc_get_product')) {
        return;
    }
    $product = wc_get_product($product_id);
    if (!is_object($product) || !method_exists($product, 'is_type') || !$product->is_type('variable')) {
        return;
    }
    if (!method_exists($product, 'get_children')) {
        return;
    }
    $children = $product->get_children();
    if (!is_array($children) || $children === []) {
        return;
    }
    if (function_exists('update_meta_cache')) {
        update_meta_cache('post', $children);
    }

    $warning_limit = 10;
    $messages = [];
    $warning_count = 0;
    foreach ($children as $child_id) {
        $child_messages = intersoccer_stored_course_schedule_warning_messages($child_id);
        if ($child_messages === []) {
            continue;
        }
        $warning_count++;
        if ($warning_count > $warning_limit) {
            continue;
        }
        foreach ($child_messages as $message) {
            $messages[] = $message;
        }
    }
    $more = $warning_count - $warning_limit;
    if ($more > 0) {
        $messages[] = sprintf(
            /* translators: %d: number of additional variations with a schedule warning. */
            _n(
                'and %d more variation with a schedule warning.',
                'and %d more variations with schedule warnings.',
                $more,
                'intersoccer-product-variations'
            ),
            $more
        );
    }
    intersoccer_echo_course_schedule_warning_markup(
        $messages,
        'intersoccer-stored-course-schedule-warning'
    );
}
add_action('admin_notices', 'intersoccer_admin_notice_stored_course_schedule_warnings');

/**
 * Add Late Pick Up option to camp variation options
 * Using woocommerce_product_after_variable_attributes to place it after the main variation fields
 */
add_action('woocommerce_product_after_variable_attributes', 'intersoccer_add_camp_variation_fields_after_attributes', 20, 3);
function intersoccer_add_camp_variation_fields_after_attributes($loop, $variation_data, $variation) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('Admin: intersoccer_add_camp_variation_fields_after_attributes called for loop ' . $loop . ', variation ID ' . $variation->ID);
    }
    intersoccer_add_camp_late_pickup_field($variation->ID, $loop);
}

function intersoccer_add_camp_late_pickup_field($variation_id, $loop) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('Admin: Checking camp late pickup field for variation ' . $variation_id . ', loop ' . $loop);
    }

    $product = wc_get_product($variation_id);
    if (!$product) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_warning('Admin: Invalid product for variation ' . $variation_id);
        }
        return;
    }

    // Check if this is a camp variation
    $parent_product = wc_get_product($product->get_parent_id());
    if (!$parent_product) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_warning('Admin: No parent product found for variation ' . $variation_id);
        }
        return;
    }

    if (defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('Admin: Parent product ID: ' . $parent_product->get_id());
    }
    $is_camp = intersoccer_is_camp($parent_product->get_id());
    if (defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('Admin: Is parent product a camp? ' . ($is_camp ? 'true' : 'false'));
    }

    if (!$is_camp) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_debug('Admin: Parent product is not a camp, skipping late pickup field');
        }
        return;
    }

    if (defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('Admin: Adding late pickup field for camp variation ' . $variation_id);
    }

    echo '<div style="margin: 10px 0; padding: 10px; background: #f9f9f9; border: 1px solid #ddd;">';
    echo '<p style="margin: 0 0 5px 0; font-weight: bold;">' . __('Late Pick Up Options', 'intersoccer-product-variations') . '</p>';
    
    // Get the raw value directly from database to avoid any caching
    global $wpdb;
    $db_value = $wpdb->get_var($wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_intersoccer_enable_late_pickup' LIMIT 1",
        $variation_id
    ));
    
    $saved_value = get_post_meta($variation_id, '_intersoccer_enable_late_pickup', true);

    $parent_id = (int) $parent_product->get_id();
    $age_label = function_exists('intersoccer_get_variation_age_group_label')
        ? (string) intersoccer_get_variation_age_group_label($parent_id, $variation_id)
        : '';
    $age_slug = function_exists('intersoccer_get_variation_age_group_slug')
        ? (string) intersoccer_get_variation_age_group_slug($variation_id)
        : '';
    $is_half_day = function_exists('intersoccer_is_half_day_age_group')
        ? intersoccer_is_half_day_age_group($age_label, $age_slug)
        : false;
    
    // Disabled by default for new variations (empty meta), respect saved setting
    // Only check if explicitly set to 'yes' (half-day variations cannot enable late pickup)
    if ($is_half_day) {
        $checked = '';
    } elseif ($saved_value === 'yes') {
        $checked = 'checked';
    } else {
        // Default to unchecked (disabled) for new variations or when set to 'no'
        $checked = '';
    }
    
    if (defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('Admin: Late pickup field for variation ' . $variation_id . ': DB value="' . ($db_value ?: 'NULL') . '", get_post_meta="' . $saved_value . '", checked="' . $checked . '", loop=' . $loop);
    }
    
    // Sentinel: WooCommerce only POSTs loaded variation rows; without this, bulk saves wipe meta on unloaded rows.
    echo '<input type="hidden" name="_intersoccer_late_pickup_fields_present[' . esc_attr((string) $loop) . ']" value="1" />';

    echo '<p class="form-field _intersoccer_enable_late_pickup_field" style="margin: 5px 0;">';
    if ($is_half_day) {
        echo '<span class="description" style="display: block; margin-bottom: 5px; color: #666;">' . esc_html__('Late pick up is available for full-day camps only.', 'intersoccer-product-variations') . '</span>';
        echo '<input type="hidden" name="_intersoccer_enable_late_pickup[' . esc_attr((string) $loop) . ']" value="no" />';
    } else {
        echo '<label for="_intersoccer_enable_late_pickup_' . $loop . '" style="display: inline-block; margin-right: 10px;">' . __('Enable Late Pick Up', 'intersoccer-product-variations') . '</label>';
        echo '<input type="checkbox" class="checkbox" name="_intersoccer_enable_late_pickup[' . $loop . ']" id="_intersoccer_enable_late_pickup_' . $loop . '" value="yes" ' . $checked . ' />';
        echo '<span class="description" style="display: block; margin-top: 5px; color: #666;">' . __('Allow customers to add late pick up options for this camp variation.', 'intersoccer-product-variations') . '</span>';
    }
    
    // Debug info (visible in admin)
    if (defined('WP_DEBUG') && WP_DEBUG) {
        echo '<span style="display: block; margin-top: 5px; color: #999; font-size: 11px; font-family: monospace;">';
        echo 'DEBUG: Variation ' . $variation_id . ' | Loop: ' . $loop . ' | DB: ' . esc_html($db_value ?: 'NULL') . ' | Checked: ' . ($checked ? 'YES' : 'NO');
        echo '</span>';
    }
    echo '</p>';
    
    // Check if this is a single-day booking type to show "Available Camp Days"
    $booking_type = get_post_meta($variation_id, 'attribute_pa_booking-type', true);
    $is_single_day = function_exists('intersoccer_is_single_day_booking_type')
        ? intersoccer_is_single_day_booking_type($booking_type)
        : false;
    
    // Get saved day availability (default to all enabled)
    $camp_days_available = get_post_meta($variation_id, '_intersoccer_camp_days_available', true);
    if (!is_array($camp_days_available) || empty($camp_days_available)) {
        // Default: all days enabled
        $camp_days_available = [
            'Monday' => true,
            'Tuesday' => true,
            'Wednesday' => true,
            'Thursday' => true,
            'Friday' => true
        ];
    }
    
    $late_pickup_days_available = get_post_meta($variation_id, '_intersoccer_late_pickup_days_available', true);
    if (!is_array($late_pickup_days_available) || empty($late_pickup_days_available)) {
        // Default: all days enabled
        $late_pickup_days_available = [
            'Monday' => true,
            'Tuesday' => true,
            'Wednesday' => true,
            'Thursday' => true,
            'Friday' => true
        ];
    }
    
    $weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    
    // Show "Available Camp Days" for single-day booking types
    if ($is_single_day) {
        echo '<div style="margin: 15px 0; padding: 10px; background: #f0f8ff; border: 1px solid #b3d9ff; border-radius: 4px;">';
        echo '<p style="margin: 0 0 8px 0; font-weight: bold; color: #0056b3;">' . __('Available Camp Days', 'intersoccer-product-variations') . '</p>';
        echo '<p style="margin: 0 0 10px 0; font-size: 12px; color: #666;">' . __('Select which days customers can book for this camp. Unchecked days will not be displayed as options.', 'intersoccer-product-variations') . '</p>';
        echo '<div style="display: flex; gap: 15px; flex-wrap: wrap;">';
        
        foreach ($weekdays as $day) {
            $checked_day = !empty($camp_days_available[$day]) ? 'checked' : '';
            echo '<label style="display: flex; align-items: center; cursor: pointer;">';
            echo '<input type="checkbox" name="_intersoccer_camp_days_available[' . $loop . '][' . esc_attr($day) . ']" value="1" ' . $checked_day . ' style="margin-right: 5px;" />';
            echo '<span>' . esc_html($day) . '</span>';
            echo '</label>';
        }
        
        echo '</div>';
        echo '</div>';
    }
    
    // Show "Available Late Pickup Days" if late pickup is enabled (full-day only)
    if ($saved_value === 'yes' && !$is_half_day) {
        echo '<div style="margin: 15px 0; padding: 10px; background: #fff8e1; border: 1px solid #ffd54f; border-radius: 4px;">';
        echo '<p style="margin: 0 0 8px 0; font-weight: bold; color: #ff8f00;">' . __('Available Late Pickup Days', 'intersoccer-product-variations') . '</p>';
        echo '<p style="margin: 0 0 10px 0; font-size: 12px; color: #666;">' . __('Select which days late pickup is available. Unchecked days will not be displayed as late pickup options.', 'intersoccer-product-variations') . '</p>';
        echo '<div style="display: flex; gap: 15px; flex-wrap: wrap;">';
        
        foreach ($weekdays as $day) {
            $checked_day = !empty($late_pickup_days_available[$day]) ? 'checked' : '';
            echo '<label style="display: flex; align-items: center; cursor: pointer;">';
            echo '<input type="checkbox" name="_intersoccer_late_pickup_days_available[' . $loop . '][' . esc_attr($day) . ']" value="1" ' . $checked_day . ' style="margin-right: 5px;" />';
            echo '<span>' . esc_html($day) . '</span>';
            echo '</label>';
        }
        
        echo '</div>';
        echo '</div>';
    }
    
    echo '</div>';
}

/**
 * Re-enable late pickup on every variation of a camp product (data repair).
 *
 * @param int $parent_product_id
 * @return int Number of variations updated.
 */
function intersoccer_enable_late_pickup_for_all_camp_variations($parent_product_id) {
    $parent_product_id = (int) $parent_product_id;
    if ($parent_product_id <= 0 || !intersoccer_is_camp($parent_product_id)) {
        return 0;
    }

    $product = wc_get_product($parent_product_id);
    if (!$product || !$product->is_type('variable')) {
        return 0;
    }

    $updated = 0;
    foreach ($product->get_children() as $variation_id) {
        $variation_id = (int) $variation_id;
        $parent_id = (int) $parent_product_id;
        $age_label = function_exists('intersoccer_get_variation_age_group_label')
            ? (string) intersoccer_get_variation_age_group_label($parent_id, $variation_id)
            : '';
        $age_slug = function_exists('intersoccer_get_variation_age_group_slug')
            ? (string) intersoccer_get_variation_age_group_slug($variation_id)
            : '';
        if (function_exists('intersoccer_is_half_day_age_group') && intersoccer_is_half_day_age_group($age_label, $age_slug)) {
            continue;
        }
        update_post_meta($variation_id, '_intersoccer_enable_late_pickup', 'yes');
        wc_delete_product_transients($variation_id);
        $updated++;
    }

    wc_delete_product_transients($parent_product_id);

    return $updated;
}

/**
 * Disable late pickup on half-day camp variations (data repair).
 *
 * @param int $parent_product_id
 * @return int Number of variations updated.
 */
function intersoccer_disable_late_pickup_for_half_day_variations($parent_product_id) {
    $parent_product_id = (int) $parent_product_id;
    if ($parent_product_id <= 0 || !intersoccer_is_camp($parent_product_id)) {
        return 0;
    }

    $product = wc_get_product($parent_product_id);
    if (!$product || !$product->is_type('variable')) {
        return 0;
    }

    $updated = 0;
    foreach ($product->get_children() as $variation_id) {
        $variation_id = (int) $variation_id;
        $age_label = function_exists('intersoccer_get_variation_age_group_label')
            ? (string) intersoccer_get_variation_age_group_label($parent_product_id, $variation_id)
            : '';
        $age_slug = function_exists('intersoccer_get_variation_age_group_slug')
            ? (string) intersoccer_get_variation_age_group_slug($variation_id)
            : '';
        if (!function_exists('intersoccer_is_half_day_age_group') || !intersoccer_is_half_day_age_group($age_label, $age_slug)) {
            continue;
        }
        update_post_meta($variation_id, '_intersoccer_enable_late_pickup', 'no');
        wc_delete_product_transients($variation_id);
        $updated++;
    }

    wc_delete_product_transients($parent_product_id);

    return $updated;
}

/**
 * Save Late Pick Up option for variations
 */
add_action('woocommerce_save_product_variation', 'intersoccer_save_camp_variation_fields', 10, 2);
function intersoccer_save_camp_variation_fields($variation_id, $loop) {
    // Check if this is a camp variation
    $product = wc_get_product($variation_id);
    if (!$product) {
        return;
    }

    $parent_product = wc_get_product($product->get_parent_id());
    if (!$parent_product) {
        return;
    }

    $is_camp = intersoccer_is_camp($parent_product->get_id());
    if (!$is_camp) {
        return;
    }

    if (defined('WP_DEBUG') && WP_DEBUG) {
        intersoccer_debug('Save: Saving late pickup for variation ' . $variation_id . ', loop ' . $loop);
        intersoccer_debug('Save: POST data keys: ' . implode(', ', array_keys($_POST)));
        if (isset($_POST['_intersoccer_enable_late_pickup'])) {
            intersoccer_debug('Save: _intersoccer_enable_late_pickup structure: ' . json_encode($_POST['_intersoccer_enable_late_pickup']));
        }
    }

    // Handle both array format (bulk save) and direct format (individual save)
    // Default to 'no' - checkbox unchecked means field won't be in POST
    $enable_late_pickup = 'no';
    
    // Check if POST data exists for this variation
    if (isset($_POST['_intersoccer_enable_late_pickup'])) {
        if (is_array($_POST['_intersoccer_enable_late_pickup'])) {
            // Bulk save format: _intersoccer_enable_late_pickup[$loop]
            if ($loop >= 0 && isset($_POST['_intersoccer_enable_late_pickup'][$loop]) && $_POST['_intersoccer_enable_late_pickup'][$loop] === 'yes') {
                $enable_late_pickup = 'yes';
            }
        } else {
            // Direct format: _intersoccer_enable_late_pickup (for single variation save)
            if ($_POST['_intersoccer_enable_late_pickup'] === 'yes') {
                $enable_late_pickup = 'yes';
            }
        }
    }
    
    // Also check for variation-specific format (when saved via AJAX or individual save)
    // Some WooCommerce versions use variation_id as key or when loop is -1
    if (isset($_POST['_intersoccer_enable_late_pickup_' . $variation_id]) && $_POST['_intersoccer_enable_late_pickup_' . $variation_id] === 'yes') {
        $enable_late_pickup = 'yes';
    }
    
    // When loop is -1 (individual save), search all POST keys for our checkbox
    if ($loop < 0) {
        // Look for any POST key that contains our field name
        foreach ($_POST as $key => $value) {
            if (strpos($key, '_intersoccer_enable_late_pickup') !== false) {
                if ($value === 'yes' || (is_array($value) && in_array('yes', $value))) {
                    $enable_late_pickup = 'yes';
                    break;
                }
            }
        }
    }

    $fields_submitted = intersoccer_late_pickup_admin_fields_submitted($variation_id, $loop);

    $age_label = function_exists('intersoccer_get_variation_age_group_label')
        ? (string) intersoccer_get_variation_age_group_label((int) $parent_product->get_id(), (int) $variation_id)
        : '';
    $age_slug = function_exists('intersoccer_get_variation_age_group_slug')
        ? (string) intersoccer_get_variation_age_group_slug((int) $variation_id)
        : '';
    if (function_exists('intersoccer_is_half_day_age_group') && intersoccer_is_half_day_age_group($age_label, $age_slug)) {
        $enable_late_pickup = 'no';
    }

    if ($fields_submitted) {
        update_post_meta($variation_id, '_intersoccer_enable_late_pickup', $enable_late_pickup);
    }
    
    // Save Available Camp Days (for single-day booking types)
    $weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    $camp_days_available = [];
    $late_pickup_days_available = [];
    
    // Process camp days availability
    if (isset($_POST['_intersoccer_camp_days_available'])) {
        if (is_array($_POST['_intersoccer_camp_days_available'])) {
            // Bulk save format: _intersoccer_camp_days_available[$loop][$day]
            if ($loop >= 0 && isset($_POST['_intersoccer_camp_days_available'][$loop])) {
                foreach ($weekdays as $day) {
                    // If checkbox is checked, it will be in POST, otherwise it won't
                    $camp_days_available[$day] = isset($_POST['_intersoccer_camp_days_available'][$loop][$day]) && 
                                                  $_POST['_intersoccer_camp_days_available'][$loop][$day] === '1';
                }
            }
        }
    }
    
    // Process late pickup days availability
    if (isset($_POST['_intersoccer_late_pickup_days_available'])) {
        if (is_array($_POST['_intersoccer_late_pickup_days_available'])) {
            // Bulk save format: _intersoccer_late_pickup_days_available[$loop][$day]
            if ($loop >= 0 && isset($_POST['_intersoccer_late_pickup_days_available'][$loop])) {
                foreach ($weekdays as $day) {
                    $late_pickup_days_available[$day] = isset($_POST['_intersoccer_late_pickup_days_available'][$loop][$day]) && 
                                                         $_POST['_intersoccer_late_pickup_days_available'][$loop][$day] === '1';
                }
            }
        }
    }
    
    // Save camp days availability (only if data was submitted)
    if (!empty($camp_days_available)) {
        update_post_meta($variation_id, '_intersoccer_camp_days_available', $camp_days_available);
        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_debug('Save: Camp days available for variation ' . $variation_id . ': ' . json_encode($camp_days_available));
        }
    }
    
    // Save late pickup days availability (only if data was submitted)
    if (!empty($late_pickup_days_available)) {
        update_post_meta($variation_id, '_intersoccer_late_pickup_days_available', $late_pickup_days_available);
        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_debug('Save: Late pickup days available for variation ' . $variation_id . ': ' . json_encode($late_pickup_days_available));
        }
    }
    
    // Clear any product caches
    wc_delete_product_transients($variation_id);
    $parent_id = wp_get_post_parent_id($variation_id);
    if ($parent_id) {
        wc_delete_product_transients($parent_id);
    }
    
    if (defined('WP_DEBUG') && WP_DEBUG) {
        $saved_value = get_post_meta($variation_id, '_intersoccer_enable_late_pickup', true);
        intersoccer_debug('Save: Updated meta for variation ' . $variation_id . ' to "' . $enable_late_pickup . '" (verified: "' . $saved_value . '")');
        intersoccer_debug('Save: Cleared product transients for variation ' . $variation_id . ' and parent ' . $parent_id);
    }
}

/**
 * Read the flat-price flag stored directly on one variation (no WPML fallback).
 *
 * @param int $variation_id Source variation ID.
 * @return bool
 */
function intersoccer_course_price_is_locked_on_source($variation_id) {
    return get_post_meta((int) $variation_id, '_course_lock_full_price', true) === 'yes';
}

/**
 * Sync course metadata to all WPML translations of the variation
 *
 * @param int $variation_id Original variation ID
 * @param string $start_date Course start date
 * @param int $total_weeks Total weeks
 * @param array $holiday_dates Holiday dates
 * @param float $weekly_discount Session rate
 * @param string $end_date Calculated end date
 */
function intersoccer_sync_course_metadata_to_translations($variation_id, $start_date, $total_weeks, $holiday_dates, $weekly_discount, $end_date) {
    // Check if WPML is active
    if (!defined('ICL_SITEPRESS_VERSION') && !function_exists('icl_get_current_language')) {
        return;
    }

    // Get all active languages
    $languages = apply_filters('wpml_active_languages', null);
    if (!$languages || !is_array($languages)) {
        return;
    }

    $current_lang = apply_filters('wpml_current_language', null);
    if (!$current_lang) {
        return;
    }

    // Get the original post language
    $original_lang = apply_filters('wpml_element_language_code', null, [
        'element_id' => $variation_id,
        'element_type' => 'post_product_variation'
    ]);

    if (!$original_lang) {
        $original_lang = $current_lang;
    }

    // Sync to all other languages
    foreach ($languages as $lang_code => $lang_info) {
        if ($lang_code === $original_lang) {
            continue; // Skip original language
        }

        // Get translated variation ID
        $translated_variation_id = apply_filters('wpml_object_id', $variation_id, 'product_variation', false, $lang_code);

        if (!$translated_variation_id || $translated_variation_id === $variation_id) {
            continue; // No translation or same ID
        }

        // Sync course metadata
        update_post_meta($translated_variation_id, '_course_start_date', $start_date);
        update_post_meta($translated_variation_id, '_course_total_weeks', $total_weeks);
        update_post_meta($translated_variation_id, '_course_holiday_dates', $holiday_dates);
        update_post_meta($translated_variation_id, '_course_weekly_discount', $weekly_discount);
        update_post_meta($translated_variation_id, '_end_date', $end_date);
        // The flat-price flag lives on the source variation, so every caller of this sync carries it.
        update_post_meta($translated_variation_id, '_course_lock_full_price', intersoccer_course_price_is_locked_on_source($variation_id) ? 'yes' : 'no');

        // IMPORTANT: We do NOT automatically set the Regular Price
        // The Regular Price is manually set by the admin and should remain static
        // Clear this copy and its parent (the French or German product) so late-start prices are not cached
        if (function_exists('intersoccer_clear_course_variation_price_transients')) {
            intersoccer_clear_course_variation_price_transients($translated_variation_id);
        } else {
            wc_delete_product_transients($translated_variation_id);
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            intersoccer_debug('Synced course metadata from variation ' . $variation_id . ' to translated variation ' . $translated_variation_id . ' (' . $lang_code . ')');
        }
    }
}

/**
 * Sync course metadata when WPML translation is completed
 */
add_action('wpml_pro_translation_completed', 'intersoccer_sync_course_metadata_on_translation_complete', 10, 3);
function intersoccer_sync_course_metadata_on_translation_complete($post_id, $data, $job) {
    // Check if this is a product variation
    if (get_post_type($post_id) !== 'product_variation') {
        return;
    }

    // Check if this is a course variation
    $product_id = wp_get_post_parent_id($post_id);
    if (!intersoccer_is_course($product_id)) {
        return;
    }

    // Get the original variation data
    $original_lang = apply_filters('wpml_default_language', null) ?: 'en';
    $original_variation_id = apply_filters('wpml_object_id', $post_id, 'product_variation', true, $original_lang);

    if (!$original_variation_id || $original_variation_id === $post_id) {
        return;
    }

    // Sync metadata from original to translated variation
    $metadata_keys = [
        '_course_start_date',
        '_course_total_weeks',
        '_course_holiday_dates',
        '_course_weekly_discount',
        '_course_lock_full_price',
        '_end_date',
        '_price',
        '_regular_price'
    ];

    foreach ($metadata_keys as $key) {
        $original_value = get_post_meta($original_variation_id, $key, true);
        if ($original_value !== '' && $original_value !== null) {
            update_post_meta($post_id, $key, $original_value);
            if (defined('WP_DEBUG') && WP_DEBUG) {
                intersoccer_debug('Synced ' . $key . ' from original variation ' . $original_variation_id . ' to translated variation ' . $post_id);
            }
        }
    }

    // Clear this copy and its parent product price transients
    if (function_exists('intersoccer_clear_course_variation_price_transients')) {
        intersoccer_clear_course_variation_price_transients($post_id);
    } else {
        wc_delete_product_transients($post_id);
    }
}

/**
 * Legacy admin-post endpoint. It does not write. Late pick up repair is a POST on Advanced tools.
 */
function intersoccer_handle_repair_late_pickup_admin_post() {
    $product_id = isset($_REQUEST['product_id']) ? (int) $_REQUEST['product_id'] : 0;
    $target = function_exists('intersoccer_pv_advanced_tools_page_slug')
        ? admin_url('admin.php?page=' . intersoccer_pv_advanced_tools_page_slug() . '&tab=late-pickup&product_id=' . $product_id)
        : admin_url('edit.php?post_type=product');
    if (defined('INTERSOCCER_PV_REPAIR_TEST') && INTERSOCCER_PV_REPAIR_TEST) {
        $GLOBALS['intersoccer_pv_test_redirect'] = $target;
        return;
    }
    wp_safe_redirect($target);
    exit;
}
add_action('admin_post_intersoccer_repair_late_pickup', 'intersoccer_handle_repair_late_pickup_admin_post');

/**
 * Advanced tools link for a camp product. The link does not write.
 *
 * @param int $product_id Product ID.
 * @return string
 */
function intersoccer_get_late_pickup_repair_url($product_id) {
    $product_id = (int) $product_id;
    if ($product_id <= 0 || !function_exists('intersoccer_pv_advanced_tools_page_slug')) {
        return '';
    }

    return admin_url('admin.php?page=' . intersoccer_pv_advanced_tools_page_slug() . '&tab=late-pickup&product_id=' . $product_id);
}

/**
 * Late pickup status + one-click repair on camp product edit screen.
 */
function intersoccer_render_late_pickup_repair_panel() {
    global $post;

    if (!$post || $post->post_type !== 'product' || !function_exists('intersoccer_is_camp') || !intersoccer_is_camp($post->ID)) {
        return;
    }

    $product = wc_get_product($post->ID);
    if (!$product || !$product->is_type('variable')) {
        return;
    }

    $enabled = 0;
    $total = 0;
    foreach ($product->get_children() as $variation_id) {
        $total++;
        if (get_post_meta((int) $variation_id, '_intersoccer_enable_late_pickup', true) === 'yes') {
            $enabled++;
        }
    }

    $repair_url = intersoccer_get_late_pickup_repair_url($post->ID);

    echo '<div class="options_group intersoccer-late-pickup-repair-panel">';
    echo '<p class="form-field" style="padding: 0 12px;">';
    echo '<strong>' . esc_html__('Late Pick Up', 'intersoccer-product-variations') . '</strong><br />';
    echo esc_html(
        sprintf(
            /* translators: 1: enabled count, 2: total variation count */
            __('Enabled on %1$d of %2$d variations.', 'intersoccer-product-variations'),
            $enabled,
            $total
        )
    );
    if ($repair_url !== '') {
        echo '<br /><a href="' . esc_url($repair_url) . '">';
        echo esc_html__('Re-enable late pick up from Advanced tools', 'intersoccer-product-variations');
        echo '</a>';
    }
    echo '</p></div>';
}
add_action('woocommerce_product_options_general_product_data', 'intersoccer_render_late_pickup_repair_panel', 25);

add_action('admin_notices', function () {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }

    if (isset($_GET['intersoccer_late_pickup_repair_error'])) {
        echo '<div class="notice notice-error is-dismissible"><p>';
        echo esc_html__(
            'Late pick up repair could not run from this link. Open Advanced tools, preview the camp, then type APPLY.',
            'intersoccer-product-variations'
        );
        echo '</p></div>';
        return;
    }

    if (!isset($_GET['intersoccer_late_pickup_repaired'])) {
        return;
    }

    $updated = (int) $_GET['intersoccer_late_pickup_repaired'];
    if ($updated <= 0) {
        echo '<div class="notice notice-warning is-dismissible"><p>';
        echo esc_html__('No camp variations were updated. Confirm this is a variable camp product.', 'intersoccer-product-variations');
        echo '</p></div>';
        return;
    }

    echo '<div class="notice notice-success is-dismissible"><p>';
    echo esc_html(
        sprintf(
            /* translators: %d: number of camp variations updated */
            __('Late pick up re-enabled on %d camp variations.', 'intersoccer-product-variations'),
            $updated
        )
    );
    echo '</p></div>';
});
