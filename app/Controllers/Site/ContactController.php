<?php

declare(strict_types=1);

namespace App\Controllers\Site;

use App\Controllers\Controller;
use App\Core\Response;
use App\Core\Session;
use App\Services\ContactForm;
use DateTimeImmutable;

/**
 * Kontakti: the school's address, phone and e-mail, and a form whose
 * messages go to the administrator's inbox (honeypot, a limit per network).
 */
final class ContactController extends Controller
{
    /** GET /kontakti */
    public function show(): Response
    {
        return $this->page(ContactForm::blank(), []);
    }

    /** POST /kontakti */
    public function send(): Response
    {
        // A robot that filled the hidden field is thanked, and nothing is kept
        if (ContactForm::isTrapped($this->request)) {
            Session::flash('success', self::THANKS);
            return redirect('/kontakti');
        }

        $values = ContactForm::read($this->request);
        $errors = ContactForm::validate($values);

        if ($errors !== []) {
            return $this->page($values, $errors, 422);
        }

        $ip = (string) $this->request->ip();
        if (ContactForm::isLimited($ip, new DateTimeImmutable())) {
            return $this->page($values, ['form' => 'Nga ky rrjet janë dërguar shumë mesazhe në pak kohë. Ju lutemi provoni përsëri më vonë, ose na telefononi.'], 429);
        }

        ContactForm::store($values, $ip);
        Session::flash('success', self::THANKS);

        return redirect('/kontakti');
    }

    private const THANKS = 'Faleminderit! Mesazhi juaj u dërgua dhe administrata e shkollës do t’ju përgjigjet sa më shpejt.';

    private function page(array $values, array $errors, int $status = 200): Response
    {
        return $this->view('site/contact', [
            'title'       => 'Kontakti',
            'description' => setting('school_name', 'Shkolla') . ': adresa, telefoni, email-i dhe një formular për të na shkruar.',
            'values'      => $values,
            'errors'      => $errors,
        ], 'site', $status);
    }
}
