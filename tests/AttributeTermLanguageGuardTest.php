<?php
/**
 * Attribute term language guard: posted term IDs from another language are remapped or dropped.
 */

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/tests/bootstrap.php';
require_once dirname(__DIR__) . '/includes/woocommerce/attribute-term-language-guard.php';

class AttributeTermLanguageGuardTest extends TestCase
{
    /** term id => language */
    private const LANG = [
        10 => 'en', 11 => 'en',
        20 => 'fr', 21 => 'fr', 22 => 'fr',
        30 => 'de',
    ];

    /** [term id][target lang] => translated term id */
    private const TR = [
        20 => ['en' => 10, 'de' => 30],
        21 => ['en' => 11],
        10 => ['fr' => 20, 'de' => 30],
        30 => ['en' => 10, 'fr' => 20],
    ];

    private function remap(array $names, array $values, string $lang): array
    {
        return intersoccer_attr_lang_guard_remap_values(
            $names,
            $values,
            $lang,
            static fn(int $id, string $tax): string => self::LANG[$id] ?? '',
            static fn(int $id, string $tax, string $to): int => self::TR[$id][$to] ?? 0
        );
    }

    public function test_same_language_ids_are_left_alone(): void
    {
        $out = $this->remap([0 => 'pa_age-group'], [0 => ['10', '11']], 'en');
        $this->assertSame([0 => ['10', '11']], $out['values']);
        $this->assertSame([], $out['remapped']);
        $this->assertSame([], $out['dropped']);
    }

    public function test_other_language_ids_are_remapped_to_product_language(): void
    {
        $out = $this->remap([0 => 'pa_age-group'], [0 => ['20', '21']], 'en');
        $this->assertSame([0 => ['10', '11']], $out['values']);
        $this->assertSame([[20, 10], [21, 11]], $out['remapped']);
        $this->assertSame([], $out['dropped']);
    }

    public function test_term_without_translation_is_dropped_not_kept(): void
    {
        $out = $this->remap([0 => 'pa_note'], [0 => ['22', '10']], 'en');
        $this->assertSame([0 => ['10']], $out['values']);
        $this->assertSame([22], $out['dropped']);
    }

    public function test_mixed_languages_in_one_attribute_are_unified(): void
    {
        $out = $this->remap([0 => 'pa_city'], [0 => ['20', '10', '30']], 'en');
        $this->assertSame([0 => ['10']], $out['values']);
        $this->assertCount(2, $out['remapped']);
    }

    public function test_french_product_keeps_french_terms_and_remaps_english_ones(): void
    {
        $out = $this->remap([0 => 'pa_city'], [0 => ['20', '10']], 'fr');
        $this->assertSame([0 => ['20']], $out['values']);
        $this->assertSame([[10, 20]], $out['remapped']);
    }

    public function test_non_global_attributes_and_text_values_are_untouched(): void
    {
        $out = $this->remap(
            [0 => 'custom-size', 1 => 'pa_city'],
            [0 => 'S | M | L', 1 => '20'],
            'en'
        );
        $this->assertSame([0 => 'S | M | L', 1 => '20'], $out['values']);
        $this->assertSame([], $out['remapped']);
    }

    public function test_unknown_term_language_is_kept(): void
    {
        $out = $this->remap([0 => 'pa_city'], [0 => ['999']], 'en');
        $this->assertSame([0 => ['999']], $out['values']);
    }

    public function test_empty_product_language_changes_nothing(): void
    {
        $out = $this->remap([0 => 'pa_city'], [0 => ['20']], '');
        $this->assertSame([0 => ['20']], $out['values']);
        $this->assertSame([], $out['remapped']);
    }

    public function test_attribute_index_gaps_are_respected(): void
    {
        $out = $this->remap([0 => 'pa_city', 5 => 'pa_note'], [0 => ['10'], 5 => ['21']], 'en');
        $this->assertSame([0 => ['10'], 5 => ['11']], $out['values']);
    }

    /**
     * EN/FR/DE term ids for one translation group. Posted and stored values use the EN id (10)
     * unless the action is running in another product language.
     */
    private const TERM_IN_LANG = ['en' => 10, 'fr' => 20, 'de' => 30];

