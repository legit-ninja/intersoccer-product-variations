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
        }
    }
}
