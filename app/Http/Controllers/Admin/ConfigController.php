<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\GetAdminConfigSummary;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ConfigController extends Controller
{
    public function show(
        Request $request,
        GetAdminConfigSummary $configSummary,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        if ($actor->role !== UserRole::SuperAdmin) {
            abort(403);
        }

        return Inertia::render('admin/config/show', [
            'groups' => $configSummary->handle(),
            'admin' => $context->forUser($actor),
        ]);
    }
}
