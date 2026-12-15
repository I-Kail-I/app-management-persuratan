<?php

use App\Libraries\LogoBucket;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class LogoBucketTest extends CIUnitTestCase
{
    private function generatedName(string $extension): string
    {
        return str_repeat('a', 40) . '.' . $extension;
    }

    public function testMimeTypeComesFromTheStoredExtension(): void
    {
        $bucket = new LogoBucket();

        $this->assertSame('image/jpeg', $bucket->mime($this->generatedName('jpg')));
        $this->assertSame('image/png', $bucket->mime($this->generatedName('png')));
        $this->assertSame('image/webp', $bucket->mime($this->generatedName('webp')));
    }

    public function testRejectsNamesThatWereNotGeneratedByTheBucket(): void
    {
        $bucket = new LogoBucket();

        $invalid = [
            'logo.png',
            '../' . $this->generatedName('png'),
            strtoupper($this->generatedName('png')),
            $this->generatedName('gif'),
            '',
        ];

        foreach ($invalid as $name) {
            $this->assertNull($bucket->path($name), "Path should reject: {$name}");
            $this->assertNull($bucket->mime($name), "MIME should reject: {$name}");
            $this->assertNull($bucket->url($name), "URL should reject: {$name}");
        }
    }

    public function testMissingObjectHasNoPathOrPublicUrl(): void
    {
        $bucket = new LogoBucket();

        $this->assertNull($bucket->path($this->generatedName('png')));
        $this->assertNull($bucket->url($this->generatedName('png')));
    }
}
