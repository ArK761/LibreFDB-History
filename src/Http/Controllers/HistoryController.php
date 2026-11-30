<?php

namespace ArK761\LibreFdbHistory\Http\Controllers;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;

class HistoryController extends Controller
{
    public function index(): View
    {
        return view(LibreFdbHistoryProvider::PLUGIN_NAME.'::index', [
            'version' => LibreFdbHistoryProvider::VERSION,
        ]);
    }
}
