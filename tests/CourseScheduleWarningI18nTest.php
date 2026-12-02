<?php
/**
 * French and German catalogs include the course schedule warning strings.
 */

use PHPUnit\Framework\TestCase;

class CourseScheduleWarningI18nTest extends TestCase
{
    /**
     * @return array<int,string>
     */
    private function new_msgids(): array
    {
        return [
            'Course variation %1$s: %2$s.',
            'The start date %1$s does not fall on a %2$s',
            'These holiday dates do not fall on a %1$s or fall outside %2$s to %3$s: %4$s',
            'These holiday dates do not fall on a %1$s: %2$s',
        ];
    }

    /**
     * @return array<int,string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/%(?:\d+\$)?[a-zA-Z]/', $text, $matches);
        return $matches[0];
    }

    /**
     * @return array<string,string>
     */
    private function parse_po(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines);
        $entries = [];
        $msgid = null;
        $msgstr = null;
        $state = null;
        $flush = static function () use (&$entries, &$msgid, &$msgstr, &$state): void {
            if ($msgid !== null && $msgid !== '' && $msgstr !== null && $msgstr !== '') {
                $entries[$msgid] = $msgstr;
            }
            $msgid = null;
            $msgstr = null;
            $state = null;
        };
        foreach ($lines as $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                if ($state === 'msgstr') {
                    $flush();
                }
                continue;
            }
            if (str_starts_with($line, 'msgid ')) {
                if ($state === 'msgstr') {
                    $flush();
                }
                $msgid = $this->unquote($line);
                $msgstr = null;
                $state = 'msgid';
                continue;
            }
            if (str_starts_with($line, 'msgstr ')) {
                $msgstr = $this->unquote($line);
                $state = 'msgstr';
                continue;
            }
            if ($state === 'msgid' && str_starts_with($line, '"')) {
                $msgid .= $this->unquote($line);
                continue;
            }
            if ($state === 'msgstr' && str_starts_with($line, '"')) {
                $msgstr .= $this->unquote($line);
            }
        }
        if ($state === 'msgstr') {
            $flush();
        }
        return $entries;
    }

    /**
     * @return array<string,array<int,string>> singular."\0".plural => [msgstr0, msgstr1]
     */
    private function parse_po_plurals(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines);
        $entries = [];
        $msgid = '';
        $msgid_plural = '';
        $forms = [];
        $state = null;
        $flush = static function () use (&$entries, &$msgid, &$msgid_plural, &$forms, &$state): void {
            if ($msgid !== '' && $msgid_plural !== '' && isset($forms[0], $forms[1]) && $forms[0] !== '' && $forms[1] !== '') {
                $entries[$msgid . "\0" . $msgid_plural] = [$forms[0], $forms[1]];
            }
            $msgid = '';
            $msgid_plural = '';
            $forms = [];
            $state = null;
        };
        foreach ($lines as $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                if ($state === 'msgstr' || $state === 'msgstr_plural') {
                    $flush();
                }
                continue;
            }
            if (str_starts_with($line, 'msgid_plural ')) {
                $msgid_plural = $this->unquote_any($line);
                $state = 'msgid_plural';
                continue;
            }
            if (str_starts_with($line, 'msgid ')) {
                if ($state === 'msgstr' || $state === 'msgstr_plural') {
                    $flush();
                }
                $msgid = $this->unquote_any($line);
                $msgid_plural = '';
                $forms = [];
                $state = 'msgid';
                continue;
            }
            if (preg_match('/^msgstr\[(\d+)\]\s+/', $line, $index_match)) {
                $forms[(int) $index_match[1]] = $this->unquote_any($line);
                $state = 'msgstr_plural';
                continue;
            }
            if (str_starts_with($line, 'msgstr ')) {
                $state = 'msgstr';
                continue;
            }
            if ($state === 'msgid' && str_starts_with($line, '"')) {
                $msgid .= $this->unquote_any($line);
                continue;
            }
            if ($state === 'msgid_plural' && str_starts_with($line, '"')) {
                $msgid_plural .= $this->unquote_any($line);
                continue;
            }
            if ($state === 'msgstr_plural' && str_starts_with($line, '"')) {
                $last = array_key_last($forms);
                if ($last !== null) {
                    $forms[$last] .= $this->unquote_any($line);
                }
            }
        }
        if ($state === 'msgstr' || $state === 'msgstr_plural') {
            $flush();
        }
        return $entries;
    }

    private function unquote(string $line): string
    {
        $quoted = $line;
        if (preg_match('/^(?:msgid|msgstr)\s+(.*)$/', $line, $match)) {
            $quoted = $match[1];
        }
        if (!preg_match('/^"((?:\\\\.|[^"\\\\])*)"/', trim($quoted), $match)) {
            return '';
        }
        return stripcslashes($match[1]);
    }

    private function unquote_any(string $line): string
    {
        if (preg_match('/^(?:msgid_plural|msgid|msgstr(?:\[\d+\])?)\s+(.*)$/', $line, $match)) {
            $line = $match[1];
        }
        if (!preg_match('/^"((?:\\\\.|[^"\\\\])*)"/', trim($line), $match)) {
            return '';
        }
        return stripcslashes($match[1]);
    }

    public function testNewMsgidsAreTranslatedInFrenchAndGerman(): void
    {
        $lang = dirname(__DIR__) . '/lang';
        $locales = [
            'fr_FR' => 'fr',
            'de_DE' => 'de',
        ];
        foreach ($locales as $locale => $short) {
            $primary = $this->parse_po($lang . '/intersoccer-product-variations-' . $locale . '.po');
            $fallback = $this->parse_po($lang . '/intersoccer-product-variations-' . $short . '.po');
            foreach ($this->new_msgids() as $msgid) {
                $this->assertArrayHasKey($msgid, $primary, $locale);
                $this->assertNotSame('', $primary[$msgid], $locale . ' ' . $msgid);
                $this->assertSame(
                    $this->placeholders($msgid),
                    $this->placeholders($primary[$msgid]),
                    $locale . ' placeholders for ' . $msgid
                );
                $this->assertSame($primary[$msgid], $fallback[$msgid] ?? null, $short . ' must match ' . $locale);
            }
            $plural_key = "and %d more variation with a schedule warning.\0and %d more variations with schedule warnings.";
            $primary_plurals = $this->parse_po_plurals($lang . '/intersoccer-product-variations-' . $locale . '.po');
            $fallback_plurals = $this->parse_po_plurals($lang . '/intersoccer-product-variations-' . $short . '.po');
            $this->assertArrayHasKey($plural_key, $primary_plurals, $locale);
            $forms = $primary_plurals[$plural_key];
            $this->assertNotSame('', $forms[0], $locale . ' singular');
            $this->assertNotSame('', $forms[1], $locale . ' plural');
            $this->assertSame(['%d'], $this->placeholders($forms[0]), $locale . ' singular placeholder');
            $this->assertSame(['%d'], $this->placeholders($forms[1]), $locale . ' plural placeholder');
            $this->assertSame($forms, $fallback_plurals[$plural_key] ?? null, $short . ' plural must match ' . $locale);
        }
    }
}
