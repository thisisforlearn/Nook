<?php
// src/Reader.php - EPUB / PDF / TXT reading helpers for Nook

declare(strict_types=1);

namespace Nook;

use RuntimeException;

class Reader
{
    // Return a readable chapter structure for an EPUB file.
    // Each chapter: ['title' => ..., 'href' => ..., 'body' => ...]
    public static function epubChapters(string $epubPath): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP Zip extension is required to read EPUB files.');
        }
        $zip = new ZipArchive();
        if ($zip->open($epubPath) !== true) {
            throw new RuntimeException('Could not open EPUB archive.');
        }

        // Find container.xml -> rootfile OPF path
        $container = $zip->getFromName('META-INF/container.xml') ?: '';
        $opfPath = self::xmlMatch($container, '/rootfiles/rootfile/@full-path');
        if (!$opfPath) {
            // fallback: look for any .opf
            foreach (new \RecursiveIteratorIterator($zip) as $f) {
                if (str_ends_with($f->getFilename(), '.opf')) {
                    $opfPath = $f->getName();
                    break;
                }
            }
        }
        if (!$opfPath) {
            $zip->close();
            throw new RuntimeException('No OPF manifest found in EPUB.');
        }

        $baseDir = dirname($opfPath);
        $opf = $zip->getFromName($opfPath) ?: '';

        // Manifest items
        preg_match_all('/<item[^>]+id="([^"]+)"[^>]+href="([^"]+)"[^>]*>/i', $opf, $items, PREG_SET_ORDER);
        $manifest = [];
        foreach ($items as $item) {
            $manifest[$item[1]] = $baseDir === '.' ? $item[2] : ($baseDir . '/' . $item[2]);
        }

        // Spine order (IDREFs)
        preg_match_all('/<itemref[^>]+idref="([^"]+)"[^>]*>/i', $opf, $spineMatches);
        $spine = $spineMatches[1] ?? [];

        $chapters = [];
        foreach ($spine as $idref) {
            $href = $manifest[$idref] ?? null;
            if (!$href) {
                continue;
            }
            $fullPath = $baseDir === '.' ? $href : ($baseDir . '/' . $href);
            $content = $zip->getFromName($fullPath);
            if ($content === false) {
                continue;
            }
            $title = self::extractTitle((string) $content);
            $body = self::cleanChapter((string) $content);
            $chapters[] = [
                'title' => $title ?: ('Chapter ' . (count($chapters) + 1)),
                'href' => $href,
                'body' => $body,
            ];
        }

        $zip->close();
        return $chapters;
    }

    // Extract cover image from EPUB -> returns path to temp cover file or null
    public static function extractCover(string $epubPath): ?string
    {
        if (!class_exists('ZipArchive')) {
            return null;
        }
        $zip = new ZipArchive();
        if ($zip->open($epubPath) !== true) {
            return null;
        }

        $container = $zip->getFromName('META-INF/container.xml') ?: '';
        $opfPath = self::xmlMatch($container, '/rootfiles/rootfile/@full-path');
        if (!$opfPath) {
            foreach (new \RecursiveIteratorIterator($zip) as $f) {
                if (str_ends_with($f->getFilename(), '.opf')) {
                    $opfPath = $f->getName();
                    break;
                }
            }
        }
        if (!$opfPath) {
            $zip->close();
            return null;
        }

        $baseDir = dirname($opfPath);
        $opf = $zip->getFromName($opfPath) ?: '';

        // Find cover image: look for item with properties="cover-image" then get its href
        preg_match_all('/<item[^>]+id="([^"]+)"[^>]+href="([^"]+)"[^>]*>/i', $opf, $items, PREG_SET_ORDER);
        $manifest = [];
        foreach ($items as $item) {
            $manifest[$item[1]] = $baseDir === '.' ? $item[2] : ($baseDir . '/' . $item[2]);
        }

        $coverHref = null;
        if (preg_match('/<item[^>]+id="cover"[^>]+href="([^"]+)"[^>]*>/i', $opf, $m)) {
            $coverHref = $m[1];
        } elseif (preg_match('/properties="cover-image"[^>]+href="([^"]+)"/i', $opf, $m)) {
            $coverHref = $m[1];
        } elseif (preg_match('/<item[^>]+id="([^"]*cover[^"]*)"[^>]+href="([^"]+)"[^>]*>/i', $opf, $m)) {
            $coverHref = $m[2];
        }

        if (!$coverHref) {
            // fallback: first image in manifest
            foreach ($manifest as $href) {
                if (preg_match('/\.(jpg|jpeg|png|gif)$/i', $href)) {
                    $coverHref = $href;
                    break;
                }
            }
        }

        if (!$coverHref) {
            $zip->close();
            return null;
        }

        $fullPath = $baseDir === '.' ? $coverHref : ($baseDir . '/' . $coverHref);
        $content = $zip->getFromName($fullPath);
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

    public static function pdfViewerUrl(string $filePath): string
    {
        // PDF.js viewer, pass file through a PHP proxy so we can set headers
        return '/public/vendor/pdfjs/web/viewer.php?file=' . urlencode($filePath);
    }

    private static function xmlMatch(string $xml, string $xpath): ?string
    {
        $doc = new \DOMDocument();
        @$doc->loadXML($xml);
        $xp = new \DOMXPath($doc);
        $nodes = $xp->query($xpath);
        return $nodes->length > 0 ? $nodes->item(0)->nodeValue : null;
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
