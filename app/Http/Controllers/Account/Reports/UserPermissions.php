<?php

namespace App\Http\Controllers\Account\Reports;

use App\Http\Controllers\Controller;
use App\Support\Reports\UserPermissionsReport;

class UserPermissions extends Controller
{
    public function index()
    {
        return inertia('Organization/Reports/UserPermissions', [
            'report' => (new UserPermissionsReport)->build(),
            'breadcrumbs' => [
                [
                    'label' => __('labels.reports'),
                ],
                [
                    'label' => __('labels.user_permissions'),
                ],
            ],
        ]);
    }
}
