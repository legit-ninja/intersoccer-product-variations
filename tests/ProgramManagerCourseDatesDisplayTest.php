<?php
/**
 * Program Manager detail view: read-only course start, end, and sessions.
 *
 * Camp schedule markup in the same table must stay byte-identical.
 * End date is the stored `_end_date`. The view must not calculate or write it.
 */

use PHPUnit\Framework\TestCase;

if (!function_exists('esc_html_e')) {
	function esc_html_e($text, $domain = 'default') {
		echo esc_html($text);
	}
}

class ProgramManagerCourseDatesDisplayTest extends TestCase {
	/** @var int */
	private const COURSE_FULL = 88041;

	/** @var int */
	private const COURSE_PARTIAL = 88042;

	/** @var int */
	private const COURSE_EMPTY = 88043;

	/** @var int */
	private const COURSE_RAW = 88044;

	/** @var int */
	private const CAMP_POPULATED = 88021;

	/** @var int */
	private const CAMP_EMPTY = 88022;

	protected function setUp(): void {
		parent::setUp();
		require_once dirname(__DIR__) . '/includes/woocommerce/admin-date-format.php';
		if (!class_exists('WP_List_Table', false)) {
			eval('class WP_List_Table { public function __construct($args = []) {} public function prepare_items() {} }');
		}
		if (!class_exists('InterSoccer_Program_Manager', false)) {
			require_once dirname(__DIR__) . '/includes/woocommerce/program-manager.php';
		}
		$GLOBALS['intersoccer_test_record_update_post_meta'] = false;
		$GLOBALS['intersoccer_test_update_post_meta_calls'] = [];
	}

	protected function tearDown(): void {
		$GLOBALS['intersoccer_test_record_update_post_meta'] = false;
		$GLOBALS['intersoccer_test_update_post_meta_calls'] = [];
		parent::tearDown();
	}

	public function test_course_with_all_values_shows_start_end_and_sessions(): void {
		$this->seedCourse(self::COURSE_FULL, '2027-03-06', '2026-01-13', '12');

		$display = InterSoccer_Program_Manager::course_variation_schedule_display(self::COURSE_FULL);
		$this->assertSame('06/03/2027', $display['start']);
		$this->assertSame('13/01/2026', $display['end']);
		$this->assertSame('12', $display['sessions']);

		$html = InterSoccer_Program_Manager::render_course_variation_schedule_cells(self::COURSE_FULL);
		$this->assertStringContainsString('class="intersoccer-pm-course-start">06/03/2027</td>', $html);
		$this->assertStringContainsString('class="intersoccer-pm-course-end">13/01/2026</td>', $html);
		$this->assertStringContainsString('class="intersoccer-pm-course-sessions">12</td>', $html);
		$this->assertStringNotContainsString('<input', $html);
		$this->assertSame(3, substr_count($html, '<td '));
	}

	public function test_empty_start_end_and_sessions_show_not_set(): void {
		$this->seedCourse(self::COURSE_PARTIAL, '2027-06-03', '', 0);
		$partial = InterSoccer_Program_Manager::course_variation_schedule_display(self::COURSE_PARTIAL);
		$this->assertSame('03/06/2027', $partial['start']);
		$this->assertSame('Not set', $partial['end']);
		$this->assertSame('Not set', $partial['sessions']);

		$this->seedCourse(self::COURSE_EMPTY, '', '', '');
		$empty = InterSoccer_Program_Manager::course_variation_schedule_display(self::COURSE_EMPTY);
		$this->assertSame(
			['start' => 'Not set', 'end' => 'Not set', 'sessions' => 'Not set'],
			$empty
		);

		unset(MockMetaData::$data[self::COURSE_EMPTY]['_course_total_weeks']);
		$missing_sessions = InterSoccer_Program_Manager::course_variation_schedule_display(self::COURSE_EMPTY);
		$this->assertSame('Not set', $missing_sessions['sessions']);

		$html = InterSoccer_Program_Manager::render_course_variation_schedule_cells(self::COURSE_EMPTY);
		$this->assertSame(3, substr_count($html, '>Not set</td>'));
		$this->assertDoesNotMatchRegularExpression('/<td class="[^"]+"><\\/td>/', $html);
	}

	public function test_dates_format_as_day_month_year_without_swapping(): void {
		$this->seedCourse(self::COURSE_FULL, '2027-03-06', '2027-06-03', '12');
		$march = InterSoccer_Program_Manager::course_variation_schedule_display(self::COURSE_FULL);
		$this->assertSame('06/03/2027', $march['start']);
		$this->assertSame('03/06/2027', $march['end']);
		$this->assertNotSame($march['start'], $march['end']);

		$this->seedCourse(self::COURSE_PARTIAL, '2026-01-13', '2027-03-06', '12');
		$over_twelve = InterSoccer_Program_Manager::course_variation_schedule_display(self::COURSE_PARTIAL);
		$this->assertSame('13/01/2026', $over_twelve['start']);
		$this->assertSame('06/03/2027', $over_twelve['end']);
	}

