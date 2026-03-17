<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;

class FavoritesController
{
    public function index(Request $request, Response $response)
    {
        return View::render('favorites', [
            'siteName' => 'المفضلة'
        ], 'main');
    }
}
