<?php

declare(strict_types=1);

namespace RewriteUrl\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every text the back-office screens translate in the domain of the module has a French version.
 */
final class FrenchCatalogTest extends TestCase
{
    public function testTheScreensAreTranslated(): void
    {
        $module = \dirname(__DIR__, 2);
        $catalog = require $module.'/I18n/backOffice/default/fr_FR.php';
        $missing = [];

        $templates = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($module.'/templates/backOffice/default-twig', \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($templates as $template) {
            preg_match_all('/\'((?:\\\\.|[^\'\\\\])+)\'\|trans\(\{[^}]*\}, d\)/', (string) file_get_contents((string) $template), $texts);

            foreach ($texts[1] as $text) {
                $text = stripslashes($text);
                isset($catalog[$text]) || $missing[] = $text;
            }
        }

        self::assertSame([], array_values(array_unique($missing)));
    }
}
