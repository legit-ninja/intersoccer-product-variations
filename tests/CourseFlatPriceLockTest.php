<?php
/**
 * A course variation can be set to charge its regular price only.
 *
 * Covers the pricing calculator guard, the cart reapply helper, the stored flag
 * on save, and the WPML copy sync. With the flag off nothing changes.
 */

use PHPUnit\Framework\TestCase;

class CourseFlatPriceLockProduct
{
    private $id;
    private $attributes;
    private $parent_id;

    public function __construct(int $id, array $attributes, int $parent_id)
    {
        $this->id = $id;
        $this->attributes = $attributes;
        $this->parent_id = $parent_id;
    }

    public function get_id() { return $this->id; }
    public function get_attributes() { return $this->attributes; }
    public function get_parent_id() { return $this->parent_id; }
    public function is_type($type) { return false; }
    public function get_children() { return []; }
}

class CourseFlatPriceLockPricedProduct
{
    public function get_price() { return 325.00; }
}

class CourseFlatPriceLockTest extends TestCase
{
    private const PRODUCT_ID = 71000;
    private const EN_ID = 71001;
    private const FR_ID = 71002;
    private const DE_ID = 71003;
    private const COURSE_TERM = 71010;

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__) . '/includes/admin-product-fields.php';
        if (!function_exists('wc_delete_product_transients')) {
            function wc_delete_product_transients($product_id = 0) {
                unset($product_id);
                return true;
            }
        }
        MockFilters::reset();
        MockMetaData::reset();
        InterSoccer_Course::reset_runtime_cache();
        InterSoccer_Course_Meta_Repository::reset_runtime_state();
        $_POST = [];
        $GLOBALS['mock_wc_get_product'] = null;
    }

    protected function tearDown(): void
    {
        MockFilters::reset();
        MockMetaData::reset();
        InterSoccer_Course::reset_runtime_cache();
        $_POST = [];
        $GLOBALS['mock_wc_get_product'] = null;
        unset(
            $GLOBALS['intersoccer_test_products'][self::EN_ID],
            $GLOBALS['intersoccer_test_terms'][self::COURSE_TERM]
        );
        parent::tearDown();
    }

    /** Started course, ten of twelve sessions left, session rate set. */
    private function seedStartedCourse(int $variation_id, $lock, $session_rate = 27): void
    {
        update_post_meta($variation_id, 'attribute_pa_course-day', 'monday');
        update_post_meta($variation_id, '_course_start_date', date('Y-m-d', strtotime('-2 weeks')));
        update_post_meta($variation_id, '_course_total_weeks', 12);
        update_post_meta($variation_id, '_course_weekly_discount', $session_rate);
        update_post_meta($variation_id, '_course_holiday_dates', []);
        if ($lock !== null) {
            update_post_meta($variation_id, '_course_lock_full_price', $lock);
        }
        $product = new CourseFlatPriceLockPricedProduct();
        $GLOBALS['mock_wc_get_product'] = static function () use ($product) {
            return $product;
        };
    }

    public function testLockedStartedCourseKeepsTheRegularPrice(): void
    {
        $this->seedStartedCourse(self::EN_ID, 'yes');
        $this->assertEquals(325.00, InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::EN_ID));
    }

    public function testLockedCourseIgnoresASessionRateOfZeroToo(): void
    {
        $this->seedStartedCourse(self::EN_ID, 'yes', 0);
        $this->assertEquals(325.00, InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::EN_ID));
    }

    public function testFlagOffOrMissingStillReducesTheLatePrice(): void
    {
        foreach (['no', null] as $flag) {
            InterSoccer_Course::reset_runtime_cache();
            MockMetaData::reset();
            $this->seedStartedCourse(self::EN_ID, $flag);
            $remaining = InterSoccer_Course::calculate_remaining_sessions(self::EN_ID, 12);
            $this->assertLessThan(12, $remaining);
            $this->assertEqualsWithDelta(
                round(27 * $remaining, 2),
                InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::EN_ID),
                0.01,
                'Flag ' . var_export($flag, true) . ' must keep session-rate pricing'
            );
        }
    }

    public function testFlagOffWithoutSessionRateStillScalesTheRegularPrice(): void
    {
        $this->seedStartedCourse(self::EN_ID, 'no', 0);
        $remaining = InterSoccer_Course::calculate_remaining_sessions(self::EN_ID, 12);
        $this->assertEqualsWithDelta(
            round(325 * ($remaining / 12), 2),
            InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::EN_ID),
            0.01
        );
    }

    public function testFutureCourseIsTheRegularPriceWithOrWithoutTheFlag(): void
    {
        foreach (['yes', 'no'] as $flag) {
            InterSoccer_Course::reset_runtime_cache();
            $this->seedStartedCourse(self::EN_ID, $flag);
            update_post_meta(self::EN_ID, '_course_start_date', date('Y-m-d', strtotime('+3 weeks')));
            $this->assertEquals(325.00, InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::EN_ID));
        }
    }

    public function testTurningTheFlagOffAgainRestoresLatePricingWithoutStaleCache(): void
    {
        $this->seedStartedCourse(self::EN_ID, 'yes');
        $this->assertEquals(325.00, InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::EN_ID));
        update_post_meta(self::EN_ID, '_course_lock_full_price', 'no');
        $this->assertLessThan(325.00, InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::EN_ID));
        update_post_meta(self::EN_ID, '_course_lock_full_price', 'yes');
        $this->assertEquals(325.00, InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::EN_ID));
    }

    public function testLockedCalculatorStillReportsRemainingSessions(): void
    {
        $this->seedStartedCourse(self::EN_ID, 'yes');
        $repository = new InterSoccer_Course_Meta_Repository();
        $context = $repository->build_context(self::PRODUCT_ID, self::EN_ID);
        $this->assertTrue($context->is_full_price_locked());
        $calculator = new InterSoccer_Course_Pricing_Calculator(new InterSoccer_Course_Schedule_Calculator());
        $result = $calculator->calculate_price($context, null, date('Y-m-d'));
        $this->assertSame('lock_full_price', $result['guard']);
        $this->assertEquals(325.00, $result['price']);
        $this->assertGreaterThan(0, $result['remaining_sessions']);
        $this->assertLessThan(12, $result['remaining_sessions']);
    }

    public function testHelperReadsOnlyTheYesValue(): void
    {
        update_post_meta(self::EN_ID, '_course_lock_full_price', 'no');
        $this->assertFalse(intersoccer_course_price_is_locked(self::EN_ID));
        update_post_meta(self::EN_ID, '_course_lock_full_price', '');
        $this->assertFalse(intersoccer_course_price_is_locked(self::EN_ID));
        $this->assertFalse(intersoccer_course_price_is_locked(0));
        update_post_meta(self::EN_ID, '_course_lock_full_price', 'yes');
        $this->assertTrue(intersoccer_course_price_is_locked(self::EN_ID));
    }

    public function testCartLineFromBeforeTheLockIsPutBackToTheRegularPrice(): void
    {
        $this->seedStartedCourse(self::EN_ID, 'yes');
        $line = ['product_id' => self::PRODUCT_ID, 'variation_id' => self::EN_ID, 'base_price' => 270.00];
        $this->assertEquals(325.00, intersoccer_locked_course_cart_item_price($line));
    }

    public function testCartLineOfAnUnlockedOrNonCourseVariationIsLeftAlone(): void
    {
        $this->seedStartedCourse(self::EN_ID, 'no');
        $line = ['product_id' => self::PRODUCT_ID, 'variation_id' => self::EN_ID, 'base_price' => 270.00];
        $this->assertFalse(intersoccer_locked_course_cart_item_price($line));
        $this->assertFalse(intersoccer_locked_course_cart_item_price(['product_id' => self::PRODUCT_ID, 'variation_id' => 0]));
    }

    /** Wire the WPML mocks: EN original with FR and DE copies. */
    private function installWpml(): void
    {
        if (!defined('ICL_SITEPRESS_VERSION')) {
            define('ICL_SITEPRESS_VERSION', 'test');
        }
        MockFilters::$filters['wpml_active_languages'] = static function () {
            return ['en' => [], 'fr' => [], 'de' => []];
        };
        MockFilters::$filters['wpml_current_language'] = static function () {
            return 'en';
        };
        MockFilters::$filters['wpml_default_language'] = static function () {
            return 'en';
        };
        MockFilters::$filters['wpml_element_language_code'] = static function () {
            return 'en';
        };
        MockFilters::$filters['wpml_object_id'] = static function ($id, $type = null, $return_original = null, $lang = null) {
            unset($type, $return_original);
            $map = [
                'en' => CourseFlatPriceLockTest::EN_ID_PUBLIC,
                'fr' => CourseFlatPriceLockTest::FR_ID_PUBLIC,
                'de' => CourseFlatPriceLockTest::DE_ID_PUBLIC,
            ];
            return $map[$lang] ?? $id;
        };
    }

    public const EN_ID_PUBLIC = 71001;
    public const FR_ID_PUBLIC = 71002;
    public const DE_ID_PUBLIC = 71003;

    private function seedCourseProduct(): void
    {
        $GLOBALS['intersoccer_test_terms'][self::COURSE_TERM] = [
            'name' => 'Course',
            'slug' => 'course',
            'taxonomy' => 'pa_activity-type',
        ];
        $GLOBALS['intersoccer_test_products'][self::EN_ID] = new CourseFlatPriceLockProduct(
            self::EN_ID,
            ['pa_activity-type' => 'course'],
            self::PRODUCT_ID
        );
        update_post_meta(self::EN_ID, 'attribute_pa_course-day', 'monday');
        update_post_meta(self::EN_ID, '_course_start_date', '2026-11-23');
        update_post_meta(self::EN_ID, '_course_holiday_dates', []);
    }

    private function postCourseForm(string $lock_state): void
    {
        $_POST['_course_start_date'] = [0 => '23/11/2026'];
        $_POST['_course_total_weeks'] = [0 => '12'];
        $_POST['_course_weekly_discount'] = [0 => '27'];
        if ($lock_state === 'yes') {
            $_POST['_course_lock_full_price'] = [0 => 'yes'];
        }
    }

    public function testSavingWithTheBoxTickedStoresYesAndSyncsToFrenchAndGerman(): void
    {
        $this->installWpml();
        $this->seedCourseProduct();
        $this->postCourseForm('yes');

        intersoccer_save_course_variation_fields(self::EN_ID, 0);

        $this->assertSame('yes', get_post_meta(self::EN_ID, '_course_lock_full_price', true));
        $this->assertSame('yes', get_post_meta(self::FR_ID, '_course_lock_full_price', true));
        $this->assertSame('yes', get_post_meta(self::DE_ID, '_course_lock_full_price', true));
        $this->assertTrue(intersoccer_course_price_is_locked(self::FR_ID));
        $this->assertTrue(intersoccer_course_price_is_locked(self::DE_ID));
    }

    public function testSavingWithTheBoxClearedTurnsItOffEverywhere(): void
    {
        $this->installWpml();
        $this->seedCourseProduct();
        foreach ([self::EN_ID, self::FR_ID, self::DE_ID] as $id) {
            update_post_meta($id, '_course_lock_full_price', 'yes');
        }
        $this->postCourseForm('no');

        intersoccer_save_course_variation_fields(self::EN_ID, 0);

        $this->assertSame('no', get_post_meta(self::EN_ID, '_course_lock_full_price', true));
        $this->assertSame('no', get_post_meta(self::FR_ID, '_course_lock_full_price', true));
        $this->assertSame('no', get_post_meta(self::DE_ID, '_course_lock_full_price', true));
    }

    public function testASaveThatOmitsTheCourseFieldsLeavesTheFlagAlone(): void
    {
        $this->installWpml();
        $this->seedCourseProduct();
        update_post_meta(self::EN_ID, '_course_lock_full_price', 'yes');
        $_POST = [];

        // The save path already reads its sync arguments before they are set when nothing is
        // posted (existing behaviour, not part of this change), so ignore those two warnings here.
        set_error_handler(static function () {
            return true;
        }, E_WARNING);
        try {
            intersoccer_save_course_variation_fields(self::EN_ID, 0);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('yes', get_post_meta(self::EN_ID, '_course_lock_full_price', true));
    }

    public function testTranslatedCopyWithoutItsOwnValueFollowsTheOriginal(): void
    {
        $this->installWpml();
        $this->seedStartedCourse(self::EN_ID, 'yes');
        // French copy has the schedule but never received the flag.
        update_post_meta(self::FR_ID, 'attribute_pa_course-day', 'monday');
        update_post_meta(self::FR_ID, '_course_start_date', date('Y-m-d', strtotime('-2 weeks')));
        update_post_meta(self::FR_ID, '_course_total_weeks', 12);
        update_post_meta(self::FR_ID, '_course_weekly_discount', 27);
        update_post_meta(self::FR_ID, '_course_holiday_dates', []);

        $this->assertTrue(intersoccer_course_price_is_locked(self::FR_ID));
        $this->assertEquals(325.00, InterSoccer_Course::calculate_price(self::PRODUCT_ID, self::FR_ID));
    }

    public function testFlagIsListedForWpmlCopyAndProgramDuplicate(): void
    {
        $this->assertStringContainsString(
            '<custom-field action="copy">_course_lock_full_price</custom-field>',
            file_get_contents(dirname(__DIR__) . '/wpml-config.xml')
        );
        require_once dirname(__DIR__) . '/includes/woocommerce/attribute-registry.php';
        $this->assertContains('_course_lock_full_price', intersoccer_pm_duplicate_variation_meta_keys('course'));
        $this->assertNotContains('_course_lock_full_price', intersoccer_pm_duplicate_variation_meta_keys('camp'));
    }

    public function testProductPageScriptSkipsTheLateStartRescaleWhenLocked(): void
    {
        $source = file_get_contents(dirname(__DIR__) . '/includes/woocommerce/cart-calculations.php');
        $this->assertStringContainsString("\$variation_data['intersoccer_lock_full_price']", $source);
        $guard = strpos($source, 'variation.intersoccer_lock_full_price');
        $rescale = strpos($source, '(basePrice / totalSessions) * remainingSessions');
        $this->assertNotFalse($guard);
        $this->assertNotFalse($rescale);
        $this->assertLessThan($rescale, $guard, 'The lock check must come before the JS rescale');
    }
}
