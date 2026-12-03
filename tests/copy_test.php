<?php

declare(strict_types=1);

/*
 * The UI copy, checked against the style of ARCHITECTURE §12 (T19).
 *
 * Reads the text the code itself writes — the visible text of the templates
 * and the string literals of views, controllers, services and labels — and
 * fails on what the style rules out:
 *   - an exclamation mark ("no exclamation-mark enthusiasm");
 *   - an emoji or an arrow character standing in for an icon (icons come
 *     through icon()); → is allowed, as "changed to" in log lines;
 *   - "..." instead of the ellipsis "…";
 *   - English UI words (Save, Delete, Login …);
 *   - words outside the glossary (mësues, kyçu, semestër, redakto …);
 *   - "Ju lutem" without the polite -i ("Ju lutemi");
 *   - straight double quotes in visible text (Albanian takes “ ”);
 *   - a space before a comma, full stop, colon, semicolon or question mark.
 * Content people write (news, announcements …) is not the code's and is not
 * read; neither are comments, nor messages for developers (exceptions and
 * the log, which are in English like the code).
 *
 *   php tests/copy_test.php
 */

$root = dirname(__DIR__);
$folders = ['app/Views', 'app/Controllers', 'app/Services', 'app/Support', 'app/Core', 'app/Middleware', 'app/Policies'];
$skip = ['app/Views/dev/'];   // the development style guide shows tokens and samples, not copy

$checks = [
    'exclamation mark'                  => '/[\p{L}\d.)”’]!(?=[\s”’\x01\x02]|$)/u',
    'emoji or arrow instead of an icon' => '/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2190}\x{2191}\x{2193}-\x{21FF}]/u',
    'three dots instead of …'           => '/\.\.\./',
    'English UI word'                   => '/\b(Save|Cancel|Delete|Edit|Submit|Loading|Error|Login|Logout|Log in|Log out|Dashboard|Settings|Next|Previous|Upload|Download|Password|Username|Search)\b/',
    'word outside the glossary'         => '/(?<!\p{L})(mësues\p{L}*|Mësues\p{L}*|kyçu|Kyçu|çkyçu|Çkyçu|semest\p{L}*|Semest\p{L}*|redakto|Redakto|modifiko|Modifiko|edito|Edito|tremujor\p{L}*|Tremujor\p{L}*)(?!\p{L})/u',
    '“Ju lutem” without -i'             => '/\b[Jj]u lutem(?!i)\b/u',
    'space before punctuation'          => '/\p{L}[ \t]+[,.;:?](?=\s|$)/u',
    'straight quotes in visible text'   => '/"/',
];

/** Is this literal text for people (not SQL, a class list, a key, a format …)? */
function isCopy(string $text): bool
{
    if (!preg_match('/\p{L}{2,}\s+\p{L}{2,}/u', $text)) {
        return false;   // one word, a key, a path, a format
    }
    if (preg_match('/\b(SELECT|INSERT INTO|UPDATE|DELETE FROM|WHERE|JOIN|ORDER BY|GROUP BY|COALESCE|CONCAT)\b/', $text)) {
        return false;   // SQL
    }

    return !preg_match('/^[a-z0-9_ -]+$/', $text);   // class lists like "btn btn--quiet"
}

/**
 * The visible text of markup: script and style blocks and every tag taken
 * out (a tag becomes \x01, so "<a>Notat</a>." is not "Notat ."), entities
 * read. Newlines are kept, so offsets still give lines.
 */
function visibleText(string $html): string
{
    $keepLines = static fn (array $m): string => "\x01" . str_repeat("\n", substr_count($m[0], "\n"));
    $html = preg_replace_callback('/<!--.*?-->|<(script|style)\b.*?<\/\1>|<[^>]*>/s', $keepLines, $html) ?? $html;
    $html = preg_replace_callback('/<[^>]*$/s', $keepLines, $html) ?? $html;   // a tag cut off at the end

    return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

$failures = 0;
$read = 0;
$report = static function (string $name, string $path, int $line, string $text) use (&$failures): void {
    $failures++;
    $snippet = trim((string) preg_replace('/[\s\x01\x02]+/u', ' ', $text));
    printf("FAIL  %-34s %s:%d  “%s”\n", $name, $path, $line, mb_strimwidth($snippet, 0, 110, '…'));
};

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app', FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if ($file->getExtension() !== 'php'
        || !array_filter($folders, static fn ($f) => str_starts_with($path, $f . '/'))
        || array_filter($skip, static fn ($s) => str_starts_with($path, $s))) {
        continue;
    }
    $read++;
    $tokens = token_get_all((string) file_get_contents($file->getPathname()));

    // 1. The template as a page shows it: HTML whole, every PHP block one placeholder (\x02),
    //    so an attribute broken by an echo is still inside its tag.
    $template = '';
    foreach ($tokens as $token) {
        $content = is_array($token) ? $token[1] : $token;
        if (is_array($token) && $token[0] === T_INLINE_HTML) {
            $template .= $content;
        } else {
            $template .= (str_ends_with($template, "\x02") ? '' : "\x02") . str_repeat("\n", substr_count($content, "\n"));
        }
    }
    $text = visibleText($template);
    foreach (explode("\n", $text) as $index => $line) {
        foreach (preg_split('/[\x01\x02]+/', $line) ?: [] as $piece) {
            if (!isCopy($piece)) {
                continue;
            }
            foreach ($checks as $name => $pattern) {
                if (preg_match($pattern, $piece)) {
                    $report($name, $path, $index + 1, $piece);
                }
            }
        }
    }

    // 2. String literals in the code, except messages for developers (exceptions, the log)
    $depth = 0;
    $skipFrom = [];
    $pending = false;
    foreach ($tokens as $token) {
        if (!is_array($token)) {
            if ($token === '(') {
                $depth++;
                if ($pending) {
                    $skipFrom[] = $depth;
                    $pending = false;
                }
            } elseif ($token === ')') {
                if ($skipFrom !== [] && end($skipFrom) === $depth) {
                    array_pop($skipFrom);
                }
                $depth--;
            } elseif ($token === ';') {
                $pending = false;
            }
            continue;
        }
        [$id, $content, $line] = $token;
        if (in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
            && preg_match('/(^|\\\\)(Logger|error_log|[A-Za-z]*Exception)$/', $content)
            && !preg_match('/HttpException$/', $content)) {
            $pending = true;
            continue;
        }
        if (($id !== T_CONSTANT_ENCAPSED_STRING && $id !== T_ENCAPSED_AND_WHITESPACE) || $skipFrom !== []) {
            continue;
        }

        $literal = $id === T_CONSTANT_ENCAPSED_STRING ? substr($content, 1, -1) : $content;
        $markup = str_contains($literal, '<') || str_contains($literal, '="') || str_contains($literal, '">');
        foreach (preg_split('/[\x01\x02]+/', $markup ? visibleText($literal) : $literal) ?: [] as $piece) {
            if (!isCopy($piece)) {
                continue;
            }
            foreach ($checks as $name => $pattern) {
                // A fragment of markup built in PHP may hold an attribute's quotes
                if ($name === 'straight quotes in visible text' && $markup) {
                    continue;
                }
                if (preg_match($pattern, $piece)) {
                    $report($name, $path, $line, $piece);
                }
            }
        }
    }
}

printf("\nRead %d files. %s\n", $read, $failures === 0 ? 'The copy follows the style: 0 problems.' : $failures . ' problems.');
exit($failures === 0 ? 0 : 1);
