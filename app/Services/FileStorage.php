<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use finfo;
use InvalidArgumentException;
use RuntimeException;

/**
 * Private files: homework materials now, submitted work from T11.
 *
 * - Only the extensions below are accepted, and the file's real content
 *   (finfo) must match its extension, so a script cannot pass as a PDF.
 * - A file may be at most `upload_max_mb` MB (settings; 10 by default), and an
 *   assignment or a submission holds at most five files.
 * - Files live outside the web root, in storage/uploads/{area}/, under a random
 *   name with no extension. They are only ever sent by FileResponse, as a
 *   download, after a policy has allowed it.
 */
final class FileStorage
{
    public const MAX_FILES = 5;

    /** storage/uploads/… */
    private const AREAS = ['assignments', 'submissions'];

    /**
     * extension => [the type it is stored and served as, the types finfo may report for it].
     * Office files are ZIP or OLE containers, which finfo sometimes reports as such.
     */
    private const TYPES = [
        'pdf'  => ['application/pdf', ['application/pdf']],
        'doc'  => ['application/msword', ['application/msword', 'application/vnd.ms-office', 'application/CDFV2']],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                   ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip']],
        'ppt'  => ['application/vnd.ms-powerpoint', ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/CDFV2']],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation',
                   ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip']],
        'xls'  => ['application/vnd.ms-excel', ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2']],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                   ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip']],
        'odt'  => ['application/vnd.oasis.opendocument.text', ['application/vnd.oasis.opendocument.text', 'application/zip']],
        'txt'  => ['text/plain', []],   // any text/* except the kinds below
        'jpg'  => ['image/jpeg', ['image/jpeg']],
        'jpeg' => ['image/jpeg', ['image/jpeg']],
        'png'  => ['image/png', ['image/png']],
        'zip'  => ['application/zip', ['application/zip', 'application/x-zip-compressed']],
    ];

    /** Text that must not pass as a .txt file. */
    private const NOT_PLAIN_TEXT = ['text/html', 'text/x-php', 'text/javascript', 'text/x-shellscript', 'text/xml'];

    /** The allowed types in words, for hints and messages. */
    public static function typesLabel(): string
    {
        return 'PDF, Word, PowerPoint, Excel, ODT, TXT, JPG, PNG dhe ZIP';
    }

    /** For <input type="file" accept="…">: ".pdf,.doc,…" (a hint for the picker; the server decides). */
    public static function accept(): string
    {
        return '.' . implode(',.', array_keys(self::TYPES));
    }

    /** The largest file accepted, in MB (setting upload_max_mb, 1–50, 10 by default). */
    public static function maxMegabytes(): int
    {
        return max(1, min(50, (int) Setting::get('upload_max_mb', '10')));
    }

    public static function maxBytes(): int
    {
        return self::maxMegabytes() * 1024 * 1024;
    }

    /**
     * The files sent by an <input type="file" name="files[]" multiple>, without
     * the empty slot a browser sends when nothing was chosen. A malformed field
     * (e.g. files[a][b]) is ignored.
     *
     * @return list<array{name: string, tmp_name: string, error: int, size: int}>
     */
    public static function uploads(mixed $field): array
    {
        if (!is_array($field) || !isset($field['name'], $field['tmp_name'], $field['error'], $field['size'])) {
            return [];
        }

        $names = (array) $field['name'];
        $tmpNames = (array) $field['tmp_name'];
        $errors = (array) $field['error'];
        $sizes = (array) $field['size'];
        $files = [];

        foreach ($names as $i => $name) {
            $tmp = $tmpNames[$i] ?? null;
            $error = $errors[$i] ?? null;
            $size = $sizes[$i] ?? null;

            if (!is_string($name) || !is_string($tmp) || !is_int($error) || !is_int($size) || $error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $files[] = ['name' => $name, 'tmp_name' => $tmp, 'error' => $error, 'size' => $size];
        }

        return $files;
    }

    /**
     * Check uploads before anything is stored. Every refused file gets its own
     * message, naming it.
     *
     * @param list<array{name: string, tmp_name: string, error: int, size: int}> $uploads
     * @return array{0: list<array{name: string, tmp_name: string, size: int, extension: string}>, 1: list<string>}
     */
    public static function check(array $uploads): array
    {
        $accepted = [];
        $errors = [];
        $tooLarge = ' është më i madh se ' . self::maxMegabytes() . ' MB.';
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($uploads as $upload) {
            $extension = self::extension($upload['name']);
            $name = self::cleanName($upload['name'], $extension);
            $label = '“' . $name . '”';

            // The first problem that applies; the costly checks run only when the cheap ones pass.
            $error = match (true) {
                in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) => $label . $tooLarge,
                $upload['error'] === UPLOAD_ERR_PARTIAL => $label . ' nuk u ngarkua plotësisht. Provoni përsëri.',
                $upload['error'] !== UPLOAD_ERR_OK      => $label . ' nuk mund të ngarkohej. Provoni përsëri.',
                !isset(self::TYPES[$extension])         => $label . ' nuk lejohet. Lejohen vetëm skedarët ' . self::typesLabel() . '.',
                $upload['size'] <= 0                    => $label . ' është bosh.',
                $upload['size'] > self::maxBytes()      => $label . $tooLarge,
                !is_uploaded_file($upload['tmp_name'])  => $label . ' nuk mund të ngarkohej. Provoni përsëri.',
                !self::contentMatches($extension, (string) $finfo->file($upload['tmp_name']))
                    => 'Përmbajtja e ' . $label . ' nuk përputhet me llojin e skedarit (.' . $extension . ').',
                default => null,
            };

            if ($error !== null) {
                $errors[] = $error;
                continue;
            }

            $accepted[] = ['name' => $name, 'tmp_name' => $upload['tmp_name'], 'size' => $upload['size'], 'extension' => $extension];
        }

        return [$accepted, $errors];
    }

