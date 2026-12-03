<?php
/**
 * A course set to charge the full course price is excluded from the
 * same-season course discount. Other combo rates are left as they are.
 */

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/tests/bootstrap.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/woocommerce/product-types.php';
require_once dirname(__DIR__) . '/includes/woocommerce/product-camp.php';
require_once dirname(__DIR__) . '/includes/woocommerce/product-course.php';
require_once dirname(__DIR__) . '/includes/woocommerce/attribute-registry.php';
require_once dirname(__DIR__) . '/includes/woocommerce/order-meta-contract.php';
require_once dirname(__DIR__) . '/includes/woocommerce/discounts.php';

if (!function_exists('icl_t')) {
    function icl_t($context, $name, $string) {
        unset($context, $name);
        return $string;
    }
}
require_once dirname(__DIR__) . '/includes/language-helpers.php';

if (!function_exists('intersoccer_get_discount_message')) {
    function intersoccer_get_discount_message($key, $context = 'cart_message', $fallback = '') {
        unset($key, $context);
        return $fallback;
    }
}

if (!class_exists('WC_Cart', false)) {
    class WC_Cart {
    }
}

class CourseLockSameSeasonTestCart extends WC_Cart
{
    public $cart_contents;

    public function __construct($lines)
    {
        $this->cart_contents = $lines;
    }

    public function get_cart()
    {
        return $this->cart_contents;
    }

    public function get_applied_coupons()
    {
        return [];
    }

    public function is_empty()
    {
        return empty($this->cart_contents);
    }
}

class CourseLockSameSeasonDiscountTest extends TestCase
{
    private const PARENT_ID = 73001;
    private const CHEAP_ID = 73002;
    private const MID_ID = 73003;
    private const EXPENSIVE_ID = 73004;
    private const SIBLING_ID = 73005;
    private const FR_EXPENSIVE_ID = 73006;
    public const FR_EXPENSIVE_ID_PUBLIC = 73006;
    public const EN_EXPENSIVE_ID_PUBLIC = 73004;
    private const CHEAP_PRICE = 200.0;
    private const MID_PRICE = 250.0;
    private const EXPENSIVE_PRICE = 325.0;
    private const SAME_SEASON_RATE = 0.50;
    private const SIBLING_RATE = 0.20;
    private const SAME_SEASON_NOTE = '50% Same Season Course Discount';

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['intersoccer_test_options'] = [];
        $GLOBALS['intersoccer_test_is_admin'] = false;
        unset(
            $GLOBALS['intersoccer_test_user_id'],
            $GLOBALS['intersoccer_test_orders'],
            $GLOBALS['intersoccer_test_wc_get_orders'],
            $GLOBALS['intersoccer_test_product_type']
        );
        $GLOBALS['intersoccer_test_product_type'] = 'course';
        MockMetaData::$data = [];
        MockFilters::reset();
        if (class_exists('InterSoccer_Course')) {
            InterSoccer_Course::reset_runtime_cache();
        }
        if (class_exists('InterSoccer_Course_Meta_Repository')) {
            InterSoccer_Course_Meta_Repository::reset_runtime_state();
        }

