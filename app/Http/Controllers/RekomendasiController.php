<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use App\Services\ItemBasedCollaborativeFiltering;

class RekomendasiController extends Controller
{
    public function rekomendasiTopK()
    {
        $userId = Auth::id();
        $recommendedItems = app(ItemBasedCollaborativeFiltering::class)
            ->recommendForUser($userId);

        return view('wisatawan.rekomen', compact('recommendedItems'));
    }
}
