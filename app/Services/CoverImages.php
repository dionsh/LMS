<?php

declare(strict_types=1);

namespace App\Services;

use finfo;
use RuntimeException;

/**
 * The cover photos of news posts (ARCHITECTURE §9.4). They are public images,
 * kept in public/uploads/posts/ under a random name, where Apache serves them
 * as images and never runs anything (public/uploads/.htaccess).
 *
 * - JPG, PNG or WebP, at most 5 MB. SVG is never accepted: it can carry scripts.
 * - The content must really be such an image: getimagesize() reads its type
 *   and size (it needs no graphics extension), finfo confirms the type, and
 *   both must agree with the extension.
 * - At least 400 × 200 pixels (smaller ones look blurred as a cover), at most
 *   8000 on a side.
 */
final class CoverImages
{
    public const MAX_MB = 5;

    private const DIRECTORY = 'posts';
    private const MIN_WIDTH = 400;
    private const MIN_HEIGHT = 200;
    private const MAX_SIDE = 8000;

    /** extension => [image type, MIME type] */
    private const TYPES = [
        'jpg'  => [IMAGETYPE_JPEG, 'image/jpeg'],
        'jpeg' => [IMAGETYPE_JPEG, 'image/jpeg'],
        'png'  => [IMAGETYPE_PNG, 'image/png'],
        'webp' => [IMAGETYPE_WEBP, 'image/webp'],
    ];

    /** For <input type="file" accept="…"> (a hint for the picker; the server decides). */
    public static function accept(): string
    {
        return '.jpg,.jpeg,.png,.webp';
    }

    /**
     * The photo sent by <input type="file" name="cover">, checked before
     * anything is stored: [the image, null], [null, why it is refused], or
     * [null, null] when no photo was chosen.
     *
     * @return array{0: ?array{tmp_name: string, extension: string, width: int, height: int}, 1: ?string}
     */
    public static function check(mixed $field): array
    {
        if (!is_array($field) || !is_int($field['error'] ?? null) || $field['error'] === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }

        $error = $field['error'];
        $name = is_string($field['name'] ?? null) ? $field['name'] : '';
        $tmp = is_string($field['tmp_name'] ?? null) ? $field['tmp_name'] : '';
        $size = is_int($field['size'] ?? null) ? $field['size'] : 0;

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || $size > self::MAX_MB * 1024 * 1024) {
            return [null, 'Fotografia është më e madhe se ' . self::MAX_MB . ' MB.'];
        }

        if ($error !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            return [null, 'Fotografia nuk u ngarkua plotësisht. Ju lutemi zgjidheni përsëri.'];
        }

        $extension = FileStorage::extension($name);
        if (!isset(self::TYPES[$extension])) {
            return [null, 'Fotografia duhet të jetë JPG, PNG ose WebP.'];
        }

        if ($size === 0) {
            return [null, 'Skedari i fotografisë është bosh.'];
        }

        [$type, $mime] = self::TYPES[$extension];
        $info = @getimagesize($tmp);
        if ($info === false || $info[2] !== $type || (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== $mime) {
            return [null, 'Skedari i zgjedhur nuk është fotografi ' . strtoupper($extension === 'jpeg' ? 'jpg' : $extension) . ' e vlefshme.'];
        }

        [$width, $height] = $info;
        if ($width < self::MIN_WIDTH || $height < self::MIN_HEIGHT) {
            return [null, 'Fotografia është shumë e vogël: duhet të paktën ' . self::MIN_WIDTH . ' × ' . self::MIN_HEIGHT . ' piksel.'];
        }

        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE) {
            return [null, 'Fotografia është shumë e madhe: më së shumti ' . self::MAX_SIDE . ' piksel për anë.'];
        }

        return [['tmp_name' => $tmp, 'extension' => $extension === 'jpeg' ? 'jpg' : $extension, 'width' => $width, 'height' => $height], null];
    }

    /** Moves a checked photo into public/uploads/posts/; returns where it is there ("posts/3f…a1.jpg"). */
    public static function store(array $image): string
    {
        $relative = self::newPath($image['extension']);

        if (!move_uploaded_file($image['tmp_name'], root_path('public/uploads/' . $relative))) {
            throw new RuntimeException('A cover photo could not be moved into public/uploads/posts.');
        }

        return $relative;
    }

    /** Stores a photo the system brings itself (the sample posts), as store() would store an upload. */
    public static function copy(string $source): string
    {
        $extension = FileStorage::extension($source);
        if (!isset(self::TYPES[$extension]) || @getimagesize($source) === false) {
            throw new RuntimeException('Only JPG, PNG and WebP photos are stored as covers.');
        }

        $relative = self::newPath($extension === 'jpeg' ? 'jpg' : $extension);
        if (!copy($source, root_path('public/uploads/' . $relative))) {
            throw new RuntimeException('A cover photo could not be copied into public/uploads/posts.');
        }

        return $relative;
    }

    public static function delete(?string $relative): void
    {
        if ($relative !== null && self::isOwn($relative) && is_file(root_path('public/uploads/' . $relative))) {
            unlink(root_path('public/uploads/' . $relative));
        }
    }

    public static function exists(?string $relative): bool
    {
        return $relative !== null && self::isOwn($relative) && is_file(root_path('public/uploads/' . $relative));
    }

    /** @return array{0: int, 1: int}|null its width and height, for <img width height> (no jump while it loads) */
    public static function dimensions(?string $relative): ?array
    {
        if (!self::exists($relative)) {
            return null;
        }

        $info = @getimagesize(root_path('public/uploads/' . $relative));

        return $info !== false ? [(int) $info[0], (int) $info[1]] : null;
    }

    /** The photo's address on the site, or null when there is none. */
    public static function url(?string $relative): ?string
    {
        return $relative !== null && self::isOwn($relative) ? url('/uploads/' . $relative) : null;
    }

    /** Only names this class made itself are ever used as a path. */
    private static function isOwn(string $relative): bool
    {
        return preg_match('~^' . self::DIRECTORY . '/[a-f0-9]{32}\.(jpg|png|webp)$~', $relative) === 1;
    }

    private static function newPath(string $extension): string
    {
        $directory = root_path('public/uploads/' . self::DIRECTORY);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('public/uploads/posts could not be created.');
        }

        return self::DIRECTORY . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
    }
}
