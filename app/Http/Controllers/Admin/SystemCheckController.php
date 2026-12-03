<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SystemCheck;

/** Admin › System Check: one page that shows whether the platform's scheduler, email queue, AI, database and server are healthy. */
class SystemCheckController extends Controller
{
    public function index(SystemCheck $check)
    {
        $groups = $check->run();

        return view('admin.system-check.index', [
            'groups' => $groups,
            'counts' => SystemCheck::counts($groups),
            'ranAt' => now(),
        ]);
    }

    public function gemini(SystemCheck $check)
    {
        return redirect()->route('admin.system-check.index')->with('geminiTest', $check->testGemini());
    }
}
