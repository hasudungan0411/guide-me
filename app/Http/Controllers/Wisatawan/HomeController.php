<?php

namespace App\Http\Controllers\wisatawan;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use App\Models\Blog;
use App\Models\Galeri;
use App\Services\ItemBasedCollaborativeFiltering;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        $destinations = Destination::all();
        $blogs = Blog::orderBy('id_blog', 'desc')->limit(3)->get();
        $galery = Galeri::all();

        $recommendedItems = collect(); // default empty collection

        if (Auth::check()) {
            $userId = Auth::id();
            $userHasRating = DB::table('ulasan')
                ->where('wisatawan_id', $userId)
                ->exists();

            if ($userHasRating) {
                $recommendedItems = app(ItemBasedCollaborativeFiltering::class)
                    ->recommendForUser($userId);
            } else {
                $recommendedItems = $this->getTop3Popular();
            }
        } else {
            $recommendedItems = $this->getTop3Popular();
        }

        return view('wisatawan.home', compact('destinations', 'blogs', 'galery', 'recommendedItems'));
    }

    private function getTop3Popular()
    {
        $bobotPembelian = 0.5;
        $ratingQuery = DB::table('ulasan')
            ->select('destinations_id')
            ->selectRaw('AVG(rating) as avg_rating')
            ->groupBy('destinations_id');
        $transaksiQuery = DB::table('transaksi')
            ->where('status', '=', 'paid')
            ->select('ID_Wisata')
            ->selectRaw('COUNT(DISTINCT ID_Transaksi) as total_pembelian')
            ->groupBy('ID_Wisata');

        return DB::table('destinations')
            ->leftJoinSub($ratingQuery, 'rating_aggregate', function ($join) {
                $join->on('destinations.id', '=', 'rating_aggregate.destinations_id');
            })
            ->leftJoinSub($transaksiQuery, 'transaksi_aggregate', function ($join) {
                $join->on('destinations.id', '=', 'transaksi_aggregate.ID_Wisata');
            })
            ->select(
                'destinations.id',
                'destinations.tujuan',
                'destinations.gambar',
                'destinations.desk',
                DB::raw('COALESCE(rating_aggregate.avg_rating, 0) as avg_rating'),
                DB::raw('COALESCE(transaksi_aggregate.total_pembelian, 0) as total_pembelian'),
                DB::raw('(COALESCE(rating_aggregate.avg_rating, 0) + COALESCE(transaksi_aggregate.total_pembelian, 0) * ' . $bobotPembelian . ') as skor')
            )
            ->orderByDesc('skor')
            ->limit(6)
            ->get();
    }
}