    private const PRODUCT_ID = 501;

    /** @var array<string,mixed> */
    private array $guardGlobals = [];

    private ?string $addedAjaxHook = null;

    /** @var mixed */
    private $addedAjaxHookBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardGlobals = [
            'doing_ajax_set' => array_key_exists('intersoccer_test_doing_ajax', $GLOBALS),
            'doing_ajax' => $GLOBALS['intersoccer_test_doing_ajax'] ?? null,
            'lang_set' => array_key_exists('intersoccer_test_wpml_current_language', $GLOBALS),
            'lang' => $GLOBALS['intersoccer_test_wpml_current_language'] ?? null,
            'count_set' => array_key_exists('intersoccer_test_wpml_switch_language_count', $GLOBALS),
            'count' => $GLOBALS['intersoccer_test_wpml_switch_language_count'] ?? null,
            'sim_set' => array_key_exists('intersoccer_test_wpml_simulate_term_filters', $GLOBALS),
            'sim' => $GLOBALS['intersoccer_test_wpml_simulate_term_filters'] ?? null,
            'map_set' => array_key_exists('intersoccer_test_wpml_term_id_for_current_lang', $GLOBALS),
            'map' => $GLOBALS['intersoccer_test_wpml_term_id_for_current_lang'] ?? null,
            'terms_set' => array_key_exists('intersoccer_test_terms', $GLOBALS),
            'terms' => $GLOBALS['intersoccer_test_terms'] ?? null,
            'products_set' => array_key_exists('intersoccer_test_attr_guard_product_langs', $GLOBALS),
            'products' => $GLOBALS['intersoccer_test_attr_guard_product_langs'] ?? null,
            'restore_set' => array_key_exists('intersoccer_attr_lang_guard_restore_lang', $GLOBALS),
            'restore' => $GLOBALS['intersoccer_attr_lang_guard_restore_lang'] ?? null,
            'filters' => MockFilters::$filters,
            'request' => $_REQUEST,
            'post' => $_POST,
        ];
    }

    protected function tearDown(): void
    {
        if ($this->addedAjaxHook !== null) {
            if ($this->addedAjaxHookBefore === null) {
                unset($GLOBALS['intersoccer_test_actions'][$this->addedAjaxHook]);
            } else {
                $GLOBALS['intersoccer_test_actions'][$this->addedAjaxHook] = $this->addedAjaxHookBefore;
            }
            $this->addedAjaxHook = null;
            $this->addedAjaxHookBefore = null;
        }
        $snap = $this->guardGlobals;
        unset($GLOBALS['intersoccer_attr_lang_guard_restore_lang']);
        $this->restoreGlobal('intersoccer_test_doing_ajax', $snap['doing_ajax_set'], $snap['doing_ajax']);
        $this->restoreGlobal('intersoccer_test_wpml_current_language', $snap['lang_set'], $snap['lang']);
        $this->restoreGlobal('intersoccer_test_wpml_switch_language_count', $snap['count_set'], $snap['count']);
        $this->restoreGlobal('intersoccer_test_wpml_simulate_term_filters', $snap['sim_set'], $snap['sim']);
        $this->restoreGlobal('intersoccer_test_wpml_term_id_for_current_lang', $snap['map_set'], $snap['map']);
        $this->restoreGlobal('intersoccer_test_terms', $snap['terms_set'], $snap['terms']);
        $this->restoreGlobal('intersoccer_test_attr_guard_product_langs', $snap['products_set'], $snap['products']);
        if ($snap['restore_set']) {
            $GLOBALS['intersoccer_attr_lang_guard_restore_lang'] = $snap['restore'];
        }
        MockFilters::$filters = $snap['filters'];
        $_REQUEST = $snap['request'];
        $_POST = $snap['post'];
        parent::tearDown();
    }

    /**
     * @param bool  $wasSet
     * @param mixed $value
     */
    private function restoreGlobal(string $key, bool $wasSet, $value): void
    {
        if ($wasSet) {
            $GLOBALS[$key] = $value;
            return;
        }
        unset($GLOBALS[$key]);
    }

    /**
     * Actions whose handlers resolve pa_* terms through get_term_by() outside wp_update_post.
     *
     * @return array<string,array{0:string,1:string}>
     */
    public static function guardedAttributeAjaxProvider(): array
    {
        return [
            'save attributes' => ['woocommerce_save_attributes', 'post_id'],
            'load variations' => ['woocommerce_load_variations', 'product_id'],
            'add attributes and variations' => ['woocommerce_add_attributes_and_variations', 'post_id'],
            'add variation' => ['woocommerce_add_variation', 'post_id'],
            'link all variations' => ['woocommerce_link_all_variations', 'post_id'],
        ];
    }

    /**
     * @return array<string,array{0:string,1:string,2:string,3:string,4:int}>
     */
    public static function guardedAjaxLanguageCaseProvider(): array
    {
        $cases = [
            'en product, admin de' => ['de', 'en', 10],
            'en product, admin fr' => ['fr', 'en', 10],
            'fr product, admin de' => ['de', 'fr', 20],
            'de product, admin fr' => ['fr', 'de', 30],
        ];
        $out = [];
        foreach (self::guardedAttributeAjaxProvider() as $actionLabel => [$action, $key]) {
            foreach ($cases as $caseLabel => [$admin, $productLang, $termId]) {
                $out[$actionLabel . ', ' . $caseLabel] = [$action, $key, $admin, $productLang, $termId];
            }
        }
        return $out;
    }

    /**
     * Save and load both resolve the posted or stored EN term id with get_term_by().
     * WPML rewrites that id into the current language. The handler must be in the product language,
     * and the previous language must be back after shutdown (the handler returns early, as wp_die() would).
     *
     * @dataProvider guardedAjaxLanguageCaseProvider
     */
    public function test_guarded_ajax_keeps_terms_in_the_product_language(
        string $action,
        string $requestKey,
        string $adminLang,
        string $productLang,
        int $expectedTermId
    ): void {
        $this->bootAttributeAjax($action, $requestKey, $adminLang, $productLang);

        $during = null;
        $storedId = 0;
        $hook = 'wp_ajax_' . $action;
        $this->addedAjaxHook = $hook;
        $this->addedAjaxHookBefore = $GLOBALS['intersoccer_test_actions'][$hook] ?? null;
        add_action($hook, static function () use (&$during, &$storedId) {
            $during = (string) ($GLOBALS['intersoccer_test_wpml_current_language'] ?? '');
            $term = get_term_by('id', self::TERM_IN_LANG['en'], 'pa_venue');
            $storedId = ($term && isset($term->term_id)) ? (int) $term->term_id : 0;
        }, 20);

        do_action('admin_init');
        do_action($hook);
        $this->assertSame(
            $expectedTermId,
            $storedId,
            $action . ' resolved EN term ' . self::TERM_IN_LANG['en'] . ' to ' . $storedId
            . ' while the admin language was ' . $adminLang . '; the product language is ' . $productLang
        );
        $this->assertSame($productLang, $during, $action . ' did not run in the product language');

        $this->runShutdownLanguageRestore();
        $this->assertSame($adminLang, (string) ($GLOBALS['intersoccer_test_wpml_current_language'] ?? ''));
        $this->assertArrayNotHasKey('intersoccer_attr_lang_guard_restore_lang', $GLOBALS);
    }

    /**
     * @dataProvider guardedAttributeAjaxProvider
     */
    public function test_guarded_ajax_does_nothing_without_a_product(string $action, string $requestKey): void
    {
        unset($requestKey);
        $this->bootAttributeAjax($action, '', 'de', '');
        do_action('admin_init');

        $this->assertSame('de', (string) ($GLOBALS['intersoccer_test_wpml_current_language'] ?? ''));
        $this->assertSame(0, (int) ($GLOBALS['intersoccer_test_wpml_switch_language_count'] ?? 0));
        $this->assertArrayNotHasKey('intersoccer_attr_lang_guard_restore_lang', $GLOBALS);
    }

    /**
     * The handler returns before it touches terms. Shutdown still puts the admin language back.
     *
     * @dataProvider guardedAttributeAjaxProvider
     */
    public function test_guarded_ajax_restores_language_when_the_handler_returns_early(string $action, string $requestKey): void
    {
        $this->bootAttributeAjax($action, $requestKey, 'fr', 'en');
        $during = null;
        $hook = 'wp_ajax_' . $action;
        $this->addedAjaxHook = $hook;
        $this->addedAjaxHookBefore = $GLOBALS['intersoccer_test_actions'][$hook] ?? null;
        add_action($hook, static function () use (&$during) {
            $during = (string) ($GLOBALS['intersoccer_test_wpml_current_language'] ?? '');
        }, 20);

        do_action('admin_init');
        do_action($hook);
        $this->assertSame('en', $during, $action . ' returned early without switching to the product language');

        $this->runShutdownLanguageRestore();
        $this->assertSame('fr', (string) ($GLOBALS['intersoccer_test_wpml_current_language'] ?? ''));
        $this->assertSame(2, (int) ($GLOBALS['intersoccer_test_wpml_switch_language_count'] ?? 0));
    }

    /**
     * Invoke the shutdown callback the guard registered, without running other shutdown hooks.
     */
    private function runShutdownLanguageRestore(): void
    {
        $found = false;
        foreach ($GLOBALS['intersoccer_test_actions']['shutdown'] ?? [] as $callbacks) {
            if (!is_array($callbacks)) {
                continue;
            }
            foreach ($callbacks as $callback) {
                if ($callback === 'intersoccer_attr_lang_guard_restore_ajax_language') {
                    $found = true;
                }
            }
        }
        $this->assertTrue($found, 'language restore is not hooked to shutdown');
        intersoccer_attr_lang_guard_restore_ajax_language();
    }

    private function bootAttributeAjax(string $action, string $requestKey, string $adminLang, string $productLang): void
    {
        $GLOBALS['intersoccer_test_doing_ajax'] = true;
        $GLOBALS['intersoccer_test_wpml_current_language'] = $adminLang;
        $GLOBALS['intersoccer_test_wpml_switch_language_count'] = 0;
        $GLOBALS['intersoccer_test_wpml_simulate_term_filters'] = true;
        $GLOBALS['intersoccer_test_terms'] = [
            10 => ['name' => 'Basel', 'slug' => 'basel', 'taxonomy' => 'pa_venue'],
            20 => ['name' => 'Bale', 'slug' => 'bale', 'taxonomy' => 'pa_venue'],
            30 => ['name' => 'Basel DE', 'slug' => 'basel-de', 'taxonomy' => 'pa_venue'],
        ];
        $GLOBALS['intersoccer_test_wpml_term_id_for_current_lang'] = static function (int $termId): int {
            if (!in_array($termId, self::TERM_IN_LANG, true)) {
                return $termId;
            }
            $lang = (string) ($GLOBALS['intersoccer_test_wpml_current_language'] ?? '');
            return self::TERM_IN_LANG[$lang] ?? $termId;
        };
        $langs = $productLang === '' ? [] : [self::PRODUCT_ID => $productLang];
        $GLOBALS['intersoccer_test_attr_guard_product_langs'] = $langs;
        unset($GLOBALS['intersoccer_attr_lang_guard_restore_lang']);

        MockFilters::$filters['wpml_current_language'] = static function ($value) {
            return $GLOBALS['intersoccer_test_wpml_current_language'] ?? $value;
        };
        MockFilters::$filters['wpml_post_language_details'] = static function ($value, $productId) {
            $map = $GLOBALS['intersoccer_test_attr_guard_product_langs'] ?? [];
            $productId = (int) $productId;
            if (!isset($map[$productId]) || $map[$productId] === '') {
                return $value;
            }
            return ['language_code' => (string) $map[$productId]];
        };

        $_REQUEST = ['action' => $action];
        $_POST = ['action' => $action];
        if ($requestKey !== '') {
            $_REQUEST[$requestKey] = (string) self::PRODUCT_ID;
            $_POST[$requestKey] = (string) self::PRODUCT_ID;
        }
    }
}
