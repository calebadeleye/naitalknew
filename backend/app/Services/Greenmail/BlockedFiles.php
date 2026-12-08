<?php

namespace App\Services\Greenmail;

use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Program and script files can't be sent by email (like Gmail). The mail
 * server refuses them too, in and out (rspamd: /etc/rspamd/lua.local.d/
 * blocked_attachments.lua, same list); checking here gives a clear message
 * before anything is sent. Keep the list in step with that file and with
 * BLOCKED_EXTENSIONS in src/greenmail/Composer.tsx.
 */
class BlockedFiles
{
    public const EXTENSIONS = [
        'ade', 'adp', 'apk', 'appx', 'appxbundle', 'bat', 'cab', 'chm', 'cmd', 'com', 'cpl', 'diagcab', 'diagcfg', 'diagpack',
        'dll', 'dmg', 'ex', 'ex_', 'exe', 'hta', 'img', 'ins', 'iso', 'isp', 'jar', 'jnlp', 'js', 'jse', 'lib', 'lnk', 'mde', 'msc', 'msi',
        'msix', 'msixbundle', 'msp', 'mst', 'nsh', 'pif', 'ps1', 'psm1', 'scr', 'sct', 'shb', 'sys', 'vb', 'vbe', 'vbs', 'vhd', 'vhdx',
        'vxd', 'wsc', 'wsf', 'wsh', 'xll',
    ];

    public const MESSAGE = 'Program and script files (such as .exe, .bat, .js or .msi) can’t be sent by email, for security. Share them as a download link instead.';

    /** "setup.EXE", "invoice.pdf.exe " → true. */
    public static function isBlockedName(?string $name): bool
    {
        $name = rtrim(strtolower((string) $name), " .\t");
        $extension = str_contains($name, '.') ? substr($name, strrpos($name, '.') + 1) : '';

        return $extension !== '' && in_array($extension, self::EXTENSIONS, true);
    }

    /** The first blocked file among the uploads (or inside an uploaded zip), else null. */
    public static function firstBlocked(array $uploads): ?string
    {
        foreach ($uploads as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $name = $file->getClientOriginalName();
            if (self::isBlockedName($name)) {
                return $name;
            }
            if (str_ends_with(strtolower($name), '.zip') && class_exists(ZipArchive::class)) {
                $zip = new ZipArchive;
                if ($zip->open($file->getRealPath()) === true) {
                    for ($i = 0; $i < min($zip->numFiles, 5000); $i++) {
                        $inner = (string) $zip->getNameIndex($i);
                        if (self::isBlockedName($inner)) {
                            $zip->close();

                            return "{$name} ({$inner})";
                        }
                    }
                    $zip->close();
                }
            }
        }

        return null;
    }
}
