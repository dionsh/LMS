<?php
/**
 * Shared <head> for every layout.
 *
 * @var string|null $title        page title (null/empty = school name only)
 * @var string|null $description  meta description
 * @var list<string> $styles      stylesheets after tokens/base/components, e.g. ['site']
 * @var list<string> $scripts     extra scripts after app.js, e.g. ['styleguide']
 * @var string|null  $canonical   the page's one full address (public pages)
 * @var array|null   $og          how the page looks when shared: type, title, description, image (full addresses)
 */
$schoolName = setting('school_name', 'Gjimnazi “Kuvendi i Arbërit”');
$pageTitle = !empty($title) ? $title . ' · ' . $schoolName : $schoolName;
$description = !empty($description) ? $description : setting('school_tagline', 'Faqja e shkollës dhe portali mësimor i ' . $schoolName . '.');
$canonical ??= null;
$og ??= null;
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($description) ?>">
<?php if ($canonical !== null): ?>
<link rel="canonical" href="<?= e($canonical) ?>">
<?php endif; ?>
<?php if ($og !== null): ?>
<meta property="og:site_name" content="<?= e($schoolName) ?>">
<meta property="og:locale" content="sq_AL">
<meta property="og:type" content="<?= e($og['type'] ?? 'website') ?>">
<meta property="og:title" content="<?= e($og['title'] ?? $pageTitle) ?>">
<meta property="og:description" content="<?= e($og['description'] ?? $description) ?>">
<?php if ($canonical !== null): ?><meta property="og:url" content="<?= e($canonical) ?>"><?php endif; ?>
<?php if (!empty($og['image'])): ?><meta property="og:image" content="<?= e($og['image']) ?>"><?php endif; ?>
<?php endif; ?>
<meta name="theme-color" content="#0D2530">
<?php if (config('app.demo_notice', false)): ?>
<meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="alternate icon" href="<?= e(asset('img/favicon.png')) ?>" type="image/png">
<link rel="preload" href="<?= e(url('assets/fonts/manrope-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e(url('assets/fonts/newsreader-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<?php foreach (array_merge(['tokens', 'base', 'components'], $styles ?? []) as $sheet): ?>
<link rel="stylesheet" href="<?= e(asset('css/' . $sheet . '.css')) ?>">
<?php endforeach; ?>
<?php foreach (array_merge(['app'], $scripts ?? []) as $script): ?>
<script src="<?= e(asset('js/' . $script . '.js')) ?>" defer></script>
<?php endforeach; ?>
