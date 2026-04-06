<?php

declare(strict_types=1);

namespace Tacman\NTF\Tests;

use PHPUnit\Framework\TestCase;
use Tacman\NTF\NTF;

class NTFTest extends TestCase
{
    private string $exampleXml;

    protected function setUp(): void
    {
        $this->exampleXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<nitf xmlns="http://iptc.org/std/NITF/2006-10-18/">
  <head>
    <docdata>
      <doc-id id-string="test-id-123"/>
      <date.release norm="2026-01-15T00:01:00Z"/>
      <identified-content>
        <classifier type="tncms:flag" value="advertorial"/>
        <classifier type="tncms:asset" value="article"/>
      </identified-content>
      <key-list>
        <keyword key="#vac_featured"/>
        <keyword key="#prnewswire"/>
      </key-list>
    </docdata>
    <pubdata type="web" position.section="news/sports" position.sequence="5"/>
  </head>
  <body>
    <body.head>
      <hedline>
        <hl1>Test Headline</hl1>
        <hl2>Test Subhead</hl2>
      </hedline>
      <byline>By Test Author</byline>
      <abstract>
        <p>This is the summary text.</p>
      </abstract>
    </body.head>
    <body.content>
      <p>First paragraph of the body.</p>
      <p>Second paragraph of the body.</p>
      <media media-type="image">
        <media-reference source="image1.jpg" name="thumbnail" mime-type="image/jpeg"/>
        <media-reference source="image2.jpg"/>
      </media>
    </body.content>
  </body>
</nitf>
XML;
    }

    public function testFromXmlParsesId(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame('test-id-123', $ntf->id);
    }

    public function testFromXmlParsesHeadline(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame('Test Headline', $ntf->headline);
    }

    public function testFromXmlParsesSubhead(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame('Test Subhead', $ntf->subhead);
    }

    public function testFromXmlParsesByline(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame('By Test Author', $ntf->byline);
    }

    public function testFromXmlParsesSummary(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame('This is the summary text.', $ntf->summary);
    }

    public function testFromXmlParsesBody(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertStringContainsString('First paragraph', $ntf->body);
        $this->assertStringContainsString('Second paragraph', $ntf->body);
    }

    public function testFromXmlParsesKeywords(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame(['#vac_featured', '#prnewswire'], $ntf->keywords);
    }

    public function testFromXmlParsesCategories(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame([
            ['type' => 'tncms:flag', 'value' => 'advertorial'],
            ['type' => 'tncms:asset', 'value' => 'article'],
        ], $ntf->categories);
    }

    public function testFromXmlParsesImages(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertCount(2, $ntf->images);
        $this->assertSame('image1.jpg', $ntf->images[0]['source']);
        $this->assertSame('thumbnail', $ntf->images[0]['name']);
        $this->assertSame('image/jpeg', $ntf->images[0]['mimeType']);
        $this->assertSame('image2.jpg', $ntf->images[1]['source']);
    }

    public function testFromXmlParsesPublishedAt(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertNotNull($ntf->publishedAt);
        $this->assertSame('2026-01-15T00:01:00+00:00', $ntf->publishedAt->format('c'));
    }

    public function testFromXmlParsesSection(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame('news/sports', $ntf->section);
    }

    public function testFromXmlParsesType(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $this->assertSame('web', $ntf->type);
    }

    public function testToSearchableReturnsAllFields(): void
    {
        $ntf = NTF::fromXml($this->exampleXml);
        $searchable = $ntf->toSearchable();

        $this->assertArrayHasKey('id', $searchable);
        $this->assertArrayHasKey('headline', $searchable);
        $this->assertArrayHasKey('subhead', $searchable);
        $this->assertArrayHasKey('byline', $searchable);
        $this->assertArrayHasKey('summary', $searchable);
        $this->assertArrayHasKey('body', $searchable);
        $this->assertArrayHasKey('keywords', $searchable);
        $this->assertArrayHasKey('categories', $searchable);
        $this->assertArrayHasKey('images', $searchable);
        $this->assertArrayHasKey('publishedAt', $searchable);
        $this->assertArrayHasKey('section', $searchable);
        $this->assertArrayHasKey('type', $searchable);
    }

    public function testFromFile(): void
    {
        $ntf = NTF::fromFile(__DIR__ . '/../example.xml');
        $this->assertNotEmpty($ntf->id);
        $this->assertNotEmpty($ntf->headline);
    }

    public function testFromFileThrowsExceptionForMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('File not found');
        NTF::fromFile('/nonexistent/file.xml');
    }

    public function testFromXmlThrowsExceptionForInvalidXml(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to parse XML');
        NTF::fromXml('not xml at all');
    }

    public function testEmptyXmlDeclarationIsStripped(): void
    {
        $xmlWithDeclaration = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $this->exampleXml;
        $ntf = NTF::fromXml($xmlWithDeclaration);
        $this->assertSame('test-id-123', $ntf->id);
    }

    public function testMinimalXmlWithOnlyDocId(): void
    {
        $minimalXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<nitf xmlns="http://iptc.org/std/NITF/2006-10-18/">
  <head>
    <docdata>
      <doc-id id-string="minimal-id"/>
    </docdata>
  </head>
  <body>
    <body.head>
      <hedline>
        <hl1>Minimal Headline</hl1>
      </hedline>
    </body.head>
    <body.content>
      <p>Content</p>
    </body.content>
  </body>
</nitf>
XML;
        $ntf = NTF::fromXml($minimalXml);
        $this->assertSame('minimal-id', $ntf->id);
        $this->assertSame('Minimal Headline', $ntf->headline);
        $this->assertSame('Content', $ntf->body);
    }

    public function testFromZipParsesMultipleFiles(): void
    {
        $zipPath = $this->createTestZip();

        try {
            $results = NTF::allFromZip($zipPath);
            
            $this->assertCount(2, $results);
            $this->assertSame('doc-1', $results[0]->id);
            $this->assertSame('doc-2', $results[1]->id);
            $this->assertSame('First Doc Headline', $results[0]->headline);
            $this->assertSame('Second Doc Headline', $results[1]->headline);
        } finally {
            unlink($zipPath);
        }
    }

    public function testFromZipSkipsInvalidXml(): void
    {
        $zipPath = $this->createTestZipWithInvalid();

        try {
            $results = NTF::allFromZip($zipPath);
            
            $this->assertCount(1, $results);
            $this->assertSame('doc-1', $results[0]->id);
        } finally {
            unlink($zipPath);
        }
    }

    public function testFromZipThrowsExceptionForMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('File not found');
        
        // Generators don't start executing until iterated
        foreach (NTF::fromZip('/nonexistent/file.zip') as $ntf) {
            // Won't reach here
        }
    }

    public function testFromZipGenerator(): void
    {
        $zipPath = $this->createTestZip();

        try {
            $count = 0;
            foreach (NTF::fromZip($zipPath) as $ntf) {
                $count++;
                $this->assertNotEmpty($ntf->id);
            }
            $this->assertSame(2, $count);
        } finally {
            unlink($zipPath);
        }
    }

    private function createTestZip(): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'ntf_test_') . '.zip';
        $zip = new \ZipArchive();
        $zip->open($tempFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        
        $zip->addFromString('doc1.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<nitf xmlns="http://iptc.org/std/NITF/2006-10-18/">
  <head>
    <docdata>
      <doc-id id-string="doc-1"/>
    </docdata>
  </head>
  <body>
    <body.head>
      <hedline><hl1>First Doc Headline</hl1></hedline>
    </body.head>
    <body.content><p>First doc body.</p></body.content>
  </body>
</nitf>
XML);

        $zip->addFromString('doc2.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<nitf xmlns="http://iptc.org/std/NITF/2006-10-18/">
  <head>
    <docdata>
      <doc-id id-string="doc-2"/>
    </docdata>
  </head>
  <body>
    <body.head>
      <hedline><hl1>Second Doc Headline</hl1></hedline>
    </body.head>
    <body.content><p>Second doc body.</p></body.content>
  </body>
</nitf>
XML);

        $zip->close();
        return $tempFile;
    }

    private function createTestZipWithInvalid(): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'ntf_test_') . '.zip';
        $zip = new \ZipArchive();
        $zip->open($tempFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        
        $zip->addFromString('doc1.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<nitf xmlns="http://iptc.org/std/NITF/2006-10-18/">
  <head>
    <docdata>
      <doc-id id-string="doc-1"/>
    </docdata>
  </head>
  <body>
    <body.head>
      <hedline><hl1>Valid Doc</hl1></hedline>
    </body.head>
    <body.content><p>Content</p></body.content>
  </body>
</nitf>
XML);

        $zip->addFromString('invalid.txt', 'not xml at all');
        
        $zip->close();
        return $tempFile;
    }
}