    /**
     * Move a checked upload into storage under a new random name.
     *
     * @param array{name: string, tmp_name: string, size: int, extension: string} $file from check()
     * @return array{original_name: string, stored_name: string, mime_type: string, size_bytes: int}
     */
    public static function store(array $file, string $area): array
    {
        $storedName = bin2hex(random_bytes(16));

        if (!move_uploaded_file($file['tmp_name'], self::path($area, $storedName))) {
            throw new RuntimeException("An upload could not be moved into storage/uploads/{$area}.");
        }

        return [
            'original_name' => $file['name'],
            'stored_name'   => $storedName,
            'mime_type'     => self::TYPES[$file['extension']][0],
            'size_bytes'    => $file['size'],
        ];
    }

    /**
     * Store content made by the system itself (demo data), as store() would store an upload.
     *
     * @return array{original_name: string, stored_name: string, mime_type: string, size_bytes: int}
     */
    public static function put(string $content, string $originalName, string $area): array
    {
        $extension = self::extension($originalName);
        if (!isset(self::TYPES[$extension])) {
            throw new InvalidArgumentException("Files of type .{$extension} are not stored.");
        }

        $storedName = bin2hex(random_bytes(16));
        file_put_contents(self::path($area, $storedName), $content);

        return [
            'original_name' => self::cleanName($originalName, $extension),
            'stored_name'   => $storedName,
            'mime_type'     => self::TYPES[$extension][0],
            'size_bytes'    => strlen($content),
        ];
    }

    /** Where a stored file is on disk. Only known areas and generated names are accepted. */
    public static function path(string $area, string $storedName): string
    {
        if (!in_array($area, self::AREAS, true) || preg_match('/^[a-f0-9]{32}$/', $storedName) !== 1) {
            throw new InvalidArgumentException('Unknown storage area or stored file name.');
        }

        return root_path('storage/uploads/' . $area . '/' . $storedName);
    }

    public static function exists(string $area, string $storedName): bool
    {
        return is_file(self::path($area, $storedName));
    }

    public static function delete(string $area, string $storedName): void
    {
        $path = self::path($area, $storedName);

        if (is_file($path)) {
            unlink($path);
        }
    }

    /** "Detyra.PDF" → "pdf"; "" when there is none. */
    public static function extension(string $name): string
    {
        return preg_match('/\.([A-Za-z0-9]{1,10})\s*$/', $name, $m) === 1 ? strtolower($m[1]) : '';
    }

    /**
     * The name as shown and offered for download: no folders, no control or
     * direction-changing characters, at most 150 characters with its extension kept.
     */
    public static function cleanName(string $name, string $extension): string
    {
        $name = mb_scrub($name, 'UTF-8');
        $name = str_replace('\\', '/', $name);
        $slash = mb_strrpos($name, '/');
        if ($slash !== false) {
            $name = mb_substr($name, $slash + 1);
        }

        $name = (string) preg_replace('/[\p{Cc}\p{Cf}]/u', '', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name), " .");

        $suffix = $extension !== '' ? '.' . $extension : '';
        $stem = $suffix !== '' && str_ends_with(mb_strtolower($name), $suffix) ? mb_substr($name, 0, -mb_strlen($suffix)) : $name;
        $stem = trim(mb_substr(trim($stem), 0, 150 - mb_strlen($suffix)));

        return ($stem !== '' ? $stem : 'skedar') . $suffix;
    }

    private static function contentMatches(string $extension, string $detected): bool
    {
        if ($extension === 'txt') {
            return str_starts_with($detected, 'text/') && !in_array($detected, self::NOT_PLAIN_TEXT, true);
        }

        return in_array($detected, self::TYPES[$extension][1], true);
    }
}
