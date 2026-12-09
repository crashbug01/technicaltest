<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Approval;
use App\Models\Vehicle;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Exports\BookingExport;
use App\Exports\PeriodicBookingExport;
use Maatwebsite\Excel\Facades\Excel;

class BookingController extends Controller
{
    /**
     * Normalisasi parameter sorting dari query string.
     * - sort_order hanya boleh asc/desc (nilai lain sebelumnya memicu error 500 di orderBy)
     * - alias vehicle_name/driver_name (dipakai view approver) dipetakan ke vehicle/driver
     */
    private function resolveSort(Request $request): array
    {
        $sortBy = $request->get('sort_by', 'id');
        $sortBy = match ($sortBy) {
            'vehicle_name' => 'vehicle',
            'driver_name' => 'driver',
            default => $sortBy,
        };

        $sortOrder = strtolower((string) $request->get('sort_order', 'desc'));
        if (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $sortOrder = 'desc';
        }

        return [$sortBy, $sortOrder];
    }

    public function index(Request $request)
    {
        $search = $request->get('search');
        [$sortBy, $sortOrder] = $this->resolveSort($request);

        // OPTIMASI: Eager loading approver langsung menggunakan relasi bawaan (pastikan relasi ini ada di Model Booking)
        // Jika belum ada relasi di model, disiasati dengan 'with' user untuk mereduksi N+1 Query
        $query = Booking::with(['vehicle', 'driver', 'approver1', 'approver2']);

        // Fitur Pencarian
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('vehicle', function ($vehicleQuery) use ($search) {
                    $vehicleQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('plate_number', 'like', "%{$search}%");
                })->orWhereHas('driver', function ($driverQuery) use ($search) {
                    $driverQuery->where('name', 'like', "%{$search}%");
                });
            });
        }

        // Fitur Pengurutan (Sorting)
        if ($sortBy === 'vehicle') {
            $query->join('vehicles', 'bookings.vehicle_id', '=', 'vehicles.id')
                ->orderBy('vehicles.name', $sortOrder)
                ->select('bookings.*');
        } elseif ($sortBy === 'driver') {
            $query->join('drivers', 'bookings.driver_id', '=', 'drivers.id')
                ->orderBy('drivers.name', $sortOrder)
                ->select('bookings.*');
        } else {
            $allowedColumns = ['id', 'start_date', 'status'];
            $actualSortBy = in_array($sortBy, $allowedColumns) ? $sortBy : 'id';
            $query->orderBy($actualSortBy, $sortOrder);
        }

        $bookings = $query->paginate(10)->withQueryString();

        // Fallback jika relasi di model belum dibuat (Eager loading manual yang aman)
        $bookings->getCollection()->transform(function ($booking) {
            if (!$booking->relationLoaded('approver1')) {
                $booking->setRelation('approver1', User::find($booking->approver_1_id));
            }
            if (!$booking->relationLoaded('approver2')) {
                $booking->setRelation('approver2', User::find($booking->approver_2_id));
            }
            return $booking;
        });

        return view('admin.booking.table', compact('bookings', 'search', 'sortBy', 'sortOrder'));
    }

    /**
     * Menampilkan daftar booking khusus APPROVER
     * URL: GET approver/bookings (Route Name: approver.bookings.index)
     */
    public function approverIndexList(Request $request)
    {
        $user = Auth::user();
        $search = $request->get('search');
        [$sortBy, $sortOrder] = $this->resolveSort($request);

        // Query dasar: Hanya mengambil data di mana user yang login bertindak sebagai Approver 1 atau Approver 2
        $query = Booking::with(['vehicle', 'driver', 'approver1', 'approver2'])
            ->where(function ($q) use ($user) {
                $q->where('approver_1_id', $user->id)
                    ->orWhere('approver_2_id', $user->id);
            });

        // Fitur Pencarian Data Kendaraan / Driver untuk Atasan
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('vehicle', function ($vehicleQuery) use ($search) {
                    $vehicleQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('plate_number', 'like', "%{$search}%");
                })->orWhereHas('driver', function ($driverQuery) use ($search) {
                    $driverQuery->where('name', 'like', "%{$search}%");
                });
            });
        }

        // Fitur Sorting Dinamis untuk Atasan
        if ($sortBy === 'vehicle') {
            $query->join('vehicles', 'bookings.vehicle_id', '=', 'vehicles.id')
                ->orderBy('vehicles.name', $sortOrder)
                ->select('bookings.*');
        } elseif ($sortBy === 'driver') {
            $query->join('drivers', 'bookings.driver_id', '=', 'drivers.id')
                ->orderBy('drivers.name', $sortOrder)
                ->select('bookings.*');
        } else {
            $allowedColumns = ['id', 'start_date', 'status'];
            $actualSortBy = in_array($sortBy, $allowedColumns) ? $sortBy : 'id';
            $query->orderBy($actualSortBy, $sortOrder);
        }

        // Eksekusi Pagination (Menjaga keutuhan query string filter saat pindah page)
        $bookings = $query->paginate(10)->withQueryString();

        // Menyiasati objek jika relasi manual dibutuhkan
        $bookings->getCollection()->transform(function ($booking) {
            if (!$booking->relationLoaded('approver1')) {
                $booking->setRelation('approver1', User::find($booking->approver_1_id));
            }
            if (!$booking->relationLoaded('approver2')) {
                $booking->setRelation('approver2', User::find($booking->approver_2_id));
            }
            return $booking;
        });

        return view('approver.booking.table', compact('bookings', 'search', 'sortBy', 'sortOrder'));
    }

    public function create()
    {
        $vehicles = Vehicle::all();
        $drivers = Driver::all();
        $approvers = User::where('role', 'approver')->get();
        return view('admin.booking.form', compact('vehicles', 'drivers', 'approvers'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'vehicle_id' => 'required|exists:vehicles,id',
            'driver_id' => 'required|exists:drivers,id',
            'approver_1_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', 'approver')->whereNull('deleted_at'),
            ],
            'approver_2_id' => [
                'required',
                'different:approver_1_id',
                Rule::exists('users', 'id')->where('role', 'approver')->whereNull('deleted_at'),
            ],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ], [
            'approver_2_id.different' => 'Approver 2 harus berbeda dengan Approver 1.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        Booking::create([
            'vehicle_id' => $request->vehicle_id,
            'driver_id' => $request->driver_id,
            'admin_id' => Auth::id(),
            'approver_1_id' => $request->approver_1_id,
            'approver_2_id' => $request->approver_2_id,
            'status' => 'pending',
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
        ]);

        // PERBAIKAN: Diarahkan kembali ke index milik admin yang baru
        return redirect()->route('admin.booking.index')->with('success', 'Persetujuan berhasil diajukan.');
    }

    public function destroy($id)
    {
        // 1. Cari data booking berdasarkan ID
        $booking = Booking::findOrFail($id);

        // 2. PROTEKSI: Cek apakah status sudah berubah dari 'pending'
        // Jika statusnya 'approved_lvl_1', 'approved_final', atau bahkan jika sudah di-reject,
        // Admin tidak boleh menghapusnya secara sepihak.
        if ($booking->status !== 'pending') {
            return redirect()->route('admin.booking.index')
                ->with('error', 'Data tidak dapat dihapus karena sudah diproses atau disetujui oleh salah satu approver!');
        }

        // 3 & 4. Hapus log approval + booking dalam satu transaksi
        DB::transaction(function () use ($booking) {
            Approval::where('booking_id', $booking->id)->delete();
            $booking->delete();
        });

        // 5. Alihkan halaman kembali dengan pesan sukses
        return redirect()->route('admin.booking.index')
            ->with('success', 'Data persetujuan kendaraan berhasil dihapus.');
    }

    public function approve(Request $request, $id)
    {
        $user = Auth::user();

        // Transaksi + lock baris: mencegah double-klik / dua request bersamaan
        // membuat status ganda atau log approval ganda.
        $level = DB::transaction(function () use ($id, $user) {
            $booking = Booking::lockForUpdate()->findOrFail($id);
            $newStatus = null;
            $level = 0;

            if ($user->id == $booking->approver_1_id && $booking->status == 'pending') {
                $newStatus = 'approved_lvl_1';
                $level = 1;
            } elseif ($user->id == $booking->approver_2_id && $booking->status == 'approved_lvl_1') {
                $newStatus = 'approved_final';
                $level = 2;
            }

            if ($level > 0) {
                $booking->update(['status' => $newStatus]);

                Approval::create([
                    'booking_id' => $booking->id,
                    'approver_id' => $user->id,
                    'level' => $level,
                    'status' => 'approved',
                ]);
            }

            return $level;
        });

        if ($level > 0) {
            return back()->with('success', 'Persetujuan Level ' . $level . ' berhasil.');
        }

        return back()->with('error', 'Anda tidak memiliki otoritas untuk menyetujui tahap ini.');
    }

    public function reject(Request $request, $id)
    {
        $user = auth()->user();

        $level = DB::transaction(function () use ($id, $user) {
            $booking = Booking::lockForUpdate()->findOrFail($id);
            $level = 0;

            // Tentukan level approver mana yang melakukan penolakan
            if ($user->id == $booking->approver_1_id && $booking->status == 'pending') {
                $level = 1;
            } elseif ($user->id == $booking->approver_2_id && $booking->status == 'approved_lvl_1') {
                $level = 2;
            }

            if ($level > 0) {
                $booking->update(['status' => 'rejected']);

                \App\Models\Approval::create([
                    'booking_id' => $booking->id,
                    'approver_id' => $user->id,
                    'level' => $level,
                    'status' => 'rejected',
                ]);
            }

            return $level;
        });

        if ($level > 0) {
            return back()->with('success', 'Pengajuan pemesanan kendaraan berhasil ditolak.');
        }

        return back()->with('error', 'Anda tidak memiliki otoritas untuk menolak pengajuan pada tahap ini.');
    }

    public function cancel($id)
    {
        $user = Auth::user();

        return DB::transaction(function () use ($id, $user) {
            $booking = Booking::lockForUpdate()->findOrFail($id);

            // LOGIKA 1: Pembatalan oleh Approver 1
            if ($user->id == $booking->approver_1_id) {
                // Hanya bisa membatalkan jika status 'approved_lvl_1' (Approver 2 BELUM bertindak)
                if ($booking->status == 'approved_lvl_1') {
                    $booking->update(['status' => 'pending']);

                    Approval::where('booking_id', $booking->id)
                        ->where('approver_id', $user->id)
                        ->where('level', 1)
                        ->delete();

                    return back()->with('success', 'Persetujuan Anda berhasil dibatalkan. Status kembali ke Pending.');
                }

                return back()->with('error', 'Tidak bisa membatalkan, status pesanan ini sudah berubah (Approver 2 sudah bertindak atau Anda belum menyetujui).');
            }

            // LOGIKA 2: Pembatalan oleh Approver 2
            if ($user->id == $booking->approver_2_id) {
                if ($booking->status == 'approved_final') {
                    $booking->update(['status' => 'approved_lvl_1']);

                    Approval::where('booking_id', $booking->id)
                        ->where('approver_id', $user->id)
                        ->where('level', 2)
                        ->delete();

                    return back()->with('success', 'Persetujuan Final berhasil dibatalkan. Status kembali ke Level 1.');
                }

                return back()->with('error', 'Anda belum melakukan approval pada data ini.');
            }

            return back()->with('error', 'Anda tidak memiliki hak akses pembatalan.');
        });
    }

    /**
     * Export seluruh data booking ke Excel (route: admin.booking.export).
     * Sebelumnya method ini tidak ada sehingga tombol "Export Semua Data" menghasilkan error 500.
     */
    public function exportExcel()
    {
        return Excel::download(new BookingExport, 'laporan-semua-booking.xlsx');
    }

    public function exportPeriodic()
    {
        $tahunSekarang = date('Y');

        return Excel::download(
            new PeriodicBookingExport, // 2. UBAH DI SINI: Hilangkan huruf 's' agar sesuai dengan pola PSR
            'laporan-periodik-kendaraan-' . $tahunSekarang . '.xlsx'
        );
    }
}
