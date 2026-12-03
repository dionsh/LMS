<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Models\Faq;
use App\Models\UsefulLink;
use App\Services\SchoolSettings;
use App\Services\SiteContent;
use App\Support\Clock;

/**
 * /admin/faqja — what the public site says about the school: its details
 * (name, contact, social pages, the texts of Rreth nesh), the questions of
 * Pyetje të shpeshta and the useful links of the footer. Every change is in
 * the activity log.
 */
final class SiteContentController extends AdminController
{
    /** GET /admin/faqja */
    public function info(): Response
    {
        return $this->infoPage(SchoolSettings::current(), []);
    }

    /** POST /admin/faqja */
    public function saveInfo(): Response
    {
        $values = SchoolSettings::read($this->request);
        $errors = SchoolSettings::validate($values, (int) Clock::now()->format('Y'));

        if ($errors !== []) {
            return $this->infoPage($values, $errors, 422);
        }

        $changed = SchoolSettings::save($values, (int) Auth::id());
        Session::flash('success', $changed !== [] ? 'Të dhënat e shkollës u ruajtën. Faqja publike i shfaq menjëherë.' : 'Nuk kishte asgjë për të ndryshuar.');

        return redirect('/admin/faqja');
    }

    // ------------------------------------------------------------------ questions

    /** GET /admin/faqja/pyetjet */
    public function faqs(): Response
    {
        return $this->faqPage(self::emptyFaq(), []);
    }

    /** POST /admin/faqja/pyetjet/shto */
    public function storeFaq(): Response
    {
        $values = SiteContent::readFaq($this->request);
        $errors = SiteContent::validateFaq($values);

        if ($errors !== []) {
            return $this->faqPage($values, $errors, [], 422);
        }

        SiteContent::createFaq($values, (int) Auth::id());
        Session::flash('success', $values['is_published'] ? 'Pyetja u shtua dhe shfaqet në faqe.' : 'Pyetja u shtua. Nuk shfaqet në faqe pa u publikuar.');

        return redirect('/admin/faqja/pyetjet');
    }

    /** POST /admin/faqja/pyetjet/{id} */
    public function updateFaq(int $id): Response
    {
        $faq = Faq::find($id) ?? throw new HttpException(404);
        $values = SiteContent::readFaq($this->request);
        $errors = SiteContent::validateFaq($values);

        if ($errors !== []) {
            return $this->faqPage(self::emptyFaq(), [], [$id => ['values' => $values, 'errors' => $errors]], 422);
        }

        $changed = SiteContent::updateFaq($faq, $values, (int) Auth::id());
        Session::flash('success', $changed ? 'Pyetja u ruajt.' : 'Nuk kishte asgjë për të ndryshuar.');

        return redirect('/admin/faqja/pyetjet');
    }

    /** POST /admin/faqja/pyetjet/{id}/fshij */
    public function destroyFaq(int $id): Response
    {
        $faq = Faq::find($id) ?? throw new HttpException(404);
        SiteContent::deleteFaq($faq, (int) Auth::id());
        Session::flash('success', 'Pyetja u fshi.');

        return redirect('/admin/faqja/pyetjet');
    }

    // ------------------------------------------------------------------ useful links

    /** GET /admin/faqja/lidhjet */
    public function links(): Response
    {
        return $this->linkPage(self::emptyLink(), []);
    }

    /** POST /admin/faqja/lidhjet/shto */
    public function storeLink(): Response
    {
        $values = SiteContent::readLink($this->request);
        $errors = SiteContent::validateLink($values);

        if ($errors !== []) {
            return $this->linkPage($values, $errors, [], 422);
        }

        SiteContent::createLink($values, (int) Auth::id());
        Session::flash('success', 'Lidhja u shtua.');

        return redirect('/admin/faqja/lidhjet');
    }

    /** POST /admin/faqja/lidhjet/{id} */
    public function updateLink(int $id): Response
    {
        $link = UsefulLink::find($id) ?? throw new HttpException(404);
        $values = SiteContent::readLink($this->request);
        $errors = SiteContent::validateLink($values);

        if ($errors !== []) {
            return $this->linkPage(self::emptyLink(), [], [$id => ['values' => $values, 'errors' => $errors]], 422);
        }

        $changed = SiteContent::updateLink($link, $values, (int) Auth::id());
        Session::flash('success', $changed ? 'Lidhja u ruajt.' : 'Nuk kishte asgjë për të ndryshuar.');

        return redirect('/admin/faqja/lidhjet');
    }

    /** POST /admin/faqja/lidhjet/{id}/fshij */
    public function destroyLink(int $id): Response
    {
        $link = UsefulLink::find($id) ?? throw new HttpException(404);
        SiteContent::deleteLink($link, (int) Auth::id());
        Session::flash('success', 'Lidhja u fshi.');

        return redirect('/admin/faqja/lidhjet');
    }

    // ------------------------------------------------------------------ pages

    private function infoPage(array $values, array $errors, int $status = 200): Response
    {
        return $this->page('admin/site-info', [
            'title'  => 'Faqja e shkollës',
            'values' => $values,
            'errors' => $errors,
        ], 'site', $status);
    }

    /** @param array<int, array{values: array, errors: array}> $editing a row whose changes were refused */
    private function faqPage(array $values, array $errors, array $editing = [], int $status = 200): Response
    {
        return $this->page('admin/faqs', [
            'title'   => 'Pyetjet e shpeshta',
            'faqs'    => Faq::all(),
            'values'  => $values,
            'errors'  => $errors,
            'editing' => $editing,
        ], 'site', $status);
    }

    /** @param array<int, array{values: array, errors: array}> $editing a row whose changes were refused */
    private function linkPage(array $values, array $errors, array $editing = [], int $status = 200): Response
    {
        return $this->page('admin/links', [
            'title'   => 'Lidhjet e dobishme',
            'links'   => UsefulLink::forAdmin(),
            'values'  => $values,
            'errors'  => $errors,
            'editing' => $editing,
        ], 'site', $status);
    }

    /** A new question is published unless the box is cleared. */
    private static function emptyFaq(): array
    {
        return ['question' => '', 'answer' => '', 'sort_order' => '', 'is_published' => true];
    }

    private static function emptyLink(): array
    {
        return ['title' => '', 'url' => '', 'description' => '', 'sort_order' => ''];
    }
}
