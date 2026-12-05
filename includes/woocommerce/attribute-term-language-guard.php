<?php
/**
 * Guard: keep global-attribute term pickers and saves in the product's own language (WPML).
 *
 * Problem: the WooCommerce attribute value picker loads terms over AJAX using the WPML admin language
 * (set by the language switcher), not the language of the product being edited. With the admin language
 * on FR or DE, an EN product is offered FR/DE terms. Saving them makes WPML create brand-new EN-language
 * terms with the FR/DE names, and its taxonomy sync then strips the FR/DE twins of those terms.
 *
 * This guard (1) switches WPML to the product language for the picker AJAX calls and for the
 * attribute/variation admin-ajax handlers that resolve pa_* terms outside wp_update_post, and
 * (2) remaps or drops posted term IDs that are in another language before WooCommerce stores them.
 * The switched AJAX handlers restore the previous language on shutdown, including when they exit early.
 *
 * @package InterSoccer_Product_Variations
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Remap posted taxonomy attribute term IDs to the product language.
 *
 * Pure function: language lookups are injected so it can be unit tested.
 *
 * @param array<int,string>        $names        attribute_names (index => taxonomy), as posted.
 * @param array<int,mixed>         $values       attribute_values (index => list of term IDs, or text).
 * @param string                   $product_lang Language code of the product being saved.
 * @param callable(int,string):string $term_lang  Returns language code of a term ('' when unknown).
 * @param callable(int,string,string):int $translate Returns the term ID in $lang (0 when none).
 * @return array{values:array<int,mixed>,remapped:array<int,array{0:int,1:int}>,dropped:array<int,int>}
 */
function intersoccer_attr_lang_guard_remap_values(array $names, array $values, $product_lang, callable $term_lang, callable $translate) {
	$product_lang = (string) $product_lang;
	$result       = ['values' => $values, 'remapped' => [], 'dropped' => []];
	if ($product_lang === '') {
		return $result;
	}

	foreach ($names as $index => $taxonomy) {
		$taxonomy = (string) $taxonomy;
		if (strpos($taxonomy, 'pa_') !== 0 || !isset($values[$index]) || !is_array($values[$index])) {
			continue;
		}
		$fixed = [];
		foreach ($values[$index] as $raw_id) {
			$term_id = (int) $raw_id;
			if ($term_id <= 0) {
				continue;
			}
			$lang = (string) $term_lang($term_id, $taxonomy);
			if ($lang === '' || $lang === $product_lang) {
				$fixed[] = $raw_id;
				continue;
			}
			$mapped = (int) $translate($term_id, $taxonomy, $product_lang);
			if ($mapped > 0 && $mapped !== $term_id) {
				$fixed[]                = (string) $mapped;
				$result['remapped'][]   = [$term_id, $mapped];
			} else {
				$result['dropped'][] = $term_id;
			}
		}
		$result['values'][$index] = array_values(array_unique($fixed));
	}

	return $result;
}

/**
 * Language code of the product with this ID ('' when WPML is not available).
 *
 * @param int $product_id
 * @return string
 */
function intersoccer_attr_lang_guard_product_lang($product_id) {
	$product_id = (int) $product_id;
	if ($product_id <= 0) {
		return '';
	}
	$details = apply_filters('wpml_post_language_details', null, $product_id);
	if (is_array($details) && !empty($details['language_code'])) {
		return (string) $details['language_code'];
	}
	return '';
}

/**
 * Product ID being edited during an admin-ajax request (from the request, else the referring edit screen).
 *
 * @return int
 */
function intersoccer_attr_lang_guard_request_product_id() {
	foreach (['post_id', 'product_id'] as $key) {
		if (!empty($_REQUEST[$key])) {
			return absint($_REQUEST[$key]);
		}
	}
	$referer = function_exists('wp_get_referer') ? wp_get_referer() : '';
	if (is_string($referer) && $referer !== '') {
		$query = (string) wp_parse_url($referer, PHP_URL_QUERY);
		parse_str($query, $args);
		if (!empty($args['post'])) {
			return absint($args['post']);
		}
	}
	return 0;
}

