<?php
declare(strict_types=1);

namespace SuperSoft\Component\MailMerger\Site\Helper;

use Joomla\CMS\Factory;

final class Runtime
{
    /** Δημιουργεί workspace στον /tmp και επιστρέφει [dir, token] */
    public static function createWorkspace(int $userId): array
    {
        $rootTmp = rtrim(\JPATH_SITE, '/\\') . '/tmp/com_mailmerger';
        if (!is_dir($rootTmp)) {
            @mkdir($rootTmp, 0755, true);
        }
        $token = date('Ymd_His') . '_' . $userId . '_' . bin2hex(random_bytes(4));
        $dir   = $rootTmp . '/' . $token;
        @mkdir($dir, 0755, true);
        @mkdir($dir . '/assets', 0755, true);
        return [$dir, $token];
    }

    /** Απλό αποθήκευση upload αρχείου */
    public static function saveUploaded(array $file, string $targetPath): void
    {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException('Missing upload: ' . ($file['name'] ?? ''));
        }
        if (!@move_uploaded_file($file['tmp_name'], $targetPath)) {
            // σε ορισμένα Plesk χρειάζεται copy + unlink
            if (!@copy($file['tmp_name'], $targetPath)) {
                throw new \RuntimeException('Failed to save upload: ' . $targetPath);
            }
            @unlink($file['tmp_name']);
        }
    }

    /** Unzip assets zip (αν υπάρχει) στο $assetsDir */
    public static function extractZip(?string $zipPath, string $assetsDir): array
    {
        $found = [];
        if (!$zipPath || !is_file($zipPath)) {
            return $found;
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('Cannot open ZIP');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (substr($name, -1) === '/') continue;
            // κρατάμε μόνο ονόματα αρχείων (αγνοούμε nested dirs στο output)
            $base = basename($name);
            $data = $zip->getFromIndex($i);
            if ($data === false) continue;
            $dest = $assetsDir . '/' . $base;
            file_put_contents($dest, $data);
            $found[] = $base;
        }
        $zip->close();
        return $found;
    }

    /** Διαβάζει CSV (UTF-8) σε array of assoc rows */
    public static function readCsv(string $csvPath): array
    {
        $fh = fopen($csvPath, 'rb');
        if (!$fh) throw new \RuntimeException('Cannot open CSV');

        $header = null; $rows = [];
        while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            if ($header === null) {
                $header = array_map(fn($h) => mb_strtolower(trim((string)$h), 'UTF-8'), $row);
                continue;
            }
            $assoc = [];
            foreach ($header as $i => $key) {
                $assoc[$key] = isset($row[$i]) ? (string)$row[$i] : '';
            }
            $rows[] = $assoc;
        }
        fclose($fh);
        return ['header' => $header ?? [], 'rows' => $rows];
    }

    /** Απλό normalizer ονόματος για auto-match */
    private static function norm(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = preg_replace('/\s+/', '', $s);
        $s = preg_replace('/[^a-z0-9\p{Greek}\._-]+/u', '', $s);
        return (string)$s;
    }

    /**
     * Auto-match αρχείων εικόνας.
     * Αν υπάρχει στήλη p.x. "QRFile" στο CSV και έχει filename, το χρησιμοποιεί.
     * Αλλιώς δοκιμάζει name-based match: <Email> ή <Name> σε σχέση με filenames του ZIP.
     */
    public static function autoMatchAssets(array $rows, array $assetFiles, array $header): array
    {
        $byNorm = [];
        foreach ($assetFiles as $f) { $byNorm[self::norm($f)] = $f; }

        $colFile = null;
        foreach ($header as $h) {
            if (stripos($h, 'file') !== false) { $colFile = $h; break; }
        }
        $colEmail = null;
        foreach ($header as $h) {
            if (preg_match('/^email$/i', $h)) { $colEmail = $h; break; }
        }
        $colName = null;
        foreach ($header as $h) {
            if (preg_match('/^name|όνομα|student/i', $h)) { $colName = $h; break; }
        }

        $matched = 0; $unmatchedIdx = [];

        foreach ($rows as $i => &$row) {
            $file = '';
            if ($colFile && !empty($row[$colFile])) {
                $cand = basename((string)$row[$colFile]);
                $norm = self::norm($cand);
                $file = $byNorm[$norm] ?? '';
            }
            if (!$file && $colEmail && !empty($row[$colEmail])) {
                $norm = self::norm((string)$row[$colEmail]) . '.png';
                $file = $byNorm[$norm] ?? '';
            }
            if (!$file && $colName && !empty($row[$colName])) {
                $norm = self::norm((string)$row[$colName]) . '.png';
                $file = $byNorm[$norm] ?? '';
            }

            if ($file) { $row['_asset'] = $file; $matched++; }
            else { $row['_asset'] = ''; $unmatchedIdx[] = $i; }
        }
        return ['rows' => $rows, 'matched' => $matched, 'unmatched' => $unmatchedIdx];
    }
}
