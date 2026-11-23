<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        // Hanya notifikasi milik pengguna yang sedang login.
        $notifications = $request->user()->notifications()->paginate(15);

        return view('notifications.index', compact('notifications'));
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        // findOrFail pada relasi milik user: notifikasi orang lain menghasilkan 404.
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $shipmentId = $notification->data['shipment_id'] ?? null;

        // Tujuan dibentuk dari ID, bukan dari alamat yang tersimpan, supaya tidak bisa dibelokkan.
        if ($shipmentId && Shipment::whereKey($shipmentId)->exists()) {
            return redirect()->route('shipments.show', $shipmentId);
        }

        return redirect()->route('notifications.index')->with('error', 'Shipment untuk notifikasi itu sudah tidak tersedia.');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}