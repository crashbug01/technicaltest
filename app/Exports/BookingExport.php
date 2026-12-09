<?php

namespace App\Exports;

use App\Models\Booking;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export SEMUA data booking (tanpa filter tahun).
 * Ditambahkan karena route admin.booking.export memanggil BookingController::exportExcel()
 * yang sebelumnya tidak ada.
 */
class BookingExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    public function collection()
    {
        return Booking::with(['vehicle', 'driver', 'approver1', 'approver2'])
            ->orderBy('created_at', 'ASC')
            ->get();
    }

    public function headings(): array
    {
        return [
            'ID Booking',
            'Tanggal Dibuat',
            'Nama Kendaraan',
            'Nomor Plat',
            'Nama Driver',
            'Approver 1',
            'Approver 2',
            'Tanggal Operasional Mulai',
            'Tanggal Operasional Selesai',
            'Status Persetujuan',
        ];
    }

    public function map($booking): array
    {
        $statusText = match ($booking->status) {
            'pending' => 'Menunggu Approver 1',
            'approved_lvl_1' => 'Disetujui Approver 1 (Pending Lvl 2)',
            'approved_final' => 'Disetujui Final (Selesai)',
            'rejected' => 'Ditolak',
            default => $booking->status,
        };

        return [
            $booking->id,
            optional($booking->created_at)->format('d-m-Y H:i'),
            $booking->vehicle->name ?? 'N/A',
            $booking->vehicle->plate_number ?? 'N/A',
            $booking->driver->name ?? 'N/A',
            $booking->approver1->name ?? 'N/A',
            $booking->approver2->name ?? 'N/A',
            Carbon::parse($booking->start_date)->format('d-m-Y'),
            Carbon::parse($booking->end_date)->format('d-m-Y'),
            $statusText,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
