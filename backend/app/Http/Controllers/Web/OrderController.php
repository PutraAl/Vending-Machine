<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = strtoupper(trim((string) $request->query('status', '')));

        $statuses = Order::query()
            ->whereNotNull('status')
            ->distinct()
            ->orderBy('status')
            ->pluck('status');

        $query = Order::query()
            ->with([
                'machine',
                'items.product',
                'items.slot',
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('order_code', 'like', "%{$search}%")
                    ->orWhereHas('machine', function ($machineQuery) use ($search) {
                        $machineQuery->where(
                            'machine_code',
                            'like',
                            "%{$search}%"
                        );
                    });
            });
        }

        if ($status !== '' && $statuses->contains($status)) {
            $query->where('status', $status);
        }

        $orders = $query
            ->latest('created_at')
            ->paginate(15)
            ->withQueryString();

        // Ringkasan keuangan.
        // Order dianggap "uang masuk" bila sudah punya catatan pembayaran
        // di tabel payments. Parameter $from membatasi periode berdasarkan
        // waktu pembayaran dicatat.
        $paidOrders = function ($from = null) {
            return Order::query()->whereHas('payment', function ($q) use ($from) {
                if ($from !== null) {
                    $q->where('created_at', '>=', $from);
                }
            });
        };

        $displayTz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $todayStartUtc = now($displayTz)->startOfDay()->utc();
        $monthStartUtc = now($displayTz)->startOfMonth()->utc();

        $finance = [
            'today' => (float) $paidOrders($todayStartUtc)->sum('total_amount'),
            'month' => (float) $paidOrders($monthStartUtc)->sum('total_amount'),
            'total' => (float) $paidOrders()->sum('total_amount'),
            'paid_orders' => $paidOrders()->count(),
            // Sudah dibayar tetapi dispense gagal: kandidat refund.
            'failed_paid_orders' => $paidOrders()->where('status', 'FAILED')->count(),
        ];

        return view('orders.index', compact(
            'orders',
            'statuses',
            'search',
            'status',
            'finance'
        ));
    }
}