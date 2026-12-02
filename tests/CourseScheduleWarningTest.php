<?php
/**
 * Non-blocking course schedule warnings on variation save.
 */

use PHPUnit\Framework\TestCase;

class CourseScheduleWarningTest extends TestCase
{
    private const COURSE_ID = 88010;
    private const CAMP_ID = 88011;
    private const PARENT_ID = 88012;
    private const COURSE_TERM = 88001;
    private const CAMP_TERM = 88002;

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__) . '/includes/woocommerce/product-camp.php';
        require_once dirname(__DIR__) . '/includes/admin-product-fields.php';
        $GLOBALS['intersoccer_course_schedule_warnings'] = [];
        $GLOBALS['intersoccer_test_meta_write_log'] = [];
        $GLOBALS['intersoccer_test_doing_ajax'] = false;
        $GLOBALS['intersoccer_test_is_admin'] = false;
        unset($_GET['intersoccer_course_schedule_warning']);
        $this->rememberProduct(self::COURSE_ID, 'course', 0);
        $this->rememberProduct(self::CAMP_ID, 'camp', 0);
        $GLOBALS['intersoccer_test_terms'][self::COURSE_TERM] = [
            'name' => 'Course',
            'slug' => 'course',
            'taxonomy' => 'pa_activity-type',
        ];
        $GLOBALS['intersoccer_test_terms'][self::CAMP_TERM] = [
            'name' => 'Camp',
            'slug' => 'camp',
            'taxonomy' => 'pa_activity-type',
        ];
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['intersoccer_test_products'][self::COURSE_ID],
            $GLOBALS['intersoccer_test_products'][self::CAMP_ID],
            $GLOBALS['intersoccer_test_products'][self::PARENT_ID],
            $GLOBALS['intersoccer_test_terms'][self::COURSE_TERM],
            $GLOBALS['intersoccer_test_terms'][self::CAMP_TERM],
            $GLOBALS['intersoccer_course_schedule_warnings'],
            $GLOBALS['intersoccer_test_meta_write_log'],
            $GLOBALS['intersoccer_test_doing_ajax'],
            $GLOBALS['intersoccer_test_is_admin']
        );
        unset(
            $_GET['intersoccer_course_schedule_warning'],
            $_POST['_course_start_date'],
            $_POST['_course_total_weeks'],
            $_POST['_course_weekly_discount']
        );
        parent::tearDown();
    }

    public function testMatchingStartWeekdayProducesNoWarning(): void
    {
        $this->assertSame([], $this->warnings('monday', '2026-01-05', '2026-01-26', []));
    }

    public function testStartWeekdayMismatchNamesExpectedWeekday(): void
    {
        $warnings = $this->warnings('monday', '2026-01-06', '2026-01-26', []);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('88010', $warnings[0]);
        $this->assertStringContainsString('06/01/2026', $warnings[0]);
        $this->assertStringContainsString('Monday', $warnings[0]);
        $this->assertStringContainsString('does not fall on a Monday', $warnings[0]);
    }

    public function testHolidayOnADifferentWeekdayWarnsOnce(): void
    {
        $warnings = $this->warnings('monday', '2026-01-05', '2026-01-26', ['2026-01-07', '2026-01-07']);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('07/01/2026', $warnings[0]);
        $this->assertStringContainsString('Monday', $warnings[0]);
        $this->assertSame(1, substr_count($warnings[0], '07/01/2026'));
    }

    public function testHolidayOutsideStartAndEndWarns(): void
    {
        $warnings = $this->warnings('monday', '2026-01-05', '2026-01-26', ['2025-12-29', '2026-02-02']);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('29/12/2025', $warnings[0]);
        $this->assertStringContainsString('02/02/2026', $warnings[0]);
        $this->assertStringContainsString('05/01/2026 to 26/01/2026', $warnings[0]);
    }

    public function testHolidayOnTheCourseDayInsideTheRangeIsQuiet(): void
    {
        $this->assertSame([], $this->warnings('monday', '2026-01-05', '2026-01-26', ['2026-01-12']));
    }

    public function testEmptyValuesProduceNoWarning(): void
    {
        $this->assertSame([], intersoccer_course_schedule_warnings('88010', '', '', '', []));
        $this->assertSame([], intersoccer_course_schedule_warnings('88010', null, null, null, null));
        $this->assertSame([], $this->warnings('monday', '', '', []));
        $this->assertSame([], $this->warnings('', '2026-01-05', '2026-01-26', ['2026-01-07']));
    }

    public function testUnparseableDateAndUnknownDayProduceNoWarning(): void
    {
        $this->assertSame([], $this->warnings('funday', '2026-01-06', '2026-01-26', ['2026-01-07']));
        $this->assertSame([], $this->warnings('monday', '2026-02-31', '2026-13-01', ['not-a-date', '31/02/2026']));
        $this->assertSame([], $this->warnings('monday', '2026-01-05', '2026-01-26', ['2026-02-31', '06/01/2026']));
    }

    public function testFrenchAndGermanCourseDayNames(): void
    {
        $this->assertSame([], $this->warnings('mercredi', '2026-01-07', '2026-01-28', ['2026-01-14']));
        $wednesday = $this->warnings('Mercredi', '2026-01-05', '2026-01-28', []);
        $this->assertCount(1, $wednesday);
        $this->assertStringContainsString('Wednesday', $wednesday[0]);

        $this->assertSame([], $this->warnings('dienstag', '2026-01-06', '2026-01-27', ['2026-01-13']));
        $tuesday = $this->warnings('DIENSTAG', '2026-01-05', '2026-01-27', ['2026-01-08']);
        $this->assertCount(1, $tuesday);
        $this->assertStringContainsString('Tuesday', $tuesday[0]);
        $this->assertStringContainsString('08/01/2026', $tuesday[0]);
    }

    public function testWarningPathDoesNotWriteOrBlockSaving(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-01-07', '2025-12-29']);
        $meta_before = MockMetaData::$data;
        $terms_before = $GLOBALS['intersoccer_test_product_terms'] ?? null;
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        $result = intersoccer_flag_course_schedule_warnings(self::COURSE_ID, 0);

        $this->assertNull($result);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
        $this->assertSame($meta_before, MockMetaData::$data);
        $this->assertSame($terms_before, $GLOBALS['intersoccer_test_product_terms'] ?? null);
        $queued = $GLOBALS['intersoccer_course_schedule_warnings'];
        $this->assertCount(1, $queued);
        $this->assertStringContainsString('Monday', $queued[0]);
    }

    public function testCampVariationDoesNothing(): void
    {
        update_post_meta(self::CAMP_ID, 'attribute_pa_course-day', 'monday');
        update_post_meta(self::CAMP_ID, '_course_start_date', '2026-01-06');
        update_post_meta(self::CAMP_ID, '_end_date', '2026-01-26');
        update_post_meta(self::CAMP_ID, '_course_holiday_dates', ['2026-01-07']);
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        $result = intersoccer_flag_course_schedule_warnings(self::CAMP_ID, 0);

        $this->assertNull($result);
        $this->assertSame([], $GLOBALS['intersoccer_course_schedule_warnings']);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testParentCourseAttributeIsRecognized(): void
    {
        $this->rememberParentCourse(self::PARENT_ID);
        $GLOBALS['intersoccer_test_products'][self::COURSE_ID] = new CourseScheduleWarningProduct(self::COURSE_ID, [], self::PARENT_ID);
        update_post_meta(self::COURSE_ID, 'attribute_pa_course-day', 'monday');
        update_post_meta(self::COURSE_ID, '_course_start_date', '2026-01-06');
        update_post_meta(self::COURSE_ID, '_end_date', '2026-01-26');
        update_post_meta(self::COURSE_ID, '_course_holiday_dates', []);
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        intersoccer_flag_course_schedule_warnings(self::COURSE_ID, 0);

        $this->assertCount(1, $GLOBALS['intersoccer_course_schedule_warnings']);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testAjaxSaveShowsWarningNoticeAndDoesNotUseAnError(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-01-07']);
        $GLOBALS['intersoccer_test_doing_ajax'] = true;
        intersoccer_flag_course_schedule_warnings(self::COURSE_ID, 0);

        ob_start();
        intersoccer_echo_course_schedule_warnings(self::PARENT_ID);
        $html = ob_get_clean();

        $this->assertStringContainsString('notice-warning', $html);
        $this->assertStringContainsString('06/01/2026', $html);
        $this->assertStringContainsString('07/01/2026', $html);
        $this->assertStringNotContainsString('class="error', $html);
        $this->assertSame([], $GLOBALS['intersoccer_course_schedule_warnings']);
    }

    public function testProductUpdateRedirectCarriesTheWarningWithoutWriting(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-02-02']);
        $GLOBALS['intersoccer_test_meta_write_log'] = [];
        intersoccer_flag_course_schedule_warnings(self::COURSE_ID, 0);

        $location = intersoccer_course_schedule_warning_redirect('post.php?post=1&action=edit');

        $this->assertStringContainsString('intersoccer_course_schedule_warning=', $location);
        $this->assertStringContainsString(rawurlencode('Monday'), $location);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
        $this->assertSame([], $GLOBALS['intersoccer_course_schedule_warnings']);
    }

    public function testRedirectNoticeEscapesTheMessage(): void
    {
        $GLOBALS['intersoccer_test_is_admin'] = true;
        $_GET['intersoccer_course_schedule_warning'] = '<script>alert(1)</script>';

        ob_start();
        intersoccer_admin_notice_course_schedule_warning();
        $html = ob_get_clean();

        $this->assertStringContainsString('notice-warning', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testParentCourseAttributeObjectIsRecognized(): void
    {
        $this->rememberParentCourseObject(self::PARENT_ID);
        $GLOBALS['intersoccer_test_products'][self::COURSE_ID] = new CourseScheduleWarningProduct(self::COURSE_ID, [], self::PARENT_ID);
        update_post_meta(self::COURSE_ID, 'attribute_pa_course-day', 'monday');
        update_post_meta(self::COURSE_ID, '_course_start_date', '2026-01-06');
        update_post_meta(self::COURSE_ID, '_end_date', '2026-01-26');
        update_post_meta(self::COURSE_ID, '_course_holiday_dates', []);
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        intersoccer_flag_course_schedule_warnings(self::COURSE_ID, 0);

        $this->assertCount(1, $GLOBALS['intersoccer_course_schedule_warnings']);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testCourseSaveStillCompletesWhenTheScheduleDoesNotMatch(): void
    {
        if (!function_exists('wc_delete_product_transients')) {
            function wc_delete_product_transients($product_id = 0) {
                unset($product_id);
                return true;
            }
        }
        $this->seedCourseMeta('monday', '2026-01-05', '2026-01-26', []);
        $_POST['_course_start_date'] = [0 => '06/01/2026'];
        $_POST['_course_total_weeks'] = [0 => '4'];
        $_POST['_course_weekly_discount'] = [0 => '0'];

        intersoccer_save_course_variation_fields(self::COURSE_ID, 0);
        intersoccer_flag_course_schedule_warnings(self::COURSE_ID, 0);

        $this->assertSame('2026-01-06', get_post_meta(self::COURSE_ID, '_course_start_date', true));
        $queued = $GLOBALS['intersoccer_course_schedule_warnings'];
        $this->assertCount(1, $queued);
        $this->assertStringContainsString('does not fall on a Monday', $queued[0]);
    }

    /**
     * @param mixed $day
     * @param mixed $start
     * @param mixed $end
     * @param mixed $holidays
     * @return array<int,string>
     */
    private function warnings($day, $start, $end, $holidays): array
    {
        return intersoccer_course_schedule_warnings('88010', $day, $start, $end, $holidays);
    }

    private function seedCourseMeta($day, $start, $end, array $holidays): void
    {
        update_post_meta(self::COURSE_ID, 'attribute_pa_course-day', $day);
        update_post_meta(self::COURSE_ID, '_course_start_date', $start);
        update_post_meta(self::COURSE_ID, '_end_date', $end);
        update_post_meta(self::COURSE_ID, '_course_holiday_dates', $holidays);
    }

    private function rememberProduct(int $id, string $activity_slug, int $parent_id): void
    {
        $GLOBALS['intersoccer_test_products'][$id] = new CourseScheduleWarningProduct(
            $id,
            ['pa_activity-type' => $activity_slug],
            $parent_id
        );
    }

    private function rememberParentCourse(int $parent_id): void
    {
        $GLOBALS['intersoccer_test_products'][$parent_id] = new CourseScheduleWarningProduct(
            $parent_id,
            ['pa_activity-type' => ['options' => [self::COURSE_TERM]]],
            0
        );
    }

    private function rememberParentCourseObject(int $parent_id): void
    {
        $GLOBALS['intersoccer_test_products'][$parent_id] = new CourseScheduleWarningProduct(
            $parent_id,
            ['pa_activity-type' => new CourseScheduleWarningAttribute(self::COURSE_TERM)],
            0
        );
    }
}

class CourseScheduleWarningAttribute implements ArrayAccess
{
    private $options;

    public function __construct(int $term_id)
    {
        $this->options = [$term_id];
    }

    public function offsetExists(mixed $offset): bool
    {
        return $offset === 'options';
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $offset === 'options' ? $this->options : null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
    }

    public function offsetUnset(mixed $offset): void
    {
    }
}

class CourseScheduleWarningProduct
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

    public function get_id()
    {
        return $this->id;
    }

    public function get_attributes()
    {
        return $this->attributes;
    }

    public function get_parent_id()
    {
        return $this->parent_id;
    }
}
