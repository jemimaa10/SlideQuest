<?php

namespace App\Http\Controllers;

use App\Support\Backups;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Admin page: make a database backup now, or download one. */
class BackupController extends Controller
{
    public function store(): RedirectResponse
    {
        try {
            $name = Backups::make();
        } catch (Throwable $e) {
            return back()->withErrors(['backup' => $e->getMessage()]);
        }

        return back()->with('status', __('app.admin.backup_made', ['name' => $name]));
    }

    public function show(string $name): BinaryFileResponse
    {
        $path = Backups::path($name);
        abort_if($path === null, 404);

        return response()->download($path);
    }
}
