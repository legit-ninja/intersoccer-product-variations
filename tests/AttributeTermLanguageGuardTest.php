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
}
