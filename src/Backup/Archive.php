<?php

declare(strict_types=1);

namespace Systopic\System\Backup;

/** Copies nested archives and media with bounded PHP memory. */
final class Archive
{
    public static function copyEntryToFile(\ZipArchive $archive, string $entry, string $target): void
    {
        $info = $archive->statName($entry);
        $input = $info === false ? false : $archive->getStream($entry);
        if ($input === false) throw new \RuntimeException('Cannot read archive entry: ' . $entry);
        $output = @fopen($target, 'wb');
        if ($output === false) {
            fclose($input);
            throw new \RuntimeException('Cannot write extracted file: ' . $entry);
        }
        try {
            $bytes = stream_copy_to_stream($input, $output);
        } finally {
            fclose($input);
            fclose($output);
        }
        if ($bytes === false || $bytes !== (int) $info['size']) {
            @unlink($target);
            throw new \RuntimeException('Incomplete archive entry: ' . $entry);
        }
    }
}
