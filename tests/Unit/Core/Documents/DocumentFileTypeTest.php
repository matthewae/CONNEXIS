<?php

namespace Tests\Unit\Core\Documents;

use App\Core\Documents\DocumentFileType;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentFileTypeTest extends TestCase
{
    private function detect(string $name, string $content): ?DocumentFileType
    {
        $path = tempnam(sys_get_temp_dir(), 'connexis');
        file_put_contents($path, $content);
        $file = new UploadedFile($path, $name, test: true);

        try {
            return DocumentFileType::fromFile($file->getClientOriginalExtension(), $file->getMimeType());
        } finally {
            unlink($path);
        }
    }

    public function test_the_type_is_recognized_from_the_content_and_the_extension_together(): void
    {
        $this->assertSame(DocumentFileType::Pdf, $this->detect('Kontrak.PDF', "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n1 0 obj"));
        $this->assertSame(DocumentFileType::Jpeg, $this->detect('foto.jpeg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01"));
        $this->assertSame(DocumentFileType::Drawing, $this->detect('denah.dwg', "AC1032\x00\x00\x00\x00\x00"));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function disguisedFiles(): array
    {
        return [
            'a page with a script' => ['kontrak.pdf', '<html><script>alert(1)</script></html>'],
            'program code' => ['foto.jpg', '<?php system($_GET["x"]);'],
            'a forbidden extension' => ['foto.php', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01"],
            'an image with code' => ['gambar.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'],
            'no extension' => ['kontrak', "%PDF-1.7\n"],
        ];
    }

    #[DataProvider('disguisedFiles')]
    public function test_a_disguised_or_unknown_file_is_refused(string $name, string $content): void
    {
        $this->assertNull($this->detect($name, $content));
    }
}
