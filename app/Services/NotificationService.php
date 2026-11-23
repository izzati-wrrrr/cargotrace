<?php

namespace App\Services;

use App\Enums\DelaySeverity;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\User;
use App\Notifications\ShipmentNotice;
use Illuminate\Support\Facades\Notification;

/** Menentukan siapa yang dikabari untuk tiap kejadian. Pelaku aksi tidak dikabari lagi. */
class NotificationService
{
    public function statusChanged(Shipment $shipment, ShipmentStatus $from, ShipmentStatus $to, User $actor): void
    {
        $level = match ($to) {
            ShipmentStatus::Delivered => 'success',
            ShipmentStatus::Cancelled => 'warning',
            default => 'info',
        };

        $this->toCustomer($shipment, $this->notice(
            $shipment,
            'Status shipment diperbarui',
            sprintf('%s: %s menjadi %s.', $shipment->shipment_number, $this->label($from->value), $this->label($to->value)),
            $level,
        ));
    }

    public function etaUpdated(Shipment $shipment, DelaySeverity $old, DelaySeverity $new, User $actor): void
    {
        $eta = $shipment->estimated_arrival_at?->format('d M Y H:i');
        $state = $new === DelaySeverity::None ? 'tepat waktu' : $new->value;

        $this->toCustomer($shipment, $this->notice(
            $shipment,
            'ETA shipment diperbarui',
            sprintf('%s: ETA baru %s. Tingkat keterlambatan: %s.', $shipment->shipment_number, $eta, $state),
            $new === DelaySeverity::None ? 'info' : 'warning',
        ));

        // Staf hanya dikabari saat keterlambatan baru saja menjadi HIGH.
        if ($new === DelaySeverity::High && $old !== DelaySeverity::High) {
            $this->toStaff($actor, $this->notice(
                $shipment,
                'Keterlambatan HIGH',
                sprintf('%s kini terlambat dengan tingkat HIGH (ETA %s).', $shipment->shipment_number, $eta),
                'danger',
            ));
        }
    }

    public function exceptionReported(ShipmentException $exception, Shipment $shipment, User $actor): void
    {
        $type = $this->label($exception->type->value);
        $severity = $exception->severity->value;

        $this->toCustomer($shipment, $this->notice(
            $shipment,
            'Ada kendala pada shipment',
            sprintf('%s: %s (severity %s).', $shipment->shipment_number, $type, $severity),
            'warning',
        ));

        $this->toStaff($actor, $this->notice(
            $shipment,
            'Exception baru',
            sprintf('%s: %s (severity %s).', $shipment->shipment_number, $type, $severity),
            $severity === 'HIGH' ? 'danger' : 'warning',
        ));
    }

    public function exceptionResolved(ShipmentException $exception, Shipment $shipment, User $actor): void
    {
        $this->toCustomer($shipment, $this->notice(
            $shipment,
            'Kendala shipment selesai ditangani',
            sprintf('%s: %s sudah diselesaikan.', $shipment->shipment_number, $this->label($exception->type->value)),
            'success',
        ));
    }

    private function notice(Shipment $shipment, string $title, string $message, string $level): ShipmentNotice
    {
        return new ShipmentNotice($title, $message, $shipment->id, $shipment->shipment_number, $level);
    }

    private function toCustomer(Shipment $shipment, ShipmentNotice $notice): void
    {
        $shipment->customer?->notify($notice);
    }

    private function toStaff(User $actor, ShipmentNotice $notice): void
    {
        $staff = User::whereIn('role', ['admin', 'operator'])
            ->where('is_active', true)
            ->where('id', '!=', $actor->id)
            ->get();

        Notification::send($staff, $notice);
    }

    private function label(string $value): string
    {
        return str_replace('_', ' ', $value);
    }
}