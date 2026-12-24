<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin detail and form fragments open in a modal when requested by the admin
 * modal script (X-Admin-Modal header). Without JavaScript the same URL renders
 * the fragment inside a normal admin page, so every action still works.
 */
trait RendersAdminModals
{
    protected function modalView(Request $request, string $partial, array $data, string $title, string $backRoute, string $size = 'md'): View
    {
        $data += ['inModal' => $request->hasHeader('X-Admin-Modal'), 'modalTitle' => $title, 'backUrl' => route($backRoute)];

        return view($data['inModal'] ? 'admin.modal-fragment' : 'admin.modal-page', $data + ['partial' => $partial, 'size' => $size]);
    }
}
