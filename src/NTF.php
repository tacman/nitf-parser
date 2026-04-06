<?php

declare(strict_types=1);

namespace Tacman\NTF;

use DateTime;
use SimpleXMLElement;
use ZipArchive;

class NTF
{
    public string $id;
    public string $headline;
    public string $subhead = '';
    public string $byline = '';
    public string $summary = '';
    public string $body = '';
    public array $keywords = [];
    public array $categories = [];
    public array $images = [];
    public ?DateTime $publishedAt = null;
    public ?DateTime $modifiedAt = null;
    public ?string $section = null;
    public ?string $type = null;

    public static function fromXml(string $xml): static
    {
        $xml = trim($xml);
        if (str_starts_with($xml, '<?xml')) {
            $xml = preg_replace('/<\?xml[^?]*\?>\s*/', '', $xml, 1);
        }

        $element = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        if ($element === false) {
            throw new \RuntimeException('Failed to parse XML');
        }

        return static::parseElement($element);
    }

    public static function fromFile(string $path): static
    {
        if (!file_exists($path)) {
            throw new \RuntimeException("File not found: {$path}");
        }

        return static::fromXml(file_get_contents($path) ?: '');
    }

    /**
     * Iterate over XML files in a zip archive.
     * Yields NTF instances for each valid XML file found.
     *
     * @param string $path Path to the zip file
     * @return \Generator<int, static>
     */
    public static function fromZip(string $path): \Generator
    {
        if (!file_exists($path)) {
            throw new \RuntimeException("File not found: {$path}");
        }

        $zip = new ZipArchive();
        $opened = $zip->open($path);
        if ($opened !== true) {
            throw new \RuntimeException("Failed to open zip file: {$path} (error: {$opened})");
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name === null || str_ends_with($name, '/')) {
                    continue;
                }

                if (!str_ends_with(strtolower($name), '.xml')) {
                    continue;
                }

                $content = $zip->getFromIndex($i);
                if ($content === false) {
                    continue;
                }

                try {
                    yield static::fromXml($content);
                } catch (\RuntimeException) {
                    continue;
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Process all NITF files from a zip and return as array.
     *
     * @param string $path Path to the zip file
     * @return array<int, static>
     */
    public static function allFromZip(string $path): array
    {
        return iterator_to_array(static::fromZip($path));
    }

    private static function parseElement(SimpleXMLElement $element): static
    {
        $nitf = new static();
        $namespaces = $element->getNamespaces(true);

        $body = null;
        if (isset($namespaces[''])) {
            $body = $element->body;
        } else {
            $body = $element->body;
        }

        if (isset($namespaces[''])) {
            $head = $element->head;
            $docdata = $head->docdata;
            $docId = $docdata->{'doc-id'};
            $nitf->id = (string) $docId['id-string'];

            $dateRelease = $docdata->{'date.release'};
            if (isset($dateRelease['norm'])) {
                $norm = (string) $dateRelease['norm'];
                $nitf->publishedAt = $norm ? new DateTime($norm) : null;
            }

            $identifiedContent = $docdata->{'identified-content'};
            if ($identifiedContent) {
                foreach ($identifiedContent->classifier as $classifier) {
                    $type = (string) $classifier['type'] ?: '';
                    $value = (string) $classifier['value'] ?: '';
                    if ($type && $value) {
                        $nitf->categories[] = ['type' => $type, 'value' => $value];
                    }
                }
            }

            $keyList = $docdata->{'key-list'};
            if ($keyList) {
                foreach ($keyList->keyword as $keyword) {
                    $key = (string) $keyword['key'];
                    if ($key) {
                        $nitf->keywords[] = $key;
                    }
                }
            }

            $revisionHistory = $head->{'revision-history'};
            if ($revisionHistory && isset($revisionHistory['norm'])) {
                $norm = (string) $revisionHistory['norm'];
                $nitf->modifiedAt = $norm ? new DateTime($norm) : null;
            }

            foreach ($head->pubdata as $pubdata) {
                if (isset($pubdata['position.section'])) {
                    $nitf->section = (string) $pubdata['position.section'];
                }
                if (isset($pubdata['type'])) {
                    $nitf->type = (string) $pubdata['type'];
                }
            }

            $bodyHead = $body->{'body.head'};
            $hedline = $bodyHead->hedline;
            $nitf->headline = (string) ($hedline->hl1 ?? '');
            $nitf->subhead = (string) ($hedline->hl2 ?? '');
            $nitf->byline = (string) ($bodyHead->byline ?? '');

            $abstract = $bodyHead->abstract;
            if ($abstract) {
                $nitf->summary = static::extractText($abstract);
            }

            $bodyContent = $body->{'body.content'};
            $paragraphs = [];
            $images = [];
            static::extractBodyContent($bodyContent, $paragraphs, $images);
            $nitf->body = implode("\n\n", $paragraphs);
            $nitf->images = $images;
        } else {
            if (isset($element['id-string'])) {
                $nitf->id = (string) $element['id-string'];
            }
        }

        return $nitf;
    }

    private static function extractText(SimpleXMLElement $element): string
    {
        $text = '';
        foreach ($element->children() as $child) {
            $text .= static::extractText($child);
        }
        $text .= (string) $element;
        return trim($text);
    }

    private static function extractBodyContent(SimpleXMLElement $element, array &$paragraphs, array &$images): void
    {
        foreach ($element->children() as $child) {
            $childName = $child->getName();
            
            if ($childName === 'p') {
                $text = static::extractText($child);
                if ($text) {
                    $paragraphs[] = $text;
                }
            } elseif ($childName === 'media') {
                foreach ($child->{'media-reference'} as $mediaRef) {
                    $source = (string) $mediaRef['source'];
                    if ($source) {
                        $images[] = [
                            'source' => $source,
                            'name' => (string) ($mediaRef['name'] ?? ''),
                            'mimeType' => (string) ($mediaRef['mime-type'] ?? ''),
                        ];
                    }
                }
            } elseif (in_array($childName, ['block', 'ol', 'ul', 'table', 'bq'])) {
                static::extractBodyContent($child, $paragraphs, $images);
            }
        }
    }

    public function toSearchable(): array
    {
        return [
            'id' => $this->id,
            'headline' => $this->headline,
            'subhead' => $this->subhead,
            'byline' => $this->byline,
            'summary' => $this->summary,
            'body' => $this->body,
            'keywords' => $this->keywords,
            'categories' => $this->categories,
            'images' => $this->images,
            'publishedAt' => $this->publishedAt?->format('c'),
            'modifiedAt' => $this->modifiedAt?->format('c'),
            'section' => $this->section,
            'type' => $this->type,
        ];
    }
}