	public function test_unparseable_stored_date_is_escaped_as_is(): void {
		$this->seedCourse(self::COURSE_RAW, '31/02/2027<script>', 'not-a-date', '12abc');

		$display = InterSoccer_Program_Manager::course_variation_schedule_display(self::COURSE_RAW);
		$this->assertSame('31/02/2027<script>', $display['start']);
		$this->assertSame('not-a-date', $display['end']);
		$this->assertSame('12abc', $display['sessions']);

		$html = InterSoccer_Program_Manager::render_course_variation_schedule_cells(self::COURSE_RAW);
		$this->assertStringContainsString('31/02/2027&lt;script&gt;', $html);
		$this->assertStringContainsString('>not-a-date</td>', $html);
		$this->assertStringNotContainsString('<script>', $html);
	}

	public function test_course_column_headers_match_the_variation_table(): void {
		$html = InterSoccer_Program_Manager::render_course_schedule_column_headers();
		$this->assertStringContainsString('<th>Start</th>', $html);
		$this->assertStringContainsString('<th>End</th>', $html);
		$this->assertStringContainsString('<th>Total Sessions</th>', $html);
	}

	public function test_detail_view_uses_the_read_only_course_helper(): void {
		$src = file_get_contents(dirname(__DIR__) . '/includes/woocommerce/program-manager.php');
		$this->assertIsString($src);
		$this->assertStringContainsString('echo self::render_course_schedule_column_headers();', $src);
		$this->assertStringContainsString('echo self::render_course_variation_schedule_cells((int) $var_id);', $src);
	}

	/**
	 * Camp Week/Start/End cells rendered from the detail-view template.
	 * Golden strings were captured from the camp branch before course columns were added.
	 */
	public function test_camp_variation_schedule_output_is_byte_identical(): void {
		$fragment = $this->campScheduleCellFragment();
		$this->assertStringContainsString('intersoccer-pm-camp-week', $fragment);
		$this->assertStringContainsString('intersoccer-pm-camp-start', $fragment);
		$this->assertStringContainsString('intersoccer-pm-camp-end', $fragment);
		$this->assertStringContainsString('intersoccer-pm-missing-dates', $fragment);

		$populated = $this->renderCampFragment(
			$fragment,
			['start' => '2027-03-06', 'end' => '2026-01-13', 'week' => 4],
			self::CAMP_POPULATED
		);
		$empty = $this->renderCampFragment(
			$fragment,
			['start' => '', 'end' => '', 'week' => null],
			self::CAMP_EMPTY
		);

		$this->assertSame($this->goldenCampCellsPopulated(), $populated);
		$this->assertSame($this->goldenCampCellsEmpty(), $empty);

		$header = $this->campScheduleHeaderFragment();
		ob_start();
		eval('?>' . $header);
		$this->assertSame($this->goldenCampHeaders(), ob_get_clean());
	}

	public function test_course_schedule_render_does_not_write(): void {
		$this->seedCourse(self::COURSE_FULL, '2027-03-06', '2099-11-13', '12');
		$before = MockMetaData::$data[self::COURSE_FULL];

		$GLOBALS['intersoccer_test_update_post_meta_calls'] = [];
		$GLOBALS['intersoccer_test_record_update_post_meta'] = true;

		$display = InterSoccer_Program_Manager::course_variation_schedule_display(self::COURSE_FULL);
		InterSoccer_Program_Manager::render_course_variation_schedule_cells(self::COURSE_FULL);
		InterSoccer_Program_Manager::render_course_schedule_column_headers();

		$this->assertSame([], $GLOBALS['intersoccer_test_update_post_meta_calls']);
		$this->assertSame($before, MockMetaData::$data[self::COURSE_FULL]);
		$this->assertSame('2099-11-13', get_post_meta(self::COURSE_FULL, '_end_date', true));
		$this->assertSame('13/11/2099', $display['end']);

		foreach ([
			'course_variation_schedule_display',
			'render_course_variation_schedule_cells',
			'render_course_schedule_column_headers',
			'format_course_schedule_date_for_display',
			'format_course_sessions_for_display',
			'render_detail_view',
		] as $method) {
			$code = $this->methodCode($method);
			$this->assertDoesNotMatchRegularExpression('/\bcalculate_end_date\s*\(/', $code, $method);
			$this->assertDoesNotMatchRegularExpression('/\bpreview_end_date\s*\(/', $code, $method);
			$this->assertDoesNotMatchRegularExpression('/\bupdate_post_meta\s*\(/', $code, $method);
		}
	}

	/**
	 * @param mixed $sessions
	 */
	private function seedCourse(int $variation_id, string $start, string $end, $sessions): void {
		update_post_meta($variation_id, '_course_start_date', $start);
		update_post_meta($variation_id, '_end_date', $end);
		update_post_meta($variation_id, '_course_total_weeks', $sessions);
	}

	private function methodCode(string $method): string {
		$ref  = new ReflectionMethod(InterSoccer_Program_Manager::class, $method);
		$file = file($ref->getFileName());
		$code = implode('', array_slice($file, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1));
		$code = preg_replace('!/\*.*?\*/!s', '', $code);

		return is_string($code) ? $code : '';
	}

