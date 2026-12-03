<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Session;
use App\Models\GradeType;
use App\Services\PlatformSettings;

/**
 * /admin/cilesimet — how the platform works: the percentages at which points
 * suggest a mark, the largest file that can be uploaded, and the weight of
 * each category of mark in a subject's average. Each change is logged with
 * the old and the new value.
 */
final class SettingsController extends AdminController
{
    /** GET /admin/cilesimet */
    public function edit(): Response
    {
        return $this->form(PlatformSettings::current(), []);
    }

    /** POST /admin/cilesimet */
    public function update(): Response
    {
        $values = PlatformSettings::read($this->request);
        $errors = PlatformSettings::validate($values);

        if ($errors !== []) {
            return $this->form($values, $errors, 422);
        }

        $changed = PlatformSettings::save($values, (int) Auth::id());
        Session::flash('success', $changed ? 'Cilësimet u ruajtën. Vlejnë menjëherë.' : 'Nuk kishte asgjë për të ndryshuar.');

        return redirect('/admin/cilesimet');
    }

    private function form(array $values, array $errors, int $status = 200): Response
    {
        return $this->page('admin/settings', [
            'title'   => 'Cilësimet',
            'values'  => $values,
            'errors'  => $errors,
            'types'   => GradeType::all(),
            'ceiling' => PlatformSettings::uploadCeiling(),
        ], 'settings', $status);
    }
}
