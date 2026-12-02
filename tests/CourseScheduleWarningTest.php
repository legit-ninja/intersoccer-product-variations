<?php
/**
 * Non-blocking course schedule warnings on variation save.
 */

use PHPUnit\Framework\TestCase;

if (!function_exists('determine_locale')) {
    function determine_locale() {
        global $intersoccer_pv_test_determine_locale;
        return is_string($intersoccer_pv_test_determine_locale) && $intersoccer_pv_test_determine_locale !== ''
            ? $intersoccer_pv_test_determine_locale
            : 'en_US';
    }
}

class CourseScheduleWarningTest extends TestCase
{
    private const COURSE_ID = 88010;
    private const CAMP_ID = 88011;
    private const PARENT_ID = 88012;
    private const COURSE_TERM = 88001;
    private const CAMP_TERM = 88002;

    /** @var array<int,int> */
    private $extraProductIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__) . '/includes/woocommerce/product-camp.php';
        require_once dirname(__DIR__) . '/includes/admin-product-fields.php';
        $GLOBALS['intersoccer_course_schedule_warnings'] = [];
        $GLOBALS['intersoccer_test_meta_write_log'] = [];
        unset($GLOBALS['intersoccer_test_meta_access_log']);
        $GLOBALS['intersoccer_test_doing_ajax'] = false;
        $this->extraProductIds = [];
        $GLOBALS['intersoccer_test_is_admin'] = false;
        $GLOBALS['intersoccer_pv_test_determine_locale'] = 'en_US';
        unset($GLOBALS['intersoccer_test_current_screen'], $GLOBALS['intersoccer_test_user_caps'], $GLOBALS['intersoccer_test_the_id'], $GLOBALS['post']);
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
        foreach ($this->extraProductIds as $extra_id) {
            unset($GLOBALS['intersoccer_test_products'][$extra_id]);
            if (isset(MockMetaData::$data[$extra_id])) {
                unset(MockMetaData::$data[$extra_id]);
            }
        }
        unset(
            $GLOBALS['intersoccer_test_products'][self::COURSE_ID],
            $GLOBALS['intersoccer_test_products'][self::CAMP_ID],
            $GLOBALS['intersoccer_test_products'][self::PARENT_ID],
            $GLOBALS['intersoccer_test_terms'][self::COURSE_TERM],
            $GLOBALS['intersoccer_test_terms'][self::CAMP_TERM],
            $GLOBALS['intersoccer_course_schedule_warnings'],
            $GLOBALS['intersoccer_test_meta_write_log'],
            $GLOBALS['intersoccer_test_meta_access_log'],
            $GLOBALS['intersoccer_test_doing_ajax'],
            $GLOBALS['intersoccer_test_is_admin'],
            $GLOBALS['intersoccer_test_current_screen'],
            $GLOBALS['intersoccer_test_user_caps'],
            $GLOBALS['intersoccer_test_the_id'],
            $GLOBALS['post'],
            $GLOBALS['intersoccer_pv_test_determine_locale']
        );
        unset(MockFilters::$filters['gettext_intersoccer-product-variations']);
        unset(MockFilters::$filters['ngettext_intersoccer-product-variations']);
        unset(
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

    public function testDialectAndMixedCaseCourseDaySlugs(): void
    {
        $this->assertSame([], $this->warnings('mittwou', '2026-01-07', '2026-01-28', []));
        $this->assertSame([], $this->warnings('mantig', '2026-01-05', '2026-01-26', []));
        $this->assertSame([], $this->warnings('fritig', '2026-01-09', '2026-01-30', []));
        $this->assertSame([], $this->warnings('Monday', '2026-01-05', '2026-01-26', []));
        $this->assertSame([], $this->warnings('LUNDI', '2026-01-05', '2026-01-26', []));
        $this->assertSame([], $this->warnings('Dienstag', '2026-01-06', '2026-01-27', []));

        $wednesday = $this->warnings('MITTWOU', '2026-01-05', '2026-01-28', []);
        $this->assertCount(1, $wednesday);
        $this->assertStringContainsString('Wednesday', $wednesday[0]);

        $monday = $this->warnings('Monday', '2026-01-06', '2026-01-26', []);
        $this->assertCount(1, $monday);
        $this->assertStringContainsString('Monday', $monday[0]);

        $lundi = $this->warnings('LUNDI', '2026-01-06', '2026-01-26', []);
        $this->assertCount(1, $lundi);
        $this->assertStringContainsString('Monday', $lundi[0]);

        $dienstag = $this->warnings('Dienstag', '2026-01-05', '2026-01-27', []);
        $this->assertCount(1, $dienstag);
        $this->assertStringContainsString('Tuesday', $dienstag[0]);
    }

    public function testFrenchLocaleLowercasesTheWeekdayInTheSentence(): void
    {
        global $intersoccer_pv_test_determine_locale;
        $previous_locale = $intersoccer_pv_test_determine_locale ?? null;
        $previous_filter = MockFilters::$filters['gettext_intersoccer-product-variations'] ?? null;
        $intersoccer_pv_test_determine_locale = 'fr_FR';
        $GLOBALS['intersoccer_test_warning_gettext'] = ['Monday' => 'Lundi'];
        MockFilters::$filters['gettext_intersoccer-product-variations'] = static function ($translation, $text, $domain) {
            unset($domain);
            $map = $GLOBALS['intersoccer_test_warning_gettext'] ?? [];
            return is_array($map) && isset($map[$text]) ? $map[$text] : $translation;
        };
        try {
            $warnings = $this->warnings('lundi', '2026-01-06', '2026-01-26', ['2026-01-07']);
            $this->assertCount(1, $warnings);
            $this->assertStringContainsString('does not fall on a lundi', $warnings[0]);
            $this->assertStringNotContainsString('Lundi', $warnings[0]);
            $this->assertStringNotContainsString('Monday', $warnings[0]);

            $intersoccer_pv_test_determine_locale = 'de_DE';
            $GLOBALS['intersoccer_test_warning_gettext'] = ['Monday' => 'Montag'];
            $german = $this->warnings('montag', '2026-01-06', '2026-01-26', []);
            $this->assertCount(1, $german);
            $this->assertStringContainsString('Montag', $german[0]);
            $this->assertStringNotContainsString('montag', $german[0]);
        } finally {
            $intersoccer_pv_test_determine_locale = $previous_locale;
            unset($GLOBALS['intersoccer_test_warning_gettext']);
            if ($previous_filter === null) {
                unset(MockFilters::$filters['gettext_intersoccer-product-variations']);
            } else {
                MockFilters::$filters['gettext_intersoccer-product-variations'] = $previous_filter;
            }
        }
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

    public function testCampWithoutCourseScheduleIsQuiet(): void
    {
        update_post_meta(self::CAMP_ID, 'attribute_pa_course-day', '');
        update_post_meta(self::CAMP_ID, '_course_start_date', '');
        update_post_meta(self::CAMP_ID, '_end_date', '');
        update_post_meta(self::CAMP_ID, '_course_holiday_dates', []);
        $GLOBALS['intersoccer_test_meta_write_log'] = [];
        $this->openVariableProduct(self::PARENT_ID, [self::CAMP_ID]);

        $result = intersoccer_flag_course_schedule_warnings(self::CAMP_ID, 0);
        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertNull($result);
        $this->assertSame([], $GLOBALS['intersoccer_course_schedule_warnings']);
        $this->assertSame('', $html);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testCampThatCarriesCourseScheduleDataWarns(): void
    {
        update_post_meta(self::CAMP_ID, 'attribute_pa_course-day', 'monday');
        update_post_meta(self::CAMP_ID, '_course_start_date', '2026-01-06');
        update_post_meta(self::CAMP_ID, '_end_date', '2026-01-26');
        update_post_meta(self::CAMP_ID, '_course_holiday_dates', []);
        $GLOBALS['intersoccer_test_meta_write_log'] = [];
        $this->openVariableProduct(self::PARENT_ID, [self::CAMP_ID]);

        intersoccer_flag_course_schedule_warnings(self::CAMP_ID, 0);
        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertCount(1, $GLOBALS['intersoccer_course_schedule_warnings']);
        $this->assertStringContainsString('Monday', $html);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testStoredScheduleWarnsWithoutACourseActivityType(): void
    {
        $GLOBALS['intersoccer_test_products'][self::COURSE_ID] = new CourseScheduleWarningProduct(self::COURSE_ID, [], 0);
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
        $GLOBALS['intersoccer_test_meta_write_log'] = [];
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
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testSaveHookIsRegisteredAtPriority20WithTwoArgs(): void
    {
        $hook = 'woocommerce_save_product_variation';
        $callbacks = $GLOBALS['intersoccer_test_actions'][$hook][20] ?? [];
        $accepted = $GLOBALS['intersoccer_test_action_accepted_args'][$hook][20] ?? [];
        $found = false;
        foreach ($callbacks as $index => $callback) {
            if ($callback === 'intersoccer_flag_course_schedule_warnings') {
                $this->assertSame(2, $accepted[$index] ?? null);
                $found = true;
            }
        }
        $this->assertTrue($found);
    }

    public function testProductEditNoticeShowsStoredMismatchEscaped(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-01-07']);
        $this->openVariableProduct(self::PARENT_ID, [self::COURSE_ID]);
        MockFilters::$filters['gettext_intersoccer-product-variations'] = static function ($translation, $text, $domain) {
            unset($domain);
            if ($text === 'Course variation %1$s: %2$s.') {
                return 'Course variation %1$s: %2$s. <script>alert(1)</script>';
            }
            return $translation;
        };
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();
        unset(MockFilters::$filters['gettext_intersoccer-product-variations']);

        $this->assertSame(1, substr_count($html, 'id="intersoccer-stored-course-schedule-warning"'));
        $this->assertStringNotContainsString('id="intersoccer-course-schedule-warning"', $html);
        $this->assertSame(1, substr_count($html, '<p>'));
        $this->assertStringContainsString('notice-warning', $html);
        $this->assertStringContainsString('06/01/2026', $html);
        $this->assertStringContainsString('07/01/2026', $html);
        $this->assertStringContainsString('Monday', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testProductEditNoticeIsQuietWhenScheduleMatches(): void
    {
        $this->seedCourseMeta('monday', '2026-01-05', '2026-01-26', ['2026-01-12']);
        $this->openVariableProduct(self::PARENT_ID, [self::COURSE_ID]);
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame('', $html);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testProductEditNoticeIsQuietOffTheProductScreen(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-01-07']);
        $this->openVariableProduct(self::PARENT_ID, [self::COURSE_ID]);
        $GLOBALS['intersoccer_test_current_screen'] = (object) [
            'base' => 'edit',
            'post_type' => 'product',
        ];

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $list = ob_get_clean();

        $GLOBALS['intersoccer_test_current_screen'] = (object) [
            'base' => 'dashboard',
            'post_type' => '',
        ];
        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $dashboard = ob_get_clean();

        $GLOBALS['intersoccer_test_current_screen'] = null;
        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $missing = ob_get_clean();

        $this->assertSame('', $list);
        $this->assertSame('', $dashboard);
        $this->assertSame('', $missing);
    }

    public function testProductEditNoticeIsQuietWithoutEditCapability(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-01-07']);
        $this->openVariableProduct(self::PARENT_ID, [self::COURSE_ID]);
        $GLOBALS['intersoccer_test_user_caps'] = ['edit_post' => false];

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame('', $html);
    }

    public function testProductEditNoticeDoesNotWrite(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-02-02']);
        $this->openVariableProduct(self::PARENT_ID, [self::COURSE_ID]);
        $meta_before = MockMetaData::$data;
        $terms_before = $GLOBALS['intersoccer_test_product_terms'] ?? null;
        $options_before = $GLOBALS['intersoccer_test_options'] ?? null;
        $transients_before = $GLOBALS['intersoccer_test_transients'] ?? null;
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        ob_end_clean();

        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
        $this->assertSame($meta_before, MockMetaData::$data);
        $this->assertSame($terms_before, $GLOBALS['intersoccer_test_product_terms'] ?? null);
        $this->assertSame($options_before, $GLOBALS['intersoccer_test_options'] ?? null);
        $this->assertSame($transients_before, $GLOBALS['intersoccer_test_transients'] ?? null);
    }

    public function testProductEditNoticeIsQuietWithoutVariations(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-01-07']);
        $this->openVariableProduct(self::PARENT_ID, []);

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame('', $html);
    }

    public function testProductEditNoticeIsQuietForANonVariableProduct(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', ['2026-01-07']);
        $this->openVariableProduct(self::PARENT_ID, [self::COURSE_ID]);
        $GLOBALS['intersoccer_test_products'][self::PARENT_ID] = new CourseScheduleWarningProduct(
            self::PARENT_ID,
            [],
            0,
            'simple',
            [self::COURSE_ID]
        );

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame('', $html);
    }

    public function testProductEditNoticeReadsTheProductIdFromGetTheId(): void
    {
        $this->seedCourseMeta('monday', '2026-01-06', '2026-01-26', []);
        $this->openVariableProduct(self::PARENT_ID, [self::COURSE_ID]);
        unset($GLOBALS['post']);
        $GLOBALS['intersoccer_test_the_id'] = self::PARENT_ID;

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertStringContainsString('id="intersoccer-stored-course-schedule-warning"', $html);
        $this->assertStringContainsString('06/01/2026', $html);
    }

    public function testProductEditNoticePrimesPostMetaCacheOnceBeforeReads(): void
    {
        $ids = $this->openChildren([true, false, true]);
        $GLOBALS['intersoccer_test_meta_access_log'] = [];
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        ob_end_clean();

        $log = $GLOBALS['intersoccer_test_meta_access_log'];
        $this->assertNotEmpty($log);
        $this->assertSame('update_meta_cache', $log[0][0]);
        $this->assertSame('post', $log[0][1]);
        $this->assertSame($ids, $log[0][2]);

        $cache_calls = 0;
        $saw_read = false;
        foreach ($log as $entry) {
            if ($entry[0] === 'get_post_meta') {
                $saw_read = true;
            }
            if ($entry[0] === 'update_meta_cache') {
                $cache_calls++;
                $this->assertFalse($saw_read);
                $this->assertSame('post', $entry[1]);
                $this->assertSame($ids, $entry[2]);
            }
        }
        $this->assertSame(1, $cache_calls);
        $this->assertTrue($saw_read);
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testProductEditNoticeListsAtMostTenWarningVariations(): void
    {
        $ids = $this->openChildren(array_fill(0, 13, true));
        $GLOBALS['intersoccer_test_meta_write_log'] = [];

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame(11, substr_count($html, '<p>'));
        $this->assertStringContainsString('and 3 more variations with schedule warnings.', $html);
        $this->assertStringNotContainsString('and 3 more variation with a schedule warning.', $html);
        foreach (array_slice($ids, 0, 10) as $id) {
            $this->assertStringContainsString((string) $id, $html);
        }
        foreach (array_slice($ids, 10) as $id) {
            $this->assertStringNotContainsString((string) $id, $html);
        }
        $this->assertLessThan(
            strpos($html, 'and 3 more variations with schedule warnings.'),
            strpos($html, (string) $ids[9])
        );
        $this->assertSame([], $GLOBALS['intersoccer_test_meta_write_log']);
    }

    public function testProductEditNoticeUsesTheSingularMoreLine(): void
    {
        $ids = $this->openChildren(array_fill(0, 11, true));

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame(11, substr_count($html, '<p>'));
        $this->assertStringContainsString('and 1 more variation with a schedule warning.', $html);
        $this->assertStringNotContainsString('variations with schedule warnings.', $html);
        $this->assertStringNotContainsString((string) $ids[10], $html);
        $this->assertStringContainsString((string) $ids[9], $html);
    }

    public function testProductEditNoticeOmitsTheMoreLineAtTenWarnings(): void
    {
        $ids = $this->openChildren(array_fill(0, 10, true));

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame(10, substr_count($html, '<p>'));
        $this->assertStringNotContainsString('more variation', $html);
        foreach ($ids as $id) {
            $this->assertStringContainsString((string) $id, $html);
        }
    }

    public function testProductEditNoticeOmitsTheMoreLineBelowTenWarnings(): void
    {
        $ids = $this->openChildren(array_fill(0, 3, true));

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame(3, substr_count($html, '<p>'));
        $this->assertStringNotContainsString('more variation', $html);
        foreach ($ids as $id) {
            $this->assertStringContainsString((string) $id, $html);
        }
    }

    public function testProductEditNoticeDoesNotCountQuietVariations(): void
    {
        $flags = [true, false, true, false, true, false, true, false, true, true, true, true];
        $ids = $this->openChildren($flags);

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame(8, substr_count($html, '<p>'));
        $this->assertStringNotContainsString('more variation', $html);
        foreach ($ids as $index => $id) {
            if ($flags[$index]) {
                $this->assertStringContainsString((string) $id, $html);
            } else {
                $this->assertStringNotContainsString((string) $id, $html);
            }
        }
    }

    public function testProductEditNoticeCapsWarningVariationsAmongQuietChildren(): void
    {
        $flags = array_fill(0, 25, false);
        $warn_at = [0, 2, 4, 6, 8, 10, 12, 14, 16, 18, 20, 22, 24];
        foreach ($warn_at as $index) {
            $flags[$index] = true;
        }
        $ids = $this->openChildren($flags);

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();

        $this->assertSame(11, substr_count($html, '<p>'));
        $this->assertStringContainsString('and 3 more variations with schedule warnings.', $html);
        foreach (array_slice($warn_at, 0, 10) as $index) {
            $this->assertStringContainsString((string) $ids[$index], $html);
        }
        foreach (array_slice($warn_at, 10) as $index) {
            $this->assertStringNotContainsString((string) $ids[$index], $html);
        }
        foreach ($flags as $index => $warn) {
            if (!$warn) {
                $this->assertStringNotContainsString((string) $ids[$index], $html);
            }
        }
    }

    public function testProductEditNoticeEscapesTheMoreLine(): void
    {
        $this->openChildren(array_fill(0, 13, true));
        MockFilters::$filters['gettext_intersoccer-product-variations'] = static function ($translation, $text, $domain) {
            unset($domain);
            if ($text === 'Course variation %1$s: %2$s.') {
                return 'Course variation %1$s: %2$s. <b>warn</b>';
            }
            return $translation;
        };
        MockFilters::$filters['ngettext_intersoccer-product-variations'] = static function ($translation, $single, $plural, $number, $domain) {
            unset($translation, $single, $plural, $domain);
            if ((int) $number === 1) {
                return 'and %d more <b>variation</b> with a schedule warning.';
            }
            return 'and %d more <b>variations</b> with schedule warnings.';
        };

        ob_start();
        intersoccer_admin_notice_stored_course_schedule_warnings();
        $html = ob_get_clean();
        unset(MockFilters::$filters['gettext_intersoccer-product-variations']);
        unset(MockFilters::$filters['ngettext_intersoccer-product-variations']);

        $this->assertStringContainsString('and 3 more &lt;b&gt;variations&lt;/b&gt; with schedule warnings.', $html);
        $this->assertStringContainsString('&lt;b&gt;warn&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('</b>', $html);
    }

    public function testAjaxNoticePrintsEveryQueuedScheduleWarning(): void
    {
        $GLOBALS['intersoccer_test_doing_ajax'] = true;
        $ids = [];
        for ($i = 0; $i < 13; $i++) {
            $id = 89100 + $i;
            $this->rememberProduct($id, 'course', 0);
            update_post_meta($id, 'attribute_pa_course-day', 'monday');
            update_post_meta($id, '_course_start_date', '2026-01-06');
            update_post_meta($id, '_end_date', '2026-01-26');
            update_post_meta($id, '_course_holiday_dates', []);
            $this->extraProductIds[] = $id;
            $ids[] = $id;
        }
        $GLOBALS['intersoccer_test_meta_write_log'] = [];
        foreach ($ids as $id) {
            intersoccer_flag_course_schedule_warnings($id, 0);
        }
        $this->assertCount(13, $GLOBALS['intersoccer_course_schedule_warnings']);

        ob_start();
        intersoccer_echo_course_schedule_warnings(self::PARENT_ID);
        $html = ob_get_clean();

        $this->assertSame(13, substr_count($html, '<p>'));
        $this->assertStringContainsString('id="intersoccer-course-schedule-warning"', $html);
        $this->assertStringNotContainsString('schedule warning', $html);
        $this->assertStringNotContainsString('id="intersoccer-stored-course-schedule-warning"', $html);
        foreach ($ids as $id) {
            $this->assertStringContainsString((string) $id, $html);
        }
        $this->assertSame([], $GLOBALS['intersoccer_course_schedule_warnings']);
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

    /**
     * @param array<int,bool> $warn_flags
     * @return array<int,int> Child ids in the same order.
     */
    private function openChildren(array $warn_flags): array
    {
        $ids = [];
        $index = 0;
        foreach ($warn_flags as $warn) {
            $index++;
            $id = 89000 + $index;
            $this->rememberProduct($id, 'course', self::PARENT_ID);
            if ($warn) {
                update_post_meta($id, 'attribute_pa_course-day', 'monday');
                update_post_meta($id, '_course_start_date', '2026-01-06');
                update_post_meta($id, '_end_date', '2026-01-26');
                update_post_meta($id, '_course_holiday_dates', []);
            } else {
                update_post_meta($id, 'attribute_pa_course-day', '');
                update_post_meta($id, '_course_start_date', '');
                update_post_meta($id, '_end_date', '');
                update_post_meta($id, '_course_holiday_dates', []);
            }
            $ids[] = $id;
            $this->extraProductIds[] = $id;
        }
        $this->openVariableProduct(self::PARENT_ID, $ids);
        return $ids;
    }

    /**
     * @param array<int,int> $children
     */
    private function openVariableProduct(int $product_id, array $children): void
    {
        $GLOBALS['intersoccer_test_current_screen'] = (object) [
            'base' => 'post',
            'post_type' => 'product',
        ];
        $GLOBALS['post'] = (object) [
            'ID' => $product_id,
            'post_type' => 'product',
        ];
        $GLOBALS['intersoccer_test_products'][$product_id] = new CourseScheduleWarningProduct(
            $product_id,
            [],
            0,
            'variable',
            $children
        );
    }

    private function rememberProduct(int $id, string $activity_slug, int $parent_id): void
    {
        $GLOBALS['intersoccer_test_products'][$id] = new CourseScheduleWarningProduct(
            $id,
            ['pa_activity-type' => $activity_slug],
            $parent_id
        );
    }

}

class CourseScheduleWarningProduct
{
    private $id;
    private $attributes;
    private $parent_id;
    private $type;
    private $children;

    public function __construct(int $id, array $attributes, int $parent_id, string $type = '', array $children = [])
    {
        $this->id = $id;
        $this->attributes = $attributes;
        $this->parent_id = $parent_id;
        $this->type = $type;
        $this->children = $children;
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

    public function is_type($type)
    {
        return $this->type !== '' && (string) $type === $this->type;
    }

    public function get_children()
    {
        return $this->children;
    }
}
