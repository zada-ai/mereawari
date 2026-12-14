<?php

namespace Tests\Feature\BulkImport;

use App\Support\BulkImport\ImageFetchException;
use App\Support\BulkImport\PictureArchive;
use App\Support\BulkImport\ServerLimits;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

/** The ZIP of pictures: found by file name, read in memory, every picture checked, nothing ever unpacked to disk. */
class PictureArchiveTest extends TestCase
{
    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    public static function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    public static function jpg(): string
    {
        $im = imagecreatetruecolor(2, 2);
        ob_start();
        imagejpeg($im);
        imagedestroy($im);

        return ob_get_clean();
    }

    /** @param array<string, string> $files zip path => bytes */
    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pics').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();

        return $this->tmp[] = $path;
    }

    private function open(array $files, int $maxEntries = PictureArchive::MAX_ENTRIES, int $maxTotal = PictureArchive::MAX_TOTAL_BYTES): PictureArchive
    {
        return PictureArchive::open($this->zip($files), $maxEntries, $maxTotal);
    }

    public function test_a_picture_answers_to_its_name_ignoring_case_extension_and_folders(): void
    {
        $a = $this->open(['photos/Rice-5KG.PNG' => self::png(), 'Margherita Pizza.jpg' => self::jpg()]);

        foreach (['RICE-5KG', 'rice-5kg.png', 'photos/rice-5kg.png', '  Rice-5kg  '] as $name) {
            $this->assertTrue($a->has($name), $name);
        }
        $this->assertSame('Rice-5KG.PNG', $a->find('rice-5kg'));
        $this->assertSame('Margherita Pizza.jpg', $a->find('margherita   pizza'), 'runs of spaces count as one');
        $this->assertNull($a->find('rice-5kg.jpg'), 'a different extension is a different file');
        $this->assertNull($a->find('nothing'));
    }

    public function test_junk_and_non_pictures_are_ignored_and_not_reported_as_unused(): void
    {
        $a = $this->open([
            '__MACOSX/._rice.png' => 'junk', '.DS_Store' => 'x', 'Thumbs.db' => 'x', 'notes.txt' => 'hi', 'sub/' => '',
            '.hidden.png' => self::png(), '__MACOSX/visible-name.png' => self::png(), 'sub/__MACOSX/also.png' => self::png(), 'real.png' => self::png(),
        ]);

        $this->assertSame(1, $a->count());
        $this->assertSame(['real.png'], $a->unmatched());
    }

    public function test_used_pictures_are_counted_and_the_rest_listed(): void
    {
        $a = $this->open(['a.png' => self::png(), 'b.png' => self::png(), 'c.png' => self::png()]);
        $a->find('a');
        $a->find('A.png');

        $this->assertSame(1, $a->matched());
        $this->assertSame(['b.png', 'c.png'], $a->unmatched());
        $this->assertTrue($a->has('b'), 'has() looks without claiming');
        $this->assertSame(1, $a->matched());
    }

    public function test_two_pictures_with_the_same_name_use_the_first_and_report_the_other(): void
    {
        $a = $this->open(['one/rice.png' => self::png(), 'two/RICE.jpg' => self::jpg()]);

        $this->assertSame('rice.png', $a->find('rice'));
        $this->assertCount(1, $a->unmatched());
        $this->assertStringContainsString('same name as another picture', $a->unmatched()[0]);
    }

    public function test_a_real_picture_is_returned_with_its_true_type_not_the_one_in_its_name(): void
    {
        $a = $this->open(['liar.png' => self::jpg(), 'ok.png' => self::png()]);

        [$bytes, $ext] = $a->read('liar', ['jpg', 'png', 'webp']);
        $this->assertSame('jpg', $ext, 'the content decides');
        $this->assertSame(self::jpg(), $bytes);
        $this->assertSame('png', $a->read('ok.png', ['jpg', 'png'])[1]);
    }

    public function test_pictures_that_are_not_pictures_the_wrong_type_or_too_big_are_refused_when_read(): void
    {
        $a = $this->open([
            'fake.png' => '<?php echo "hi";', 'big.png' => self::png().str_repeat("\0", PictureArchive::MAX_FILE_BYTES + 10),
            'anim.gif' => base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'),
        ]);

        foreach ([['fake', ['jpg', 'png'], 'not a'], ['big', ['jpg', 'png'], 'larger than 2 MB'], ['anim', ['jpg', 'png', 'webp'], 'not a']] as [$name, $allowed, $needle]) {
            try {
                $a->read($name, $allowed);
                $this->fail("read $name");
            } catch (ImageFetchException $e) {
                $this->assertStringContainsString($needle, $e->getMessage(), $name);
            }
        }
        $this->assertSame('gif', $a->read('anim', ['jpg', 'png', 'webp', 'gif'])[1], 'GIF is fine where it is allowed');
    }

    public function test_a_broken_empty_or_oversized_zip_is_refused_up_front(): void
    {
        $notZip = tempnam(sys_get_temp_dir(), 'pics');
        file_put_contents($notZip, 'this is not a zip');
        $this->tmp[] = $notZip;

        foreach ([
            fn () => PictureArchive::open($notZip),
            fn () => $this->open(['a.png' => self::png(), 'b.png' => self::png(), 'c.png' => self::png()], maxEntries: 2),
            fn () => $this->open(['a.png' => str_repeat('x', 5000)], maxTotal: 1000),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("case $i");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('pictures', $e->errors(), "case $i");
            }
        }
    }

    public function test_server_limits_read_php_shorthand(): void
    {
        $this->assertSame(512 * 1048576, ServerLimits::bytes('512M'));
        $this->assertSame(2 * 1073741824, ServerLimits::bytes('2G'));
        $this->assertSame(8 * 1024, ServerLimits::bytes('8K'));
        $this->assertSame(0, ServerLimits::bytes('-1'));
        $this->assertSame(0, ServerLimits::bytes(''));
        $this->assertGreaterThanOrEqual(0, ServerLimits::uploadMegabytes());
    }
}
