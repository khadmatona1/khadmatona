<?php

namespace App\Modules\Storefront\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

class LandingPageController extends Controller
{
    public function show(string $brand): Response
    {
        $settings = config("storefront.brands.{$brand}");
        abort_if($settings === null || ! view()->exists("storefront::{$brand}"), 404);

        $html = view("storefront::{$brand}", [
            'packs' => $settings['packs'],
            'defaultPackKey' => $settings['default_pack'],
            'whatsapp' => preg_replace('/\D/', '', (string) $settings['whatsapp']),
            'pixelId' => config('storefront.meta.pixel_id'),
        ])->render();

        return response($html)
            ->header('Cache-Control', 'public, max-age=300')
            ->header('X-Robots-Tag', 'noindex');
    }
}
