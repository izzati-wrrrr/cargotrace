<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Satu jenis notifikasi dalam aplikasi, disimpan di tabel notifications (kanal database). */
class ShipmentNotice extends Notification
{
    public function __construct(
        public string $title,
        public string $message,
        public int $shipmentId,
        public string $shipmentNumber,
        public string $level = 'info', // info, success, warning, danger
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'shipment_id' => $this->shipmentId,
            'shipment_number' => $this->shipmentNumber,
            'level' => $this->level,
        ];
    }
}