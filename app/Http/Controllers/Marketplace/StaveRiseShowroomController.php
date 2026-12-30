<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\StaveRise\Showroom;
use Illuminate\View\View;

final class StaveRiseShowroomController
{
    public function __invoke(): View
    {
        abort_unless(Showroom::visible(), 404);

        return view('marketplace.stave-rise.index', [
            'products' => Showroom::pieces(),
            'preview' => false,
        ]);
    }
}
