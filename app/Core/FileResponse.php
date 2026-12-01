<?php

declare(strict_types=1);

namespace App\Core;

/**
 * A private file streamed to the browser (homework materials, submissions),
 * always as a download: `Content-Disposition: attachment` and `nosniff`, so a
 * file can never be shown or run as a page of the site, whatever it contains.
 *
 *   return new FileResponse($path, 'Ushtrimet – kapitulli 3.pdf', 'application/pdf');
 *
 * Only send files that a policy has already allowed; the path is never taken
 * from the request.
 */
final class FileResponse extends Response
{
    public function __construct(private readonly string $path, string $downloadName, string $mimeType)
    {
        parent::__construct('', 200, [
            'Content-Type'           => $mimeType,
            'Content-Length'         => (string) filesize($path),
            'Content-Disposition'    => self::disposition($downloadName),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }

    /**
     * attachment; filename="Detyra e.pdf"; filename*=UTF-8''Detyra%20e%CC%88.pdf
     * The plain name is an ASCII fallback (ë → e); browsers use the UTF-8 one.
     */
    public static function disposition(string $name): string
    {
        $ascii = strtr($name, ['ë' => 'e', 'Ë' => 'E', 'ç' => 'c', 'Ç' => 'C']);
        $ascii = (string) preg_replace('/[^\x20-\x7E]/u', '_', $ascii);
        $ascii = str_replace(['"', '\\', ';'], '_', $ascii);

        return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    protected function sendBody(): void
    {
        if ((Request::current()?->method ?? 'GET') === 'HEAD') {
            return;
        }

        // Nothing buffered may end up in front of the file's bytes
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        readfile($this->path);
    }
}
