<?php

namespace App\Http\Controllers;

use App\Models\GuestBook;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash; 
use Carbon\Carbon;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        $now = Carbon::now();
        $search = trim((string) $request->input('search', ''));

        $totalCount = GuestBook::count();
        $maleCount = GuestBook::where('jenis_kelamin', 'Laki-laki')->count();
        $femaleCount = GuestBook::where('jenis_kelamin', 'Perempuan')->count();

        [$weeklyLabels, $weeklyData, $monthlyStats, $months] = $this->buildVisitStats($now);

        $guestQuery = GuestBook::query();
        if ($search !== '') {
            $guestQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%")
                    ->orWhere('keperluan', 'like', "%{$search}%");
            });
        }

        $guests = (clone $guestQuery)->latest()->get();
        $todayGuests = (clone $guestQuery)->whereDate('created_at', $now->toDateString())->latest()->get();

        return response()
            ->view('admin.admin', compact('weeklyLabels', 'weeklyData', 'totalCount', 'maleCount', 'femaleCount', 'monthlyStats', 'months', 'guests', 'todayGuests'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    private function buildVisitStats(Carbon $now): array
    {
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();
        $weekStart = $monthStart->copy()->startOfWeek(Carbon::SUNDAY);

        $weeklyLabels = [];
        $weeklyData = [];
        $weekNumber = 1;

        while ($weekStart->lte($monthEnd)) {
            $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SATURDAY);
            if ($weekEnd->gt($monthEnd)) {
                $weekEnd = $monthEnd->copy();
            }

            $rangeStart = $weekStart->copy()->max($monthStart)->startOfDay();
            $rangeEnd = $weekEnd->copy()->endOfDay();

            $weeklyLabels[] = 'Minggu ' . $weekNumber;
            $weeklyData[] = GuestBook::whereBetween('created_at', [$rangeStart, $rangeEnd])->count();

            $weekStart = $weekEnd->copy()->addDay()->startOfDay();
            $weekNumber++;
        }

        $monthlyStats = [];
        $months = [];
        for ($offset = 5; $offset >= 0; $offset--) {
            $period = $now->copy()->subMonthsNoOverflow($offset);
            $start = $period->copy()->startOfMonth();
            $end = $period->copy()->endOfMonth();

            $monthlyStats[] = GuestBook::whereBetween('created_at', [$start, $end])->count();
            $months[] = $start->format('F Y');
        }

        return [$weeklyLabels, $weeklyData, $monthlyStats, $months];
    }

    public function showMaleGuests(Request $request)
    {
        // Mengambil tamu laki-laki dari database
        $maleGuests = GuestBook::where('jenis_kelamin', 'Laki-laki')->get();

        // Menambahkan header cache untuk mencegah halaman ini di-cache
        return response()
            ->view('admin.male', compact('maleGuests'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function showFemaleGuests() 
    {
        $femaleGuests = GuestBook::where('jenis_kelamin', 'Perempuan')->get();

        // Menambahkan header cache untuk mencegah halaman ini di-cache
        return response()
            ->view('admin.female', compact('femaleGuests'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function showMonthlyStatistics()
    {
        $now = Carbon::now();
        [$weeklyLabels, $weeklyData, $monthlyStats, $months] = $this->buildVisitStats($now);

        $maleCount = GuestBook::where('jenis_kelamin', 'Laki-laki')->count();
        $femaleCount = GuestBook::where('jenis_kelamin', 'Perempuan')->count();
        $totalCount = GuestBook::count();

        return response()
            ->view('admin.statistics', compact('weeklyLabels', 'weeklyData', 'totalCount', 'maleCount', 'femaleCount', 'monthlyStats', 'months'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function destroy($id)
    {
        $guest = GuestBook::find($id);

        if ($guest) {
            // Remove either a private photo uploaded by the current flow or a legacy public photo.
            if ($guest->photo && str_starts_with($guest->photo, 'private/')) {
                $photoPath = storage_path('app/' . $guest->photo);
                if (is_file($photoPath)) {
                    unlink($photoPath);
                }
            } elseif ($guest->photo && is_file(public_path($guest->photo))) {
                unlink(public_path($guest->photo));
            }

            // Hapus data tamu dari database
            $guest->delete();

            return redirect()->route('admin.index')->with('success', 'Data tamu berhasil dihapus.');
        }

        return redirect()->route('admin.index')->with('error', 'Data tamu tidak ditemukan.');
    }

    public function edit($id)
    {
        $guest = GuestBook::find($id);
    
        if ($guest) {
            return view('admin.edit', compact('guest'));
        }
    
        return redirect()->route('admin.index')->with('error', 'Data tamu tidak ditemukan.');
    }
    
    public function update(Request $request, $id)
{
    // Validasi data tamu
    $request->validate([
        'name' => 'required|string|max:255',
        'alamat' => 'required|string|max:255',
        'nope' => 'required|string|max:15',
        'jenis_kelamin' => 'required|string',
        'bertemu' => 'required|string',
        'keperluan' => 'required|string',
        'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048', // Validasi gambar
    ]);

    $guest = GuestBook::findOrFail($id);
    $guest->name = $request->input('name');
    $guest->alamat = $request->input('alamat');
    $guest->nope = $request->input('nope');
    $guest->jenis_kelamin = $request->input('jenis_kelamin');
    $guest->bertemu = $request->input('bertemu');
    $guest->keperluan = $request->input('keperluan');

    // Cek apakah ada foto yang diunggah
    if ($request->hasFile('photo')) {
        // Replace the old photo only after the new upload has been stored successfully.
        $photoPath = $request->file('photo')->store('private/guest_photos', 'local');
        if ($guest->photo && str_starts_with($guest->photo, 'private/')) {
            $oldPath = storage_path('app/' . $guest->photo);
            if (is_file($oldPath)) {
                unlink($oldPath);
            }
        } elseif ($guest->photo && is_file(public_path($guest->photo))) {
            unlink(public_path($guest->photo));
        }
        $guest->photo = $photoPath;
    }

    $guest->save();

    return redirect()->route('admin.index')->with('success', 'Data tamu berhasil diperbarui.');
}
    

    public function settings()
    {
        return view('admin.settings'); // Tampilan untuk halaman pengaturan
    }
    
    public function updateSettings(Request $request)
    {
        // Validasi input
        $request->validate([
            'email' => 'required|email|unique:users,email,' . Auth::id(),  // Ganti validasi username menjadi email
            'current_password' => 'required|string',
            'new_password' => 'nullable|string|min:8|confirmed',  // Jika password baru diisi
        ]);
    
        $user = Auth::user();
    
        // Cek apakah password saat ini benar
        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak cocok']);
        }
    
        // Update email jika berbeda
        if ($request->email !== $user->email) {
            $user->email = $request->email;
        }
    
        // Update password jika password baru diisi
        if ($request->new_password) {
            $user->password = Hash::make($request->new_password);
        }
    
        $user->save();
    
        return back()->with('success', 'Pengaturan berhasil diperbarui');
    }    
}
