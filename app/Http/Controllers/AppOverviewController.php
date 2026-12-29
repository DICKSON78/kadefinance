<?php

namespace App\Http\Controllers;

use App\Services\Overviews;
use App\Support\AppRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The first page of an app that has no overview of a kind of its own. */
class AppOverviewController extends Controller
{
    public function __invoke(Request $request, Overviews $overviews): View
    {
        $app = (string) AppRegistry::forRoute($request->route()->getName());

        return view('overview', ['app' => config("apps.{$app}"), 'figures' => $overviews->figures($app, $request->user())] + $overviews->details($app));
    }
}