        $GLOBALS['intersoccer_wc_get_product_callback'] = static function ($id) {
            return CourseLockSameSeasonDiscountTest::fixtureProduct((int) $id);
        };
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['intersoccer_test_options'],
            $GLOBALS['intersoccer_test_is_admin'],
            $GLOBALS['intersoccer_wc_get_product_callback'],
            $GLOBALS['intersoccer_test_product_type'],
            $GLOBALS['intersoccer_test_orders'],
            $GLOBALS['intersoccer_test_wc_get_orders']
        );
        MockMetaData::$data = [];
        MockFilters::reset();
        if (class_exists('InterSoccer_Course')) {
            InterSoccer_Course::reset_runtime_cache();
        }
        parent::tearDown();
    }

    public static function fixtureProduct(int $id): object
    {
        $parent = ($id === self::PARENT_ID) ? 0 : self::PARENT_ID;
        $prices = [
            self::CHEAP_ID => self::CHEAP_PRICE,
            self::MID_ID => self::MID_PRICE,
            self::EXPENSIVE_ID => self::EXPENSIVE_PRICE,
            self::SIBLING_ID => self::EXPENSIVE_PRICE,
            self::FR_EXPENSIVE_ID => self::EXPENSIVE_PRICE,
        ];
        $days = [
            self::CHEAP_ID => 'monday',
            self::MID_ID => 'wednesday',
            self::EXPENSIVE_ID => 'tuesday',
            self::SIBLING_ID => 'friday',
            self::FR_EXPENSIVE_ID => 'tuesday',
        ];
        $price = $prices[$id] ?? 0.0;
        $day = $days[$id] ?? '';
        return new class($id, $parent, $price, $day) {
            private $id;
            private $parent;
            private $price;
            private $day;

            public function __construct($id, $parent, $price, $day)
            {
                $this->id = $id;
                $this->parent = $parent;
                $this->price = (float) $price;
                $this->day = (string) $day;
            }

            public function get_id()
            {
                return $this->id;
            }

            public function get_parent_id()
            {
                return $this->parent;
            }

            public function get_price()
            {
                return $this->price;
            }

            public function get_attributes()
            {
                return [];
            }

            public function get_attribute($n)
            {
                if ($n === 'pa_course-day' || $n === 'course-day') {
                    return $this->day;
                }
                return '';
            }

            public function is_type($t)
            {
                return false;
            }
        };
    }

    private function makePriceData(float $base): object
    {
        return new class($base) {
            private $p;
            public function __construct($p)
            {
                $this->p = (float) $p;
            }
            public function get_price()
            {
                return $this->p;
            }
            public function set_price($p)
            {
                $this->p = (float) $p;
            }
        };
    }

    private function courseLine(int $variation_id, float $price, string $player_key, string $attendee = 'Student'): array
    {
        return [
            'product_id' => self::PARENT_ID,
            'variation_id' => $variation_id,
            'quantity' => 1,
            'assigned_player_id' => $player_key,
            'assigned_attendee' => $attendee,
            'base_price' => $price,
            'data' => $this->makePriceData($price),
        ];
    }

    private function makeCart(array $lines): object
    {
        return new CourseLockSameSeasonTestCart($lines);
    }

    private function applyTotalsThenNote(object $cart): void
    {
        intersoccer_apply_combo_discounts_to_items($cart);
        intersoccer_attach_same_season_discount_note($cart);
    }

    private function installWpmlFallbackToOriginal(): void
    {
        if (!defined('ICL_SITEPRESS_VERSION')) {
            define('ICL_SITEPRESS_VERSION', 'test');
        }
        MockFilters::$filters['wpml_default_language'] = static function () {
            return 'en';
        };
        MockFilters::$filters['wpml_object_id'] = static function ($id, $type = null, $return_original = null, $lang = null) {
            unset($type, $return_original);
            if ($lang === 'en' && (int) $id === CourseLockSameSeasonDiscountTest::FR_EXPENSIVE_ID_PUBLIC) {
                return CourseLockSameSeasonDiscountTest::EN_EXPENSIVE_ID_PUBLIC;
            }
            return $id;
        };
    }

    private function lock(int $variation_id, string $value = 'yes'): void
    {
        update_post_meta($variation_id, '_course_lock_full_price', $value);
    }

    public function testHelperTreatsOnlyLockedCoursesAsLocked(): void
    {
        $this->lock(self::EXPENSIVE_ID, 'yes');
        $this->lock(self::CHEAP_ID, 'no');
        $this->assertTrue(intersoccer_course_cart_line_is_full_price_locked([
            'variation_id' => self::EXPENSIVE_ID,
            'product_id' => self::PARENT_ID,
        ]));
        $this->assertFalse(intersoccer_course_cart_line_is_full_price_locked([
            'variation_id' => self::CHEAP_ID,
            'product_id' => self::PARENT_ID,
        ]));
        $this->assertFalse(intersoccer_course_cart_line_is_full_price_locked([
            'variation_id' => self::MID_ID,
            'product_id' => self::PARENT_ID,
        ]));
        $this->assertTrue(intersoccer_course_cart_line_is_full_price_locked([
            'item' => [
                'variation_id' => self::EXPENSIVE_ID,
                'product_id' => self::PARENT_ID,
            ],
        ]));
    }

    public function testRecipientSkipsLockedLinesButKeepsThemAsTheFirstCourse(): void
    {
        $cheap = ['variation_id' => self::CHEAP_ID, 'price' => self::CHEAP_PRICE, 'cart_key' => 'cheap'];
        $mid = ['variation_id' => self::MID_ID, 'price' => self::MID_PRICE, 'cart_key' => 'mid'];
        $expensive = ['variation_id' => self::EXPENSIVE_ID, 'price' => self::EXPENSIVE_PRICE, 'cart_key' => 'expensive'];

        $this->assertSame($expensive, intersoccer_same_season_discount_recipient([$cheap, $expensive]));

        $this->lock(self::EXPENSIVE_ID, 'yes');
        $this->assertNull(intersoccer_same_season_discount_recipient([$cheap, $expensive]));

        $this->lock(self::CHEAP_ID, 'yes');
        $this->lock(self::EXPENSIVE_ID, 'no');
        $this->assertSame($expensive, intersoccer_same_season_discount_recipient([$cheap, $expensive]));

        $this->lock(self::CHEAP_ID, 'no');
        $this->lock(self::MID_ID, 'yes');
        $this->lock(self::EXPENSIVE_ID, 'no');
        $this->assertSame($expensive, intersoccer_same_season_discount_recipient([$cheap, $mid, $expensive]));

        $this->assertNull(intersoccer_same_season_discount_recipient([$cheap]));
    }

    public function testTwoUnlockedCoursesStillDiscountTheMoreExpensiveOne(): void
    {
        $cart = $this->makeCart([
            'line-cheap' => $this->courseLine(self::CHEAP_ID, self::CHEAP_PRICE, 'uuid-same'),
            'line-expensive' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-same'),
        ]);
        intersoccer_apply_combo_discounts_to_items($cart);

        $this->assertEqualsWithDelta(self::CHEAP_PRICE, $cart->cart_contents['line-cheap']['data']->get_price(), 0.001);
        $this->assertSame('', $cart->cart_contents['line-cheap']['discount_note'] ?? '');
        $this->assertEqualsWithDelta(
            self::EXPENSIVE_PRICE * (1 - self::SAME_SEASON_RATE),
            $cart->cart_contents['line-expensive']['data']->get_price(),
            0.001
        );
        $this->assertSame(self::SAME_SEASON_NOTE, $cart->cart_contents['line-expensive']['discount_note']);
    }

    public function testLockedExpensiveCourseDoesNotReceiveTheSameSeasonDiscount(): void
    {
        $this->lock(self::EXPENSIVE_ID, 'yes');
        $cart = $this->makeCart([
            'line-cheap' => $this->courseLine(self::CHEAP_ID, self::CHEAP_PRICE, 'uuid-same'),
            'line-expensive' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-same'),
        ]);
        intersoccer_apply_combo_discounts_to_items($cart);

        $this->assertEqualsWithDelta(self::CHEAP_PRICE, $cart->cart_contents['line-cheap']['data']->get_price(), 0.001);
        $this->assertEqualsWithDelta(self::EXPENSIVE_PRICE, $cart->cart_contents['line-expensive']['data']->get_price(), 0.001);
        $this->assertSame('', $cart->cart_contents['line-cheap']['discount_note'] ?? '');
        $this->assertSame('', $cart->cart_contents['line-expensive']['discount_note'] ?? '');
        $this->assertEqualsWithDelta(0, (float) ($cart->cart_contents['line-expensive']['discount_amount'] ?? 0), 0.001);
    }

    public function testLockedCheapCourseStillLetsAnUnlockedSecondCourseBeDiscounted(): void
    {
        $this->lock(self::CHEAP_ID, 'yes');
        $cart = $this->makeCart([
            'line-cheap' => $this->courseLine(self::CHEAP_ID, self::CHEAP_PRICE, 'uuid-same'),
            'line-expensive' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-same'),
        ]);
        intersoccer_apply_combo_discounts_to_items($cart);

        $this->assertEqualsWithDelta(self::CHEAP_PRICE, $cart->cart_contents['line-cheap']['data']->get_price(), 0.001);
        $this->assertSame('', $cart->cart_contents['line-cheap']['discount_note'] ?? '');
        $this->assertEqualsWithDelta(
            self::EXPENSIVE_PRICE * (1 - self::SAME_SEASON_RATE),
            $cart->cart_contents['line-expensive']['data']->get_price(),
            0.001
        );
        $this->assertSame(self::SAME_SEASON_NOTE, $cart->cart_contents['line-expensive']['discount_note']);
    }

    public function testDiscountMovesToTheNextUnlockedCourseWhenTheUsualRecipientIsLocked(): void
    {
        $this->lock(self::MID_ID, 'yes');
        $cart = $this->makeCart([
            'line-cheap' => $this->courseLine(self::CHEAP_ID, self::CHEAP_PRICE, 'uuid-same'),
            'line-mid' => $this->courseLine(self::MID_ID, self::MID_PRICE, 'uuid-same'),
            'line-expensive' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-same'),
        ]);
        intersoccer_apply_combo_discounts_to_items($cart);

        $this->assertEqualsWithDelta(self::CHEAP_PRICE, $cart->cart_contents['line-cheap']['data']->get_price(), 0.001);
        $this->assertEqualsWithDelta(self::MID_PRICE, $cart->cart_contents['line-mid']['data']->get_price(), 0.001);
        $this->assertEqualsWithDelta(
            self::EXPENSIVE_PRICE * (1 - self::SAME_SEASON_RATE),
            $cart->cart_contents['line-expensive']['data']->get_price(),
            0.001
        );
        $this->assertSame('', $cart->cart_contents['line-mid']['discount_note'] ?? '');
        $this->assertSame(self::SAME_SEASON_NOTE, $cart->cart_contents['line-expensive']['discount_note']);
    }

    public function testLockedCourseStillReceivesTheSiblingRate(): void
    {
        $this->lock(self::EXPENSIVE_ID, 'yes');
        $cart = $this->makeCart([
            'line-first' => $this->courseLine(self::CHEAP_ID, 400.0, 'uuid-child-a', 'Alex'),
            'line-locked' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-child-b', 'Blair'),
        ]);
        intersoccer_apply_combo_discounts_to_items($cart);

        $first = $cart->cart_contents['line-first'];
        $locked = $cart->cart_contents['line-locked'];
        $this->assertEqualsWithDelta(400.0, $first['data']->get_price(), 0.001);
        $this->assertEqualsWithDelta(self::EXPENSIVE_PRICE * (1 - self::SIBLING_RATE), $locked['data']->get_price(), 0.001);
        $this->assertEqualsWithDelta(self::EXPENSIVE_PRICE * self::SIBLING_RATE, (float) $locked['discount_amount'], 0.001);
        $this->assertNotFalse(stripos((string) $locked['discount_note'], 'Sibling'));
        $this->assertFalse(stripos((string) ($locked['discount_note'] ?? ''), 'Same Season'));
    }

    public function testRetroactiveSameSeasonBranchSkipsALockedCartLine(): void
    {
        $source = file_get_contents(dirname(__DIR__) . '/includes/woocommerce/discounts.php');
        $case2 = strpos($source, 'Case 2: Only 1 course in cart, but check previous orders for retroactive discount');
        $this->assertNotFalse($case2);
        $lock_guard = strpos($source, 'intersoccer_course_cart_line_is_full_price_locked($item)', $case2);
        $apply = strpos($source, "Applied retroactive", $case2);
        $this->assertNotFalse($lock_guard);
        $this->assertNotFalse($apply);
        $this->assertLessThan($apply, $lock_guard, 'The lock guard must run before a retroactive same-season discount is applied');
    }

    public function testNoteIsNotAddedWhenLockedExpensiveLineIsFirstAndNoDiscountApplies(): void
    {
        $this->lock(self::EXPENSIVE_ID, 'yes');
        $cart = $this->makeCart([
            'line-expensive' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-same'),
            'line-cheap' => $this->courseLine(self::CHEAP_ID, self::CHEAP_PRICE, 'uuid-same'),
        ]);
        $this->applyTotalsThenNote($cart);

        $this->assertEqualsWithDelta(self::EXPENSIVE_PRICE, $cart->cart_contents['line-expensive']['data']->get_price(), 0.001);
        $this->assertEqualsWithDelta(self::CHEAP_PRICE, $cart->cart_contents['line-cheap']['data']->get_price(), 0.001);
        $this->assertSame('', $cart->cart_contents['line-expensive']['discount_note'] ?? '');
        $this->assertSame('', $cart->cart_contents['line-cheap']['discount_note'] ?? '');
        $this->assertEqualsWithDelta(0, (float) ($cart->cart_contents['line-cheap']['discount_amount'] ?? 0), 0.001);
        $this->assertEqualsWithDelta(0, (float) ($cart->cart_contents['line-expensive']['discount_amount'] ?? 0), 0.001);
    }

    public function testNoteFollowsTheDiscountedLineWhenCartOrderDiffersFromPriceOrder(): void
    {
        $cart = $this->makeCart([
            'line-expensive' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-same'),
            'line-cheap' => $this->courseLine(self::CHEAP_ID, self::CHEAP_PRICE, 'uuid-same'),
        ]);
        $this->applyTotalsThenNote($cart);

        $this->assertEqualsWithDelta(self::CHEAP_PRICE, $cart->cart_contents['line-cheap']['data']->get_price(), 0.001);
        $this->assertSame('', $cart->cart_contents['line-cheap']['discount_note'] ?? '');
        $this->assertEqualsWithDelta(
            self::EXPENSIVE_PRICE * (1 - self::SAME_SEASON_RATE),
            $cart->cart_contents['line-expensive']['data']->get_price(),
            0.001
        );
        $this->assertSame(self::SAME_SEASON_NOTE, $cart->cart_contents['line-expensive']['discount_note']);
        $this->assertEqualsWithDelta(
            self::EXPENSIVE_PRICE * self::SAME_SEASON_RATE,
            (float) $cart->cart_contents['line-expensive']['discount_amount'],
            0.001
        );
    }

    public function testTranslatedVariationWithoutOwnFlagFollowsOriginalLockForSameSeason(): void
    {
        $this->installWpmlFallbackToOriginal();
        $this->lock(self::EXPENSIVE_ID, 'yes');
        $this->assertTrue(intersoccer_course_price_is_locked(self::FR_EXPENSIVE_ID));
        $this->assertFalse(get_post_meta(self::FR_EXPENSIVE_ID, '_course_lock_full_price', true) === 'yes');

        $cart = $this->makeCart([
            'line-fr' => $this->courseLine(self::FR_EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-same'),
            'line-cheap' => $this->courseLine(self::CHEAP_ID, self::CHEAP_PRICE, 'uuid-same'),
        ]);
        $this->applyTotalsThenNote($cart);

        $this->assertEqualsWithDelta(self::EXPENSIVE_PRICE, $cart->cart_contents['line-fr']['data']->get_price(), 0.001);
        $this->assertEqualsWithDelta(self::CHEAP_PRICE, $cart->cart_contents['line-cheap']['data']->get_price(), 0.001);
        $this->assertSame('', $cart->cart_contents['line-fr']['discount_note'] ?? '');
        $this->assertSame('', $cart->cart_contents['line-cheap']['discount_note'] ?? '');
    }

    public function testRetroactiveSameSeasonIsNotAppliedToALockedCartLine(): void
    {
        $this->lock(self::EXPENSIVE_ID, 'yes');
        $this->seedPreviousCourseOrder(73101, self::CHEAP_ID, 'monday');
        $cart = $this->makeCart([
            'line-locked' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-retro', 'Student'),
        ]);
        intersoccer_apply_combo_discounts_to_items($cart);

        $this->assertEqualsWithDelta(self::EXPENSIVE_PRICE, $cart->cart_contents['line-locked']['data']->get_price(), 0.001);
        $this->assertSame('', $cart->cart_contents['line-locked']['discount_note'] ?? '');
        $this->assertEqualsWithDelta(0, (float) ($cart->cart_contents['line-locked']['discount_amount'] ?? 0), 0.001);
    }

    public function testRetroactiveSameSeasonStillAppliesToAnUnlockedCartLine(): void
    {
        $this->seedPreviousCourseOrder(73102, self::CHEAP_ID, 'monday');
        $cart = $this->makeCart([
            'line-unlocked' => $this->courseLine(self::EXPENSIVE_ID, self::EXPENSIVE_PRICE, 'uuid-retro', 'Student'),
        ]);
        intersoccer_apply_combo_discounts_to_items($cart);

        $this->assertEqualsWithDelta(
            self::EXPENSIVE_PRICE * (1 - self::SAME_SEASON_RATE),
            $cart->cart_contents['line-unlocked']['data']->get_price(),
            0.001
        );
        $this->assertSame(self::SAME_SEASON_NOTE, $cart->cart_contents['line-unlocked']['discount_note']);
        $this->assertEqualsWithDelta(
            self::EXPENSIVE_PRICE * self::SAME_SEASON_RATE,
            (float) $cart->cart_contents['line-unlocked']['discount_amount'],
            0.001
        );
    }

    private function seedPreviousCourseOrder(int $customer_id, int $prior_variation_id, string $prior_day): void
    {
        $GLOBALS['intersoccer_test_user_id'] = $customer_id;
        $item = new class(self::PARENT_ID, $prior_variation_id, $prior_day) {
            private $parent;
            private $variation;
            public function __construct($parent, $variation, $day)
            {
                unset($day);
                $this->parent = $parent;
                $this->variation = $variation;
            }
            public function get_product_id()
            {
                return $this->parent;
            }
            public function get_variation_id()
            {
                return $this->variation;
            }
            public function get_meta($key, $single = true)
            {
                unset($single);
                $map = [
                    'assigned_player_id' => 'uuid-retro',
                    'assigned_attendee' => 'Student',
                ];
                return $map[$key] ?? '';
            }
            public function get_total()
            {
                return 200.0;
            }
            public function get_quantity()
            {
                return 1;
            }
        };
        $order_id = 920000000 + $customer_id;
        $order = new class($item, $order_id) {
            private $item;
            private $id;
            public function __construct($item, $id)
            {
                $this->item = $item;
                $this->id = $id;
            }
            public function get_id()
            {
                return $this->id;
            }
            public function get_items()
            {
                return [1 => $this->item];
            }
            public function get_date_created()
            {
                return new class {
                    public function format($f)
                    {
                        unset($f);
                        return date('Y-m-d H:i:s', strtotime('-1 month'));
                    }
                };
            }
        };
        $GLOBALS['intersoccer_test_orders'] = [$order_id => $order];
        $GLOBALS['intersoccer_test_wc_get_orders'] = static function ($args = []) {
            unset($args);
            return array_keys($GLOBALS['intersoccer_test_orders'] ?? []);
        };
    }
}
