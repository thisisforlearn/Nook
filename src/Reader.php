<?php
// src/Reader.php - EPUB / PDF / TXT reading helpers for Nook

declare(strict_types=1);

namespace Nook;

use RuntimeException;

class Reader
{
    /**
     * Return readable chapters for an EPUB file.
     * Each chapter: ['title' => ..., 'href' => ..., 'body' => ...]
     */
    public static function epubChapters(string $epubPath): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP Zip extension is required to read EPUB files.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($epubPath) !== true) {
            throw new RuntimeException('Could not open EPUB archive.');
        }

        $opfPath = self::findOpf($zip);
        if (!$opfPath) {
            $zip->close();
            throw new RuntimeException('No OPF manifest found in EPUB.');
        }

        $baseDir = dirname($opfPath);
        $opf = $zip->getFromName($opfPath) ?: '';
        [$manifest, $spine] = self::parseOpf($opf, $baseDir);

        $chapters = [];
        foreach ($spine as $idref) {
            $fullPath = $manifest[$idref] ?? null;
            if (!$fullPath) {
                continue;
            }
            $content = $zip->getFromName($fullPath);
            if ($content === false) {
                continue;
            }
            $title = self::extractTitle((string) $content);
            $body = self::cleanChapter((string) $content);
            $chapters[] = [
                'title' => $title ?: ('Chapter ' . (count($chapters) + 1)),
                'href' => $fullPath,
                'body' => $body,
            ];
        }

        $zip->close();
        return $chapters;
    }

    /**
     * Extract cover image from EPUB -> temp file path or null.
     */
    public static function extractCover(string $epubPath): ?string
    {
        if (!class_exists('ZipArchive')) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($epubPath) !== true) {
            return null;
        }

        $opfPath = self::findOpf($zip);
        if (!$opfPath) {
            $zip->close();
            return null;
        }

        $baseDir = dirname($opfPath);
        $opf = $zip->getFromName($opfPath) ?: '';
        [$manifest] = self::parseOpf($opf, $baseDir);

        // Find cover image path
        $coverPath = self::findCoverPath($opf, $baseDir, $manifest);
        $content = $coverPath ? $zip->getFromName($coverPath) : false;
        $zip->close();

        if ($content === false) {
            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'nook_cover_');
        if ($tmp === false) {
            return null;
        }
        file_put_contents($tmp, $content);
        return $tmp;
    }

    /**
     * Sanitize an EPUB chapter body to a safe HTML subset (prevents stored XSS).
     */
    public static function sanitizeChapter(string $html): string
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        $body = $doc->getElementsByTagName('body')->item(0);
        $root = $body ?: $doc;
        $allowed = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'em', 'strong', 'i', 'b',
                    'u', 'ul', 'ol', 'li', 'blockquote', 'br', 'img', 'div', 'span', 'a'];
        $walk = function (\DOMNode $node) use (&$walk, $allowed): string {
            $out = '';
            foreach ($node->childNodes as $child) {
                if ($child instanceof \DOMText) {
                    $out .= htmlspecialchars($child->nodeValue ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    continue;
                }
                if (!$child instanceof \DOMElement) {
                    continue;
                }
                $tag = strtolower($child->tagName);
                if (!in_array($tag, $allowed, true)) {
                    $out .= $walk($child);
                    continue;
                }
                $attrs = '';
                if ($tag === 'img' && $child->hasAttribute('src')) {
                    $src = $child->getAttribute('src');
                    $lower = strtolower($src);
                    if (str_starts_with($lower, 'data:')
                        || str_starts_with($lower, 'javascript:')
                        || str_starts_with($lower, 'vbscript:')
                        || str_starts_with($lower, 'file:')
                        || str_starts_with($lower, 'http://')
                        || str_starts_with($lower, 'https://')) {
                        $attrs = '';
                    } elseif (!str_starts_with($src, '/')) {
                        $attrs = ' src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"';
                    }
                }
                $out .= '<' . $tag . $attrs . '>' . $walk($child) . '</' . $tag . '>';
            }
            return $out;
        };
        return $walk($root);
    }

    // Find the OPF path via container.xml (namespace-safe) with a fallback scan.
    private static function findOpf(\ZipArchive $zip): ?string
    {
        $container = $zip->getFromName('META-INF/container.xml') ?: '';
        if ($container !== '') {
            $doc = new \DOMDocument();
            if (@$doc->loadXML($container)) {
                $xp = new \DOMXPath($doc);
                $nodes = $xp->query('//*[local-name()="rootfile"]/@full-path');
                if ($nodes && $nodes->length > 0) {
                    return $nodes->item(0)->nodeValue;
                }
            }
        }
        // Fallback: scan archive entries (ZipArchive is Countable, not Traversable).
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false && str_ends_with($name, '.opf')) {
                return $name;
            }
        }
        return null;
    }

    // Parse manifest + spine from OPF using DOM (attribute-order independent).
    // Returns [manifest(id => archive-relative-path), spine(idrefs)].
    private static function parseOpf(string $opf, string $baseDir): array
    {
        $manifest = [];
        $spine = [];
        $doc = new \DOMDocument();
        if (!@$doc->loadXML($opf)) {
            return [$manifest, $spine];
        }
        $xp = new \DOMXPath($doc);

        $items = $xp->query('//*[local-name()="item"]') ?: [];
        foreach ($items as $item) {
            $id = $item->getAttribute('id');
            $href = $item->getAttribute('href');
            if ($id === '' || $href === '') {
                continue;
            }
            // Resolve href relative to the OPF directory exactly once.
            $manifest[$id] = ($baseDir !== '.' && !str_starts_with($href, $baseDir . '/'))
                ? $baseDir . '/' . $href
                : $href;
        }

        $refs = $xp->query('//*[local-name()="itemref"]') ?: [];
        foreach ($refs as $ref) {
            $spine[] = $ref->getAttribute('idref');
        }
        return [$manifest, $spine];
    }

    // Find cover image archive path from OPF metadata + manifest.
    private static function findCoverPath(string $opf, string $baseDir, array $manifest): ?string
    {
        $href = null;
        $doc = new \DOMDocument();
        if (@$doc->loadXML($opf)) {
            $xp = new \DOMXPath($doc);
            $nodes = $xp->query('//*[local-name()="item" and contains(@properties,"cover-image")]/@href') ?: [];
            if ($nodes->length > 0) {
                $href = $nodes->item(0)->nodeValue;
            }
            if (!$href) {
                $nodes = $xp->query('//*[local-name()="meta" and @name="cover"]/@content') ?: [];
                if ($nodes->length > 0) {
                    $coverId = $nodes->item(0)->nodeValue;
                    $href = $manifest[$coverId] ?? null;
                    if ($href) {
                        return $href; // manifest value already resolved
                    }
                }
            }
        }
        if (!$href) {
            foreach ($manifest as $path) {
                if (preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $path)) {
                    return $path;
                }
            }
            return null;
        }
        return ($baseDir !== '.' && !str_starts_with($href, $baseDir . '/'))
            ? $baseDir . '/' . $href
            : $href;
    }

    private static function extractTitle(string $html): string
    {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            return trim(strip_tags($m[1]));
        }
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $m)) {
            return trim(strip_tags($m[1]));
        }
        return '';
    }

    private static function cleanChapter(string $html): string
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return $html;
        }
        return $doc->saveHTML($body);
    }
}
