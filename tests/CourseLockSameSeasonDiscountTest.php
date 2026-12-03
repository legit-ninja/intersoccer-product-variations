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

class CourseLockSameSeasonDiscountTest extends TestCase
{
    private const PARENT_ID = 73001;
    private const CHEAP_ID = 73002;
    private const MID_ID = 73003;
    private const EXPENSIVE_ID = 73004;
    private const SIBLING_ID = 73005;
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
        ];
        $days = [
            self::CHEAP_ID => 'monday',
            self::MID_ID => 'wednesday',
            self::EXPENSIVE_ID => 'tuesday',
            self::SIBLING_ID => 'friday',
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
        return new class($lines) {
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
}