/**
 * Step 1: picker AJAX, and the attribute/variation AJAX that resolves terms, run in the product language.
 *
 * WooCommerce loads a taxonomy term with get_term_by() while saving attributes and while rendering
 * variation rows. WPML's get_term filter then rewrites that term into the current language, unless
 * wp_update_post is already on the stack (the classic Update). These admin-ajax handlers are not
 * inside wp_update_post, so the posted or stored id is translated into the admin language before
 * it is saved or drawn. Switching WPML first keeps the product's own terms.
 *
 * @return void
 */
function intersoccer_attr_lang_guard_switch_ajax_language() {
	if (!function_exists('wp_doing_ajax') || !wp_doing_ajax()) {
		return;
	}
	$action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
	$picker = ['woocommerce_json_search_taxonomy_terms', 'woocommerce_add_attribute', 'woocommerce_json_search_product_attributes'];
	// Handlers that call get_term_by() on pa_* ids (save, or the HTML those screens render).
	$in_product_language = [
		'woocommerce_save_attributes',
		'woocommerce_load_variations',
		'woocommerce_add_attributes_and_variations',
		'woocommerce_add_variation',
		'woocommerce_link_all_variations',
	];
	$restore = in_array($action, $in_product_language, true);
	if (!$restore && !in_array($action, $picker, true)) {
		return;
	}
	$lang = intersoccer_attr_lang_guard_product_lang(intersoccer_attr_lang_guard_request_product_id());
	if ($lang === '') {
		return;
	}
	if ($restore) {
		$previous = apply_filters('wpml_current_language', null);
		if (is_string($previous) && $previous !== '') {
			$GLOBALS['intersoccer_attr_lang_guard_restore_lang'] = $previous;
			// shutdown still runs when the WooCommerce handler exits through wp_die().
			add_action('shutdown', 'intersoccer_attr_lang_guard_restore_ajax_language');
		}
	}
	do_action('wpml_switch_language', $lang);
}

/**
 * Put back the language that was current before the product-language switch.
 *
 * Runs on shutdown, including when the AJAX handler ends early.
 *
 * @return void
 */
function intersoccer_attr_lang_guard_restore_ajax_language() {
	if (empty($GLOBALS['intersoccer_attr_lang_guard_restore_lang']) || !is_string($GLOBALS['intersoccer_attr_lang_guard_restore_lang'])) {
		return;
	}
	$previous = $GLOBALS['intersoccer_attr_lang_guard_restore_lang'];
	unset($GLOBALS['intersoccer_attr_lang_guard_restore_lang']);
	do_action('wpml_switch_language', $previous);
}

/**
 * Resolve a term's WPML language by term ID (bypasses WPML's current-language term filter).
 *
 * @param int    $term_id
 * @param string $taxonomy
 * @return string
 */
function intersoccer_attr_lang_guard_term_lang($term_id, $taxonomy) {
	global $wpdb;
	$tt_id = (int) $wpdb->get_var($wpdb->prepare(
		"SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s",
		(int) $term_id,
		(string) $taxonomy
	));
	if ($tt_id <= 0) {
		return '';
	}
	$details = apply_filters('wpml_element_language_details', null, ['element_id' => $tt_id, 'element_type' => 'tax_' . $taxonomy]);
	return (is_object($details) && !empty($details->language_code)) ? (string) $details->language_code : '';
}

/**
 * Translate a term ID into $lang without relying on the current admin language.
 *
 * @param int    $term_id
 * @param string $taxonomy
 * @param string $lang
 * @return int
 */
function intersoccer_attr_lang_guard_translate_term($term_id, $taxonomy, $lang) {
	return (int) apply_filters('wpml_object_id', (int) $term_id, (string) $taxonomy, false, (string) $lang);
}

/**
 * Step 2: remap posted attribute term IDs for the classic product form (Update / Save draft).
 *
 * @param int $product_id
 * @return void
 */