	private function campScheduleCellFragment(): string {
		$src    = (string) file_get_contents(dirname(__DIR__) . '/includes/woocommerce/program-manager.php');
		$needle = "<td>\n" . str_repeat("\t", 8) . '<input type="number" min="1" max="52" class="intersoccer-pm-camp-week"';
		$rel    = strpos($src, $needle);
		$this->assertNotFalse($rel, 'Camp week cell markup is missing');
		$start = $rel - 7;
		$this->assertSame(str_repeat("\t", 7), substr($src, $start, 7));
		$close = str_repeat("\t", 7) . "</td>\n" . str_repeat("\t", 6) . '<?php endif;';
		$end   = strpos($src, $close, $start);
		$this->assertNotFalse($end, 'Camp schedule cell block no longer ends like the camp branch');

		return substr($src, $start, $end - $start + strlen(str_repeat("\t", 7) . '</td>'));
	}

	private function campScheduleHeaderFragment(): string {
		$src = (string) file_get_contents(dirname(__DIR__) . '/includes/woocommerce/program-manager.php');
		$header = str_repeat("\t", 7) . "<th><?php esc_html_e('Week', 'intersoccer-product-variations'); ?></th>\n"
			. str_repeat("\t", 7) . "<th><?php esc_html_e('Start', 'intersoccer-product-variations'); ?></th>\n"
			. str_repeat("\t", 7) . "<th><?php esc_html_e('End', 'intersoccer-product-variations'); ?></th>\n";
		$this->assertNotFalse(strpos($src, $header), 'Camp schedule headers changed');

		return $header;
	}

	/**
	 * @param array{start:string,end:string,week:int|null} $sched
	 */
	private function renderCampFragment(string $fragment, array $sched, int $var_id): string {
		$type = 'camp';
		update_post_meta($var_id, '_camp_start_date', '2027-03-06');
		ob_start();
		eval('?>' . $fragment);

		return (string) ob_get_clean();
	}

	private function goldenCampCellsPopulated(): string {
		$json = '"\t\t\t\t\t\t\t<td>\n\t\t\t\t\t\t\t\t<input type=\"number\" min=\"1\" max=\"52\" class=\"intersoccer-pm-camp-week\" data-variation-id=\"88021\" value=\"4\" style=\"width: 60px;\" />\n\t\t\t\t\t\t\t</td>\n\t\t\t\t\t\t\t<td>\n\t\t\t\t\t\t\t\t<input type=\"text\" class=\"intersoccer-admin-date intersoccer-pm-camp-start\" data-variation-id=\"88021\" value=\"06/03/2027\" placeholder=\"DD/MM/YYYY\" autocomplete=\"off\" />\n\t\t\t\t\t\t\t</td>\n\t\t\t\t\t\t\t<td>\n\t\t\t\t\t\t\t\t<input type=\"text\" class=\"intersoccer-admin-date intersoccer-pm-camp-end\" data-variation-id=\"88021\" value=\"13/01/2026\" placeholder=\"DD/MM/YYYY\" autocomplete=\"off\" />\n\t\t\t\t\t\t\t\t<span class=\"intersoccer-pm-schedule-status\"></span>\n\t\t\t\t\t\t\t\t\t\t\t\t\t\t\t</td>"';

		return (string) json_decode($json);
	}

	private function goldenCampCellsEmpty(): string {
		$json = '"\t\t\t\t\t\t\t<td>\n\t\t\t\t\t\t\t\t<input type=\"number\" min=\"1\" max=\"52\" class=\"intersoccer-pm-camp-week\" data-variation-id=\"88022\" value=\"\" style=\"width: 60px;\" />\n\t\t\t\t\t\t\t</td>\n\t\t\t\t\t\t\t<td>\n\t\t\t\t\t\t\t\t<input type=\"text\" class=\"intersoccer-admin-date intersoccer-pm-camp-start\" data-variation-id=\"88022\" value=\"\" placeholder=\"DD/MM/YYYY\" autocomplete=\"off\" />\n\t\t\t\t\t\t\t</td>\n\t\t\t\t\t\t\t<td>\n\t\t\t\t\t\t\t\t<input type=\"text\" class=\"intersoccer-admin-date intersoccer-pm-camp-end\" data-variation-id=\"88022\" value=\"\" placeholder=\"DD/MM/YYYY\" autocomplete=\"off\" />\n\t\t\t\t\t\t\t\t<span class=\"intersoccer-pm-schedule-status\"></span>\n\t\t\t\t\t\t\t\t\t\t\t\t\t\t\t</td>"';

		return (string) json_decode($json);
	}

	private function goldenCampHeaders(): string {
		$json = '"\t\t\t\t\t\t\t<th>Week</th>\n\t\t\t\t\t\t\t<th>Start</th>\n\t\t\t\t\t\t\t<th>End</th>\n"';

		return (string) json_decode($json);
	}
}
