<?php
declare(strict_types=1);

namespace SuperSoft\Component\MailMerger\Site\Helper;

final class Template
{
    /** Απόδοση HTML template για μια γραμμή CSV (με αντικαταστάσεις). */
    public static function render(string $html, array $row, string $assetsDir): string
    {
        // {file:Field|fallback} -> επιστρέφει ΜΟΝΟ URL (data URI), ΟΧΙ <img>
        $out = preg_replace_callback('/\{file:([^}|]+)(?:\|([^}]+))?\}/u', function ($m) use ($row, $assetsDir) {
            $info = self::resolveFileInfo($row, $assetsDir, trim($m[1]), isset($m[2]) ? trim((string)$m[2]) : '');
            return $info['url'] ?? '';
        }, $html);

        // {Field} -> escaped value
        $out = preg_replace_callback('/\{([A-Za-z0-9_\p{Greek}\-\. ]+)\}/u', function ($m) use ($row) {
            $col = mb_strtolower(trim($m[1]), 'UTF-8');
            $val = $row[$col] ?? '';
            return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }, $out);

        return $out;
    }

    /** Επιστρέφει πληροφορίες για ένα {file:...|fallback} (label/source/filename/mime/url) */
    public static function resolveFileInfo(array $row, string $assetsDir, string $col, string $fallback = ''): array
    {
        $filename = '';
        $source   = 'missing';
        $col      = mb_strtolower($col, 'UTF-8');

        if (isset($row[$col]) && $row[$col] !== '') {
            $filename = basename((string)$row[$col]);
            $source   = 'column';
        } elseif (!empty($row['_asset'])) {
            $filename = basename((string)$row['_asset']);
            $source   = 'asset';
        }

        if ($filename === '') {
            if ($fallback !== '') {
                return ['label' => $col, 'source' => 'fallback', 'filename' => '', 'mime' => '', 'url' => $fallback];
            }
            return ['label' => $col, 'source' => 'missing', 'filename' => '', 'mime' => '', 'url' => ''];
        }

        $path = rtrim($assetsDir, '/\\') . '/' . $filename;
        if (!is_file($path)) {
            if ($fallback !== '') {
                return ['label' => $col, 'source' => 'fallback', 'filename' => $filename, 'mime' => '', 'url' => $fallback];
            }
            return ['label' => $col, 'source' => 'missing', 'filename' => $filename, 'mime' => '', 'url' => ''];
        }

        $data = file_get_contents($path);
        $mime = self::guessMime($filename);
        $b64  = base64_encode($data);
        $url  = 'data:' . $mime . ';base64,' . $b64;

        return ['label' => $col, 'source' => $source, 'filename' => $filename, 'mime' => $mime, 'url' => $url];
    }

    /** Σαρώνει το template και επιστρέφει όλους τους tokens {file:col|fallback} */
    public static function scanFileTokens(string $html): array
    {
        $out = [];
        if (preg_match_all('/\{file:([^}|]+)(?:\|([^}]+))?\}/u', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $tok) {
                $out[] = ['col' => mb_strtolower(trim($tok[1]), 'UTF-8'), 'fallback' => isset($tok[2]) ? trim((string)$tok[2]) : ''];
            }
        }
        return $out;
    }

    private static function guessMime(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return match ($ext) {
            'png'  => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'svg'  => 'image/svg+xml',
            'pdf'  => 'application/pdf',
            default => 'application/octet-stream',
        };
    }
}