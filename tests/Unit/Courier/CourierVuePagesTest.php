<?php

namespace Tests\Unit\Courier;

use PHPUnit\Framework\TestCase;

/**
 * The browser tests do not run the admin pages, so a page that reads `props.x` inside setup()
 * without taking `props` as its argument fails only in the browser (the order list once showed
 * "Could not load courier jobs" for exactly that reason). This catches that class of mistake.
 */
class CourierVuePagesTest extends TestCase
{
    public function test_a_page_that_uses_props_in_setup_receives_them(): void
    {
        $files = glob(__DIR__.'/../../../modules/Courier/resources/js/Pages/**/*.vue') ?: [];
        $files = array_merge($files, glob(__DIR__.'/../../../modules/Courier/resources/js/Pages/*/*/*.vue') ?: []);
        $this->assertNotEmpty($files);

        foreach (array_unique($files) as $file) {
            $source = file_get_contents($file);
            [$script] = explode('</script>', $source, 2);
            $usesProps = preg_match('/(?<![\w$.])props\./', $script) === 1;
            $takesProps = preg_match('/setup\(\s*props\b/', $script) === 1;

            if ($usesProps) {
                $this->assertTrue($takesProps, basename($file).' reads props.* but setup() does not take props');
            }
        }
    }
}