function intersoccer_attr_lang_guard_filter_classic_post($product_id) {
	if (!isset($_POST['attribute_names'], $_POST['attribute_values']) || !is_array($_POST['attribute_names']) || !is_array($_POST['attribute_values'])) {
		return;
	}
	$lang = intersoccer_attr_lang_guard_product_lang($product_id);
	if ($lang === '') {
		return;
	}
	$out = intersoccer_attr_lang_guard_remap_values(
		wp_unslash($_POST['attribute_names']),
		wp_unslash($_POST['attribute_values']),
		$lang,
		'intersoccer_attr_lang_guard_term_lang',
		'intersoccer_attr_lang_guard_translate_term'
	);
	if ($out['remapped'] === [] && $out['dropped'] === []) {
		return;
	}
	$_POST['attribute_values'] = wp_slash($out['values']);
	intersoccer_attr_lang_guard_report((int) $product_id, $lang, $out);
}

/**
 * Step 2b: same for the "Save attributes" button (AJAX, serialized form in $_POST['data']).
 *
 * @return void
 */
function intersoccer_attr_lang_guard_filter_ajax_save() {
	if (empty($_POST['data']) || !is_string($_POST['data'])) {
		return;
	}
	$product_id = !empty($_POST['post_id']) ? absint($_POST['post_id']) : 0;
	$lang       = intersoccer_attr_lang_guard_product_lang($product_id);
	if ($lang === '') {
		return;
	}
	parse_str(wp_unslash($_POST['data']), $data);
	if (empty($data['attribute_names']) || empty($data['attribute_values']) || !is_array($data['attribute_names']) || !is_array($data['attribute_values'])) {
		return;
	}
	$out = intersoccer_attr_lang_guard_remap_values(
		$data['attribute_names'],
		$data['attribute_values'],
		$lang,
		'intersoccer_attr_lang_guard_term_lang',
		'intersoccer_attr_lang_guard_translate_term'
	);
	if ($out['remapped'] === [] && $out['dropped'] === []) {
		return;
	}
	$data['attribute_values'] = $out['values'];
	$_POST['data']            = wp_slash(http_build_query($data));
	intersoccer_attr_lang_guard_report($product_id, $lang, $out);
}

/**
 * Log and queue an admin notice. No product names or customer data are logged.
 *
 * @param int    $product_id
 * @param string $lang
 * @param array  $out
 * @return void
 */
function intersoccer_attr_lang_guard_report($product_id, $lang, array $out) {
	error_log(sprintf(
		'InterSoccer attribute language guard: product %d (%s) remapped %d term(s), dropped %d term(s) from another language.',
		(int) $product_id,
		(string) $lang,
		count($out['remapped']),
		count($out['dropped'])
	));
	if (function_exists('set_transient') && function_exists('get_current_user_id')) {
		set_transient('intersoccer_attr_lang_guard_notice_' . (int) get_current_user_id(), [
			'product' => (int) $product_id,
			'lang'    => (string) $lang,
			'remap'   => count($out['remapped']),
			'dropped' => count($out['dropped']),
		], 120);
	}
}

/**
 * Show the queued notice once.
 *
 * @return void
 */
function intersoccer_attr_lang_guard_admin_notice() {
	if (!function_exists('get_transient') || !function_exists('delete_transient')) {
		return;
	}
	$key  = 'intersoccer_attr_lang_guard_notice_' . (int) get_current_user_id();
	$data = get_transient($key);
	if (!is_array($data)) {
		return;
	}
	delete_transient($key);
	$message = sprintf(
		/* translators: 1: remapped term count, 2: dropped term count, 3: language code */
		__('Attribute values chosen in another language were corrected to %3$s (%1$d replaced, %2$d removed because no %3$s version exists). Check the Attributes tab.', 'intersoccer-product-variations'),
		(int) $data['remap'],
		(int) $data['dropped'],
		strtoupper((string) $data['lang'])
	);
	echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html($message) . '</p></div>';
}

add_action('admin_init', 'intersoccer_attr_lang_guard_switch_ajax_language', 1);
add_action('woocommerce_process_product_meta', 'intersoccer_attr_lang_guard_filter_classic_post', 1);
add_action('wp_ajax_woocommerce_save_attributes', 'intersoccer_attr_lang_guard_filter_ajax_save', 1);
add_action('admin_notices', 'intersoccer_attr_lang_guard_admin_notice');
